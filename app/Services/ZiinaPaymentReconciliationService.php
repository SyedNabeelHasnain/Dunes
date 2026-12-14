<?php

namespace App\Services;

use App\Models\Backlink;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Coupon;
use App\Models\CouponUsage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ZiinaPaymentReconciliationService
{
    public function __construct(
        private readonly ZiinaPaymentService $ziina,
        private readonly MetaCapiService $metaCapi,
    ) {}

    public function record(string $intentId, array $intent, ?Booking $booking, ?BookingPayment $payment): bool
    {
        $status = $intent['status'] ?? null;
        if ($status === 'canceled') {
            $status = 'cancelled';
        }

        if (($intent['id'] ?? $intentId) !== $intentId || ! in_array($status, [
            'requires_payment_instrument', 'requires_user_action', 'pending', 'processing', 'completed', 'failed', 'cancelled',
        ], true)) {
            return false;
        }

        $amount = null;
        if ($status === 'completed') {
            $currency = $intent['currency_code'] ?? $intent['currency'] ?? null;
            $amount = filter_var($intent['amount'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($amount === false || ! is_string($currency) || strtoupper($currency) !== 'AED'
                || (isset($intent['test']) && (bool) $intent['test'] !== $this->ziina->isTestMode())) {
                Log::warning('Ziina returned an invalid completed payment', ['intent_id' => $intentId]);

                return false;
            }
        }

        $confirmedBooking = null;
        $confirmedPayment = null;
        $recorded = DB::transaction(function () use ($intentId, $status, $amount, $booking, $payment, &$confirmedBooking, &$confirmedPayment) {
            $confirmedBooking = null;
            $confirmedPayment = null;
            if (! $booking) {
                if (! $payment) {
                    return false;
                }

                $standalone = BookingPayment::whereKey($payment->id)->whereNull('booking_id')
                    ->where('payment_intent_id', $intentId)->lockForUpdate()->first();
                if (! $standalone) {
                    return false;
                }

                $this->updatePayment($standalone, $status, $amount);

                return true;
            }

            $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->first();
            if (! $lockedBooking) {
                return false;
            }

            $lockedPayment = $lockedBooking->payments()->where('payment_intent_id', $intentId)->lockForUpdate()->first();
            $isCurrentIntent = (string) $lockedBooking->ziina_payment_intent_id === $intentId;
            if (! $lockedPayment && ! $isCurrentIntent) {
                return false;
            }

            if ($status !== 'completed') {
                if ($lockedPayment) {
                    $this->updatePayment($lockedPayment, $status, null);
                }
                if ($isCurrentIntent && ! in_array($lockedPayment?->status, ['paid', 'completed'], true)
                    && ! in_array($lockedBooking->payment_status, ['paid', 'partial'], true)
                    && ! $lockedBooking->payments()->whereIn('status', ['paid', 'completed'])->exists()) {
                    $this->updateOutstandingBooking($lockedBooking, $status);
                }

                return true;
            }

            $payments = $lockedBooking->payments()->whereIn('status', ['paid', 'completed']);
            $previousLedger = $this->toFils($payments->sum('amount'));
            $wasSettled = in_array($lockedPayment?->status, ['paid', 'completed'], true)
                || (! $lockedPayment && $lockedBooking->ziina_status === 'completed');
            // Older bookings can include manually recorded money that is outside the Ziina ledger.
            $unitemizedAmount = max(0, $this->toFils($lockedBooking->payment_amount) - $previousLedger);
            if (! $lockedPayment && $wasSettled) {
                $unitemizedAmount = max(0, $unitemizedAmount - $amount);
            }

            if ($lockedPayment) {
                $this->updatePayment($lockedPayment, $status, $amount);
            } else {
                $lockedBooking->payments()->create([
                    'payment_intent_id' => $intentId,
                    'status' => 'completed',
                    'amount' => $amount / 100,
                    'currency' => 'AED',
                    'payment_url' => $lockedBooking->ziina_redirect_url,
                ]);
            }

            $totalPaid = $unitemizedAmount + $this->toFils($payments->sum('amount'));
            $balance = max(0, $this->toFils($lockedBooking->total) - $totalPaid);
            $wasConfirmed = in_array($lockedBooking->status, ['confirmed', 'completed'], true);
            $bookingStatus = $wasConfirmed ? $lockedBooking->status : (
                $lockedBooking->payment_method === 'full' && $balance > 0 ? 'pending' : 'confirmed'
            );
            $changes = [
                'status' => $bookingStatus,
                'payment_status' => $balance === 0 ? 'paid' : 'partial',
                'payment_amount' => $totalPaid / 100,
                'balance_due' => $balance / 100,
            ];
            if ($isCurrentIntent) {
                $changes['ziina_status'] = 'completed';
            }
            $lockedBooking->fill($changes);
            if ($lockedBooking->isDirty()) {
                $lockedBooking->save();
            }

            if (! $wasConfirmed && $bookingStatus === 'confirmed') {
                $this->recordBookingAttribution($lockedBooking);
            }
            if (! $wasSettled && in_array($bookingStatus, ['confirmed', 'completed'], true)) {
                $confirmedBooking = $lockedBooking;
                $confirmedPayment = $lockedPayment;
            }

            return true;
        }, 3);

        if ($confirmedBooking) {
            $this->notifyConfirmation($confirmedBooking, $confirmedPayment);
        }

        return $recorded;
    }

    private function updatePayment(BookingPayment $payment, string $status, ?int $amount): void
    {
        if ($amount !== null) {
            $payment->fill(['status' => 'completed', 'amount' => $amount / 100]);
        } elseif (! in_array($payment->status, ['completed', 'paid', 'failed', 'cancelled'], true)) {
            $payment->status = $status;
        }

        if ($payment->isDirty()) {
            $payment->save();
        }
    }

    private function updateOutstandingBooking(Booking $booking, string $status): void
    {
        if (in_array($status, ['failed', 'cancelled'], true) && ! in_array($booking->status, ['confirmed', 'completed'], true)) {
            $usage = CouponUsage::where('booking_id', $booking->id)->lockForUpdate()->first();
            if ($usage) {
                Coupon::whereKey($usage->coupon_id)->where('used_count', '>', 0)->decrement('used_count');
                $usage->delete();
            }
            $booking->fill(['status' => 'cancelled', 'payment_status' => $status, 'ziina_status' => $status]);
        } elseif (! in_array($booking->ziina_status, ['completed', 'failed', 'cancelled'], true)) {
            $booking->ziina_status = $status;
        }

        if ($booking->isDirty()) {
            $booking->save();
        }
    }

    private function recordBookingAttribution(Booking $booking): void
    {
        if ($booking->coupon_id && (float) $booking->discount_amount > 0) {
            $usage = CouponUsage::firstOrCreate(['booking_id' => $booking->id], [
                'coupon_id' => $booking->coupon_id,
                'booking_reference' => $booking->reference,
                'customer_name' => $booking->name,
                'customer_email' => strtolower($booking->email),
                'customer_phone' => $booking->phone,
                'discount_amount' => $booking->discount_amount,
                'order_subtotal' => $booking->original_total,
                'order_final_total' => $booking->total,
                'used_at' => now(),
            ]);
            if ($usage->wasRecentlyCreated) {
                Coupon::whereKey($booking->coupon_id)->increment('used_count');
            }
        }

        if ($booking->backlink_id) {
            Backlink::whereKey($booking->backlink_id)->incrementEach([
                'bookings_count' => 1,
                'revenue_generated_aed' => max(0, (float) $booking->total),
            ]);
        }
    }

    private function notifyConfirmation(Booking $booking, ?BookingPayment $payment): void
    {
        try {
            $type = $booking->payment_status === 'partial' ? 'booking_advance' : 'booking_full';
            app(NotificationManagementService::class)->notifyBookingConfirmed($booking, $type);
        } catch (\Throwable $e) {
            Log::error('Failed to notify a confirmed Ziina booking', ['booking_id' => $booking->id, 'exception' => $e]);
        }

        if ($payment) {
            $eventId = 'BOOK-'.$booking->reference;
            $this->metaCapi->dispatchPaymentPurchase($payment, [
                'event_id' => $eventId,
                'email' => $booking->email,
                'phone' => $booking->phone,
                'name' => $booking->name,
                'city' => 'Dubai',
                'country' => 'ae',
                'external_id' => $eventId,
                'fbclid' => $booking->fbclid,
                'client_ip' => $booking->ip_address,
                'user_agent' => $booking->user_agent,
                'custom_data' => [
                    'value' => (float) $booking->total,
                    'currency' => 'AED',
                    'content_name' => (string) $booking->tour_name,
                    'content_ids' => ['TOUR-'.$booking->tour_id],
                    'content_type' => 'product',
                    'contents' => [['id' => 'TOUR-'.$booking->tour_id, 'quantity' => max(1, (int) ($booking->adults + $booking->children)), 'item_price' => (float) $booking->total]],
                    'num_items' => max(1, (int) ($booking->adults + $booking->children)),
                    'coupon' => $booking->coupon_code,
                    'discount_amount' => (float) $booking->discount_amount,
                ],
            ]);

            $analyticsConsented = $payment->marketing_consent_record_id
                ? \App\Models\PrivacyConsent::isCurrentMarketingDecision((int) $payment->marketing_consent_record_id)
                : false;

            app(\App\Services\Analytics\Ga4MeasurementProtocolService::class)->dispatchEvent('purchase', [
                'transaction_id' => $booking->reference,
                'value' => (float) $booking->total,
                'currency' => 'AED',
                'coupon' => (string) ($booking->coupon_code ?? ''),
                'payment_type' => (string) ($booking->payment_method ?: 'online'),
                'items' => [[
                    'item_id' => 'TOUR-'.$booking->tour_id,
                    'item_name' => (string) $booking->tour_name,
                    'item_category' => 'Tours',
                    'price' => (float) $booking->total,
                    'quantity' => 1,
                ]],
            ], $eventId, $analyticsConsented);
        }
    }

    private function toFils(float $amount): int
    {
        return (int) round($amount * 100);
    }
}
