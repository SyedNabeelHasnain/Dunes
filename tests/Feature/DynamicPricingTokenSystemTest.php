<?php

namespace Tests\Feature;

use App\Models\Tour;
use App\Models\User;
use App\Services\AdLandingPageService;
use App\Services\DynamicPricingTokenService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DynamicPricingTokenSystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        DynamicPricingTokenService::flushCache();
    }

    public function test_token_service_resolves_tour_tier_addon_and_shared_slug_tokens_safely(): void
    {
        $svc = app(DynamicPricingTokenService::class);
        $dubaiTour = Tour::where('slug', 'dubai-city-tour')->firstOrFail();

        $this->assertSame('AED 100', $svc->resolve('{{min_price}}', $dubaiTour));
        $this->assertSame('100', $svc->resolve('{{min_price_num}}', $dubaiTour));
        $this->assertSame('AED 600', $svc->resolve('{{tier_price:dubai-city-tour-full-day-private}}'));
        $this->assertSame('600', $svc->resolve('{{tier_price_num:dubai-city-tour-full-day-private}}'));
        $this->assertSame('6', $svc->resolve('{{tier_guests:dubai-city-tour-full-day-private}}'));
        $this->assertSame('AED 700', $svc->resolve('{{tier_price:abu-dhabi-city-tour-private}}'));

        // Shared tier slug disambiguation (tour-slug@tier-slug)
        $this->assertSame('AED 199', $svc->resolve('{{tier_price:desert-safari-quad-biking-dubai@classic}}'));
        $this->assertSame('AED 599', $svc->resolve('{{tier_price:dune-buggy-rental-dubai@classic}}'));
        $this->assertSame('AED 899', $svc->resolve('{{tier_price:dune-buggy-rental-dubai@premium}}'));
        $this->assertSame('AED 1,299', $svc->resolve('{{tier_price:dune-buggy-rental-dubai@morning-desert-safari-private}}'));

        // Per-guest calculation for Overnight (798 / 2 = 399)
        $this->assertSame('AED 399', $svc->resolve('{{min_price_per_guest:overnight-desert-safari-dubai}}'));

        // Addon & global tokens
        $this->assertSame('AED 150', $svc->resolve('{{addon_price:quad-biking}}'));
        $this->assertSame('AED 79', $svc->resolve('{{site_min_price}}'));
        $this->assertSame('AED 79 - AED 2,394', $svc->resolve('{{price_range}}'));
        $this->assertSame(date('Y'), $svc->resolve('{{year}}'));

        // Graceful fallback for deleted/missing slugs (never leak raw pricing syntax)
        $this->assertSame('AED 250', $svc->resolve('{{tier_price:deleted-legacy-tier|AED 250}}'));
        $this->assertSame('', $svc->resolve('{{tier_price:deleted-legacy-tier}}'));

        // Non-pricing curly braces remain untouched
        $this->assertSame('Keep {{non_pricing_var}} intact', $svc->resolve('Keep {{non_pricing_var}} intact'));
    }

    public function test_migration_preserves_custom_live_prices_and_converts_legacy_hardcoded_copy_idempotently(): void
    {
        // Simulate production DB before migration: live tier price is 620, while legacy FAQ still says AED 700 & meta says AED 120
        $dubaiTour = Tour::where('slug', 'dubai-city-tour')->firstOrFail();
        $fullDayTierId = DB::table('tiers')->where('slug', 'dubai-city-tour-full-day-private')->value('id');
        DB::table('tour_tiers')
            ->where('tour_id', $dubaiTour->id)
            ->where('tier_id', $fullDayTierId)
            ->update(['price' => 620]);

        DB::table('tours')->where('id', $dubaiTour->id)->update([
            'meta_title' => json_encode([
                'en' => 'Dubai City Tour 2026 | Half & Full Day Sightseeing | From AED 120',
                'ar' => 'جولة مدينة دبي 2026 | معالم سياحية نصف يوم ويوم كامل | ابتداءً من 120 درهم',
            ], JSON_UNESCAPED_UNICODE),
        ]);

        $faqRow = DB::table('faqs')->where('category', 'dubai-city-tour')->where('priority', 1)->first();
        $this->assertNotNull($faqRow);
        DB::table('faqs')->where('id', $faqRow->id)->update([
            'answer' => json_encode([
                'en' => 'The Half-Day Dubai City Tour (AED 100 per person, ~4 hours) uses shared vehicle. Half-Day Dubai City Tour Private (AED 400 per vehicle, up to 6 guests). Full-Day Dubai City Tour Private (AED 700 per vehicle, up to 6 guests, ~8 hours).',
                'ar' => 'جولة دبي نصف يوم المشتركة (100 درهم/فرد). خاصة (400 درهم للسيارة). يوم كامل (700 درهم للسيارة).',
            ], JSON_UNESCAPED_UNICODE),
        ]);

        $migration = require database_path('migrations/2026_12_17_000001_convert_hardcoded_prices_to_dynamic_tokens.php');
        $migration->up();
        // Run twice to prove strict idempotency
        $migration->up();

        // Live custom price 620 MUST NOT be overwritten
        $this->assertEquals(
            620.0,
            (float) DB::table('tour_tiers')->where('tour_id', $dubaiTour->id)->where('tier_id', $fullDayTierId)->value('price')
        );

        // Stored FAQ & meta now hold dynamic tokens
        $updatedFaq = json_decode((string) DB::table('faqs')->where('id', $faqRow->id)->value('answer'), true);
        $this->assertStringContainsString('{{tier_price:dubai-city-tour-full-day-private|AED 600}}', $updatedFaq['en']);
        $this->assertStringContainsString('{{tier_price_num:dubai-city-tour-full-day-private|600}}', $updatedFaq['ar']);

        // Rendered page displays live 620 (NOT stale 700 and NOT stale 120) with zero raw tokens
        $res = $this->get('/dubai-city-tour');
        $res->assertOk();
        $html = $res->getContent();
        $this->assertStringContainsString('From AED 100', $html);
        $this->assertStringNotContainsString('From AED 120', $html);
        $this->assertStringContainsString('AED 620 per vehicle', $html);
        $this->assertStringNotContainsString('AED 700 per vehicle', $html);
        $this->assertStringNotContainsString('{{tier_price:', $html);
        $this->assertStringNotContainsString('{{min_price', $html);
    }

    public function test_public_pages_render_accurate_live_prices_labels_and_zero_raw_tokens(): void
    {
        $dubaiRes = $this->get('/dubai-city-tour')->assertOk();
        $dubaiHtml = $dubaiRes->getContent();
        $this->assertStringContainsString('From AED 100', $dubaiHtml);
        $this->assertStringContainsString('Full-Day Dubai City Tour Private (AED 600 per vehicle', $dubaiHtml);
        $this->assertStringNotContainsString('AED 700 per vehicle', $dubaiHtml);
        $this->assertStringContainsString('Explore More Dubai &amp; UAE Experiences', $dubaiHtml);
        $this->assertStringNotContainsString('Similar Desert Adventures', $dubaiHtml);

        $abuRes = $this->get('/abu-dhabi-city-tour-from-dubai')->assertOk();
        $abuHtml = $abuRes->getContent();
        $this->assertStringContainsString('From AED 130', $abuHtml);
        $this->assertStringContainsString('Abu Dhabi Private Tour (AED 700 per vehicle', $abuHtml);
        $this->assertStringNotContainsString('AED 750 per vehicle', $abuHtml);
        $this->assertStringContainsString('Explore More Dubai &amp; UAE Experiences', $abuHtml);
        $this->assertStringNotContainsString('Similar Desert Adventures', $abuHtml);

        $urlsToAudit = array_merge([
            '/',
            '/tours',
            '/faq',
            '/rate-card',
            '/evening-desert-safari-dubai',
            '/morning-desert-safari-dubai',
            '/overnight-desert-safari-dubai',
            '/desert-safari-quad-biking-dubai',
            '/dubai-city-tour',
            '/abu-dhabi-city-tour-from-dubai',
            '/dhow-cruise-catamaran-cruise-dinner-dubai',
            '/dune-buggy-rental-dubai',
            '/desert-safari-from-deira',
            '/desert-safari-from-bur-dubai',
            '/llms.txt',
            '/llms-full.txt',
        ], array_map(fn (string $s) => '/safari/'.$s, AdLandingPageService::slugs()));

        foreach ($urlsToAudit as $url) {
            $resp = $this->get($url);
            $resp->assertOk();
            $body = $resp->getContent();
            $this->assertDoesNotMatchRegularExpression(
                '/\{\{\s*(?:min_price|tour_min_price|site_min_price|site_max_price|price_range|tier_price|tier_old_price|tier_guests|tier_name|addon_price|year)/i',
                $body,
                "Raw pricing token leaked on {$url}"
            );
        }
    }

    public function test_admin_pricing_update_propagates_live_across_faqs_meta_schema_and_landing_pages(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);

        $eveningTour = Tour::where('slug', 'evening-desert-safari-dubai')->firstOrFail();
        $morningTour = Tour::where('slug', 'morning-desert-safari-dubai')->firstOrFail();
        $dubaiTour = Tour::where('slug', 'dubai-city-tour')->firstOrFail();
        $abuDhabiTour = Tour::where('slug', 'abu-dhabi-city-tour-from-dubai')->firstOrFail();

        $eveningClassicId = (int) DB::table('tiers')->where('slug', 'evening-safari-classic')->value('id');
        $morningPrivateId = (int) DB::table('tiers')->where('slug', 'morning-safari-private-4x4')->value('id');
        $dubaiFullPrivateId = (int) DB::table('tiers')->where('slug', 'dubai-city-tour-full-day-private')->value('id');
        $abuDhabiPrivateId = (int) DB::table('tiers')->where('slug', 'abu-dhabi-city-tour-private')->value('id');

        $this->actingAs($admin)->post(route('admin.pricing.update'), [
            'pricing' => [
                $eveningTour->id => [
                    $eveningClassicId => ['price' => 85, 'price_type' => 'per person', 'guest_count' => 1],
                ],
                $morningTour->id => [
                    $morningPrivateId => ['price' => 625, 'price_type' => 'per vehicle', 'guest_count' => 6],
                ],
                $dubaiTour->id => [
                    $dubaiFullPrivateId => ['price' => 645, 'price_type' => 'per vehicle', 'guest_count' => 6],
                ],
                $abuDhabiTour->id => [
                    $abuDhabiPrivateId => ['price' => 735, 'price_type' => 'per vehicle', 'guest_count' => 6],
                ],
            ],
        ])->assertRedirect(route('admin.pricing.index'));

        // Homepage title, meta description & Schema priceRange auto-update to AED 85
        $homeHtml = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('Dubai Desert Safari from AED 85', $homeHtml);
        $this->assertStringContainsString('"priceRange": "AED 85 - AED 2,394"', $homeHtml);

        // Dubai City Tour EN & AR FAQs auto-update to 645
        $dubaiEn = $this->get('/dubai-city-tour')->assertOk()->getContent();
        $this->assertStringContainsString('AED 645 per vehicle', $dubaiEn);
        $dubaiAr = $this->get('/ar/dubai-city-tour')->assertOk()->getContent();
        $this->assertStringContainsString('645 درهم', $dubaiAr);

        // Abu Dhabi Private FAQ auto-updates to 735
        $abuEn = $this->get('/abu-dhabi-city-tour-from-dubai')->assertOk()->getContent();
        $this->assertStringContainsString('AED 735 per vehicle', $abuEn);

        // Dedicated Google Ads landing pages & location hub pages auto-update too
        $this->get('/safari/evening')->assertOk()->assertSee('AED 85');
        $this->get('/safari/morning')->assertOk()->assertSee('AED 625');
        $this->get('/desert-safari-from-deira')->assertOk()->assertSee('AED 85');
    }
}
