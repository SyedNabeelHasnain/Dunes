<?php

namespace App\Services;

use App\Models\GoogleTag;
use App\Models\Setting;
use App\Support\SchemaCache;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class GoogleTagManagerService
{
    public const CACHE_KEY = 'google_tags_registry_v1';

    public static bool $syncingFromTags = false;

    public function flushCache(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
            Cache::forget('site_settings_cache');
        } catch (\Throwable $e) {
            Log::debug('GoogleTagManagerService cache flush skipped: '.$e->getMessage());
        }
    }

    /**
     * Return all GoogleTag rows for admin CRUD views.
     */
    public function allForAdmin(): Collection
    {
        if (! $this->tableExists()) {
            return collect();
        }

        return GoogleTag::query()->ordered()->get();
    }

    /**
     * Return cached active GoogleTag rows for public rendering.
     */
    public function getActiveTags(): Collection
    {
        if (! $this->tableExists()) {
            return collect();
        }

        try {
            return Cache::remember(self::CACHE_KEY, 3600, function () {
                return GoogleTag::query()->active()->ordered()->get();
            });
        } catch (\Throwable) {
            return GoogleTag::query()->active()->ordered()->get();
        }
    }

    /**
     * Resolve the normalized, zero-duplication runtime configuration for layouts/app.blade.php
     * and live CMS <head> previews. Seamlessly supports both the `google_tags` CRUD table and
     * legacy `settings` (`google_ads_id`, `google_ga4_id`, `google_gtm_id`).
     */
    public function resolveRuntimeConfig(array|\ArrayAccess $settings): array
    {
        $get = static function (string $key, mixed $default = null) use ($settings): mixed {
            if (is_array($settings)) {
                return array_key_exists($key, $settings) ? $settings[$key] : $default;
            }

            return isset($settings[$key]) ? $settings[$key] : $default;
        };

        $googleExplicitlyDisabled = $get('google_active') === '0';
        $googleActive = ! $googleExplicitlyDisabled && ((string) $get('google_active', '0') === '1');
        $googleConsentMode = in_array((string) $get('google_consent_mode', 'advanced'), ['advanced', 'basic'], true)
            ? (string) $get('google_consent_mode', 'advanced')
            : 'advanced';
        $googleTrackingMode = in_array((string) $get('google_tracking_mode', 'direct_gtag'), ['direct_gtag', 'gtm_managed', 'hybrid'], true)
            ? (string) $get('google_tracking_mode', 'direct_gtag')
            : 'direct_gtag';
        $googleEnhancedDefault = ((string) $get('google_enhanced_conversions_enabled', '1')) !== '0';

        $gtmServerBase = rtrim(trim((string) $get('gtm_server_url', '')), '/');
        if ($gtmServerBase === '' || ! preg_match('#^https://#i', $gtmServerBase)) {
            $gtmServerBase = 'https://www.googletagmanager.com';
        }

        $legacyAdsId = $googleExplicitlyDisabled ? '' : normalize_google_ads_id((string) $get('google_ads_id', ''));
        $legacyGa4Id = strtoupper(trim((string) $get('google_ga4_id', '')));
        $legacyGtmId = strtoupper(trim((string) $get('google_gtm_id', '')));

        $hasDbTags = false;
        $dbTags = collect();
        if (! $googleExplicitlyDisabled && $this->tableExists()) {
            try {
                $hasDbTags = GoogleTag::query()->exists();
                if ($hasDbTags) {
                    $dbTags = $this->getActiveTags();
                }
            } catch (\Throwable) {
                $hasDbTags = false;
                $dbTags = collect();
            }
        }

        // Convert active DB records into uniform tag descriptors
        $gtagEntries = [];
        $gtmEntries = [];

        if (! $googleExplicitlyDisabled) {
            if ($hasDbTags) {
                foreach ($dbTags as $tag) {
                    $entry = [
                        'id' => (int) $tag->id,
                        'name' => (string) $tag->name,
                        'tag_id' => strtoupper((string) $tag->tag_id),
                        'tag_type' => (string) $tag->tag_type,
                        'loader_endpoint' => (string) $tag->loader_endpoint,
                        'injection_mode' => (string) $tag->injection_mode,
                        'enhanced_conversions' => (bool) $tag->enhanced_conversions,
                        'send_page_view' => (bool) $tag->send_page_view,
                        'is_primary' => (bool) $tag->is_primary,
                        'script_url' => $tag->scriptUrl($gtmServerBase),
                    ];

                    if ($entry['tag_type'] === GoogleTag::TYPE_GTM) {
                        $gtmEntries[] = $entry;
                    } else {
                        $gtagEntries[] = $entry;
                    }
                }
            } else {
                // Backward-compatible fallback when google_tags table is empty (e.g. unit tests)
                if ($legacyAdsId !== '' && GoogleTag::isValidTagId($legacyAdsId)) {
                    $gtagEntries[] = [
                        'id' => null,
                        'name' => 'Google Ads Primary Tag',
                        'tag_id' => strtoupper($legacyAdsId),
                        'tag_type' => GoogleTag::TYPE_ADS,
                        'loader_endpoint' => GoogleTag::LOADER_GTAG,
                        'injection_mode' => GoogleTag::INJECTION_HEAD_ASYNC,
                        'enhanced_conversions' => $googleEnhancedDefault,
                        'send_page_view' => false,
                        'is_primary' => true,
                        'script_url' => $gtmServerBase.'/gtag/js?id='.strtoupper($legacyAdsId),
                    ];
                }
                if ($googleActive && $legacyGa4Id !== '' && GoogleTag::isValidTagId($legacyGa4Id)) {
                    $gtagEntries[] = [
                        'id' => null,
                        'name' => 'Google Analytics 4 Stream',
                        'tag_id' => $legacyGa4Id,
                        'tag_type' => GoogleTag::TYPE_GA4,
                        'loader_endpoint' => GoogleTag::LOADER_GTAG,
                        'injection_mode' => GoogleTag::INJECTION_HEAD_ASYNC,
                        'enhanced_conversions' => false,
                        'send_page_view' => true,
                        'is_primary' => empty($gtagEntries),
                        'script_url' => $gtmServerBase.'/gtag/js?id='.$legacyGa4Id,
                    ];
                }
                if ($googleActive && $legacyGtmId !== '' && str_starts_with($legacyGtmId, 'GTM-')) {
                    $gtmEntries[] = [
                        'id' => null,
                        'name' => 'Google Tag Manager Container',
                        'tag_id' => $legacyGtmId,
                        'tag_type' => GoogleTag::TYPE_GTM,
                        'loader_endpoint' => GoogleTag::LOADER_GTM,
                        'injection_mode' => GoogleTag::INJECTION_DEFERRED_IDLE,
                        'enhanced_conversions' => false,
                        'send_page_view' => false,
                        'is_primary' => false,
                        'script_url' => $gtmServerBase.'/gtm.js?id='.$legacyGtmId,
                    ];
                }
            }
        }

        // Identify primary Ads, GA4, and GTM IDs for tracking router & diagnostics
        $adsTags = array_values(array_filter($gtagEntries, fn ($e) => $e['tag_type'] === GoogleTag::TYPE_ADS));
        $ga4Tags = array_values(array_filter($gtagEntries, fn ($e) => $e['tag_type'] === GoogleTag::TYPE_GA4));
        $primaryAdsId = $adsTags[0]['tag_id'] ?? ($hasDbTags ? '' : $legacyAdsId);
        $primaryGa4Id = $ga4Tags[0]['tag_id'] ?? ($hasDbTags ? '' : ($googleActive ? $legacyGa4Id : ''));
        $primaryGtmEntry = $gtmEntries[0] ?? null;
        $primaryGtmId = $primaryGtmEntry['tag_id'] ?? '';
        $hasValidGtm = $googleActive && $primaryGtmId !== '' && str_starts_with($primaryGtmId, 'GTM-');

        $effectiveTrackingMode = ($googleTrackingMode === 'gtm_managed' && ! $hasValidGtm)
            ? 'direct_gtag'
            : $googleTrackingMode;

        // Filter which gtag entries should emit gtag('config', ...) calls
        $configTags = array_values(array_filter($gtagEntries, function (array $entry) use ($googleActive, $effectiveTrackingMode) {
            if ($entry['tag_type'] === GoogleTag::TYPE_GA4) {
                return $googleActive && $effectiveTrackingMode !== 'gtm_managed';
            }

            // AW- Google Ads and GT- Google Tags always configure whenever active
            return true;
        }));

        // Pick the single primary gtag loader entry (prevents double-loading gtag/js + gtm.js for AW/G tags)
        $primaryLoader = null;
        foreach ($configTags as $entry) {
            if ($entry['is_primary']) {
                $primaryLoader = $entry;
                break;
            }
        }
        if ($primaryLoader === null && ! empty($configTags)) {
            $primaryLoader = $configTags[0];
        }

        $shouldLoadDirectGtag = $primaryLoader !== null;
        $shouldLoadGtm = $hasValidGtm && ($effectiveTrackingMode !== 'direct_gtag' || ! $shouldLoadDirectGtag);

        // Direct static <head> <script async src="..."> is emitted when primary tag uses head_async
        // AND Consent Mode is Advanced (Basic mode must strictly defer until consent is granted).
        $emitStaticGtagHeadScript = $shouldLoadDirectGtag
            && $primaryLoader['injection_mode'] === GoogleTag::INJECTION_HEAD_ASYNC
            && $googleConsentMode === 'advanced';

        // GTM containers with head_async + advanced mode can also emit directly in <head>
        $emitStaticGtmHeadScript = $shouldLoadGtm
            && $primaryGtmEntry !== null
            && $primaryGtmEntry['injection_mode'] === GoogleTag::INJECTION_HEAD_ASYNC
            && $googleConsentMode === 'advanced';

        return [
            'google_explicitly_disabled' => $googleExplicitlyDisabled,
            'google_active' => $googleActive,
            'google_consent_mode' => $googleConsentMode,
            'google_tracking_mode' => $googleTrackingMode,
            'effective_tracking_mode' => $effectiveTrackingMode,
            'google_enhanced_conversions' => $googleEnhancedDefault,
            'gtm_server_base' => $gtmServerBase,
            'ads_id' => $primaryAdsId,
            'ga4_id' => $primaryGa4Id,
            'gtm_id' => $primaryGtmId,
            'has_valid_gtm' => $hasValidGtm,
            'should_load_gtm' => $shouldLoadGtm,
            'primary_gtag_id' => $primaryLoader['tag_id'] ?? '',
            'primary_loader' => $primaryLoader,
            'primary_gtm' => $primaryGtmEntry,
            'config_tags' => $configTags,
            'gtm_tags' => $gtmEntries,
            'should_load_direct_gtag' => $shouldLoadDirectGtag,
            'emit_static_gtag_head_script' => $emitStaticGtagHeadScript,
            'emit_static_gtm_head_script' => $emitStaticGtmHeadScript,
        ];
    }

    /**
     * Safely parse a pasted Google Tag or Google Ads Event Snippet.
     * Extracts ONLY strictly validated Tag IDs, loader endpoint, and Conversion Label — never stores raw JS/HTML.
     */
    public function parseGoogleSnippet(string $snippet): array
    {
        $raw = trim($snippet);
        if ($raw === '') {
            return [
                'found' => false,
                'message' => 'Paste a Google Tag or Google Ads Event Snippet to extract its configuration.',
            ];
        }

        $loaderEndpoint = GoogleTag::LOADER_GTAG;
        if (preg_match('#googletagmanager\.com/gtm\.js\?id=#i', $raw)) {
            $loaderEndpoint = GoogleTag::LOADER_GTM;
        } elseif (preg_match('#googletagmanager\.com/gtag/js\?id=#i', $raw)) {
            $loaderEndpoint = GoogleTag::LOADER_GTAG;
        }

        $tagIds = [];
        // Priority 1: script src id=...
        if (preg_match_all('#googletagmanager\.com/(?:gtag/js|gtm\.js)\?[^"\'\s>]*\bid=([A-Z]{1,3}-[A-Z0-9]+)#i', $raw, $m)) {
            foreach ($m[1] as $id) {
                $norm = GoogleTag::normalizeTagId($id);
                if (GoogleTag::isValidTagId($norm)) {
                    $tagIds[] = $norm;
                }
            }
        }
        // Priority 2: gtag('config', '...')
        if (preg_match_all("#gtag\s*\(\s*['\"]config['\"]\s*,\s*['\"]([A-Z]{1,3}-[A-Z0-9]+)['\"]#i", $raw, $m)) {
            foreach ($m[1] as $id) {
                $norm = GoogleTag::normalizeTagId($id);
                if (GoogleTag::isValidTagId($norm)) {
                    $tagIds[] = $norm;
                }
            }
        }
        // Priority 3: send_to: 'AW-XXXXX/Label'
        $conversionAdsId = null;
        $conversionLabel = null;
        if (preg_match("#['\"]?send_to['\"]?\s*[:=]\s*['\"]?(AW-\d{6,15})/([A-Za-z0-9_-]{10,40})['\"]?#i", $raw, $m)) {
            $conversionAdsId = strtoupper($m[1]);
            $conversionLabel = trim($m[2]);
            $tagIds[] = $conversionAdsId;
        } elseif (preg_match('#\b(AW-\d{6,15})/([A-Za-z0-9_-]{10,40})\b#i', $raw, $m)) {
            $conversionAdsId = strtoupper($m[1]);
            $conversionLabel = trim($m[2]);
            $tagIds[] = $conversionAdsId;
        }
        // Priority 4: Any standalone valid Google Tag ID
        if (preg_match_all('/\b(AW-\d{6,15}|G-[A-Z0-9]{6,16}|GT-[A-Z0-9]{6,16}|GTM-[A-Z0-9]{5,14})\b/i', $raw, $m)) {
            foreach ($m[1] as $id) {
                $norm = GoogleTag::normalizeTagId($id);
                if (GoogleTag::isValidTagId($norm)) {
                    $tagIds[] = $norm;
                }
            }
        }

        $tagIds = array_values(array_unique($tagIds));
        $primaryTagId = $tagIds[0] ?? null;
        $primaryTagType = $primaryTagId ? GoogleTag::inferTagType($primaryTagId) : null;
        if ($primaryTagType === GoogleTag::TYPE_GTM) {
            $loaderEndpoint = GoogleTag::LOADER_GTM;
        }

        $enhanced = true;
        if (preg_match("/allow_enhanced_conversions['\"]?\s*:\s*false/i", $raw)) {
            $enhanced = false;
        }

        if ($primaryTagId === null && $conversionLabel === null) {
            return [
                'found' => false,
                'message' => 'No valid Google Tag ID (AW-, G-, GT-, GTM-) or Conversion Label was found in the pasted text.',
            ];
        }

        $suggestedName = match ($primaryTagType) {
            GoogleTag::TYPE_ADS => 'Google Ads Tag ('.$primaryTagId.')',
            GoogleTag::TYPE_GA4 => 'Google Analytics 4 ('.$primaryTagId.')',
            GoogleTag::TYPE_GOOGLE_TAG => 'Google Tag ('.$primaryTagId.')',
            GoogleTag::TYPE_GTM => 'Google Tag Manager ('.$primaryTagId.')',
            default => 'Google Tag',
        };

        return [
            'found' => true,
            'tag_id' => $primaryTagId,
            'tag_type' => $primaryTagType,
            'all_tag_ids' => $tagIds,
            'loader_endpoint' => $loaderEndpoint,
            'injection_mode' => $primaryTagType === GoogleTag::TYPE_GTM ? GoogleTag::INJECTION_DEFERRED_IDLE : GoogleTag::INJECTION_HEAD_ASYNC,
            'enhanced_conversions' => $enhanced,
            'suggested_name' => $suggestedName,
            'conversion_ads_id' => $conversionAdsId,
            'conversion_label' => $conversionLabel,
        ];
    }

    /**
     * Keep legacy settings keys (`google_ads_id`, `google_ga4_id`, `google_gtm_id`) synchronized
     * with the `google_tags` CRUD registry so existing services, feeds, and diagnostics stay aligned.
     */
    public function syncLegacySettingsFromTags(): void
    {
        if (! $this->tableExists() || ! SchemaCache::hasTable('settings')) {
            return;
        }

        self::$syncingFromTags = true;
        try {
            $activeTags = GoogleTag::query()->active()->ordered()->get();

            $primaryAds = $activeTags->firstWhere('tag_type', GoogleTag::TYPE_ADS);
            $primaryGa4 = $activeTags->firstWhere('tag_type', GoogleTag::TYPE_GA4);
            $primaryGtm = $activeTags->firstWhere('tag_type', GoogleTag::TYPE_GTM);

            // Only update a legacy key if the table manages at least one row of that type
            if (GoogleTag::query()->where('tag_type', GoogleTag::TYPE_ADS)->exists()) {
                Setting::updateOrCreate(
                    ['setting_key' => 'google_ads_id'],
                    ['setting_value' => $primaryAds ? $primaryAds->tag_id : '']
                );
            }

            if (GoogleTag::query()->where('tag_type', GoogleTag::TYPE_GA4)->exists()) {
                Setting::updateOrCreate(
                    ['setting_key' => 'google_ga4_id'],
                    ['setting_value' => $primaryGa4 ? $primaryGa4->tag_id : '']
                );
            }

            if (GoogleTag::query()->where('tag_type', GoogleTag::TYPE_GTM)->exists()) {
                Setting::updateOrCreate(
                    ['setting_key' => 'google_gtm_id'],
                    ['setting_value' => $primaryGtm ? $primaryGtm->tag_id : '']
                );
            }
        } finally {
            self::$syncingFromTags = false;
        }

        $this->flushCache();
    }

    /**
     * When the main Google Integrations form updates `google_ads_id`, `google_ga4_id`, or `google_gtm_id`,
     * keep the `google_tags` CRUD table synchronized so edits from either panel stay consistent.
     */
    public function syncTagsFromLegacySettings(array $updatedSettings, ?int $actorId = null): void
    {
        if (! $this->tableExists()) {
            return;
        }

        $enhanced = isset($updatedSettings['google_enhanced_conversions_enabled'])
            ? ((string) $updatedSettings['google_enhanced_conversions_enabled']) !== '0'
            : true;

        $map = [
            'google_ads_id' => [
                'type' => GoogleTag::TYPE_ADS,
                'name' => 'Google Ads Primary Tag',
                'loader' => GoogleTag::LOADER_GTAG,
                'injection' => GoogleTag::INJECTION_HEAD_ASYNC,
                'sort' => 1,
            ],
            'google_ga4_id' => [
                'type' => GoogleTag::TYPE_GA4,
                'name' => 'Google Analytics 4 Web Stream',
                'loader' => GoogleTag::LOADER_GTAG,
                'injection' => GoogleTag::INJECTION_HEAD_ASYNC,
                'sort' => 2,
            ],
            'google_gtm_id' => [
                'type' => GoogleTag::TYPE_GTM,
                'name' => 'Google Tag Manager Container',
                'loader' => GoogleTag::LOADER_GTM,
                'injection' => GoogleTag::INJECTION_DEFERRED_IDLE,
                'sort' => 3,
            ],
        ];

        $touched = false;

        foreach ($map as $settingKey => $meta) {
            if (! array_key_exists($settingKey, $updatedSettings)) {
                continue;
            }

            $tagId = GoogleTag::normalizeTagId((string) $updatedSettings[$settingKey], $meta['type']);
            $existingOfType = GoogleTag::query()->where('tag_type', $meta['type'])->ordered()->first();

            if ($tagId === '') {
                if ($existingOfType) {
                    $existingOfType->update(['is_active' => false, 'updated_by' => $actorId]);
                    $touched = true;
                }

                continue;
            }

            if (! GoogleTag::isValidTagId($tagId)) {
                continue;
            }

            $exactMatch = GoogleTag::query()->where('tag_id', $tagId)->first();
            if ($exactMatch) {
                $exactMatch->update([
                    'is_active' => true,
                    'enhanced_conversions' => $meta['type'] === GoogleTag::TYPE_ADS ? $enhanced : $exactMatch->enhanced_conversions,
                    'updated_by' => $actorId,
                ]);
                $touched = true;
            } elseif ($existingOfType) {
                $existingOfType->update([
                    'tag_id' => $tagId,
                    'is_active' => true,
                    'enhanced_conversions' => $meta['type'] === GoogleTag::TYPE_ADS ? $enhanced : $existingOfType->enhanced_conversions,
                    'updated_by' => $actorId,
                ]);
                $touched = true;
            } else {
                $hasPrimary = GoogleTag::query()->where('is_primary', true)->exists();
                GoogleTag::create([
                    'name' => $meta['name'],
                    'tag_id' => $tagId,
                    'tag_type' => $meta['type'],
                    'loader_endpoint' => $meta['loader'],
                    'injection_mode' => $meta['injection'],
                    'enhanced_conversions' => $meta['type'] === GoogleTag::TYPE_ADS ? $enhanced : false,
                    'send_page_view' => $meta['type'] === GoogleTag::TYPE_GA4,
                    'is_primary' => ! $hasPrimary && $meta['type'] !== GoogleTag::TYPE_GTM,
                    'is_active' => true,
                    'sort_order' => $meta['sort'],
                    'created_by' => $actorId,
                    'updated_by' => $actorId,
                ]);
                $touched = true;
            }
        }

        if ($touched) {
            $this->flushCache();
        }
    }

    /**
     * Build a clean, accurate preview of the exact Google Tag <head> HTML emitted on public pages.
     */
    public function renderHeadSnippetPreview(array|\ArrayAccess $settings): string
    {
        $rt = $this->resolveRuntimeConfig($settings);

        if ($rt['google_explicitly_disabled'] || (! $rt['should_load_direct_gtag'] && ! $rt['has_valid_gtm'])) {
            return '<!-- Google Tag injection is currently paused or no active tags are configured. -->';
        }

        $lines = [];
        $lines[] = '<!-- Google Consent Mode v2 (Default State before Tag Execution) -->';
        $lines[] = '<script>';
        $lines[] = '  window.dataLayer = window.dataLayer || [];';
        $lines[] = '  function gtag(){dataLayer.push(arguments);}';
        $lines[] = "  gtag('consent', 'default', { ad_storage: '...', analytics_storage: '...', wait_for_update: 500 });";
        $lines[] = '</script>';

        if ($rt['emit_static_gtag_head_script'] && $rt['primary_loader']) {
            $lines[] = '<!-- Direct Static <head> Google Tag (Instant Google Ads Verification) -->';
            $lines[] = '<script async src="'.$rt['primary_loader']['script_url'].'"></script>';
        } elseif ($rt['primary_loader']) {
            $lines[] = '<!-- Deferred Google Tag Loader ('.$rt['primary_loader']['script_url'].') -->';
        }

        if (! empty($rt['config_tags'])) {
            $lines[] = '<script>';
            $lines[] = "  gtag('js', new Date());";
            foreach ($rt['config_tags'] as $tag) {
                if ($tag['tag_type'] === GoogleTag::TYPE_GA4) {
                    $pv = $tag['send_page_view'] ? 'true' : 'false';
                    $lines[] = "  gtag('config', '{$tag['tag_id']}', { 'send_page_view': {$pv}, 'anonymize_ip': true });";
                } else {
                    $ec = $tag['enhanced_conversions'] ? 'true' : 'false';
                    $lines[] = "  gtag('config', '{$tag['tag_id']}', { 'allow_enhanced_conversions': {$ec} });";
                }
            }
            $lines[] = '</script>';
        }

        if (! empty($rt['should_load_gtm']) && $rt['primary_gtm']) {
            $modeLabel = $rt['emit_static_gtm_head_script'] ? 'Direct <head>' : 'Deferred Idle';
            $lines[] = "<!-- GTM Container ({$modeLabel}): {$rt['primary_gtm']['script_url']} -->";
        }

        return implode("\n", $lines);
    }

    protected function tableExists(): bool
    {
        try {
            return SchemaCache::hasTable('google_tags');
        } catch (\Throwable) {
            return false;
        }
    }
}
