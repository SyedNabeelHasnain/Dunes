<?php

namespace App\Jobs;

use App\Models\PrivacyConsent;
use App\Models\TrackingEventLog;
use App\Services\MetaCapiService;
use App\Services\SettingsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SendMetaCapiEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    public int $maxExceptions = 3;

    public array $backoff = [15, 60, 180];

    protected $eventName;

    protected $data;

    protected $clientIp;

    protected $userAgent;

    protected $cookies;

    protected $eventSourceUrl;

    protected int $eventTime;

    protected ?int $marketingConsentRecordId = null;

    /**
     * Create a new job instance.
     */
    public function __construct(string $eventName, array $data, ?string $clientIp, ?string $userAgent, array $cookies, string $eventSourceUrl, ?int $marketingConsentRecordId = null)
    {
        $this->eventName = $eventName;
        $this->data = $data;
        $this->clientIp = $clientIp;
        $this->userAgent = $userAgent;
        $this->cookies = $cookies;
        $this->eventSourceUrl = $eventSourceUrl;
        $this->eventTime = now()->timestamp;
        $this->marketingConsentRecordId = $marketingConsentRecordId;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $capiService = app(MetaCapiService::class);
        if ($this->marketingConsentRecordId === null || $this->eventTime < now()->timestamp - 7 * 86400
            || ! $capiService->isActive()) {
            return;
        }

        $settings = app(SettingsService::class);
        $pixelId = trim((string) $settings->get('meta_pixel_id', ''));
        $token = trim((string) ($settings->get('meta_access_token', '') ?: $settings->get('meta_capi_token', '')));

        if (empty($pixelId) || empty($token)) {
            return;
        }

        $graphVersion = $capiService->resolveGraphVersion();
        $endpoint = "https://graph.facebook.com/{$graphVersion}/{$pixelId}/events";

        $userData = [];
        $emqSignals = [];

        // Browser & Click IDs (unhashed per Meta spec)
        if (! empty($this->cookies['fbp'])) {
            $userData['fbp'] = (string) $this->cookies['fbp'];
            $emqSignals[] = 'fbp';
        }
        if (! empty($this->cookies['fbc'])) {
            $userData['fbc'] = (string) $this->cookies['fbc'];
            $emqSignals[] = 'fbc';
        }

        // SHA-256 hashed Email (em)
        if (! empty($this->data['email'])) {
            $normalizedEmail = strtolower(trim((string) $this->data['email']));
            if ($normalizedEmail !== '') {
                $userData['em'] = [hash('sha256', $normalizedEmail)];
                $emqSignals[] = 'em';
            }
        }

        // SHA-256 hashed Phone (ph — digits only, E.164 stripped of symbols/leading zeros)
        if (! empty($this->data['phone'])) {
            $phoneDigits = ltrim((string) preg_replace('/[^0-9]/', '', (string) $this->data['phone']), '0');
            if ($phoneDigits !== '') {
                $userData['ph'] = [hash('sha256', $phoneDigits)];
                $emqSignals[] = 'ph';
            }
        }

        // SHA-256 hashed First Name (fn) & Last Name (ln)
        $firstName = trim((string) ($this->data['first_name'] ?? ''));
        $lastName = trim((string) ($this->data['last_name'] ?? ''));
        if ($firstName === '' && ! empty($this->data['name'])) {
            $nameParts = preg_split('/\s+/', trim((string) $this->data['name']), 2);
            $firstName = (string) ($nameParts[0] ?? '');
            if ($lastName === '' && isset($nameParts[1])) {
                $lastName = (string) $nameParts[1];
            }
        }
        $normFn = preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtolower($firstName, 'UTF-8'));
        if ($normFn !== '') {
            $userData['fn'] = [hash('sha256', $normFn)];
            $emqSignals[] = 'fn';
        }
        $normLn = preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtolower($lastName, 'UTF-8'));
        if ($normLn !== '') {
            $userData['ln'] = [hash('sha256', $normLn)];
            $emqSignals[] = 'ln';
        }

        // SHA-256 hashed City (ct)
        if (! empty($this->data['city'])) {
            $normCity = preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtolower(trim((string) $this->data['city']), 'UTF-8'));
            if ($normCity !== '') {
                $userData['ct'] = [hash('sha256', $normCity)];
                $emqSignals[] = 'ct';
            }
        }

        // SHA-256 hashed 2-letter ISO Country (country)
        if (! empty($this->data['country'])) {
            $normCountry = strtolower(trim((string) $this->data['country']));
            if (preg_match('/^[a-z]{2}$/', $normCountry)) {
                $userData['country'] = [hash('sha256', $normCountry)];
                $emqSignals[] = 'country';
            }
        }

        // SHA-256 hashed External ID (external_id) for cross-device stitching
        if (! empty($this->data['external_id'])) {
            $ext = trim((string) $this->data['external_id']);
            if ($ext !== '') {
                $userData['external_id'] = [hash('sha256', $ext)];
                $emqSignals[] = 'external_id';
            }
        }

        // IP and User Agent settings check (via cached SettingsService)
        $sendIpUaRaw = $settings->get('meta_send_ip_ua', '1');
        $sendIpUa = $sendIpUaRaw === null || $sendIpUaRaw === '' || $sendIpUaRaw === '1' || $sendIpUaRaw === 'true';

        if ($sendIpUa) {
            if (! empty($this->clientIp)) {
                $userData['client_ip_address'] = $this->clientIp;
                $emqSignals[] = 'client_ip_address';
            }
            if (! empty($this->userAgent)) {
                $userData['client_user_agent'] = $this->userAgent;
                $emqSignals[] = 'client_user_agent';
            }
        }

        // Custom parameters
        $customData = $this->data['custom_data'] ?? [];

        $eventPayload = [
            'event_name' => $this->eventName,
            'event_time' => $this->eventTime,
            'action_source' => 'website',
            'event_source_url' => $this->eventSourceUrl,
            'user_data' => $userData,
            'custom_data' => $customData,
        ];

        $eventId = ! empty($this->data['event_id']) ? (string) $this->data['event_id'] : null;
        if ($eventId !== null) {
            $eventPayload['event_id'] = $eventId;
        }

        $payload = [
            'data' => [$eventPayload],
            'access_token' => $token,
        ];

        // Test event code config
        $testCode = trim((string) $settings->get('meta_test_event_code', ''));
        if ($testCode !== '') {
            $payload['test_event_code'] = $testCode;
        }

        if (! PrivacyConsent::isCurrentMarketingDecision($this->marketingConsentRecordId)) {
            return;
        }

        try {
            $response = Http::connectTimeout(5)->timeout(12)->post($endpoint, $payload);

            if ($response->failed()) {
                $status = $response->status();
                $body = $response->json();
                $errSummary = is_array($body) ? (string) ($body['error']['message'] ?? json_encode($body)) : (string) $response->body();

                Log::error("Meta CAPI Error ({$this->eventName})", [
                    'status' => $status,
                    'body' => $body,
                ]);
                TrackingEventLog::record('meta_capi', (string) $this->eventName, $eventId, 'failed', $status, $emqSignals, $testCode !== '', $errSummary);

                if (($status === 429 || $status >= 500) && $this->job && $this->job->getConnectionName() !== 'sync') {
                    $delay = $this->backoff[max(0, $this->attempts() - 1)] ?? 180;
                    $this->release($delay);
                }
            } else {
                $json = $response->json() ?? [];
                $received = (int) ($json['events_received'] ?? 1);
                TrackingEventLog::record(
                    'meta_capi',
                    (string) $this->eventName,
                    $eventId,
                    'dispatched',
                    $response->status(),
                    $emqSignals,
                    $testCode !== '',
                    "events_received={$received} ({$graphVersion})"
                );
            }
        } catch (\Throwable $e) {
            Log::warning("Meta CAPI Exception ({$this->eventName}): ".$e->getMessage());
            TrackingEventLog::record('meta_capi', (string) $this->eventName, $eventId, 'failed', null, $emqSignals, $testCode !== '', $e->getMessage());

            if ($this->job && $this->job->getConnectionName() !== 'sync') {
                $delay = $this->backoff[max(0, $this->attempts() - 1)] ?? 180;
                $this->release($delay);
            }
        }
    }

    public function failed(?\Throwable $exception): void
    {
        Log::error("Meta CAPI Job Permanently Failed ({$this->eventName})", [
            'event_id' => $this->data['event_id'] ?? null,
            'error' => $exception?->getMessage(),
        ]);
        TrackingEventLog::record(
            'meta_capi',
            (string) $this->eventName,
            isset($this->data['event_id']) ? (string) $this->data['event_id'] : null,
            'failed',
            null,
            [],
            false,
            'Permanent failure: '.($exception?->getMessage() ?: 'Unknown error')
        );
    }
}
