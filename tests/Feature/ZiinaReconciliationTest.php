<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Services\NotificationManagementService;
use App\Services\ZiinaPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $booking->update(['ziina_payment_intent_id' => 'final-intent']);
        $this->payment($booking, 'final-intent', 20);
        $gateway->shouldReceive('fetchPaymentIntent')->with('final-intent')->once()
            ->andReturn($this->completedIntent('final-intent', 2000));
        $this->webhook('final-intent')->assertOk();

        $this->assertSame(150.0, $booking->fresh()->payment_amount);
        $this->assertSame(0.0, $booking->fresh()->balance_due);
        $this->assertSame('confirmed', $booking->fresh()->status);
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
