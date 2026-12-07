<?php

namespace Tests\Feature;

use App\Models\Review;
use App\Models\Setting;
use App\Models\User;
use App\Services\TripAdvisorReviewSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TripAdvisorReviewSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::updateOrCreate(
            ['setting_key' => 'tripadvisor_location_id'],
            ['setting_value' => '29026644']
        );
        Setting::updateOrCreate(
            ['setting_key' => 'tripadvisor_api_key'],
            ['setting_value' => 'test-ta-api-key-99999']
        );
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

    public function test_service_rejects_import_and_preserves_historical_records(): void
    {
        Http::fake();
        $historical = Review::create([
            'source' => 'tripadvisor', 'reviewer_name' => 'Historical provider reviewer', 'rating' => 5,
            'status' => 'approved',
        ]);

        foreach ([false, true] as $force) {
            $this->assertSame([
                'success' => false,
                'message' => Review::PROVIDER_IMPORT_NOTICE,
            ], app(TripAdvisorReviewSyncService::class)->sync($force));
        }

        Http::assertNothingSent();
        $this->assertDatabaseCount('reviews', 1);
        $this->assertModelExists($historical);
        $this->assertDatabaseMissing('settings', ['setting_key' => 'tripadvisor_last_synced_at']);
    }

    public function test_artisan_command_reports_restricted_provider_import(): void
    {
        $this->artisan('reviews:sync-tripadvisor --force')
            ->expectsOutputToContain(Review::PROVIDER_IMPORT_NOTICE)
            ->assertFailed();
        $this->assertDatabaseCount('reviews', 0);
    }

    public function test_admin_sync_endpoint_requires_authentication(): void
    {
        $response = $this->post(route('admin.reviews.sync-tripadvisor'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_admin_sync_also_reports_restricted_provider_import(): void
    {
        $this->actingAs(User::factory()->create())->postJson(route('admin.reviews.sync-tripadvisor'), [
            'force' => true,
        ])->assertUnprocessable()->assertJson([
            'success' => false,
            'message' => Review::PROVIDER_IMPORT_NOTICE,
        ]);
        $this->assertDatabaseCount('reviews', 0);
    }

    public function test_admin_reviews_index_displays_tripadvisor_sync_button(): void
    {
        $admin = User::factory()->create();

        $response = $this->actingAs($admin)->get(route('admin.reviews.index'));

        $response->assertStatus(200);
        $response->assertSee('id="syncTripAdvisorReviewsBtn"', false);
        $response->assertSee('Tripadvisor Reviews Sync Paused', false);
    }
}
