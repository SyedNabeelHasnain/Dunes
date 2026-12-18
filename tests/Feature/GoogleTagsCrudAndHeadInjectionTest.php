<?php

namespace Tests\Feature;

use App\Models\GoogleTag;
use App\Models\Setting;
use App\Models\User;
use App\Services\GoogleTagManagerService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class GoogleTagsCrudAndHeadInjectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        GoogleTag::query()->delete();
        Cache::forget('site_settings_cache');
        app(GoogleTagManagerService::class)->flushCache();
        app(SettingsService::class)->clearCache();
    }

    public function test_admin_can_crud_google_tags_and_emit_direct_head_script_with_zero_double_load(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        Setting::setVal('google_active', '1');
        Setting::setVal('google_consent_mode', 'advanced');
        app(SettingsService::class)->clearCache();

        // 1. Create primary AW tag with /gtm.js loader & direct static <head> injection
        $this->actingAs($admin)->post(route('admin.settings.google.tags.store'), [
            'name' => 'Dunes Discovery Google Ads',
            'tag_id' => 'AW-17859624049',
            'tag_type' => 'ads',
            'loader_endpoint' => 'gtm',
            'injection_mode' => 'head_async',
            'enhanced_conversions' => '1',
            'send_page_view' => '0',
            'is_primary' => '1',
            'is_active' => '1',
            'sort_order' => 1,
            'notes' => 'Account 239-224-5533',
        ])->assertRedirect(route('admin.settings.google'));

        $adsTag = GoogleTag::where('tag_id', 'AW-17859624049')->first();
        $this->assertNotNull($adsTag);
        $this->assertTrue($adsTag->is_primary);
        $this->assertSame('gtm', $adsTag->loader_endpoint);
        $this->assertSame('AW-17859624049', Setting::getVal('google_ads_id'));

        // Verify live homepage emits direct static <head> script with Consent Mode v2 default before gtag(js/config) and sets _gtagLoaded = true
        $homeHtml = $this->get('/')->assertOk()->getContent();
        $headEndPos = strpos($homeHtml, '</head>');
        $consentPos = strpos($homeHtml, "gtag('consent', 'default'");
        $scriptTag = '<script async src="https://www.googletagmanager.com/gtm.js?id=AW-17859624049"></script>';
        $scriptPos = strpos($homeHtml, $scriptTag);
        $jsInitPos = strpos($homeHtml, "gtag('js', new Date());");
        $configPos = strpos($homeHtml, 'gtag(\'config\', "AW-17859624049"');

        $this->assertNotFalse($headEndPos);
        $this->assertNotFalse($consentPos);
        $this->assertNotFalse($scriptPos);
        $this->assertNotFalse($jsInitPos);
        $this->assertNotFalse($configPos);
        $this->assertLessThan($headEndPos, $scriptPos, 'Static Google Tag script must be inside <head>');
        $this->assertLessThan($scriptPos, $consentPos, 'Consent default must run before static Google Tag script');
        $this->assertLessThan($jsInitPos, $scriptPos, 'Static Google Tag script must appear before gtag(js) init');
        $this->assertLessThan($configPos, $jsInitPos, 'gtag(js) must appear before gtag(config)');
        $this->assertStringContainsString('window._gtagLoaded = true;', $homeHtml);

        // 2. Update loader endpoint to /gtag/js and verify live HTML switches immediately
        $this->actingAs($admin)->put(route('admin.settings.google.tags.update', $adsTag), [
            'name' => 'Dunes Discovery Google Ads',
            'tag_id' => 'AW-17859624049',
            'tag_type' => 'ads',
            'loader_endpoint' => 'gtag',
            'injection_mode' => 'head_async',
            'enhanced_conversions' => '1',
            'send_page_view' => '0',
            'is_primary' => '1',
            'is_active' => '1',
            'sort_order' => 1,
        ])->assertRedirect(route('admin.settings.google'));

        $updatedHtml = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('<script async src="https://www.googletagmanager.com/gtag/js?id=AW-17859624049"></script>', $updatedHtml);
        $this->assertStringNotContainsString('gtm.js?id=AW-17859624049', $updatedHtml);

        // 3. Create secondary GA4 tag and verify single <head> loader + both gtag('config') calls
        $this->actingAs($admin)->post(route('admin.settings.google.tags.store'), [
            'name' => 'GA4 Main Property',
            'tag_id' => 'G-7PF5SML0BT',
            'tag_type' => 'ga4',
            'loader_endpoint' => 'gtag',
            'injection_mode' => 'head_async',
            'enhanced_conversions' => '0',
            'send_page_view' => '1',
            'is_primary' => '0',
            'is_active' => '1',
            'sort_order' => 2,
        ])->assertRedirect(route('admin.settings.google'));

        $bothHtml = $this->get('/')->assertOk()->getContent();
        $this->assertSame(1, substr_count($bothHtml, '<script async src="https://www.googletagmanager.com/gtag/js?id='));
        $this->assertStringContainsString('gtag(\'config\', "AW-17859624049"', $bothHtml);
        $this->assertStringContainsString('gtag(\'config\', "G-7PF5SML0BT"', $bothHtml);

        // 4. Toggle Ads tag to Paused -> must stop emitting AW-17859624049 and fall back to GA4
        $this->actingAs($admin)->post(route('admin.settings.google.tags.toggle', $adsTag))
            ->assertRedirect(route('admin.settings.google'));
        $this->assertFalse($adsTag->fresh()->is_active);

        $pausedHtml = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('AW-17859624049', $pausedHtml);
        $this->assertStringContainsString('<script async src="https://www.googletagmanager.com/gtag/js?id=G-7PF5SML0BT"></script>', $pausedHtml);

        // 5. Re-activate and delete primary Ads tag -> GA4 auto-promoted to primary
        $this->actingAs($admin)->post(route('admin.settings.google.tags.toggle', $adsTag));
        $this->actingAs($admin)->delete(route('admin.settings.google.tags.destroy', $adsTag))
            ->assertRedirect(route('admin.settings.google'));

        $this->assertDatabaseMissing('google_tags', ['tag_id' => 'AW-17859624049']);
        $ga4Tag = GoogleTag::where('tag_id', 'G-7PF5SML0BT')->first();
        $this->assertNotNull($ga4Tag);
        $this->assertTrue($ga4Tag->is_primary);
    }

    public function test_basic_consent_mode_and_deferred_mode_do_not_emit_static_head_script(): void
    {
        GoogleTag::create([
            'name' => 'Google Ads Primary Tag',
            'tag_id' => 'AW-17859624049',
            'tag_type' => 'ads',
            'loader_endpoint' => 'gtag',
            'injection_mode' => 'head_async',
            'enhanced_conversions' => true,
            'is_primary' => true,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        // Basic Consent Mode MUST strictly defer script loading until user grants consent
        Setting::setVal('google_active', '1');
        Setting::setVal('google_consent_mode', 'basic');
        app(GoogleTagManagerService::class)->flushCache();
        app(SettingsService::class)->clearCache();

        $basicHtml = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('<script async src="https://www.googletagmanager.com/gtag/js?id=AW-17859624049"></script>', $basicHtml);
        $this->assertStringContainsString('function loadGoogleAnalytics()', $basicHtml);

        // Deferred Idle Mode under Advanced Consent Mode also avoids static <head> tag
        Setting::setVal('google_consent_mode', 'advanced');
        GoogleTag::where('tag_id', 'AW-17859624049')->update(['injection_mode' => 'deferred_idle']);
        app(GoogleTagManagerService::class)->flushCache();
        app(SettingsService::class)->clearCache();

        $deferredHtml = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('<script async src="https://www.googletagmanager.com/gtag/js?id=AW-17859624049"></script>', $deferredHtml);
    }

    public function test_smart_snippet_parser_safely_extracts_tag_and_event_label_and_rejects_raw_xss(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);

        // 1. Parse Google Tag snippet with /gtm.js?id=AW-17859624049
        $gtmSnippet = <<<'HTML'
<script async src="https://www.googletagmanager.com/gtm.js?id=AW-17859624049"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
</script>
HTML;

        $this->actingAs($admin)
            ->postJson(route('admin.settings.google.tags.parse-snippet'), ['snippet' => $gtmSnippet])
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('tag_id', 'AW-17859624049')
            ->assertJsonPath('tag_type', 'ads')
            ->assertJsonPath('loader_endpoint', 'gtm')
            ->assertJsonPath('injection_mode', 'head_async');

        // 2. Parse Google Ads Event Snippet with send_to conversion label
        $eventSnippet = "gtag('event', 'conversion', {'send_to': 'AW-17859624049/AbCdEfGhIjKlMnOpQrS', 'value': 1.0, 'currency': 'AED'});";
        $this->actingAs($admin)
            ->postJson(route('admin.settings.google.tags.parse-snippet'), ['snippet' => $eventSnippet])
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('tag_id', 'AW-17859624049')
            ->assertJsonPath('conversion_ads_id', 'AW-17859624049')
            ->assertJsonPath('conversion_label', 'AbCdEfGhIjKlMnOpQrS');

        // 3. Reject invalid/XSS snippet cleanly
        $this->actingAs($admin)
            ->postJson(route('admin.settings.google.tags.parse-snippet'), ['snippet' => '<script>alert(1)</script>'])
            ->assertStatus(422)
            ->assertJsonPath('found', false);

        // 4. Pasting full event snippet directly into AdminSettingController::update normalizes to clean token
        $this->actingAs($admin)->post(route('admin.settings.update'), [
            'google_active' => '1',
            'google_ads_id' => 'AW-17859624049',
            'google_conversion_label' => $eventSnippet,
            'google_ads_label_whatsapp' => 'AW-17859624049/XyZ987WvU654TsR321Q',
        ])->assertRedirect();

        $this->assertSame('AbCdEfGhIjKlMnOpQrS', Setting::getVal('google_conversion_label'));
        $this->assertSame('XyZ987WvU654TsR321Q', Setting::getVal('google_ads_label_whatsapp'));
    }

    public function test_google_settings_page_renders_crud_table_and_live_head_preview(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        Setting::setVal('google_active', '1');
        Setting::setVal('google_consent_mode', 'advanced');
        GoogleTag::create([
            'name' => 'Google Ads Primary Tag',
            'tag_id' => 'AW-17859624049',
            'tag_type' => 'ads',
            'loader_endpoint' => 'gtag',
            'injection_mode' => 'head_async',
            'enhanced_conversions' => true,
            'is_primary' => true,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.settings.google'));
        $response->assertOk();
        $response->assertSee('Google Tags &amp; Direct &lt;head&gt; Script Manager (CRUD)', false);
        $response->assertSee('AW-17859624049');
        $response->assertSee('https://www.googletagmanager.com/gtag/js?id=AW-17859624049');
    }

    public function test_unprivileged_user_cannot_modify_google_tags(): void
    {
        $viewer = User::factory()->create(['role' => User::ROLE_VIEWER, 'is_active' => true]);

        $this->actingAs($viewer)->post(route('admin.settings.google.tags.store'), [
            'name' => 'Unauthorized Tag',
            'tag_id' => 'AW-17859624049',
            'tag_type' => 'ads',
            'loader_endpoint' => 'gtag',
            'injection_mode' => 'head_async',
        ])->assertForbidden();
    }

    public function test_public_headers_allow_google_tag_assistant_while_admin_stays_coop_isolated(): void
    {
        $publicRes = $this->get('/?gtm_debug=1797605700000')->assertOk();
        $publicRes->assertHeader('Cross-Origin-Opener-Policy', 'unsafe-none');

        $csp = (string) $publicRes->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('https://tagassistant.google.com', $csp);
        $this->assertStringContainsString('https://tagmanager.google.com', $csp);
        $this->assertMatchesRegularExpression('/style-src[^;]*https:\/\/www\.googletagmanager\.com/', $csp);
        $this->assertMatchesRegularExpression('/style-src[^;]*https:\/\/tagassistant\.google\.com/', $csp);
        $this->assertMatchesRegularExpression('/frame-src[^;]*https:\/\/tagassistant\.google\.com/', $csp);
        $this->assertMatchesRegularExpression('/connect-src[^;]*https:\/\/tagassistant\.google\.com/', $csp);

        $loginRes = $this->get('/login')->assertOk();
        $loginRes->assertHeader('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');
    }
}
