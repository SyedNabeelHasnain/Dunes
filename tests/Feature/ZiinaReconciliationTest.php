<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Setting;
use App\Models\Tier;
use App\Models\Tour;
use App\Services\NotificationManagementService;
use App\Services\SettingsService;
use App\Services\ZiinaPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ZiinaReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'local-test-webhook-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.ziina.webhook_secret' => self::WEBHOOK_SECRET]);
    }

    public function test_a_ziina_webhook_retry_can_settle_once_after_verification_fails(): void
    {
        $booking = $this->booking('retry-intent');
        $payment = $this->payment($booking, 'retry-intent', 150);
        $intent = $this->completedIntent('retry-intent', 15000);
        $this->mock(ZiinaPaymentService::class)->shouldReceive('fetchPaymentIntent')->with('retry-intent')
            ->times(3)->andReturn(['error' => 'Temporary provider outage'], $intent, $intent);
        $this->mock(NotificationManagementService::class)->shouldReceive('notifyBookingConfirmed')->once();

        $this->webhook('retry-intent')->assertStatus(502);
        $this->webhook('retry-intent')->assertOk();
        $this->webhook('retry-intent')->assertOk();

        $this->assertSame('completed', $payment->fresh()->status);
        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->assertSame(150.0, $booking->fresh()->payment_amount);
    }

    public function test_a_full_booking_keeps_prior_installments_and_waits_for_the_remaining_amount(): void
    {
        $booking = $this->booking('second-intent', ['payment_amount' => 50, 'balance_due' => 100]);
        $this->payment($booking, 'first-intent', 50, 'completed');
        $secondPayment = $this->payment($booking, 'second-intent', 100);
        $gateway = $this->mock(ZiinaPaymentService::class);
        $gateway->shouldReceive('fetchPaymentIntent')->with('second-intent')->twice()
            ->andReturn($this->completedIntent('second-intent', 8000));
        $this->mock(NotificationManagementService::class)->shouldReceive('notifyBookingConfirmed')->once();

        $response = $this->get(route('booking.thankyou', ['ref' => $booking->reference]));
        $response->assertOk()->assertSee('Partial Payment Received')->assertDontSee('Payment Successful')
            ->assertDontSee('View Digital Boarding Pass')->assertDontSee("gtag('event', 'conversion'", false);
        $this->webhook('second-intent')->assertOk();

        $this->assertSame(80.0, $secondPayment->fresh()->amount);
        $this->assertSame(130.0, $booking->fresh()->payment_amount);
        $this->assertSame(20.0, $booking->fresh()->balance_due);
        $this->assertSame('pending', $booking->fresh()->status);
        $this->get(route('booking.voucher', ['reference' => $booking->reference]))->assertNotFound();
        $this->get(route('booking.voucher.pdf', ['reference' => $booking->reference]))->assertNotFound();

        $booking->update(['ziina_payment_intent_id' => 'final-intent']);
        $this->payment($booking, 'final-intent', 20);
        $gateway->shouldReceive('fetchPaymentIntent')->with('final-intent')->once()
            ->andReturn($this->completedIntent('final-intent', 2000));
        $this->webhook('final-intent')->assertOk();

        $this->assertSame(150.0, $booking->fresh()->payment_amount);
        $this->assertSame(0.0, $booking->fresh()->balance_due);
        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->get(route('booking.voucher', ['reference' => $booking->reference]))->assertOk();
    }

    public function test_ziina_canceled_status_is_terminal_and_a_refund_event_is_ignored(): void
    {
        $booking = $this->booking('canceled-intent');
        $payment = $this->payment($booking, 'canceled-intent', 150);
        $gateway = $this->mock(ZiinaPaymentService::class);
        $gateway->shouldReceive('fetchPaymentIntent')->with('canceled-intent')->once()
            ->andReturn(['id' => 'canceled-intent', 'status' => 'canceled']);
        $gateway->shouldReceive('fetchPaymentIntent')->with('refund-id')->never();

        $this->webhook('refund-id', 'refund.status.updated')->assertOk();
        $this->webhook('canceled-intent')->assertOk();

        $this->assertSame('cancelled', $payment->fresh()->status);
        $this->assertSame('cancelled', $booking->fresh()->status);
    }

    public function test_existing_manual_credit_is_retained_on_the_first_online_payment(): void
    {
        $booking = $this->booking('balance-intent', ['payment_amount' => 50, 'balance_due' => 100, 'status' => 'completed']);
        $this->payment($booking, 'balance-intent', 100);
        $this->mock(ZiinaPaymentService::class)->shouldReceive('fetchPaymentIntent')->with('balance-intent')->twice()
            ->andReturn($this->completedIntent('balance-intent', 10000));
        $this->mock(NotificationManagementService::class)->shouldReceive('notifyBookingConfirmed')->once();

        $this->webhook('balance-intent')->assertOk();
        $this->webhook('balance-intent')->assertOk();

        $this->assertSame(150.0, $booking->fresh()->payment_amount);
        $this->assertSame('paid', $booking->fresh()->payment_status);
        $this->assertSame('completed', $booking->fresh()->status);
    }

    public function test_a_legacy_deposit_without_a_payment_row_is_recorded_once(): void
    {
        $booking = $this->booking('deposit-intent', ['payment_method' => 'advance']);
        $this->mock(ZiinaPaymentService::class)->shouldReceive('fetchPaymentIntent')->with('deposit-intent')->twice()
            ->andReturn($this->completedIntent('deposit-intent', 3750));
        $this->mock(NotificationManagementService::class)->shouldReceive('notifyBookingConfirmed')
            ->withArgs(fn (Booking $confirmed, string $type) => $confirmed->is($booking) && $type === 'booking_advance')->once();

        $this->webhook('deposit-intent')->assertOk();
        $this->webhook('deposit-intent')->assertOk();

        $this->assertSame(1, $booking->payments()->count());
        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->assertSame('partial', $booking->fresh()->payment_status);
        $this->assertSame(37.5, $booking->fresh()->payment_amount);
        $this->assertSame(112.5, $booking->fresh()->balance_due);
    }

    public function test_payment_creation_rejects_amounts_below_ziinas_aed_minimum(): void
    {
        $payment = app(ZiinaPaymentService::class)->createPaymentIntent(1.99, 'AED', 'https://example.test/return', 'https://example.test/cancel');

        $this->assertSame(['error' => 'Minimum online payment amount is AED 2.00.'], $payment);
    }

    public function test_payment_creation_keeps_the_reference_and_includes_ziinas_callback_placeholder(): void
    {
        Setting::updateOrCreate(['setting_key' => 'ziina_access_token'], ['setting_value' => 'fake-gateway-token']);
        app(SettingsService::class)->clearCache();
        Http::fake(['https://api-v2.ziina.com/api/payment_intent' => Http::response(['id' => 'checkout-id'])]);

        app(ZiinaPaymentService::class)->createPaymentIntent(
            150,
            'AED',
            'https://example.test/thankyou?ref=DDT-REFERENCE',
            'https://example.test/payment-cancel?ref=DDT-REFERENCE'
        );

        Http::assertSent(fn (Request $request) => $request['success_url'] === 'https://example.test/thankyou?ref=DDT-REFERENCE&pi={PAYMENT_INTENT_ID}'
            && $request['cancel_url'] === 'https://example.test/payment-cancel?ref=DDT-REFERENCE&pi={PAYMENT_INTENT_ID}');
    }

    public function test_cancel_callback_never_cancels_a_current_booking_for_a_provider_error_or_an_older_intent(): void
    {
        $booking = $this->booking('current-intent');
        $current = $this->payment($booking, 'current-intent', 150);
        $older = $this->payment($booking, 'previous-intent', 150);
        $gateway = $this->mock(ZiinaPaymentService::class);
        $gateway->shouldReceive('fetchPaymentIntent')->with('current-intent')->once()->andReturn(['error' => 'Gateway temporarily offline']);
        $gateway->shouldReceive('fetchPaymentIntent')->with('previous-intent')->once()
            ->andReturn(['id' => 'previous-intent', 'status' => 'canceled']);

        $this->withSession(['active_booking_reference' => $booking->reference])->get(route('booking.cancel', ['ref' => $booking->reference]))->assertOk();
        $this->get(route('booking.cancel', ['ref' => $booking->reference, 'pi' => 'previous-intent']))->assertOk();

        $this->assertSame('pending', $booking->fresh()->status);
        $this->assertSame('pending', $current->fresh()->status);
        $this->assertSame('cancelled', $older->fresh()->status);
    }

    public function test_legacy_callback_uses_the_explicit_intent_before_the_newest_session_booking(): void
    {
        $booking = $this->booking('first-booking-intent');
        $this->payment($booking, 'first-booking-intent', 150);
        $newer = $this->booking('later-booking-intent', ['reference' => 'DDT-SECOND-TEST']);
        $this->mock(ZiinaPaymentService::class)->shouldReceive('fetchPaymentIntent')->with('first-booking-intent')->once()
            ->andReturn($this->completedIntent('first-booking-intent', 15000));
        $this->mock(NotificationManagementService::class)->shouldReceive('notifyBookingConfirmed')->once();

        $this->withSession(['active_booking_reference' => $newer->reference])
            ->get(route('booking.thankyou', ['pi' => 'first-booking-intent']))
            ->assertRedirect(route('booking.thankyou', ['ref' => $booking->reference]));

        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->assertSame('pending', $newer->fresh()->status);
    }

    public function test_recovery_displays_the_saved_quote_and_reuses_an_issued_payment_link_even_after_catalogue_changes(): void
    {
        $tour = Tour::create(['name' => 'Catalog Tour', 'slug' => 'catalog-tour', 'status' => 'active']);
        $tier = Tier::create(['name' => 'Catalog Tier', 'slug' => 'catalog-tier', 'status' => 'active']);
        $tour->tiers()->attach($tier->id, ['price' => 350]);
        $booking = $this->booking('issued-intent', [
            'tour_id' => $tour->id,
            'tier_id' => $tier->id,
            'ziina_redirect_url' => 'https://payments.example.test/issued-intent',
            'ziina_status' => 'requires_payment_instrument',
        ]);
        $this->payment($booking, 'issued-intent', 150, 'requires_payment_instrument');
        $route = route('booking.recover', ['reference' => $booking->reference]);

        $this->get($route)->assertOk()->assertViewHas('total', 150.0)->assertSee('Continue existing payment');
        $this->postJson($route, ['payment_method' => 'cash'])->assertOk()
            ->assertJsonPath('redirect_url', 'https://payments.example.test/issued-intent');

        $this->assertSame('full', $booking->fresh()->payment_method);
        $this->assertSame(150.0, $booking->fresh()->total);
        $this->assertSame(1, $booking->payments()->count());
    }

    public function test_unissued_draft_cannot_be_recovered_using_an_unverified_estimate(): void
    {
        $booking = $this->booking('unused-intent', ['ziina_payment_intent_id' => null, 'status' => 'draft']);
        $route = route('booking.recover', ['reference' => $booking->reference]);

        $this->get($route)->assertOk()->assertSee('Please reselect your tour')->assertDontSee($booking->email);
        $this->postJson($route, [
            'name' => 'Test Guest',
            'email' => 'guest@example.com',
            'phone' => '+971500000000',
            'location' => 'Dubai Hotel',
            'payment_method' => 'cash',
        ])->assertUnprocessable();

        $this->assertSame('draft', $booking->fresh()->status);
        $this->assertSame(150.0, $booking->fresh()->total);
    }

    private function booking(string $intentId, array $attributes = []): Booking
    {
        return Booking::create($attributes + [
            'reference' => 'DDT-ZIINA-TEST',
            'tour_name' => 'Test Tour',
            'tour_date' => now()->addDay()->toDateString(),
            'name' => 'Test Guest',
            'email' => 'guest@example.com',
            'phone' => '+971500000000',
            'subtotal' => 150,
            'total' => 150,
            'balance_due' => 150,
            'payment_method' => 'full',
            'ziina_payment_intent_id' => $intentId,
        ]);
    }

    private function payment(Booking $booking, string $intentId, int $amount, string $status = 'pending'): BookingPayment
    {
        return $booking->payments()->create([
            'payment_intent_id' => $intentId,
            'amount' => $amount,
            'status' => $status,
        ]);
    }

    private function completedIntent(string $intentId, int $fils): array
    {
        return ['id' => $intentId, 'status' => 'completed', 'amount' => $fils, 'currency_code' => 'AED'];
    }

    private function webhook(string $intentId, string $event = 'payment_intent.status.updated'): TestResponse
    {
        $body = json_encode(['event' => $event, 'data' => ['id' => $intentId]], JSON_THROW_ON_ERROR);

        return $this->call('POST', '/api/v1/ziina/webhook', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HMAC_SIGNATURE' => hash_hmac('sha256', $body, self::WEBHOOK_SECRET),
        ], content: $body);
    }
}
