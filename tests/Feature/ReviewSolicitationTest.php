<?php

namespace Tests\Feature;

use App\Mail\ReviewRequestMail;
use App\Models\Booking;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReviewSolicitationTest extends TestCase
{
    use RefreshDatabase;

    private const GOOGLE_REVIEW_URL = 'https://search.google.com/local/writereview?placeid=TEST_PLACE_ID';

    public function test_all_scores_offer_the_same_google_review_and_private_feedback_choices(): void
    {
        Setting::setVal('google_review_url', self::GOOGLE_REVIEW_URL);
        $booking = $this->createBooking('REVIEW-CHOICES');
        $path = '/review/'.$booking->reference;

        $this->get($path)->assertOk()
            ->assertSee('name="rating" id="ratingInput" value=""', false)
            ->assertSee('href="'.self::GOOGLE_REVIEW_URL.'"', false);

        foreach (range(1, 5) as $score) {
            $this->get($path.'?score='.$score)->assertOk()
                ->assertSee('name="rating" id="ratingInput" value="'.$score.'"', false)
                ->assertSee('href="'.self::GOOGLE_REVIEW_URL.'"', false)
                ->assertSee('href="'.url($path).'?private_feedback=1&amp;score='.$score.'"', false);
        }

        $this->get('/es'.$path.'?score=1')->assertOk()
            ->assertSee('Deja una reseña en Google')
            ->assertSee('href="'.url('/es'.$path).'?private_feedback=1&amp;score=1"', false);

        $this->get($path.'?score=1&private_feedback=1')->assertOk()
            ->assertSee('action="'.url($path.'/feedback').'"', false)
            ->assertSee('href="'.self::GOOGLE_REVIEW_URL.'"', false);

        $this->get($path.'?score=1&google_direct=1')->assertRedirect(self::GOOGLE_REVIEW_URL);

        $this->get('/review/guest?score=1')->assertOk()
            ->assertSee('href="'.self::GOOGLE_REVIEW_URL.'"', false)
            ->assertSee('href="'.url('/contact').'"', false);

        $invite = (new ReviewRequestMail($booking))->render();
        $this->assertStringContainsString('href="'.url($path).'"', $invite);
        $this->assertStringNotContainsString('?score=', $invite);
    }

    public function test_google_choice_is_available_after_reviews_and_private_feedback(): void
    {
        Http::preventStrayRequests();
        Setting::setVal('google_review_url', self::GOOGLE_REVIEW_URL);
        Setting::setVal('notification_review_admin_enabled', '0');

        foreach ([1, 5] as $rating) {
            $this->postJson('/review/guest', [
                'guest_name' => 'Alice Moran',
                'rating' => $rating,
                'review_text' => 'An honest account of our safari tour.',
            ])->assertOk()->assertJsonPath('google_review_url', self::GOOGLE_REVIEW_URL);
        }
        $this->assertDatabaseCount('reviews', 2);
        $this->assertDatabaseHas('reviews', ['source' => 'direct_ugc', 'rating' => 1, 'status' => 'pending']);

        $booking = $this->createBooking('REVIEW-FEEDBACK');
        $path = '/review/'.$booking->reference;
        $this->followingRedirects()->post($path.'/feedback', [
            'feedback' => 'The private pickup feedback was recorded.',
            'rating' => 2,
        ])->assertOk()
            ->assertSee('We have received your private feedback.')
            ->assertSee('href="'.self::GOOGLE_REVIEW_URL.'"', false);

        $this->assertStringContainsString('[GUEST FEEDBACK: The private pickup feedback was recorded.]', $booking->fresh()->special_requests);
        $this->assertDatabaseCount('reviews', 2);
    }

    private function createBooking(string $reference): Booking
    {
        return Booking::create([
            'reference' => $reference,
            'tour_name' => 'Evening Desert Safari',
            'tour_date' => now()->toDateString(),
            'status' => 'completed',
            'payment_status' => 'paid',
            'name' => 'Alice Moran',
            'email' => 'alice.moran@example.com',
            'phone' => '+971501234567',
            'adults' => 2,
            'children' => 0,
            'infants' => 0,
            'pickup_location' => 'Dubai Marina',
            'subtotal' => 300,
            'total' => 300,
        ]);
    }
}
