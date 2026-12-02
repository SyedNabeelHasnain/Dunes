<?php

namespace App\Services\Analytics;

use App\Services\Security\SafeUrlValidator;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Log;

/**
 * Server-side GA4 Measurement Protocol & Server-Side GTM (sGTM) dispatch service.
 * Sends verified server-side booking/lead conversion events strictly when configured
 * and user consent is granted, without blocking checkout flows.
 */
class Ga4MeasurementProtocolService
{
    public function __construct(
        protected SettingsService $settingsService,
    ) {}

    public function isConfigured(): bool
    {
        $measurementId = trim((string) $this->settingsService->get('google_analytics_id', ''));
        $apiSecret = trim((string) $this->settingsService->get('ga4_measurement_protocol_secret', ''));

        return str_starts_with($measurementId, 'G-') && $apiSecret !== '';
    }

    /**
     * Dispatch a GA4 Measurement Protocol event (routes through sGTM endpoint when configured).
     *
     * @param  array<string, mixed>  $params
     * @return array{sent: bool, status: string, http_status?: int}
     */
    public function sendEvent(string $clientId, string $eventName, array $params = [], bool $analyticsConsented = true): array
    {
        if (! $analyticsConsented) {
            return ['sent' => false, 'status' => 'consent_denied'];
        }

        $measurementId = trim((string) $this->settingsService->get('google_analytics_id', ''));
        $apiSecret = trim((string) $this->settingsService->get('ga4_measurement_protocol_secret', ''));
        if (! str_starts_with($measurementId, 'G-') || $apiSecret === '') {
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

        try {
            $safeClientId = preg_replace('/[^a-zA-Z0-9\.\-_]/', '', $clientId) ?: ('srv.'.time());
            $response = SafeUrlValidator::httpClient(4, 2)
                ->acceptJson()
                ->post($endpoint, [
                    'client_id' => $safeClientId,
                    'events' => [[
                        'name' => preg_replace('/[^a-zA-Z0-9_]/', '_', $eventName),
                        'params' => $params,
                    ]],
                ]);

            return [
                'sent' => $response->successful(),
                'status' => $response->successful() ? 'dispatched' : 'http_error',
                'http_status' => $response->status(),
            ];
        } catch (\Throwable $e) {
            Log::debug('Ga4MeasurementProtocolService dispatch skipped: '.$e->getMessage());

            return ['sent' => false, 'status' => 'transport_error'];
        }
    }
}
