<?php

namespace App\Services\Analytics;

use App\Jobs\SendGa4MpEvent;
use App\Models\TrackingEventLog;
use App\Services\Security\SafeUrlValidator;
use App\Services\SettingsService;
use App\Services\SyntheticTesting\SyntheticVisitorSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Enterprise Server-Side GA4 Measurement Protocol & Server-Side GTM (sGTM) dispatch service.
 * Resolves the canonical CMS `google_ga4_id` (with legacy `google_analytics_id` fallback),
 * extracts `_ga` client_id & session_id, honors analytics consent, and dispatches asynchronously.
 */
class Ga4MeasurementProtocolService
{
    public function __construct(
        protected SettingsService $settingsService,
    ) {}

    public function resolveMeasurementId(): string
    {
        $primary = trim((string) $this->settingsService->get('google_ga4_id', ''));
        if (str_starts_with($primary, 'G-')) {
            return $primary;
        }

        $legacy = trim((string) $this->settingsService->get('google_analytics_id', ''));

        return str_starts_with($legacy, 'G-') ? $legacy : '';
    }

    public function isConfigured(): bool
    {
        $active = $this->settingsService->get('google_active', '1') !== '0';
        $measurementId = $this->resolveMeasurementId();
        $apiSecret = trim((string) $this->settingsService->get('ga4_measurement_protocol_secret', ''));

        return $active && $measurementId !== '' && $apiSecret !== '';
    }

    /**
     * Extract GA4 client_id from the browser `_ga` cookie (e.g. GA1.1.123456.1700000 -> 123456.1700000).
     */
    public static function extractClientId(?Request $request = null, ?string $fallbackSeed = null): string
    {
        $rawCookie = (string) ($request?->cookie('_ga') ?? '');
        if ($rawCookie !== '' && preg_match('/^GA\d+\.\d+\.([0-9]+\.[0-9]+)$/', trim($rawCookie), $m)) {
            return $m[1];
        }

        $seed = $fallbackSeed ?: ($request?->session()?->getId() ?: Str::uuid()->toString());
        $part1 = sprintf('%u', crc32($seed));
        $part2 = (string) time();

        return "{$part1}.{$part2}";
    }

