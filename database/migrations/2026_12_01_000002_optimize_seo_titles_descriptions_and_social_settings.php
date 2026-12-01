<?php

use App\Services\SocialProfileService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        // 1. Update core SEO titles (50-60 chars), meta descriptions (110-130 chars),
        //    canonical address/social profiles, and seed configurable social platform keys.
        if (Schema::hasTable('settings')) {
            $seoSettings = [
                'seo_default_title' => 'Dunes Discovery Tourism | Dubai Desert Safari Tours',
                'seo_default_description' => 'Book Dubai desert safaris with Dunes Discovery Tourism: 4x4 Lahbab dunes, quad bikes, camel rides, VIP camps & live BBQ.',
                'seo_home_title' => 'Dubai Desert Safari from AED 79 (2026) | Dunes Discovery',
                'seo_home_description' => '4.9/5 rated Dubai desert safari from AED 79. Enjoy 4x4 Lahbab red dunes, camel rides, BBQ dinner & hotel pickup. Book now!',
                'seo_tours_title' => 'Dubai Desert Safari & City Tours (2026) | Dunes Discovery',
                'seo_tours_description' => 'Compare certified Dubai desert safaris, 1000cc dune buggies, quad bikes & dhow cruises. Instant voucher & free cancellation.',
                'seo_blog_title' => 'Dubai Desert Safari Blog & Guides (2026) | Dunes Discovery',
                'seo_blog_description' => 'Read local Dubai desert safari guides, packing checklists, safety tips, and UAE itinerary advice by licensed tour marshals.',
                'seo_about_title' => 'About Dunes Discovery Tourism | Licensed Dubai Operator',
                'seo_about_description' => 'Meet Dunes Discovery Tourism LLC, DET-licensed (#1430583) Dubai desert safari operator since 2018 with 25+ 4x4 Land Cruisers.',
                'seo_contact_title' => 'Contact Dunes Discovery Tourism | 24/7 Dubai Safari Desk',
                'seo_contact_description' => 'Contact Dunes Discovery Tourism in Dubai 24/7 via WhatsApp (+971 50 245 6056), phone, or email for instant safari bookings.',
                'seo_faq_title' => 'Dubai Desert Safari FAQs (2026) | Complete Traveler Guide',
                'seo_faq_description' => 'Get answers on Dubai desert safari dress code, pickup times, dune bashing safety, Halal BBQ dining, and 24h free cancellation.',
                'seo_rate_card_title' => 'Dubai Desert Safari Rate Card 2026 | Official Price List',
                'seo_rate_card_description' => 'View official rates for Dubai desert safaris, VIP majlis camps, 1000cc buggies, quad bikes, and private 4x4 transfers.',
                'seo_sunset_title' => 'Dubai Desert Sunset Times 2026 | Lahbab Golden Hour Guide',
                'seo_sunset_description' => 'Check monthly Dubai desert sunset times, golden hour photo windows, and evening safari schedules in the Lahbab Red Dunes.',
                'seo_press_title' => 'Official Press Kit & Media Assets (2026) | Dunes Discovery',
                'seo_press_description' => 'Download Dunes Discovery Tourism press assets, DET license #1430583 credentials, company fact sheet, and partner media kit.',
            ];

            foreach ($seoSettings as $key => $val) {
                DB::table('settings')->updateOrInsert(
                    ['setting_key' => $key],
                    ['setting_value' => $val, 'updated_at' => $now]
                );
            }

            // Fix placeholder address/postalCode & non-canonical / broken 404 social URLs
            $addr = DB::table('settings')->where('setting_key', 'site_address')->value('setting_value');
            if (! $addr || trim((string) $addr) === 'Dubai, United Arab Emirates') {
                DB::table('settings')->updateOrInsert(
                    ['setting_key' => 'site_address'],
                    ['setting_value' => 'Al Fahidi, Bur Dubai, Dubai, United Arab Emirates', 'updated_at' => $now]
                );
            }

            $postal = DB::table('settings')->where('setting_key', 'site_postal_code')->value('setting_value');
            if ($postal === '00000') {
                DB::table('settings')->where('setting_key', 'site_postal_code')->update([
                    'setting_value' => '',
                    'updated_at' => $now,
                ]);
            }

            $yt = (string) DB::table('settings')->where('setting_key', 'social_youtube')->value('setting_value');
            if (stripos($yt, 'youtube.com/@dunesdiscoverytourism') !== false) {
                // Remove verified HTTP 404 channel URL until a live YouTube channel is configured in Admin Settings
                DB::table('settings')->where('setting_key', 'social_youtube')->update([
                    'setting_value' => '',
                    'updated_at' => $now,
                ]);
            }

            $ta = (string) DB::table('settings')->where('setting_key', 'social_tripadvisor')->value('setting_value');
            if ($ta === '' || stripos($ta, 'UserReviewEdit') !== false) {
                DB::table('settings')->updateOrInsert(
                    ['setting_key' => 'social_tripadvisor'],
                    ['setting_value' => SocialProfileService::CANONICAL_TRIPADVISOR_URL, 'updated_at' => $now]
                );
            }

            $googleUrl = (string) DB::table('settings')->where('setting_key', 'social_google')->value('setting_value');
            if ($googleUrl === '' || stripos($googleUrl, 'writereview') !== false) {
                $cid = preg_replace('/[^0-9]/', '', (string) DB::table('settings')->where('setting_key', 'google_cid')->value('setting_value')) ?: '14154142641213989346';
                DB::table('settings')->updateOrInsert(
                    ['setting_key' => 'social_google'],
                    ['setting_value' => 'https://maps.google.com/?cid=' . $cid, 'updated_at' => $now]
                );
            }

            // Ensure all configurable social platform keys exist (blank until admin enters live URLs)
            foreach (['social_twitter', 'social_linkedin', 'social_pinterest', 'social_snapchat', 'social_threads'] as $socialKey) {
                if (! DB::table('settings')->where('setting_key', $socialKey)->exists()) {
                    DB::table('settings')->insert([
                        'setting_key' => $socialKey,
                        'setting_value' => '',
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        // 2. Optimize active Tours EN meta_title (50-60 chars) & meta_desc (110-130 chars)
        if (Schema::hasTable('tours')) {
            $tourMetaMap = [
                'evening-desert-safari-dubai' => [
                    'title' => 'Evening Desert Safari Dubai 2026 | From AED 79 | Dunes',
                    'desc' => 'Book #1 Evening Desert Safari Dubai from AED 79: Lahbab 4x4 dune bashing, camel ride, sandboarding, BBQ buffet & 3 shows.',
                ],
                'morning-desert-safari-dubai' => [
                    'title' => 'Morning Desert Safari Dubai 2026 | From AED 140 | Dunes',
                    'desc' => 'Enjoy a Morning Desert Safari in Dubai red dunes with 4x4 dune bashing, sandboarding, camel ride & hotel pickup.',
                ],
                'overnight-desert-safari-dubai' => [
                    'title' => 'Overnight Desert Safari Dubai 2026 | Stargazing & Camp',
                    'desc' => 'Sleep under Arabian stars on our Overnight Desert Safari Dubai with 4x4 dune bashing, BBQ dinner, Bedouin tent & breakfast.',
                ],
                'desert-safari-quad-biking-dubai' => [
                    'title' => 'Desert Safari with Quad Biking Dubai 2026 | Red Dunes',
                    'desc' => 'Ride an open-desert quad bike on Lahbab red dunes plus 4x4 dune bashing, camel ride, BBQ dinner & live Dubai camp shows.',
                ],
                'dubai-city-tour' => [
                    'title' => 'Dubai City Tour 2026 | Burj Khalifa, Marina & Old Dubai',
                    'desc' => 'Explore Old and Modern Dubai with guided stops at Burj Khalifa, Palm Jumeirah, Dubai Marina, Al Fahidi & Gold Souk.',
                ],
                'abu-dhabi-city-tour-from-dubai' => [
                    'title' => 'Abu Dhabi City Tour from Dubai 2026 | Grand Mosque Tour',
                    'desc' => 'Full-day Abu Dhabi tour from Dubai visiting Sheikh Zayed Grand Mosque, Louvre Abu Dhabi, Corniche & Qasr Al Watan.',
                ],
                'dhow-cruise-catamaran-cruise-dinner-dubai' => [
                    'title' => 'Dubai Marina Dhow Dinner Cruise 2026 | Buffet & Views',
                    'desc' => 'Sail Dubai Marina on a luxury dhow or catamaran cruise with 5-star buffet dinner, upper-deck skyline views & live shows.',
                ],
                'dune-buggy-rental-dubai' => [
                    'title' => 'Dune Buggy Rental Dubai 2026 | 1000cc Can-Am Red Dunes',
                    'desc' => 'Drive a 1000cc Can-Am Maverick or Polaris dune buggy across Dubai red dunes with safety gear, marshal & 4x4 pickup.',
                ],
            ];

            foreach (DB::table('tours')->get(['id', 'slug', 'meta_title', 'meta_desc']) as $tour) {
                $target = $tourMetaMap[$tour->slug] ?? null;
                $newTitleEn = $target['title'] ?? $this->tightenText($this->extractLocale($tour->meta_title, 'en'), 60);
                $newDescEn = $target['desc'] ?? $this->tightenText($this->extractLocale($tour->meta_desc, 'en'), 130);

                $updates = [];
                if ($newTitleEn !== '') {
                    $updates['meta_title'] = $this->setLocaleValue($tour->meta_title, 'en', $newTitleEn);
                }
                if ($newDescEn !== '') {
                    $updates['meta_desc'] = $this->setLocaleValue($tour->meta_desc, 'en', $newDescEn);
                }
                if (! empty($updates)) {
                    $updates['updated_at'] = $now;
                    DB::table('tours')->where('id', $tour->id)->update($updates);
                }
            }
        }

        // 3. Optimize Wiki Articles EN meta_title (50-60 chars) & meta_desc (110-130 chars)
        if (Schema::hasTable('wiki_articles')) {
            $wikiMetaMap = [
                'lahbab-red-dunes-geology-guide' => [
                    'title' => 'Lahbab Red Dunes Geology & Sand Guide | Dubai Wiki',
                    'desc' => 'Discover why Lahbab red dunes glow crimson: iron-oxide geology, dune elevation, and tips from licensed Dubai marshals.',
                ],
                'dune-bashing-physics-safety-mechanics' => [
                    'title' => 'Dune Bashing Physics & Tire Pressure Guide | Dubai Wiki',
                    'desc' => 'Learn how 12-15 PSI tire deflation, Land Cruiser roll cages, and cresting mechanics keep Dubai dune bashing safe.',
                ],
                'dune-buggy-vs-quad-bike-guide' => [
                    'title' => 'Dune Buggy vs Quad Bike Dubai: Safety & Power Guide',
                    'desc' => 'Compare 1000cc Can-Am dune buggies vs ATV quad bikes in Dubai: roll cages, age rules, comfort, and best terrain.',
                ],
                'pregnancy-back-issues-desert-safari-advisory' => [
                    'title' => 'Dubai Desert Safari Safety: Pregnancy & Back Advisory',
                    'desc' => 'Official marshal health guide for pregnant guests, seniors, and back conditions: safe camp-only desert safari options.',
                ],
                'arabic-gahwa-coffee-dates-ceremony' => [
                    'title' => 'Emirati Gahwa Coffee & Dates Etiquette | Dubai Wiki',
                    'desc' => 'Learn traditional Emirati Arabic coffee (Gahwa) spices, finjan cup etiquette, and Bedouin hospitality in Dubai.',
                ],
                'arabian-oryx-desert-conservation-guide' => [
                    'title' => 'Arabian Oryx in Dubai: Conservation & Spotting Guide',
                    'desc' => 'Explore the recovery of the Arabian Oryx in Dubai, desert survival biology, and ethical wildlife spotting in the UAE.',
                ],
                'dubai-desert-safari-seasons-weather-packing-guide' => [
                    'title' => 'Best Season & Packing Guide for Dubai Desert Safari',
                    'desc' => 'Month-by-month Dubai desert weather, winter vs summer temperatures, and what to wear for evening and morning safaris.',
                ],
            ];

            $wikiDescCol = Schema::hasColumn('wiki_articles', 'meta_description')
                ? 'meta_description'
                : (Schema::hasColumn('wiki_articles', 'meta_desc') ? 'meta_desc' : null);

            if ($wikiDescCol !== null) {
                foreach (DB::table('wiki_articles')->get(['id', 'slug', 'meta_title', $wikiDescCol]) as $art) {
                    $target = $wikiMetaMap[$art->slug] ?? null;
                    $rawDesc = $art->{$wikiDescCol} ?? null;
                    $newTitleEn = $target['title'] ?? $this->tightenText($this->extractLocale($art->meta_title, 'en'), 60);
                    $newDescEn = $target['desc'] ?? $this->tightenText($this->extractLocale($rawDesc, 'en'), 130);

                    $updates = [];
                    if ($newTitleEn !== '') {
                        $updates['meta_title'] = $this->setLocaleValue($art->meta_title, 'en', $newTitleEn);
                    }
                    if ($newDescEn !== '') {
                        $updates[$wikiDescCol] = $this->setLocaleValue($rawDesc, 'en', $newDescEn);
                    }
                    if (! empty($updates)) {
                        $updates['updated_at'] = $now;
                        DB::table('wiki_articles')->where('id', $art->id)->update($updates);
                    }
                }
            }
        }

        // 4. Optimize Blog Posts EN meta_title (<= 60 chars), meta_desc (105-130 chars),
        //    and strip duplicate legacy Bootstrap FAQ accordions when structured blog_post_faqs exist.
        if (Schema::hasTable('blog_posts')) {
            $postIdsWithFaqs = Schema::hasTable('blog_post_faqs')
                ? DB::table('blog_post_faqs')->distinct()->pluck('post_id')->flip()->all()
                : [];

            foreach (DB::table('blog_posts')->get(['id', 'title', 'meta_title', 'meta_desc', 'content']) as $post) {
                $updates = [];

                $enTitle = $this->extractLocale($post->meta_title, 'en') ?: $this->extractLocale($post->title, 'en');
                if ($enTitle !== '' && mb_strlen($enTitle, 'UTF-8') > 60) {
                    $updates['meta_title'] = $this->setLocaleValue($post->meta_title ?: $post->title, 'en', $this->tightenTitle($enTitle, 60));
                }

                $enDesc = $this->extractLocale($post->meta_desc, 'en');
                if ($enDesc !== '' && mb_strlen($enDesc, 'UTF-8') > 130) {
                    $updates['meta_desc'] = $this->setLocaleValue($post->meta_desc, 'en', $this->tightenText($enDesc, 130));
                }

                // Remove duplicate embedded FAQ accordion from body HTML ONLY if structured blog_post_faqs already exist
                if (isset($postIdsWithFaqs[$post->id]) && ! empty($post->content)) {
                    $cleanedContent = $this->stripLegacyBootstrapFaqFromJsonOrString((string) $post->content);
                    if ($cleanedContent !== (string) $post->content) {
                        $updates['content'] = $cleanedContent;
                    }
                }

                if (! empty($updates)) {
                    $updates['updated_at'] = $now;
                    DB::table('blog_posts')->where('id', $post->id)->update($updates);
                }
            }
        }

        Cache::forget('site_settings_cache');
        Cache::forget('site_home_cache');
        Cache::forget('site_tours_header_cache');
        Cache::forget('site_home_reviews_feed');
        Cache::forget('seo_resolver_templates_v1');
        Cache::forget('seo_resolver_pages_slug_map_v1');
    }

    public function down(): void
    {
        // Forward-only SEO & metadata normalization migration
    }

    protected function extractLocale(?string $raw, string $locale): string
    {
        if ($raw === null || trim($raw) === '') {
            return '';
        }
        $trimmed = trim($raw);
        if (str_starts_with($trimmed, '{') && str_ends_with($trimmed, '}')) {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                return trim((string) ($decoded[$locale] ?? ''));
            }
        }

        return $locale === 'en' ? $trimmed : '';
    }

    protected function setLocaleValue(?string $raw, string $locale, string $newValue): string
    {
        $trimmed = trim((string) $raw);
        if (str_starts_with($trimmed, '{') && str_ends_with($trimmed, '}')) {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                $decoded[$locale] = $newValue;

                return json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: $newValue;
            }
        }

        return $newValue;
    }

    protected function tightenTitle(string $text, int $max): string
    {
        $clean = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        if (mb_strlen($clean, 'UTF-8') <= $max) {
            return $clean;
        }

        // First try dropping trailing pipe segments cleanly ("A | B | C" -> "A | B")
        if (str_contains($clean, ' | ')) {
            $parts = array_map('trim', explode(' | ', $clean));
            while (count($parts) > 1 && mb_strlen(implode(' | ', $parts), 'UTF-8') > $max) {
                array_pop($parts);
            }
            $joined = implode(' | ', $parts);
            if (mb_strlen($joined, 'UTF-8') >= 35 && mb_strlen($joined, 'UTF-8') <= $max) {
                return $joined;
            }
        }

        return $this->tightenText($clean, $max, false);
    }

    protected function tightenText(string $text, int $max, bool $addPeriod = true): string
    {
        $clean = trim(preg_replace('/\s+/u', ' ', strip_tags($text)) ?? $text);
        if (mb_strlen($clean, 'UTF-8') <= $max) {
            return $clean;
        }

        $budget = $addPeriod ? ($max - 1) : $max;
        $slice = mb_substr($clean, 0, $budget, 'UTF-8');
        $lastSpace = mb_strrpos($slice, ' ', 0, 'UTF-8');
        if ($lastSpace !== false && $lastSpace >= (int) ($budget * 0.6)) {
            $slice = mb_substr($slice, 0, $lastSpace, 'UTF-8');
        }
        $slice = rtrim($slice, " ,;:-–—|&/");

        if ($addPeriod && ! preg_match('/[.!?]$/u', $slice)) {
            $slice .= '.';
        }

        return $slice;
    }

    protected function stripLegacyBootstrapFaqFromJsonOrString(string $raw): string
    {
        $trimmed = trim($raw);
        if (str_starts_with($trimmed, '{') && str_ends_with($trimmed, '}')) {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                $changed = false;
                foreach ($decoded as $loc => $html) {
                    if (is_string($html)) {
                        $stripped = $this->stripLegacyBootstrapFaqHtml($html);
                        if ($stripped !== $html) {
                            $decoded[$loc] = $stripped;
                            $changed = true;
                        }
                    }
                }

                return $changed ? (json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: $raw) : $raw;
            }
        }

        return $this->stripLegacyBootstrapFaqHtml($raw);
    }

    protected function stripLegacyBootstrapFaqHtml(string $html): string
    {
        if (stripos($html, 'accordion-header') === false) {
            return $html;
        }

        // Remove legacy <h2>Frequently Asked Questions</h2> immediately followed by <div class="accordion ...">...</div>
        $pattern = '#<h2[^>]*>\s*Frequently\s+Asked\s+Questions\s*</h2>\s*<div[^>]*class="[^"]*\baccordion\b[^"]*"[^>]*>.*?(?=<h2\b|$)#is';
        $result = preg_replace($pattern, '', $html, 1);

        return is_string($result) ? trim($result) : $html;
    }
};
