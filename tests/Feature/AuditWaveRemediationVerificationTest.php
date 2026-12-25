<?php

namespace Tests\Feature;

use App\Http\Controllers\SitemapController;
use App\Http\Middleware\SetLocale;
use App\Models\Addon;
use App\Models\Booking;
use App\Models\Language;
use App\Models\Setting;
use App\Models\Tier;
use App\Models\Tour;
use App\Services\QrCodeService;
use App\Services\SettingsService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuditWaveRemediationVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_voucher_view_and_pdf_use_local_base64_svg_qr_without_external_qrserver(): void
    {
        $tour = Tour::create([
            'name' => 'Evening Desert Safari Dubai',
            'slug' => 'evening-safari-qr-verify',
            'status' => 'active',
        ]);
        $tier = Tier::create([
            'name' => 'Premium VIP',
            'slug' => 'premium-vip-qr-verify',
            'status' => 'active',
        ]);

        $reference = 'DDT-QR-VERIFY-9001';
        $booking = Booking::create([
            'reference' => $reference,
            'tour_id' => $tour->id,
            'tier_id' => $tier->id,
            'tour_name' => $tour->name,
            'tier_name' => $tier->name,
            'tour_date' => now()->addDays(2)->toDateString(),
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'payment_method' => 'full',
            'name' => 'Elena Vance',
            'email' => 'elena@example.com',
            'phone' => '+971501234567',
            'pickup_location' => 'Downtown Dubai',
            'adults' => 2,
            'children' => 0,
            'infants' => 0,
            'subtotal' => 198.00,
            'total' => 198.00,
            'payment_amount' => 198.00,
            'balance_due' => 0.00,
        ]);

        try {
            $voucherResp = $this->get('/booking/'.$reference.'/voucher');
            $voucherResp->assertOk();
            $voucherHtml = $voucherResp->getContent();
            $this->assertStringContainsString('data:image/svg+xml;base64,', $voucherHtml);
            $this->assertStringNotContainsString('api.qrserver.com', $voucherHtml);

            $pdfResp = $this->get('/booking/'.$reference.'/ticket-pdf');
            $pdfResp->assertOk();
            $this->assertStringContainsString('application/pdf', strtolower((string) $pdfResp->headers->get('Content-Type')));
            $pdfBody = $pdfResp->getContent();
            $this->assertStringStartsWith('%PDF-', $pdfBody);
            $this->assertGreaterThan(500, strlen($pdfBody));

            // Render PDF Blade view directly with QrCodeService output to confirm zero external QR dependency
            $qrUri = app(QrCodeService::class)->generateDataUri(route('booking.voucher', ['reference' => $reference]), 140, 1);
            $pdfHtml = view('booking.ticket-pdf', [
                'booking' => $booking->load(['addons', 'tier', 'tour']),
                'qrCodeUrl' => $qrUri,
                'qrSvg' => null,
            ])->render();
            $this->assertStringContainsString('data:image/svg+xml;base64,', $pdfHtml);
            $this->assertStringNotContainsString('api.qrserver.com', $pdfHtml);
        } finally {
            @unlink(storage_path('app/vouchers/'.$reference.'.pdf'));
        }
    }

    public function test_booking_controller_enforces_adult_cap_idempotency_dubai_date_and_live_custom_safari_price(): void
    {
        Mail::fake();

        Setting::updateOrCreate(['setting_key' => 'email_verification_required'], ['setting_value' => '0']);
        app(SettingsService::class)->clearCache();

        $tour = Tour::find(1);
        if (! $tour) {
            DB::table('tours')->insert([
                'id' => 1,
                'name' => json_encode(['en' => 'Evening Desert Safari Dubai']),
                'slug' => 'evening-desert-safari-dubai',
                'status' => 'active',
                'priority' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $tour = Tour::findOrFail(1);
        } else {
            $tour->update(['status' => 'active']);
        }

        $premiumTier = Tier::updateOrCreate(
            ['slug' => 'evening-safari-premium'],
            ['name' => 'Evening Safari Premium', 'display_name' => 'Premium VIP', 'status' => 'active', 'priority' => 2]
        );
        DB::table('tour_tiers')->updateOrInsert(
            ['tour_id' => $tour->id, 'tier_id' => $premiumTier->id],
            ['price' => 99.00, 'old_price' => 130.00, 'price_type' => 'per person']
        );

        $basePayload = [
            'tour_id' => $tour->id,
            'tier_id' => $premiumTier->id,
            'date' => now('Asia/Dubai')->addDays(3)->toDateString(),
            'adults' => 2,
            'children' => 0,
            'infants' => 0,
            'location' => 'Dubai Marina Hotel',
            'name' => 'Omar Al Mansoor',
            'email' => 'omar.audit@example.com',
            'phone' => '+971501112233',
            'payment_method' => 'cash',
        ];

        // 1. Adults > 100 returns clean 422 validation error (never MySQL DECIMAL 500)
        $this->postJson('/api/v1/booking/checkout', array_merge($basePayload, ['adults' => 101]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['adults']);

        // 2. Custom Safari Builder resolves live DB price (99.00 x 2 = 198.00), stamps DDT + Asia/Dubai ymd, and enforces idempotency
        $customPayload = array_merge($basePayload, [
            'is_custom_builder' => 1,
            'idempotency_key' => 'idem-wave-verify-001',
            'custom_quote_data' => json_encode([
                'base_key' => 'evening_premium',
                'base_name' => 'Premium VIP Evening Safari',
                'transfer_key' => 'shared_4x4',
                'sports_key' => 'none',
                'addons' => [],
            ]),
        ]);

        $first = $this->postJson('/api/v1/booking/checkout', $customPayload)
            ->assertOk()
            ->assertJson(['success' => true]);

        $ref = (string) $first->json('reference');
        $expectedPrefix = 'DDT'.now('Asia/Dubai')->format('ymd');
        $this->assertStringStartsWith($expectedPrefix, $ref);

        $this->assertDatabaseCount('bookings', 1);
        $booking = Booking::where('reference', $ref)->firstOrFail();
        $this->assertEquals(198.00, (float) $booking->subtotal);
        $this->assertEquals(198.00, (float) $booking->total);

        // 3. Replaying the exact same idempotency_key returns existing booking without creating duplicates
        $replay = $this->postJson('/api/v1/booking/checkout', $customPayload)
            ->assertOk()
            ->assertJson([
                'success' => true,
                'idempotent_replay' => true,
                'reference' => $ref,
            ]);

        $this->assertSame($ref, $replay->json('reference'));
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_ajax_gateway_guards_cross_origin_honeypot_and_allows_same_origin(): void
    {
        // Cross-origin Origin header blocked on booking & logWhatsApp
        foreach (['booking', 'logWhatsApp'] as $action) {
            $this->withHeaders(['Origin' => 'https://evil.example'])
                ->post('/ajax.php', ['action' => $action])
                ->assertStatus(403);

            $this->withHeaders(['Sec-Fetch-Site' => 'cross-site'])
                ->post('/ajax.php', ['action' => $action])
                ->assertStatus(403);

            // Honeypot spam blocked with 422
            $this->withHeaders([
                'Origin' => 'https://dunesdiscoverytourism.com',
                'Sec-Fetch-Site' => 'same-origin',
            ])->post('/ajax.php', [
                'action' => $action,
                'website_url' => 'https://spam-bot.example',
            ])->assertStatus(422);
        }

        // Trusted same-origin request is allowed past origin guard
        $waAllowed = $this->withHeaders([
            'Origin' => 'https://dunesdiscoverytourism.com',
            'Sec-Fetch-Site' => 'same-origin',
        ])->post('/ajax.php', [
            'action' => 'logWhatsApp',
            'tour_name' => 'Evening Desert Safari Dubai',
        ]);
        $this->assertNotSame(403, $waAllowed->getStatusCode());

        $bookingAllowed = $this->withHeaders([
            'Origin' => 'https://dunesdiscoverytourism.com',
            'Sec-Fetch-Site' => 'same-origin',
        ])->post('/ajax.php', [
            'action' => 'booking',
        ]);
        $this->assertSame(422, $bookingAllowed->getStatusCode());
    }

    public function test_ajax_get_tiers_returns_db_addon_image_and_social_proof_filters_ziina_and_localizes_arabic(): void
    {
        Language::updateOrCreate(
            ['code' => 'ar'],
            ['name' => 'Arabic', 'native_name' => 'العربية', 'direction' => 'rtl', 'flag' => '🇦🇪', 'is_default' => false, 'is_active' => true, 'sort_order' => 2]
        );
        Language::clearLanguageCache();

        $tour = Tour::create([
            'name' => ['en' => 'Red Dunes Safari', 'ar' => 'سفاري الكثبان الحمراء'],
            'slug' => 'red-dunes-safari-ajax-verify',
            'hero_image' => 'desert-safari-poster.avif',
            'status' => 'active',
        ]);
        $tier = Tier::create([
            'name' => 'Classic Package',
            'slug' => 'classic-ajax-verify',
            'status' => 'active',
        ]);
        $tour->tiers()->attach($tier->id, ['price' => 79.00, 'price_type' => 'per person']);

        $addon = Addon::create([
            'slug' => 'vip-falcon-custom-db',
            'name' => 'VIP Falcon Photo',
            'icon' => 'camera',
            'image' => 'custom-db-falcon-vip.webp',
            'default_price' => 45.00,
            'price_type' => 'per_person',
            'status' => 'active',
        ]);
        $tour->addons()->attach($addon->id, ['price' => 45.00]);

        // getTiers returns DB addons.image
        $this->getJson('/ajax.php?action=getTiers&tour_id='.$tour->id)
            ->assertOk()
            ->assertJsonPath('addons.0.image', 'custom-db-falcon-vip.webp');

        // Social proof: exclude unpaid Ziina pending rows, keep cash + pending rows
        Booking::create([
            'reference' => 'DDT-SP-ZIINA-1',
            'tour_id' => $tour->id,
            'tier_id' => $tier->id,
            'tour_name' => 'Red Dunes Safari',
            'tour_date' => now()->addDay()->toDateString(),
            'status' => 'pending',
            'payment_method' => 'full',
            'payment_status' => 'unpaid',
            'name' => 'Unpaid ZiinaGuest',
            'email' => 'unpaid-ziina@example.com',
            'phone' => '+971500000001',
            'adults' => 2,
            'subtotal' => 158.00,
            'total' => 158.00,
        ]);

        Booking::create([
            'reference' => 'DDT-SP-CASH-1',
            'tour_id' => $tour->id,
            'tier_id' => $tier->id,
            'tour_name' => 'Red Dunes Safari',
            'tour_date' => now()->addDay()->toDateString(),
            'status' => 'pending',
            'payment_method' => 'cash',
            'payment_status' => 'unpaid',
            'name' => 'Cash VerifiedGuest',
            'email' => 'cash-guest@example.com',
            'phone' => '+971500000002',
            'adults' => 2,
            'subtotal' => 158.00,
            'total' => 158.00,
        ]);

        Setting::updateOrCreate(['setting_key' => 'social_proof_enabled'], ['setting_value' => '1']);
        Setting::updateOrCreate(['setting_key' => 'social_proof_source'], ['setting_value' => 'all']);
        app(SettingsService::class)->clearCache();
        Cache::flush();

        $enProof = $this->getJson('/ajax.php?action=get_social_proof')
            ->assertOk()
            ->assertJsonPath('success', true);
        $enNames = collect($enProof->json('items'))->pluck('name')->all();
        $this->assertContains('Cash V.', $enNames);
        $this->assertNotContains('Unpaid Z.', $enNames);

        // Verify Arabic localization of get_social_proof URLs & relative timestamps
        try {
            app()->setLocale('ar');
            $arProof = $this->withoutMiddleware(SetLocale::class)
                ->getJson('/ajax.php?action=get_social_proof')
                ->assertOk();

            $arItems = collect($arProof->json('items'));
            $cashItem = $arItems->firstWhere('name', 'Cash V.');
            $this->assertNotNull($cashItem);
            $this->assertNull($arItems->firstWhere('name', 'Unpaid Z.'));
            $this->assertStringContainsString('/ar/'.$tour->slug, (string) $cashItem['url']);
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', (string) $cashItem['time_ago']);
        } finally {
            app()->setLocale('en');
        }
    }

    public function test_privacy_purge_expired_prunes_aged_telemetry_search_and_audit_rows_keeping_latest_ten_runs(): void
    {
        DB::table('tracking_event_logs')->delete();
        DB::table('search_logs')->delete();
        DB::table('audit_issue_events')->delete();
        DB::table('audit_issues')->delete();
        DB::table('audit_runs')->delete();

        $oldDate = now()->subDays(120);
        $recentDate = now()->subDays(5);

        // tracking_event_logs
        DB::table('tracking_event_logs')->insert([
            [
                'platform' => 'meta_capi',
                'event_name' => 'Purchase',
                'event_id' => 'OLD-EVT-1',
                'status' => 'dispatched',
                'is_test' => false,
                'created_at' => $oldDate,
            ],
            [
                'platform' => 'meta_capi',
                'event_name' => 'Purchase',
                'event_id' => 'RECENT-EVT-1',
                'status' => 'dispatched',
                'is_test' => false,
                'created_at' => $recentDate,
            ],
        ]);

        // search_logs
        DB::table('search_logs')->insert([
            [
                'query_normalized' => 'old dune query',
                'raw_query' => 'Old Dune Query',
                'scope' => 'tours',
                'locale' => 'en',
                'results_count' => 2,
                'is_zero_result' => false,
                'searched_at' => $oldDate,
                'created_at' => $oldDate,
                'updated_at' => $oldDate,
            ],
            [
                'query_normalized' => 'recent safari query',
                'raw_query' => 'Recent Safari Query',
                'scope' => 'tours',
                'locale' => 'en',
                'results_count' => 5,
                'is_zero_result' => false,
                'searched_at' => $recentDate,
                'created_at' => $recentDate,
                'updated_at' => $recentDate,
            ],
        ]);

        // 13 aged completed audit_runs (3 oldest must be pruned, 10 newest must stay) + 1 aged running run (must stay)
        $completedRunIds = [];
        for ($i = 1; $i <= 13; $i++) {
            $completedRunIds[] = DB::table('audit_runs')->insertGetId([
                'scan_type' => 'incremental',
                'status' => 'completed',
                'health_score' => 95,
                'created_at' => $oldDate,
                'updated_at' => $oldDate,
            ]);
        }

        $runningRunId = DB::table('audit_runs')->insertGetId([
            'scan_type' => 'full',
            'status' => 'running',
            'health_score' => 100,
            'created_at' => $oldDate,
            'updated_at' => $oldDate,
        ]);

        $expiredRunId = $completedRunIds[0];
        $protectedRunId = $completedRunIds[12];

        DB::table('audit_issue_events')->insert([
            [
                'audit_run_id' => $expiredRunId,
                'event_type' => 'detected',
                'created_at' => $oldDate,
                'updated_at' => $oldDate,
            ],
            [
                'audit_run_id' => $protectedRunId,
                'event_type' => 'verified',
                'created_at' => $recentDate,
                'updated_at' => $recentDate,
            ],
        ]);

        $this->artisan('privacy:purge-expired')->assertExitCode(0);

        $this->assertDatabaseMissing('tracking_event_logs', ['event_id' => 'OLD-EVT-1']);
        $this->assertDatabaseHas('tracking_event_logs', ['event_id' => 'RECENT-EVT-1']);

        $this->assertDatabaseMissing('search_logs', ['query_normalized' => 'old dune query']);
        $this->assertDatabaseHas('search_logs', ['query_normalized' => 'recent safari query']);

        // 3 oldest completed runs deleted, 10 latest completed runs + 1 running run preserved
        foreach (array_slice($completedRunIds, 0, 3) as $prunedId) {
            $this->assertDatabaseMissing('audit_runs', ['id' => $prunedId]);
        }
        foreach (array_slice($completedRunIds, 3) as $keptId) {
            $this->assertDatabaseHas('audit_runs', ['id' => $keptId]);
        }
        $this->assertDatabaseHas('audit_runs', ['id' => $runningRunId]);

        $this->assertDatabaseMissing('audit_issue_events', ['audit_run_id' => $expiredRunId]);
        $this->assertDatabaseHas('audit_issue_events', ['audit_run_id' => $protectedRunId]);
    }

    public function test_robots_txt_emits_single_sitemap_index_and_sitemap_index_has_pages_lastmod(): void
    {
        Setting::where('setting_key', 'robots_txt_content')->delete();
        app(SettingsService::class)->clearCache();

        $robots = $this->get('/robots.txt')->assertOk()->getContent();
        $this->assertStringContainsString('/sitemap_index.xml', $robots);
        $this->assertStringNotContainsString('/sitemap.xml', $robots);
        preg_match_all('/^Sitemap:\s*\S+/im', $robots, $matches);
        $this->assertCount(1, $matches[0], 'robots.txt must emit strictly one canonical Sitemap directive');

        $staticRobots = (string) file_get_contents(public_path('robots.txt'));
        $this->assertStringContainsString('Sitemap: https://dunesdiscoverytourism.com/sitemap_index.xml', $staticRobots);
        $this->assertStringNotContainsString('Sitemap: https://dunesdiscoverytourism.com/sitemap.xml', $staticRobots);

        $tour = Tour::create(['name' => 'Sitemap Lastmod Tour', 'slug' => 'sitemap-lastmod-tour', 'status' => 'active']);
        $expectedDate = now()->subDays(2)->startOfSecond();
        Tour::whereKey($tour->id)->update(['updated_at' => $expectedDate]);
        SitemapController::flushAllSitemapCaches();

        $indexXml = simplexml_load_string($this->get('/sitemap_index.xml')->assertOk()->getContent());
        $indexXml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');

        $pageMaps = $indexXml->xpath('//s:sitemap[s:loc="'.url('/sitemap-pages.xml').'"]');
        $this->assertCount(1, $pageMaps);
        $this->assertTrue(isset($pageMaps[0]->lastmod), 'sitemap-pages.xml must include an honest DB-derived <lastmod>');
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/',
            (string) $pageMaps[0]->lastmod
        );
    }

    public function test_wave4_custom_safari_live_pricing_gtm_suppression_telemetry_and_dom_budgets(): void
    {
        $this->seed(DatabaseSeeder::class);

        Setting::setVal('google_active', '1');
        Setting::setVal('google_ads_id', 'AW-17859624049');
        Setting::setVal('google_gtm_id', 'GTM-NXBSWPVR');
        Setting::setVal('google_tracking_mode', 'direct_gtag');
        app(SettingsService::class)->clearCache();

        foreach (['/', '/ar', '/evening-desert-safari-dubai', '/dubai-city-tour', '/build-your-own-safari'] as $uri) {
            $res = $this->get($uri)->assertOk();
            $html = $res->getContent();

            $dom = new \DOMDocument;
            @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
            $xp = new \DOMXPath($dom);

            $liveNodes = $xp->query('//*[not(ancestor::template)]')->length;
            $headChildren = $xp->query('/html/head/*')->length;

            $this->assertLessThan(1350, $liveNodes, "Route {$uri} exceeded 1,350 live DOM nodes ({$liveNodes})");
            $this->assertLessThanOrEqual(58, $headChildren, "Route {$uri} exceeded 58 <head> direct children ({$headChildren})");
            $this->assertStringNotContainsString('GTM-NXBSWPVR', $html, "GTM dual-load must be suppressed on {$uri} under direct_gtag");

            if ($uri === '/build-your-own-safari') {
                $this->assertStringContainsString('"lowPrice": "79"', $html);
                $this->assertStringContainsString('evening_premium', $html);
            }
        }

        $telemetryJs = (string) file_get_contents(public_path('assets/js/dunes-telemetry.js'));
        $this->assertMatchesRegularExpression('/password\s*:\s*true/', $telemetryJs);
        $this->assertStringNotContainsString('beforeunload', $telemetryJs);
        $this->assertStringContainsString('/profile', $telemetryJs);
        $this->assertStringContainsString('/driver', $telemetryJs);
    }
}
