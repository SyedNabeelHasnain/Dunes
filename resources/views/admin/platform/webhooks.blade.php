@extends('layouts.admin')

@section('page_title', 'Open API Keys, OCTO Connectivity & Outbound Webhooks')

@section('content')
<div class="space-y-6" x-data="{
    showKeyModal: false,
    showWebhookModal: false,
    copiedBanner: '',
    inspectPayload: null,
    copySecret(text, tag) {
        if (navigator.clipboard && text) {
            navigator.clipboard.writeText(text);
            this.copiedBanner = tag;
            setTimeout(() => { if (this.copiedBanner === tag) this.copiedBanner = ''; }, 2500);
        }
    }
}">
    @if(session('success'))
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-5 py-3.5 text-xs font-bold text-emerald-800 flex items-center gap-2">
            <i class="bi bi-check-circle-fill text-emerald-600 text-sm"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if(session('error'))
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-5 py-3.5 text-xs font-bold text-rose-800 flex items-center gap-2">
            <i class="bi bi-exclamation-triangle-fill text-rose-600 text-sm"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    @if($errors->any())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-5 py-3.5 text-xs text-rose-800 space-y-1">
            <div class="font-extrabold flex items-center gap-1.5">
                <i class="bi bi-shield-exclamation text-rose-600"></i>
                <span>Validation &amp; Security Policy Rejection</span>
            </div>
            <ul class="list-disc pl-5 space-y-0.5 font-medium">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- One-time Flash Banner: Newly Issued Plaintext API Key --}}
    @if(session('issued_plain_api_key'))
        <div class="rounded-2xl border-2 border-amber-400 bg-amber-50 p-5 shadow-sm space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2 text-amber-950 font-extrabold text-sm">
                    <i class="bi bi-key-fill text-amber-600 text-lg"></i>
                    <span>One-Time Scoped API Key Issued{{ session('issued_api_key_name') ? ': ' . session('issued_api_key_name') : '' }}</span>
                </div>
                <span class="px-2.5 py-0.5 rounded-full bg-amber-200/80 text-amber-950 text-[10px] font-black uppercase tracking-wider">Shown Once Only · SHA-256 Hashed at Rest</span>
            </div>
            <p class="text-xs text-amber-900">
                Copy and store this Bearer token in your partner vault now. For security, Dunes CMS stores only its irreversible SHA-256 hash and cannot display it again.
            </p>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                <code class="flex-1 rounded-xl bg-slate-950 text-emerald-300 px-4 py-3 font-mono text-xs select-all break-all border border-slate-800">{{ session('issued_plain_api_key') }}</code>
                <button type="button"
                        data-secret="{{ session('issued_plain_api_key') }}"
                        @click="copySecret($el.dataset.secret, 'apikey')"
                        class="px-4 py-3 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold shrink-0 inline-flex items-center justify-center gap-1.5 cursor-pointer">
                    <i class="bi" :class="copiedBanner === 'apikey' ? 'bi-check2 text-emerald-400' : 'bi-clipboard'"></i>
                    <span x-text="copiedBanner === 'apikey' ? 'Copied!' : 'Copy Bearer Key'"></span>
                </button>
            </div>
        </div>
    @endif

    {{-- One-time Flash Banner: Newly Issued Webhook Signing Secret --}}
    @if(session('issued_webhook_secret'))
        <div class="rounded-2xl border-2 border-sky-400 bg-sky-50 p-5 shadow-sm space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2 text-sky-950 font-extrabold text-sm">
                    <i class="bi bi-shield-lock-fill text-sky-600 text-lg"></i>
                    <span>One-Time HMAC-SHA256 Signing Secret{{ session('issued_webhook_name') ? ': ' . session('issued_webhook_name') : '' }}</span>
                </div>
                <span class="px-2.5 py-0.5 rounded-full bg-sky-200/80 text-sky-950 text-[10px] font-black uppercase tracking-wider">X-Dunes-Signature-256</span>
            </div>
            <p class="text-xs text-sky-900">
                Verify every incoming webhook payload by computing <code class="font-mono bg-white/80 px-1.5 py-0.5 rounded">sha256=&lt;HMAC-SHA256(raw_body, secret)&gt;</code> against the <code class="font-mono bg-white/80 px-1.5 py-0.5 rounded">X-Dunes-Signature-256</code> header.
            </p>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                <code class="flex-1 rounded-xl bg-slate-950 text-sky-300 px-4 py-3 font-mono text-xs select-all break-all border border-slate-800">{{ session('issued_webhook_secret') }}</code>
                <button type="button"
                        data-secret="{{ session('issued_webhook_secret') }}"
                        @click="copySecret($el.dataset.secret, 'whsec')"
                        class="px-4 py-3 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold shrink-0 inline-flex items-center justify-center gap-1.5 cursor-pointer">
                    <i class="bi" :class="copiedBanner === 'whsec' ? 'bi-check2 text-emerald-400' : 'bi-clipboard'"></i>
                    <span x-text="copiedBanner === 'whsec' ? 'Copied!' : 'Copy Secret'"></span>
                </button>
            </div>
        </div>
    @endif

    {{-- Top Header & Endpoint Discovery Bar --}}
    <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-xs flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="flex items-start gap-4">
            <div class="w-14 h-14 rounded-2xl bg-linear-to-br from-slate-900 to-primary text-white flex items-center justify-center text-2xl shadow-md shrink-0">
                <i class="bi bi-plug-fill"></i>
            </div>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl font-extrabold text-slate-900 tracking-tight">Open Platform APIs, OCTO v1 CRS &amp; HMAC Webhooks</h1>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                        OCTO v1 · MCP 2025-03-26 · SSRF Hardened
                    </span>
                </div>
                <p class="text-xs text-slate-500 mt-1">
                    Issue SHA-256 scoped Bearer credentials for B2B resellers, inspect Direct Booking MCP discovery (<code class="font-mono text-slate-700">{{ url('/api/v1/mcp') }}</code>), and manage outbound HTTPS webhook subscriptions.
                </p>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <button type="button" @click="showKeyModal = true" class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition cursor-pointer">
                <i class="bi bi-key-fill text-amber-400"></i> Issue Scoped API Key
            </button>
            <button type="button" @click="showWebhookModal = true" class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-primary hover:bg-primary-dark text-white text-xs font-bold transition shadow-xs cursor-pointer">
                <i class="bi bi-broadcast"></i> Add Webhook Endpoint
            </button>
        </div>
    </div>

    {{-- Protocol Reference Strip --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
        <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs space-y-1">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">OCTO v1 Reseller CRS Endpoint</div>
            <div class="font-mono font-bold text-slate-900 break-all">{{ url('/api/octo/v1') }}</div>
            <div class="text-[11px] text-slate-500">Scopes: <code class="bg-slate-100 px-1.5 py-0.5 rounded">octo:read</code>, <code class="bg-slate-100 px-1.5 py-0.5 rounded">octo:write</code></div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs space-y-1">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">AI Direct Booking MCP Server</div>
            <div class="font-mono font-bold text-slate-900 break-all">{{ url('/api/v1/mcp') }}</div>
            <div class="text-[11px] text-slate-500">JSON-RPC 2.0 · Zero-OTA-commission direct checkout links</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs space-y-1">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Outbound Webhook Security</div>
            <div class="font-bold text-slate-900">Strict HTTPS + SSRF Public-IP Guard</div>
            <div class="text-[11px] text-slate-500">Signed via <code class="bg-slate-100 px-1.5 py-0.5 rounded">X-Dunes-Signature-256</code></div>
        </div>
    </div>

    {{-- Section 1: Scoped API Keys --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-extrabold text-slate-900">Scoped Bearer API Keys</h2>
                <p class="text-xs text-slate-500 mt-0.5">Keys authenticate OCTO v1 partner integrations and attribute bookings automatically when linked to a B2B partner.</p>
            </div>
            <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 text-xs font-bold">
                {{ $apiKeys->where('is_active', true)->count() }} Active / {{ $apiKeys->count() }} Total
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-slate-100 bg-slate-50/70 text-slate-500 font-bold uppercase text-[10px] tracking-wider">
                        <th class="py-3 px-4">Key Name &amp; Prefix</th>
                        <th class="py-3 px-4">Scopes</th>
                        <th class="py-3 px-4">Linked B2B Partner</th>
                        <th class="py-3 px-4">Rate Limit</th>
                        <th class="py-3 px-4">Last Used / Expiry</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-end">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @forelse($apiKeys as $key)
                        <tr class="hover:bg-slate-50/60 transition">
                            <td class="py-3.5 px-4">
                                <div class="font-bold text-slate-900">{{ $key->name }}</div>
                                <code class="text-[11px] font-mono text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded">{{ $key->key_prefix }}••••••••</code>
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="flex flex-wrap gap-1">
                                    @foreach(($key->scopes ?? []) as $scope)
                                        <span class="px-2 py-0.5 rounded-md bg-slate-900 text-white font-mono text-[10px] font-bold">{{ $scope }}</span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="py-3.5 px-4">
                                @if($key->partner)
                                    <div class="font-bold text-slate-800">{{ $key->partner->name }}</div>
                                    <div class="text-[11px] text-slate-400 font-mono">{{ $key->partner->code }}</div>
                                @else
                                    <span class="text-slate-400">Direct / Unbound</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 font-mono">{{ $key->rate_limit_per_minute }}/min</td>
                            <td class="py-3.5 px-4 text-[11px]">
                                <div>Used: <span class="font-semibold text-slate-800">{{ $key->last_used_at ? $key->last_used_at->diffForHumans() : 'Never' }}</span></div>
                                <div class="text-slate-400">Expires: {{ $key->expires_at ? $key->expires_at->format('Y-m-d') : 'No expiry' }}</div>
                            </td>
                            <td class="py-3.5 px-4">
                                @if(!$key->is_active)
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-rose-100 text-rose-800 border border-rose-200">Revoked</span>
                                @elseif($key->expires_at && $key->expires_at->isPast())
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-amber-100 text-amber-800 border border-amber-200">Expired</span>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-emerald-100 text-emerald-800 border border-emerald-200">Active</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-end">
                                @if($key->is_active)
                                    <form action="{{ route('admin.webhooks.api-keys.revoke', $key->id) }}" method="POST" class="inline" onsubmit="return confirm('Revoke this API key immediately? Connected OCTO clients using it will receive 401 UNAUTHORIZED.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="px-3 py-1.5 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-bold cursor-pointer">
                                            Revoke Key
                                        </button>
                                    </form>
                                @else
                                    <span class="text-[11px] text-slate-400 italic">Inactive</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-10 text-center text-slate-400 font-semibold">
                                No scoped API keys issued yet. Click <strong>Issue Scoped API Key</strong> to onboard an OCTO reseller or integration.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Section 2: Outbound HMAC Webhook Endpoints --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-extrabold text-slate-900">Outbound HMAC Webhook Endpoints</h2>
                <p class="text-xs text-slate-500 mt-0.5">Real-time event push to external ERPs, CRMs, Slack/Teams relays, and partner notification receivers.</p>
            </div>
            <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 text-xs font-bold">
                {{ $endpoints->where('is_active', true)->count() }} Active Endpoints
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-slate-100 bg-slate-50/70 text-slate-500 font-bold uppercase text-[10px] tracking-wider">
                        <th class="py-3 px-4">Endpoint &amp; Target URL</th>
                        <th class="py-3 px-4">Subscribed Events</th>
                        <th class="py-3 px-4">Health &amp; Last Trigger</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-end">Controls</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @forelse($endpoints as $ep)
                        <tr class="hover:bg-slate-50/60 transition">
                            <td class="py-3.5 px-4 max-w-md">
                                <div class="font-bold text-slate-900">{{ $ep->name }}</div>
                                <div class="font-mono text-[11px] text-primary break-all mt-0.5">{{ $ep->target_url }}</div>
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="flex flex-wrap gap-1 max-w-xs">
                                    @foreach(($ep->events ?? []) as $ev)
                                        <span class="px-2 py-0.5 rounded-md bg-sky-50 text-sky-800 border border-sky-200 font-mono text-[10px] font-bold">{{ $ev }}</span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="py-3.5 px-4 text-[11px]">
                                <div>
                                    Failures:
                                    <span class="font-bold {{ $ep->failure_count > 0 ? 'text-rose-600' : 'text-emerald-600' }}">{{ $ep->failure_count }}</span>
                                </div>
                                <div class="text-slate-400">
                                    Last: {{ $ep->last_triggered_at ? $ep->last_triggered_at->diffForHumans() : 'Never triggered' }}
                                </div>
                            </td>
                            <td class="py-3.5 px-4">
                                @if($ep->is_active)
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-emerald-100 text-emerald-800 border border-emerald-200">Active</span>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-slate-100 text-slate-600 border border-slate-200">Paused</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-end whitespace-nowrap space-x-1">
                                <form action="{{ route('admin.webhooks.endpoints.ping', $ep->id) }}" method="POST" class="inline">
                                    @csrf
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg border border-sky-200 bg-sky-50 hover:bg-sky-100 text-sky-800 text-[11px] font-bold cursor-pointer" title="Send signed webhook.ping test event">
                                        <i class="bi bi-send"></i> Ping
                                    </button>
                                </form>
                                <form action="{{ route('admin.webhooks.endpoints.toggle', $ep->id) }}" method="POST" class="inline">
                                    @csrf
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-[11px] font-bold cursor-pointer">
                                        {{ $ep->is_active ? 'Pause' : 'Enable' }}
                                    </button>
                                </form>
                                <form action="{{ route('admin.webhooks.endpoints.destroy', $ep->id) }}" method="POST" class="inline" onsubmit="return confirm('Delete this webhook endpoint and its delivery logs?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-bold cursor-pointer">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-10 text-center text-slate-400 font-semibold">
                                No outbound webhook endpoints configured yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Section 3: Recent Webhook Deliveries --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-extrabold text-slate-900">Recent Webhook Deliveries &amp; Replay Console</h2>
                <p class="text-xs text-slate-500 mt-0.5">Inspect HTTP status codes, execution latency, response bodies, and one-click replay failed or test deliveries.</p>
            </div>
            <span class="text-xs font-bold text-slate-500">Latest {{ $deliveries->count() }} deliveries</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-slate-100 bg-slate-50/70 text-slate-500 font-bold uppercase text-[10px] tracking-wider">
                        <th class="py-3 px-4">Delivery / Event</th>
                        <th class="py-3 px-4">Endpoint</th>
                        <th class="py-3 px-4">Status &amp; HTTP Code</th>
                        <th class="py-3 px-4">Duration / Attempt</th>
                        <th class="py-3 px-4">Timestamp</th>
                        <th class="py-3 px-4 text-end">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @forelse($deliveries as $del)
                        <tr class="hover:bg-slate-50/60 transition">
                            <td class="py-3 px-4">
                                <div class="font-mono font-bold text-slate-900">{{ $del->event_name }}</div>
                                <div class="font-mono text-[10px] text-slate-400">{{ $del->payload_id }}</div>
                            </td>
                            <td class="py-3 px-4 max-w-xs">
                                <div class="font-semibold text-slate-800 truncate">{{ $del->endpoint?->name ?? 'Deleted Endpoint' }}</div>
                                <div class="font-mono text-[10px] text-slate-400 truncate">{{ $del->endpoint?->target_url }}</div>
                            </td>
                            <td class="py-3 px-4">
                                @if($del->status === 'delivered')
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase bg-emerald-100 text-emerald-800 border border-emerald-200">
                                        Delivered · HTTP {{ $del->response_status ?? 200 }}
                                    </span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase bg-rose-100 text-rose-800 border border-rose-200">
                                        Failed · {{ $del->response_status ? 'HTTP ' . $del->response_status : 'Transport Err' }}
                                    </span>
                                @endif
                                @if($del->response_body)
                                    <div class="text-[10px] font-mono text-slate-400 truncate max-w-[220px] mt-0.5">{{ Str::limit($del->response_body, 60) }}</div>
                                @endif
                            </td>
                            <td class="py-3 px-4 font-mono text-[11px]">
                                <div>{{ $del->duration_ms ?? 0 }} ms</div>
                                <div class="text-slate-400">Attempt #{{ $del->attempt }}</div>
                            </td>
                            <td class="py-3 px-4 text-[11px] text-slate-500">
                                {{ $del->created_at?->format('Y-m-d H:i:s') }}
                            </td>
                            <td class="py-3 px-4 text-end whitespace-nowrap space-x-1">
                                @php
                                    $inspectorData = [
                                        'id' => $del->id,
                                        'event_name' => $del->event_name,
                                        'payload_id' => $del->payload_id,
                                        'response_status' => $del->response_status,
                                        'response_body' => $del->response_body,
                                        'payload' => $del->payload,
                                    ];
                                @endphp
                                <button type="button"
                                        data-delivery="{{ json_encode($inspectorData) }}"
                                        @click="inspectPayload = JSON.parse($el.dataset.delivery)"
                                        class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-[11px] font-bold cursor-pointer">
                                    Inspect
                                </button>
                                @if($del->endpoint)
                                    <form action="{{ route('admin.webhooks.deliveries.replay', $del->id) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="px-2.5 py-1.5 rounded-lg border border-amber-200 bg-amber-50 hover:bg-amber-100 text-amber-900 text-[11px] font-bold cursor-pointer">
                                            <i class="bi bi-arrow-clockwise"></i> Replay
                                        </button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-10 text-center text-slate-400 font-semibold">
                                No webhook deliveries recorded yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Modal 1: Issue Scoped API Key --}}
    <div x-show="showKeyModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 backdrop-blur-xs p-4">
        <div @click.outside="showKeyModal = false" class="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-lg w-full p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <h3 class="text-base font-extrabold text-slate-900">Issue Scoped Bearer API Key</h3>
                <button type="button" @click="showKeyModal = false" class="text-slate-400 hover:text-slate-700"><i class="bi bi-x-lg"></i></button>
            </div>
            <form action="{{ route('admin.webhooks.api-keys.store') }}" method="POST" class="space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Integration / Reseller Key Name *</label>
                    <input type="text" name="name" required maxlength="140" placeholder="e.g. Atlantis Concierge Desk OCTO Production" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 font-medium">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1.5">Granted Scopes *</label>
                    <div class="grid grid-cols-2 gap-2 bg-slate-50 p-3 rounded-xl border border-slate-200">
                        @foreach($availableScopes as $scope)
                            <label class="flex items-center gap-2 font-mono text-[11px] text-slate-800 cursor-pointer">
                                <input type="checkbox" name="scopes[]" value="{{ $scope }}" @checked($scope === 'octo:read') class="rounded border-slate-300 text-primary">
                                <span>{{ $scope }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Bind to B2B Partner (Optional)</label>
                        <select name="partner_id" class="w-full rounded-xl border border-slate-200 px-3 py-2.5 bg-white">
                            <option value="">Unbound / Internal</option>
                            @foreach($partners as $partner)
                                <option value="{{ $partner->id }}">{{ $partner->name }} ({{ $partner->code }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Rate Limit (req / min)</label>
                        <input type="number" name="rate_limit_per_minute" value="120" min="1" max="10000" class="w-full rounded-xl border border-slate-200 px-3 py-2.5 font-mono">
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Expiration Date (Optional)</label>
                    <input type="date" name="expires_at" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="showKeyModal = false" class="px-4 py-2 rounded-xl border border-slate-200 font-bold text-slate-700">Cancel</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 text-white font-bold cursor-pointer">Issue API Key</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal 2: Register Outbound Webhook Endpoint --}}
    <div x-show="showWebhookModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 backdrop-blur-xs p-4">
        <div @click.outside="showWebhookModal = false" class="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-lg w-full p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <h3 class="text-base font-extrabold text-slate-900">Register Outbound HTTPS Webhook</h3>
                <button type="button" @click="showWebhookModal = false" class="text-slate-400 hover:text-slate-700"><i class="bi bi-x-lg"></i></button>
            </div>
            <form action="{{ route('admin.webhooks.endpoints.store') }}" method="POST" class="space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Endpoint Label *</label>
                    <input type="text" name="name" value="{{ old('name') }}" required maxlength="140" placeholder="e.g. ERP Booking Sync / Slack Ops Relay" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 font-medium">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Target HTTPS URL * <span class="text-[10px] text-slate-400 font-normal">(Private/loopback IPs blocked by SSRF guard)</span></label>
                    <input type="url" name="target_url" value="{{ old('target_url') }}" required maxlength="500" placeholder="https://hooks.partner-domain.com/dunes/events" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 font-mono">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1.5">Subscribed Topics *</label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 bg-slate-50 p-3 rounded-xl border border-slate-200 max-h-48 overflow-y-auto">
                        @foreach($supportedEvents as $ev)
                            <label class="flex items-center gap-2 font-mono text-[11px] text-slate-800 cursor-pointer">
                                <input type="checkbox" name="events[]" value="{{ $ev }}" @checked(in_array($ev, ['booking.confirmed', 'booking.cancelled'], true)) class="rounded border-slate-300 text-primary">
                                <span>{{ $ev }}</span>
                            </label>
                        @endforeach
                        <label class="flex items-center gap-2 font-mono text-[11px] text-amber-800 font-bold cursor-pointer">
                            <input type="checkbox" name="events[]" value="*" class="rounded border-slate-300 text-primary">
                            <span>* (All Events)</span>
                        </label>
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Custom Signing Secret (Optional — leave blank to auto-generate)</label>
                    <input type="text" name="signing_secret" minlength="16" maxlength="255" placeholder="Auto-generated 46-char whsec_... secret" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 font-mono">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="showWebhookModal = false" class="px-4 py-2 rounded-xl border border-slate-200 font-bold text-slate-700">Cancel</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-primary text-white font-bold cursor-pointer">Register Endpoint</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal 3: Delivery Payload & Response Inspector --}}
    <div x-show="inspectPayload !== null" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 backdrop-blur-xs p-4">
        <div @click.outside="inspectPayload = null" class="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-2xl w-full p-6 space-y-4 text-xs">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900" x-text="inspectPayload ? ('Delivery #' + inspectPayload.id + ' · ' + inspectPayload.event_name) : ''"></h3>
                    <div class="font-mono text-[11px] text-slate-400" x-text="inspectPayload ? inspectPayload.payload_id : ''"></div>
                </div>
                <button type="button" @click="inspectPayload = null" class="text-slate-400 hover:text-slate-700"><i class="bi bi-x-lg"></i></button>
            </div>
            <div>
                <div class="font-bold text-slate-700 mb-1">Signed JSON Envelope</div>
                <pre class="rounded-xl bg-slate-950 text-emerald-300 p-3.5 font-mono text-[11px] overflow-x-auto max-h-60" x-text="inspectPayload ? JSON.stringify(inspectPayload.payload, null, 2) : ''"></pre>
            </div>
            <div>
                <div class="font-bold text-slate-700 mb-1">Remote HTTP Response (<span x-text="inspectPayload && inspectPayload.response_status ? ('HTTP ' + inspectPayload.response_status) : 'No HTTP status'"></span>)</div>
                <pre class="rounded-xl bg-slate-100 text-slate-800 p-3 font-mono text-[11px] overflow-x-auto max-h-40 whitespace-pre-wrap" x-text="(inspectPayload && inspectPayload.response_body) ? inspectPayload.response_body : '(empty body)'"></pre>
            </div>
        </div>
    </div>
</div>
@endsection
