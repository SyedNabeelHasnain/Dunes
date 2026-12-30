<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WhatsappBusinessAccount;
use App\Services\WhatsApp\WhatsappAutomationService;
use App\Support\SchemaCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Meta WhatsApp Cloud API Webhook Receiver (`GET` Challenge Handshake + `POST` HMAC-SHA256 Signed Events).
 *
 * Supports both per-account isolated webhook URLs (`/api/v1/webhooks/meta/whatsapp/{accountSlug}`)
 * and a unified multi-account URL (`/api/v1/webhooks/meta/whatsapp`) resolved via `phone_number_id`.
 */
class MetaWhatsappWebhookController extends Controller
{
    public function __construct(
        protected WhatsappAutomationService $automation,
    ) {}

    /**
     * Meta Webhook Challenge Handshake (`GET ?hub.mode=subscribe&hub.verify_token=...&hub.challenge=...`).
     */
    public function verify(Request $request, ?string $accountSlug = null): Response
    {
        if (! SchemaCache::hasTable('whatsapp_business_accounts')) {
            return response('Webhook unavailable.', 404);
        }

        // PHP converts dots in query parameter names (`hub.mode`) to underscores (`hub_mode`)
        $mode = (string) ($request->query('hub_mode') ?? $request->query('hub.mode') ?? '');
        $verifyToken = (string) ($request->query('hub_verify_token') ?? $request->query('hub.verify_token') ?? '');
        $challenge = (string) ($request->query('hub_challenge') ?? $request->query('hub.challenge') ?? '');

        if ($mode !== 'subscribe' || $verifyToken === '' || $challenge === '') {
            return response('Invalid webhook verification parameters.', 403);
        }

        $candidates = $accountSlug !== null && trim($accountSlug) !== ''
            ? WhatsappBusinessAccount::query()->where('slug', trim($accountSlug))->get()
            : WhatsappBusinessAccount::query()->where('is_active', true)->get();

        foreach ($candidates as $account) {
            $expected = $account->getWebhookVerifyToken();
            if ($expected !== null && hash_equals($expected, $verifyToken)) {
                $account->update([
                    'last_health_message' => 'Meta webhook challenge handshake verified successfully.',
                    'last_webhook_received_at' => now(),
                ]);

                return response($challenge, 200, [
                    'Content-Type' => 'text/plain; charset=UTF-8',
                    'Cache-Control' => 'no-store, no-cache',
                ]);
            }
        }

        return response('Forbidden: invalid verify token.', 403);
    }

    /**
     * Meta Webhook Event Ingestion (`POST`) with strict raw-body `X-Hub-Signature-256` HMAC-SHA256 validation.
     */
    public function receive(Request $request, ?string $accountSlug = null): Response
    {
        if (! SchemaCache::hasTable('whatsapp_business_accounts')) {
            return response('Webhook unavailable.', 404);
        }

        $rawBody = (string) $request->getContent();
        $signatureHeader = trim((string) $request->header('X-Hub-Signature-256', ''));

        if ($rawBody === '' || ! str_starts_with($signatureHeader, 'sha256=')) {
            Log::warning('Rejected Meta WhatsApp webhook: missing raw body or X-Hub-Signature-256 header.');

            return response('Forbidden: missing signature.', 403);
        }

        $providedHash = strtolower(substr($signatureHeader, 7));
        if (! preg_match('/\A[a-f0-9]{64}\z/', $providedHash)) {
            return response('Forbidden: malformed signature.', 403);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload) || ($payload['object'] ?? '') !== 'whatsapp_business_account') {
            return response('Ignored non-WhatsApp payload.', 200);
        }

        $account = $this->resolveWebhookAccount($accountSlug, $payload);
        if (! $account) {
            Log::warning('Meta WhatsApp webhook received for unknown account/phone_number_id.', [
                'slug' => $accountSlug,
            ]);

            return response('Account not found.', 404);
        }

        // Fail-closed HMAC-SHA256 signature verification using the account's encrypted Meta App Secret
        $appSecret = $account->getMetaAppSecret();
        if ($appSecret === null || $appSecret === '') {
            Log::warning('Rejected Meta WhatsApp webhook: Meta App Secret not configured on account.', [
                'account_id' => $account->id,
            ]);

            return response('Forbidden: Meta App Secret is not configured.', 403);
        }

        $expectedHash = hash_hmac('sha256', $rawBody, $appSecret);
        if (! hash_equals($expectedHash, $providedHash)) {
            Log::warning('Rejected Meta WhatsApp webhook: invalid X-Hub-Signature-256 HMAC.', [
                'account_id' => $account->id,
            ]);

            return response('Forbidden: invalid signature.', 403);
        }

        try {
            $this->automation->processInboundWebhookPayload($account, $payload);
        } catch (\Throwable $e) {
            Log::error('Meta WhatsApp webhook processing error: '.$e->getMessage(), [
                'account_id' => $account->id,
            ]);
        }

        return response('EVENT_RECEIVED', 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function resolveWebhookAccount(?string $accountSlug, array $payload): ?WhatsappBusinessAccount
    {
        if ($accountSlug !== null && trim($accountSlug) !== '') {
            return WhatsappBusinessAccount::query()->where('slug', trim($accountSlug))->first();
        }

        $phoneNumberId = (string) ($payload['entry'][0]['changes'][0]['value']['metadata']['phone_number_id'] ?? '');
        if ($phoneNumberId !== '') {
            $byPhone = WhatsappBusinessAccount::query()
                ->where('phone_number_id', $phoneNumberId)
                ->orderByDesc('is_active')
                ->first();
            if ($byPhone) {
                return $byPhone;
            }
        }

        $wabaId = (string) ($payload['entry'][0]['id'] ?? '');
        if ($wabaId !== '') {
            $byWaba = WhatsappBusinessAccount::query()
                ->where('waba_id', $wabaId)
                ->orderByDesc('is_active')
                ->first();
            if ($byWaba) {
                return $byWaba;
            }
        }

        return null;
    }
}
