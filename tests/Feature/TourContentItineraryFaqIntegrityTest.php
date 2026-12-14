<?php

namespace Tests\Feature;

use App\Http\Controllers\GoogleThingsToDoFeedController;
use App\Models\Category;
use App\Models\ContentItem;
use App\Models\Faq;
use App\Models\Tour;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TourContentItineraryFaqIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_eight_tours_render_complete_zero_bleed_content_itinerary_and_faqs(): void
    {
        $this->seed(DatabaseSeeder::class);

        $expectations = [
            'evening-desert-safari-dubai' => [
                'mustContain' => [
                    'Lahbab High Red Dunes Bashing',
                    'Shisha in Designated Common Area',
                    'Is the BBQ dinner 100% Halal and suitable for vegetarians?',
                    '2:30 PM',
                ],
                'mustNotContain' => [
                    '2,847',
                    "No Driver's License Required",
                ],
            ],
            'morning-desert-safari-dubai' => [
                'mustContain' => [
                    'Private 4x4 AC Land Cruiser / Nissan Patrol Pickup & Drop-Off',
                    'Full Breakfast or BBQ Dinner (Light Refreshments Only)',
                    '7:00 AM',
                    '10:30 AM',
                ],
                'mustNotContain' => [
                    'City Coverage',
                    'Celebration Decorations',
                    'Full Camp Access',
                    'Alcoholic Beverages',
                    'nel desierto',
                ],
            ],
            'overnight-desert-safari-dubai' => [
                'mustContain' => [
                    'Overnight Tent Stay',
                    'Stargazing Session',
                    'Fresh Morning Bedouin Breakfast',
                    '6:30 AM',
                    '8:00 AM',
                ],
                'mustNotContain' => [
                    'Reserved seating extra charge',
                    'Early Sunrise Vibe',
                ],
            ],
            'desert-safari-quad-biking-dubai' => [
                'mustContain' => [
                    '30-Min Quad Bike Ride',
                    'Minimum Self-Drive Age (16+) & Off-Road Waiver',
                    'Mandatory Closed-Toe Footwear',
                    '9:00 PM',
                ],
                'mustNotContain' => [
                    'Overnight Tent Stay',
                    'Stargazing Session',
                    'Morning Tea & Coffee',
                ],
            ],
            'dubai-city-tour' => [
                'mustContain' => [
                    'Bluewaters Island',
                    'Ain Dubai',
                    'JBR',
                    'Dubai Marina Walk',
                    'Palm Jumeirah',
                    'Atlantis The Palm',
                    'Atlantis The Royal',
                    'Burj Al Arab',
                    'Boxpark',
                    'City Walk',
                    'Museum of the Future',
                    'Dubai Frame',
                    'Dubai Creek',
                    'Dubai Gold Souk',
                    'Jumeirah 1',
                    'Jumeirah 2',
                    'Jumeirah 3',
                    'Which 17 landmarks are covered on the Dubai City Tour route?',
                ],
                'mustNotContain' => [
                    'UNESCO',
                    'Expert Safari Guide',
                    'Dubai Museum',
                    'roll-cage',
                ],
            ],
            'abu-dhabi-city-tour-from-dubai' => [
                'mustContain' => [
                    'Last Exit',
                    'Aldar Headquarters',
                    'Sheikh Zayed Grand Mosque',
                    'Andaz Capital Gate',
                    'Etihad Towers',
                    'Emirates Palace',
                    'Qasr Al Watan',
                    'Heritage Village',
                    'Abu Dhabi Corniche',
                    'Abu Dhabi Dates Market',
                    'Yas Island',
                    'Ferrari World Abu Dhabi',
                    'Friday Split Mosque Visiting Hours',
                    'Souq Al Jami',
                ],
                'mustNotContain' => [
                    'UNESCO',
                    'Dubai Mall',
                    'Burj Khalifa',
                    'Marina Walk',
                    'Abaya Provided',
                    'closed until 4:30',
                ],
            ],
            'dhow-cruise-catamaran-cruise-dinner-dubai' => [
                'mustContain' => [
                    'Wooden Cruise Dinner or Yacht Dinner Choice',
                    '8:00 PM',
                    '8:30 PM',
                    '10:30 PM',
                    'Ain Dubai',
                    'Punctual 8:30 PM Sailing Departure',
                    'What is the difference between the Wooden Cruise Dinner and the Yacht Dinner?',
                ],
                'mustNotContain' => [
                    'Catamaran',
                    'Wooden Cruise (',
                    'Sandboarding',
                    'Dates Market',
                    'Abaya',
                    'Ferrari World',
                    'Qasr Al Watan',
                    'Dune Bashing',
                    'world largest',
                ],
            ],
            'dune-buggy-rental-dubai' => [
                'mustContain' => [
                    'Self-Drive 1000cc Can-Am Maverick X3 / Polaris RZR',
                    '60-Minute Guided Self-Drive 1000cc Buggy Expedition',
                    'Minimum Age: Drivers 16+ · Passengers 6+',
                    'Mandatory Closed-Toe Footwear',
                    'Evening Camp BBQ Dinner, Live Shows & Camel Ride',
                    'Which dune buggy models and seating capacities are available?',
                ],
                'mustNotContain' => [
                    'Quad biking not recommended',
                    'Quad biking requires full hand',
                ],
            ],
        ];

        foreach ($expectations as $slug => $rules) {
            $response = $this->get('/'.$slug);
            $response->assertOk();
            $rawHtml = $response->getContent();

            // Every tour must expose TouristTrip itinerary & FAQPage structured data
            $this->assertStringContainsString('TouristTrip', $rawHtml, "Missing TouristTrip JSON-LD on /{$slug}");
            $this->assertStringContainsString('"itinerary":', $rawHtml, "Missing itinerary JSON-LD on /{$slug}");
            $this->assertStringContainsString('"@type": "FAQPage"', $rawHtml, "Missing FAQPage JSON-LD on /{$slug}");

            // Slice strictly to the Tour Tabs section (Highlights, Itinerary, Inclusions/Exclusions, Important Info, FAQs)
            $startPos = strpos($rawHtml, '<div x-data="{ currentTab:');
            $endPos = strpos($rawHtml, '<!-- Practical Travel Tips & Packing Guide -->');
            $this->assertNotFalse($startPos, "Missing Tour Tabs start marker on /{$slug}");
            $this->assertNotFalse($endPos, "Missing Tour Tabs end marker on /{$slug}");
            $tabsHtml = html_entity_decode(substr($rawHtml, $startPos, $endPos - $startPos), ENT_QUOTES | ENT_HTML5, 'UTF-8');

            foreach ($rules['mustContain'] as $needle) {
                $this->assertStringContainsString(
                    $needle,
                    $tabsHtml,
                    "Expected '{$needle}' inside Tour Tabs section on /{$slug}"
                );
            }

            foreach ($rules['mustNotContain'] as $forbidden) {
                $this->assertStringNotContainsString(
                    $forbidden,
                    $tabsHtml,
                    "Unexpected cross-tour bleed '{$forbidden}' found inside Tour Tabs section on /{$slug}"
                );
            }
        }

        // Verify Tour #3 Overnight dropoff_time aligned to 8:00 AM - 8:30 AM (next day)
        $overnight = Tour::where('slug', 'overnight-desert-safari-dubai')->firstOrFail();
        $this->assertSame('8:00 AM - 8:30 AM (next day)', $overnight->dropoff_time);
    }

    public function test_city_cruise_and_buggy_tours_render_natively_in_all_five_locales(): void
    {
        $this->seed(DatabaseSeeder::class);

        $localeChecks = [
            '/ar/dubai-city-tour' => ['dir="rtl"', 'جزيرة بلوواترز', 'متحف المستقبل', 'سوق الذهب'],
            '/ar/abu-dhabi-city-tour-from-dubai' => ['dir="rtl"', 'جامع الشيخ زايد الكبير', 'قصر الوطن', 'سوق التمور'],
            '/ru/dhow-cruise-catamaran-cruise-dinner-dubai' => ['Дубай Марина', 'яхте'],
            '/es/dune-buggy-rental-dubai' => ['1000cc', 'Lahbab'],
            '/it/dubai-city-tour' => ['Bluewaters Island', 'Museo del Futuro'],
            '/it/morning-desert-safari-dubai' => ['nel deserto'],
        ];

        foreach ($localeChecks as $url => $needles) {
            $resp = $this->get($url);
            $resp->assertOk();
            $html = $resp->getContent();
            foreach ($needles as $needle) {
                $this->assertStringContainsString($needle, $html, "Missing '{$needle}' on {$url}");
            }
        }
    }

    public function test_show_blade_strips_literal_html_p_tags_from_full_description(): void
    {
        $this->seed(DatabaseSeeder::class);

        $tour = Tour::where('slug', 'abu-dhabi-city-tour-from-dubai')->firstOrFail();
        $tour->setTranslation('full_desc', 'en', '<p>First clean paragraph about Abu Dhabi.</p><p>Second clean paragraph about the Grand Mosque.</p>');
        $tour->save();

        $resp = $this->get('/abu-dhabi-city-tour-from-dubai');
        $resp->assertOk();
        $html = $resp->getContent();

        $this->assertStringContainsString('First clean paragraph about Abu Dhabi.', $html);
        $this->assertStringContainsString('Second clean paragraph about the Grand Mosque.', $html);
        $this->assertStringNotContainsString('&lt;p&gt;First clean paragraph', $html);
        $this->assertStringNotContainsString('&lt;/p&gt;', $html);
    }

    public function test_google_things_to_do_feeds_only_export_positive_inclusions_and_highlights(): void
    {
        $this->seed(DatabaseSeeder::class);
        GoogleThingsToDoFeedController::flushCache();

        // Ensure a distinctive exclusion and not_allowed item are attached to Tour #6
        $tour = Tour::where('slug', 'abu-dhabi-city-tour-from-dubai')->firstOrFail();
        $excl = ContentItem::create([
            'type' => 'exclusion',
            'icon' => 'x',
            'title' => ['en' => 'UNIQUE_FORBIDDEN_EXCLUSION_MARKER'],
            'description' => ['en' => 'Not included test item'],
            'priority' => 0,
        ]);
        $rule = ContentItem::create([
            'type' => 'not_allowed',
            'icon' => 'alert',
            'title' => ['en' => 'UNIQUE_FORBIDDEN_NOT_ALLOWED_MARKER'],
            'description' => ['en' => 'Restricted test item'],
            'priority' => 0,
        ]);
        DB::table('tour_content')->insert([
            ['tour_id' => $tour->id, 'tier_id' => null, 'content_id' => $excl->id],
            ['tour_id' => $tour->id, 'tier_id' => null, 'content_id' => $rule->id],
        ]);

        GoogleThingsToDoFeedController::flushCache();

        foreach (['/feeds/google-things-to-do/products.xml', '/feeds/google-things-to-do/proto.json'] as $feedUrl) {
            $resp = $this->get($feedUrl);
            $resp->assertOk();
            $body = $resp->getContent();

            $this->assertStringNotContainsString('UNIQUE_FORBIDDEN_EXCLUSION_MARKER', $body, "Exclusion leaked into {$feedUrl}");
            $this->assertStringNotContainsString('UNIQUE_FORBIDDEN_NOT_ALLOWED_MARKER', $body, "not_allowed leaked into {$feedUrl}");
        }
    }

    public function test_non_desert_tour_without_assigned_faqs_filters_out_desert_fallback_faqs(): void
    {
        $this->seed(DatabaseSeeder::class);

        $cityCategoryId = Category::where('slug', 'city-tour')->value('id');
        $customCityTour = Tour::create([
            'slug' => 'custom-museum-city-walk',
            'name' => ['en' => 'Custom Museum City Walk'],
            'category_id' => $cityCategoryId,
            'short_desc' => ['en' => 'A peaceful museum and heritage city walk in Dubai.'],
            'full_desc' => ['en' => 'Explore Dubai heritage districts without any desert activities.'],
            'duration' => '4 Hours',
            'pickup_time' => '9:00 AM',
            'dropoff_time' => '1:00 PM',
            'min_age' => 3,
            'status' => 'active',
            'priority' => 99,
        ]);

        $resp = $this->get('/'.$customCityTour->slug);
        $resp->assertOk();
        $html = $resp->getContent();

        // Universal general FAQs should still appear
        $this->assertStringContainsString('What payment methods do you accept?', $html);
        $this->assertStringContainsString('Can I cancel or reschedule my booking?', $html);

        // Desert-specific general FAQs must NOT leak onto a city tour
        $this->assertStringNotContainsString('How long is the dune bashing?', $html);
        $this->assertStringNotContainsString('What is included in the BBQ dinner?', $html);
        $this->assertStringNotContainsString('What should I wear for the desert safari?', $html);
    }

    public function test_reconciliation_migration_is_noop_on_empty_db_and_idempotent_with_collision_protection(): void
    {
        $migration = require database_path('migrations/2026_12_14_000003_reconcile_all_tour_content_itineraries_and_faqs.php');

        // 1. On empty DB: must be a complete NO-OP
        $this->assertSame(0, DB::table('tours')->count());
        $migration->up();
        $this->assertSame(0, DB::table('content_items')->count());
        $this->assertSame(0, DB::table('faqs')->count());
        $this->assertSame(0, DB::table('itineraries')->count());

        // 2. Seed catalog, then simulate legacy live corruption + an admin-created custom item colliding on ID 237
        $this->seed(DatabaseSeeder::class);

        $cruise = Tour::where('slug', 'dhow-cruise-catamaran-cruise-dinner-dubai')->firstOrFail();
        $city = Tour::where('slug', 'dubai-city-tour')->firstOrFail();

        // Wipe itineraries on City & Cruise and inject Sandboarding bleed on Cruise (mimicking old live prod!)
        DB::table('itineraries')->whereIn('tour_id', [$city->id, $cruise->id])->delete();
        DB::table('faq_assignments')->where('entity_type', 'tour')->where('entity_id', $cruise->id)->delete();
        DB::table('tour_content')->insert(['tour_id' => $cruise->id, 'tier_id' => null, 'content_id' => 17]);

        // Overwrite ID 237 with a simulated custom admin content item and delete 238..297 to mimic pre-migration prod + custom row
        DB::table('tour_content')->where('content_id', '>=', 237)->delete();
        DB::table('content_items')->where('id', '>=', 237)->delete();
        DB::table('content_items')->insert([
            'id' => 237,
            'type' => 'highlight',
            'icon' => 'star',
            'title' => json_encode(['en' => 'Custom Admin Preserved Highlight']),
            'description' => json_encode(['en' => 'Must never be overwritten by migration']),
            'priority' => 99,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Run migration FIRST time
        $migration->up();

        // Verify custom admin item at ID 237 was preserved intact!
        $preserved = ContentItem::find(237);
        $this->assertNotNull($preserved);
        $this->assertSame('Custom Admin Preserved Highlight', $preserved->getTranslation('title', 'en'));

        // Verify bleed was purged & itineraries/FAQs restored
        $this->assertFalse(
            DB::table('tour_content')->where('tour_id', $cruise->id)->where('content_id', 17)->exists()
        );
        $this->assertSame(8, DB::table('itineraries')->where('tour_id', $city->id)->count());
        $this->assertSame(5, DB::table('itineraries')->where('tour_id', $cruise->id)->count());
        $this->assertSame(8, DB::table('faq_assignments')->where('entity_type', 'tour')->where('entity_id', $cruise->id)->count());

        $countContentAfterFirst = DB::table('content_items')->count();
        $countFaqsAfterFirst = DB::table('faqs')->count();
        $countItinAfterFirst = DB::table('itineraries')->count();
        $countTcAfterFirst = DB::table('tour_content')->count();
        $countFaAfterFirst = DB::table('faq_assignments')->count();

        // Run migration SECOND time (idempotency check)
        $migration->up();

        $this->assertSame($countContentAfterFirst, DB::table('content_items')->count());
        $this->assertSame($countFaqsAfterFirst, DB::table('faqs')->count());
        $this->assertSame($countItinAfterFirst, DB::table('itineraries')->count());
        $this->assertSame($countTcAfterFirst, DB::table('tour_content')->count());
        $this->assertSame($countFaAfterFirst, DB::table('faq_assignments')->count());
    }

    public function test_cruise_vessel_rename_migration_is_idempotent_and_clears_all_catamaran_copy_on_tour_page(): void
    {
        $renameMigration = require database_path('migrations/2026_12_14_000004_rename_cruise_vessels_to_wooden_cruise_dinner_and_yacht_dinner.php');

        // 1. Complete NO-OP on empty DB
        $this->assertSame(0, DB::table('tours')->count());
        $renameMigration->up();
        $this->assertSame(0, DB::table('tours')->count());

        // 2. Seed DB and simulate legacy Catamaran/Wooden Cruise values in DB
        $this->seed(DatabaseSeeder::class);
        $cruise = Tour::where('slug', 'dhow-cruise-catamaran-cruise-dinner-dubai')->firstOrFail();
        DB::table('tours')->where('id', $cruise->id)->update([
            'name' => json_encode(['en' => 'Dhow and Catamaran Cruise Dubai']),
        ]);
        DB::table('tiers')->where('slug', 'catamaran-cruise-with-transfer')->update([
            'name' => json_encode(['en' => 'Catamaran Cruise (With Pick & Drop)']),
        ]);
        DB::table('tiers')->where('slug', 'wooden-cruise-with-transfer')->update([
            'name' => json_encode(['en' => 'Wooden Cruise (With Pick & Drop)']),
        ]);

        // Run rename migration twice (verify idempotency)
        $renameMigration->up();
        $renameMigration->up();

        $cruise->refresh();
        $this->assertSame('Wooden Cruise & Yacht Dinner Dubai', $cruise->getTranslation('name', 'en'));

        $resp = $this->get('/dhow-cruise-catamaran-cruise-dinner-dubai')->assertOk();
        // Strip script/style/URLs to verify zero user-visible "Catamaran" or bare "Wooden Cruise (" text
        $visible = html_entity_decode(
            strip_tags((string) preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/si', ' ', $resp->getContent())),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );

        $this->assertStringContainsString('Wooden Cruise & Yacht Dinner Dubai', $visible);
        $this->assertStringContainsString('Wooden Cruise Dinner (Without Pick & Drop)', $visible);
        $this->assertStringContainsString('Wooden Cruise Dinner (With Pick & Drop)', $visible);
        $this->assertStringContainsString('Yacht Dinner (Without Pick & Drop)', $visible);
        $this->assertStringContainsString('Yacht Dinner (With Pick & Drop)', $visible);
        $this->assertStringNotContainsString('Catamaran', $visible);
        $this->assertStringNotContainsString('Wooden Cruise (', $visible);
    }
}
