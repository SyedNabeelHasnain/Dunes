<?php

namespace Tests\Feature;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\BlogPostFaq;
use App\Models\Category;
use App\Models\Setting;
use App\Models\Tier;
use App\Models\Tour;
use App\Models\User;
use App\Models\WikiArticle;
use App\Models\WikiPillar;
use App\Services\SettingsService;
use App\Services\SocialProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SeoSpeedMobileComprehensiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    /**
     * Count live rendered DOM elements excluding elements inside <template> tags.
     *
     * @return array{total: int, head_children: int, h1_count: int, heading_skips: array<int, string>, empty_headings: int, json_ld_errors: array<int, string>, json_ld_raw: array<int, string>}
     */
    private function inspectHtmlDom(string $html): array
    {
        libxml_use_internal_errors(true);
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();

        $xpath = new \DOMXPath($dom);

        // Live DOM node count excluding elements nested inside <template>
        $liveNodes = $xpath->query('//*[not(ancestor::template)]');
        $totalLive = $liveNodes ? $liveNodes->length : 0;

        // Direct <head> children count
        $headChildren = $xpath->query('/html/head/*');
        $headCount = $headChildren ? $headChildren->length : 0;

        // Heading outline (excluding headings inside <template>)
        $headings = $xpath->query('//*[(self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6) and not(ancestor::template)]');
        $h1Count = 0;
        $emptyHeadings = 0;
        $headingSkips = [];
        $prevLevel = 0;
        if ($headings) {
            foreach ($headings as $h) {
                $level = (int) substr(strtolower($h->nodeName), 1);
                if ($level === 1) {
                    $h1Count++;
                }
                $text = trim(preg_replace('/\s+/', ' ', (string) $h->textContent));
                if ($text === '') {
                    $emptyHeadings++;
                }
                if ($prevLevel > 0 && $level > $prevLevel + 1) {
                    $headingSkips[] = "h{$prevLevel}->h{$level} ({$text})";
                }
                $prevLevel = $level;
            }
        }

        // JSON-LD scripts
        $ldNodes = $xpath->query('//script[@type="application/ld+json"]');
        $jsonLdErrors = [];
        $jsonLdRaw = [];
        if ($ldNodes) {
            foreach ($ldNodes as $idx => $node) {
                $raw = trim((string) $node->textContent);
                $jsonLdRaw[] = $raw;
                if (str_contains($raw, '<?php') || str_contains($raw, '@context') === false) {
                    $jsonLdErrors[] = "Script #{$idx} missing @context or contains PHP code";
                }
                $decoded = json_decode($raw, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    $jsonLdErrors[] = "Script #{$idx} invalid JSON: ".json_last_error_msg();
                }
            }
        }

        return [
            'total' => $totalLive,
            'head_children' => $headCount,
            'h1_count' => $h1Count,
            'heading_skips' => $headingSkips,
            'empty_headings' => $emptyHeadings,
            'json_ld_errors' => $jsonLdErrors,
            'json_ld_raw' => $jsonLdRaw,
        ];
    }

    private function extractTitleAndDesc(string $html): array
    {
        preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $tm);
        preg_match('/<meta\s+name="description"\s+content="([^"]*)"/i', $html, $dm);

        return [
            'title' => html_entity_decode(trim($tm[1] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'description' => html_entity_decode(trim($dm[1] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        ];
    }

    public function test_core_public_routes_meet_dom_head_heading_schema_and_meta_standards(): void
    {
        $cat = Category::create(['name' => 'Desert Safaris', 'slug' => 'desert-safari', 'priority' => 1]);
        $tier1 = Tier::create(['name' => 'Standard', 'slug' => 'standard', 'display_name' => 'Standard Safari', 'priority' => 1, 'status' => 'active']);
        $tier2 = Tier::create(['name' => 'VIP', 'slug' => 'vip', 'display_name' => 'VIP Safari', 'priority' => 2, 'status' => 'active']);
        $tour = Tour::create([
            'category_id' => $cat->id,
            'name' => 'Evening Desert Safari Dubai',
            'slug' => 'evening-desert-safari-dubai',
            'duration' => '6 Hours',
            'rating' => 4.9,
            'review_count' => 1240,
            'short_desc' => 'Lahbab red dune bashing, camel riding, sandboarding, and BBQ dinner.',
            'meta_title' => 'Evening Desert Safari Dubai | Red Dunes & BBQ Dinner',
            'meta_desc' => 'Book Evening Desert Safari Dubai with 4x4 Lahbab dune bashing, camel ride, sandboarding & live BBQ dinner. Free hotel pickup!',
            'is_bestseller' => true,
            'is_featured' => true,
            'status' => 'active',
            'priority' => 1,
        ]);
        $tour->tiers()->attach($tier1->id, ['price' => 79, 'old_price' => 120]);
        $tour->tiers()->attach($tier2->id, ['price' => 149, 'old_price' => 220]);

        $blogCat = BlogCategory::create(['name' => 'Safari Tips', 'slug' => 'safari-tips']);
        $blogPost = BlogPost::create([
            'blog_category_id' => $blogCat->id,
            'title' => 'Best Time for Dubai Desert Safari in 2026',
            'slug' => 'best-time-dubai-desert-safari-2026',
            'excerpt' => 'Complete seasonal guide to Dubai desert weather, sunset hours, and Lahbab temperatures.',
            'content' => '<h2>Winter Desert Safari Months</h2><p>November to March brings ideal desert temperatures.</p>',
            'meta_title' => 'Best Time for Dubai Desert Safari (2026 Guide)',
            'meta_desc' => 'Discover the best months for a Dubai desert safari, sunset times, weather tips & packing advice from local guides.',
            'status' => 'published',
            'published_at' => now()->subDay(),
            'author_name' => 'Malik Tariq',
            'read_time' => 5,
        ]);
        BlogPostFaq::create([
            'post_id' => $blogPost->id,
            'question' => 'When is the coolest month for a Dubai desert safari?',
            'answer' => 'January and February are the coolest months, with evening temperatures around 16–22°C.',
            'sort_order' => 1,
        ]);

        $pillar = WikiPillar::create([
            'name' => 'Desert Safari Guide',
            'slug' => 'desert-safari-guide',
            'description' => 'Complete knowledge hub on Dubai desert safaris.',
            'status' => 'active',
            'priority' => 1,
        ]);
        WikiArticle::create([
            'pillar_id' => $pillar->id,
            'title' => 'Lahbab Red Dunes Overview',
            'slug' => 'lahbab-red-dunes-overview',
            'excerpt' => 'Why Lahbab red dunes are famous for high-crest dune bashing in Dubai.',
            'content' => '<h2>Geography of Lahbab</h2><p>Iron oxide gives Lahbab dunes their deep crimson glow.</p>',
            'meta_title' => 'Lahbab Red Dunes Dubai Guide | Dunes Wiki',
            'meta_description' => 'Explore Lahbab Red Dunes in Dubai: height, sandboarding slopes, 4x4 dune bashing safety & sunset views.',
            'status' => 'published',
        ]);

        // Clear any legacy long seed settings so our optimized controller defaults apply cleanly
        Setting::whereIn('setting_key', [
            'seo_home_title', 'seo_home_description',
            'seo_tours_title', 'seo_tours_description',
            'seo_blog_title', 'seo_blog_description',
            'seo_about_title', 'seo_about_description',
            'seo_contact_title', 'seo_contact_description',
            'seo_faq_title', 'seo_faq_description',
            'site_postal_code', 'social_youtube',
        ])->delete();
        app(SettingsService::class)->clearCache();

        $routes = [
            '/',
            '/tours',
            '/evening-desert-safari-dubai',
            '/blog',
            '/blog/best-time-dubai-desert-safari-2026',
            '/wiki',
            '/about',
            '/contact',
            '/faq',
            '/gallery',
            '/press-kit',
            '/dubai-desert-sunset-times',
            '/desert-safari-from-dubai-marina',
        ];

        foreach ($routes as $uri) {
            $resp = $this->get($uri);
            $resp->assertStatus(200, "Route {$uri} failed HTTP 200");
            $html = $resp->getContent();

            $meta = $this->extractTitleAndDesc($html);
            $this->assertNotEmpty($meta['title'], "Empty <title> on {$uri}");
            $this->assertLessThanOrEqual(62, mb_strlen($meta['title']), "Title too long on {$uri}: {$meta['title']}");
            $this->assertNotEmpty($meta['description'], "Empty meta description on {$uri}");
            $this->assertLessThanOrEqual(135, mb_strlen($meta['description']), "Meta description too long on {$uri}: {$meta['description']}");

            $dom = $this->inspectHtmlDom($html);
            $this->assertSame(1, $dom['h1_count'], "Expected strictly 1 H1 on {$uri}, got {$dom['h1_count']}");
            $this->assertSame(0, $dom['empty_headings'], "Found empty heading on {$uri}");
            $this->assertSame([], $dom['heading_skips'], "Heading skip(s) on {$uri}: ".implode(', ', $dom['heading_skips']));
            $this->assertSame([], $dom['json_ld_errors'], "JSON-LD error(s) on {$uri}: ".implode(', ', $dom['json_ld_errors']));
            $this->assertLessThanOrEqual(60, $dom['head_children'], "Too many <head> direct children ({$dom['head_children']}) on {$uri}");
            $this->assertLessThan(1500, $dom['total'], "Live DOM size ({$dom['total']}) exceeded 1,500 nodes on {$uri}");

            // Ensure no broken/forbidden schema patterns leak anywhere
            foreach ($dom['json_ld_raw'] as $rawJson) {
                $this->assertStringNotContainsString('ReturnInStore', $rawJson, "Invalid ReturnInStore found in JSON-LD on {$uri}");
                $this->assertStringNotContainsString('?video=', $rawJson, "Noindex ?video= embedUrl found in JSON-LD on {$uri}");
                $this->assertStringNotContainsString('?tier=', $rawJson, "Noindex ?tier= Offer.url found in JSON-LD on {$uri}");
                $this->assertStringNotContainsString('"postalCode": "00000"', $rawJson, "Dummy postalCode 00000 found in JSON-LD on {$uri}");
            }
        }

        // Verify Blade loop-variable metadata hijack is eliminated on index routes
        $blogHtml = $this->get('/blog')->getContent();
        $blogMeta = $this->extractTitleAndDesc($blogHtml);
        $this->assertStringNotContainsString('Best Time for Dubai Desert Safari (2026 Guide)', $blogMeta['title']);

        $wikiHtml = $this->get('/wiki')->getContent();
        $wikiMeta = $this->extractTitleAndDesc($wikiHtml);
        $this->assertStringNotContainsString('Lahbab Red Dunes Dubai Guide', $wikiMeta['title']);

        $locHtml = $this->get('/desert-safari-from-dubai-marina')->getContent();
        $locMeta = $this->extractTitleAndDesc($locHtml);
        $this->assertStringContainsString('Dubai Marina', $locMeta['title']);
    }

    public function test_social_profile_service_dynamically_wires_footer_contact_schema_and_twitter_meta(): void
    {
        Setting::updateOrCreate(['setting_key' => 'social_youtube'], ['setting_value' => 'https://www.youtube.com/@dunesdiscoverydubai']);
        Setting::updateOrCreate(['setting_key' => 'social_twitter'], ['setting_value' => 'https://x.com/dunesdubai']);
        Setting::updateOrCreate(['setting_key' => 'social_linkedin'], ['setting_value' => 'https://www.linkedin.com/company/dunes-discovery-tourism']);
        Setting::updateOrCreate(['setting_key' => 'twitter_handle'], ['setting_value' => '']);
        app(SettingsService::class)->clearCache();

        $all = app(SettingsService::class)->publicAll();
        $this->assertSame('@dunesdubai', SocialProfileService::getTwitterHandle($all));

        $homeHtml = $this->get('/')->getContent();
        $this->assertStringContainsString('https://www.youtube.com/@dunesdiscoverydubai', $homeHtml);
        $this->assertStringContainsString('https://x.com/dunesdubai', $homeHtml);
        $this->assertStringContainsString('https://www.linkedin.com/company/dunes-discovery-tourism', $homeHtml);
        $this->assertStringContainsString('<meta name="twitter:site" content="@dunesdubai">', $homeHtml);

        $contactHtml = $this->get('/contact')->getContent();
        $this->assertStringContainsString('https://www.youtube.com/@dunesdiscoverydubai', $contactHtml);
        $this->assertStringContainsString('https://x.com/dunesdubai', $contactHtml);
        $this->assertStringContainsString('https://www.linkedin.com/company/dunes-discovery-tourism', $contactHtml);

        // Clearing YouTube immediately removes it from rendered footer & schema
        Setting::updateOrCreate(['setting_key' => 'social_youtube'], ['setting_value' => '']);
        app(SettingsService::class)->clearCache();
        $homeAfterClear = $this->get('/')->getContent();
        $this->assertStringNotContainsString('https://www.youtube.com/@dunesdiscoverydubai', $homeAfterClear);
    }

    public function test_litespeed_cache_headers_purge_and_async_pageview_beacon(): void
    {
        // 1. Anonymous clean public GET receives public LiteSpeed cache header without Set-Cookie
        $homeResp = $this->get('/');
        $homeResp->assertStatus(200);
        $homeResp->assertHeader('X-LiteSpeed-Cache-Control', 'public, max-age=300');
        $this->assertNull($homeResp->headers->get('Set-Cookie'));

        // 2. Dynamic/form/UTM routes strictly bypass shared guest cache
        $contactResp = $this->get('/contact');
        $contactResp->assertStatus(200);
        $contactResp->assertHeader('X-LiteSpeed-Cache-Control', 'no-cache');

        $utmResp = $this->get('/?utm_source=google');
        $utmResp->assertStatus(200);
        $utmResp->assertHeader('X-LiteSpeed-Cache-Control', 'no-cache');

        // 3. Authenticated admin mutation automatically emits X-LiteSpeed-Purge: *
        $admin = User::factory()->create();
        $adminResp = $this->actingAs($admin)->post('/admin/clear-cache');
        $adminResp->assertHeader('X-LiteSpeed-Purge', '*');

        // 4. Async pageview telemetry endpoint responds cleanly
        $beaconResp = $this->postJson('/api/v1/telemetry/pageview', [
            'path' => '/tours',
            'referrer' => 'https://www.google.com/',
        ]);
        $beaconResp->assertStatus(200)->assertJsonStructure(['status']);
    }
}