    /**
     * Extract numeric GA4 session_id from `_ga_<STREAM>` cookie if present.
     */
    public static function extractSessionId(?Request $request, string $measurementId): ?string
    {
        if (! $request || ! str_starts_with($measurementId, 'G-')) {
            return null;
        }

        $streamKey = '_ga_'.substr($measurementId, 2);
        $raw = (string) ($request->cookie($streamKey) ?? '');
        if ($raw === '') {
            return null;
        }

        // GS1.1.<session_id>....
        if (preg_match('/^GS1\.\d+\.(\d+)\./', $raw, $m)) {
            return $m[1];
        }
        // GS2.1.s<session_id>$...
        if (preg_match('/s(\d{9,12})/', $raw, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * Determine whether current browser request permits analytics telemetry.
     */
    public function browserPermitsAnalytics(?Request $request = null): bool
    {
        $strict = $this->settingsService->get('privacy_strict_consent_gating', '1') !== '0';
        $cookie = $request?->cookie('ddt_consent_v1');

        if (is_string($cookie) && $cookie !== '') {
            $decoded = json_decode($cookie, true) ?: json_decode(urldecode($cookie), true);
            if (is_array($decoded)) {
                return ! empty($decoded['analytics']);
            }
        }

        return ! $strict;
    }

    /**
     * Queue a server-side GA4 Measurement Protocol event asynchronously (non-blocking).
     *
     * @param  array<string, mixed>  $params
     */
    public function dispatchEvent(string $eventName, array $params = [], ?string $eventId = null, ?bool $analyticsConsented = null): bool
    {
        try {
            if (SyntheticVisitorSession::shouldSuppressExternalSideEffects() || ! $this->isConfigured()) {
                return false;
            }

            $request = request();
            $consented = $analyticsConsented ?? $this->browserPermitsAnalytics($request);
            if (! $consented) {
                return false;
            }

            $measurementId = $this->resolveMeasurementId();
            $clientId = self::extractClientId($request, $eventId);
            $sessionId = self::extractSessionId($request, $measurementId);

            if ($sessionId !== null && ! isset($params['session_id'])) {
                $params['session_id'] = (int) $sessionId;
            }
            if (! isset($params['engagement_time_msec'])) {
                $params['engagement_time_msec'] = 100;
            }

            SendGa4MpEvent::dispatch($clientId, $eventName, $params, $eventId, true);

            return true;
        } catch (\Throwable $e) {
            Log::debug('GA4 MP queue dispatch skipped: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Dispatch a GA4 Measurement Protocol event synchronously (routes through sGTM endpoint when configured).
     *
     * @param  array<string, mixed>  $params
     * @return array{sent: bool, status: string, http_status?: int}
     */
    public function sendEvent(string $clientId, string $eventName, array $params = [], bool $analyticsConsented = true, ?string $eventId = null, bool $isTest = false): array
    {
        if (! $analyticsConsented) {
            return ['sent' => false, 'status' => 'consent_denied'];
        }

        $measurementId = $this->resolveMeasurementId();
        $apiSecret = trim((string) $this->settingsService->get('ga4_measurement_protocol_secret', ''));
        if ($measurementId === '' || $apiSecret === '') {
            return ['sent' => false, 'status' => 'not_configured'];
        }

        $sgtmBase = rtrim(trim((string) $this->settingsService->get('gtm_server_url', '')), '/');
        $endpointBase = ($sgtmBase !== '' && preg_match('#^https://#i', $sgtmBase))
            ? $sgtmBase.'/mp/collect'
            : 'https://www.google-analytics.com/mp/collect';

        $endpoint = $endpointBase.'?'.http_build_query([
            'measurement_id' => $measurementId,
            'api_secret' => $apiSecret,
        ]);

        $cleanName = (string) preg_replace('/[^a-zA-Z0-9_]/', '_', $eventName);
        if (! isset($params['engagement_time_msec'])) {
            $params['engagement_time_msec'] = 100;
        }

        $signals = ['client_id'];
        if (isset($params['session_id'])) {
            $signals[] = 'session_id';
        }
        if (isset($params['transaction_id'])) {
            $signals[] = 'transaction_id';
        }

        try {
            $safeClientId = preg_replace('/[^a-zA-Z0-9\.\-_]/', '', $clientId) ?: ('srv.'.time());
            $response = SafeUrlValidator::httpClient(5, 3)
                ->acceptJson()
                ->post($endpoint, [
                    'client_id' => $safeClientId,
                    'events' => [[
                        'name' => $cleanName,
                        'params' => $params,
                    ]],
                ]);

            $ok = $response->successful();
            TrackingEventLog::record(
                'ga4_mp',
                $cleanName,
                $eventId ?? (isset($params['transaction_id']) ? (string) $params['transaction_id'] : null),
                $ok ? ($isTest ? 'test_ok' : 'dispatched') : ($isTest ? 'test_failed' : 'failed'),
                $response->status(),
                $signals,
                $isTest,
                $ok ? "measurement_id={$measurementId}" : Str::limit((string) $response->body(), 300)
            );

            return [
                'sent' => $ok,
                'status' => $ok ? 'dispatched' : 'http_error',
                'http_status' => $response->status(),
            ];
        } catch (\Throwable $e) {
            Log::debug('Ga4MeasurementProtocolService dispatch skipped: '.$e->getMessage());
            TrackingEventLog::record('ga4_mp', $cleanName, $eventId, $isTest ? 'test_failed' : 'failed', null, $signals, $isTest, $e->getMessage());

            return ['sent' => false, 'status' => 'transport_error'];
        }
    }

    /**
     * Validate credentials and payload schema using Google's official GA4 MP /debug/mp/collect endpoint.
     *
     * @return array{success: bool, status: int|null, message: string, validation_messages: array<int, mixed>, event_id: string}
     */
    public function sendTestEvent(string $eventName = 'generate_lead'): array
    {
        $measurementId = $this->resolveMeasurementId();
        $apiSecret = trim((string) $this->settingsService->get('ga4_measurement_protocol_secret', ''));
        $eventId = 'TEST-GA4-'.strtoupper(Str::random(10));

        if ($measurementId === '') {
            return [
                'success' => false,
                'status' => null,
                'message' => 'GA4 Measurement ID (G-XXXXXXXXXX) is missing or invalid.',
                'validation_messages' => [],
                'event_id' => $eventId,
            ];
        }
        if ($apiSecret === '') {
            return [
                'success' => false,
                'status' => null,
                'message' => 'GA4 Measurement Protocol API Secret is not configured. Create one in GA4 → Admin → Data Streams → Measurement Protocol API secrets.',
                'validation_messages' => [],
                'event_id' => $eventId,
            ];
        }

        $safeEvent = in_array($eventName, ['generate_lead', 'begin_checkout', 'purchase', 'sign_up'], true) ? $eventName : 'generate_lead';
        $debugEndpoint = 'https://www.google-analytics.com/debug/mp/collect?'.http_build_query([
            'measurement_id' => $measurementId,
            'api_secret' => $apiSecret,
        ]);

        $params = [
            'currency' => 'AED',
            'value' => $safeEvent === 'purchase' ? 150.00 : 0.00,
            'engagement_time_msec' => 100,
            'debug_mode' => 1,
            'source' => 'ddt_cms_diagnostic',
        ];
        if ($safeEvent === 'purchase') {
            $params['transaction_id'] = $eventId;
            $params['items'] = [[
                'item_id' => 'TOUR-1',
                'item_name' => 'CMS Diagnostic Safari Test',
                'price' => 150.00,
                'quantity' => 1,
            ]];
        }

        try {
            $response = SafeUrlValidator::httpClient(6, 4)
                ->acceptJson()
                ->post($debugEndpoint, [
                    'client_id' => '1234567890.'.time(),
                    'events' => [[
                        'name' => $safeEvent,
                        'params' => $params,
                    ]],
                ]);

            $json = $response->json() ?? [];
            $validationMessages = is_array($json['validationMessages'] ?? null) ? $json['validationMessages'] : [];
            $ok = $response->successful() && empty($validationMessages);

            $summary = $ok
                ? "GA4 /debug/mp/collect verified ({$measurementId}, 0 validation errors)"
                : 'Validation issues: '.json_encode($validationMessages ?: $json);

            TrackingEventLog::record('ga4_mp', $safeEvent, $eventId, $ok ? 'test_ok' : 'test_failed', $response->status(), ['client_id', 'debug_mode'], true, $summary);

            return [
                'success' => $ok,
                'status' => $response->status(),
                'message' => $ok
                    ? "GA4 Measurement Protocol verified for {$measurementId} (HTTP {$response->status()}, 0 schema errors)."
                    : "GA4 Debug Endpoint returned warnings (HTTP {$response->status()}): {$summary}",
                'validation_messages' => $validationMessages,
                'event_id' => $eventId,
            ];
        } catch (\Throwable $e) {
            TrackingEventLog::record('ga4_mp', $safeEvent, $eventId, 'test_failed', null, ['client_id'], true, $e->getMessage());

            return [
                'success' => false,
                'status' => null,
                'message' => 'Network exception contacting google-analytics.com: '.$e->getMessage(),
                'validation_messages' => [],
                'event_id' => $eventId,
            ];
        }
    }

    /**
     * Build live Google Tag, GA4, Ads, GTM & Consent Mode v2 diagnostics for the Admin UI.
     *
     * @return array<string, mixed>
     */
    public function getDiagnostics(): array
    {
        $googleActive = $this->settingsService->get('google_active', '0') === '1';
        $ga4Id = $this->resolveMeasurementId();
        $gtmId = trim((string) $this->settingsService->get('google_gtm_id', ''));
        $adsId = normalize_google_ads_id($this->settingsService->get('google_ads_id', ''));
        $purchaseLabel = trim((string) $this->settingsService->get('google_conversion_label', ''));
        $whatsappLabel = trim((string) $this->settingsService->get('google_ads_label_whatsapp', ''));
        $mpSecret = trim((string) $this->settingsService->get('ga4_measurement_protocol_secret', ''));
        $sgtmUrl = trim((string) $this->settingsService->get('gtm_server_url', ''));

        return [
            'google_active' => $googleActive,
            'ga4_configured' => $ga4Id !== '',
            'ga4_id' => $ga4Id,
            'gtm_configured' => str_starts_with($gtmId, 'GTM-'),
            'gtm_id' => $gtmId,
            'ads_configured' => $adsId !== '',
            'ads_id' => $adsId,
            'purchase_label_configured' => $purchaseLabel !== '',
            'whatsapp_label_configured' => $whatsappLabel !== '',
            'mp_configured' => $this->isConfigured(),
            'mp_secret_present' => $mpSecret !== '',
            'sgtm_configured' => $sgtmUrl !== '' && preg_match('#^https://#i', $sgtmUrl) === 1,
            'consent_mode' => (string) ($this->settingsService->get('google_consent_mode', 'advanced') ?: 'advanced'),
            'tracking_mode' => (string) ($this->settingsService->get('google_tracking_mode', 'direct_gtag') ?: 'direct_gtag'),
            'enhanced_conversions' => $this->settingsService->get('google_enhanced_conversions_enabled', '1') !== '0',
        ];
    }
}
