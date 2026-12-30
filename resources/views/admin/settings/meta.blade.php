@extends('layouts.admin')

@section('page_title', 'Meta Conversion Suite & CAPI Diagnostics')

@section('content')
@php
    $diag = $metaDiagnostics ?? [];
    $browserReady = (bool) ($diag['ready_browser'] ?? false);
    $capiReady = (bool) ($diag['ready_capi'] ?? false);
    $consentMode = $settings['meta_pixel_consent_mode'] ?? ($diag['consent_mode'] ?? 'consent_aware');
    $graphVersion = $settings['meta_graph_version'] ?? ($diag['graph_version'] ?? 'v25.0');
@endphp

<!-- Meta WhatsApp Business Cloud API Quick Bridge Banner -->
@if(\Illuminate\Support\Facades\Route::has('admin.whatsapp-cloud.index'))
<div class="rounded-2xl border border-emerald-200 bg-gradient-to-r from-emerald-50 via-teal-50/70 to-white px-5 py-4 mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-2xs">
    <div class="flex items-start gap-3">
        <div class="w-10 h-10 rounded-xl bg-emerald-600 text-white flex items-center justify-center text-lg shrink-0 shadow-xs">
            <i class="bi bi-whatsapp"></i>
        </div>
        <div>
            <div class="flex items-center gap-2 flex-wrap">
                <span class="text-xs font-black text-slate-900">Meta WhatsApp Business Cloud API (Graph v25.0) &amp; Auto-Responder Hub</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-100 text-emerald-800 border border-emerald-200">Universal Multi-Company CRUD</span>
            </div>
            <p class="text-[11px] text-slate-600 mt-0.5">Connect your Meta Business WABA, Phone Number ID &amp; Permanent System User Token to run 24/7 inbound auto-responders, two-way live inbox, PDF ticket delivery, and automated lifecycle alerts.</p>
        </div>
    </div>
    <a href="{{ route('admin.whatsapp-cloud.index') }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2.5 text-xs font-bold text-white shadow-xs transition shrink-0">
        <i class="bi bi-chat-dots-fill"></i> Open WhatsApp Cloud Hub
    </a>
</div>
@endif

<!-- Live Pixel & CAPI Health Banner -->
<div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
    <div class="rounded-2xl border {{ $browserReady ? 'border-emerald-200 bg-emerald-50/60' : 'border-amber-200 bg-amber-50/70' }} p-4">
        <div class="flex items-center justify-between mb-1">
            <span class="text-[11px] font-black uppercase tracking-wider {{ $browserReady ? 'text-emerald-700' : 'text-amber-700' }}">Browser Pixel</span>
            <span class="w-2.5 h-2.5 rounded-full {{ $browserReady ? 'bg-emerald-500' : 'bg-amber-500' }}"></span>
        </div>
        <div class="text-sm font-extrabold text-slate-900">{{ $browserReady ? 'Active & Armed' : 'Not Active / Incomplete' }}</div>
        <div class="text-[11px] text-slate-600 mt-1">
            {{ $browserReady ? 'Pixel ID ' . ($settings['meta_pixel_id'] ?? '') . ' loads via DunesTracker.' : 'Enable Browser Pixel toggle & save your numeric Pixel ID.' }}
        </div>
    </div>

    <div class="rounded-2xl border {{ $capiReady ? 'border-emerald-200 bg-emerald-50/60' : 'border-slate-200 bg-white' }} p-4">
        <div class="flex items-center justify-between mb-1">
            <span class="text-[11px] font-black uppercase tracking-wider {{ $capiReady ? 'text-emerald-700' : 'text-slate-500' }}">Server-Side CAPI</span>
            <span class="w-2.5 h-2.5 rounded-full {{ $capiReady ? 'bg-emerald-500' : 'bg-slate-300' }}"></span>
        </div>
        <div class="text-sm font-extrabold text-slate-900">{{ $capiReady ? 'Connected (' . $graphVersion . ')' : 'Waiting for Token' }}</div>
        <div class="text-[11px] text-slate-600 mt-1">
            {{ $capiReady ? '1:1 deduplicated with browser eventID.' : 'Add System Access Token & enable CAPI switch below.' }}
        </div>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white p-4">
        <div class="flex items-center justify-between mb-1">
            <span class="text-[11px] font-black uppercase tracking-wider text-blue-700">Consent Mode</span>
            <i class="bi bi-shield-check text-blue-600"></i>
        </div>
        <div class="text-sm font-extrabold text-slate-900">
            @if($consentMode === 'default_granted') Default Granted (Opt-Out)
            @elseif($consentMode === 'strict_block') Strict Pre-Consent Block
            @else Consent-Aware (Recommended)
            @endif
        </div>
        <div class="text-[11px] text-slate-600 mt-1">
            @if($consentMode === 'strict_block')
                Pixel Helper won't detect Pixel until visitor clicks Accept All.
            @elseif($consentMode === 'default_granted')
                Fires PageView immediately unless visitor opts out.
            @else
                Detects Pixel immediately; replays queued events on consent.
            @endif
        </div>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white p-4">
        <div class="flex items-center justify-between mb-1">
            <span class="text-[11px] font-black uppercase tracking-wider text-purple-700">EMQ Signals</span>
            <i class="bi bi-stars text-purple-600"></i>
        </div>
        <div class="text-sm font-extrabold text-slate-900">11 Match Parameters</div>
        <div class="text-[11px] text-slate-600 mt-1">SHA-256 em, ph, fn, ln, ct, country, external_id + fbp, fbc, IP, UA.</div>
    </div>
