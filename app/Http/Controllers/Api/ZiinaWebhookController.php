<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Services\SettingsService;
use App\Services\ZiinaPaymentReconciliationService;
use App\Services\ZiinaPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ZiinaWebhookController extends Controller
{
    public function __construct(
        private readonly ZiinaPaymentService $ziina,
        private readonly SettingsService $settings,
        private readonly ZiinaPaymentReconciliationService $reconciliation,
    ) {}

    public function handleWebhook(Request $request): JsonResponse
    {
        $rawPayload = $request->getContent();
        $secret = $this->settings->get('ziina_webhook_secret', '') ?: config('services.ziina.webhook_secret', '');
        $signature = $request->header('X-Hmac-Signature') ?: $request->header('X-Ziina-Signature') ?: $request->header('Ziina-Signature');

        if (empty($secret)) {
            Log::error('Ziina webhook secret is not configured.');

            return response()->json(['error' => 'Webhook secret not configured'], 401);
        }

        if (! is_string($signature) || ! hash_equals(hash_hmac('sha256', $rawPayload, $secret), $signature)) {
            Log::warning('Ziina webhook signature is missing or invalid.', ['ip' => $request->ip()]);

            return response()->json(['error' => 'Invalid signature'], 401);
        }

        $payload = json_decode($rawPayload, true);
        if (! is_array($payload)) {
            return response()->json(['error' => 'Invalid webhook payload'], 400);
        }
        if (! in_array($payload['event'] ?? null, ['payment_intent.status.updated', 'payment_intent.status_updated'], true)) {
            return response()->json(['success' => true, 'message' => 'Webhook event ignored']);
        }

        $data = $payload['data'] ?? $payload;
        $intentId = $data['id'] ?? $data['payment_intent_id'] ?? $payload['id'] ?? null;
        if (! is_string($intentId) || $intentId === '') {
            return response()->json(['error' => 'Missing payment intent ID'], 400);
        }

        $intent = $this->ziina->fetchPaymentIntent($intentId);
        if (isset($intent['error'])) {
            Log::error('Ziina webhook could not verify the payment intent.', ['intent_id' => $intentId]);

            return response()->json(['error' => 'Could not verify intent status with Ziina'], 502);
        }

        $payment = BookingPayment::where('payment_intent_id', $intentId)->first();
        $booking = $payment?->booking ?? Booking::where('ziina_payment_intent_id', $intentId)->first();
        if (! $booking && ! $payment) {
            return response()->json(['success' => true, 'message' => 'Unrecognized payment intent acknowledged']);
        }

        if (! $this->reconciliation->record($intentId, $intent, $booking, $payment)) {
            return response()->json(['error' => 'Payment intent could not be reconciled'], 422);
        }

        return response()->json(['success' => true, 'reference' => $booking?->reference]);
    }
}
