<?php

namespace App\Services;

use App\Jobs\SendMetaCapiEvent;
use App\Models\BookingPayment;
use App\Models\PrivacyConsent;
use App\Models\Setting;
use App\Models\TrackingEventLog;
use App\Services\SyntheticTesting\SyntheticVisitorSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MetaCapiService
{
    public const DEFAULT_GRAPH_VERSION = 'v24.0';

    /**
     * Check if Meta browser + server CAPI integrations are active.
     */
    public function isActive(): bool
    {
        $settings = Setting::query()->whereIn('setting_key', ['meta_active', 'meta_capi_enabled'])
            ->pluck('setting_value', 'setting_key');

        return $settings->get('meta_active') === '1' && $settings->get('meta_capi_enabled') === '1';
    }

    /**
     * Resolve configured Meta Graph API version (defaults to v24.0).
     */
    public function resolveGraphVersion(): string
    {
        $raw = trim((string) app(SettingsService::class)->get('meta_graph_version', ''));
        if ($raw !== '' && preg_match('/^v\d+\.\d+$/', $raw)) {
            return $raw;
        }

        $cfg = trim((string) config('services.meta.graph_version', self::DEFAULT_GRAPH_VERSION));

        return preg_match('/^v\d+\.\d+$/', $cfg) ? $cfg : self::DEFAULT_GRAPH_VERSION;
    }

    /**
     * Dispatch Meta Conversions API Event to queue (strictly gated on verified marketing consent receipt).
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

    /**
     * Send a live diagnostic Test Event directly to Meta Graph CAPI and return full status details.
     *
     * @return array{success: bool, status: int|null, message: string, graph_version: string, event_id: string, events_received?: int, fbtrace_id?: string}
     */
    public function sendTestEvent(?string $overrideTestCode = null, string $eventName = 'PageView'): array
    {
        $settings = app(SettingsService::class);
        $pixelId = trim((string) $settings->get('meta_pixel_id', ''));
        $token = trim((string) ($settings->get('meta_access_token', '') ?: $settings->get('meta_capi_token', '')));
        $graphVersion = $this->resolveGraphVersion();
        $testCode = trim((string) ($overrideTestCode !== null && $overrideTestCode !== '' ? $overrideTestCode : $settings->get('meta_test_event_code', '')));
        $eventId = 'TEST-META-'.strtoupper(Str::random(10));

        if ($pixelId === '' || ! preg_match('/^\d{5,25}$/', $pixelId)) {
            return [
                'success' => false,
                'status' => null,
                'message' => 'Meta Pixel ID is missing or invalid (must be a numeric 15–16 digit Pixel ID).',
                'graph_version' => $graphVersion,
                'event_id' => $eventId,
            ];
        }

        if ($token === '') {
            return [
                'success' => false,
                'status' => null,
                'message' => 'Meta System Access Token (CAPI) is empty. Generate a token in Meta Events Manager → Settings → Conversions API.',
                'graph_version' => $graphVersion,
                'event_id' => $eventId,
            ];
        }

        $safeEvent = in_array($eventName, ['PageView', 'ViewContent', 'Lead', 'InitiateCheckout', 'Purchase'], true)
            ? $eventName
            : 'PageView';

        $request = request();
        $userData = [
            'em' => [hash('sha256', 'diagnostic-test@dunesdiscoverytourism.com')],
            'country' => [hash('sha256', 'ae')],
            'ct' => [hash('sha256', 'dubai')],
            'external_id' => [hash('sha256', 'ddt-admin-diagnostic')],
            'client_ip_address' => (string) ($request?->ip() ?: '127.0.0.1'),
            'client_user_agent' => (string) ($request?->userAgent() ?: 'DunesCMS-Diagnostic/1.0'),
        ];

        $eventPayload = [
            'event_name' => $safeEvent,
            'event_time' => now()->timestamp,
            'event_id' => $eventId,
            'action_source' => 'website',
            'event_source_url' => rtrim((string) config('app.url'), '/').'/',
            'user_data' => $userData,
            'custom_data' => [
                'currency' => 'AED',
                'value' => $safeEvent === 'Purchase' ? 150.00 : 0.00,
                'content_name' => 'CMS Live CAPI Diagnostic Test',
                'content_type' => 'product',
            ],
        ];

        $payload = [
            'data' => [$eventPayload],
            'access_token' => $token,
        ];
        if ($testCode !== '') {
            $payload['test_event_code'] = $testCode;
        }

        $endpoint = "https://graph.facebook.com/{$graphVersion}/{$pixelId}/events";
        $emqSignals = ['em', 'ct', 'country', 'external_id', 'client_ip_address', 'client_user_agent'];

        try {
            $response = Http::connectTimeout(5)->timeout(12)->post($endpoint, $payload);
            $json = $response->json() ?? [];
            $httpStatus = $response->status();

            if ($response->successful()) {
                $received = (int) ($json['events_received'] ?? 0);
                $trace = (string) ($json['fbtrace_id'] ?? '');
                $summary = "events_received={$received}".($trace !== '' ? " | fbtrace_id={$trace}" : '').($testCode !== '' ? " | test_code={$testCode}" : '');

                TrackingEventLog::record('meta_capi', $safeEvent, $eventId, 'test_ok', $httpStatus, $emqSignals, true, $summary);

                return [
                    'success' => true,
                    'status' => $httpStatus,
                    'message' => $testCode !== ''
                        ? "Meta Graph {$graphVersion} accepted test {$safeEvent} event ({$received} received). Check Meta Events Manager → Test Events tab for code {$testCode}."
                        : "Meta Graph {$graphVersion} accepted live test {$safeEvent} event ({$received} received). Tip: set a Test Event Code to isolate tests in Events Manager.",
                    'graph_version' => $graphVersion,
                    'event_id' => $eventId,
                    'events_received' => $received,
                    'fbtrace_id' => $trace,
                ];
            }

            $errMsg = (string) ($json['error']['message'] ?? $response->body() ?: 'Meta Graph API rejected request.');
            $errCode = $json['error']['code'] ?? null;
            $summary = ($errCode !== null ? "code={$errCode}: " : '').$errMsg;

            TrackingEventLog::record('meta_capi', $safeEvent, $eventId, 'test_failed', $httpStatus, $emqSignals, true, $summary);

            return [
                'success' => false,
                'status' => $httpStatus,
                'message' => "Meta Graph {$graphVersion} Error (HTTP {$httpStatus}): {$summary}",
                'graph_version' => $graphVersion,
                'event_id' => $eventId,
            ];
        } catch (\Throwable $e) {
            TrackingEventLog::record('meta_capi', $safeEvent, $eventId, 'test_failed', null, $emqSignals, true, $e->getMessage());

            return [
                'success' => false,
                'status' => null,
                'message' => 'Network exception contacting graph.facebook.com: '.$e->getMessage(),
                'graph_version' => $graphVersion,
                'event_id' => $eventId,
            ];
        }
    }

    /**
     * Build live Meta Pixel & CAPI health diagnostics for the Admin UI.
     *
     * @return array<string, mixed>
     */
    public function getDiagnostics(): array
    {
        $settings = app(SettingsService::class);
        $pixelId = trim((string) $settings->get('meta_pixel_id', ''));
        $token = trim((string) ($settings->get('meta_access_token', '') ?: $settings->get('meta_capi_token', '')));
        $metaActive = $settings->get('meta_active', '0') === '1';
        $capiEnabled = $settings->get('meta_capi_enabled', '0') === '1';
        $consentMode = (string) ($settings->get('meta_pixel_consent_mode', 'consent_aware') ?: 'consent_aware');
        $strictGating = $settings->get('privacy_strict_consent_gating', '1') !== '0';

        return [
            'pixel_active' => $metaActive,
            'pixel_id_valid' => $pixelId !== '' && preg_match('/^\d{5,25}$/', $pixelId) === 1,
            'pixel_id_present' => $pixelId !== '',
            'capi_enabled' => $capiEnabled,
            'token_configured' => $token !== '',
            'graph_version' => $this->resolveGraphVersion(),
            'consent_mode' => $consentMode,
            'strict_gating' => $strictGating,
            'advanced_matching' => $settings->get('meta_advanced_matching_enabled', '1') !== '0',
            'test_event_code_active' => trim((string) $settings->get('meta_test_event_code', '')) !== '',
            'ready_browser' => $metaActive && $pixelId !== '' && preg_match('/^\d{5,25}$/', $pixelId) === 1,
            'ready_capi' => $metaActive && $capiEnabled && $pixelId !== '' && $token !== '',
        ];
    }

    /**
     * Synthesize a compliant _fbc identifier from fbclid if the browser _fbc cookie wasn't set yet.
     */
    public static function resolveFbc(?string $cookieFbc, ?string $fbclid = null): ?string
    {
        $cleanCookie = trim((string) $cookieFbc);
        if ($cleanCookie !== '' && str_starts_with($cleanCookie, 'fb.')) {
            return $cleanCookie;
        }

        $cleanClickId = trim((string) $fbclid);
        if ($cleanClickId !== '' && preg_match('/^[A-Za-z0-9._\-]{8,255}$/', $cleanClickId)) {
            $tsMs = (int) round(microtime(true) * 1000);

            return "fb.1.{$tsMs}.{$cleanClickId}";
        }

        return null;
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

        $fbclid = ! empty($data['fbclid']) ? (string) $data['fbclid'] : ($browser?->input('fbclid') ?: $browser?->query('fbclid'));
        $cookies = [
            'fbp' => ! empty($data['fbp']) ? (string) $data['fbp'] : $browser?->cookie('_fbp'),
            'fbc' => self::resolveFbc(
                ! empty($data['fbc']) ? (string) $data['fbc'] : $browser?->cookie('_fbc'),
                is_string($fbclid) ? $fbclid : null
            ),
        ];

        $sourcePath = $browser?->path() ?? 'thankyou';
        $eventSourceUrl = rtrim((string) config('app.url'), '/').'/'.ltrim($sourcePath, '/');

        SendMetaCapiEvent::dispatch($eventName, $data, $clientIp, $userAgent, $cookies, $eventSourceUrl, $recordId);
    }
}