</div>

@if($consentMode === 'strict_block')
<div class="rounded-2xl border border-amber-300 bg-amber-50 px-5 py-3.5 mb-6 flex items-start gap-3 text-xs text-amber-900">
    <i class="bi bi-exclamation-triangle-fill text-amber-600 text-base mt-0.5 shrink-0"></i>
    <div>
        <strong>Meta Pixel Helper Notice:</strong> <code>Strict Pre-Consent Block</code> prevents <code>fbevents.js</code> from loading until a visitor clicks "Accept All" on the cookie banner. If you are connecting or testing your Pixel in Meta Events Manager, switch to <strong>Consent-Aware</strong> or <strong>Default Granted</strong> below.
    </div>
</div>
@endif

<div class="rounded-2xl border border-slate-200 bg-white shadow-xs overflow-hidden mb-8">
    <div class="px-6 py-4 border-b border-slate-100 bg-white">
        <div class="flex items-center justify-between gap-4 flex-wrap">
            <div class="flex items-center gap-4">
                <div class="w-12 h-12 rounded-full border border-slate-200 bg-slate-50 text-blue-600 flex items-center justify-center text-xl shrink-0">
                    <i class="bi bi-facebook"></i>
                </div>
                <div>
                    <h5 class="text-base font-extrabold text-slate-900 leading-tight">Meta / Facebook Pixel &amp; Conversions API Suite</h5>
                    <div class="text-xs text-slate-500 mt-0.5">Configure Browser Pixel, Advanced Matching, Consent Behavior, Graph API {{ $graphVersion }} CAPI, and event deduplication.</div>
                </div>
            </div>
            @if(!empty($settings['meta_test_event_code']))
                <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300 px-3 py-1 text-[11px] font-bold">
                    <i class="bi bi-bug-fill"></i> Test Event Code Active: {{ $settings['meta_test_event_code'] }}
                </span>
            @endif
        </div>
    </div>

    <div class="p-6">
        <form action="{{ route('admin.settings.update') }}" method="POST">
            @csrf
            <input type="hidden" name="meta_form_submitted" value="1">

            <!-- Browser Meta Pixel & Consent Behavior -->
            <div class="p-5 bg-slate-50/70 rounded-2xl border border-slate-200/80 mb-5 space-y-4">
                <h6 class="text-xs font-black uppercase tracking-wider text-primary">Browser Meta Pixel &amp; Consent Mode</h6>
                <div class="flex items-center gap-3">
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="meta_active" value="0">
                        <input type="checkbox" name="meta_active" id="meta_active" value="1" {{ ($settings['meta_active'] ?? '') == '1' ? 'checked' : '' }} class="sr-only peer">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-hidden rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-primary"></div>
                    </label>
                    <label class="text-xs font-bold text-slate-900 cursor-pointer" for="meta_active">Inject browser Meta Pixel and track all funnel &amp; CTA events</label>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-3 border-t border-slate-200/70">
                    <div>
                        <label for="meta_pixel_consent_mode" class="block text-xs font-bold text-slate-700 mb-1.5">Browser Pixel Consent Mode</label>
                        <select name="meta_pixel_consent_mode" id="meta_pixel_consent_mode" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 outline-hidden focus:border-primary focus:ring-1 focus:ring-primary">
                            <option value="consent_aware" {{ $consentMode === 'consent_aware' ? 'selected' : '' }}>Consent-Aware (Recommended — Loads fbevents.js with revoke; replays queued events on grant)</option>
                            <option value="default_granted" {{ $consentMode === 'default_granted' ? 'selected' : '' }}>Default Granted (UAE/GCC — Fires immediately unless visitor opts out)</option>
                            <option value="strict_block" {{ $consentMode === 'strict_block' ? 'selected' : '' }}>Strict Pre-Consent Block (Strict EU — Blocks fbevents.js until explicit Accept All)</option>
                        </select>
                        <div class="mt-1 text-[11px] text-slate-500">Controls how <code>fbevents.js</code> behaves before a visitor interacts with the cookie banner.</div>
                    </div>

                    <div class="flex flex-col justify-center">
                        <div class="flex items-center gap-3 p-3.5 rounded-xl bg-white border border-slate-200">
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="hidden" name="meta_advanced_matching_enabled" value="0">
                                <input type="checkbox" name="meta_advanced_matching_enabled" id="meta_advanced_matching_enabled" value="1" {{ ($settings['meta_advanced_matching_enabled'] ?? '1') !== '0' ? 'checked' : '' }} class="sr-only peer">
                                <div class="w-11 h-6 bg-slate-200 peer-focus:outline-hidden rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-primary"></div>
                            </label>
                            <div>
                                <label class="text-xs font-bold text-slate-900 cursor-pointer block" for="meta_advanced_matching_enabled">Browser Advanced Matching (em, ph, fn, ln, ct, country)</label>
                                <span class="text-[11px] text-slate-500">Automatically hashes guest details client-side on Lead, Checkout &amp; Purchase.</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Conversions API (Server-Side CAPI) -->
            <div class="p-5 bg-slate-50/70 rounded-2xl border border-slate-200/80 mb-5 space-y-4">
                <h6 class="text-xs font-black uppercase tracking-wider text-primary">Conversions API (Server-Side CAPI)</h6>
                <div class="flex items-center gap-3">
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="meta_capi_enabled" value="0">
                        <input type="checkbox" name="meta_capi_enabled" id="meta_capi_enabled" value="1" {{ ($settings['meta_capi_enabled'] ?? '') == '1' ? 'checked' : '' }} class="sr-only peer">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-hidden rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-primary"></div>
                    </label>
                    <label class="text-xs font-bold text-slate-900 cursor-pointer" for="meta_capi_enabled">Trigger Server Conversions API events directly to Meta Graph</label>
                </div>
                <div class="text-[11px] text-slate-500">Server-side events (<code>Purchase</code>, <code>InitiateCheckout</code>, <code>Lead</code>, <code>Contact</code>, <code>CompleteRegistration</code>) dispatch via queue with matching <code>event_id</code> for 100% browser+server deduplication.</div>

                <div class="flex items-center gap-3 pt-3 border-t border-slate-200/70">
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="meta_send_ip_ua" value="0">
                        <input type="checkbox" name="meta_send_ip_ua" id="meta_send_ip_ua" value="1" {{ ($settings['meta_send_ip_ua'] ?? '1') !== '0' ? 'checked' : '' }} class="sr-only peer">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-hidden rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-primary"></div>
                    </label>
                    <label class="text-xs font-bold text-slate-900 cursor-pointer" for="meta_send_ip_ua">Include visitor IP address &amp; browser User-Agent in CAPI match signals (Recommended for EMQ 8.0+)</label>
                </div>
            </div>

            <!-- Meta API Credentials -->
            <div class="p-5 bg-slate-50/70 rounded-2xl border border-slate-200/80">
                <h6 class="text-xs font-black uppercase tracking-wider text-primary mb-4 flex items-center gap-2">
                    <i class="bi bi-gear-fill"></i> Meta API Credentials
                </h6>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
                    <div class="md:col-span-2">
                        <label for="meta_pixel_id" class="block text-xs font-bold text-slate-700 mb-1.5">Meta Dataset / Pixel ID</label>
                        <input type="text" name="meta_pixel_id" id="meta_pixel_id" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs font-mono text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['meta_pixel_id'] ?? '' }}" placeholder="e.g. 123456789012345">
                        <div class="mt-1 text-[11px] text-slate-500">Numeric 15–16 digit Dataset/Pixel ID from Meta Events Manager.</div>
                    </div>

                    <div>
                        <label for="meta_graph_version" class="block text-xs font-bold text-slate-700 mb-1.5">Meta Graph API Version</label>
                        <select name="meta_graph_version" id="meta_graph_version" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs font-mono text-slate-800 outline-hidden focus:border-primary focus:ring-1 focus:ring-primary">
                            @foreach(['v25.0', 'v24.0', 'v23.0', 'v22.0', 'v21.0'] as $ver)
                                <option value="{{ $ver }}" {{ $graphVersion === $ver ? 'selected' : '' }}>{{ $ver }}{{ $ver === 'v25.0' ? ' (Latest Recommended)' : '' }}</option>
                            @endforeach
                        </select>
                        <div class="mt-1 text-[11px] text-slate-500">Graph API endpoint version used for CAPI.</div>
                    </div>
                </div>

                <div class="mb-4">
                    <div class="flex items-center justify-between mb-1.5">
                        <label for="meta_access_token" class="block text-xs font-bold text-slate-700">System Access Token (CAPI)</label>
                        @if(!empty($settings['meta_access_token']))
                            <span class="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-md border border-emerald-200">
                                <i class="bi bi-shield-lock-fill"></i> Encrypted &amp; Saved ({{ Str::mask($settings['meta_access_token'], '*', 4, -4) }})
                            </span>
                        @endif
                    </div>
                    <input type="password" name="meta_access_token" id="meta_access_token" value="" autocomplete="new-password" placeholder="{{ !empty($settings['meta_access_token']) ? 'Leave blank to preserve saved encrypted token, or paste new EAAG... token' : 'EAAG...' }}" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs font-mono text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary">
                    <div class="mt-1 text-[11px] text-slate-500">Generated in Meta Events Manager → Settings → Conversions API → Generate Access Token. Stored encrypted at rest.</div>
                </div>

                <div>
                    <label for="meta_test_event_code" class="block text-xs font-bold text-slate-700 mb-1.5">Test Event Code (Meta Events Manager Debugging)</label>
                    <input type="text" name="meta_test_event_code" id="meta_test_event_code" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs font-mono text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['meta_test_event_code'] ?? '' }}" placeholder="e.g. TEST12345">
                    <div class="mt-1 text-[11px] text-amber-700 font-medium"><strong>Tip:</strong> Copy your temporary code from Meta Events Manager → Test Events, run a test below, then clear this field for clean live attribution.</div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 mt-6 pt-5 border-t border-slate-100">
                <a href="{{ route('admin.dashboard') }}" class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-50 transition">Cancel</a>
                <button type="submit" class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-6 py-2.5 text-xs font-bold text-white shadow-xs hover:bg-[#e07b32] transition cursor-pointer">
                    <i class="bi bi-check2-circle"></i> Save Meta Configurations
                </button>
            </div>
        </form>
    </div>
</div>

<!-- 1-Click Live Meta CAPI Diagnostic Test & EMQ Signal Matrix -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 mb-8">
    <div class="lg:col-span-5 rounded-2xl border border-slate-200 bg-white shadow-xs p-6">
        <h6 class="text-xs font-black uppercase tracking-wider text-blue-700 mb-2 flex items-center gap-2">
            <i class="bi bi-broadcast"></i> 1-Click Live CAPI Verification
        </h6>
        <p class="text-xs text-slate-500 mb-4">Sends a live diagnostic event straight to Meta Graph <code>{{ $graphVersion }}</code> using your saved Pixel ID &amp; encrypted CAPI token so you can verify instant receipt in Meta Events Manager.</p>

        <div class="space-y-3">
            <div>
                <label for="metaTestEventName" class="block text-[11px] font-bold text-slate-700 mb-1">Test Event Type</label>
                <select id="metaTestEventName" class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-800">
                    <option value="PageView">PageView (Connection Smoke Test)</option>
                    <option value="ViewContent">ViewContent (Tour Detail View)</option>
                    <option value="Lead">Lead (Contact / Welcome Offer)</option>
                    <option value="InitiateCheckout">InitiateCheckout (Booking Checkout)</option>
                    <option value="Purchase">Purchase (AED 150.00 Test Conversion)</option>
                </select>
            </div>
            <div>
                <label for="metaOverrideTestCode" class="block text-[11px] font-bold text-slate-700 mb-1">One-Time Test Event Code (Optional Override)</label>
                <input type="text" id="metaOverrideTestCode" value="{{ $settings['meta_test_event_code'] ?? '' }}" placeholder="e.g. TEST54321" class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-mono text-slate-800">
            </div>
            <button type="button" id="runMetaCapiTestBtn" class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-blue-600 hover:bg-blue-700 px-4 py-2.5 text-xs font-bold text-white shadow-xs transition cursor-pointer">
                <i class="bi bi-send-check-fill"></i> Send Live Test CAPI Event
            </button>
            <div id="metaCapiTestResult" class="hidden rounded-xl p-3 text-xs leading-relaxed"></div>
        </div>
    </div>

    <div class="lg:col-span-7 rounded-2xl border border-slate-200 bg-white shadow-xs p-6">
        <h6 class="text-xs font-black uppercase tracking-wider text-slate-800 mb-2 flex items-center gap-2">
            <i class="bi bi-list-check text-primary"></i> Event Synchronization &amp; EMQ Coverage Matrix
        </h6>
        <p class="text-xs text-slate-500 mb-4">Every funnel event fires synchronously via <code>window.DunesTracker</code> in the browser and is deduplicated 1:1 via shared <code>event_id</code> with server-side CAPI.</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 text-[11px]">
            @foreach([
                ['PageView', 'Browser (All Pages)', 'Queued + replayed on consent'],
                ['ViewContent', 'Tour Detail Pages', 'Canonical TOUR-{id} catalog ID'],
                ['AddToCart', 'Package Tier & Add-on CTAs', 'Live AED value + variant'],
                ['InitiateCheckout', 'Booking Step 2 + Ziina Redirect', 'Browser + Server CAPI dedup'],
                ['AddPaymentInfo', 'Payment Method Toggle', 'Cash / Advance / Full'],
                ['Purchase', 'Confirmed Booking (/thankyou + Webhook)', 'BOOK-{ref} 1:1 Browser + CAPI'],
                ['Lead', 'Contact Form + Welcome Offer', 'LEAD-* 1:1 Browser + CAPI'],
                ['Contact', 'WhatsApp Click/Form, Phone & Email', 'LEAD-WA-* 1:1 Browser + CAPI'],
                ['CompleteRegistration', 'VIP Newsletter Signup', 'SUB-* 1:1 Browser + CAPI'],
                ['Search', 'Global Live Search Modal', 'search_string captured'],
            ] as [$evName, $surface, $detail])
                <div class="rounded-xl border border-slate-100 bg-slate-50/80 px-3 py-2 flex items-start justify-between gap-2">
                    <div>
                        <div class="font-bold text-slate-900">{{ $evName }}</div>
                        <div class="text-slate-500">{{ $surface }}</div>
                    </div>
                    <span class="text-[10px] font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-full shrink-0">{{ $detail }}</span>
                </div>
            @endforeach
        </div>
    </div>
</div>

<!-- Recent Meta CAPI Delivery Telemetry Log -->
<div class="rounded-2xl border border-slate-200 bg-white shadow-xs overflow-hidden mb-8">
    <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
        <div>
            <h6 class="text-xs font-black uppercase tracking-wider text-slate-800">Recent Server-Side Meta CAPI Delivery Log</h6>
            <div class="text-[11px] text-slate-500 mt-0.5">Rolling audit log of the latest 15 CAPI dispatches (zero raw PII stored).</div>
        </div>
        <span class="text-[11px] font-bold text-slate-500">{{ ($recentMetaLogs ?? collect())->count() }} recent entries</span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-50 text-[11px] uppercase text-slate-500 border-b border-slate-100">
                <tr>
                    <th class="px-4 py-2.5 font-bold">Time</th>
                    <th class="px-4 py-2.5 font-bold">Event</th>
                    <th class="px-4 py-2.5 font-bold">Dedup Event ID</th>
                    <th class="px-4 py-2.5 font-bold">Status</th>
                    <th class="px-4 py-2.5 font-bold">HTTP</th>
                    <th class="px-4 py-2.5 font-bold">EMQ Signals</th>
                    <th class="px-4 py-2.5 font-bold">Response Summary</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse(($recentMetaLogs ?? collect()) as $log)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-4 py-2.5 whitespace-nowrap text-slate-500">{{ $log->created_at?->diffForHumans() }}</td>
                        <td class="px-4 py-2.5 font-bold text-slate-900">
                            {{ $log->event_name }}
                            @if($log->is_test)
                                <span class="ms-1 px-1.5 py-0.5 text-[10px] rounded bg-amber-100 text-amber-800">TEST</span>
                            @endif
                        </td>
                        <td class="px-4 py-2.5 font-mono text-[11px] text-slate-600">{{ $log->event_id ?: '—' }}</td>
                        <td class="px-4 py-2.5">
                            @php $isOk = in_array($log->status, ['dispatched', 'test_ok'], true); @endphp
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $isOk ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">{{ $log->status }}</span>
                        </td>
                        <td class="px-4 py-2.5 font-mono text-[11px] text-slate-600">{{ $log->http_status ?: '—' }}</td>
                        <td class="px-4 py-2.5 text-[11px] text-slate-600">{{ is_array($log->emq_signals) ? implode(', ', $log->emq_signals) : '—' }}</td>
                        <td class="px-4 py-2.5 text-[11px] text-slate-500 max-w-xs truncate" title="{{ $log->response_summary }}">{{ $log->response_summary ?: '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-slate-400">No Meta CAPI events logged yet. Save your Pixel ID &amp; Access Token above, then click <strong>Send Live Test CAPI Event</strong>.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<script>
document.getElementById('runMetaCapiTestBtn')?.addEventListener('click', async function() {
    const btn = this;
    const resultBox = document.getElementById('metaCapiTestResult');
    const eventName = document.getElementById('metaTestEventName')?.value || 'PageView';
    const testCode = document.getElementById('metaOverrideTestCode')?.value?.trim() || '';
    const orig = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="inline-block w-3.5 h-3.5 border-2 border-white border-t-transparent rounded-full animate-spin"></span> Sending to Meta Graph...';
    resultBox.classList.add('hidden');

    try {
        const res = await fetch('{{ route('admin.settings.meta.test-event') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
            },
            body: JSON.stringify({ event_name: eventName, test_event_code: testCode || null })
        });
        const data = await res.json();
        resultBox.classList.remove('hidden');
        if (res.ok && data.success) {
            resultBox.className = 'rounded-xl p-3 text-xs leading-relaxed bg-emerald-50 border border-emerald-200 text-emerald-900';
            resultBox.textContent = '✓ ' + (data.message || 'Meta CAPI test event accepted.') + (data.event_id ? ' [Event ID: ' + data.event_id + ']' : '');
        } else {
            resultBox.className = 'rounded-xl p-3 text-xs leading-relaxed bg-rose-50 border border-rose-200 text-rose-900';
            resultBox.textContent = '✗ ' + (data.message || 'Meta CAPI test event failed.');
        }
    } catch (e) {
        resultBox.classList.remove('hidden');
        resultBox.className = 'rounded-xl p-3 text-xs leading-relaxed bg-rose-50 border border-rose-200 text-rose-900';
        resultBox.textContent = '✗ Network error while testing Meta CAPI.';
    } finally {
        btn.disabled = false;
        btn.innerHTML = orig;
    }
});
</script>
@endsection
