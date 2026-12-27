<?php

namespace App\Services\Platform;

use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\Security\SafeUrlValidator;
use App\Services\SyntheticTesting\SyntheticVisitorSession;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;

class OutboundWebhookService
{
    public const SUPPORTED_EVENTS = [
        'booking.confirmed',
        'booking.cancelled',
        'booking.checked_in',
        'whatsapp.lead_created',
        'waiver.signed',
        'review.low_rating',
        'ops.morning_briefing',
        'webhook.ping',
    ];

    /**
     * Validate that a webhook target URL strictly uses HTTPS and passes SSRF public-host validation.
     *
     * @throws InvalidArgumentException
     */
    public function validateTargetUrl(string $url, ?bool $resolveDns = null): string
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            throw new InvalidArgumentException('Webhook target URL cannot be empty.');
        }

        $parts = parse_url($trimmed);
        if (! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            throw new InvalidArgumentException('Webhook target URL must strictly use HTTPS (https://).');
        }

        $shouldResolveDns = $resolveDns ?? (! app()->runningUnitTests());

        return SafeUrlValidator::assertSafeUrl($trimmed, $shouldResolveDns);
    }

    /**
     * Encrypt a webhook HMAC signing secret for at-rest storage.
     */
    public function encryptSecret(string $plainSecret): string
    {
        return Crypt::encryptString($plainSecret);
    }

    /**
     * Decrypt a stored webhook signing secret with graceful fallback for raw test/legacy secrets.
     */
    public function decryptSecret(?string $storedSecret): string
    {
        $value = (string) ($storedSecret ?? '');
        if ($value === '') {
            return '';
        }

        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return $value;
        }
    }

    /**
     * Register a validated outbound webhook endpoint with an encrypted signing secret.
     *
     * @param  array<int, string>  $events
     * @return array{endpoint: WebhookEndpoint, plain_text_secret: string}
     */
    public function createEndpoint(
        string $name,
        string $targetUrl,
        array $events,
        ?int $createdBy = null,
        ?string $rawSecret = null
    ): array {
        $safeUrl = $this->validateTargetUrl($targetUrl);

        $allowed = array_merge(self::SUPPORTED_EVENTS, ['*']);
        $cleanEvents = array_values(array_unique(array_filter(
            array_map(static fn ($e): string => trim((string) $e), $events),
            static fn (string $e): bool => in_array($e, $allowed, true)
        )));

        if ($cleanEvents === []) {
            throw new InvalidArgumentException('At least one supported webhook event must be selected.');
        }

        $plainSecret = ($rawSecret !== null && trim($rawSecret) !== '')
            ? trim($rawSecret)
            : ('whsec_'.Str::random(40));

        $endpoint = WebhookEndpoint::create([
            'name' => trim($name),
            'target_url' => $safeUrl,
            'signing_secret' => $this->encryptSecret($plainSecret),
            'events' => $cleanEvents,
            'is_active' => true,
            'failure_count' => 0,
            'created_by' => $createdBy,
        ]);

        return [
            'endpoint' => $endpoint,
            'plain_text_secret' => $plainSecret,
        ];
    }

    /**
     * Dispatch an event to all active WebhookEndpoints subscribing to $eventName.
     *
     * @param  array<string, mixed>  $data
     * @return int Number of successfully delivered webhook calls
     */
    public function dispatchEvent(string $eventName, array $data): int
    {
        if (! app()->runningUnitTests() && class_exists(SyntheticVisitorSession::class) && SyntheticVisitorSession::shouldSuppressExternalSideEffects()) {
            return 0;
        }

        $endpoints = WebhookEndpoint::where('is_active', true)->get();
        $deliveredCount = 0;

        foreach ($endpoints as $endpoint) {
            if (! $endpoint->subscribesTo($eventName)) {
                continue;
            }

            $payloadId = 'evt_'.Str::random(24);
            $envelope = [
                'id' => $payloadId,
                'event' => $eventName,
                'created_at' => now()->toIso8601String(),
                'data' => $data,
            ];

            $delivery = $this->transmitToEndpoint($endpoint, $eventName, $payloadId, $envelope);
            if ($delivery->status === 'delivered') {
                $deliveredCount++;
            }
        }

        return $deliveredCount;
    }

    /**
     * Send a direct test ping envelope to a specific endpoint regardless of its event filter.
     */
    public function pingEndpoint(WebhookEndpoint $endpoint): WebhookDelivery
    {
        $payloadId = 'evt_'.Str::random(24);
        $envelope = [
            'id' => $payloadId,
            'event' => 'webhook.ping',
            'created_at' => now()->toIso8601String(),
            'data' => [
                'endpoint_id' => $endpoint->id,
                'endpoint_name' => $endpoint->name,
                'organization' => 'Dunes Discovery Tourism LLC',
                'message' => 'Test HMAC-SHA256 webhook ping from Dunes Discovery CMS.',
            ],
        ];

        return $this->transmitToEndpoint($endpoint, 'webhook.ping', $payloadId, $envelope);
    }

    /**
     * Replay a previously recorded webhook delivery after re-validating SSRF rules.
     *
     * @throws InvalidArgumentException when the endpoint target_url violates HTTPS/SSRF policy
     */
    public function replayDelivery(WebhookDelivery $delivery): WebhookDelivery
    {
        /** @var WebhookEndpoint $endpoint */
        $endpoint = $delivery->endpoint ?: WebhookEndpoint::findOrFail($delivery->webhook_endpoint_id);

        $safeUrl = $this->validateTargetUrl($endpoint->target_url);

        $envelope = is_array($delivery->payload) ? $delivery->payload : [];
        $payloadId = (string) ($delivery->payload_id ?: ($envelope['id'] ?? ('evt_'.Str::random(24))));
        $eventName = (string) ($delivery->event_name ?: ($envelope['event'] ?? 'webhook.ping'));

        if (! isset($envelope['id'])) {
            $envelope['id'] = $payloadId;
        }
        if (! isset($envelope['event'])) {
            $envelope['event'] = $eventName;
        }

        $jsonBody = (string) json_encode($envelope, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $rawSecret = $this->decryptSecret($endpoint->signing_secret);
        $sig = hash_hmac('sha256', $jsonBody, $rawSecret);

        $started = microtime(true);
        $status = null;
        $responseBody = null;
        $delivered = false;

        try {
            $response = Http::timeout(8)
                ->withoutRedirecting()
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-Dunes-Event' => $eventName,
                    'X-Dunes-Delivery' => $payloadId,
                    'X-Dunes-Signature-256' => 'sha256='.$sig,
                    'User-Agent' => 'DunesDiscovery-Webhooks/1.0',
                ])
                ->withBody($jsonBody, 'application/json')
                ->post($safeUrl);

            $status = $response->status();
            $responseBody = Str::limit($response->body(), 2000, '');
            $delivered = $status >= 200 && $status < 300;
        } catch (\Throwable $e) {
            $responseBody = Str::limit('Transport error: '.$e->getMessage(), 2000, '');
            $delivered = false;
        }

        $durationMs = (int) max(0, round((microtime(true) - $started) * 1000));

        $delivery->update([
            'response_status' => $status,
            'response_body' => $responseBody,
            'duration_ms' => $durationMs,
            'attempt' => ((int) $delivery->attempt) + 1,
            'status' => $delivered ? 'delivered' : 'failed',
            'delivered_at' => $delivered ? now() : $delivery->delivered_at,
        ]);

        $endpoint->update([
            'last_triggered_at' => now(),
            'failure_count' => $delivered ? 0 : (((int) $endpoint->failure_count) + 1),
        ]);

        return $delivery->fresh() ?? $delivery;
    }

    /**
     * Execute signed HTTP POST transmission and persist WebhookDelivery log.
     *
     * @param  array<string, mixed>  $envelope
     */
    protected function transmitToEndpoint(
        WebhookEndpoint $endpoint,
        string $eventName,
        string $payloadId,
        array $envelope
    ): WebhookDelivery {
        $started = microtime(true);
        $status = null;
        $responseBody = null;
        $delivered = false;

        try {
            $safeUrl = $this->validateTargetUrl($endpoint->target_url);
            $jsonBody = (string) json_encode($envelope, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $rawSecret = $this->decryptSecret($endpoint->signing_secret);
            $sig = hash_hmac('sha256', $jsonBody, $rawSecret);

            $response = Http::timeout(8)
                ->withoutRedirecting()
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-Dunes-Event' => $eventName,
                    'X-Dunes-Delivery' => $payloadId,
                    'X-Dunes-Signature-256' => 'sha256='.$sig,
                    'User-Agent' => 'DunesDiscovery-Webhooks/1.0',
                ])
                ->withBody($jsonBody, 'application/json')
                ->post($safeUrl);

            $status = $response->status();
            $responseBody = Str::limit($response->body(), 2000, '');
            $delivered = $status >= 200 && $status < 300;
        } catch (\Throwable $e) {
            $responseBody = Str::limit('Delivery error: '.$e->getMessage(), 2000, '');
            $delivered = false;
        }

        $durationMs = (int) max(0, round((microtime(true) - $started) * 1000));

        $delivery = WebhookDelivery::create([
            'webhook_endpoint_id' => $endpoint->id,
            'event_name' => $eventName,
            'payload_id' => $payloadId,
            'payload' => $envelope,
            'response_status' => $status,
            'response_body' => $responseBody,
            'duration_ms' => $durationMs,
            'attempt' => 1,
            'status' => $delivered ? 'delivered' : 'failed',
            'delivered_at' => $delivered ? now() : null,
        ]);

        $endpoint->update([
            'last_triggered_at' => now(),
            'failure_count' => $delivered ? 0 : (((int) $endpoint->failure_count) + 1),
        ]);

        return $delivery;
    }
}
