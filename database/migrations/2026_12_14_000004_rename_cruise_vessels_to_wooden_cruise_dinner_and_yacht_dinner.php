<?php

use App\Http\Controllers\GoogleThingsToDoFeedController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SyndicationFeedController;
use App\Models\Tour;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tours') || ! Schema::hasTable('tiers')) {
            return;
        }

        $tourSlug = 'dhow-cruise-catamaran-cruise-dinner-dubai';
        $cruiseTour = DB::table('tours')->where('slug', $tourSlug)->first();

        // Complete NO-OP on empty SQLite RefreshDatabase test DBs or unrelated synthetic tours.
        if (! $cruiseTour) {
            return;
        }

        $loadJson = static function (string $relativePath): array {
            $full = database_path($relativePath);
            if (! File::exists($full)) {
                return [];
            }

            $decoded = json_decode(File::get($full), true);

            return is_array($decoded) ? $decoded : [];
        };

        $toursData = $loadJson('seeders/data/tours.json');
        $tiersData = $loadJson('seeders/data/tiers.json');
        $contentItemsData = $loadJson('seeders/data/content_items.json');
        $itinerariesData = $loadJson('seeders/data/itinerary.json');
        $faqsData = $loadJson('seeders/data/faqs.json');

        $tourSeed = null;
        foreach ($toursData as $t) {
            if (($t['slug'] ?? '') === $tourSlug) {
                $tourSeed = $t;
                break;
            }
        }

        $targetTierSlugs = [
            'wooden-cruise-without-transfer',
            'wooden-cruise-with-transfer',
            'catamaran-cruise-without-transfer',
            'catamaran-cruise-with-transfer',
            'catamaran-cruise-dubai-marina',
        ];
        $tiersBySlug = [];
        foreach ($tiersData as $tier) {
            $slug = (string) ($tier['slug'] ?? '');
            if (in_array($slug, $targetTierSlugs, true)) {
                $tiersBySlug[$slug] = $tier;
            }
        }

        $contentById = [];
        foreach ($contentItemsData as $ci) {
            $contentById[(int) $ci['id']] = $ci;
        }

        $itinStep2Seed = null;
        foreach ($itinerariesData as $it) {
            if ((int) ($it['tour_id'] ?? 0) === 7 && (int) ($it['priority'] ?? 0) === 2) {
                $itinStep2Seed = $it;
                break;
            }
        }

        $faqsById = [];
        foreach ($faqsData as $faq) {
            $faqsById[(int) $faq['id']] = $faq;
        }

        $now = now();
        $jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

        DB::transaction(function () use (
            $cruiseTour,
            $tourSlug,
            $tourSeed,
            $tiersBySlug,
            $contentById,
            $itinStep2Seed,
            $faqsById,
            $now,
            $jsonFlags
        ): void {
            // 1. Update Tour #7 title, descriptions & SEO meta (preserving slug, images, video & gallery!)
            if ($tourSeed) {
                $tourUpdates = ['updated_at' => $now];
                foreach (['name', 'short_desc', 'full_desc', 'meta_title', 'meta_desc', 'meta_keywords'] as $col) {
                    if (isset($tourSeed[$col]) && Schema::hasColumn('tours', $col)) {
                        $tourUpdates[$col] = is_array($tourSeed[$col])
                            ? json_encode($tourSeed[$col], $jsonFlags)
                            : $tourSeed[$col];
                    }
                }
                DB::table('tours')->where('id', $cruiseTour->id)->update($tourUpdates);
            }

            // 2. Update cruise tier labels across all 5 languages (preserving tier slugs & IDs for existing bookings!)
            foreach ($tiersBySlug as $slug => $tierSeed) {
                $existingTier = DB::table('tiers')->where('slug', $slug)->first();
                if (! $existingTier) {
                    continue;
                }

                DB::table('tiers')->where('id', $existingTier->id)->update([
                    'name' => json_encode($tierSeed['name'], $jsonFlags),
                    'display_name' => json_encode($tierSeed['display_name'], $jsonFlags),
                    'description' => json_encode($tierSeed['description'], $jsonFlags),
                    'updated_at' => $now,
                ]);
            }

            // 3. Update Tour #7 vessel-choice highlight content item (#274 or matched on tour_content)
            if (Schema::hasTable('content_items') && Schema::hasTable('tour_content') && isset($contentById[274])) {
                $ciSeed = $contentById[274];
                $ciPayload = [
                    'title' => json_encode($ciSeed['title'], $jsonFlags),
                    'description' => json_encode($ciSeed['description'], $jsonFlags),
                    'updated_at' => $now,
                ];

                $assignedIds = DB::table('tour_content')
                    ->where('tour_id', $cruiseTour->id)
                    ->pluck('content_id')
                    ->all();

                $matchedContentIds = [];
                if (! empty($assignedIds)) {
                    $candidates = DB::table('content_items')
                        ->whereIn('id', $assignedIds)
                        ->where('type', 'highlight')
                        ->get(['id', 'title', 'priority']);

                    foreach ($candidates as $cand) {
                        if (
                            (int) $cand->id === 274
                            || (int) $cand->priority === 1
                            || stripos((string) $cand->title, 'catamaran') !== false
                            || stripos((string) $cand->title, 'Wooden Cruise Dinner or Yacht Dinner') !== false
                        ) {
                            $matchedContentIds[] = (int) $cand->id;
                        }
                    }
                }

                if (empty($matchedContentIds) && DB::table('content_items')->where('id', 274)->exists()) {
                    $matchedContentIds[] = 274;
                }

                if (! empty($matchedContentIds)) {
                    DB::table('content_items')->whereIn('id', $matchedContentIds)->update($ciPayload);
                }
            }

            // 4. Update Tour #7 itinerary boarding step (priority 2 / 8:00 PM)
            if (Schema::hasTable('itineraries') && $itinStep2Seed) {
                DB::table('itineraries')
                    ->where('tour_id', $cruiseTour->id)
                    ->where('priority', 2)
                    ->update([
                        'title' => json_encode($itinStep2Seed['title'], $jsonFlags),
                        'description' => json_encode($itinStep2Seed['description'], $jsonFlags),
                        'updated_at' => $now,
                    ]);
            }

            // 5. Update general FAQ #9 and Tour #7 FAQs (priorities 1, 3, 6, 7 => seed IDs 61, 63, 66, 67)
            if (Schema::hasTable('faqs')) {
                if (isset($faqsById[9]) && DB::table('faqs')->where('id', 9)->exists()) {
                    DB::table('faqs')->where('id', 9)->update([
                        'question' => json_encode($faqsById[9]['question'], $jsonFlags),
                        'answer' => json_encode($faqsById[9]['answer'], $jsonFlags),
                        'updated_at' => $now,
                    ]);
                }

                $cruiseFaqPriorityToSeed = [
                    1 => 61,
                    3 => 63,
                    6 => 66,
                    7 => 67,
                ];
                foreach ($cruiseFaqPriorityToSeed as $prio => $seedFaqId) {
                    if (! isset($faqsById[$seedFaqId])) {
                        continue;
                    }
                    $faqSeed = $faqsById[$seedFaqId];
                    $payload = [
                        'question' => json_encode($faqSeed['question'], $jsonFlags),
                        'answer' => json_encode($faqSeed['answer'], $jsonFlags),
                        'updated_at' => $now,
                    ];

                    $updated = DB::table('faqs')
                        ->where('category', 'dhow-cruise-dinner')
                        ->where('priority', $prio)
                        ->update($payload);

                    if ($updated === 0 && DB::table('faqs')->where('id', $seedFaqId)->exists()) {
                        DB::table('faqs')->where('id', $seedFaqId)->update($payload);
                    }
                }
            }

            // 6. Update CMS menu_items label if any nav/footer item points to Tour #7 with legacy Catamaran text
            if (Schema::hasTable('menu_items') && $tourSeed) {
                $menuRows = DB::table('menu_items')
                    ->where('url', 'like', '%'.$tourSlug.'%')
                    ->get(['id', 'label']);

                foreach ($menuRows as $menu) {
                    if (stripos((string) $menu->label, 'catamaran') !== false || stripos((string) $menu->label, 'wooden cruise') !== false) {
                        DB::table('menu_items')->where('id', $menu->id)->update([
                            'label' => json_encode($tourSeed['name'], $jsonFlags),
                            'updated_at' => $now,
                        ]);
                    }
                }
            }

            // 7. Update seo_metadata secondary_keywords / OG overrides for Tour #7 if present
            if (Schema::hasTable('seo_metadata')) {
                $seoRow = DB::table('seo_metadata')
                    ->where('entity_type', Tour::class)
                    ->where('entity_id', $cruiseTour->id)
                    ->first();

                if ($seoRow) {
                    $seoUpdates = ['updated_at' => $now];
                    if (is_string($seoRow->secondary_keywords) && stripos($seoRow->secondary_keywords, 'catamaran') !== false) {
                        $seoUpdates['secondary_keywords'] = str_ireplace(
                            ['Dubai Marina catamaran dinner cruise', 'catamaran dinner cruise', 'catamaran cruise'],
                            ['Dubai Marina yacht dinner', 'yacht dinner', 'yacht dinner'],
                            $seoRow->secondary_keywords
                        );
                    }
                    foreach (['og_title', 'og_description', 'breadcrumb_label'] as $col) {
                        if (! empty($seoRow->{$col}) && (stripos((string) $seoRow->{$col}, 'catamaran') !== false || preg_match('/wooden cruise(?!\s+dinner)/i', (string) $seoRow->{$col}))) {
                            $replaced = str_ireplace(['Catamaran Cruise', 'Luxury Catamaran', 'Catamaran'], ['Yacht Dinner', 'Yacht Dinner', 'Yacht Dinner'], (string) $seoRow->{$col});
                            $replaced = preg_replace('/\bWooden Cruise(?!\s+Dinner)\b/i', 'Wooden Cruise Dinner', $replaced);
                            $seoUpdates[$col] = $replaced;
                        }
                    }
                    if (count($seoUpdates) > 1) {
                        DB::table('seo_metadata')->where('id', $seoRow->id)->update($seoUpdates);
                    }
                }
            }
        });

        // 8. Flush all public, menu, footer, search, FAQ, LLMs, sitemap, and feed caches
        try {
            Cache::forget('site_tours_header_cache');
            Cache::forget('site_home_cache');
            Cache::forget('footer_tours');
            Cache::forget('header_navigation_menu');
            Cache::forget('site_active_tours_search');
            Cache::forget('site_search_modal_catalog_v4');
            Cache::forget('site_llms_txt');
            Cache::forget('site_llms_full_txt');
            Cache::forget('syndication_current_tours_'.md5('__0'));
            Cache::forget(SyndicationFeedController::TOURS_CACHE_KEY);

            foreach (['en', 'ar', 'ru', 'es', 'it'] as $loc) {
                Cache::forget('site_active_tours_search_'.$loc);
                Cache::forget('site_search_modal_catalog_v4_'.$loc);
                Cache::forget('site_home_general_faqs_'.$loc);
                Cache::forget('site_home_general_faqs_v2_'.$loc);
            }

            SitemapController::flushAllSitemapCaches();
            GoogleThingsToDoFeedController::flushCache();
        } catch (\Throwable) {
        }
    }

    public function down(): void
    {
        // Copy and vessel label reconciliation is non-destructive; slugs and booking foreign keys remain unchanged.
    }
};
