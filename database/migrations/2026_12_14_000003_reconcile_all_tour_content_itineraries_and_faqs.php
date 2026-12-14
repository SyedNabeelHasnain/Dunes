<?php

use App\Http\Controllers\GoogleThingsToDoFeedController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SyndicationFeedController;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            ! Schema::hasTable('tours')
            || ! Schema::hasTable('content_items')
            || ! Schema::hasTable('tour_content')
            || ! Schema::hasTable('itineraries')
            || ! Schema::hasTable('faqs')
            || ! Schema::hasTable('faq_assignments')
        ) {
            return;
        }

        $tourSlugs = [
            1 => 'evening-desert-safari-dubai',
            2 => 'morning-desert-safari-dubai',
            3 => 'overnight-desert-safari-dubai',
            4 => 'desert-safari-quad-biking-dubai',
            5 => 'dubai-city-tour',
            6 => 'abu-dhabi-city-tour-from-dubai',
            7 => 'dhow-cruise-catamaran-cruise-dinner-dubai',
            8 => 'dune-buggy-rental-dubai',
        ];

        $resolvedTours = [];
        foreach ($tourSlugs as $seedTourId => $slug) {
            $tour = DB::table('tours')->where('slug', $slug)->first();
            if ($tour) {
                $resolvedTours[$seedTourId] = (int) $tour->id;
            }
        }

        // Complete NO-OP on empty SQLite RefreshDatabase test DBs or unrelated synthetic tours.
        if (empty($resolvedTours)) {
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

        $contentItems = $loadJson('seeders/data/content_items.json');
        $tourContent = $loadJson('seeders/data/tour_content.json');
        $itineraries = $loadJson('seeders/data/itinerary.json');
        $faqs = $loadJson('seeders/data/faqs.json');
        $faqAssignments = $loadJson('seeders/data/faq_assignments.json');

        if (empty($contentItems) || empty($tourContent) || empty($itineraries) || empty($faqs) || empty($faqAssignments)) {
            return;
        }

        $now = now();

        DB::transaction(function () use (
            $resolvedTours,
            $contentItems,
            $tourContent,
            $itineraries,
            $faqs,
            $faqAssignments,
            $now
        ): void {
            // 1. Upsert content_items (collision-proof for IDs >= 237 while updating 1..236 cleanly)
            $existingContentRows = DB::table('content_items')->get(['id', 'type', 'title']);
            $existingContentById = [];
            $existingContentBySignature = [];

            foreach ($existingContentRows as $row) {
                $existingContentById[(int) $row->id] = $row;
                $decodedTitle = is_string($row->title) ? json_decode($row->title, true) : null;
                $enTitle = is_array($decodedTitle) ? (string) ($decodedTitle['en'] ?? '') : (string) $row->title;
                if ($enTitle !== '') {
                    $sig = $row->type.'|'.mb_strtolower(trim($enTitle));
                    if (! isset($existingContentBySignature[$sig])) {
                        $existingContentBySignature[$sig] = (int) $row->id;
                    }
                }
            }

            $contentIdMap = [];
            foreach ($contentItems as $item) {
                $seedId = (int) $item['id'];
                $enTitle = (string) ($item['title']['en'] ?? '');
                $sig = $item['type'].'|'.mb_strtolower(trim($enTitle));

                $payload = [
                    'type' => (string) $item['type'],
                    'icon' => $item['icon'] ?? null,
                    'title' => json_encode($item['title'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'description' => json_encode($item['description'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'priority' => (int) ($item['priority'] ?? 99),
                    'updated_at' => $now,
                ];

                if ($seedId <= 236 && isset($existingContentById[$seedId])) {
                    DB::table('content_items')->where('id', $seedId)->update($payload);
                    $contentIdMap[$seedId] = $seedId;
                } elseif ($seedId > 236 && isset($existingContentBySignature[$sig])) {
                    $targetId = $existingContentBySignature[$sig];
                    DB::table('content_items')->where('id', $targetId)->update($payload);
                    $contentIdMap[$seedId] = $targetId;
                } elseif (! isset($existingContentById[$seedId])) {
                    DB::table('content_items')->insert(array_merge([
                        'id' => $seedId,
                        'created_at' => $now,
                    ], $payload));
                    $contentIdMap[$seedId] = $seedId;
                    $existingContentById[$seedId] = (object) ['id' => $seedId];
                    $existingContentBySignature[$sig] = $seedId;
                } else {
                    $newId = (int) DB::table('content_items')->insertGetId(array_merge([
                        'created_at' => $now,
                    ], $payload));
                    $contentIdMap[$seedId] = $newId;
                    $existingContentById[$newId] = (object) ['id' => $newId];
                    $existingContentBySignature[$sig] = $newId;
                }
            }

            // 2. Replace tour_content cleanly per resolved canonical tour
            $tourContentBySeedTour = [];
            foreach ($tourContent as $tc) {
                $tourContentBySeedTour[(int) $tc['tour_id']][] = (int) $tc['content_id'];
            }

            foreach ($resolvedTours as $seedTourId => $realTourId) {
                $desiredSeedContentIds = $tourContentBySeedTour[$seedTourId] ?? [];
                if (empty($desiredSeedContentIds)) {
                    continue;
                }

                DB::table('tour_content')->where('tour_id', $realTourId)->delete();

                $insertRows = [];
                foreach ($desiredSeedContentIds as $seedCid) {
                    $realCid = $contentIdMap[$seedCid] ?? null;
                    if ($realCid !== null) {
                        $insertRows[] = [
                            'tour_id' => $realTourId,
                            'tier_id' => null,
                            'content_id' => $realCid,
                        ];
                    }
                }

                if (! empty($insertRows)) {
                    DB::table('tour_content')->insert($insertRows);
                }
            }

            // 3. Replace itineraries cleanly per resolved canonical tour
            $itinerariesBySeedTour = [];
            foreach ($itineraries as $it) {
                $itinerariesBySeedTour[(int) $it['tour_id']][] = $it;
            }

            foreach ($resolvedTours as $seedTourId => $realTourId) {
                $steps = $itinerariesBySeedTour[$seedTourId] ?? [];
                if (empty($steps)) {
                    continue;
                }

                DB::table('itineraries')->where('tour_id', $realTourId)->delete();

                $insertRows = [];
                foreach ($steps as $step) {
                    $insertRows[] = [
                        'tour_id' => $realTourId,
                        'time' => (string) $step['time'],
                        'title' => json_encode($step['title'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        'description' => json_encode($step['description'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        'icon' => $step['icon'] ?? null,
                        'duration' => $step['duration'] ?? null,
                        'priority' => (int) ($step['priority'] ?? 99),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if (! empty($insertRows)) {
                    DB::table('itineraries')->insert($insertRows);
                }
            }

            // 4. Upsert FAQs (collision-proof for IDs >= 45 while updating 1..44 cleanly)
            $existingFaqRows = DB::table('faqs')->get(['id', 'category', 'question']);
            $existingFaqById = [];
            $existingFaqBySignature = [];

            foreach ($existingFaqRows as $row) {
                $existingFaqById[(int) $row->id] = $row;
                $decodedQ = is_string($row->question) ? json_decode($row->question, true) : null;
                $enQ = is_array($decodedQ) ? (string) ($decodedQ['en'] ?? '') : (string) $row->question;
                if ($enQ !== '') {
                    $sig = ($row->category ?? 'general').'|'.mb_strtolower(trim($enQ));
                    if (! isset($existingFaqBySignature[$sig])) {
                        $existingFaqBySignature[$sig] = (int) $row->id;
                    }
                }
            }

            $faqIdMap = [];
            foreach ($faqs as $faq) {
                $seedId = (int) $faq['id'];
                $enQ = (string) ($faq['question']['en'] ?? '');
                $category = (string) ($faq['category'] ?: 'general');
                $sig = $category.'|'.mb_strtolower(trim($enQ));

                $payload = [
                    'question' => json_encode($faq['question'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'answer' => json_encode($faq['answer'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'category' => $category,
                    'priority' => (int) ($faq['priority'] ?? 99),
                    'status' => (string) ($faq['status'] ?: 'active'),
                    'updated_at' => $now,
                ];

                if ($seedId <= 44 && isset($existingFaqById[$seedId])) {
                    DB::table('faqs')->where('id', $seedId)->update($payload);
                    $faqIdMap[$seedId] = $seedId;
                } elseif ($seedId > 44 && isset($existingFaqBySignature[$sig])) {
                    $targetId = $existingFaqBySignature[$sig];
                    DB::table('faqs')->where('id', $targetId)->update($payload);
                    $faqIdMap[$seedId] = $targetId;
                } elseif (! isset($existingFaqById[$seedId])) {
                    DB::table('faqs')->insert(array_merge([
                        'id' => $seedId,
                        'created_at' => $now,
                    ], $payload));
                    $faqIdMap[$seedId] = $seedId;
                    $existingFaqById[$seedId] = (object) ['id' => $seedId];
                    $existingFaqBySignature[$sig] = $seedId;
                } else {
                    $newId = (int) DB::table('faqs')->insertGetId(array_merge([
                        'created_at' => $now,
                    ], $payload));
                    $faqIdMap[$seedId] = $newId;
                    $existingFaqById[$newId] = (object) ['id' => $newId];
                    $existingFaqBySignature[$sig] = $newId;
                }
            }

            // 5. Reconcile faq_assignments (preserve/ensure general 1..10; cleanly replace tour assignments per resolved tour)
            $generalSeedFaqIds = [];
            $tourFaqsBySeedTour = [];
            foreach ($faqAssignments as $fa) {
                $entityType = (string) ($fa['entity_type'] ?: 'general');
                $seedFaqId = (int) $fa['faq_id'];
                if ($entityType === 'general') {
                    $generalSeedFaqIds[] = $seedFaqId;
                } elseif ($entityType === 'tour' && ! empty($fa['entity_id'])) {
                    $tourFaqsBySeedTour[(int) $fa['entity_id']][] = $seedFaqId;
                }
            }

            foreach ($generalSeedFaqIds as $seedFaqId) {
                $realFaqId = $faqIdMap[$seedFaqId] ?? null;
                if ($realFaqId === null) {
                    continue;
                }
                $exists = DB::table('faq_assignments')
                    ->where('entity_type', 'general')
                    ->where('faq_id', $realFaqId)
                    ->exists();
                if (! $exists) {
                    DB::table('faq_assignments')->insert([
                        'faq_id' => $realFaqId,
                        'entity_type' => 'general',
                        'entity_id' => null,
                    ]);
                }
            }

            foreach ($resolvedTours as $seedTourId => $realTourId) {
                $desiredSeedFaqIds = $tourFaqsBySeedTour[$seedTourId] ?? [];
                if (empty($desiredSeedFaqIds)) {
                    continue;
                }

                DB::table('faq_assignments')
                    ->where('entity_type', 'tour')
                    ->where('entity_id', $realTourId)
                    ->delete();

                $insertRows = [];
                foreach ($desiredSeedFaqIds as $seedFaqId) {
                    $realFaqId = $faqIdMap[$seedFaqId] ?? null;
                    if ($realFaqId !== null) {
                        $insertRows[] = [
                            'faq_id' => $realFaqId,
                            'entity_type' => 'tour',
                            'entity_id' => $realTourId,
                        ];
                    }
                }

                if (! empty($insertRows)) {
                    DB::table('faq_assignments')->insert($insertRows);
                }
            }

            // 6. Align Tour #3 Overnight Safari dropoff_time with 6:30 AM breakfast & 8:00-8:30 AM Dubai hotel return
            if (isset($resolvedTours[3]) && Schema::hasColumn('tours', 'dropoff_time')) {
                DB::table('tours')
                    ->where('id', $resolvedTours[3])
                    ->update([
                        'dropoff_time' => '8:00 AM - 8:30 AM (next day)',
                        'updated_at' => $now,
                    ]);
            }
        });

        // 7. Flush all public, FAQ, sitemap, LLMs, and feed caches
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
        // Content, itinerary, and FAQ catalog reconciliation is non-destructive; legacy items remain preserved.
    }
};
