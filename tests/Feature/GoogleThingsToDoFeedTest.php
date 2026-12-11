<?php

namespace Tests\Feature;

use App\Http\Controllers\GoogleThingsToDoFeedController;
use App\Models\Booking;
use App\Models\Category;
use App\Models\Review;
use App\Models\Setting;
use App\Models\Tier;
use App\Models\Tour;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoogleThingsToDoFeedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed basic settings
        Setting::updateOrCreate(['setting_key' => 'site_name'], ['setting_value' => 'Dunes Discovery Tourism L.L.C.']);
        Setting::updateOrCreate(['setting_key' => 'company_license_number'], ['setting_value' => '1430583']);
        Setting::updateOrCreate(['setting_key' => 'google_place_id'], ['setting_value' => 'ChIJbWsIEIVEdEER4uHEhb2dbcQ']);
        Setting::updateOrCreate(['setting_key' => 'google_cid'], ['setting_value' => '14154142641213989346']);
        Setting::updateOrCreate(['setting_key' => 'site_phone'], ['setting_value' => '+971 50 245 6056']);
        Setting::updateOrCreate(['setting_key' => 'site_address'], ['setting_value' => 'Al Fahidi, Bur Dubai, Dubai, United Arab Emirates']);
        Setting::updateOrCreate(['setting_key' => 'site_postal_code'], ['setting_value' => '00000']);
        Setting::updateOrCreate(['setting_key' => 'gttd_feed_enabled'], ['setting_value' => '1']);
        Setting::updateOrCreate(['setting_key' => 'gttd_partner_id'], ['setting_value' => 'dunes-discovery-tourism']);
        Setting::updateOrCreate(['setting_key' => 'gttd_default_poi_place_id'], ['setting_value' => 'ChIJt7e4-c9xdj4R_hY6W5xrqU8']);

        // Create sample Category, Tour, and Tiers
        $category = Category::create([
            'name' => 'Desert Safari',
            'slug' => 'desert-safari',
            'status' => 'active',
        ]);

        $tour = Tour::create([
            'slug' => 'premium-red-dunes-safari',
            'name' => 'Premium Red Dunes Desert Safari with BBQ Dinner',
            'category_id' => $category->id,
            'short_desc' => 'Experience Dubai red dunes with 4x4 dune bashing, camel rides and live shows.',
            'full_desc' => 'Detailed safari description with full inclusions.',
            'duration' => '6 Hours',
            'rating' => 4.9,
            'review_count' => 2840,
            'status' => 'active',
            'is_bestseller' => true,
            'hero_image' => 'images/desert-safari-poster.avif',
        ]);

        $booking = Booking::create([
            'reference' => 'TEST-PROVENANCE-0001',
            'tour_id' => $tour->id,
            'tour_name' => $tour->name,
            'tour_date' => now()->toDateString(),
            'status' => 'completed',
            'payment_status' => 'paid',
            'name' => 'Direct review guest',
            'email' => 'direct-review@example.com',
            'phone' => '+971501234567',
            'adults' => 2,
            'subtotal' => 300,
            'total' => 300,
        ]);

        foreach (['website' => 4, 'google' => 5, 'tripadvisor' => 5] as $source => $rating) {
            Review::create([
                'booking_id' => $booking->id,
                'source' => $source,
                'rating' => $rating,
                'status' => 'approved',
                'reviewer_name' => 'Provenance marker '.$source,
                'review_text' => 'Guest feedback for this specific tour.',
            ]);
        }

        $tier = Tier::create([
            'name' => 'Standard Package',
            'slug' => 'standard',
            'display_name' => 'Standard 4x4 Package',
            'status' => 'active',
        ]);

        $tour->tiers()->attach($tier->id, [
            'price' => 99.00,
            'old_price' => 150.00,
            'price_type' => 'per_person',
        ]);
    }

    /**
     * Test 1: Products XML feed is accessible and valid XML schema
     */
    public function test_products_xml_feed_is_accessible_and_valid_xml(): void
    {
        $response = $this->get('/feeds/google-things-to-do/products.xml');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

        $content = $response->getContent();
        $this->assertStringContainsString('<feed xmlns="http://www.google.com/schemas/things-to-do/1.0">', $content);
        $this->assertStringContainsString('<products>', $content);
        $this->assertStringContainsString('<product_id>dunes-tour-', $content);
        $this->assertStringContainsString('<operator_id>ChIJbWsIEIVEdEER4uHEhb2dbcQ</operator_id>', $content);
        $this->assertStringContainsString('Premium Red Dunes Desert Safari with BBQ Dinner', $content);
        $this->assertStringContainsString('utm_source=google&amp;utm_medium=things_to_do&amp;utm_campaign=gttd_free', $content);
        $this->assertStringContainsString('<duration>PT6H</duration>', $content);
        $this->assertStringContainsString('<average_rating>4</average_rating>', $content);
        $this->assertStringContainsString('<place_id>ChIJt7e4-c9xdj4R_hY6W5xrqU8</place_id>', $content);

        // Assert strictly valid XML with SimpleXML
        $xmlObj = simplexml_load_string($content);
        $this->assertNotFalse($xmlObj, 'Failed to parse Products feed as valid XML');
    }

    public function test_feeds_omit_the_average_without_eligible_first_party_reviews(): void
    {
        Review::where('source', 'website')->update(['status' => 'pending']);

        $this->get('/feeds/google-things-to-do/products.xml')->assertOk()->assertDontSee('<ratings>', false);
        $this->getJson('/feeds/google-things-to-do/proto.json')->assertOk()
            ->assertJsonPath('products.0.rating.rating_count', 0)
            ->assertJsonMissingPath('products.0.rating.average_value');
    }

    /**
     * Test 2: Options XML feed is accessible and valid XML schema
     */
    public function test_options_xml_feed_is_accessible_and_valid_xml(): void
    {
        $response = $this->get('/feeds/google-things-to-do/options.xml');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

        $content = $response->getContent();
        $this->assertStringContainsString('<feed xmlns="http://www.google.com/schemas/things-to-do/1.0">', $content);
        $this->assertStringContainsString('<options>', $content);
        $this->assertStringContainsString('<option_id>dunes-opt-', $content);
        $this->assertStringContainsString('<currency>AED</currency>', $content);
        $this->assertStringContainsString('<amount>99.00</amount>', $content);
        $this->assertStringContainsString('<price_micros>99000000</price_micros>', $content);
        $this->assertStringContainsString('<original_amount>150.00</original_amount>', $content);

        // Assert strictly valid XML
        $xmlObj = simplexml_load_string($content);
        $this->assertNotFalse($xmlObj, 'Failed to parse Options feed as valid XML');
    }

    /**
     * Test 3: Operators XML feed is accessible and valid XML schema
     */
    public function test_operators_xml_feed_is_accessible_and_valid_xml(): void
    {
        $response = $this->get('/feeds/google-things-to-do/operators.xml');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

        $content = $response->getContent();
        $this->assertStringContainsString('<feed xmlns="http://www.google.com/schemas/things-to-do/1.0">', $content);
        $this->assertStringContainsString('<operators>', $content);
        $this->assertStringContainsString('<operator_id>ChIJbWsIEIVEdEER4uHEhb2dbcQ</operator_id>', $content);
        $this->assertStringContainsString('Dunes Discovery Tourism L.L.C.', $content);
        $this->assertStringContainsString('<phone>+971 50 245 6056</phone>', $content);
        $this->assertStringContainsString('<country_code>AE</country_code>', $content);

        // Assert strictly valid XML
        $xmlObj = simplexml_load_string($content);
        $this->assertNotFalse($xmlObj, 'Failed to parse Operators feed as valid XML');
    }

    /**
     * Test 4: Unified XML feed contains operators, products, and options together
     */
    public function test_unified_xml_feed_contains_operators_products_and_options(): void
    {
        $response = $this->get('/feeds/google-things-to-do/feed.xml');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

        $content = $response->getContent();
        $this->assertStringContainsString('<operators>', $content);
        $this->assertStringContainsString('<products>', $content);
        $this->assertStringContainsString('<options>', $content);

        $xmlObj = simplexml_load_string($content);
        $this->assertNotFalse($xmlObj, 'Failed to parse Unified feed as valid XML');
    }

    /**
     * Test 5: REST JSON feed returns valid Google Things to Do JSON schema
     */
    public function test_feed_json_returns_valid_json_structure(): void
    {
        $response = $this->get('/feeds/google-things-to-do/feed.json');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'metadata' => [
                'feed_name',
                'feed_version',
                'generation_timestamp',
                'publisher',
                'license',
            ],
            'operator' => [
                'operator_id',
                'name',
                'google_business_profile_name',
                'phone',
                'url',
                'address' => [
                    'street_address',
                    'locality',
                    'region',
                    'country_code',
                    'postal_code',
                ],
                'license_number',
            ],
            'products' => [
                '*' => [
                    'product_id',
                    'operator_id',
                    'title',
                    'description',
                    'landing_page_url',
                    'inventory_type',
                    'duration',
                    'ratings' => [
                        'average_rating',
                        'rating_count',
                    ],
                    'location' => [
                        'poi_place_id',
                        'poi_name',
                        'latitude',
                        'longitude',
                        'locality',
                        'country_code',
                    ],
                    'features',
                ],
            ],
            'options' => [
                '*' => [
                    'option_id',
                    'product_id',
                    'title',
                    'currency',
                    'amount',
                    'price_micros',
                    'landing_page_url',
                ],
            ],
        ]);
    }

    /**
     * Test 6: Disabled GTTD feed returns 404
     */
    public function test_disabled_gttd_feed_returns_404(): void
    {
        Setting::updateOrCreate(['setting_key' => 'gttd_feed_enabled'], ['setting_value' => '0']);

        $response = $this->get('/feeds/google-things-to-do/products.xml');
        $response->assertStatus(404);

        $responseJson = $this->get('/feeds/google-things-to-do/feed.json');
        $responseJson->assertStatus(404);
    }

    /**
     * Test 7: Admin can view GTTD dashboard
     */
    public function test_admin_can_view_gttd_dashboard(): void
    {
        $admin = User::factory()->create();

        $response = $this->actingAs($admin)->get(route('admin.settings.gttd'));

        $response->assertStatus(200);
        $response->assertSee('Google Things To Do', false);
        $response->assertSee('products.xml');
        $response->assertSee('options.xml');
        $response->assertSee('operators.xml');
        $response->assertSee('feed.json');
    }

    /**
     * Test 8: Admin can update GTTD settings and flush cache
     */
    public function test_admin_can_update_gttd_settings_and_flush_cache(): void
    {
        $admin = User::factory()->create();

        $response = $this->actingAs($admin)->post(route('admin.settings.update'), [
            'gttd_form_submitted' => '1',
            'gttd_feed_enabled' => '1',
            'gttd_partner_id' => 'custom-partner-id',
            'gttd_default_poi_place_id' => 'ChIJ_CUSTOM_POI',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('settings', [
            'setting_key' => 'gttd_partner_id',
            'setting_value' => 'custom-partner-id',
        ]);

        $flushResponse = $this->actingAs($admin)->post(route('admin.settings.gttd.flush-cache'));
        $flushResponse->assertRedirect();
        $flushResponse->assertSessionHas('success');
    }

    /**
     * Test 9: Proto JSON feed returns official ProductFeed schema with units and nanos
     */
    public function test_proto_json_feed_returns_official_product_feed_schema(): void
    {
        $response = $this->get('/feeds/google-things-to-do/proto.json');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/json; charset=UTF-8');

        $response->assertJsonStructure([
            'feed_metadata' => [
                'feed_name',
                'nonce',
                'timestamp',
                'publisher',
                'license',
            ],
            'products' => [
                '*' => [
                    'product_id',
                    'operator' => [
                        'name',
                        'google_business_profile_name',
                        'phone_number',
                        'url',
                    ],
                    'title',
                    'description',
                    'inventory_types',
                    'category',
                    'landing_page_list' => [
                        'landing_pages' => [
                            '*' => ['url', 'tag'],
                        ],
                    ],
                    'rating' => ['average_value', 'rating_count'],
                    'media' => [
                        '*' => ['url'],
                    ],
                    'features' => [
                        '*' => ['text'],
                    ],
                    'duration',
                    'related_locations' => [
                        '*' => [
                            'relation_type',
                            'location' => [
                                'place_info' => [
                                    'place_id',
                                    'name',
                                    'lat_lng' => ['latitude', 'longitude'],
                                ],
                            ],
                        ],
                    ],
                    'options' => [
                        '*' => [
                            'option_id',
                            'title',
                            'landing_page_list' => [
                                'landing_pages' => [
                                    '*' => ['url'],
                                ],
                            ],
                            'price_options' => [
                                '*' => [
                                    'price' => ['currency_code', 'units', 'nanos'],
                                    'fees_and_taxes' => ['included', 'tax_description'],
                                ],
                            ],
                            'cancellation_policy' => [
                                'refund_conditions' => [
                                    '*' => ['refund_percent', 'time_before_start'],
                                ],
                            ],
                            'fulfillment_type',
                            'instant_confirmation',
                            'language_codes',
                        ],
                    ],
                ],
            ],
        ]);

        $data = $response->json();
        $this->assertEquals('ext.travel.ttd.proto.feeds.v1.ProductFeed', $data['feed_metadata']['feed_name']);
        $product = $data['products'][0];
        $this->assertContains('INVENTORY_TYPE_OFFICIAL', $product['inventory_types']);
        $this->assertContains('INVENTORY_TYPE_EXPERIENCE', $product['inventory_types']);
        $this->assertEquals(99, $product['options'][0]['price_options'][0]['price']['units']);
        $this->assertTrue($product['options'][0]['price_options'][0]['fees_and_taxes']['included']);
        $this->assertEquals('FULFILLMENT_TYPE_MOBILE_TICKET', $product['options'][0]['fulfillment_type']);
        $this->assertEquals(100, $product['options'][0]['cancellation_policy']['refund_conditions'][0]['refund_percent']);
    }

    /**
     * Test 10: High-precision POI resolution across distinct landmark categories
     */
    public function test_high_precision_poi_resolution_across_landmark_categories(): void
    {
        $controller = app(GoogleThingsToDoFeedController::class);

        // Abu Dhabi City Tour must map to Sheikh Zayed Grand Mosque, NOT Dubai Downtown
        $abuDhabi = new Tour(['slug' => 'abu-dhabi-city-tour-from-dubai', 'name' => 'Abu Dhabi City Tour']);
        $poiAbuDhabi = $controller->resolvePoiForTour($abuDhabi);
        $this->assertEquals('ChIJUz3K_qV3Xj4R-3qZ7i6F0tY', $poiAbuDhabi['place_id']);
        $this->assertStringContainsString('Sheikh Zayed Grand Mosque', $poiAbuDhabi['name']);

        // Quad Biking must map to Big Red Dune Quad Arena
        $quad = new Tour(['slug' => 'desert-safari-quad-biking-dubai', 'name' => 'Quad Biking Safari']);
        $poiQuad = $controller->resolvePoiForTour($quad);
        $this->assertEquals('ChIJy2N8h6Ptdj4R2fP4-dJ7e6M', $poiQuad['place_id']);

        // Dhow Cruise must map to Dubai Marina
        $cruise = new Tour(['slug' => 'dhow-cruise-catamaran-cruise-dinner-dubai', 'name' => 'Marina Cruise']);
        $poiCruise = $controller->resolvePoiForTour($cruise);
        $this->assertEquals('ChIJY3Y7ZvhDXz4RcKk7a-JqY6U', $poiCruise['place_id']);

        // Dubai City Tour must map to Burj Khalifa
        $city = new Tour(['slug' => 'dubai-city-tour', 'name' => 'Dubai City Tour']);
        $poiCity = $controller->resolvePoiForTour($city);
        $this->assertEquals('ChIJv_Q67d5DXz4R3M_4y_iN8t8', $poiCity['place_id']);

        // Desert Safari must map to Lahbab Red Dunes
        $safari = new Tour(['slug' => 'evening-desert-safari-dubai', 'name' => 'Evening Desert Safari']);
        $poiSafari = $controller->resolvePoiForTour($safari);
        $this->assertEquals('ChIJt7e4-c9xdj4R_hY6W5xrqU8', $poiSafari['place_id']);
    }

    /**
     * Test 11: Landing page synchronizes requested tier for 100% price accuracy score
     */
    public function test_landing_page_synchronizes_requested_tier_for_100_percent_price_accuracy(): void
    {
        $tour = Tour::where('slug', 'premium-red-dunes-safari')->first();

        $vipTier = Tier::create([
            'name' => 'VIP Majlis Package',
            'slug' => 'vip',
            'display_name' => 'VIP Majlis Package',
            'status' => 'active',
        ]);

        $tour->tiers()->attach($vipTier->id, [
            'price' => 199.00,
            'old_price' => 280.00,
            'price_type' => 'per_person',
        ]);

        // Hit canonical landing page with Google feed tier query: ?tier=vip
        $response = $this->get('/'.$tour->slug.'?tier=vip');
        $response->assertStatus(200);

        $content = $response->getContent();

        // Must display the requested tier's visual price in hero/sidebar
        $this->assertStringContainsString('data-aed="199"', $content);
        $this->assertStringContainsString('Selected: VIP Majlis Package', $content);

        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $content, $scripts);
        $trip = collect($scripts[1])
            ->flatMap(fn ($script) => json_decode($script, true, 512, JSON_THROW_ON_ERROR)['@graph'] ?? [])
            ->first(fn ($node) => str_ends_with($node['@id'] ?? '', '#trip'));
        $this->assertNotNull($trip);
        $this->assertSame('Offer', $trip['offers']['@type']);
        $this->assertSame('199.00', $trip['offers']['price']);
        $this->assertSame('AED', $trip['offers']['priceCurrency']);
        $this->assertArrayNotHasKey('priceSpecification', $trip['offers']);

        // Also assert that legacy /tours/{slug}?tier=vip permanently 301 redirects to /{slug}?tier=vip preserving the query
        $legacyRedirect = $this->get('/tours/'.$tour->slug.'?tier=vip');
        $legacyRedirect->assertStatus(301);
        $legacyRedirect->assertRedirect('/'.$tour->slug.'?tier=vip');
    }

    /**
     * Test 12: XML feeds contain rich cancellation policy and fulfillment tags
     */
    public function test_xml_feeds_contain_rich_cancellation_and_fulfillment_tags(): void
    {
        $prodResponse = $this->get('/feeds/google-things-to-do/products.xml');
        $prodResponse->assertStatus(200);
        $prodContent = $prodResponse->getContent();
        $this->assertStringContainsString('<free_cancellation_hours>24</free_cancellation_hours>', $prodContent);
        $this->assertStringContainsString('<fulfillment_type>FULFILLMENT_TYPE_MOBILE_TICKET</fulfillment_type>', $prodContent);
        $this->assertStringContainsString('<official_site_partner>true</official_site_partner>', $prodContent);

        $optResponse = $this->get('/feeds/google-things-to-do/options.xml');
        $optResponse->assertStatus(200);
        $optContent = $optResponse->getContent();
        $this->assertStringContainsString('<taxes_and_fees_included>true</taxes_and_fees_included>', $optContent);
        $this->assertStringContainsString('<free_cancellation_hours>24</free_cancellation_hours>', $optContent);
        $this->assertStringContainsString('<refund_percent>100</refund_percent>', $optContent);
        $this->assertStringContainsString('<language>en</language>', $optContent);
        $this->assertStringContainsString('<language>ar</language>', $optContent);
    }
}
