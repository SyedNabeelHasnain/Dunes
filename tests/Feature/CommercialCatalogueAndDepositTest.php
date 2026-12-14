<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\Tour;
use App\Models\User;
use App\Services\SettingsService;
use App\Services\ZiinaPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CommercialCatalogueAndDepositTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        app(SettingsService::class)->clearCache();
    }

    public function test_ziina_payment_service_defaults_to_25_percent_deposit(): void
    {
        Setting::whereIn('setting_key', ['deposit_percentage', 'ziina_advance_percent'])->delete();
        app(SettingsService::class)->clearCache();

        $service = app(ZiinaPaymentService::class);
        $this->assertEquals(25, $service->getAdvancePercent());
    }

    public function test_ziina_payment_service_reads_custom_deposit_percentage(): void
    {
        Setting::updateOrCreate(
            ['setting_key' => 'deposit_percentage'],
            ['setting_value' => '30']
        );
        app(SettingsService::class)->clearCache();

        $service = app(ZiinaPaymentService::class);
        $this->assertEquals(30, $service->getAdvancePercent());
    }

    public function test_admin_can_update_deposit_percentage_in_general_settings(): void
    {
        $admin = User::factory()->create();

        $response = $this->actingAs($admin)->post(route('admin.settings.update'), [
            'deposit_percentage' => '35',
            'site_name' => 'Dunes Discovery Tourism',
            'site_email' => 'contact@dunesdiscoverytourism.com',
            'site_phone' => '+971 50 245 6056',
            'site_whatsapp' => '971502456056',
            'booking_cutoff_hours' => 2,
        ]);

        $response->assertRedirect();
        app(SettingsService::class)->clearCache();

        $this->assertDatabaseHas('settings', [
            'setting_key' => 'deposit_percentage',
            'setting_value' => '35',
        ]);
        $this->assertDatabaseHas('settings', [
            'setting_key' => 'ziina_advance_percent',
            'setting_value' => '35',
        ]);
    }

    public function test_tour_1_classic_tier_has_price_79_and_old_price_99(): void
    {
        $tourTier = DB::table('tour_tiers')->where('id', 1)->first();
        $this->assertNotNull($tourTier);
        $this->assertEquals(79, (int) $tourTier->price);
        $this->assertEquals(99, (int) $tourTier->old_price);
    }

    public function test_checkout_rejects_inactive_catalogue_items_and_invalid_coupon_types(): void
    {
        $tour = Tour::findOrFail(1);
        $tier = $tour->tiers()->firstOrFail();
        $checkout = [
            'tour_id' => $tour->id,
            'tier_id' => $tier->id,
            'date' => now()->addDays(2)->toDateString(),
            'adults' => 1,
            'location' => 'Dubai Hotel',
            'name' => 'Test Guest',
            'email' => 'guest@example.com',
            'phone' => '+971500000000',
            'payment_method' => 'cash',
        ];

        $tour->update(['status' => 'inactive']);
        $this->getJson('/ajax.php?action=getTiers&tour_id='.$tour->id)->assertStatus(400);
        $this->postJson('/api/v1/booking/checkout', $checkout)->assertStatus(400);

        $tour->update(['status' => 'active']);
        $tier->update(['status' => 'inactive']);
        $this->postJson('/api/v1/booking/checkout', $checkout)->assertStatus(400);

        $tier->update(['status' => 'active']);
        $this->postJson('/api/v1/booking/checkout', $checkout + ['coupon_code' => ['invalid']])
            ->assertUnprocessable()->assertJsonValidationErrors('coupon_code');

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_overnight_safari_rejects_solo_or_odd_guest_count(): void
    {
        $tour = Tour::find(3);
        $this->assertNotNull($tour);
        $tier = DB::table('tour_tiers')->where('tour_id', 3)->first();
        $this->assertNotNull($tier);

        $responseSolo = $this->postJson('/api/v1/booking/checkout', [
            'tour_id' => 3,
            'tier_id' => $tier->tier_id,
            'date' => now()->addDays(2)->format('Y-m-d'),
            'adults' => 1,
            'children' => 0,
            'location' => 'Marina Mall, Dubai',
            'name' => 'John Doe',
            'email' => 'john@example.com',
            'phone' => '+971501234567',
            'payment_method' => 'cash',
        ]);

        $responseSolo->assertStatus(422);
        $responseSolo->assertJsonFragment([
            'success' => false,
        ]);

        $responseOdd = $this->postJson('/api/v1/booking/checkout', [
            'tour_id' => 3,
            'tier_id' => $tier->tier_id,
            'date' => now()->addDays(2)->format('Y-m-d'),
            'adults' => 3,
            'children' => 0,
            'location' => 'Marina Mall, Dubai',
            'name' => 'John Doe',
            'email' => 'john@example.com',
            'phone' => '+971501234567',
            'payment_method' => 'cash',
        ]);

        $responseOdd->assertStatus(422);
    }

    public function test_overnight_safari_accepts_even_guest_count_and_calculates_tent_pricing(): void
    {
        $tour = Tour::find(3);
        $this->assertNotNull($tour);
        $tier = DB::table('tour_tiers')->where('tour_id', 3)->first();
        $this->assertNotNull($tier);

        \App\Models\VerifiedEmail::create([
            'email' => 'jane@example.com',
            'verified_at' => now(),
        ]);

        $response = $this->postJson('/api/v1/booking/checkout', [
            'tour_id' => 3,
            'tier_id' => $tier->tier_id,
            'date' => now()->addDays(2)->format('Y-m-d'),
            'adults' => 2,
            'children' => 0,
            'location' => 'Downtown Dubai',
            'name' => 'Jane Smith',
            'email' => 'jane@example.com',
            'phone' => '+971507654321',
            'payment_method' => 'cash',
        ]);

        $response->assertOk();
        $response->assertJson([
            'success' => true,
        ]);

        $this->assertDatabaseHas('bookings', [
            'tour_id' => 3,
            'adults' => 2,
            'total' => (float) $tier->price,
        ]);
    }

    public function test_overnight_safari_calculates_exact_package_pricing_for_higher_tiers(): void
    {
        $tour = Tour::find(3);
        $this->assertNotNull($tour);
        $tier6 = DB::table('tour_tiers')->where('tour_id', 3)->where('tier_id', 7)->first();
        $this->assertNotNull($tier6);

        \App\Models\VerifiedEmail::create([
            'email' => 'premium6@example.com',
            'verified_at' => now(),
        ]);

        $response = $this->postJson('/api/v1/booking/checkout', [
            'tour_id' => 3,
            'tier_id' => 7,
            'date' => now()->addDays(3)->format('Y-m-d'),
            'adults' => 6,
            'children' => 0,
            'location' => 'Palm Jumeirah',
            'name' => 'Sara Connor',
            'email' => 'premium6@example.com',
            'phone' => '+971509998888',
            'payment_method' => 'cash',
        ]);

        $response->assertOk();
        $response->assertJson([
            'success' => true,
        ]);

        $this->assertDatabaseHas('bookings', [
            'tour_id' => 3,
            'adults' => 6,
            'total' => 2394.00,
        ]);
    }

    public function test_admin_can_update_tier_guest_count_via_cms(): void
    {
        $admin = User::factory()->create();
        $tier = \App\Models\Tier::find(5);
        $this->assertNotNull($tier);

        $response = $this->actingAs($admin)->post(route('admin.tiers.update', $tier->id), [
            'name' => $tier->name,
            'display_name' => $tier->display_name,
            'slug' => $tier->slug,
            'guest_count' => 2,
            'status' => 'active',
            'priority' => $tier->priority,
        ]);

        $response->assertRedirect(route('admin.tiers.index'));
        $this->assertDatabaseHas('tiers', [
            'id' => 5,
            'guest_count' => 2,
        ]);
    }

    public function test_booking_modal_renders_overnight_rules_and_deposit_markup(): void
    {
        $response = $this->get(route('home'));
        $response->assertOk();
        $response->assertDontSee('id="overnightAdultsHelper"', false);
        $response->assertSee('data-advance-percent="25"', false);
        $response->assertSee('(25%)', false);
    }

    public function test_custom_safari_builder_quote_survives_checkout_with_server_authoritative_rates(): void
    {
        $ziinaMock = \Mockery::mock(\App\Services\ZiinaPaymentService::class)->makePartial();
        $ziinaMock->shouldReceive('isActive')->andReturn(true);
        $ziinaMock->shouldReceive('getAdvancePercent')->andReturn(25);
        $ziinaMock->shouldReceive('createPaymentIntent')->andReturn([
            'id' => 'ziina_test_intent_123',
            'status' => 'pending',
            'redirect_url' => 'https://checkout.ziina.com/pay/ziina_test_intent_123',
        ]);
        $this->app->instance(\App\Services\ZiinaPaymentService::class, $ziinaMock);

        \App\Models\VerifiedEmail::create([
            'email' => 'custombuilder@example.com',
            'verified_at' => now(),
        ]);

        $customQuote = [
            'is_custom_builder' => 1,
            'base_tour_id' => 2,
            'base_name' => 'Fresh Morning Desert Adventure',
            'base_price' => 140,
            'transfer_name' => 'Private 7-Seater 4x4',
            'transfer_price' => 350,
            'transfer_type' => 'flat',
            'sports_name' => '30-Min 250cc Quad',
            'sports_price' => 120,
            'sports_type' => 'per_person',
            'addons' => [],
            'adults' => 2,
            'children' => 0,
            'subtotal' => 870,
            'total' => 870,
            'spec_text' => "[CUSTOM SAFARI BUILDER SPEC]\n• Base Safari: Fresh Morning Desert Adventure (AED 140/guest)\n• Transfer Vehicle: Private 7-Seater 4x4 (+AED 350)\n• Motorsports: 30-Min 250cc Quad (+AED 120/guest)\n• Guaranteed Total: AED 870",
        ];

        $response = $this->postJson('/api/v1/booking/checkout', [
            'tour_id' => 2,
            'tier_id' => 1,
            'date' => now()->addDays(2)->format('Y-m-d'),
            'adults' => 2,
            'children' => 0,
            'location' => 'Burj Al Arab, Dubai',
            'name' => 'Alex Morgan',
            'email' => 'custombuilder@example.com',
            'phone' => '+971501112233',
            'payment_method' => 'advance',
            'is_custom_builder' => 1,
            'custom_quote_data' => $customQuote,
        ]);

        $response->assertOk();
        $response->assertJson([
            'success' => true,
        ]);

        $this->assertDatabaseHas('bookings', [
            'tour_id' => 2,
            'adults' => 2,
            'subtotal' => 870.00,
            'total' => 870.00,
            'payment_method' => 'advance',
            'tier_name' => 'Custom Safari Configurator: Fresh Morning Desert Adventure',
        ]);

        $this->assertDatabaseHas('booking_payments', [
            'amount' => 217.50,
        ]);
    }

    public function test_quad_safari_tour_content_does_not_contain_overnight_items(): void
    {
        $bleedCount = DB::table('tour_content')
            ->where('tour_id', 4)
            ->whereIn('content_id', [27, 28, 29])
            ->count();

        $this->assertEquals(0, $bleedCount);
    }

    public function test_overnight_safari_metadata_displays_from_798(): void
    {
        $response = $this->get('/overnight-desert-safari-dubai');
        $response->assertOk();
        $response->assertSee('From AED 798 (2 Guests)');
        $response->assertDontSee('From AED 350');
    }

    public function test_buggy_tour_renders_dedicated_model_and_specs_matrix(): void
    {
        $response = $this->get('/dune-buggy-rental-dubai');
        $response->assertOk();
        $response->assertSee('Buggy Model & Engine', false);
        $response->assertSee('Seating Capacity', false);
        $response->assertSee('FIA Roll Cage', false);
    }

    public function test_city_tours_and_dhow_cruise_packages_pricing_and_migration_are_exact(): void
    {
        // Re-run the catalog migration against legacy pivot rows to verify idempotent production cutover
        DB::table('tour_tiers')->whereIn('tour_id', [5, 6, 7])->delete();
        DB::table('tour_tiers')->insert([
            ['tour_id' => 5, 'tier_id' => 11, 'price' => 79, 'old_price' => 0, 'price_type' => 'per person', 'guest_count' => 1],
            ['tour_id' => 5, 'tier_id' => 12, 'price' => 149, 'old_price' => 175, 'price_type' => 'per person', 'guest_count' => 1],
            ['tour_id' => 6, 'tier_id' => 13, 'price' => 130, 'old_price' => 150, 'price_type' => 'per person', 'guest_count' => 1],
            ['tour_id' => 7, 'tier_id' => 8, 'price' => 59, 'old_price' => 70, 'price_type' => 'per person', 'guest_count' => 1],
            ['tour_id' => 7, 'tier_id' => 9, 'price' => 99, 'old_price' => 125, 'price_type' => 'per person', 'guest_count' => 1],
            ['tour_id' => 7, 'tier_id' => 10, 'price' => 140, 'old_price' => 175, 'price_type' => 'per person', 'guest_count' => 1],
        ]);

        $migration = require database_path('migrations/2026_12_14_000001_update_city_tour_and_cruise_package_tiers.php');
        $migration->up();
        $renameMigration = require database_path('migrations/2026_12_14_000004_rename_cruise_vessels_to_wooden_cruise_dinner_and_yacht_dinner.php');
        $renameMigration->up();

        // Legacy tiers remain preserved in tiers table so historical booking FKs never break
        foreach ([8, 9, 10, 12] as $legacyTierId) {
            $this->assertDatabaseHas('tiers', ['id' => $legacyTierId]);
        }

        // Tour #5: Dubai City Tour
        $tour5 = Tour::with('tiers')->where('slug', 'dubai-city-tour')->firstOrFail();
        $this->assertSame(
            ['Half Day Dubai City Tour', 'Half Day Dubai City Tour Private', 'Full Day Dubai City Tour Private'],
            $tour5->tiers->pluck('name')->all()
        );
        $this->assertSame([100.0, 400.0, 700.0], $tour5->tiers->map(fn ($t) => (float) $t->pivot->price)->all());
        $this->assertSame(['per person', 'per vehicle', 'per vehicle'], $tour5->tiers->map(fn ($t) => $t->pivot->price_type)->all());
        $this->assertSame([1, 6, 6], $tour5->tiers->map(fn ($t) => (int) $t->pivot->guest_count)->all());
        $this->assertSame([null, null, null], $tour5->tiers->map(fn ($t) => $t->pivot->old_price)->all());

        // Tour #6: Abu Dhabi City Tour from Dubai
        $tour6 = Tour::with('tiers')->where('slug', 'abu-dhabi-city-tour-from-dubai')->firstOrFail();
        $this->assertSame(
            ['Abu Dhabi City Tour', 'Abu Dhabi Private Tour'],
            $tour6->tiers->pluck('name')->all()
        );
        $this->assertSame([130.0, 750.0], $tour6->tiers->map(fn ($t) => (float) $t->pivot->price)->all());
        $this->assertSame(['per person', 'per vehicle'], $tour6->tiers->map(fn ($t) => $t->pivot->price_type)->all());
        $this->assertSame([1, 6], $tour6->tiers->map(fn ($t) => (int) $t->pivot->guest_count)->all());
        $this->assertSame([null, null], $tour6->tiers->map(fn ($t) => $t->pivot->old_price)->all());

        // Tour #7: Wooden Cruise & Yacht Dinner Dubai
        $tour7 = Tour::with('tiers')->where('slug', 'dhow-cruise-catamaran-cruise-dinner-dubai')->firstOrFail();
        $this->assertSame([
            'Wooden Cruise Dinner (Without Pick & Drop)',
            'Wooden Cruise Dinner (With Pick & Drop)',
            'Yacht Dinner (Without Pick & Drop)',
            'Yacht Dinner (With Pick & Drop)',
        ], $tour7->tiers->pluck('name')->all());
        $this->assertSame([130.0, 180.0, 200.0, 300.0], $tour7->tiers->map(fn ($t) => (float) $t->pivot->price)->all());
        $this->assertSame(['per person', 'per person', 'per person', 'per person'], $tour7->tiers->map(fn ($t) => $t->pivot->price_type)->all());
        $this->assertSame([null, null, null, null], $tour7->tiers->map(fn ($t) => $t->pivot->old_price)->all());

        // Verify per-vehicle Land Cruiser checkout math (up to 6 guests = 1 vehicle; 7 guests = 2 vehicles)
        \App\Models\VerifiedEmail::create(['email' => 'cityprivate@example.com', 'verified_at' => now()]);
        $halfDayPrivateTier = $tour5->tiers->firstWhere('slug', 'dubai-city-tour-half-day-private');

        $sixGuestsRes = $this->postJson('/api/v1/booking/checkout', [
            'tour_id' => $tour5->id,
            'tier_id' => $halfDayPrivateTier->id,
            'date' => now()->addDays(2)->format('Y-m-d'),
            'adults' => 4,
            'children' => 2,
            'location' => 'Downtown Dubai',
            'name' => 'Family Guest',
            'email' => 'cityprivate@example.com',
            'phone' => '+971501112244',
            'payment_method' => 'cash',
        ]);
        $sixGuestsRes->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('bookings', [
            'tour_id' => $tour5->id,
            'tier_id' => $halfDayPrivateTier->id,
            'adults' => 4,
            'children' => 2,
            'total' => 400.00,
        ]);

        $sevenGuestsRes = $this->postJson('/api/v1/booking/checkout', [
            'tour_id' => $tour5->id,
            'tier_id' => $halfDayPrivateTier->id,
            'date' => now()->addDays(3)->format('Y-m-d'),
            'adults' => 7,
            'children' => 0,
            'location' => 'Downtown Dubai',
            'name' => 'Large Group',
            'email' => 'cityprivate@example.com',
            'phone' => '+971501112255',
            'payment_method' => 'cash',
        ]);
        $sevenGuestsRes->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('bookings', [
            'tour_id' => $tour5->id,
            'tier_id' => $halfDayPrivateTier->id,
            'adults' => 7,
            'total' => 800.00,
        ]);

        // Verify Abu Dhabi Private Tour (AED 750 for up to 6 guests) & Catamaran Cruise With Pick & Drop (AED 300/person)
        $abuDhabiPrivateTier = $tour6->tiers->firstWhere('slug', 'abu-dhabi-city-tour-private');
        $abuDhabiRes = $this->postJson('/api/v1/booking/checkout', [
            'tour_id' => $tour6->id,
            'tier_id' => $abuDhabiPrivateTier->id,
            'date' => now()->addDays(4)->format('Y-m-d'),
            'adults' => 6,
            'children' => 0,
            'location' => 'Dubai Marina',
            'name' => 'Abu Dhabi Group',
            'email' => 'cityprivate@example.com',
            'phone' => '+971501112266',
            'payment_method' => 'cash',
        ]);
        $abuDhabiRes->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('bookings', [
            'tour_id' => $tour6->id,
            'tier_id' => $abuDhabiPrivateTier->id,
            'total' => 750.00,
        ]);

        $catamaranWithTransfer = $tour7->tiers->firstWhere('slug', 'catamaran-cruise-with-transfer');
        $cruiseRes = $this->postJson('/api/v1/booking/checkout', [
            'tour_id' => $tour7->id,
            'tier_id' => $catamaranWithTransfer->id,
            'date' => now()->addDays(5)->format('Y-m-d'),
            'adults' => 2,
            'children' => 0,
            'location' => 'JBR Dubai',
            'name' => 'Couple Cruise',
            'email' => 'cityprivate@example.com',
            'phone' => '+971501112277',
            'payment_method' => 'cash',
        ]);
        $cruiseRes->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('bookings', [
            'tour_id' => $tour7->id,
            'tier_id' => $catamaranWithTransfer->id,
            'total' => 600.00,
        ]);

        // Verify live rendered public pages show accurate labels and zero stale desert/old-tier copy
        $this->get('/dubai-city-tour')
            ->assertOk()
            ->assertSee('Half Day Dubai City Tour Private')
            ->assertSee('Full Day Dubai City Tour Private')
            ->assertSee('Per Vehicle (Land Cruiser', false)
            ->assertDontSee('Dune Bashing & Sandboarding', false);

        $this->get('/abu-dhabi-city-tour-from-dubai')
            ->assertOk()
            ->assertSee('Abu Dhabi Private Tour')
            ->assertSee('AED 750')
            ->assertDontSee('Dune Bashing & Sandboarding', false);

        $this->get('/dhow-cruise-catamaran-cruise-dinner-dubai')
            ->assertOk()
            ->assertSee('Wooden Cruise Dinner (Without Pick &amp; Drop)', false)
            ->assertSee('Wooden Cruise Dinner (With Pick &amp; Drop)', false)
            ->assertSee('Yacht Dinner (Without Pick &amp; Drop)', false)
            ->assertSee('Yacht Dinner (With Pick &amp; Drop)', false)
            ->assertDontSee('Catamaran Cruise')
            ->assertDontSee('Dhow (Al-Jaddaf)');
    }
}

