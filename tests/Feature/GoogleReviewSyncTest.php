<?php

namespace Tests\Feature;

use App\Models\Review;
use App\Models\Setting;
use App\Models\User;
use App\Services\GoogleReviewSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleReviewSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::updateOrCreate(
            ['setting_key' => 'google_place_id'],
            ['setting_value' => 'ChIJbWsIEIVEdEER4uHEhb2dbcQ']
        );
        Setting::updateOrCreate(
            ['setting_key' => 'google_maps_api_key'],
            ['setting_value' => 'test-api-key-12345']
        );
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

    public function test_service_rejects_import_and_preserves_historical_records(): void
    {
        Http::fake();
        $historical = Review::create([
            'source' => 'google', 'reviewer_name' => 'Historical provider reviewer', 'rating' => 5,
            'status' => 'approved',
        ]);

        foreach ([false, true] as $force) {
            $this->assertSame([
                'success' => false,
                'message' => Review::PROVIDER_IMPORT_NOTICE,
            ], app(GoogleReviewSyncService::class)->sync($force));
        }

        Http::assertNothingSent();
        $this->assertDatabaseCount('reviews', 1);
        $this->assertModelExists($historical);
        $this->assertDatabaseMissing('settings', ['setting_key' => 'google_reviews_last_synced_at']);
    }

    public function test_artisan_command_reports_restricted_provider_import(): void
    {
        $this->artisan('reviews:sync-google --force')
            ->expectsOutputToContain(Review::PROVIDER_IMPORT_NOTICE)
            ->assertFailed();
        $this->assertDatabaseCount('reviews', 0);
    }

    public function test_admin_sync_endpoint_requires_authentication(): void
    {
        $response = $this->post(route('admin.reviews.sync-google'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_admin_sync_also_reports_restricted_provider_import(): void
    {
        $this->actingAs(User::factory()->create())->postJson(route('admin.reviews.sync-google'), [
            'force' => true,
        ])->assertUnprocessable()->assertJson([
            'success' => false,
            'message' => Review::PROVIDER_IMPORT_NOTICE,
        ]);
        $this->assertDatabaseCount('reviews', 0);
    }

    public function test_admin_reviews_index_displays_sync_button_and_badges(): void
    {
        $admin = User::factory()->create();

        // Create reviews from multiple sources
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
        $response->assertSee('Google Reviews Sync Paused');
        $response->assertSee('syncGoogleReviewsBtn');
        $response->assertSee('bi bi-google');
        $response->assertSee('bi bi-compass-fill');
        $response->assertSee('John Google');
        $response->assertSee('Alice TripAdvisor');
    }

    public function test_admin_cannot_relabel_historical_provider_records_or_add_provider_records(): void
    {
        $historical = Review::create([
            'source' => 'google', 'reviewer_name' => 'Historical provider reviewer', 'rating' => 5,
            'status' => 'approved',
        ]);
        $this->actingAs(User::factory()->create());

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

    public function test_home_page_renders_first_party_reviews_and_omits_approved_provider_reviews(): void
    {
        Cache::flush();
        foreach (['website' => 'Direct Guest Test', 'google' => 'Google History Test', 'tripadvisor' => 'Tripadvisor History Test'] as $source => $name) {
            Review::create([
                'source' => $source,
                'reviewer_name' => $name,
                'rating' => 5,
                'review_text' => 'High quality desert experience with a friendly driver.',
                'status' => 'approved',
                'published_date' => now()->toDateString(),
            ]);
        }

        $this->get(route('home'))->assertOk()->assertSee('Direct Guest Test')
            ->assertDontSee('Google History Test')->assertDontSee('Tripadvisor History Test');

        $cached = Cache::get(Review::HOMEPAGE_CACHE_KEY);
        $this->assertIsArray($cached);
        $this->assertSame(['Direct Guest Test'], array_column($cached, 'reviewer_name'));
    }
}
