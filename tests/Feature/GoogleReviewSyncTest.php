<?php

namespace Tests\Feature;

use App\Models\Review;
use App\Models\Setting;
use App\Models\User;
use App\Services\GoogleReviewSyncService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleReviewSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        Setting::updateOrCreate(
            ['setting_key' => 'google_place_id'],
            ['setting_value' => 'ChIJbWsIEIVEdEER4uHEhb2dbcQ']
        );
        Setting::updateOrCreate(
            ['setting_key' => 'google_places_api_key'],
            ['setting_value' => 'test-api-key-12345']
        );
        Setting::updateOrCreate(
            ['setting_key' => 'reviews_google_sync_enabled'],
            ['setting_value' => '1']
        );
        Setting::updateOrCreate(
            ['setting_key' => 'reviews_show_provider_on_home'],
            ['setting_value' => '1']
        );
        app(SettingsService::class)->clearCache();
    }

    public function test_service_normalizes_google_reviews(): void
    {
        $service = app(GoogleReviewSyncService::class);

        $rawReview = [
            'author_name' => 'Alexander Wright',
            'profile_photo_url' => 'https://example.com/avatar.jpg',
            'author_url' => 'https://maps.google.com/contrib/alexander',
            'rating' => 5,
            'text' => 'The evening desert safari exceeded all expectations! Outstanding dune bashing and great dinner.',
            'time' => 1760000000,
        ];

        $normalized = $service->normalizeReview($rawReview);

        $this->assertNotNull($normalized);
        $this->assertEquals('Alexander Wright', $normalized['reviewer_name']);
        $this->assertEquals(5.0, $normalized['rating']);
        $this->assertEquals('approved', $normalized['status']);
        $this->assertTrue($normalized['is_featured']);
        $this->assertNotEmpty($normalized['source_review_id']);
    }

    public function test_service_merges_legacy_newest_and_places_v1_reviews_without_duplicates(): void
    {
        Http::fake([
            'https://maps.googleapis.com/maps/api/place/details/json*' => Http::response([
                'status' => 'OK',
                'result' => [
                    'rating' => 5.0,
                    'user_ratings_total' => 412,
                    'url' => 'https://maps.google.com/?cid=14154142641213989346',
                    'reviews' => [
                        [
                            'author_name' => 'Hannah Weber',
                            'rating' => 5,
                            'text' => 'Best red dunes safari in Dubai! Malik was an incredible driver.',
                            'time' => strtotime('2026-12-10 12:00:00 UTC'),
                            'author_url' => 'https://maps.google.com/contrib/hannah',
                        ],
                        [
                            'author_name' => 'Shared Reviewer',
                            'rating' => 5,
                            'text' => 'Unforgettable sunset and delicious BBQ dinner at the desert camp.',
                            'time' => strtotime('2026-12-08 12:00:00 UTC'),
                        ],
                    ],
                ],
            ], 200),
            'https://places.googleapis.com/v1/places/*' => Http::response([
                'rating' => 5.0,
                'userRatingCount' => 415,
                'googleMapsUri' => 'https://maps.google.com/?cid=14154142641213989346',
                'reviews' => [
                    [
                        'name' => 'places/ChIJbWsIEIVEdEER4uHEhb2dbcQ/reviews/REV_SHARED',
                        'rating' => 5,
                        'text' => ['text' => 'Unforgettable sunset and delicious BBQ dinner at the desert camp.'],
                        'publishTime' => '2026-12-08T12:00:00Z',
                        'authorAttribution' => [
                            'displayName' => 'Shared Reviewer',
                            'uri' => 'https://maps.google.com/contrib/shared',
                        ],
                    ],
                    [
                        'name' => 'places/ChIJbWsIEIVEdEER4uHEhb2dbcQ/reviews/REV_V1_ONLY',
                        'rating' => 5,
                        'text' => ['text' => 'Private Land Cruiser pickup was right on time and quad biking was epic.'],
                        'publishTime' => '2026-12-09T10:00:00Z',
                        'authorAttribution' => [
                            'displayName' => 'Liam OConnor',
                            'uri' => 'https://maps.google.com/contrib/liam',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $result = app(GoogleReviewSyncService::class)->sync(true);

        $this->assertTrue($result['success']);
        $this->assertSame(3, $result['added']);
        $this->assertSame(0, $result['updated']);
        $this->assertSame(1, $result['skipped']);
        $this->assertSame(415, $result['user_ratings_total']);
        $this->assertDatabaseCount('reviews', 3);
        $this->assertDatabaseHas('settings', ['setting_key' => 'google_reviews_last_synced_at']);
        $this->assertDatabaseHas('settings', ['setting_key' => 'google_place_user_ratings_total', 'setting_value' => '415']);

        // Second forced sync updates existing 3 records without creating duplicates
        $second = app(GoogleReviewSyncService::class)->sync(true);
        $this->assertTrue($second['success']);
        $this->assertSame(0, $second['added']);
        $this->assertSame(3, $second['updated']);
        $this->assertDatabaseCount('reviews', 3);

        Http::assertSent(fn (ClientRequest $req) => str_contains($req->url(), 'reviews_sort=newest') && $req->hasHeader('Referer'));
    }

    public function test_service_surfaces_exact_api_error_without_fake_fallback_and_respects_pause_toggle(): void
    {
        Http::fake([
            'https://maps.googleapis.com/*' => Http::response(['status' => 'REQUEST_DENIED', 'error_message' => 'API key expired'], 200),
            'https://places.googleapis.com/*' => Http::response(['error' => ['message' => 'Places API (New) has not been used']], 403),
        ]);

        $failed = app(GoogleReviewSyncService::class)->sync(true);
        $this->assertFalse($failed['success']);
        $this->assertStringContainsString('API key expired', $failed['message']);
        $this->assertDatabaseCount('reviews', 0);

        // Pausing via CMS setting skips HTTP entirely
        Setting::setVal('reviews_google_sync_enabled', '0');
        app(SettingsService::class)->clearCache();

        $paused = app(GoogleReviewSyncService::class)->sync(true);
        $this->assertFalse($paused['success']);
        $this->assertTrue($paused['paused'] ?? false);
        $this->assertStringContainsString('paused', strtolower($paused['message']));
    }

    public function test_artisan_command_syncs_google_reviews_live(): void
    {
        Http::fake([
            'https://maps.googleapis.com/*' => Http::response([
                'status' => 'OK',
                'result' => [
                    'rating' => 5.0,
                    'user_ratings_total' => 420,
                    'reviews' => [[
                        'author_name' => 'Artisan Guest',
                        'rating' => 5,
                        'text' => 'Smooth booking and amazing Lahbab red dunes adventure.',
                        'time' => strtotime('2026-12-12 09:00:00 UTC'),
                    ]],
                ],
            ], 200),
            'https://places.googleapis.com/*' => Http::response(['error' => ['message' => 'Disabled']], 403),
        ]);

        $this->artisan('reviews:sync-google --force')
            ->expectsOutputToContain('Successfully synchronized Google Reviews')
            ->assertSuccessful();

        $this->assertDatabaseHas('reviews', ['source' => 'google', 'reviewer_name' => 'Artisan Guest']);
    }

    public function test_admin_sync_endpoint_requires_authentication(): void
    {
        $response = $this->post(route('admin.reviews.sync-google'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_admin_sync_and_cooldown_rate_limit(): void
    {
        Http::fake([
            'https://maps.googleapis.com/*' => Http::response([
                'status' => 'OK',
                'result' => [
                    'rating' => 5.0,
                    'user_ratings_total' => 421,
                    'reviews' => [[
                        'author_name' => 'Admin Sync Guest',
                        'rating' => 5,
                        'text' => 'Punctual hotel pickup and thrilling dune bashing!',
                        'time' => strtotime('2026-12-13 15:00:00 UTC'),
                    ]],
                ],
            ], 200),
            'https://places.googleapis.com/*' => Http::response(['reviews' => []], 200),
        ]);

        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);

        $this->actingAs($admin)->postJson(route('admin.reviews.sync-google'), ['force' => false])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('added', 1);

        // Immediate non-forced retry hits 429 rate-limit cooldown
        $this->actingAs($admin)->postJson(route('admin.reviews.sync-google'), ['force' => false])
            ->assertStatus(429)
            ->assertJsonPath('rate_limited', true);
    }

    public function test_admin_reviews_index_displays_enabled_sync_buttons_and_controls(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);

        Review::create([
            'source' => 'google',
            'source_review_id' => 'g_test_101',
            'reviewer_name' => 'John Google',
            'rating' => 5,
            'review_title' => 'Google Review Title',
            'review_text' => 'Loved the trip!',
            'status' => 'approved',
            'is_featured' => true,
            'published_date' => now()->toDateString(),
            'imported_at' => now(),
        ]);

        Review::create([
            'source' => 'tripadvisor',
            'source_review_id' => 'ta_test_102',
            'reviewer_name' => 'Alice TripAdvisor',
            'rating' => 5,
            'review_title' => 'TripAdvisor Review Title',
            'review_text' => 'Great dune bashing!',
            'status' => 'approved',
            'is_featured' => true,
            'published_date' => now()->toDateString(),
            'imported_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.reviews.index'));

        $response->assertStatus(200);
        $response->assertSee('Sync Google Reviews');
        $response->assertSee('Sync TripAdvisor');
        $response->assertSee('syncGoogleReviewsBtn');
        $response->assertSee('Save Sync Controls');
        $response->assertSee('bi bi-google');
        $response->assertSee('bi bi-compass-fill');
        $response->assertSee('John Google');
        $response->assertSee('Alice TripAdvisor');

        // Verify admin can toggle sync settings cleanly
        $this->actingAs($admin)->post(route('admin.reviews.sync-settings'), [
            'reviews_google_sync_enabled' => '0',
            'reviews_tripadvisor_sync_enabled' => '1',
            'reviews_show_provider_on_home' => '0',
        ])->assertRedirect(route('admin.reviews.index'));

        app(SettingsService::class)->clearCache();
        $this->assertFalse(app(GoogleReviewSyncService::class)->isSyncEnabled());
    }

    public function test_admin_cannot_relabel_historical_provider_records_or_add_provider_records(): void
    {
        $historical = Review::create([
            'source' => 'google', 'reviewer_name' => 'Historical provider reviewer', 'rating' => 5,
            'status' => 'approved',
        ]);
        $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]));

        $data = [
            'reviewer_name' => 'Guest', 'rating' => 4, 'review_text' => 'Helpful and friendly guide.',
            'status' => 'approved',
        ];

        $this->putJson(route('admin.reviews.update', $historical), $data + ['source' => 'website'])
            ->assertUnprocessable()->assertJsonValidationErrors('source');
        $this->postJson(route('admin.reviews.store'), $data + ['source' => 'tripadvisor'])
            ->assertUnprocessable()->assertJsonValidationErrors('source');
        $this->postJson(route('admin.reviews.store'), $data + ['source' => 'manual'])
            ->assertRedirect(route('admin.reviews.index'));

        $this->assertSame('google', $historical->fresh()->source);
        $this->assertDatabaseHas('reviews', ['source' => 'manual', 'reviewer_name' => 'Guest']);
        $this->assertDatabaseCount('reviews', 2);
    }

    public function test_home_page_displays_approved_google_tripadvisor_and_first_party_reviews_respecting_toggle(): void
    {
        Cache::flush();
        foreach (['website' => 'Direct Guest Test', 'google' => 'Google Live Test', 'tripadvisor' => 'Tripadvisor Live Test'] as $source => $name) {
            Review::create([
                'source' => $source,
                'reviewer_name' => $name,
                'rating' => 5,
                'review_text' => 'High quality desert experience with a friendly driver.',
                'status' => 'approved',
                'published_date' => now()->toDateString(),
            ]);
        }

        // Default ON: homepage renders all three approved sources
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Direct Guest Test')
            ->assertSee('Google Live Test')
            ->assertSee('Tripadvisor Live Test');

        $cached = Cache::get(Review::HOMEPAGE_CACHE_KEY);
        $this->assertIsArray($cached);
        $this->assertCount(3, $cached);

        // Toggle OFF: homepage restricts to first-party reviews only
        Setting::setVal('reviews_show_provider_on_home', '0');
        app(SettingsService::class)->clearCache();
        flush_review_and_social_proof_caches();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Direct Guest Test')
            ->assertDontSee('Google Live Test')
            ->assertDontSee('Tripadvisor Live Test');
    }
}
