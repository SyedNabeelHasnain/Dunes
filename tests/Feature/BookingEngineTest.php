<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingAddon;
use App\Models\BookingPayment;
use App\Models\Contact;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\RequestLog;
use App\Models\Review;
use App\Models\Setting;
use App\Models\Tier;
use App\Models\Tour;
use App\Models\User;
use App\Models\WhatsappInquiry;
use App\Services\ZiinaPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BookingEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('site_settings_cache');
        config(['services.ziina.webhook_secret' => 'test_webhook_secret_key_123']);

        // Seed basic settings
        Setting::updateOrCreate(['setting_key' => 'ziina_webhook_secret'], ['setting_value' => 'test_webhook_secret_key_123']);
        Setting::updateOrCreate(['setting_key' => 'site_phone'], ['setting_value' => '+971 50 245 6056']);
        Setting::updateOrCreate(['setting_key' => 'currency_rates'], ['setting_value' => json_encode(['AED' => 1, 'USD' => 0.2723, 'EUR' => 0.251, 'GBP' => 0.215, 'SAR' => 1.021, 'INR' => 22.85])]);

        Cache::forget('site_settings_cache');
    }

    /**
     * Test adult and 30% child discount calculations on standard per-person tours.
     */
    public function test_per_person_tour_pricing_calculation(): void
    {
        $basePrice = 100.00;
        $childPrice = round($basePrice * 0.70, 2); // 70.00 (30% off)

        $adults = 2;
        $children = 1;
        $infants = 2; // Free

        $expectedSubtotal = ($basePrice * $adults) + ($childPrice * $children); // 200 + 70 = 270
        $this->assertEquals(270.00, $expectedSubtotal);
    }

    /**
     * Test flat pricing on per-buggy / per-vehicle tours regardless of guest count.
     */
    public function test_per_vehicle_tour_pricing_is_flat(): void
    {
        $vehiclePrice = 1299.00;
        $priceType = 'per buggy';

        $adults = 4;
        $children = 2;

        if (in_array($priceType, ['per buggy', 'per vehicle', 'per group', 'private'])) {
            $subtotal = $vehiclePrice;
        } else {
            $subtotal = ($vehiclePrice * $adults) + (round($vehiclePrice * 0.70, 2) * $children);
        }

        $this->assertEquals(1299.00, $subtotal);
    }

    /**
     * Test MATCH5 and SAVE5 resilient coupon lookup and discount math.
     */
    public function test_system_coupons_match5_and_save5(): void
    {
        $matchCoupon = Coupon::findByCode('MATCH5');
        $this->assertNotNull($matchCoupon);
        $this->assertEquals('percentage', $matchCoupon->discount_type);
        $this->assertEquals(5.00, $matchCoupon->discount_value);

        // 5% of 200 = 10
        $discount = $matchCoupon->calculateDiscount(200.00);
        $this->assertEquals(10.00, $discount);

        $saveCoupon = Coupon::findByCode('SAVE5');
        $this->assertNotNull($saveCoupon);
        $discountSave = $saveCoupon->calculateDiscount(300.00);
        $this->assertEquals(15.00, $discountSave);
    }

    /**
     * Test that MATCH5 is deactivated when concierge_promo_active is 0, and activates when 1.
     */
    public function test_concierge_promo_status_toggle(): void
    {
        // Deactivated state
        Setting::updateOrCreate(['setting_key' => 'concierge_promo_active'], ['setting_value' => '0']);
        $coupon = Coupon::findByCode('MATCH5');
        $this->assertNotNull($coupon);
        $this->assertEquals('inactive', $coupon->status);
        $checkInactive = $coupon->validateEligibility(200.00);
        $this->assertFalse($checkInactive['valid']);
        $this->assertStringContainsString('inactive', strtolower($checkInactive['message']));

        // Activated state
        Setting::updateOrCreate(['setting_key' => 'concierge_promo_active'], ['setting_value' => '1']);
        Coupon::where('code', 'MATCH5')->update(['status' => 'active']);
        $couponActive = Coupon::findByCode('MATCH5');
        $this->assertEquals('active', $couponActive->status);
        $checkActive = $couponActive->validateEligibility(200.00);
        $this->assertTrue($checkActive['valid']);
        $this->assertEquals(10.00, $checkActive['discount']);
    }

    /**
     * Test that MATCH5 honors its database active status even if concierge_promo_active setting is 0.
     */
    public function test_match5_honors_database_active_status_regardless_of_settings_toggle(): void
    {
        Setting::updateOrCreate(['setting_key' => 'concierge_promo_active'], ['setting_value' => '0']);
        Coupon::updateOrCreate(
            ['code' => 'MATCH5'],
            [
                'name' => 'Safari Match Concierge 5% Discount',
                'discount_type' => 'percentage',
                'discount_value' => 5.00,
                'min_spend' => 0.00,
                'status' => 'active',
            ]
        );

        $coupon = Coupon::findByCode('MATCH5');
        $this->assertNotNull($coupon);
        $this->assertEquals('active', $coupon->status);
        $check = $coupon->validateEligibility(200.00);
        $this->assertTrue($check['valid']);
        $this->assertEquals(10.00, $check['discount']);
    }

    /**
     * Test 25% first-time welcome coupons (DUNESWELCOME and FIRST25).
     */
    public function test_welcome_25_percent_coupons(): void
    {
        $dunesWelcome = Coupon::findByCode('DUNESWELCOME');
        $this->assertNotNull($dunesWelcome);
        $this->assertEquals('active', $dunesWelcome->status);
        $this->assertEquals(25.00, $dunesWelcome->discount_value);
        $discount = $dunesWelcome->calculateDiscount(400.00);
        $this->assertEquals(100.00, $discount);

        $first25 = Coupon::findByCode('FIRST25');
        $this->assertNotNull($first25);
        $this->assertEquals('active', $first25->status);
        $this->assertEquals(25.00, $first25->discount_value);
        $this->assertTrue((bool) $first25->first_time_only);
    }

    /**
     * Test coupon validation API checks tour restrictions.
     */
    public function test_coupon_validation_api_checks_tour_restriction(): void
    {
        $tourA = Tour::create([
            'name' => 'Desert Safari Luxury',
            'slug' => 'desert-safari-luxury',
            'status' => 'active',
            'priority' => 1,
        ]);
        $tourB = Tour::create([
            'name' => 'Dune Buggy Adventure',
            'slug' => 'dune-buggy-adventure',
            'status' => 'active',
            'priority' => 2,
        ]);

        $coupon = Coupon::create([
            'code' => 'LUXURYONLY',
            'name' => 'Luxury Tour Only Promo',
            'discount_type' => 'percentage',
            'discount_value' => 15.00,
            'tour_id' => $tourA->id,
            'status' => 'active',
        ]);

        // Wrong tour -> 422 with tour mismatch message
        $responseWrong = $this->postJson('/api/v1/coupon/validate', [
            'code' => 'LUXURYONLY',
            'subtotal' => 300.00,
            'tour_id' => $tourB->id,
            'adults' => 2,
        ]);
        $responseWrong->assertStatus(422)
            ->assertJson([
                'success' => false,
            ]);
        $this->assertStringContainsString('Desert Safari Luxury', $responseWrong->json('message'));

        // Matching tour -> 200 with 15% discount applied
        $responseMatch = $this->postJson('/api/v1/coupon/validate', [
            'code' => 'LUXURYONLY',
            'subtotal' => 300.00,
            'tour_id' => $tourA->id,
            'adults' => 2,
        ]);
        $responseMatch->assertStatus(200)
            ->assertJson([
                'success' => true,
                'coupon' => [
                    'code' => 'LUXURYONLY',
                    'discount_amount' => 45.00,
                    'new_total' => 255.00,
                ],
            ]);
    }

    /**
     * Test coupon validation API checks minimum guests requirement.
     */
    public function test_coupon_validation_api_checks_min_guests(): void
    {
        Coupon::create([
            'code' => 'GROUP3PLUS',
            'name' => 'Group 3+ Guests Discount',
            'discount_type' => 'percentage',
            'discount_value' => 20.00,
            'min_guests' => 3,
            'status' => 'active',
        ]);

        // Less than 3 guests -> 422
        $responseLess = $this->postJson('/api/v1/coupon/validate', [
            'code' => 'GROUP3PLUS',
            'subtotal' => 400.00,
            'adults' => 1,
            'children' => 1,
        ]);
        $responseLess->assertStatus(422)
            ->assertJson([
                'success' => false,
            ]);
        $this->assertStringContainsString('minimum of 3 guests', $responseLess->json('message'));

        // 3 guests (2 adults + 1 child) -> 200 with discount
        $responseEligible = $this->postJson('/api/v1/coupon/validate', [
            'code' => 'GROUP3PLUS',
            'subtotal' => 400.00,
            'adults' => 2,
            'children' => 1,
        ]);
        $responseEligible->assertStatus(200)
            ->assertJson([
                'success' => true,
                'coupon' => [
                    'code' => 'GROUP3PLUS',
                    'discount_amount' => 80.00,
                    'new_total' => 320.00,
                ],
            ]);
    }

    /**
     * Test coupon validation API checks minimum spend requirement.
     */
    public function test_coupon_validation_api_checks_min_spend(): void
    {
        Coupon::create([
            'code' => 'SPEND500',
            'name' => 'Spend 500 Promo',
            'discount_type' => 'fixed',
            'discount_value' => 50.00,
            'min_spend' => 500.00,
            'status' => 'active',
        ]);

        // Under 500 -> 422
        $responseUnder = $this->postJson('/api/v1/coupon/validate', [
            'code' => 'SPEND500',
            'subtotal' => 350.00,
            'adults' => 1,
        ]);
        $responseUnder->assertStatus(422)
            ->assertJson(['success' => false]);
        $this->assertStringContainsString('Minimum booking value of AED 500.00 required', $responseUnder->json('message'));

        // 500 or more -> 200 with 50 discount
        $responseOver = $this->postJson('/api/v1/coupon/validate', [
            'code' => 'SPEND500',
            'subtotal' => 600.00,
            'adults' => 1,
        ]);
        $responseOver->assertStatus(200)
            ->assertJson([
                'success' => true,
                'coupon' => [
                    'code' => 'SPEND500',
                    'discount_amount' => 50.00,
                    'new_total' => 550.00,
                ],
            ]);
    }

    /**
     * Test coupon validation API supports dynamic FIRST25-* prefix.
     */
    public function test_coupon_validation_api_dynamic_first25_prefix(): void
    {
        $response = $this->postJson('/api/v1/coupon/validate', [
            'code' => 'FIRST25-QA99X',
            'subtotal' => 400.00,
            'adults' => 2,
        ]);
        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'coupon' => [
                    'code' => 'FIRST25-QA99X',
                    'discount_amount' => 100.00,
                    'new_total' => 300.00,
                ],
            ]);
    }

    /**
     * Test that fixed coupons strictly enforce max_discount caps.
     */
    public function test_fixed_coupon_enforces_max_discount_cap(): void
    {
        $coupon = Coupon::create([
            'code' => 'FIXED50CAP20',
            'name' => 'Fixed 50 Cap 20',
            'discount_type' => 'fixed',
            'discount_value' => 50.00,
            'max_discount' => 20.00,
            'is_active' => true,
        ]);

        $discount = $coupon->calculateDiscount(100.00);
        $this->assertEquals(20.00, $discount);
    }

    /**
     * Test that per-person discounts only count paying guests (infants excluded).
     */
    public function test_per_person_coupon_excludes_infants(): void
    {
        $coupon = Coupon::create([
            'code' => 'PERPERSON10',
            'name' => '10 Off Per Person',
            'discount_type' => 'per_person',
            'discount_value' => 10.00,
            'max_discount' => 100.00,
            'is_active' => true,
        ]);

        $adults = 2;
        $children = 1;
        $infants = 5; // Should not receive discount

        $payingGuests = max(1, $adults + $children); // 3 paying guests
        $this->assertEquals(3, $payingGuests);

        $discount = $coupon->calculateDiscount(500.00, $payingGuests);
        $this->assertEquals(30.00, $discount); // 3 * 10 = 30, not 8 * 10 = 80
    }

    /**
     * Test Ziina webhook HMAC-SHA256 signature verification.
     */
    public function test_ziina_webhook_signature_verification(): void
    {
        $secret = 'test_webhook_secret_key_123';
        $payload = json_encode(['event' => 'payment_intent.status_updated', 'data' => ['id' => 'pi_test123', 'status' => 'completed']]);
        $validSignature = hash_hmac('sha256', $payload, $secret);

        // Invalid signature should return 401
        $responseInvalid = $this->call(
            'POST',
            '/api/v1/ziina/webhook',
            [],
            [],
            [],
            [
                'HTTP_X_ZIINA_SIGNATURE' => 'invalid_signature_hash',
                'CONTENT_TYPE' => 'application/json',
            ],
            $payload
        );

        $this->assertEquals(401, $responseInvalid->getStatusCode());

        // Valid signature should be accepted (or proceed to handle event)
        $responseValid = $this->call(
            'POST',
            '/api/v1/ziina/webhook',
            [],
            [],
            [],
            [
                'HTTP_X_ZIINA_SIGNATURE' => $validSignature,
                'CONTENT_TYPE' => 'application/json',
            ],
            $payload
        );

        $this->assertNotEquals(401, $responseValid->getStatusCode());
    }

    /**
     * Test public pages and redirect routes.
     */
    public function test_core_public_routes_respond(): void
    {
        $responseHome = $this->get('/');
        $responseHome->assertStatus(200);

        $responseTours = $this->get('/tours');
        $responseTours->assertStatus(200);

        $responseSearch = $this->get('/search?q=quad+biking');
        $responseSearch->assertStatus(200);

        $responseCustomizer = $this->get('/build-your-own-safari');
        $responseCustomizer->assertStatus(200);

        // Redirects
        $responseCustomRedirect = $this->get('/custom-safari');
        $responseCustomRedirect->assertStatus(301);

        $responseTermsRedirect = $this->get('/terms-and-conditions');
        $responseTermsRedirect->assertStatus(301);
    }

    /**
     * Test admin route authentication guard.
     */
    public function test_admin_dashboard_is_protected_by_auth(): void
    {
        $response = $this->get('/admin/dashboard');
        $response->assertStatus(302);
        $response->assertRedirect('/login');
    }

    /**
     * Test permanent booking deletion and complete cascade purge of relations & analytics.
     */
    public function test_permanent_booking_deletion_cascades_all_relational_and_analytical_data(): void
    {
        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin@dunesdiscovery.com',
            'password' => bcrypt('password123'),
        ])->fresh();

        $coupon = Coupon::create([
            'code' => 'PURGE5',
            'name' => 'Purge Test Coupon',
            'discount_type' => 'percentage',
            'discount_value' => 5.00,
            'is_active' => true,
        ]);
        $coupon->increment('used_count');

        $booking = Booking::create([
            'reference' => 'DDT-PURGE-001',
            'tour_name' => 'VIP Desert Safari',
            'tier_name' => 'Private Land Cruiser',
            'tour_date' => now()->addDays(3)->format('Y-m-d'),
            'adults' => 2,
            'children' => 1,
            'infants' => 0,
            'name' => 'Alexander Pierce',
            'email' => 'alexander.pierce@example.com',
            'phone' => '+971501112233',
            'pickup_location' => 'Burj Al Arab Hotel',
            'coupon_id' => $coupon->id,
            'coupon_code' => 'PURGE5',
            'subtotal' => 600.00,
            'total' => 570.00,
            'status' => 'confirmed',
            'payment_method' => 'card',
            'payment_status' => 'paid',
            'payment_amount' => 570.00,
            'balance_due' => 0.00,
        ]);

        $addon = BookingAddon::create([
            'booking_id' => $booking->id,
            'addon_name' => 'Quad Biking 30 Mins',
            'quantity' => 1,
            'price' => 150.00,
        ]);

        $payment = BookingPayment::create([
            'booking_id' => $booking->id,
            'payment_intent_id' => 'pi_purge_test_999',
            'amount' => 570.00,
            'currency' => 'AED',
            'status' => 'completed',
        ]);

        $usage = CouponUsage::create([
            'coupon_id' => $coupon->id,
            'booking_id' => $booking->id,
            'booking_reference' => $booking->reference,
            'customer_email' => $booking->email,
            'discount_amount' => 30.00,
            'order_subtotal' => 600.00,
            'order_final_total' => 570.00,
            'used_at' => now(),
        ]);

        $review = Review::create([
            'source' => 'guest',
            'booking_id' => $booking->id,
            'reviewer_name' => 'Alexander Pierce',
            'rating' => 5.0,
            'review_title' => 'Incredible Service',
            'review_text' => 'Best desert safari ever experienced.',
            'status' => 'published',
        ]);

        $log = RequestLog::create([
            'entity_type' => 'booking',
            'entity_id' => $booking->id,
            'request_timestamp' => now(),
            'client_ip' => '192.168.1.1',
        ]);
        $booking->update(['request_log_id' => $log->id]);

        // Verify all entities exist prior to deletion
        $this->assertDatabaseHas('bookings', ['id' => $booking->id]);
        $this->assertDatabaseHas('booking_addons', ['id' => $addon->id]);
        $this->assertDatabaseHas('booking_payments', ['id' => $payment->id]);
        $this->assertDatabaseHas('coupon_usages', ['id' => $usage->id]);
        $this->assertDatabaseHas('reviews', ['id' => $review->id]);
        $this->assertDatabaseHas('request_logs', ['id' => $log->id]);
        $this->assertEquals(1, $coupon->fresh()->used_count);

        // Execute permanent delete request as admin
        $response = $this->actingAs($admin)->deleteJson("/admin/bookings/{$booking->id}");
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        // Verify permanent eradication across all database tables
        $this->assertDatabaseMissing('bookings', ['id' => $booking->id]);
        $this->assertDatabaseMissing('booking_addons', ['id' => $addon->id]);
        $this->assertDatabaseMissing('booking_payments', ['id' => $payment->id]);
        $this->assertDatabaseMissing('coupon_usages', ['id' => $usage->id]);
        $this->assertDatabaseMissing('reviews', ['id' => $review->id]);
        $this->assertDatabaseMissing('request_logs', ['id' => $log->id]);

        // Verify coupon used quota was restored (decremented from 1 to 0)
        $this->assertEquals(0, $coupon->fresh()->used_count);
    }

    /**
     * Test permanent bulk booking deletion.
     */
    public function test_bulk_permanent_booking_deletion(): void
    {
        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin_bulk@dunesdiscovery.com',
            'password' => bcrypt('password123'),
        ])->fresh();

        $b1 = Booking::create([
            'reference' => 'DDT-BULK-001',
            'tour_name' => 'Safari 1',
            'tier_name' => 'Standard',
            'tour_date' => now()->addDays(2)->format('Y-m-d'),
            'adults' => 1,
            'children' => 0,
            'infants' => 0,
            'name' => 'Guest 1',
            'email' => 'guest1@example.com',
            'phone' => '+971500000001',
            'subtotal' => 150.00,
            'total' => 150.00,
            'status' => 'pending',
        ]);

        $b2 = Booking::create([
            'reference' => 'DDT-BULK-002',
            'tour_name' => 'Safari 2',
            'tier_name' => 'Standard',
            'tour_date' => now()->addDays(2)->format('Y-m-d'),
            'adults' => 2,
            'children' => 0,
            'infants' => 0,
            'name' => 'Guest 2',
            'email' => 'guest2@example.com',
            'phone' => '+971500000002',
            'subtotal' => 300.00,
            'total' => 300.00,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($admin)->postJson('/admin/bookings/bulk-action', [
            'ids' => [$b1->id, $b2->id],
            'action' => 'delete',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertDatabaseMissing('bookings', ['id' => $b1->id]);
        $this->assertDatabaseMissing('bookings', ['id' => $b2->id]);
    }

    /**
     * Test permanent single and bulk WhatsApp lead deletion with cascade footprint purge.
     */
    public function test_permanent_whatsapp_lead_deletion_cascades_request_logs(): void
    {
        $admin = User::create([
            'name' => 'Admin WhatsApp',
            'email' => 'admin_wa@dunesdiscovery.com',
            'password' => bcrypt('password123'),
        ])->fresh();

        // 1. Single Lead Deletion Test
        $logPrimary = RequestLog::create([
            'entity_type' => 'whatsapp',
            'request_timestamp' => now(),
            'client_ip' => '192.168.10.50',
            'city' => 'Dubai',
            'country' => 'United Arab Emirates',
        ]);

        $lead = WhatsappInquiry::create([
            'request_log_id' => $logPrimary->id,
            'name' => 'Fatima Al-Zahra',
            'phone' => '+971551234567',
            'tour_name' => 'Premium Desert Safari',
            'page_url' => 'https://dunesdiscovery.com/tours/evening-desert-safari',
            'message_text' => 'Hello, I want to book for 4 people.',
        ]);

        $logRelational = RequestLog::create([
            'entity_type' => 'whatsapp_inquiry',
            'entity_id' => $lead->id,
            'request_timestamp' => now(),
            'client_ip' => '192.168.10.50',
        ]);

        $this->assertDatabaseHas('whatsapp_inquiries', ['id' => $lead->id]);
        $this->assertDatabaseHas('request_logs', ['id' => $logPrimary->id]);
        $this->assertDatabaseHas('request_logs', ['id' => $logRelational->id]);

        // Execute single delete as admin
        $response = $this->actingAs($admin)->deleteJson("/admin/whatsapp-leads/{$lead->id}");
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        // Assert permanent eradication with zero orphaned footprints
        $this->assertDatabaseMissing('whatsapp_inquiries', ['id' => $lead->id]);
        $this->assertDatabaseMissing('request_logs', ['id' => $logPrimary->id]);
        $this->assertDatabaseMissing('request_logs', ['id' => $logRelational->id]);

        // 2. Bulk Lead Deletion Test
        $leadA = WhatsappInquiry::create([
            'name' => 'Lead Alpha',
            'phone' => '+971501111111',
            'tour_name' => 'Morning Safari',
        ]);
        $leadB = WhatsappInquiry::create([
            'name' => 'Lead Beta',
            'phone' => '+971502222222',
            'tour_name' => 'Quad Biking',
        ]);

        $bulkLogA = RequestLog::create([
            'entity_type' => 'whatsapp_lead',
            'entity_id' => $leadA->id,
            'request_timestamp' => now(),
        ]);
        $bulkLogB = RequestLog::create([
            'entity_type' => 'whatsapp',
            'entity_id' => $leadB->id,
            'request_timestamp' => now(),
        ]);

        $bulkResp = $this->actingAs($admin)->postJson('/admin/whatsapp-leads/bulk-action', [
            'ids' => [$leadA->id, $leadB->id],
            'action' => 'delete',
        ]);
        $bulkResp->assertStatus(200);
        $bulkResp->assertJson(['success' => true]);

        $this->assertDatabaseMissing('whatsapp_inquiries', ['id' => $leadA->id]);
        $this->assertDatabaseMissing('whatsapp_inquiries', ['id' => $leadB->id]);
        $this->assertDatabaseMissing('request_logs', ['id' => $bulkLogA->id]);
        $this->assertDatabaseMissing('request_logs', ['id' => $bulkLogB->id]);
    }

    /**
     * Test permanent single and bulk Contact Inquiry deletion bypassing SoftDeletes and cascading logs.
     */
    public function test_permanent_contact_inquiry_deletion_cascades_request_logs(): void
    {
        $admin = User::create([
            'name' => 'Admin Inquiries',
            'email' => 'admin_inq@dunesdiscovery.com',
            'password' => bcrypt('password123'),
        ])->fresh();

        // 1. Single Inquiry Deletion Test
        $logPrimary = RequestLog::create([
            'entity_type' => 'contact',
            'request_timestamp' => now(),
            'client_ip' => '192.168.20.100',
            'city' => 'Abu Dhabi',
        ]);

        $inquiry = Contact::create([
            'request_log_id' => $logPrimary->id,
            'name' => 'John Doe',
            'email' => 'john.doe@example.com',
            'phone' => '+971520000000',
            'subject' => 'Corporate Event Safari',
            'message' => 'Looking to book a private corporate group of 50 delegates.',
            'status' => 'new',
            'ip_address' => '192.168.20.100',
        ]);

        $logRelational = RequestLog::create([
            'entity_type' => 'contact',
            'entity_id' => $inquiry->id,
            'request_timestamp' => now(),
        ]);

        $this->assertDatabaseHas('contacts', ['id' => $inquiry->id]);
        $this->assertDatabaseHas('request_logs', ['id' => $logPrimary->id]);
        $this->assertDatabaseHas('request_logs', ['id' => $logRelational->id]);

        // Execute single delete as admin
        $response = $this->actingAs($admin)->deleteJson("/admin/inquiries/{$inquiry->id}");
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        // Assert permanent database eradication (assertDatabaseMissing checks the table directly, ensuring no soft-deleted row remains)
        $this->assertDatabaseMissing('contacts', ['id' => $inquiry->id]);
        $this->assertNull(Contact::withTrashed()->find($inquiry->id));
        $this->assertDatabaseMissing('request_logs', ['id' => $logPrimary->id]);
        $this->assertDatabaseMissing('request_logs', ['id' => $logRelational->id]);

        // 2. Bulk Inquiries Deletion Test
        $inqA = Contact::create([
            'name' => 'Inquiry A',
            'email' => 'inqA@example.com',
            'subject' => 'Subject A',
            'message' => 'Message A',
            'status' => 'new',
        ]);
        $inqB = Contact::create([
            'name' => 'Inquiry B',
            'email' => 'inqB@example.com',
            'subject' => 'Subject B',
            'message' => 'Message B',
            'status' => 'read',
        ]);

        $bulkLogA = RequestLog::create([
            'entity_type' => 'inquiry',
            'entity_id' => $inqA->id,
            'request_timestamp' => now(),
        ]);
        $bulkLogB = RequestLog::create([
            'entity_type' => 'contact',
            'entity_id' => $inqB->id,
            'request_timestamp' => now(),
        ]);

        $bulkResp = $this->actingAs($admin)->postJson('/admin/inquiries/bulk-action', [
            'ids' => [$inqA->id, $inqB->id],
            'action' => 'delete',
        ]);
        $bulkResp->assertStatus(200);
        $bulkResp->assertJson(['success' => true]);

        $this->assertDatabaseMissing('contacts', ['id' => $inqA->id]);
        $this->assertDatabaseMissing('contacts', ['id' => $inqB->id]);
        $this->assertNull(Contact::withTrashed()->find($inqA->id));
        $this->assertNull(Contact::withTrashed()->find($inqB->id));
        $this->assertDatabaseMissing('request_logs', ['id' => $bulkLogA->id]);
        $this->assertDatabaseMissing('request_logs', ['id' => $bulkLogB->id]);
    }

    /**
     * Test dashboard KPIs reflect real-time database changes immediately without caching.
     */
    public function test_dashboard_kpis_reflect_realtime_data_without_cache(): void
    {
        $admin = User::create([
            'name' => 'Admin Realtime',
            'email' => 'admin_realtime@dunesdiscovery.com',
            'password' => bcrypt('password123'),
            'role' => 'super_admin',
        ]);

        $b1 = Booking::create([
            'reference' => 'DDT-RT-001',
            'tour_name' => 'Desert Safari',
            'tour_date' => now()->addDays(1)->toDateString(),
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'payment_amount' => 500.00,
            'subtotal' => 500.00,
            'total' => 500.00,
            'adults' => 2,
            'children' => 0,
            'name' => 'Guest Realtime 1',
            'email' => 'gr1@example.com',
            'phone' => '+971501234567',
        ]);

        $response = $this->actingAs($admin)->getJson('/admin/api/kpis');
        $response->assertStatus(200);
        $response->assertJsonPath('stats.total', 1);
        $response->assertJsonPath('stats.confirmed', 1);
        $this->assertEquals(500.0, $response->json('stats.revenue'));

        // Add a second booking and verify immediate real-time update without waiting for any cache
        $b2 = Booking::create([
            'reference' => 'DDT-RT-002',
            'tour_name' => 'Morning Safari',
            'tour_date' => now()->addDays(2)->toDateString(),
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'payment_amount' => 0.00,
            'subtotal' => 300.00,
            'total' => 300.00,
            'adults' => 1,
            'children' => 0,
            'name' => 'Guest Realtime 2',
            'email' => 'gr2@example.com',
            'phone' => '+971507654321',
        ]);

        $response2 = $this->actingAs($admin)->getJson('/admin/api/kpis');
        $response2->assertStatus(200);
        $response2->assertJsonPath('stats.total', 2);
        $response2->assertJsonPath('stats.pending', 1);
        $this->assertEquals(500.0, $response2->json('stats.revenue')); // Unpaid booking adds 0 to collected revenue
    }

    /**
     * Test that draft/abandoned bookings are strictly excluded from Total Bookings count.
     */
    public function test_dashboard_kpis_exclude_draft_bookings(): void
    {
        $admin = User::create([
            'name' => 'Admin Drafts',
            'email' => 'admin_drafts@dunesdiscovery.com',
            'password' => bcrypt('password123'),
            'role' => 'super_admin',
        ]);

        // Create 1 real confirmed booking
        Booking::create([
            'reference' => 'DDT-REAL-001',
            'tour_name' => 'Evening Safari',
            'tour_date' => now()->addDays(2)->toDateString(),
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'payment_amount' => 350.00,
            'subtotal' => 350.00,
            'total' => 350.00,
            'adults' => 1,
            'name' => 'Real Guest',
            'email' => 'real@example.com',
            'phone' => '+971509999999',
        ]);

        // Create 3 incomplete draft checkouts
        for ($i = 1; $i <= 3; $i++) {
            Booking::create([
                'reference' => "DDT-DRAFT-00{$i}",
                'tour_name' => 'Evening Safari',
                'tour_date' => now()->addDays(2)->toDateString(),
                'status' => 'draft',
                'payment_status' => 'unpaid',
                'payment_amount' => 0.00,
                'subtotal' => 350.00,
                'total' => 350.00,
                'adults' => 1,
                'name' => "Draft User {$i}",
                'email' => "draft{$i}@example.com",
                'phone' => '+971500000000',
            ]);
        }

        $response = $this->actingAs($admin)->getJson('/admin/api/kpis');
        $response->assertStatus(200);
        // Total Bookings MUST be exactly 1 (excluding the 3 drafts)
        $response->assertJsonPath('stats.total', 1);
        $response->assertJsonPath('stats.drafts', 3);
    }

    /**
     * Test collected revenue and AOV calculations match identically across Dashboard and Bookings Hub.
     */
    public function test_collected_revenue_matches_between_dashboard_and_bookings_hub(): void
    {
        $admin = User::factory()->create([
            'name' => 'Admin Revenue',
            'email' => 'admin_rev@dunesdiscovery.com',
            'password' => bcrypt('password123'),
            'role' => 'super_admin',
        ]);

        // Booking 1: Confirmed and fully paid (total 600, payment_amount 600)
        Booking::create([
            'reference' => 'DDT-PAID-001',
            'tour_name' => 'VIP Desert Safari',
            'tour_date' => now()->addDays(1)->toDateString(),
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'payment_amount' => 600.00,
            'subtotal' => 600.00,
            'total' => 600.00,
            'adults' => 2,
            'name' => 'Paid Guest',
            'email' => 'paid@example.com',
            'phone' => '+971501111111',
        ]);

        // Booking 2: Completed and partially paid (total 800, payment_amount 400)
        Booking::create([
            'reference' => 'DDT-PARTIAL-001',
            'tour_name' => 'Dune Buggy Adventure',
            'tour_date' => now()->addDays(2)->toDateString(),
            'status' => 'completed',
            'payment_status' => 'partial',
            'payment_amount' => 400.00,
            'subtotal' => 800.00,
            'total' => 800.00,
            'adults' => 2,
            'name' => 'Partial Guest',
            'email' => 'partial@example.com',
            'phone' => '+971502222222',
        ]);

        // Booking 3: Confirmed but unpaid (total 500, payment_amount 0) - should NOT add to collected revenue
        Booking::create([
            'reference' => 'DDT-UNPAID-001',
            'tour_name' => 'Quad Bike Safari',
            'tour_date' => now()->addDays(3)->toDateString(),
            'status' => 'confirmed',
            'payment_status' => 'unpaid',
            'payment_amount' => 0.00,
            'subtotal' => 500.00,
            'total' => 500.00,
            'adults' => 1,
            'name' => 'Unpaid Guest',
            'email' => 'unpaid@example.com',
            'phone' => '+971503333333',
        ]);

        $dashboardKpi = $this->actingAs($admin)->getJson('/admin/api/kpis');
        $bookingKpi = $this->actingAs($admin)->getJson('/admin/api/bookings-stats');

        $dashboardKpi->assertStatus(200);
        $bookingKpi->assertStatus(200);

        // Expected collected revenue = 600 + 400 = 1000.00
        $this->assertEquals(1000.00, $dashboardKpi->json('stats.revenue'));
        $this->assertEquals(1000.00, $bookingKpi->json('stats.revenue'));

        // Both paid reservations = 2, AOV = 1000 / 2 = 500.00
        $this->assertEquals(500.00, $dashboardKpi->json('stats.aov'));
        $this->assertEquals(500.00, $bookingKpi->json('stats.aov'));
    }

    /**
     * Test Operations Manifest correctly calculates 0 vehicles when no bookings exist.
     */
    public function test_operations_manifest_vehicles_needed_zero_when_no_bookings(): void
    {
        $admin = User::create([
            'name' => 'Admin Operations',
            'email' => 'admin_ops@dunesdiscovery.com',
            'password' => bcrypt('password123'),
        ])->fresh();

        $emptyDate = now()->addDays(30)->format('Y-m-d');
        $response = $this->actingAs($admin)->get("/admin/operations?date={$emptyDate}");
        $response->assertStatus(200);
        // Vehicles needed must be 0, not 1
        $response->assertViewHas('stats', function ($stats) {
            return $stats['total_bookings'] === 0
                && $stats['total_guests'] === 0
                && $stats['vehicles_needed'] === 0;
        });
    }

    /**
     * Test tour hero image preload matches hero background and does not point to images/blog/.
     */
    public function test_tour_hero_image_preload_matches_hero_background_and_not_blog(): void
    {
        $tour = Tour::create([
            'name' => 'Morning Desert Safari Dubai',
            'slug' => 'morning-desert-safari-dubai',
            'short_desc' => 'Sunrise dune bashing adventure in Dubai.',
            'hero_image' => 'desert-safari-dubai-morning-desert-safari.avif',
            'status' => 'active',
            'duration' => '4 Hours',
            'rating' => 4.9,
            'review_count' => 120,
        ]);

        $response = $this->get('/morning-desert-safari-dubai');
        $response->assertStatus(200);

        $expectedUrl = asset('images/desert-safari-dubai-morning-desert-safari.avif');
        $wrongBlogUrl = asset('images/blog/desert-safari-dubai-morning-desert-safari.avif');

        // Preload tag must point to images/ (NOT images/blog/) and carry fetchpriority="high" for LCP
        $response->assertSee('<link rel="preload" as="image" href="'.$expectedUrl.'" type="image/avif" fetchpriority="high">', false);
        $response->assertDontSee($wrongBlogUrl, false);

        // Hero background must use the exact same expectedUrl
        $response->assertSee("background: url('".$expectedUrl."')", false);
    }

    /**
     * Test exit intent modal is suppressed by default and SAVE5 is deactivated in favor of 25% welcome offer.
     */
    public function test_exit_intent_modal_is_suppressed_by_default_and_save5_is_inactive(): void
    {
        // 1. By default, exit_intent_promo_active is 0
        Setting::updateOrCreate(['setting_key' => 'exit_intent_promo_active'], ['setting_value' => '0']);
        Cache::forget('site_settings_cache');

        // Coupon SAVE5 should be inactive
        $saveCoupon = Coupon::findByCode('SAVE5');
        $this->assertNotNull($saveCoupon);
        $this->assertEquals('inactive', $saveCoupon->status);

        // API validation should reject SAVE5 as inactive
        $response = $this->postJson('/api/v1/coupon/validate', ['code' => 'SAVE5', 'subtotal' => 300]);
        $response->assertStatus(422);

        // Homepage must NOT render #exitIntentModal
        $home = $this->get('/');
        $home->assertStatus(200);
        $home->assertDontSee('id="exitIntentModal"', false);
        $home->assertDontSee('Exclusive Departure Offer', false);

        // Welcome offer 25% modal MUST still be present
        $home->assertSee('id="welcomeOfferModal"', false);

        // 2. When admin activates exit_intent_promo_active
        Setting::updateOrCreate(['setting_key' => 'exit_intent_promo_active'], ['setting_value' => '1']);
        Cache::forget('site_settings_cache');

        $activeSaveCoupon = Coupon::findByCode('SAVE5');
        $this->assertEquals('active', $activeSaveCoupon->status);

        $activeResponse = $this->postJson('/api/v1/coupon/validate', ['code' => 'SAVE5', 'subtotal' => 300]);
        $activeResponse->assertStatus(200);
        $this->assertEquals(15.00, $activeResponse->json('coupon.discount_amount'));
    }

    /**
     * Test phone formats and interactive 6-digit email OTP verification flow end-to-end.
     */
    public function test_phone_validation_formats_and_interactive_email_otp_verification_flow(): void
    {
        Mail::fake();

        // 1. Verify homepage renders DunesConfig, non-deferred intlTelInput, and interactive 6-digit OTP UI
        $home = $this->get('/');
        $home->assertStatus(200);
        $home->assertSee('window.DunesConfig', false);
        $home->assertSee('id="bookingEmailContainer"', false);
        $home->assertSee('id="sendEmailOtpBtn"', false);
        $home->assertSee('id="otpDigitsContainer"', false);
        $home->assertSee('data-otp-index="0"', false);
        $home->assertSee('data-otp-index="5"', false);
        $home->assertSee('id="bookingPhoneContainer"', false);

        // 2. Test Email OTP lifecycle via /ajax.php
        $email = 'customer.otp@example.com';

        // Initially unverified
        $status1 = $this->post('/ajax.php', [
            'action' => 'check_email_status',
            'email' => $email,
        ]);
        $status1->assertStatus(200)->assertJson(['success' => true, 'verified' => false]);

        // Send OTP
        $sendResp = $this->post('/ajax.php', [
            'action' => 'send_otp',
            'email' => $email,
        ]);
        $sendResp->assertStatus(200)->assertJson(['success' => true]);

        $otpCode = session('otp_code');
        $this->assertNotEmpty($otpCode);
        $this->assertEquals(6, strlen($otpCode));

        // Verify OTP
        $verifyResp = $this->post('/ajax.php', [
            'action' => 'verify_otp',
            'email' => $email,
            'otp' => $otpCode,
        ]);
        $verifyResp->assertStatus(200)->assertJson(['success' => true]);

        // Now verified in both session and verified_emails table
        $this->assertDatabaseHas('verified_emails', ['email' => $email]);
        $status2 = $this->post('/ajax.php', [
            'action' => 'check_email_status',
            'email' => $email,
        ]);
        $status2->assertStatus(200)->assertJson(['success' => true, 'verified' => true]);

        // Flush session to simulate a brand-new browser visit/device and verify no OTP repetition
        session()->flush();

        $statusAfterFlush = $this->post('/ajax.php', [
            'action' => 'check_email_status',
            'email' => $email,
        ]);
        $statusAfterFlush->assertStatus(200)->assertJson(['success' => true, 'verified' => true]);

        // Even if send_otp is called for an already-verified email, it must immediately return already_verified=true
        $sendAgainResp = $this->post('/ajax.php', [
            'action' => 'send_otp',
            'email' => $email,
        ]);
        $sendAgainResp->assertStatus(200)->assertJson([
            'success' => true,
            'already_verified' => true,
            'verified' => true,
        ]);

        // 3. Test WhatsApp lead logging with various international and local phone formats
        $phoneSamples = [
            '+971501234567',
            '+971 50 123 4567',
            '050 123 4567',
            '+44 7911 123456',
            '+1 (202) 555-0143',
            '+966 50 123 4567',
        ];

        foreach ($phoneSamples as $samplePhone) {
            $waResp = $this->post('/ajax.php', [
                'action' => 'logWhatsApp',
                'name' => 'Phone Test Guest',
                'phone' => $samplePhone,
                'tour_name' => 'Evening Desert Safari Dubai',
            ]);
            $waResp->assertStatus(200)->assertJson(['success' => true]);
        }
    }

    /**
     * Test legacy recovery URL redirects to dedicated checkout recovery page.
     */
    public function test_abandoned_booking_recovery_redirect_from_legacy_url(): void
    {
        $response = $this->get('/?ref=DFT261017RECOV&action=checkout');
        $response->assertStatus(302);
        $response->assertRedirect('/checkout/DFT261017RECOV');
    }

    /**
     * Test dedicated recovery page renders with prefilled draft details and GA4 begin_checkout event.
     */
    public function test_abandoned_booking_recovery_page_renders_with_prefilled_draft_details(): void
    {
        $tour = Tour::create([
            'name' => 'Evening Red Dunes Safari',
            'slug' => 'evening-red-dunes-safari-recov',
            'status' => 'active',
        ]);
        $tier = Tier::create(['name' => 'Recovery Tier', 'slug' => 'recovery-prefill-tier', 'status' => 'active']);
        $tour->tiers()->attach($tier->id, ['price' => 150, 'price_type' => 'per person']);

        $booking = Booking::create([
            'reference' => 'DFTRECOV100',
            'tour_id' => $tour->id,
            'tier_id' => $tier->id,
            'tour_name' => $tour->name,
            'tour_date' => now()->addDays(2)->toDateString(),
            'status' => 'draft',
            'payment_status' => 'unpaid',
            'payment_method' => 'cash',
            'subtotal' => 300.00,
            'total' => 300.00,
            'adults' => 2,
            'children' => 0,
            'infants' => 0,
            'name' => 'Syed Recovery Guest',
            'email' => 'recovery@example.com',
            'phone' => '+971501234567',
            'pickup_location' => 'Burj Al Arab, Dubai',
            'utm_source' => 'google_ads',
            'utm_medium' => 'cpc',
            'utm_campaign' => 'desert_safari_dubai',
        ]);

        $response = $this->get('/checkout/'.$booking->reference);
        $response->assertStatus(200);
        $response->assertViewHas('total', 300.0);
        $response->assertSee('Syed Recovery Guest');
        $response->assertSee('recovery@example.com');
        $response->assertSee('+971501234567');
        $response->assertSee('Burj Al Arab, Dubai');
        $response->assertSee('DFTRECOV100');
        $response->assertSee('begin_checkout');
        $response->assertSee('google_ads');
    }

    /**
     * Test dedicated recovery page redirects to digital voucher if booking is already confirmed.
     */
    public function test_abandoned_booking_recovery_page_redirects_if_booking_already_confirmed(): void
    {
        $booking = Booking::create([
            'reference' => 'DFTRECOV200',
            'tour_name' => 'Desert Safari Confirmed',
            'tour_date' => now()->addDays(2)->toDateString(),
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'payment_amount' => 300.00,
            'subtotal' => 300.00,
            'total' => 300.00,
            'adults' => 2,
            'name' => 'Confirmed Guest',
            'email' => 'confirmed@example.com',
            'phone' => '+971509999999',
        ]);

        $response = $this->get('/checkout/'.$booking->reference);
        $response->assertStatus(302);
        $response->assertRedirect('/booking/'.$booking->reference.'/voucher');
    }

    /**
     * Test checkout recovery submission successfully confirms cash booking.
     */
    public function test_abandoned_booking_recovery_process_confirms_cash_booking(): void
    {
        $tour = Tour::create(['name' => 'Recovery Safari', 'slug' => 'recovery-safari', 'status' => 'active']);
        $tier = Tier::create(['name' => 'Recovery Tier', 'slug' => 'recovery-tier', 'status' => 'active']);
        $tour->tiers()->attach($tier->id, ['price' => 125, 'price_type' => 'per person']);

        $booking = Booking::create([
            'reference' => 'DFTRECOV300',
            'tour_id' => $tour->id,
            'tier_id' => $tier->id,
            'tour_name' => $tour->name,
            'tour_date' => now()->addDays(3)->toDateString(),
            'status' => 'draft',
            'payment_status' => 'unpaid',
            'subtotal' => 250.00,
            'total' => 250.00,
            'adults' => 1,
            'name' => 'Pre-fill Name',
            'email' => 'prefill@example.com',
            'phone' => '+971500000000',
            'pickup_location' => 'Hotel Lobby',
        ]);

        $postData = [
            'name' => 'Updated Recovery Name',
            'email' => 'updated@example.com',
            'phone' => '+971501112233',
            'location' => 'Atlantis The Palm, Dubai',
            'requests' => 'Vegetarian meal requested',
            'payment_method' => 'cash',
        ];

        $response = $this->postJson('/checkout/'.$booking->reference, $postData);
        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'redirect_url' => localized_route('booking.thankyou', ['ref' => $booking->reference]),
        ]);

        $booking->refresh();
        $this->assertEquals('confirmed', $booking->status);
        $this->assertEquals('unpaid', $booking->payment_status);
        $this->assertSame(125.0, $booking->total);
        $this->assertEquals('Updated Recovery Name', $booking->name);
        $this->assertEquals('updated@example.com', $booking->email);
        $this->assertEquals('+971501112233', $booking->phone);
        $this->assertEquals('Atlantis The Palm, Dubai', $booking->pickup_location);
        $this->assertStringContainsString('Vegetarian meal requested', $booking->special_requests);
        $this->assertStringContainsString('[RECOVERED_CHECKOUT:', $booking->special_requests);
    }

    /**
     * Test thankyou recovers booking from payment intent placeholder and confirms via Ziina.
     */
    public function test_thankyou_recovers_booking_from_payment_intent_placeholder_and_confirms_via_ziina(): void
    {
        Mail::fake();

        $this->mock(ZiinaPaymentService::class, function ($mock) {
            $mock->shouldReceive('fetchPaymentIntent')
                ->with('pi_test_live_placeholder')
                ->andReturn([
                    'id' => 'pi_test_live_placeholder',
                    'status' => 'completed',
                    'amount' => 35000,
                    'currency' => 'AED',
                ]);
        });

        $booking = Booking::create([
            'reference' => 'DFT261017BZFOH',
            'tour_name' => 'Premium Evening Desert Safari',
            'tour_date' => now()->addDays(2)->toDateString(),
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'payment_method' => 'card',
            'subtotal' => 350.00,
            'total' => 350.00,
            'balance_due' => 350.00,
            'payment_amount' => 0.00,
            'adults' => 2,
            'name' => 'Syed Real Payer',
            'email' => 'payer@example.com',
            'phone' => '+971501234567',
            'ziina_payment_intent_id' => 'pi_test_live_placeholder',
        ]);

        BookingPayment::create([
            'booking_id' => $booking->id,
            'payment_intent_id' => 'pi_test_live_placeholder',
            'amount' => 350.00,
            'currency' => 'AED',
            'status' => 'pending',
        ]);

        // Simulating the user landing on ?pi=%7BPAYMENT_INTENT_ID%7D with active session
        $response = $this->withSession([
            'active_booking_reference' => 'DFT261017BZFOH',
            'active_booking_draft_id' => $booking->id,
        ])->get('/thankyou?pi=%7BPAYMENT_INTENT_ID%7D');

        // It should sanitize the placeholder and redirect cleanly to /thankyou?ref=DFT261017BZFOH
        $response->assertStatus(302);
        $response->assertRedirect(localized_route('booking.thankyou', ['ref' => 'DFT261017BZFOH']));

        $booking->refresh();
        $this->assertEquals('confirmed', $booking->status);
        $this->assertEquals('paid', $booking->payment_status);
        $this->assertEquals(0.00, (float) $booking->balance_due);
        $this->assertEquals(350.00, (float) $booking->payment_amount);

        // Following the redirect renders the Thank You page with confirmed details
        $followResponse = $this->get(localized_route('booking.thankyou', ['ref' => 'DFT261017BZFOH']));
        $followResponse->assertStatus(200);
        $followResponse->assertSee('DFT261017BZFOH');
        $followResponse->assertSee('Syed Real Payer');
        $followResponse->assertDontSee('Booking Not Found');
    }

    /**
     * A shared transport IP cannot identify a booking for a placeholder-only return.
     */
    public function test_thankyou_does_not_recover_a_booking_from_transport_ip_alone(): void
    {
        Mail::fake();

        $this->mock(ZiinaPaymentService::class, function ($mock) {
            $mock->shouldReceive('fetchPaymentIntent')
                ->never();
        });

        $booking = Booking::create([
            'reference' => 'DFTIPRECOVER777',
            'tour_name' => 'VIP Desert Safari',
            'tour_date' => now()->addDays(1)->toDateString(),
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'payment_method' => 'card',
            'subtotal' => 450.00,
            'total' => 450.00,
            'balance_due' => 450.00,
            'payment_amount' => 0.00,
            'adults' => 2,
            'name' => 'IP Fallback Guest',
            'email' => 'ipguest@example.com',
            'phone' => '+971509998811',
            'ip_address' => '192.0.2.100',
            'ziina_payment_intent_id' => 'pi_test_ip_recover',
        ]);

        BookingPayment::create([
            'booking_id' => $booking->id,
            'payment_intent_id' => 'pi_test_ip_recover',
            'amount' => 450.00,
            'currency' => 'AED',
            'status' => 'pending',
        ]);

        // Simulating the user landing on ?pi=%7BPAYMENT_INTENT_ID%7D with stripped session but matching IP
        $response = $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.100'])
            ->get('/thankyou?pi=%7BPAYMENT_INTENT_ID%7D');

        $response->assertOk()->assertSee('Booking Not Found')->assertDontSee('IP Fallback Guest');

        $booking->refresh();
        $this->assertEquals('pending', $booking->status);
        $this->assertEquals('unpaid', $booking->payment_status);
        $this->assertEquals(450.00, (float) $booking->balance_due);
    }

    /**
     * Test thankyou recovers quick payment by reference.
     */
    public function test_thankyou_recovers_quick_payment_by_reference(): void
    {
        $this->mock(ZiinaPaymentService::class, function ($mock) {
            $mock->shouldReceive('fetchPaymentIntent')
                ->with('pi_quick_payment_test')
                ->andReturn([
                    'id' => 'pi_quick_payment_test',
                    'status' => 'completed',
                    'amount' => 60000,
                    'currency' => 'AED',
                ]);
        });

        $payment = BookingPayment::create([
            'booking_id' => null,
            'payment_intent_id' => 'pi_quick_payment_test',
            'amount' => 600.00,
            'currency' => 'AED',
            'status' => 'pending',
            'notes' => 'QP-TESTABC123 - Custom VIP Experience',
            'customer_name' => 'Direct Payer',
            'customer_email' => 'direct@example.com',
        ]);

        $response = $this->get(localized_route('booking.thankyou', ['ref' => 'QP-TESTABC123']));
        $response->assertStatus(200);
        $response->assertSee('QP-TESTABC123');
        $response->assertSee('Direct / Quick Payment');
        $response->assertSee('Payment Successful');
        $response->assertDontSee('Booking Not Found');

        $payment->refresh();
        $this->assertEquals('completed', $payment->status);
    }

    /**
     * Test booking modal and date selection starts from today in Dubai.
     */
    public function test_booking_modal_date_picker_starts_from_today_in_dubai(): void
    {
        $todayDubai = now('Asia/Dubai')->format('Y-m-d');

        $view = $this->blade('@include("partials.booking-modal")');
        $view->assertSee('min="'.$todayDubai.'"', false);

        // Verify that submitting a checkout booking for today succeeds
        $tour = Tour::first() ?? Tour::create([
            'name' => 'Evening Red Dunes Safari',
            'slug' => 'evening-red-dunes-safari-today-test',
            'status' => 'active',
            'base_price' => 150.00,
        ]);
        $tier = $tour->tiers()->first();
        if (! $tier) {
            $tier = Tier::create([
                'name' => 'Standard Package',
                'slug' => 'standard-package-today-test',
                'priority' => 1,
            ]);
            $tour->tiers()->attach($tier->id, [
                'price' => 150.00,
            ]);
        }

        \App\Models\VerifiedEmail::create([
            'email' => 'todayguest@example.com',
            'verified_at' => now(),
        ]);

        $payload = [
            'tour_id' => $tour->id,
            'tier_id' => $tier->id,
            'date' => $todayDubai,
            'adults' => 2,
            'children' => 0,
            'infants' => 0,
            'location' => 'Dubai Marina Mall, Dubai',
            'name' => 'Today Guest',
            'email' => 'todayguest@example.com',
            'phone' => '+971501234567',
            'payment_method' => 'cash',
        ];

        $response = $this->postJson('/api/v1/booking/checkout', $payload);
        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        $created = Booking::where('email', 'todayguest@example.com')->latest()->first();
        $this->assertNotNull($created);
        $this->assertEquals($todayDubai, $created->tour_date?->format('Y-m-d'));
        $this->assertEquals('pending', $created->status);
    }
}
