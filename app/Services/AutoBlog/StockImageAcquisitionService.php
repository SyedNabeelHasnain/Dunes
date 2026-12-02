<?php

namespace App\Services\AutoBlog;

use App\Models\AutoBlogRun;
use App\Models\MediaAsset;
use App\Services\ImageOptimizationService;
use App\Services\Security\SafeUrlValidator;
use App\Services\Security\SvgSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class StockImageAcquisitionService
{
    public function __construct(
        protected AutoBlogSettingsService $settings,
        protected ImageOptimizationService $optimizer,
        protected BlogQualityGateService $qualityGate
    ) {}

    /**
     * Acquire featured hero image (min 1) and optional inline images into CMS DAM with full SEO metadata.
     *
     * @return array{featured: ?array<string, mixed>, inline: array<int, array<string, mixed>>, provider_log: array<int, string>}
     */
    public function acquireForDraft(array $draft, ?AutoBlogRun $run = null): array
    {
        $desiredCount = max(1, min(3, (int) $this->settings->get('auto_blog_images_per_post', '2')));
        $queries = array_values(array_filter(array_map('trim', (array) ($draft['image_search_queries'] ?? []))));
        if (empty($queries)) {
            $queries = [
                trim((string) ($draft['focus_keyword'] ?? 'Dubai desert safari sunset')),
                'Dubai red sand dunes desert adventure',
            ];
        }

        $priority = $this->settings->getStockPriority();
        $providerLog = [];
        $acquired = [];
        $usedSourceKeys = [];

        foreach ($priority as $provider) {
            if (count($acquired) >= $desiredCount) {
                break;
            }

            if ($provider === 'dam_fallback') {
                $needed = $desiredCount - count($acquired);
                $fallbacks = $this->pickDamFallbackAssets($needed, array_column($acquired, 'media_asset_id'));
                foreach ($fallbacks as $fb) {
                    $acquired[] = $fb;
                    $providerLog[] = "dam_fallback: reused MediaAsset #{$fb['media_asset_id']} ({$fb['filename']})";
                }
                continue;
            }

            foreach ($queries as $qIdx => $query) {
                if (count($acquired) >= $desiredCount) {
                    break;
                }

                $candidates = $this->searchProvider($provider, $query);
                $providerLog[] = "{$provider}('{$query}'): " . count($candidates) . ' landscape candidate(s)';

                foreach ($candidates as $cand) {
                    if (count($acquired) >= $desiredCount) {
                        break;
                    }
                    $srcKey = $provider . ':' . ($cand['source_id'] ?? md5((string) ($cand['download_url'] ?? '')));
                    if (isset($usedSourceKeys[$srcKey])) {
                        continue;
                    }

                    $role = empty($acquired) ? 'featured' : 'inline-' . count($acquired);
                    try {
                        $assetMeta = $this->downloadAndRegisterAsset($cand, $draft, $role, $run?->id);
                        if ($assetMeta) {
                            $usedSourceKeys[$srcKey] = true;
                            $acquired[] = $assetMeta;
                            $providerLog[] = "{$provider}: ingested {$role} -> MediaAsset #{$assetMeta['media_asset_id']} ({$assetMeta['public_url']})";
                            // Move to next search query so hero and inline images look visually distinct
                            break;
                        }
                    } catch (\Throwable $e) {
                        $providerLog[] = "{$provider} ingest skipped: " . mb_substr($e->getMessage(), 0, 120);
                    }
                }
            }
        }

        $featured = $acquired[0] ?? null;
        $inline = count($acquired) > 1 ? array_slice($acquired, 1) : [];

        return [
            'featured' => $featured,
            'inline' => $inline,
            'provider_log' => $providerLog,
        ];
    }

    /**
     * Quick connection check for CMS Settings UI.
     */
    public function testProvider(string $provider): array
    {
        $started = microtime(true);
        try {
            $results = $this->searchProvider(strtolower(trim($provider)), 'Dubai desert sunset');

            return [
                'success' => count($results) > 0,
                'count' => count($results),
                'latency_ms' => (int) round((microtime(true) - $started) * 1000),
                'message' => count($results) > 0
                    ? "Provider [{$provider}] returned " . count($results) . ' free commercial landscape photo(s).'
                    : "Provider [{$provider}] returned 0 results (check API key or rate limit).",
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'count' => 0,
                'latency_ms' => (int) round((microtime(true) - $started) * 1000),
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function searchProvider(string $provider, string $query): array
    {
        return match ($provider) {
            'pexels' => $this->searchPexels($query),
            'pixabay' => $this->searchPixabay($query),
            'wikimedia' => $this->searchWikimedia($query),
            default => [],
        };
    }

    protected function searchPexels(string $query): array
    {
        $key = trim((string) $this->settings->get('auto_blog_pexels_api_key', ''));
        if ($key === '') {
            return [];
        }

        $res = Http::withHeaders(['Authorization' => $key])
            ->timeout(15)
            ->get('https://api.pexels.com/v1/search', [
                'query' => $query,
                'orientation' => 'landscape',
                'size' => 'large',
                'per_page' => 6,
            ]);

        if (! $res->successful()) {
            return [];
        }

        $out = [];
        foreach ((array) $res->json('photos', []) as $p) {
            $w = (int) ($p['width'] ?? 0);
            $h = (int) ($p['height'] ?? 0);
            $dl = (string) ($p['src']['large2x'] ?? $p['src']['large'] ?? $p['src']['original'] ?? '');
            if ($dl === '' || $w < 1000 || $w <= $h) {
                continue;
            }
            $out[] = [
                'provider' => 'pexels',
                'source_id' => (string) ($p['id'] ?? ''),
                'download_url' => $dl,
                'source_url' => (string) ($p['url'] ?? ''),
                'photographer' => trim((string) ($p['photographer'] ?? 'Pexels Contributor')),
                'photographer_url' => (string) ($p['photographer_url'] ?? 'https://www.pexels.com'),
                'license' => 'Pexels License (Free Commercial Use)',
                'alt_hint' => trim((string) ($p['alt'] ?? '')),
            ];
        }

        return $out;
    }

    protected function searchPixabay(string $query): array
    {
        $key = trim((string) $this->settings->get('auto_blog_pixabay_api_key', ''));
        if ($key === '') {
            return [];
        }

        $res = Http::timeout(15)->get('https://pixabay.com/api/', [
            'key' => $key,
            'q' => mb_substr($query, 0, 95),
            'image_type' => 'photo',
            'orientation' => 'horizontal',
            'safesearch' => 'true',
            'min_width' => 1000,
            'per_page' => 6,
        ]);

        if (! $res->successful()) {
            return [];
        }

        $out = [];
        foreach ((array) $res->json('hits', []) as $h) {
            $dl = (string) ($h['largeImageURL'] ?? $h['webformatURL'] ?? '');
            $w = (int) ($h['imageWidth'] ?? $h['webformatWidth'] ?? 0);
            $ht = (int) ($h['imageHeight'] ?? $h['webformatHeight'] ?? 0);
            if ($dl === '' || ($w > 0 && $ht > 0 && $w <= $ht)) {
                continue;
            }
            $out[] = [
                'provider' => 'pixabay',
                'source_id' => (string) ($h['id'] ?? ''),
                'download_url' => $dl,
                'source_url' => (string) ($h['pageURL'] ?? 'https://pixabay.com'),
                'photographer' => trim((string) ($h['user'] ?? 'Pixabay Contributor')),
                'photographer_url' => (string) ($h['pageURL'] ?? 'https://pixabay.com'),
                'license' => 'Pixabay Content License (Free Commercial Use)',
                'alt_hint' => trim((string) ($h['tags'] ?? '')),
            ];
        }

        return $out;
    }

    protected function searchWikimedia(string $query): array
    {
        $res = Http::withHeaders([
            'User-Agent' => 'DunesDiscoveryEditorialCMS/1.0 (https://dunesdiscoverytourism.com; info@dunesdiscoverytourism.com)',
        ])->timeout(15)->get('https://commons.wikimedia.org/w/api.php', [
            'action' => 'query',
            'generator' => 'search',
            'gsrsearch' => $query . ' filetype:bitmap',
            'gsrnamespace' => 6,
            'gsrlimit' => 8,
            'prop' => 'imageinfo',
            'iiprop' => 'url|size|mime|extmetadata',
            'iiurlwidth' => 1600,
            'format' => 'json',
        ]);

        if (! $res->successful()) {
            return [];
        }

        $pages = (array) ($res->json('query.pages') ?? []);
        $out = [];
        foreach ($pages as $page) {
            $info = $page['imageinfo'][0] ?? null;
            if (! is_array($info)) {
                continue;
            }
            $mime = strtolower((string) ($info['mime'] ?? ''));
            if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                continue;
            }
            $w = (int) ($info['width'] ?? 0);
            $h = (int) ($info['height'] ?? 0);
            if ($w < 1000 || $w <= $h) {
                continue;
            }

            $meta = (array) ($info['extmetadata'] ?? []);
            $licenseShort = strtolower(strip_tags((string) ($meta['LicenseShortName']['value'] ?? '')));
            // Strictly allow CC0, Public Domain, CC BY, or CC BY-SA (never NC / ND / All Rights Reserved)
            $licenseOk = (str_contains($licenseShort, 'cc0') || str_contains($licenseShort, 'public domain') || str_contains($licenseShort, 'cc by'))
                && ! str_contains($licenseShort, 'nc')
                && ! str_contains($licenseShort, 'nd');
            if (! $licenseOk) {
                continue;
            }

            $dl = (string) ($info['thumburl'] ?? $info['url'] ?? '');
            if ($dl === '') {
                continue;
            }

            $artist = trim(strip_tags((string) ($meta['Artist']['value'] ?? 'Wikimedia Contributor')));
            $artist = mb_substr((string) preg_replace('/\s+/', ' ', $artist), 0, 80);

            $out[] = [
                'provider' => 'wikimedia',
                'source_id' => (string) ($page['pageid'] ?? ''),
                'download_url' => $dl,
                'source_url' => (string) ($info['descriptionurl'] ?? 'https://commons.wikimedia.org'),
                'photographer' => $artist !== '' ? $artist : 'Wikimedia Commons',
                'photographer_url' => (string) ($info['descriptionurl'] ?? 'https://commons.wikimedia.org'),
                'license' => strtoupper($licenseShort ?: 'CC BY / Public Domain'),
                'alt_hint' => trim(strip_tags((string) ($meta['ObjectName']['value'] ?? $page['title'] ?? ''))),
            ];
        }

        return $out;
    }

    /**
     * Download remote stock image safely, optimize to WebP/AVIF, deduplicate, mirror for Hostinger, and register in DAM.
     */
    protected function downloadAndRegisterAsset(array $cand, array $draft, string $role, ?int $runId = null): ?array
    {
        $url = (string) ($cand['download_url'] ?? '');
        SafeUrlValidator::assertSafeUrl($url, ! app()->runningUnitTests());

        $client = app()->runningUnitTests()
            ? Http::timeout(25)
            : SafeUrlValidator::httpClient(25, 3);

        $dlRes = $client->withHeaders([
            'User-Agent' => 'DunesDiscoveryEditorialCMS/1.0 (https://dunesdiscoverytourism.com)',
        ])->get($url);

        if (! $dlRes->successful()) {
            throw new \RuntimeException('Download HTTP ' . $dlRes->status());
        }

        $bytes = $dlRes->body();
        if ($bytes === '' || strlen($bytes) > 12_582_912) {
            throw new \RuntimeException('Downloaded image is empty or exceeds 12MB safety cap.');
        }

        $tmpDir = storage_path('app/tmp-auto-blog');
        File::ensureDirectoryExists($tmpDir);

        $slug = Str::slug((string) ($draft['slug'] ?? 'dubai-blog')) ?: 'dubai-blog';
        $tmpRaw = $tmpDir . DIRECTORY_SEPARATOR . $slug . '-' . $role . '-' . Str::random(6) . '.jpg';
        File::put($tmpRaw, $bytes);

        try {
            $imgInfo = @getimagesize($tmpRaw);
            if (! is_array($imgInfo) || ($imgInfo[0] ?? 0) < 400 || ($imgInfo[1] ?? 0) < 250) {
                throw new \RuntimeException('Downloaded file is not a valid landscape image.');
            }

            $mime = (string) ($imgInfo['mime'] ?? 'image/jpeg');
            $origExt = match ($mime) {
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/avif' => 'avif',
                default => 'jpg',
            };

            $namedTmp = $tmpDir . DIRECTORY_SEPARATOR . $slug . '-' . $role . '.' . $origExt;
            @rename($tmpRaw, $namedTmp);
            $tmpRaw = $namedTmp;

            SvgSanitizer::assertNoScriptPolyglot($tmpRaw, $origExt);

            // Convert to modern WebP/AVIF when GD supports it
            $targetFormat = strtolower((string) $this->settings->get('auto_blog_image_format', 'webp'));
            $finalPath = $tmpRaw;
            $finalExt = $origExt;
            $isOptimized = in_array($origExt, ['webp', 'avif'], true);

            $supported = $this->optimizer->getSupportedFormats();
            if (! $isOptimized && (! empty($supported['webp']) || ! empty($supported['avif']))) {
                try {
                    $uploadedTmp = new UploadedFile($tmpRaw, basename($tmpRaw), $mime, null, true);
                    $conv = $this->optimizer->convert($uploadedTmp, $targetFormat, ['quality' => 'high']);
                    $convFile = $conv['file'];
                    $finalPath = $convFile->getRealPath();
                    $finalExt = strtolower($convFile->getClientOriginalExtension() ?: 'webp');
                    $isOptimized = true;
                } catch (\Throwable $e) {
                    Log::info('StockImageAcquisitionService optimization fallback to original format: ' . $e->getMessage());
                }
            }

            $fileHash = @hash_file('sha256', $finalPath) ?: null;

            // Check DAM deduplication by SHA-256 hash
            if ($fileHash) {
                $existing = MediaAsset::where('file_hash', $fileHash)->first();
                if ($existing) {
                    $existing->increment('usage_count');

                    return $this->formatAssetReturn($existing, $cand);
                }
            }

            $targetDir = public_path('images/blog');
            File::ensureDirectoryExists($targetDir);

            $filename = $slug . '-' . $role . '-' . Str::lower(Str::random(5)) . '.' . $finalExt;
            $destFullPath = $targetDir . DIRECTORY_SEPARATOR . $filename;
            File::copy($finalPath, $destFullPath);

            // Mirror cleanly to Hostinger sibling ../public_html/images/blog when present
            $hostingerDir = base_path('../public_html/images/blog');
            if (is_dir(base_path('../public_html'))) {
                File::ensureDirectoryExists($hostingerDir);
                @copy($destFullPath, $hostingerDir . DIRECTORY_SEPARATOR . $filename);
            }

            $finalDim = @getimagesize($destFullPath) ?: $imgInfo;
            $width = (int) ($finalDim[0] ?? 1200);
            $height = (int) ($finalDim[1] ?? 800);
            $finalSize = (int) @filesize($destFullPath);
            $finalMime = File::mimeType($destFullPath) ?: ('image/' . $finalExt);

            $cleanTitle = trim($this->qualityGate->sanitizeForbiddenChars((string) ($draft['title'] ?? 'Dubai Travel Guide')));
            $altHint = trim($this->qualityGate->sanitizeForbiddenChars((string) ($cand['alt_hint'] ?? '')));
            $seoTitle = mb_substr($cleanTitle . ($role === 'featured' ? ' Hero Photo' : ' Guide Image'), 0, 180);
            $seoAlt = mb_substr($altHint !== '' ? ($altHint . ' in Dubai, UAE') : ($cleanTitle . ' in Dubai, UAE'), 0, 240);
            $photographer = trim($this->qualityGate->sanitizeForbiddenChars((string) ($cand['photographer'] ?? '')));
            $providerLabel = ucfirst((string) ($cand['provider'] ?? 'Stock'));
            $caption = $photographer !== ''
                ? "{$cleanTitle}. Photo by {$photographer} via {$providerLabel} ({$cand['license']})."
                : "{$cleanTitle}. Licensed free commercial photography via {$providerLabel}.";
            $caption = mb_substr($this->qualityGate->sanitizeForbiddenChars($caption), 0, 290);

            $relativePath = 'images/blog/' . $filename;

            $asset = MediaAsset::create([
                'uuid' => (string) Str::uuid(),
                'filename' => $filename,
                'original_name' => basename((string) parse_url($url, PHP_URL_PATH)) ?: $filename,
                'disk' => 'direct_public',
                'file_path' => $relativePath,
                'public_url' => '/' . $relativePath,
                'media_type' => 'image',
                'mime_type' => $finalMime,
                'extension' => $finalExt,
                'file_hash' => $fileHash,
                'file_size_bytes' => $finalSize,
                'width' => $width,
                'height' => $height,
                'title' => $seoTitle,
                'alt_text' => $seoAlt,
                'caption' => $caption,
                'category' => 'blogs',
                'folder' => 'images/blog',
                'is_optimized' => $isOptimized,
                'usage_count' => 1,
                'extra_metadata' => [
                    'source_provider' => $cand['provider'] ?? 'stock',
                    'source_id' => $cand['source_id'] ?? null,
                    'source_url' => $cand['source_url'] ?? null,
                    'photographer' => $photographer,
                    'photographer_url' => $cand['photographer_url'] ?? null,
                    'license' => $cand['license'] ?? 'Free Commercial Use',
                    'seo_description' => $draft['meta_desc'] ?? $seoAlt,
                    'auto_blog_run_id' => $runId,
                ],
            ]);

            if ($finalPath !== $tmpRaw && file_exists($finalPath)) {
                @unlink($finalPath);
            }

            return $this->formatAssetReturn($asset, $cand);
        } finally {
            if (file_exists($tmpRaw)) {
                @unlink($tmpRaw);
            }
        }
    }

    protected function pickDamFallbackAssets(int $count, array $excludeIds = []): array
    {
        $assets = MediaAsset::where('media_type', 'image')
            ->whereIn('category', ['blogs', 'tours'])
            ->when(! empty($excludeIds), fn ($q) => $q->whereNotIn('id', $excludeIds))
            ->orderBy('usage_count', 'asc')
            ->orderByDesc('width')
            ->limit($count)
            ->get();

        $out = [];
        foreach ($assets as $asset) {
            $asset->increment('usage_count');
            $out[] = $this->formatAssetReturn($asset, [
                'provider' => 'dam_fallback',
                'license' => 'Owned DAM Asset',
                'photographer' => 'Dunes Discovery Tourism',
            ]);
        }

        return $out;
    }

    protected function formatAssetReturn(MediaAsset $asset, array $cand): array
    {
        return [
            'media_asset_id' => $asset->id,
            'filename' => $asset->filename,
            'file_path' => ltrim((string) $asset->file_path, '/'),
            'public_url' => $asset->clean_public_url,
            'width' => (int) ($asset->width ?: 1200),
            'height' => (int) ($asset->height ?: 800),
            'title' => (string) $asset->title,
            'alt_text' => (string) $asset->alt_text,
            'caption' => (string) ($asset->caption ?? ''),
            'provider' => $cand['provider'] ?? 'dam',
            'photographer' => $cand['photographer'] ?? null,
            'license' => $cand['license'] ?? null,
        ];
    }
}
