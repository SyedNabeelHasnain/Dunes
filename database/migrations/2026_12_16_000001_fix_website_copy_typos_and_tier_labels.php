<?php

use App\Http\Controllers\GoogleThingsToDoFeedController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SyndicationFeedController;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableColumnMap = [
            'tiers' => ['name', 'display_name', 'description'],
            'tours' => ['name', 'short_description', 'description', 'meta_title', 'meta_description'],
            'addons' => ['name', 'description'],
            'faqs' => ['question', 'answer'],
            'itinerary' => ['title', 'description'],
            'content_items' => ['text', 'title', 'description'],
            'blog_posts' => ['title', 'subtitle', 'excerpt', 'content', 'meta_title', 'meta_desc'],
        ];

        $replacements = [
            '/\bNissan\s+petrol\b/i' => 'Nissan Patrol',
            '/\bat\s+At\s+The\s+Top\s+Burj\s+Khalifa\b/' => 'at the At The Top observation deck in Burj Khalifa',
        ];

        $changedRows = 0;

        DB::transaction(function () use ($tableColumnMap, $replacements, &$changedRows): void {
            foreach ($tableColumnMap as $table => $columns) {
                if (! Schema::hasTable($table)) {
                    continue;
                }

                $existingColumns = array_values(array_filter($columns, fn (string $col): bool => Schema::hasColumn($table, $col)));
                if ($existingColumns === [] || ! Schema::hasColumn($table, 'id')) {
                    continue;
                }

                $rows = DB::table($table)->select(array_merge(['id'], $existingColumns))->get();
                foreach ($rows as $row) {
                    $updates = [];
                    foreach ($existingColumns as $col) {
                        $original = $row->{$col};
                        if (! is_string($original) || $original === '') {
                            continue;
                        }

                        $updated = $original;
                        foreach ($replacements as $pattern => $replacement) {
                            $updated = (string) preg_replace($pattern, $replacement, $updated);
                        }

                        if ($updated !== $original) {
                            $updates[$col] = $updated;
                        }
                    }

                    if ($updates !== []) {
                        if (Schema::hasColumn($table, 'updated_at')) {
                            $updates['updated_at'] = now();
                        }
                        DB::table($table)->where('id', $row->id)->update($updates);
                        $changedRows++;
                    }
                }
            }
        });

        if ($changedRows > 0) {
            try {
                Cache::forget('site_tours_header_cache');
                Cache::forget('site_home_cache');
                Cache::forget('site_active_tours_search');
                Cache::forget('site_search_modal_catalog_v4');
                Cache::forget('site_llms_txt');
                Cache::forget('site_llms_full_txt');
                Cache::forget('syndication_current_tours_'.md5('__0'));
                Cache::forget(SyndicationFeedController::TOURS_CACHE_KEY);

                foreach (['en', 'ar', 'ru', 'es', 'it'] as $loc) {
                    Cache::forget('site_active_tours_search_'.$loc);
                    Cache::forget('site_search_modal_catalog_v4_'.$loc);
                }

                SitemapController::flushAllSitemapCaches();
                GoogleThingsToDoFeedController::flushCache();
            } catch (\Throwable) {
            }
        }
    }

    public function down(): void
    {
        // Non-destructive copy typo correction; no destructive rollback required.
    }
};
