<?php

namespace App\Services;

use App\Jobs\SendMetaCapiEvent;
use App\Models\BookingPayment;
use App\Models\PrivacyConsent;
use App\Models\Setting;
use App\Services\SyntheticTesting\SyntheticVisitorSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MetaCapiService
{
    /**
     * Check if Meta integrations are active.
     */
    public function isActive(): bool
    {
        $settings = Setting::query()->whereIn('setting_key', ['meta_active', 'meta_capi_enabled'])
            ->pluck('setting_value', 'setting_key');

        return $settings->get('meta_active') === '1' && $settings->get('meta_capi_enabled') === '1';
    }

    /**
     * Dispatch Meta Conversions API Event to queue.
     */
    public function dispatchEvent(string $eventName, array $data = []): void
    {
        try {
            $request = request();
            $decision = $this->currentBrowserConsent($request);
            if ($decision) {
                $this->enqueue($eventName, $data, $decision->id, $request);
            }
        } catch (\Throwable $e) {
            Log::warning('Could not queue a Meta browser conversion', ['event' => $eventName, 'error' => $e::class]);
        }
    }

    public function capturePaymentConsent(BookingPayment $payment): void
    {
        try {
            $decision = $this->currentBrowserConsent(request());
            if ($decision) {
                $payment->marketing_consent_record_id = $decision->id;
                $payment->saveQuietly();
            }
        } catch (\Throwable $e) {
            Log::warning('Could not record Meta consent for a payment attempt', ['payment_id' => $payment->id, 'error' => $e::class]);
        }
    }

    public function dispatchPaymentPurchase(BookingPayment $payment, array $data): void
    {
        try {
            $recordId = $payment->marketing_consent_record_id;
            if (! $recordId || SyntheticVisitorSession::shouldSuppressExternalSideEffects() || ! $this->isActive()
                || ! PrivacyConsent::isCurrentMarketingDecision((int) $recordId)) {
                return;
            }

            $this->enqueue('Purchase', $data, (int) $recordId);
        } catch (\Throwable $e) {
            Log::warning('Could not queue a Meta payment conversion', ['payment_id' => $payment->id, 'error' => $e::class]);
        }
    }

    private function currentBrowserConsent(Request $request): ?PrivacyConsent
    {
        $receipt = $request->cookie(PrivacyConsent::MARKETING_RECEIPT_COOKIE);
        if (! is_string($receipt) || SyntheticVisitorSession::shouldSuppressExternalSideEffects() || ! $this->isActive()) {
            return null;
        }

        $decision = PrivacyConsent::latestReceiptDecision($receipt);

        return $decision?->permitsMarketing() ? $decision : null;
    }

    private function enqueue(string $eventName, array $data, int $recordId, ?Request $browser = null): void
    {
        $clientIp = ! empty($data['client_ip']) ? (string) $data['client_ip'] : $browser?->ip();
        $userAgent = ! empty($data['user_agent']) ? (string) $data['user_agent'] : $browser?->userAgent();

        $cookies = [
            'fbp' => $data['fbp'] ?? $browser?->cookie('_fbp'),
            'fbc' => $data['fbc'] ?? $browser?->cookie('_fbc'),
        ];

        $sourcePath = $browser?->path() ?? 'thankyou';
        $eventSourceUrl = rtrim((string) config('app.url'), '/').'/'.ltrim($sourcePath, '/');

        SendMetaCapiEvent::dispatch($eventName, $data, $clientIp, $userAgent, $cookies, $eventSourceUrl, $recordId);
    }
}
