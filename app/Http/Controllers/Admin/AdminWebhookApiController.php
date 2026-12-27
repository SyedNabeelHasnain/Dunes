<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\B2bPartner;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\Governance\ConfigAuditService;
use App\Services\Platform\ApiKeyService;
use App\Services\Platform\OutboundWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class AdminWebhookApiController extends Controller
{
    public function __construct(
        protected ApiKeyService $apiKeys,
        protected OutboundWebhookService $webhooks,
        protected ConfigAuditService $audit,
    ) {}

    /**
     * GET /admin/platform/webhooks (admin.webhooks.index)
     */
    public function index(): View
    {
        $apiKeys = Schema::hasTable('api_keys')
            ? ApiKey::with('partner')->orderByDesc('id')->get()
            : collect();

        $endpoints = Schema::hasTable('webhook_endpoints')
            ? WebhookEndpoint::orderByDesc('id')->get()
            : collect();

        $deliveries = Schema::hasTable('webhook_deliveries')
            ? WebhookDelivery::with('endpoint')->orderByDesc('id')->limit(60)->get()
            : collect();

        $partners = Schema::hasTable('b2b_partners')
            ? B2bPartner::orderBy('name')->get(['id', 'name', 'company_name', 'code', 'status'])
            : collect();

        return view('admin.platform.webhooks', [
            'apiKeys' => $apiKeys,
            'endpoints' => $endpoints,
            'deliveries' => $deliveries,
            'partners' => $partners,
            'availableScopes' => ApiKeyService::AVAILABLE_SCOPES,
            'supportedEvents' => OutboundWebhookService::SUPPORTED_EVENTS,
        ]);
    }

    /**
     * POST /admin/platform/api-keys (admin.webhooks.api-keys.store)
     */
    public function storeApiKey(Request $request): RedirectResponse|JsonResponse
    {
        $rules = [
            'name' => ['required', 'string', 'max:140'],
            'scopes' => ['nullable', 'array'],
            'scopes.*' => ['string', Rule::in(ApiKeyService::AVAILABLE_SCOPES)],
            'partner_id' => ['nullable', 'integer'],
            'expires_at' => ['nullable', 'date'],
            'rate_limit_per_minute' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ];

        if (Schema::hasTable('b2b_partners')) {
            $rules['partner_id'][] = 'exists:b2b_partners,id';
        }

        $validated = $request->validate($rules);

        $issued = $this->apiKeys->issueKey(
            name: $validated['name'],
            scopes: ! empty($validated['scopes']) ? $validated['scopes'] : ['octo:read'],
            partnerId: ! empty($validated['partner_id']) ? (int) $validated['partner_id'] : null,
            createdBy: $request->user()?->id,
            expiresAt: $validated['expires_at'] ?? null,
            rateLimit: (int) ($validated['rate_limit_per_minute'] ?? 60),
        );

        /** @var ApiKey $model */
        $model = $issued['model'];

        $this->audit->log(
            section: 'platform_api',
            action: 'created',
            settingKey: 'scoped_key_metadata',
            newValue: [
                'id' => $model->id,
                'name' => $model->name,
                'key_prefix' => $model->key_prefix,
                'scopes' => $model->scopes,
                'partner_id' => $model->partner_id,
                'rate_limit_per_minute' => $model->rate_limit_per_minute,
            ],
            entityType: ApiKey::class,
            entityId: $model->id,
            summary: "Issued scoped API key '{$model->name}' ({$model->key_prefix}...)",
            actor: $request->user(),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'ok',
                'api_key' => $model,
                'plain_text_key' => $issued['plain_text_key'],
            ], 201);
        }

        return redirect()
            ->route('admin.webhooks.index')
            ->with('success', "Scoped API key '{$model->name}' issued. Copy the plaintext token now — it is never stored or displayed again.")
            ->with('issued_plain_api_key', $issued['plain_text_key'])
            ->with('issued_api_key_name', $model->name);
    }

    /**
     * DELETE /admin/platform/api-keys/{id} (admin.webhooks.api-keys.revoke)
     */
    public function revokeApiKey(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $apiKey = ApiKey::findOrFail($id);
        $this->apiKeys->revokeKey($apiKey);

        $this->audit->log(
            section: 'platform_api',
            action: 'revoked',
            settingKey: 'scoped_key_metadata',
            oldValue: ['is_active' => true],
            newValue: ['is_active' => false],
            entityType: ApiKey::class,
            entityId: $apiKey->id,
            summary: "Revoked API key '{$apiKey->name}' ({$apiKey->key_prefix}...)",
            actor: $request->user(),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'ok',
                'api_key' => $apiKey,
            ]);
        }

        return redirect()
            ->route('admin.webhooks.index')
            ->with('success', "API key '{$apiKey->name}' ({$apiKey->key_prefix}...) has been revoked.");
    }

    /**
     * POST /admin/platform/webhooks (admin.webhooks.endpoints.store)
     */
    public function storeEndpoint(Request $request): RedirectResponse|JsonResponse
    {
        $allowedEvents = array_merge(OutboundWebhookService::SUPPORTED_EVENTS, ['*']);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'target_url' => ['required', 'string', 'max:500'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['string', Rule::in($allowedEvents)],
            'signing_secret' => ['nullable', 'string', 'min:16', 'max:255'],
        ]);

        try {
            $created = $this->webhooks->createEndpoint(
                name: $validated['name'],
                targetUrl: $validated['target_url'],
                events: $validated['events'],
                createdBy: $request->user()?->id,
                rawSecret: $validated['signing_secret'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'errors' => [
                        'target_url' => [$e->getMessage()],
                    ],
                ], 422);
            }

            return back()
                ->withInput()
                ->withErrors(['target_url' => $e->getMessage()]);
        }

        /** @var WebhookEndpoint $endpoint */
        $endpoint = $created['endpoint'];

        $this->audit->log(
            section: 'platform_webhooks',
            action: 'created',
            settingKey: 'webhook_endpoint',
            newValue: [
                'id' => $endpoint->id,
                'name' => $endpoint->name,
                'target_url' => $endpoint->target_url,
                'events' => $endpoint->events,
                'is_active' => $endpoint->is_active,
            ],
            entityType: WebhookEndpoint::class,
            entityId: $endpoint->id,
            summary: "Registered outbound HMAC webhook endpoint '{$endpoint->name}' ({$endpoint->target_url})",
            actor: $request->user(),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'ok',
                'endpoint' => $endpoint,
                'plain_text_secret' => $created['plain_text_secret'],
            ], 201);
        }

        return redirect()
            ->route('admin.webhooks.index')
            ->with('success', "Webhook endpoint '{$endpoint->name}' registered. Copy the HMAC signing secret now.")
            ->with('issued_webhook_secret', $created['plain_text_secret'])
            ->with('issued_webhook_name', $endpoint->name);
    }

    /**
     * POST /admin/platform/webhooks/{id}/toggle (admin.webhooks.endpoints.toggle)
     */
    public function toggleEndpoint(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $endpoint = WebhookEndpoint::findOrFail($id);
        $previous = (bool) $endpoint->is_active;
        $endpoint->update(['is_active' => ! $previous]);

        $this->audit->log(
            section: 'platform_webhooks',
            action: 'toggled',
            settingKey: 'webhook_endpoint_active',
            oldValue: $previous,
            newValue: $endpoint->is_active,
            entityType: WebhookEndpoint::class,
            entityId: $endpoint->id,
            summary: sprintf(
                "%s webhook endpoint '%s'",
                $endpoint->is_active ? 'Enabled' : 'Paused',
                $endpoint->name
            ),
            actor: $request->user(),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'ok',
                'endpoint' => $endpoint,
            ]);
        }

        return back()->with(
            'success',
            sprintf("Webhook endpoint '%s' is now %s.", $endpoint->name, $endpoint->is_active ? 'active' : 'paused')
        );
    }

    /**
     * POST /admin/platform/webhooks/{id}/ping (admin.webhooks.endpoints.ping)
     */
    public function pingEndpoint(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $endpoint = WebhookEndpoint::findOrFail($id);
        $delivery = $this->webhooks->pingEndpoint($endpoint);

        $this->audit->log(
            section: 'platform_webhooks',
            action: 'pinged',
            settingKey: 'webhook_ping',
            newValue: [
                'delivery_id' => $delivery->id,
                'status' => $delivery->status,
                'response_status' => $delivery->response_status,
                'duration_ms' => $delivery->duration_ms,
            ],
            entityType: WebhookEndpoint::class,
            entityId: $endpoint->id,
            summary: "Sent test ping to webhook '{$endpoint->name}' ({$delivery->status})",
            actor: $request->user(),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'status' => $delivery->status,
                'delivery' => $delivery,
            ]);
        }

        if ($delivery->status === 'delivered') {
            return back()->with(
                'success',
                "Test ping delivered to '{$endpoint->name}' (HTTP {$delivery->response_status} · {$delivery->duration_ms}ms)."
            );
        }

        return back()->with(
            'error',
            "Test ping to '{$endpoint->name}' failed (HTTP ".($delivery->response_status ?? 'ERR').'). Inspect Recent Webhook Deliveries below.'
        );
    }

    /**
     * DELETE /admin/platform/webhooks/{id} (admin.webhooks.endpoints.destroy)
     */
    public function destroyEndpoint(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $endpoint = WebhookEndpoint::findOrFail($id);
        $name = $endpoint->name;
        $targetUrl = $endpoint->target_url;

        WebhookDelivery::where('webhook_endpoint_id', $endpoint->id)->delete();
        $endpoint->delete();

        $this->audit->log(
            section: 'platform_webhooks',
            action: 'deleted',
            settingKey: 'webhook_endpoint',
            oldValue: ['name' => $name, 'target_url' => $targetUrl],
            entityType: WebhookEndpoint::class,
            entityId: $id,
            summary: "Deleted webhook endpoint '{$name}' ({$targetUrl})",
            actor: $request->user(),
        );

        if ($request->expectsJson()) {
            return response()->json(['status' => 'ok']);
        }

        return redirect()
            ->route('admin.webhooks.index')
            ->with('success', "Webhook endpoint '{$name}' deleted.");
    }

    /**
     * POST /admin/platform/webhook-deliveries/{id}/replay (admin.webhooks.deliveries.replay)
     */
    public function replayDelivery(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $delivery = WebhookDelivery::with('endpoint')->findOrFail($id);

        try {
            $replayed = $this->webhooks->replayDelivery($delivery);
        } catch (InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'errors' => ['target_url' => [$e->getMessage()]],
                ], 422);
            }

            return back()->withErrors(['target_url' => $e->getMessage()]);
        }

        $this->audit->log(
            section: 'platform_webhooks',
            action: 'replayed',
            settingKey: 'webhook_delivery_replay',
            newValue: [
                'delivery_id' => $replayed->id,
                'event_name' => $replayed->event_name,
                'attempt' => $replayed->attempt,
                'status' => $replayed->status,
                'response_status' => $replayed->response_status,
            ],
            entityType: WebhookDelivery::class,
            entityId: $replayed->id,
            summary: "Replayed webhook delivery #{$replayed->id} ({$replayed->event_name} -> {$replayed->status})",
            actor: $request->user(),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'status' => $replayed->status,
                'delivery' => $replayed,
            ]);
        }

        if ($replayed->status === 'delivered') {
            return back()->with(
                'success',
                "Replayed delivery #{$replayed->id} ({$replayed->event_name}) — HTTP {$replayed->response_status} in {$replayed->duration_ms}ms."
            );
        }

        return back()->with(
            'error',
            "Replay attempt #{$replayed->attempt} for delivery #{$replayed->id} failed (HTTP ".($replayed->response_status ?? 'ERR').').'
        );
    }
}
