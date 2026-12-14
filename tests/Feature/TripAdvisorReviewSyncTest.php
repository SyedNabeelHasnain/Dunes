<?php

namespace Tests\Feature;

use App\Models\Review;
use App\Models\Setting;
use App\Models\User;
use App\Services\SettingsService;
use App\Services\TripAdvisorReviewSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TripAdvisorReviewSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        Setting::updateOrCreate(
            ['setting_key' => 'tripadvisor_location_id'],
            ['setting_value' => '29026644']
        );
        Setting::updateOrCreate(
            ['setting_key' => 'tripadvisor_api_key'],
            ['setting_value' => 'test-ta-api-key-99999']
        );
        Setting::updateOrCreate(
            ['setting_key' => 'reviews_tripadvisor_sync_enabled'],
            ['setting_value' => '1']
        );
        app(SettingsService::class)->clearCache();
    }

    public function test_service_normalizes_tripadvisor_api_format_reviews(): void
    {
        $service = app(TripAdvisorReviewSyncService::class);

        $rawApiReview = [
            'id' => 1045272087,
            'lang' => 'en',
            'location_id' => 29026644,
            'published_date' => '2026-01-07T14:30:00Z',
            'rating' => 5,
            'title' => 'Best experience ever with Malik',
            'text' => 'Highly recommended! He picks you up from your hotel and drops you off. Always making sure you are comfortable.',
            'url' => 'https://www.tripadvisor.com/ShowUserReviews-g295424-d29026644-r1045272087.html',
            'user' => [
                'username' => 'Petra T',
                'user_location' => ['name' => 'London, UK'],
                'avatar' => [
                    'medium' => 'https://example.com/avatar_petra.jpg',
                ],
            ],
            'owner_response' => [
                'text' => 'Thank you Petra for choosing Dunes Discovery Tourism LLC!',
                'published_date' => '2026-01-08T10:00:00Z',
            ],
        ];

        $normalized = $service->normalizeReview($rawApiReview);

        $this->assertNotNull($normalized);
        $this->assertEquals('1045272087', $normalized['source_review_id']);
        $this->assertEquals('Petra T', $normalized['reviewer_name']);
        $this->assertEquals('https://example.com/avatar_petra.jpg', $normalized['reviewer_avatar_url']);
        $this->assertEquals(5.0, $normalized['rating']);
        $this->assertEquals('Best experience ever with Malik', $normalized['review_title']);
        $this->assertEquals('approved', $normalized['status']);
        $this->assertTrue($normalized['is_featured']);
        $this->assertEquals('2026-01-07', $normalized['published_date']);
        $this->assertEquals('Thank you Petra for choosing Dunes Discovery Tourism LLC!', $normalized['owner_response_text']);
    }

    public function test_service_normalizes_seeder_format_reviews(): void
    {
        $service = app(TripAdvisorReviewSyncService::class);

        $rawSeederReview = [
            'source' => 'tripadvisor',
            'source_review_id' => 1044304899,
            'reviewer_name' => 'David M',
            'reviewer_avatar_url' => 'images/avatars/avatar_2.jpg',
            'reviewer_profile_url' => 'https://www.tripadvisor.com/Profile/davidm',
            'review_url' => 'https://www.tripadvisor.com/ShowUserReviews-g295424-d29026644-r1044304899.html',
            'rating' => 5,
            'review_title' => 'Spectacular desert sunset',
            'review_text' => 'We did the evening VIP desert safari with dune buggies. Malik was an outstanding host and driver!',
            'published_date' => '2026-01-02',
            'status' => 'approved',
            'is_featured' => 1,
        ];

        $normalized = $service->normalizeReview($rawSeederReview);

        $this->assertNotNull($normalized);
        $this->assertEquals('1044304899', $normalized['source_review_id']);
        $this->assertEquals('David M', $normalized['reviewer_name']);
        $this->assertEquals('images/avatars/avatar_2.jpg', $normalized['reviewer_avatar_url']);
        $this->assertEquals(5.0, $normalized['rating']);
        $this->assertEquals('approved', $normalized['status']);
        $this->assertTrue($normalized['is_featured']);
        $this->assertEquals('2026-01-02', $normalized['published_date']);
    }

    public function test_service_syncs_live_tripadvisor_reviews_with_referer_header_and_deduplication(): void
    {
        Http::fake([
            'https://api.content.tripadvisor.com/api/v1/location/29026644/details*' => Http::response([
                'location_id' => '29026644',
                'rating' => '5.0',
                'num_reviews' => '184',
                'web_url' => 'https://www.tripadvisor.com/Attraction_Review-g295424-d29026644-Reviews-Dunes_Discovery.html',
            ], 200),
            'https://api.content.tripadvisor.com/api/v1/location/29026644/reviews*' => Http::response([
                'data' => [
                    [
                        'id' => 900112233,
                        'published_date' => '2026-12-11T16:00:00Z',
                        'rating' => 5,
                        'title' => 'Incredible Evening Safari',
                        'text' => 'Malik picked us up from Dubai Marina right on schedule and made our desert sunset unforgettable.',
                        'url' => 'https://www.tripadvisor.com/ShowUserReviews-g295424-d29026644-r900112233.html',
                        'user' => ['username' => 'Claire D'],
                        'owner_response' => [
                            'text' => 'Thank you Claire for traveling with Dunes Discovery!',
                            'published_date' => '2026-12-12T08:00:00Z',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $result = app(TripAdvisorReviewSyncService::class)->sync(true);

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['added']);
        $this->assertSame(184, $result['reviews_count']);
        $this->assertDatabaseHas('reviews', [
            'source' => 'tripadvisor',
            'source_review_id' => '900112233',
            'reviewer_name' => 'Claire D',
            'owner_response_text' => 'Thank you Claire for traveling with Dunes Discovery!',
        ]);
        $this->assertDatabaseHas('settings', ['setting_key' => 'tripadvisor_last_synced_at']);
        $this->assertDatabaseHas('settings', ['setting_key' => 'tripadvisor_reviews_count', 'setting_value' => '184']);

        Http::assertSent(fn (ClientRequest $req) => str_contains($req->url(), '/reviews')
            && $req->hasHeader('Referer')
            && $req->hasHeader('Origin')
            && $req->hasHeader('X-TripAdvisor-API-Key', 'test-ta-api-key-99999'));

        // Re-running updates in place without duplicating
        $second = app(TripAdvisorReviewSyncService::class)->sync(true);
        $this->assertTrue($second['success']);
        $this->assertSame(0, $second['added']);
        $this->assertSame(1, $second['updated']);
        $this->assertDatabaseCount('reviews', 1);
    }

    public function test_service_surfaces_403_referer_error_and_respects_pause_toggle(): void
    {
        Http::fake([
            'https://api.content.tripadvisor.com/*' => Http::response(['message' => 'User is not authorized to access this resource'], 403),
        ]);

        $failed = app(TripAdvisorReviewSyncService::class)->sync(true);
        $this->assertFalse($failed['success']);
        $this->assertStringContainsString('HTTP 403', $failed['message']);
        $this->assertStringNotContainsString('test-ta-api-key-99999', $failed['message']);
        $this->assertDatabaseCount('reviews', 0);

        Setting::setVal('reviews_tripadvisor_sync_enabled', '0');
        app(SettingsService::class)->clearCache();

        $paused = app(TripAdvisorReviewSyncService::class)->sync(true);
        $this->assertFalse($paused['success']);
        $this->assertTrue($paused['paused'] ?? false);
    }

    public function test_artisan_command_syncs_tripadvisor_reviews_live(): void
    {
        Http::fake([
            'https://api.content.tripadvisor.com/api/v1/location/29026644/details*' => Http::response(['rating' => '5.0', 'num_reviews' => '185'], 200),
            'https://api.content.tripadvisor.com/api/v1/location/29026644/reviews*' => Http::response([
                'data' => [[
                    'id' => 900112244,
                    'published_date' => '2026-12-12T10:00:00Z',
                    'rating' => 5,
                    'title' => 'Awesome Quad Biking',
                    'text' => 'Great team and brand new quad bikes in Lahbab desert.',
                    'user' => ['username' => 'Marco R'],
                ]],
            ], 200),
        ]);

        $this->artisan('reviews:sync-tripadvisor --force')
            ->expectsOutputToContain('Successfully synchronized TripAdvisor Reviews')
            ->assertSuccessful();

        $this->assertDatabaseHas('reviews', ['source' => 'tripadvisor', 'reviewer_name' => 'Marco R']);
    }

    public function test_admin_sync_endpoint_requires_authentication(): void
    {
        $response = $this->post(route('admin.reviews.sync-tripadvisor'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_admin_sync_works_and_enforces_cooldown(): void
    {
        Http::fake([
            'https://api.content.tripadvisor.com/api/v1/location/29026644/details*' => Http::response(['rating' => '5.0', 'num_reviews' => '186'], 200),
            'https://api.content.tripadvisor.com/api/v1/location/29026644/reviews*' => Http::response([
                'data' => [[
                    'id' => 900112255,
                    'published_date' => '2026-12-14T09:00:00Z',
                    'rating' => 5,
                    'title' => 'Top Rated Dubai Tour',
                    'text' => 'Everything from hotel pickup to fire show was seamless.',
                    'user' => ['username' => 'Nadia K'],
                ]],
            ], 200),
        ]);

        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);

        $this->actingAs($admin)->postJson(route('admin.reviews.sync-tripadvisor'), ['force' => false])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('added', 1);

        $this->actingAs($admin)->postJson(route('admin.reviews.sync-tripadvisor'), ['force' => false])
            ->assertStatus(429)
            ->assertJsonPath('rate_limited', true);
    }

    public function test_admin_reviews_index_displays_tripadvisor_sync_button(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);

        $response = $this->actingAs($admin)->get(route('admin.reviews.index'));

        $response->assertStatus(200);
        $response->assertSee('id="syncTripAdvisorReviewsBtn"', false);
        $response->assertSee('Sync TripAdvisor', false);
    }
}
