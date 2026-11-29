<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Seed default TravelAgency GeoCoordinates & Hero LCP Poster only if currently missing/empty
        if (Schema::hasTable('settings')) {
            $defaults = [
                'site_latitude' => '25.2528',
                'site_longitude' => '55.2972',
                'site_hero_poster' => 'images/desert-safari-poster.avif',
            ];

            foreach ($defaults as $key => $val) {
                $existing = DB::table('settings')->where('setting_key', $key)->value('setting_value');
                if ($existing === null || trim((string) $existing) === '') {
                    DB::table('settings')->updateOrInsert(
                        ['setting_key' => $key],
                        ['setting_value' => $val]
                    );
                }
            }
        }

        // 2. Register active 301 redirect rules for recurring legacy 404 URLs (non-destructive)
        if (Schema::hasTable('redirect_rules')) {
            $now = now();
            $redirects = [
                [
                    'source_path' => '/contact-us',
                    'target_path' => '/contact',
                    'notes' => 'Auto-registered 301 redirect from Audit Run #12 for /contact-us dead-end path.',
                ],
                [
                    'source_path' => '/trips/experience-the-dhow-cruise-in-dubai-marina',
                    'target_path' => '/dhow-cruise-catamaran-cruise-dinner-dubai',
                    'notes' => 'Auto-registered 301 redirect from Audit Run #12 for legacy /trips/ cruise path.',
                ],
                [
                    'source_path' => '/togo_trip_destinations/cruise',
                    'target_path' => '/dhow-cruise-catamaran-cruise-dinner-dubai',
                    'notes' => 'Auto-registered 301 redirect from Audit Run #12 for legacy destination cruise path.',
                ],
            ];

            foreach ($redirects as $r) {
                $exists = DB::table('redirect_rules')
                    ->where('source_path', $r['source_path'])
                    ->where('is_active', true)
                    ->exists();

                if (! $exists) {
                    DB::table('redirect_rules')->insert([
                        'source_path' => $r['source_path'],
                        'target_path' => $r['target_path'],
                        'status_code' => 301,
                        'hit_count' => 0,
                        'notes' => $r['notes'],
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        // 3. Backfill descriptive alt_text for actively used MediaAsset images lacking alt text
        if (Schema::hasTable('media_assets')) {
            $missingAltAssets = DB::table('media_assets')
                ->where('media_type', 'image')
                ->where('usage_count', '>', 0)
                ->where(function ($q) {
                    $q->whereNull('alt_text')->orWhereRaw("TRIM(alt_text) = ''");
                })
                ->get(['id', 'filename', 'original_name']);

            foreach ($missingAltAssets as $asset) {
                $base = (string) ($asset->original_name ?: $asset->filename ?: 'dubai desert safari');
                $cleanName = pathinfo($base, PATHINFO_FILENAME);
                $cleanName = trim((string) preg_replace('/[-_]+/', ' ', $cleanName));
                $cleanName = ucwords(trim((string) preg_replace('/\s+/', ' ', $cleanName)));
                if ($cleanName === '') {
                    $cleanName = 'Dubai Desert Safari Gallery Photo';
                }
                $altText = mb_substr($cleanName.' — Dunes Discovery Tourism Dubai', 0, 250);

                DB::table('media_assets')
                    ->where('id', $asset->id)
                    ->update(['alt_text' => $altText, 'updated_at' => now()]);
            }
        }

        // 4. Expand only the thin (< 250 words) seeded blog posts in production while preserving edited/longer articles
        if (Schema::hasTable('blog_posts')) {
            $jsonPath = database_path('seeders/data/blog_posts.json');
            if (is_file($jsonPath) && is_readable($jsonPath)) {
                $seedPosts = json_decode((string) file_get_contents($jsonPath), true);
                if (is_array($seedPosts)) {
                    $seedBySlug = [];
                    foreach ($seedPosts as $sp) {
                        if (! empty($sp['slug']) && ! empty($sp['content'])) {
                            $seedBySlug[(string) $sp['slug']] = $sp;
                        }
                    }

                    $dbPosts = DB::table('blog_posts')
                        ->whereIn('slug', array_keys($seedBySlug))
                        ->get(['id', 'slug', 'content']);

                    foreach ($dbPosts as $row) {
                        $rawContent = (string) ($row->content ?? '');
                        $decodedEn = $rawContent;
                        $isJsonEnvelope = false;
                        $envelope = null;

                        if (str_starts_with(trim($rawContent), '{')) {
                            $parsed = json_decode($rawContent, true);
                            if (is_array($parsed) && array_key_exists('en', $parsed)) {
                                $isJsonEnvelope = true;
                                $envelope = $parsed;
                                $decodedEn = (string) ($parsed['en'] ?? '');
                            }
                        }

                        $plain = trim((string) preg_replace('/\s+/u', ' ', strip_tags($decodedEn)));
                        $wordCount = $plain === '' ? 0 : count(preg_split('/\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY) ?: []);

                        if ($wordCount < 250) {
                            $newHtml = (string) $seedBySlug[$row->slug]['content'];
                            $newReadTime = (int) ($seedBySlug[$row->slug]['read_time'] ?? 5);

                            $storedContent = $isJsonEnvelope
                                ? json_encode(array_merge($envelope, ['en' => $newHtml]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                                : $newHtml;

                            DB::table('blog_posts')
                                ->where('id', $row->id)
                                ->update([
                                    'content' => $storedContent,
                                    'read_time' => $newReadTime,
                                    'updated_at' => now(),
                                ]);
                        }
                    }
                }
            }
        }

        Cache::forget('site_settings_cache');
        Cache::forget('redirect_rules_active_map_v1');
        Cache::forget('blog_sidebar_categories_counts');
    }

    public function down(): void
    {
        // Intentionally non-destructive content & metadata optimization migration
    }
};
