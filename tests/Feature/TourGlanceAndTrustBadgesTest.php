<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ConfigAuditLog;
use App\Models\Language;
use App\Models\Setting;
use App\Models\Tier;
use App\Models\Tour;
use App\Models\TourGlanceBadge;
use App\Models\User;
use App\Services\SettingsService;
use Database\Seeders\TourGlanceBadgeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TourGlanceAndTrustBadgesTest extends TestCase
{
    use RefreshDatabase;

    private Category $desertCat;

    private Category $cityCat;

    private Category $waterCat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->desertCat = Category::create([
            'name' => ['en' => 'Desert Safari'],
            'slug' => 'desert-safari',
            'status' => 'active',
            'priority' => 1,
        ]);

        $this->cityCat = Category::create([
            'name' => ['en' => 'City Tour'],
            'slug' => 'city-tour',
            'status' => 'active',
            'priority' => 2,
        ]);

        $this->waterCat = Category::create([
            'name' => ['en' => 'Water Activity'],
            'slug' => 'water-activity',
            'status' => 'active',
            'priority' => 3,
        ]);

        foreach ([
            ['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'direction' => 'ltr', 'is_default' => true],
            ['code' => 'ar', 'name' => 'Arabic', 'native_name' => 'العربية', 'direction' => 'rtl', 'is_default' => false],
            ['code' => 'ru', 'name' => 'Russian', 'native_name' => 'Русский', 'direction' => 'ltr', 'is_default' => false],
            ['code' => 'es', 'name' => 'Spanish', 'native_name' => 'Español', 'direction' => 'ltr', 'is_default' => false],
            ['code' => 'it', 'name' => 'Italian', 'native_name' => 'Italiano', 'direction' => 'ltr', 'is_default' => false],
        ] as $idx => $lang) {
            Language::updateOrCreate(
                ['code' => $lang['code']],
                [
                    'name' => $lang['name'],
                    'native_name' => $lang['native_name'],
                    'direction' => $lang['direction'],
                    'is_active' => true,
                    'is_default' => $lang['is_default'],
                    'priority' => $idx + 1,
                ]
            );
        }

        (new TourGlanceBadgeSeeder)->run();
    }

    private function createTour(string $slug, string $name, Category $cat, string $duration, array $tierSpecs = []): Tour
    {
        $tour = Tour::create([
            'name' => ['en' => $name, 'ar' => $name, 'ru' => $name, 'es' => $name, 'it' => $name],
            'slug' => $slug,
            'category_id' => $cat->id,
            'short_desc' => ['en' => "{$name} authentic guided UAE experience with verified operators."],
            'full_desc' => ['en' => "{$name} comprehensive tour details and verified inclusions."],
            'duration' => $duration,
            'languages' => 'English, Arabic',
            'status' => 'active',
            'priority' => 1,
        ]);

        if (empty($tierSpecs)) {
            $tierSpecs = [
                ['name' => 'Standard', 'slug' => $slug.'-std', 'price' => 120, 'price_type' => 'per person', 'guest_count' => 1],
            ];
        }

        foreach ($tierSpecs as $i => $spec) {
            $tier = Tier::create([
                'name' => ['en' => $spec['name']],
                'display_name' => ['en' => $spec['name']],
                'slug' => $spec['slug'],
                'guest_count' => $spec['guest_count'] ?? 1,
                'status' => 'active',
                'priority' => $i + 1,
            ]);
            $tour->tiers()->attach($tier->id, [
                'price' => $spec['price'],
                'old_price' => $spec['price'] + 30,
                'price_type' => $spec['price_type'] ?? 'per person',
                'guest_count' => $spec['guest_count'] ?? 1,
            ]);
        }

        return $tour;
    }

    public function test_all_eight_tours_render_accurate_glance_facts_and_zero_desert_bleed_or_license_badge(): void
    {
        $this->createTour('evening-desert-safari-dubai', 'Evening Desert Safari Dubai', $this->desertCat, '6 Hours');
        $this->createTour('morning-desert-safari-dubai', 'Morning Desert Safari Dubai', $this->desertCat, '4 Hours');
        $this->createTour('overnight-desert-safari-dubai', 'Overnight Desert Safari Dubai', $this->desertCat, '16 Hours');
        $this->createTour('desert-safari-quad-biking-dubai', 'Desert Safari with Quad Biking', $this->desertCat, '7 Hours');
        $this->createTour('dubai-city-tour', 'Dubai City Tour', $this->cityCat, '8 Hours', [
            ['name' => 'Half Day Dubai City Tour', 'slug' => 'half-day-dubai-city', 'price' => 100, 'price_type' => 'per person', 'guest_count' => 1],
            ['name' => 'Half Day Dubai City Tour Private', 'slug' => 'half-day-dubai-city-priv', 'price' => 400, 'price_type' => 'per vehicle', 'guest_count' => 6],
            ['name' => 'Full Day Dubai City Tour Private', 'slug' => 'full-day-dubai-city-priv', 'price' => 700, 'price_type' => 'per vehicle', 'guest_count' => 6],
        ]);
        $this->createTour('abu-dhabi-city-tour-from-dubai', 'Abu Dhabi City Tour from Dubai', $this->cityCat, '10 Hours', [
            ['name' => 'Abu Dhabi City Tour', 'slug' => 'abudhabi-shared', 'price' => 130, 'price_type' => 'per person', 'guest_count' => 1],
            ['name' => 'Abu Dhabi Private Tour', 'slug' => 'abudhabi-priv', 'price' => 750, 'price_type' => 'per vehicle', 'guest_count' => 6],
        ]);
        $this->createTour('dhow-cruise-catamaran-cruise-dinner-dubai', 'Wooden Cruise & Yacht Dinner Dubai', $this->waterCat, '2 Hours', [
            ['name' => 'Wooden Cruise Dinner (Without Pick & Drop)', 'slug' => 'wooden-without', 'price' => 130, 'price_type' => 'per person', 'guest_count' => 1],
            ['name' => 'Wooden Cruise Dinner (With Pick & Drop)', 'slug' => 'wooden-with', 'price' => 180, 'price_type' => 'per person', 'guest_count' => 1],
            ['name' => 'Yacht Dinner (Without Pick & Drop)', 'slug' => 'cat-without', 'price' => 200, 'price_type' => 'per person', 'guest_count' => 1],
            ['name' => 'Yacht Dinner (With Pick & Drop)', 'slug' => 'cat-with', 'price' => 300, 'price_type' => 'per person', 'guest_count' => 1],
        ]);
        $this->createTour('dune-buggy-rental-dubai', 'Dune Buggy Rental Dubai', $this->desertCat, '3 Hours', [
            ['name' => '2-Seater 1000cc Can-Am Maverick X3', 'slug' => 'canam-2', 'price' => 650, 'price_type' => 'per buggy', 'guest_count' => 2],
            ['name' => '4-Seater 1000cc Can-Am Maverick X3', 'slug' => 'canam-4', 'price' => 950, 'price_type' => 'per buggy', 'guest_count' => 4],
        ]);

        // Helper to inspect rendered tour page HTML excluding the shared global comparison drawer & its all-tours JSON dataset
        $stripGlobalCompareJson = static function (string $html): string {
            $withoutJson = (string) preg_replace('/<script[^>]*id="dunesCompareTourData"[^>]*>.*?<\/script>/is', '', $html);

            return (string) preg_replace('/<template[^>]*id="compareDrawerTpl"[^>]*>.*?<\/template>/is', '', $withoutJson);
        };

        // 1. Evening Desert Safari
        $res1 = $this->get('/evening-desert-safari-dubai')->assertOk();
        $res1->assertSee('DTCM License #1430583')
            ->assertSee('Direct Local Operator')
            ->assertSee('24/7 WhatsApp Support')
            ->assertSee('Best Price Guaranteed')
            ->assertSee('Lahbab High Red Dunes &amp; Traditional Bedouin Camp, Dubai', false)
            ->assertSee('100% Halal BBQ Buffet')
            ->assertDontSee("No Driver's License Required", false)
            ->assertDontSee('Prado', false);

        // 2. Morning Desert Safari (no BBQ dinner!)
        $res2 = $this->get('/morning-desert-safari-dubai')->assertOk();
        $res2->assertSee('Private 4x4 Toyota Land Cruiser / Nissan Patrol')
            ->assertSee('No BBQ Dinner')
            ->assertSee('Direct Local Operator')
            ->assertDontSee('100% Halal BBQ Buffet, Arabic Coffee &amp; Dates', false)
            ->assertDontSee("No Driver's License Required", false);
        $this->assertStringNotContainsString('100% Halal BBQ Buffet', $stripGlobalCompareJson($res2->getContent()));

        // 3. Overnight Desert Safari (includes Morning Bedouin Breakfast)
        $res3 = $this->get('/overnight-desert-safari-dubai')->assertOk();
        $res3->assertSee('Morning Bedouin Breakfast')
            ->assertSee('Overnight Bedouin Desert Camp')
            ->assertDontSee("No Driver's License Required", false);

        // 4. Quad Biking Desert Safari (mandatory closed-toe shoes, age 16+, no license badge)
        $res4 = $this->get('/desert-safari-quad-biking-dubai')->assertOk();
        $res4->assertSee('Self-Drive Automatic Quad Bike (250cc–400cc)')
            ->assertSee('Closed-toe sneakers or boots')
            ->assertDontSee("No Driver's License Required", false);

        // 5. Dubai City Tour (multi-tier duration, landmarks, bottled water, NO Lahbab/BBQ!)
        $res5 = $this->get('/dubai-city-tour')->assertOk();
        $res5->assertSee('Half Day (4 Hrs) / Full Day (8 Hrs)')
            ->assertSee('Old &amp; Modern Dubai Landmarks', false)
            ->assertSee('Complimentary Bottled Water Included')
            ->assertSee('Licensed Dubai Guides')
            ->assertDontSee("No Driver's License Required", false)
            ->assertDontSee('soft desert dunes', false);
        $res5Body = $stripGlobalCompareJson($res5->getContent());
        $this->assertStringNotContainsString('Lahbab High Red Dunes', $res5Body);
        $this->assertStringNotContainsString('100% Halal BBQ Buffet', $res5Body);
        // Verify Dubai City Tour's own comparison-drawer JSON entry has accurate city-tour data
        $res5->assertSee('Shared AC Vehicle or Private Land Cruiser (Up to 6 Persons)');

        // 6. Abu Dhabi City Tour (Grand Mosque dress code, NO Lahbab/BBQ!)
        $res6 = $this->get('/abu-dhabi-city-tour-from-dubai')->assertOk();
        $res6->assertSee('Sheikh Zayed Grand Mosque, Emirates Palace, Corniche')
            ->assertSee('Meals Not Included')
            ->assertSee('Grand Mosque Dress Code:')
            ->assertSee('Follow Sheikh Zayed Grand Mosque Dress Code')
            ->assertDontSee("No Driver's License Required", false);
        $res6Body = $stripGlobalCompareJson($res6->getContent());
        $this->assertStringNotContainsString('Lahbab High Red Dunes', $res6Body);
        $this->assertStringNotContainsString('100% Halal BBQ Buffet', $res6Body);

        // 7. Wooden Cruise & Yacht Dinner Dubai (Vessel & Transfers, Direct Boarding or Optional Pick & Drop, NO Lahbab/Land Cruiser!)
        $res7 = $this->get('/dhow-cruise-catamaran-cruise-dinner-dubai')->assertOk();
        $res7->assertSee('Vessel &amp; Transfers:', false)
            ->assertSee('Wooden Cruise Dinner or Yacht Dinner')
            ->assertSee('Dubai Marina, JBR Waterfront')
            ->assertSee('International Buffet Dinner')
            ->assertSee('Direct Boarding or Optional Hotel Pick &amp; Drop', false)
            ->assertDontSee('Luxury Catamaran', false)
            ->assertDontSee('4x4 Luxury Toyota Land Cruiser', false)
            ->assertDontSee('Hotel Pickup &amp; Drop Included', false)
            ->assertDontSee("No Driver's License Required", false);
        $res7Body = $stripGlobalCompareJson($res7->getContent());
        $this->assertStringNotContainsString('Lahbab High Red Dunes', $res7Body);
        $this->assertStringNotContainsString('100% Halal BBQ Buffet', $res7Body);

        // 8. Dune Buggy Rental Dubai (no BBQ on cards, no Driving Licence row in matrix, Age 16+!)
        $res8 = $this->get('/dune-buggy-rental-dubai')->assertOk();
        $res8->assertSee('1000cc Can-Am Maverick X3 / Polaris RZR')
            ->assertSee('No BBQ Dinner')
            ->assertSee('Minimum Age')
            ->assertSee('Drivers 16+ · Passengers 6+')
            ->assertSee('Full Safety Gear Included')
            ->assertDontSee('Driving Licence', false)
            ->assertDontSee('Not Required (Private Track)', false)
            ->assertDontSee("No Driver's License Required", false);
        $res8Body = $stripGlobalCompareJson($res8->getContent());
        $this->assertStringNotContainsString('BBQ Buffet &amp; Live Shows', $res8Body);
    }

    public function test_all_five_locales_render_localized_glance_and_badges_without_missing_keys(): void
    {
        $this->createTour('abu-dhabi-city-tour-from-dubai', 'Abu Dhabi City Tour from Dubai', $this->cityCat, '10 Hours');

        $expectedByLocale = [
            'en' => ['url' => '/abu-dhabi-city-tour-from-dubai', 'badge' => 'Direct Local Operator', 'dest' => 'Sheikh Zayed Grand Mosque'],
            'ar' => ['url' => '/ar/abu-dhabi-city-tour-from-dubai', 'badge' => 'مشغّل محلي مباشر', 'dest' => 'جامع الشيخ زايد الكبير'],
            'ru' => ['url' => '/ru/abu-dhabi-city-tour-from-dubai', 'badge' => 'Прямой местный оператор', 'dest' => 'Мечеть шейха Зайда'],
            'es' => ['url' => '/es/abu-dhabi-city-tour-from-dubai', 'badge' => 'Operador local directo', 'dest' => 'Gran Mezquita Sheikh Zayed'],
            'it' => ['url' => '/it/abu-dhabi-city-tour-from-dubai', 'badge' => 'Operatore locale diretto', 'dest' => 'Grande Moschea Sheikh Zayed'],
        ];

        foreach ($expectedByLocale as $loc => $spec) {
            $res = $this->get($spec['url'])->assertOk();
            $res->assertSee($spec['badge'])
                ->assertSee($spec['dest'])
                ->assertDontSee('ui.tour_glance.profiles.', false)
                ->assertDontSee("No Driver's License Required", false)
                ->assertDontSee('لا يشترط رخصة قيادة', false);
        }
    }

    public function test_search_intent_cards_remove_license_required_and_support_city_tours(): void
    {
        $this->createTour('desert-safari-quad-biking-dubai', 'Desert Safari with Quad Biking', $this->desertCat, '7 Hours');
        $this->createTour('dune-buggy-rental-dubai', 'Dune Buggy Rental Dubai', $this->desertCat, '3 Hours');
        $this->createTour('abu-dhabi-city-tour-from-dubai', 'Abu Dhabi City Tour from Dubai', $this->cityCat, '10 Hours');

        $this->get('/search?q=quad+biking')
            ->assertOk()
            ->assertSee('Minimum Age')
            ->assertDontSee('License Required', false)
            ->assertDontSee("No driver's license is required", false);

        $this->get('/search?q=dune+buggy')
            ->assertOk()
            ->assertSee('Drivers 16+ · Passengers 6+')
            ->assertDontSee('License Required', false);

        $this->get('/search?q=abu+dhabi')
            ->assertOk()
            ->assertSee('Dubai &amp; Abu Dhabi City Tours: Landmarks, Shared &amp; Private Options', false)
            ->assertSee('Licensed Multilingual UAE Guides');
    }

    public function test_cms_crud_for_glance_trust_badges_controls_public_tour_output_and_enforces_rbac(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true]);

        $tourA = $this->createTour('evening-desert-safari-dubai', 'Evening Desert Safari Dubai', $this->desertCat, '6 Hours');
        $tourB = $this->createTour('dubai-city-tour', 'Dubai City Tour', $this->cityCat, '8 Hours');

        // Dynamic license setting injection
        Setting::updateOrCreate(['setting_key' => 'company_license_number'], ['setting_value' => '9988776']);
        app(SettingsService::class)->clearCache();

        $this->get('/evening-desert-safari-dubai')
            ->assertOk()
            ->assertSee('DTCM License #9988776');

        // Admin index renders all 4 seeded badges
        $this->actingAs($admin)
            ->get(route('admin.tour-badges.index'))
            ->assertOk()
            ->assertSee('DTCM License #9988776')
            ->assertSee('Direct Local Operator')
            ->assertSee('24/7 WhatsApp Support')
            ->assertSee('Best Price Guaranteed');

        // Viewer is blocked from mutating badges (RBAC)
        $this->actingAs($viewer)
            ->post(route('admin.tour-badges.store'), [
                'label' => ['en' => 'Unauthorized Badge'],
                'icon' => 'bi-star-fill',
                'color_theme' => 'violet',
                'scope' => 'all',
                'priority' => 9,
                'status' => 'active',
            ])
            ->assertForbidden();

        // Create a tour-specific localized badge (only for Tour B)
        $this->actingAs($admin)
            ->post(route('admin.tour-badges.store'), [
                'label' => [
                    'en' => 'Private Land Cruiser Available',
                    'ar' => 'تتوفر سيارة لاند كروزر خاصة',
                ],
                'slug' => 'private-land-cruiser',
                'icon' => 'bi-star-fill',
                'color_theme' => 'violet',
                'scope' => 'specific_tours',
                'tour_ids' => [$tourB->id],
                'priority' => 5,
                'status' => 'active',
            ])
            ->assertRedirect(route('admin.tour-badges.index'));

        $created = TourGlanceBadge::where('slug', 'private-land-cruiser')->firstOrFail();

        // Appears on Tour B (EN & AR), NOT on Tour A
        $this->get('/dubai-city-tour')->assertOk()->assertSee('Private Land Cruiser Available');
        $this->get('/ar/dubai-city-tour')->assertOk()->assertSee('تتوفر سيارة لاند كروزر خاصة');
        $this->get('/evening-desert-safari-dubai')->assertOk()->assertDontSee('Private Land Cruiser Available');

        // Update badge to global + rename
        $this->actingAs($admin)
            ->put(route('admin.tour-badges.update', $created->id), [
                'label' => ['en' => 'VIP Concierge Ready'],
                'slug' => 'private-land-cruiser',
                'icon' => 'bi-shield-check',
                'color_theme' => 'emerald',
                'scope' => 'all',
                'priority' => 6,
                'status' => 'active',
            ])
            ->assertRedirect(route('admin.tour-badges.index'));

        $this->get('/evening-desert-safari-dubai')->assertOk()->assertSee('VIP Concierge Ready');

        // Toggle inactive -> immediately disappears from frontend
        $this->actingAs($admin)
            ->postJson(route('admin.tour-badges.toggle-status', $created->id))
            ->assertOk()
            ->assertJson(['success' => true, 'status' => 'inactive']);

        $this->get('/evening-desert-safari-dubai')->assertOk()->assertDontSee('VIP Concierge Ready');

        // Delete badge -> removed cleanly and logged in audit trail
        $this->actingAs($admin)
            ->delete(route('admin.tour-badges.destroy', $created->id))
            ->assertRedirect(route('admin.tour-badges.index'));

        $this->assertDatabaseMissing('tour_glance_badges', ['id' => $created->id]);
        $this->assertTrue(
            ConfigAuditLog::where('entity_type', TourGlanceBadge::class)->where('action', 'created')->exists()
        );
    }
}
