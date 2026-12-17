<?php

use App\Http\Controllers\GoogleThingsToDoFeedController;
use App\Http\Controllers\SitemapController;
use App\Services\DynamicPricingTokenService;
use App\Services\SettingsService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Convert hardcoded AED price strings inside FAQs, Tour SEO metadata, and Homepage
     * SEO settings into dynamic pricing tokens ({{min_price}}, {{tier_price:...}},
     * {{addon_price:...}}) without altering any live tour_tiers or addon prices.
     */
    public function up(): void
    {
        $this->migrateFaqPricingToTokens();
        $this->migrateTourMetaPricingToTokens();
        $this->migrateSettingsPricingToTokens();
        $this->flushAllCaches();
    }

    public function down(): void
    {
        // Intentionally non-destructive: dynamic tokens remain active and resolve live prices.
    }

    private function migrateFaqPricingToTokens(): void
    {
        if (! Schema::hasTable('faqs')) {
            return;
        }

        $tourSlugByFaqId = [];
        if (Schema::hasTable('faq_assignments') && Schema::hasTable('tours')) {
            $assignments = DB::table('faq_assignments')
                ->join('tours', 'tours.id', '=', 'faq_assignments.entity_id')
                ->where('faq_assignments.entity_type', 'tour')
                ->get(['faq_assignments.faq_id', 'tours.slug']);

            foreach ($assignments as $a) {
                $tourSlugByFaqId[(int) $a->faq_id] = strtolower((string) $a->slug);
            }
        }

        $faqs = DB::table('faqs')->get(['id', 'category', 'question', 'answer']);

        foreach ($faqs as $faq) {
            $rawAnswer = (string) ($faq->answer ?? '');
            if ($rawAnswer === '') {
                continue;
            }

            $decoded = json_decode($rawAnswer, true);
            $isJson = is_array($decoded);
            $translations = $isJson ? $decoded : ['en' => $rawAnswer];

            $enAnswer = (string) ($translations['en'] ?? '');
            $category = strtolower((string) ($faq->category ?? ''));
            $tourSlug = $tourSlugByFaqId[(int) $faq->id] ?? '';
            $updated = false;

            // 1. Dubai City Tour package comparison FAQ
            if (
                $category === 'dubai-city-tour'
                || $tourSlug === 'dubai-city-tour'
                || (str_contains($enAnswer, 'Half-Day Dubai City Tour') && str_contains($enAnswer, 'Full-Day Dubai City Tour'))
            ) {
                if (isset($translations['en']) && ! str_contains($translations['en'], '{{tier_price:dubai-city-tour-')) {
                    $next = preg_replace('/\((?:AED\s*)?100\s+per\s+person/i', '({{tier_price:dubai-city-tour-half-day|AED 100}} per person', $translations['en']);
                    $next = preg_replace('/\((?:AED\s*)?400\s+per\s+vehicle/i', '({{tier_price:dubai-city-tour-half-day-private|AED 400}} per vehicle', (string) $next);
                    $next = preg_replace('/\((?:AED\s*)?(?:700|600)\s+per\s+vehicle/i', '({{tier_price:dubai-city-tour-full-day-private|AED 600}} per vehicle', (string) $next);
                    if ($next !== $translations['en']) {
                        $translations['en'] = $next;
                        $updated = true;
                    }
                }
                if (isset($translations['ar']) && ! str_contains($translations['ar'], '{{tier_price_num:dubai-city-tour-')) {
                    $next = str_replace(
                        ['(100 درهم', '(400 درهم', '(700 درهم', '(600 درهم'],
                        [
                            '({{tier_price_num:dubai-city-tour-half-day|100}} درهم',
                            '({{tier_price_num:dubai-city-tour-half-day-private|400}} درهم',
                            '({{tier_price_num:dubai-city-tour-full-day-private|600}} درهم',
                            '({{tier_price_num:dubai-city-tour-full-day-private|600}} درهم',
                        ],
                        $translations['ar']
                    );
                    if ($next !== $translations['ar']) {
                        $translations['ar'] = $next;
                        $updated = true;
                    }
                }
                foreach (['ru', 'es', 'it'] as $loc) {
                    if (isset($translations[$loc]) && ! str_contains($translations[$loc], '{{tier_price_num:dubai-city-tour-')) {
                        $next = str_replace(
                            ['(100 AED', '(400 AED', '(700 AED', '(600 AED'],
                            [
                                '({{tier_price_num:dubai-city-tour-half-day|100}} AED',
                                '({{tier_price_num:dubai-city-tour-half-day-private|400}} AED',
                                '({{tier_price_num:dubai-city-tour-full-day-private|600}} AED',
                                '({{tier_price_num:dubai-city-tour-full-day-private|600}} AED',
                            ],
                            $translations[$loc]
                        );
                        if ($next !== $translations[$loc]) {
                            $translations[$loc] = $next;
                            $updated = true;
                        }
                    }
                }
            }

            // 2. Abu Dhabi City Tour package comparison FAQ
            if (
                $category === 'abu-dhabi-city-tour'
                || $tourSlug === 'abu-dhabi-city-tour-from-dubai'
                || (str_contains($enAnswer, 'Abu Dhabi City Tour') && str_contains($enAnswer, 'Abu Dhabi Private Tour'))
            ) {
                if (isset($translations['en']) && ! str_contains($translations['en'], '{{tier_price:abu-dhabi-city-tour')) {
                    $next = preg_replace('/\((?:AED\s*)?130\s+per\s+person/i', '({{tier_price:abu-dhabi-city-tour|AED 130}} per person', $translations['en']);
                    $next = preg_replace('/\((?:AED\s*)?(?:750|700)\s+per\s+vehicle/i', '({{tier_price:abu-dhabi-city-tour-private|AED 700}} per vehicle', (string) $next);
                    if ($next !== $translations['en']) {
                        $translations['en'] = $next;
                        $updated = true;
                    }
                }
                if (isset($translations['ar']) && ! str_contains($translations['ar'], '{{tier_price_num:abu-dhabi-city-tour')) {
                    $next = str_replace(
                        ['(130 درهم', '(750 درهم', '(700 درهم'],
                        [
                            '({{tier_price_num:abu-dhabi-city-tour|130}} درهم',
                            '({{tier_price_num:abu-dhabi-city-tour-private|700}} درهم',
                            '({{tier_price_num:abu-dhabi-city-tour-private|700}} درهم',
                        ],
                        $translations['ar']
                    );
                    if ($next !== $translations['ar']) {
                        $translations['ar'] = $next;
                        $updated = true;
                    }
                }
                foreach (['ru', 'es', 'it'] as $loc) {
                    if (isset($translations[$loc]) && ! str_contains($translations[$loc], '{{tier_price_num:abu-dhabi-city-tour')) {
                        $next = str_replace(
                            ['(130 AED', '(750 AED', '(700 AED'],
                            [
                                '({{tier_price_num:abu-dhabi-city-tour|130}} AED',
                                '({{tier_price_num:abu-dhabi-city-tour-private|700}} AED',
                                '({{tier_price_num:abu-dhabi-city-tour-private|700}} AED',
                            ],
                            $translations[$loc]
                        );
                        if ($next !== $translations[$loc]) {
                            $translations[$loc] = $next;
                            $updated = true;
                        }
                    }
                }
            }

            // 3. Wooden Cruise & Yacht Dinner package comparison FAQ
            if (
                $category === 'dhow-cruise-dinner'
                || $tourSlug === 'dhow-cruise-catamaran-cruise-dinner-dubai'
                || (str_contains($enAnswer, 'Wooden Cruise Dinner') && str_contains($enAnswer, 'Yacht Dinner'))
            ) {
                if (isset($translations['en']) && ! str_contains($translations['en'], '{{tier_price:wooden-cruise-')) {
                    $next = str_replace(
                        [
                            '(AED 130 without transfer / AED 180 with pick & drop)',
                            '(AED 200 without transfer / AED 300 with pick & drop)',
                        ],
                        [
                            '({{tier_price:wooden-cruise-without-transfer|AED 130}} without transfer / {{tier_price:wooden-cruise-with-transfer|AED 180}} with pick & drop)',
                            '({{tier_price:catamaran-cruise-without-transfer|AED 200}} without transfer / {{tier_price:catamaran-cruise-with-transfer|AED 300}} with pick & drop)',
                        ],
                        $translations['en']
                    );
                    if ($next !== $translations['en']) {
                        $translations['en'] = $next;
                        $updated = true;
                    }
                }
                if (isset($translations['ar']) && ! str_contains($translations['ar'], '{{tier_price_num:wooden-cruise-')) {
                    $next = str_replace(
                        ['(130 درهم بدون توصيل / 180 درهم مع التوصيل)', '(200 درهم بدون توصيل / 300 درهم مع التوصيل)'],
                        [
                            '({{tier_price_num:wooden-cruise-without-transfer|130}} درهم بدون توصيل / {{tier_price_num:wooden-cruise-with-transfer|180}} درهم مع التوصيل)',
                            '({{tier_price_num:catamaran-cruise-without-transfer|200}} درهم بدون توصيل / {{tier_price_num:catamaran-cruise-with-transfer|300}} درهم مع التوصيل)',
                        ],
                        $translations['ar']
                    );
                    if ($next !== $translations['ar']) {
                        $translations['ar'] = $next;
                        $updated = true;
                    }
                }
                foreach (['ru', 'es', 'it'] as $loc) {
                    if (isset($translations[$loc]) && ! str_contains($translations[$loc], '{{tier_price_num:wooden-cruise-')) {
                        $next = str_replace(
                            ['130 AED', '180 AED', '200 AED', '300 AED'],
                            [
                                '{{tier_price_num:wooden-cruise-without-transfer|130}} AED',
                                '{{tier_price_num:wooden-cruise-with-transfer|180}} AED',
                                '{{tier_price_num:catamaran-cruise-without-transfer|200}} AED',
                                '{{tier_price_num:catamaran-cruise-with-transfer|300}} AED',
                            ],
                            $translations[$loc]
                        );
                        if ($next !== $translations[$loc]) {
                            $translations[$loc] = $next;
                            $updated = true;
                        }
                    }
                }
            }

            // 4. Morning Safari Quad Biking Addon FAQ
            if (isset($translations['en']) && str_contains($translations['en'], 'typically costs between AED 150 and AED 200')) {
                $translations['en'] = str_replace(
                    'typically costs between AED 150 and AED 200',
                    'starts from {{addon_price:quad-biking|AED 150}}',
                    $translations['en']
                );
                $updated = true;
            }

            if ($updated) {
                $encoded = $isJson
                    ? json_encode($translations, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    : (string) ($translations['en'] ?? $rawAnswer);

                DB::table('faqs')
                    ->where('id', $faq->id)
                    ->update(['answer' => $encoded, 'updated_at' => now()]);
            }
        }
    }

    private function migrateTourMetaPricingToTokens(): void
    {
        if (! Schema::hasTable('tours')) {
            return;
        }

        $tours = DB::table('tours')->get(['id', 'meta_title', 'meta_desc']);

        foreach ($tours as $tour) {
            $updates = [];

            foreach (['meta_title', 'meta_desc'] as $col) {
                $raw = (string) ($tour->{$col} ?? '');
                if ($raw === '') {
                    continue;
                }

                $decoded = json_decode($raw, true);
                $isJson = is_array($decoded);
                $map = $isJson ? $decoded : ['en' => $raw];
                $changed = false;

                foreach ($map as $loc => $val) {
                    if (! is_string($val) || $val === '' || str_contains($val, '{{min_price')) {
                        continue;
                    }

                    $next = $val;
                    if ($loc === 'en') {
                        $next = (string) preg_replace('/\b(From)\s+AED\s+[0-9,]+(?:\.[0-9]{1,2})?/i', '$1 {{min_price}}', $next);
                    } elseif ($loc === 'ar') {
                        $next = (string) preg_replace('/(ابتداءً من|من)\s+[0-9,]+(?:\.[0-9]{1,2})?\s*درهم/u', '$1 {{min_price_num}} درهم', $next);
                    } elseif ($loc === 'ru') {
                        $next = (string) preg_replace('/\b(от)\s+[0-9,]+(?:\.[0-9]{1,2})?\s*AED/iu', '$1 {{min_price_num}} AED', $next);
                    } elseif ($loc === 'es') {
                        $next = (string) preg_replace('/\b(Desde)\s+[0-9,]+(?:\.[0-9]{1,2})?\s*AED/iu', '$1 {{min_price_num}} AED', $next);
                    } elseif ($loc === 'it') {
                        $next = (string) preg_replace('/\b(Da)\s+[0-9,]+(?:\.[0-9]{1,2})?\s*AED/iu', '$1 {{min_price_num}} AED', $next);
                    }

                    if ($next !== $val) {
                        $map[$loc] = $next;
                        $changed = true;
                    }
                }

                if ($changed) {
                    $updates[$col] = $isJson
                        ? json_encode($map, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                        : (string) ($map['en'] ?? $raw);
                }
            }

            if ($updates !== []) {
                $updates['updated_at'] = now();
                DB::table('tours')->where('id', $tour->id)->update($updates);
            }
        }
    }

    private function migrateSettingsPricingToTokens(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $rows = DB::table('settings')
            ->where(function ($q) {
                $q->where('setting_key', 'like', 'seo_home_%')
                    ->orWhere('setting_key', 'seo_default_description');
            })
            ->get(['id', 'setting_key', 'setting_value']);

        foreach ($rows as $row) {
            $val = (string) ($row->setting_value ?? '');
            if ($val === '' || str_contains($val, '{{min_price') || str_contains($val, '{{site_min_price')) {
                continue;
            }

            $key = strtolower((string) $row->setting_key);
            $next = $val;

            if (str_ends_with($key, '_ar')) {
                $next = (string) preg_replace('/(من)\s+[0-9,]+(?:\.[0-9]{1,2})?\s*درهم/u', '$1 {{min_price_num:evening-desert-safari-dubai|79}} درهم', $next);
            } elseif (str_ends_with($key, '_ru')) {
                $next = (string) preg_replace('/\b(от)\s+[0-9,]+(?:\.[0-9]{1,2})?\s*AED/iu', '$1 {{min_price_num:evening-desert-safari-dubai|79}} AED', $next);
            } elseif (str_ends_with($key, '_es')) {
                $next = (string) preg_replace('/\b(desde)\s+[0-9,]+(?:\.[0-9]{1,2})?\s*AED/iu', '$1 {{min_price_num:evening-desert-safari-dubai|79}} AED', $next);
            } elseif (str_ends_with($key, '_it')) {
                $next = (string) preg_replace('/\b(da)\s+[0-9,]+(?:\.[0-9]{1,2})?\s*AED/iu', '$1 {{min_price_num:evening-desert-safari-dubai|79}} AED', $next);
            } else {
                $next = (string) preg_replace('/\b(from)\s+AED\s+[0-9,]+(?:\.[0-9]{1,2})?/i', '$1 {{min_price:evening-desert-safari-dubai|AED 79}}', $next);
            }

            if ($next !== $val) {
                DB::table('settings')
                    ->where('id', $row->id)
                    ->update(['setting_value' => $next, 'updated_at' => now()]);
            }
        }
    }

    private function flushAllCaches(): void
    {
        try {
            DynamicPricingTokenService::flushCache();
            app(SettingsService::class)->clearCache();
            Cache::forget('site_home_cache');
            Cache::forget('site_tours_header_cache');
            Cache::forget('site_llms_txt');
            Cache::forget('site_llms_full_txt');
            foreach (['en', 'ar', 'ru', 'es', 'it'] as $loc) {
                Cache::forget('site_home_general_faqs_v2_'.$loc);
                Cache::forget('site_active_tours_search_'.$loc);
                Cache::forget('site_search_modal_catalog_v4_'.$loc);
            }
            GoogleThingsToDoFeedController::flushCache();
            SitemapController::flushAllSitemapCaches();
        } catch (\Throwable) {
        }
    }
};
