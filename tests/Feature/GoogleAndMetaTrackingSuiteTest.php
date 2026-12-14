<?php

namespace Tests\Feature;

use App\Jobs\SendGa4MpEvent;
use App\Jobs\SendMetaCapiEvent;
use App\Models\Booking;
use App\Models\PrivacyConsent;
use App\Models\Setting;
use App\Models\Tour;
use App\Models\TrackingEventLog;
use App\Models\User;
use App\Services\Analytics\Ga4MeasurementProtocolService;
use App\Services\MetaCapiService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class GoogleAndMetaTrackingSuiteTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = 'https://dunes.example';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget('site_settings_cache');
        app(SettingsService::class)->clearCache();
    }

    public function test_csp_allows_meta_pixel_and_google_tag_subdomains_and_sgtm(): void
    {
        Setting::setVal('gtm_server_url', 'https://sgtm.dunesdiscoverytourism.com');
        app(SettingsService::class)->clearCache();

        $response = $this->get('/');
        $response->assertOk();

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('https://*.facebook.net', $csp);
        $this->assertStringContainsString('https://*.facebook.com', $csp);
        $this->assertStringContainsString('https://*.googletagmanager.com', $csp);
        $this->assertStringContainsString('https://sgtm.dunesdiscoverytourism.com', $csp);
    }

    public function test_layout_renders_consent_mode_v2_advanced_dunes_tracker_and_meta_pixel_modes(): void
    {
        Setting::setVal('google_active', '1');
        Setting::setVal('google_ga4_id', 'G-TEST123456');
        Setting::setVal('google_gtm_id', 'GTM-TEST999');
        Setting::setVal('google_ads_id', 'AW-17859624049');
        Setting::setVal('google_consent_mode', 'advanced');
        Setting::setVal('google_tracking_mode', 'direct_gtag');
        Setting::setVal('google_enhanced_conversions_enabled', '1');
        Setting::setVal('meta_active', '1');
        Setting::setVal('meta_pixel_id', '987654321098765');
        Setting::setVal('meta_pixel_consent_mode', 'consent_aware');
        Setting::setVal('meta_advanced_matching_enabled', '1');
        app(SettingsService::class)->clearCache();

        $response = $this->get('/');
        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString("gtag('consent', 'default'", $html);
        $this->assertStringContainsString("gtag('set', 'ads_data_redaction', true);", $html);
        $this->assertStringContainsString("gtag('set', 'url_passthrough', true);", $html);
        $this->assertStringContainsString("'wait_for_update': 500", $html);
        $this->assertStringContainsString('window.DunesTracker = (function()', $html);
        $this->assertStringContainsString('window._ddtPendingMetaEvents', $html);
        $this->assertStringContainsString('987654321098765', $html);
        $this->assertStringContainsString('connect.facebook.net/en_US/fbevents.js', $html);
        $this->assertStringNotContainsString('facebook.com/tr?id=', $html);
        $this->assertStringNotContainsString("gtag('event', 'conversion'", $html);
    }

    public function test_meta_capi_v24_hashes_full_emq_signals_synthesizes_fbc_and_records_delivery_log(): void
    {
        config(['app.url' => self::ORIGIN]);
        Setting::setVal('meta_active', '1');
        Setting::setVal('meta_capi_enabled', '1');
        Setting::setVal('meta_pixel_id', '123456789012345');
        Setting::setVal('meta_access_token', 'EAAG_TEST_CAPI_TOKEN_12345');
        Setting::setVal('meta_graph_version', 'v24.0');
        app(SettingsService::class)->clearCache();

        Queue::fake([SendMetaCapiEvent::class]);
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1, 'fbtrace_id' => 'TRACE-999'], 200)]);

        $consentRes = $this->postJson(self::ORIGIN.'/api/v1/privacy/consent', [
            'action' => 'accept_all',
            'marketing' => true,
            'analytics' => true,
            'functional' => true,
        ], ['Origin' => self::ORIGIN])->assertOk();

        $receipt = $consentRes->getCookie(PrivacyConsent::MARKETING_RECEIPT_COOKIE, false)->getValue();
        $req = \Illuminate\Http\Request::create(self::ORIGIN.'/contact', 'POST', cookies: [
            PrivacyConsent::MARKETING_RECEIPT_COOKIE => $receipt,
            '_fbp' => 'fb.1.1700000000000.111222333',
        ]);
        $this->app->instance('request', $req);

        app(MetaCapiService::class)->dispatchEvent('Lead', [
            'event_id' => 'LEAD-EMQ-100',
            'email' => '  Alice.Smith@Example.com ',
            'phone' => '+971 50 123 4567',
            'name' => 'Alice Smith',
            'city' => 'Dubai',
            'country' => 'AE',
            'external_id' => 'LEAD-EMQ-100',
            'fbclid' => 'IwAR1234567890abcdef',
            'custom_data' => [
                'currency' => 'AED',
                'value' => 250.0,
                'content_ids' => ['TOUR-1'],
            ],
        ]);

        Queue::assertPushed(SendMetaCapiEvent::class, 1);
        $job = Queue::pushed(SendMetaCapiEvent::class)->sole();
        $job->handle();

        Http::assertSent(function (ClientRequest $request): bool {
            $urlOk = str_contains($request->url(), 'https://graph.facebook.com/v24.0/123456789012345/events');
            $ev = $request['data'][0] ?? [];
            $ud = $ev['user_data'] ?? [];

            return $urlOk
                && ($ev['event_id'] ?? '') === 'LEAD-EMQ-100'
                && ($ud['em'][0] ?? '') === hash('sha256', 'alice.smith@example.com')
                && ($ud['ph'][0] ?? '') === hash('sha256', '971501234567')
                && ($ud['fn'][0] ?? '') === hash('sha256', 'alice')
                && ($ud['ln'][0] ?? '') === hash('sha256', 'smith')
                && ($ud['ct'][0] ?? '') === hash('sha256', 'dubai')
                && ($ud['country'][0] ?? '') === hash('sha256', 'ae')
                && ($ud['external_id'][0] ?? '') === hash('sha256', 'LEAD-EMQ-100')
                && ($ud['fbp'] ?? '') === 'fb.1.1700000000000.111222333'
                && str_starts_with((string) ($ud['fbc'] ?? ''), 'fb.1.')
                && str_ends_with((string) ($ud['fbc'] ?? ''), '.IwAR1234567890abcdef');
        });

        $log = TrackingEventLog::where('platform', 'meta_capi')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('Lead', $log->event_name);
        $this->assertSame('LEAD-EMQ-100', $log->event_id);
        $this->assertSame('dispatched', $log->status);
        $this->assertSame(200, $log->http_status);
        $this->assertContains('em', $log->emq_signals ?? []);
        $this->assertContains('fbc', $log->emq_signals ?? []);
    }

    public function test_ga4_measurement_protocol_uses_google_ga4_id_parses_cookies_and_dispatches(): void
    {
        Setting::setVal('google_active', '1');
        Setting::setVal('google_ga4_id', 'G-ABC123XYZ9');
        Setting::setVal('ga4_measurement_protocol_secret', 'SECRET_GA4_MP_KEY_999');
        app(SettingsService::class)->clearCache();

        Queue::fake([SendGa4MpEvent::class]);
        Http::fake(['https://www.google-analytics.com/mp/collect*' => Http::response('', 204)]);

        $req = \Illuminate\Http\Request::create('https://dunes.example/tours', 'POST', cookies: [
            '_ga' => 'GA1.1.1425364758.1700000000',
            '_ga_ABC123XYZ9' => 'GS1.1.1700000999.3.1.1700001020.0.0.0',
            'ddt_consent_v1' => json_encode(['version' => '1.0', 'analytics' => true, 'marketing' => true], JSON_THROW_ON_ERROR),
        ]);
        $this->app->instance('request', $req);

        $svc = app(Ga4MeasurementProtocolService::class);
        $this->assertTrue($svc->isConfigured());

        $dispatched = $svc->dispatchEvent('generate_lead', ['form_name' => 'contact_form', 'currency' => 'AED', 'value' => 0.0], 'LEAD-GA4-77');
        $this->assertTrue($dispatched);

        Queue::assertPushed(SendGa4MpEvent::class, 1);
        $job = Queue::pushed(SendGa4MpEvent::class)->sole();
        $job->handle($svc);

        Http::assertSent(function (ClientRequest $request): bool {
            $url = $request->url();
            $event = $request['events'][0] ?? [];

            return str_contains($url, 'measurement_id=G-ABC123XYZ9')
                && str_contains($url, 'api_secret=SECRET_GA4_MP_KEY_999')
                && ($request['client_id'] ?? '') === '1425364758.1700000000'
                && ($event['name'] ?? '') === 'generate_lead'
                && (string) ($event['params']['session_id'] ?? '') === '1700000999'
                && (int) ($event['params']['engagement_time_msec'] ?? 0) === 100;
        });

        $log = TrackingEventLog::where('platform', 'ga4_mp')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('generate_lead', $log->event_name);
        $this->assertSame('dispatched', $log->status);
        $this->assertSame(204, $log->http_status);
    }

    public function test_public_lead_and_newsletter_endpoints_return_dedup_event_ids(): void
    {
        Queue::fake([SendMetaCapiEvent::class, SendGa4MpEvent::class]);

        $subRes = $this->postJson('/api/v1/subscribers/subscribe', [
            'email' => 'tracking.vip@example.com',
            'name' => 'VIP Guest',
            'consent' => true,
        ]);
        $subRes->assertOk()->assertJsonPath('success', true);
        $this->assertStringStartsWith('REG-SUB-', (string) $subRes->json('event_id'));

        $waRes = $this->postJson('/ajax.php', [
            'action' => 'logWhatsApp',
            'name' => 'Sara Guest',
            'phone' => '+971501112233',
            'tour_name' => 'Evening Desert Safari',
            'event_id' => 'LEAD-WA-CUSTOM-99',
        ]);
        $waRes->assertOk()->assertJsonPath('success', true)->assertJsonPath('event_id', 'LEAD-WA-CUSTOM-99');
    }

    public function test_admin_can_save_new_tracking_settings_preserve_secrets_and_run_live_test_events(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);

        // 1. Save Google settings including encrypted GA4 MP secret
        $this->actingAs($admin)->post(route('admin.settings.update'), [
            'google_active' => '1',
            'google_ga4_id' => 'G-LIVE998877',
            'google_gtm_id' => 'GTM-LIVE777',
            'google_ads_id' => 'AW-17859624049',
            'google_conversion_label' => 'eR3SCLimtvobEPH4kMRC',
            'google_consent_mode' => 'advanced',
            'google_tracking_mode' => 'direct_gtag',
            'google_enhanced_conversions_enabled' => '1',
            'ga4_measurement_protocol_secret' => 'SUPER_SECRET_GA4_MP_TOKEN',
            'gtm_server_url' => 'https://sgtm.dunesdiscoverytourism.com',
            'google_ads_label_lead' => 'LEAD_LBL_01',
        ])->assertRedirect();

        // Resubmit with blank password field — encrypted secret MUST be preserved!
        $this->actingAs($admin)->post(route('admin.settings.update'), [
            'google_active' => '1',
            'google_ga4_id' => 'G-LIVE998877',
            'ga4_measurement_protocol_secret' => '',
        ])->assertRedirect();

        app(SettingsService::class)->clearCache();
        $this->assertSame('SUPER_SECRET_GA4_MP_TOKEN', app(SettingsService::class)->get('ga4_measurement_protocol_secret'));
        $this->assertSame('advanced', app(SettingsService::class)->get('google_consent_mode'));
        $this->assertSame('https://sgtm.dunesdiscoverytourism.com', app(SettingsService::class)->get('gtm_server_url'));

        // 2. Save Meta settings
        $this->actingAs($admin)->post(route('admin.settings.update'), [
            'meta_form_submitted' => '1',
            'meta_active' => '1',
            'meta_capi_enabled' => '1',
            'meta_send_ip_ua' => '1',
            'meta_pixel_id' => ' 555666777888999 ',
            'meta_access_token' => 'EAAG_SECRET_LIVE_META_TOKEN',
            'meta_pixel_consent_mode' => 'consent_aware',
            'meta_advanced_matching_enabled' => '1',
            'meta_graph_version' => 'v24.0',
            'meta_test_event_code' => 'TEST98765',
        ])->assertRedirect();

        app(SettingsService::class)->clearCache();
        $this->assertSame('555666777888999', app(SettingsService::class)->get('meta_pixel_id'));
        $this->assertSame('v24.0', app(SettingsService::class)->get('meta_graph_version'));

        // 3. Render both admin pages and ensure plaintext secrets are never exposed
        $this->actingAs($admin)->get(route('admin.settings.meta'))
            ->assertOk()
            ->assertSee('Send Live Test CAPI Event')
            ->assertDontSee('EAAG_SECRET_LIVE_META_TOKEN');

        $this->actingAs($admin)->get(route('admin.settings.google'))
            ->assertOk()
            ->assertSee('Verify GA4 Measurement Protocol')
            ->assertDontSee('SUPER_SECRET_GA4_MP_TOKEN');

        // 4. Execute 1-click live test event endpoints with Http::fake()
        Http::fake([
            'https://graph.facebook.com/v24.0/555666777888999/events*' => Http::response(['events_received' => 1, 'fbtrace_id' => 'FB-DIAG-1'], 200),
            'https://www.google-analytics.com/debug/mp/collect*' => Http::response(['validationMessages' => []], 200),
        ]);

        $this->actingAs($admin)->postJson(route('admin.settings.meta.test-event'), [
            'event_name' => 'Purchase',
            'test_event_code' => 'TEST98765',
        ])->assertOk()->assertJsonPath('success', true)->assertJsonPath('graph_version', 'v24.0');

        $this->actingAs($admin)->postJson(route('admin.settings.google.test-event'), [
            'event_name' => 'purchase',
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertDatabaseHas('tracking_event_logs', ['platform' => 'meta_capi', 'event_name' => 'Purchase', 'status' => 'test_ok', 'is_test' => true]);
        $this->assertDatabaseHas('tracking_event_logs', ['platform' => 'ga4_mp', 'event_name' => 'purchase', 'status' => 'test_ok', 'is_test' => true]);
    }

    public function test_confirmed_thankyou_emits_enhanced_conversions_canonical_tour_id_and_dedup_purchase(): void
    {
        Setting::setVal('google_active', '1');
        Setting::setVal('google_ga4_id', 'G-TEST123456');
        Setting::setVal('google_ads_id', 'AW-17859624049');
        Setting::setVal('google_conversion_label', 'eR3SCLimtvobEPH4kMRC');
        Setting::setVal('meta_active', '1');
        Setting::setVal('meta_pixel_id', '555666777888999');
        app(SettingsService::class)->clearCache();

        $tour = Tour::create(['slug' => 'evening-desert-safari-test', 'name' => 'Evening Desert Safari', 'status' => 'active', 'min_price' => 150]);
        $booking = Booking::create([
            'reference' => 'DDT-TRACK-500',
            'tour_id' => $tour->id,
            'tour_name' => $tour->name,
            'name' => 'Omar Al Maktoum',
            'email' => 'omar@example.com',
            'phone' => '+971509998877',
            'subtotal' => 300.00,
            'total' => 300.00,
            'adults' => 2,
            'children' => 1,
            'tour_date' => now()->addDays(2)->toDateString(),
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'payment_method' => 'cash',
        ]);

        $res = $this->get('/thankyou?ref='.$booking->reference);
        $res->assertOk();
        $html = $res->getContent();

        $this->assertStringContainsString('window.DunesTracker.setUserData', $html);
        $this->assertStringContainsString('omar@example.com', $html);
        $this->assertStringContainsString("window.DunesTracker.track('purchase'", $html);
        $this->assertStringContainsString('TOUR-'.$tour->id, $html);
        $this->assertStringContainsString("eventID: 'BOOK-' + txnId", $html);
    }
}
