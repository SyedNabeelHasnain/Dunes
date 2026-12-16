<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Setting;
use App\Models\Tour;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class GoogleAdsConversionStrictnessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget('site_settings_cache');

        Setting::updateOrCreate(['setting_key' => 'google_ads_id'], ['setting_value' => 'AW-17859624049']);
        Setting::updateOrCreate(['setting_key' => 'google_conversion_label'], ['setting_value' => 'eR3SCLimtvobEPH4kMRC']);
        Cache::forget('site_settings_cache');
    }

    public function test_thankyou_without_booking_does_not_fire_google_ads_conversion(): void
    {
        $response = $this->get('/thankyou');
        $response->assertStatus(200);

        $content = $response->getContent();
        // Google Ads conversion action string must NOT be present in conversion dispatch
        $this->assertStringNotContainsString("gtag('event', 'conversion'", $content);
        $this->assertStringNotContainsString('AW-17859624049/eR3SCLimtvobEPH4kMRC', $content);
    }

    public function test_thankyou_with_cancelled_or_failed_booking_does_not_fire_conversion(): void
    {
        $tour = Tour::create([
            'slug' => 'evening-desert-safari',
            'name' => 'Evening Desert Safari',
            'status' => 'active',
            'min_price' => 150,
        ]);

        $booking = Booking::create([
            'reference' => 'DDT-TEST-FAILED',
            'tour_id' => $tour->id,
            'tour_name' => $tour->name,
            'name' => 'John Doe',
            'email' => 'john@example.com',
            'phone' => '+971501234567',
            'subtotal' => 300.00,
            'total' => 300.00,
            'adults' => 2,
            'tour_date' => now()->format('Y-m-d'),
            'status' => 'cancelled',
            'payment_status' => 'failed',
            'payment_method' => 'card',
        ]);

        $response = $this->get('/thankyou?ref=' . $booking->reference);
        $response->assertStatus(200);

        $content = $response->getContent();
        $this->assertStringNotContainsString("gtag('event', 'conversion'", $content);
    }

    public function test_thankyou_with_verified_booking_fires_deduplicated_conversion(): void
    {
        $tour = Tour::create([
            'slug' => 'evening-desert-safari',
            'name' => 'Evening Desert Safari',
            'status' => 'active',
            'min_price' => 150,
        ]);

        $booking = Booking::create([
            'reference' => 'DDT-TEST-CONFIRMED',
            'tour_id' => $tour->id,
            'tour_name' => $tour->name,
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'phone' => '+971501234567',
            'subtotal' => 450.00,
            'total' => 450.00,
            'adults' => 2,
            'tour_date' => now()->format('Y-m-d'),
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'payment_method' => 'cash',
        ]);

        $response = $this->get('/thankyou?ref=' . $booking->reference);
        $response->assertStatus(200);

        $content = $response->getContent();
        $this->assertStringContainsString("gtag('event', 'conversion'", $content);
        $this->assertStringContainsString('AW-17859624049/eR3SCLimtvobEPH4kMRC', $content);
        $this->assertStringContainsString("'value': 450", $content);
        $this->assertStringContainsString("'currency': 'AED'", $content);
        $this->assertStringContainsString("var txnId = 'DDT-TEST-CONFIRMED';", $content);
        $this->assertStringContainsString("'transaction_id': txnId", $content);
        // Verify sessionStorage deduplication mechanism is present
        $this->assertStringContainsString("dunes_gads_conv_' + txnId", $content);
        // Ensure no premature lead form event is fired on booking confirmation
        $this->assertStringNotContainsString("gtag('event', 'conversion_event_submit_lead_form'", $content);
        // Ensure post-booking WhatsApp support button does not double-count as a new WhatsApp lead conversion
        $this->assertStringContainsString('data-skip-wa-conversion="1"', $content);
    }

    public function test_thankyou_with_confirmed_cash_booking_fires_google_ads_conversion(): void
    {
        $tour = Tour::create([
            'slug' => 'evening-desert-safari-cash',
            'name' => 'Evening Desert Safari',
            'status' => 'active',
            'min_price' => 150,
        ]);

        $booking = Booking::create([
            'reference' => 'DDT-TEST-CASH-OK',
            'tour_id' => $tour->id,
            'tour_name' => $tour->name,
            'name' => 'Cash Guest',
            'email' => 'cash@example.com',
            'phone' => '+971501234568',
            'subtotal' => 240.00,
            'total' => 240.00,
            'adults' => 2,
            'tour_date' => now()->format('Y-m-d'),
            'status' => 'pending',
            'payment_status' => 'pending',
            'payment_method' => 'cash',
        ]);

        $response = $this->get('/thankyou?ref=' . $booking->reference);
        $response->assertStatus(200);

        $content = $response->getContent();
        $this->assertStringContainsString("window.gtag('event', 'conversion'", $content);
        $this->assertStringContainsString('AW-17859624049/eR3SCLimtvobEPH4kMRC', $content);
        $this->assertStringContainsString("'value': 240", $content);
        $this->assertStringContainsString("var txnId = 'DDT-TEST-CASH-OK';", $content);
    }

    public function test_thankyou_does_not_fallback_to_hardcoded_account_when_label_is_missing(): void
    {
        Setting::updateOrCreate(['setting_key' => 'google_ads_id'], ['setting_value' => 'AW-7927294548']);
        Setting::updateOrCreate(['setting_key' => 'google_conversion_label'], ['setting_value' => '']);
        Cache::forget('site_settings_cache');

        $tour = Tour::create([
            'slug' => 'morning-safari-nolabel',
            'name' => 'Morning Desert Safari',
            'status' => 'active',
            'min_price' => 140,
        ]);

        $booking = Booking::create([
            'reference' => 'DDT-TEST-NOLABEL',
            'tour_id' => $tour->id,
            'tour_name' => $tour->name,
            'name' => 'No Label Guest',
            'email' => 'nolabel@example.com',
            'phone' => '+971509998877',
            'subtotal' => 280.00,
            'total' => 280.00,
            'adults' => 2,
            'tour_date' => now()->format('Y-m-d'),
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'payment_method' => 'card',
        ]);

        $response = $this->get('/thankyou?ref=' . $booking->reference);
        $response->assertStatus(200);

        $content = $response->getContent();
        $this->assertStringNotContainsString("gtag('event', 'conversion'", $content);
        $this->assertStringNotContainsString('AW-17859624049', $content);
    }

    public function test_layout_only_exposes_whatsapp_conversion_label_and_blocks_non_conversion_actions(): void
    {
        Setting::updateOrCreate(['setting_key' => 'google_active'], ['setting_value' => '1']);
        Setting::updateOrCreate(['setting_key' => 'google_ads_id'], ['setting_value' => 'AW-7927294548']);
        Setting::updateOrCreate(['setting_key' => 'google_ads_label_whatsapp'], ['setting_value' => 'WA_LABEL_ONLY']);
        Setting::updateOrCreate(['setting_key' => 'google_ads_label_lead'], ['setting_value' => 'SHOULD_NOT_EMIT_LEAD']);
        Setting::updateOrCreate(['setting_key' => 'google_ads_label_phone'], ['setting_value' => 'SHOULD_NOT_EMIT_PHONE']);
        Setting::updateOrCreate(['setting_key' => 'google_ads_label_checkout'], ['setting_value' => 'SHOULD_NOT_EMIT_CHECKOUT']);
        Cache::forget('site_settings_cache');

        $response = $this->get('/');
        $response->assertStatus(200);

        $content = $response->getContent();
        $this->assertStringContainsString('WA_LABEL_ONLY', $content);
        $this->assertStringNotContainsString('SHOULD_NOT_EMIT_LEAD', $content);
        $this->assertStringNotContainsString('SHOULD_NOT_EMIT_PHONE', $content);
        $this->assertStringNotContainsString('SHOULD_NOT_EMIT_CHECKOUT', $content);
    }

    public function test_typo_migration_fixes_nissan_petrol_to_nissan_patrol(): void
    {
        \Illuminate\Support\Facades\DB::table('tiers')->insert([
            'slug' => 'morning-desert-safari-private-test',
            'name' => json_encode(['en' => 'Private']),
            'display_name' => json_encode(['en' => 'Private']),
            'description' => json_encode(['en' => 'Land Cruiser / Nissan petrol - Latest Model']),
            'status' => 'active',
            'priority' => 99,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_16_000001_fix_website_copy_typos_and_tier_labels.php');
        $migration->up();

        $updated = \Illuminate\Support\Facades\DB::table('tiers')
            ->where('slug', 'morning-desert-safari-private-test')
            ->value('description');

        $this->assertStringContainsString('Nissan Patrol', (string) $updated);
        $this->assertStringNotContainsString('Nissan petrol', (string) $updated);
    }

    public function test_gtagsendevent_in_layout_does_not_inject_conversion_events(): void
    {
        $response = $this->get('/');
        $response->assertStatus(200);

        $content = $response->getContent();
        // Layout helper must not contain automatic gtag conversion trigger
        $this->assertStringNotContainsString("gtag('event', 'conversion', eventData)", $content);
        $this->assertStringNotContainsString("gtag('event', 'conversion_event_submit_lead_form', eventData)", $content);
    }
}
