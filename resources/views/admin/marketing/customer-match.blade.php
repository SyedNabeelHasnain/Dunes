@extends('layouts.admin')

@section('page_title', 'Google Ads Customer Match Hub')

@section('content')
@php
    $sourceLabels = [
        'booking' => ['label' => 'Bookings', 'badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200'],
        'incomplete_booking' => ['label' => 'Incomplete Drafts', 'badge' => 'bg-amber-50 text-amber-700 border-amber-200'],
        'whatsapp_lead' => ['label' => 'WhatsApp Leads', 'badge' => 'bg-teal-50 text-teal-700 border-teal-200'],
        'contact_inquiry' => ['label' => 'Contact Inquiries', 'badge' => 'bg-indigo-50 text-indigo-700 border-indigo-200'],
        'subscriber' => ['label' => 'Subscribers', 'badge' => 'bg-slate-100 text-slate-700 border-slate-200'],
    ];
    $currentQuery = request()->query();
    unset($currentQuery['page'], $currentQuery['excluded_page']);
    $selectedSources = $filters['sources'] ?? [];
    $selectedBookingStatuses = $filters['booking_statuses'] ?? [];
    $selectedWaStatuses = $filters['whatsapp_statuses'] ?? [];
    $ociExportUrl = \Illuminate\Support\Facades\Route::has('admin.customer-match.export-oci')
        ? route('admin.customer-match.export-oci', $currentQuery)
        : url('/admin/marketing/customer-match/export-oci'.($currentQuery ? '?'.http_build_query($currentQuery) : ''));
    $retractionsExportUrl = \Illuminate\Support\Facades\Route::has('admin.customer-match.export-retractions')
        ? route('admin.customer-match.export-retractions', $currentQuery)
        : url('/admin/marketing/customer-match/export-retractions'.($currentQuery ? '?'.http_build_query($currentQuery) : ''));
    $metaExportBaseUrl = \Illuminate\Support\Facades\Route::has('admin.customer-match.export-meta')
        ? route('admin.customer-match.export-meta', $currentQuery)
        : url('/admin/marketing/customer-match/export-meta'.($currentQuery ? '?'.http_build_query($currentQuery) : ''));
    $ociStats = $ociStats ?? [
        'exported_count' => 0,
        'total_value_aed' => 0,
        'retractions_count' => 0,
        'conversion_name' => 'DDT - Confirmed Booking (Online & Cash)',
    ];
@endphp

<div class="space-y-6"
     x-data="{
         exportTemplate: 'email_phone',
         exportFormat: 'plain',
         metaFormat: 'plain',
         showGuide: false,
         previewOpen: false,
         previewLoading: false,
         previewError: '',
         previewData: null,
         baseExportUrl: @js(route('admin.customer-match.export', $currentQuery)),
         basePreviewUrl: @js(route('admin.customer-match.preview', $currentQuery)),
         baseMetaExportUrl: @js($metaExportBaseUrl),
         buildUrl(base) {
             const sep = base.includes('?') ? '&' : '?';
             return base + sep + 'template=' + encodeURIComponent(this.exportTemplate) + '&format=' + encodeURIComponent(this.exportFormat);
         },
         buildMetaUrl() {
             const sep = this.baseMetaExportUrl.includes('?') ? '&' : '?';
             return this.baseMetaExportUrl + sep + 'format=' + encodeURIComponent(this.metaFormat);
         },
         async openPreview() {
             this.previewOpen = true;
             this.previewLoading = true;
             this.previewError = '';
             try {
                 const res = await fetch(this.buildUrl(this.basePreviewUrl), { headers: { 'Accept': 'application/json' } });
                 if (!res.ok) throw new Error('HTTP ' + res.status);
                 this.previewData = await res.json();
             } catch (err) {
                 this.previewError = 'Unable to load live CSV preview. Please try again.';
             } finally {
                 this.previewLoading = false;
             }
         }
     }">

    <!-- Top Header & Primary Export Bar -->
    <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5 flex-wrap">
                <h1 class="text-2xl font-black text-slate-900 tracking-tight flex items-center gap-2.5">
                    <span class="w-9 h-9 rounded-xl bg-blue-600 text-white inline-flex items-center justify-center text-base shadow-xs">
                        <i class="bi bi-google"></i>
                    </span>
                    Google Ads Customer Match Hub
                </h1>
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-blue-50 text-blue-700 border border-blue-200">
                    Account 239-224-5533 · {{ $googleAdsId ?: 'AW-17859624049' }}
                </span>
            </div>
            <p class="text-xs text-slate-500 mt-1">
                Transitively deduplicated, strictly normalized (E.164 Phone &amp; Gmail-canonical Email), Google Ads compliant CSV audiences built from Bookings, Incomplete Drafts, and WhatsApp Leads.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 bg-white border border-slate-200/90 rounded-2xl p-2 shadow-xs">
            <select x-model="exportTemplate" aria-label="Google Ads CSV Template" class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-800 outline-hidden focus:border-primary">
                <option value="email_phone">Email,Phone (Recommended — Zero Warnings)</option>
                <option value="full_6col">Full 6-Col (Email,Phone,First Name,Last Name,Country,Zip)</option>
                <option value="email_only">Email Only</option>
                <option value="phone_only">Phone Only (E.164)</option>
            </select>
            <select x-model="exportFormat" aria-label="CSV Encoding Format" class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-800 outline-hidden focus:border-primary">
                <option value="plain">Plain Text (Google Ads UI Auto-Hashes)</option>
                <option value="sha256">Pre-Hashed SHA-256 (Hex · Country/Zip Plain)</option>
            </select>
            <button type="button" @click="openPreview()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold text-xs transition cursor-pointer">
                <i class="bi bi-eye"></i> Preview CSV
            </button>
            <a :href="buildUrl(baseExportUrl)" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs shadow-xs transition">
                <i class="bi bi-download"></i> Export Google Ads CSV ({{ number_format($stats['eligible_unique_count']) }})
            </a>
        </div>
    </div>

    <!-- Flash Alerts -->
    @if(session('success'))
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-800 flex items-center gap-2">
            <i class="bi bi-check-circle-fill text-emerald-600 text-sm"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if(session('error'))
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-800 flex items-center gap-2">
            <i class="bi bi-exclamation-triangle-fill text-rose-600 text-sm"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    <!-- Google Ads Readiness, 100-User Minimum Meter & EEA Compliance Strip -->
    <div class="rounded-2xl border {{ $stats['google_minimum_met'] ? 'border-emerald-200 bg-gradient-to-r from-emerald-50/70 via-white to-blue-50/50' : 'border-amber-200 bg-gradient-to-r from-amber-50/70 via-white to-blue-50/40' }} p-4 sm:p-5 shadow-xs">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="space-y-1.5 max-w-3xl">
                <div class="flex items-center gap-2 flex-wrap">
                    @if($stats['google_minimum_met'])
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-emerald-100 text-emerald-800 border border-emerald-200">
                            <i class="bi bi-patch-check-fill"></i> Ready for Google Ads Submission
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-amber-100 text-amber-800 border border-amber-200">
                            <i class="bi bi-info-circle-fill"></i> Building Toward 100+ Matched Users ({{ $stats['eligible_unique_count'] }}/100)
                        </span>
                    @endif
                    <span class="text-xs font-bold text-slate-700">
                        UTF-8 (No BOM) · Zero Duplicates · Strict E.164 &amp; Gmail Canonicalization
                    </span>
                </div>
                <p class="text-[11px] text-slate-600 leading-relaxed">
                    Google Ads requires at least <strong>100 active matched users</strong> before a Customer Match segment actively serves on Search/YouTube/Display (you can upload smaller lists now and append as bookings grow).
                    @if($stats['eea_count'] > 0)
                        <strong>{{ number_format($stats['eea_count']) }}</strong> contact(s) resolve to EEA/UK countries — confirm Google's EU User Consent Policy (<code>ad_user_data</code> &amp; <code>ad_personalization</code>) during upload, or enable <em>Exclude EEA/UK</em> below for a UAE/GCC/Global-only list.
                    @endif
                </p>
            </div>
            <div class="flex items-center gap-3 shrink-0">
                <div class="w-40">
                    <div class="flex items-center justify-between text-[10px] font-bold text-slate-600 mb-1">
                        <span>100+ Audience Goal</span>
                        <span>{{ $stats['google_minimum_progress_pct'] }}%</span>
                    </div>
                    <div class="h-2 rounded-full bg-slate-200 overflow-hidden">
                        <div class="h-full rounded-full {{ $stats['google_minimum_met'] ? 'bg-emerald-500' : 'bg-amber-500' }}" style="width: {{ $stats['google_minimum_progress_pct'] }}%"></div>
                    </div>
                </div>
                <button type="button" @click="showGuide = !showGuide" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold transition cursor-pointer">
                    <i class="bi bi-journal-check text-blue-600"></i>
                    <span x-text="showGuide ? 'Hide Upload Steps' : 'Google Ads Upload Guide'"></span>
                </button>
            </div>
        </div>

        <!-- Collapsible Upload Guide -->
        <div x-show="showGuide" x-collapse style="display: none;" class="mt-4 pt-4 border-t border-slate-200/80 grid grid-cols-1 md:grid-cols-4 gap-3 text-[11px] text-slate-700">
            <div class="p-3 rounded-xl bg-white border border-slate-200/80">
                <div class="font-black text-blue-700 mb-1">1. Open Audience Manager</div>
                <p>In Google Ads (<strong>239-224-5533</strong>), go to <strong>Tools → Shared library → Audience manager → Your data segments</strong> and click <strong>+ → Customer list</strong>.</p>
            </div>
            <div class="p-3 rounded-xl bg-white border border-slate-200/80">
                <div class="font-black text-blue-700 mb-1">2. Choose Upload Mode</div>
                <p>Select <strong>Upload a file manually</strong> → <strong>Upload Emails, Phones, and/or Mailing Addresses</strong>. Select <em>Plain text</em> (recommended) or <em>Hashed (SHA-256)</em> to match your export dropdown above.</p>
            </div>
            <div class="p-3 rounded-xl bg-white border border-slate-200/80">
                <div class="font-black text-blue-700 mb-1">3. Zero-Warning Headers</div>
                <p>The default <code>Email,Phone</code> CSV avoids partial-address warnings when UAE hotel guests have no postal code. Use <em>Full 6-Col</em> only if you also want First/Last Name &amp; Country.</p>
            </div>
            <div class="p-3 rounded-xl bg-white border border-slate-200/80">
                <div class="font-black text-blue-700 mb-1">4. Confirm Policy &amp; Apply</div>
                <p>Set membership duration (e.g. <strong>180–540 days</strong>), confirm Google's Customer Match policy checkbox, click <strong>Save and continue</strong>, then attach to your Safari &amp; City Tour campaigns in <em>Observation</em> or <em>Targeting</em> mode.</p>
            </div>
        </div>
    </div>

    <!-- 5 Executive KPI Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Eligible Unique</span>
                <span class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center border border-blue-100"><i class="bi bi-people-fill"></i></span>
            </div>
            <div class="text-2xl font-black text-slate-900">{{ number_format($stats['eligible_unique_count']) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">
                <span class="text-emerald-700 font-bold">{{ number_format($stats['both_count']) }}</span> dual ·
                {{ number_format($stats['email_only_count']) }} email ·
                {{ number_format($stats['phone_only_count']) }} phone
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Raw Scanned</span>
                <span class="w-8 h-8 rounded-lg bg-slate-100 text-slate-600 flex items-center justify-center border border-slate-200"><i class="bi bi-database"></i></span>
            </div>
            <div class="text-2xl font-black text-slate-900">{{ number_format($stats['raw_records_scanned']) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">
                BK: {{ number_format($stats['raw_by_source']['booking']) }} · Drafts: {{ number_format($stats['raw_by_source']['incomplete_booking']) }} · WA: {{ number_format($stats['raw_by_source']['whatsapp_lead']) }}
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Duplicates Merged</span>
                <span class="w-8 h-8 rounded-lg bg-violet-50 text-violet-600 flex items-center justify-center border border-violet-100"><i class="bi bi-union"></i></span>
            </div>
            <div class="text-2xl font-black text-violet-700">{{ number_format($stats['duplicates_merged']) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">Unified across email &amp; phone graph</div>
        </div>

        <a href="{{ route('admin.customer-match.index', array_merge($currentQuery, ['tab' => 'excluded'])) }}" class="bg-white rounded-2xl border border-slate-200/80 hover:border-amber-300 p-4 shadow-xs transition block">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Excluded / Invalid</span>
                <span class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center border border-amber-100"><i class="bi bi-shield-x"></i></span>
            </div>
            <div class="text-2xl font-black text-amber-700">{{ number_format($stats['excluded_count']) }}</div>
            <div class="text-[11px] text-amber-700/80 font-semibold mt-1">Click to inspect rejection reasons →</div>
        </a>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs col-span-2 lg:col-span-1">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Match Strength</span>
                <span class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center border border-emerald-100"><i class="bi bi-speedometer2"></i></span>
            </div>
            <div class="text-2xl font-black text-emerald-700">{{ $stats['match_strength_score'] }}<span class="text-sm font-bold text-slate-400">/100</span></div>
            <div class="text-[11px] text-slate-500 mt-1">GCLID clicks: <strong class="text-slate-700">{{ number_format($stats['gclid_count']) }}</strong> · ISO Country: {{ number_format($stats['with_country_count']) }}</div>
        </div>
    </div>

    <!-- Offline Click Conversions (OCI), Cancellation Retractions & Meta Custom Audience Export Cards -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <!-- Card 1: Google Ads Offline Click Conversions (OCI) -->
        <div class="bg-white rounded-2xl border border-emerald-200/80 p-4 shadow-xs flex flex-col justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex items-center justify-between">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200">
                        <i class="bi bi-bullseye"></i> Google Ads OCI (GCLID)
                    </span>
                    <span class="text-xs font-black text-emerald-700">AED {{ number_format((float) $ociStats['total_value_aed'], 0) }}</span>
                </div>
                <h3 class="text-sm font-black text-slate-900">Offline Click Conversions CSV</h3>
                <p class="text-[11px] text-slate-500 leading-relaxed">
                    Confirmed &amp; completed bookings with a captured <code>gclid</code>, formatted in <code>Asia/Dubai</code> with <code>{{ $ociStats['conversion_name'] }}</code>.
                </p>
            </div>
            <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                <span class="text-[11px] font-bold text-slate-600">{{ number_format((int) $ociStats['exported_count']) }} conversion(s)</span>
                <a href="{{ $ociExportUrl }}" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-2xs transition">
                    <i class="bi bi-download"></i> Export OCI CSV
                </a>
            </div>
        </div>

        <!-- Card 2: Google Ads Conversion Adjustments (Retractions) -->
        <div class="bg-white rounded-2xl border border-rose-200/80 p-4 shadow-xs flex flex-col justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex items-center justify-between">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-50 text-rose-700 border border-rose-200">
                        <i class="bi bi-arrow-counterclockwise"></i> Conversion Adjustments
                    </span>
                    <span class="text-xs font-black text-rose-700">RETRACTION</span>
                </div>
                <h3 class="text-sm font-black text-slate-900">Cancellations &amp; No-Show Retractions</h3>
                <p class="text-[11px] text-slate-500 leading-relaxed">
                    Retracts cancelled or <code>no_show</code> GCLID bookings from Smart Bidding ROAS optimization with official <code>Adjustment Time</code>.
                </p>
            </div>
            <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                <span class="text-[11px] font-bold text-slate-600">{{ number_format((int) $ociStats['retractions_count']) }} retraction(s)</span>
                <a href="{{ $retractionsExportUrl }}" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs shadow-2xs transition">
                    <i class="bi bi-download"></i> Export Retractions
                </a>
            </div>
        </div>

        <!-- Card 3: Meta (Facebook / Instagram) Multi-Key Custom Audience -->
        <div class="bg-white rounded-2xl border border-indigo-200/80 p-4 shadow-xs flex flex-col justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex items-center justify-between">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-indigo-50 text-indigo-700 border border-indigo-200">
                        <i class="bi bi-meta"></i> Meta Ads Manager
                    </span>
                    <span class="text-xs font-black text-indigo-700">6-Key + LTV</span>
                </div>
                <h3 class="text-sm font-black text-slate-900">Meta Custom Audience CSV</h3>
                <p class="text-[11px] text-slate-500 leading-relaxed">
                    Value-based Lookalike audience (<code>email,phone,fn,ln,country,value</code>) with Meta-compliant lowercase ISO-2 country hashing.
                </p>
            </div>
            <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-100">
                <select x-model="metaFormat" aria-label="Meta Audience Encoding" class="rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-[11px] font-bold text-slate-700 outline-hidden focus:border-indigo-500">
                    <option value="plain">Plain Text</option>
                    <option value="sha256">Pre-Hashed SHA-256</option>
                </select>
                <a :href="buildMetaUrl()" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs shadow-2xs transition shrink-0">
                    <i class="bi bi-download"></i> Export Meta CSV ({{ number_format($stats['eligible_unique_count']) }})
                </a>
            </div>
        </div>
    </div>

    <!-- One-Click Audience Presets & Multi-Source Filter Builder -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-5 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-100">
            <div class="flex items-center gap-2 flex-wrap">
                <span class="text-[11px] font-black uppercase tracking-wider text-slate-400 me-1">Quick Presets:</span>
                <a href="{{ route('admin.customer-match.index') }}" class="px-2.5 py-1 rounded-full text-[11px] font-bold border border-slate-200 bg-slate-50 hover:bg-primary/10 hover:text-primary hover:border-primary/30 text-slate-700 transition">
                    All Bookings + Drafts + WhatsApp (Default)
                </a>
                <a href="{{ route('admin.customer-match.index', ['filter_applied' => 1, 'sources' => ['booking'], 'booking_statuses' => ['confirmed', 'completed'], 'exclude_test_and_internal' => 1, 'respect_suppressions' => 1]) }}" class="px-2.5 py-1 rounded-full text-[11px] font-bold border border-emerald-200 bg-emerald-50/70 hover:bg-emerald-100 text-emerald-800 transition">
                    Confirmed Buyers (Lookalike Seed)
                </a>
                <a href="{{ route('admin.customer-match.index', ['filter_applied' => 1, 'sources' => ['incomplete_booking', 'whatsapp_lead'], 'exclude_test_and_internal' => 1, 'respect_suppressions' => 1]) }}" class="px-2.5 py-1 rounded-full text-[11px] font-bold border border-amber-200 bg-amber-50/70 hover:bg-amber-100 text-amber-800 transition">
                    High-Intent Unconverted (Drafts + WA)
                </a>
                <a href="{{ route('admin.customer-match.index', ['filter_applied' => 1, 'sources' => ['booking', 'incomplete_booking', 'whatsapp_lead'], 'identifier_mode' => 'both', 'exclude_test_and_internal' => 1, 'respect_suppressions' => 1]) }}" class="px-2.5 py-1 rounded-full text-[11px] font-bold border border-blue-200 bg-blue-50/70 hover:bg-blue-100 text-blue-800 transition">
                    Dual-Key Only (Email + Phone)
                </a>
                <a href="{{ route('admin.customer-match.index', ['filter_applied' => 1, 'sources' => ['booking', 'incomplete_booking', 'whatsapp_lead'], 'exclude_eea' => 1, 'exclude_test_and_internal' => 1, 'respect_suppressions' => 1]) }}" class="px-2.5 py-1 rounded-full text-[11px] font-bold border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 transition">
                    Non-EEA Only (UAE / GCC / Global)
                </a>
            </div>
            @if(request()->hasAny(['filter_applied', 'sources', 'booking_statuses', 'whatsapp_statuses', 'identifier_mode', 'from_date', 'to_date', 'tour_id', 'search', 'exclude_eea', 'only_gclid']))
                <a href="{{ route('admin.customer-match.index') }}" class="text-xs font-bold text-rose-600 hover:underline">Reset All Filters</a>
            @endif
        </div>

        <form action="{{ route('admin.customer-match.index') }}" method="GET" class="space-y-4">
            <input type="hidden" name="filter_applied" value="1">
            <input type="hidden" name="tab" value="{{ $activeTab }}">

            <!-- Row 1: Sources & Statuses -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
                <div class="lg:col-span-5">
                    <label class="block text-[11px] font-black uppercase tracking-wider text-slate-500 mb-2">Included CMS Data Sources</label>
                    <div class="flex flex-wrap gap-2">
                        @foreach($sourceLabels as $srcKey => $meta)
                            <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border text-xs font-bold cursor-pointer transition {{ in_array($srcKey, $selectedSources, true) ? 'border-primary bg-primary/10 text-primary' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}">
                                <input type="checkbox" name="sources[]" value="{{ $srcKey }}" {{ in_array($srcKey, $selectedSources, true) ? 'checked' : '' }} class="rounded border-slate-300 text-primary focus:ring-primary/30">
                                <span>{{ $meta['label'] }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="lg:col-span-4">
                    <label class="block text-[11px] font-black uppercase tracking-wider text-slate-500 mb-2">Booking Statuses <span class="font-normal text-slate-400">(Empty = All)</span></label>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach($availableBookingStatuses as $bStatus)
                            <label class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border text-[11px] font-bold capitalize cursor-pointer {{ in_array($bStatus, $selectedBookingStatuses, true) ? 'border-emerald-400 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-50 text-slate-600 hover:bg-white' }}">
                                <input type="checkbox" name="booking_statuses[]" value="{{ $bStatus }}" {{ in_array($bStatus, $selectedBookingStatuses, true) ? 'checked' : '' }} class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-300 w-3.5 h-3.5">
                                <span>{{ $bStatus === 'draft' ? 'Incomplete (Draft)' : $bStatus }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="lg:col-span-3">
                    <label class="block text-[11px] font-black uppercase tracking-wider text-slate-500 mb-2">WhatsApp Statuses <span class="font-normal text-slate-400">(Empty = All)</span></label>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach($availableWhatsappStatuses as $wStatus)
                            <label class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border text-[11px] font-bold capitalize cursor-pointer {{ in_array($wStatus, $selectedWaStatuses, true) ? 'border-teal-400 bg-teal-50 text-teal-800' : 'border-slate-200 bg-slate-50 text-slate-600 hover:bg-white' }}">
                                <input type="checkbox" name="whatsapp_statuses[]" value="{{ $wStatus }}" {{ in_array($wStatus, $selectedWaStatuses, true) ? 'checked' : '' }} class="rounded border-slate-300 text-teal-600 focus:ring-teal-300 w-3.5 h-3.5">
                                <span>{{ $wStatus }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>

            <!-- Row 2: Identifier Requirement, Tour, Date Range, Search -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                <div class="lg:col-span-3">
                    <label for="cmSearch" class="block text-[11px] font-bold text-slate-600 mb-1">Search Contact</label>
                    <input type="text" id="cmSearch" name="search" value="{{ $filters['search'] }}" placeholder="Name, email, +971..., country..." class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs text-slate-800 outline-hidden focus:border-primary">
                </div>
                <div class="lg:col-span-3">
                    <label for="cmIdentifierMode" class="block text-[11px] font-bold text-slate-600 mb-1">Google Ads Identifier Requirement</label>
                    <select id="cmIdentifierMode" name="identifier_mode" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-800 bg-white outline-hidden focus:border-primary">
                        <option value="any" {{ $filters['identifier_mode'] === 'any' ? 'selected' : '' }}>Any Valid Key (Email OR E.164 Phone)</option>
                        <option value="both" {{ $filters['identifier_mode'] === 'both' ? 'selected' : '' }}>Dual Key Required (Email AND Phone)</option>
                        <option value="email_only" {{ $filters['identifier_mode'] === 'email_only' ? 'selected' : '' }}>Valid Email Required</option>
                        <option value="phone_only" {{ $filters['identifier_mode'] === 'phone_only' ? 'selected' : '' }}>Valid E.164 Phone Required</option>
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label for="cmTourId" class="block text-[11px] font-bold text-slate-600 mb-1">Filter by Tour</label>
                    <select id="cmTourId" name="tour_id" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-800 bg-white outline-hidden focus:border-primary">
                        <option value="">All Tours</option>
                        @foreach($availableTours as $t)
                            <option value="{{ $t['id'] }}" {{ (int) ($filters['tour_id'] ?? 0) === $t['id'] ? 'selected' : '' }}>{{ $t['name'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label for="cmFromDate" class="block text-[11px] font-bold text-slate-600 mb-1">From Date</label>
                    <input type="date" id="cmFromDate" name="from_date" value="{{ $filters['from_date'] }}" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-800 outline-hidden focus:border-primary">
                </div>
                <div class="lg:col-span-2">
                    <label for="cmToDate" class="block text-[11px] font-bold text-slate-600 mb-1">To Date</label>
                    <input type="date" id="cmToDate" name="to_date" value="{{ $filters['to_date'] }}" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-800 outline-hidden focus:border-primary">
                </div>
            </div>

            <!-- Row 3: Hygiene & Privacy Toggles + Apply Button -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-2 border-t border-slate-100">
                <div class="flex flex-wrap items-center gap-4 text-xs font-semibold text-slate-700">
                    <label class="inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" name="exclude_test_and_internal" value="1" {{ $filters['exclude_test_and_internal'] ? 'checked' : '' }} class="rounded border-slate-300 text-primary focus:ring-primary/30">
                        <span>Exclude Internal, Synthetic QA &amp; Staff IPs</span>
                    </label>
                    <label class="inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" name="respect_suppressions" value="1" {{ $filters['respect_suppressions'] ? 'checked' : '' }} class="rounded border-slate-300 text-primary focus:ring-primary/30">
                        <span>Apply Manual Suppressions ({{ $suppressions->count() }})</span>
                    </label>
                    <label class="inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" name="exclude_eea" value="1" {{ $filters['exclude_eea'] ? 'checked' : '' }} class="rounded border-slate-300 text-primary focus:ring-primary/30">
                        <span>Exclude EEA / UK Countries</span>
                    </label>
                    <label class="inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" name="only_gclid" value="1" {{ $filters['only_gclid'] ? 'checked' : '' }} class="rounded border-slate-300 text-primary focus:ring-primary/30">
                        <span>Only Google Ads Clicks (GCLID)</span>
                    </label>
                </div>
                <button type="submit" class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-primary hover:bg-primary-dark text-white font-bold text-xs shadow-xs transition cursor-pointer shrink-0">
                    <i class="bi bi-funnel-fill"></i> Apply Audience Filters
                </button>
            </div>
        </form>
    </div>

    <!-- Navigation Tabs -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="flex flex-wrap items-center gap-1 px-4 pt-3 border-b border-slate-200 bg-slate-50/70">
            <a href="{{ route('admin.customer-match.index', array_merge($currentQuery, ['tab' => 'eligible'])) }}"
               class="px-4 py-2.5 text-xs font-extrabold rounded-t-xl border-b-2 transition inline-flex items-center gap-2 {{ $activeTab === 'eligible' ? 'border-blue-600 text-blue-700 bg-white' : 'border-transparent text-slate-600 hover:text-slate-900' }}">
                <i class="bi bi-check2-all"></i>
                <span>Eligible Deduplicated List</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ $activeTab === 'eligible' ? 'bg-blue-100 text-blue-700' : 'bg-slate-200 text-slate-700' }}">{{ number_format($stats['eligible_unique_count']) }}</span>
            </a>

            <a href="{{ route('admin.customer-match.index', array_merge($currentQuery, ['tab' => 'excluded'])) }}"
               class="px-4 py-2.5 text-xs font-extrabold rounded-t-xl border-b-2 transition inline-flex items-center gap-2 {{ $activeTab === 'excluded' ? 'border-amber-500 text-amber-700 bg-white' : 'border-transparent text-slate-600 hover:text-slate-900' }}">
                <i class="bi bi-exclamation-octagon"></i>
                <span>Excluded / Inadequate</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ $activeTab === 'excluded' ? 'bg-amber-100 text-amber-800' : 'bg-slate-200 text-slate-700' }}">{{ number_format($stats['excluded_count']) }}</span>
            </a>

            <a href="{{ route('admin.customer-match.index', array_merge($currentQuery, ['tab' => 'suppressions'])) }}"
               class="px-4 py-2.5 text-xs font-extrabold rounded-t-xl border-b-2 transition inline-flex items-center gap-2 {{ $activeTab === 'suppressions' ? 'border-rose-500 text-rose-700 bg-white' : 'border-transparent text-slate-600 hover:text-slate-900' }}">
                <i class="bi bi-slash-circle"></i>
                <span>Manual Suppressions</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ $activeTab === 'suppressions' ? 'bg-rose-100 text-rose-700' : 'bg-slate-200 text-slate-700' }}">{{ number_format($suppressions->count()) }}</span>
            </a>

            <a href="{{ route('admin.customer-match.index', array_merge($currentQuery, ['tab' => 'history'])) }}"
               class="px-4 py-2.5 text-xs font-extrabold rounded-t-xl border-b-2 transition inline-flex items-center gap-2 {{ $activeTab === 'history' ? 'border-emerald-600 text-emerald-700 bg-white' : 'border-transparent text-slate-600 hover:text-slate-900' }}">
                <i class="bi bi-clock-history"></i>
                <span>Export History</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ $activeTab === 'history' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-700' }}">{{ number_format($exportHistory->count()) }}</span>
            </a>
        </div>

        <!-- TAB 1: ELIGIBLE DEDUPLICATED CONTACTS -->
        @if($activeTab === 'eligible')
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-500">
                            <th class="px-4 py-3">Contact &amp; Normalized Name</th>
                            <th class="px-4 py-3">Google Ads Email / E.164 Phone</th>
                            <th class="px-4 py-3">Country (ISO-2)</th>
                            <th class="px-4 py-3">Match Quality</th>
                            <th class="px-4 py-3">Sources &amp; Statuses</th>
                            <th class="px-4 py-3">Activity / LTV</th>
                            <th class="px-4 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse($eligibleContacts as $c)
                            <tr class="hover:bg-slate-50/70 transition">
                                <td class="px-4 py-3">
                                    <div class="font-bold text-slate-900">
                                        {{ trim(($c['first_name'] ?? '').' '.($c['last_name'] ?? '')) ?: '— (Identifier Only)' }}
                                    </div>
                                    <div class="text-[11px] text-slate-400 font-mono">
                                        @if($c['merged_count'] > 1)
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-violet-50 text-violet-700 border border-violet-200 font-sans font-bold text-[10px]">
                                                <i class="bi bi-union"></i> {{ $c['merged_count'] }} records merged
                                            </span>
                                        @endif
                                        @if($c['has_gclid'])
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 font-sans font-bold text-[10px]">GCLID</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3 space-y-1 font-mono text-[11px]">
                                    @if($c['email'])
                                        <div class="text-slate-800 flex items-center gap-1.5">
                                            <i class="bi bi-envelope-fill text-blue-500"></i>
                                            <span>{{ $c['email'] }}</span>
                                        </div>
                                    @endif
                                    @if($c['phone'])
                                        <div class="text-slate-800 flex items-center gap-1.5">
                                            <i class="bi bi-telephone-fill text-emerald-500"></i>
                                            <span>{{ $c['phone'] }}</span>
                                        </div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if($c['country'])
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md font-mono font-bold text-[11px] bg-slate-100 text-slate-800 border border-slate-200">
                                            {{ $c['country'] }}
                                        </span>
                                        @if($c['is_eea'])
                                            <span class="ms-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200" title="EEA/UK EU User Consent Policy applies">EEA</span>
                                        @endif
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if($c['match_tier'] === 'high')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            <i class="bi bi-stars"></i> High (Email + Phone)
                                        </span>
                                    @elseif($c['match_tier'] === 'email_only')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-extrabold bg-blue-50 text-blue-700 border border-blue-200">
                                            <i class="bi bi-envelope-check"></i> Good (Email)
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-extrabold bg-teal-50 text-teal-700 border border-teal-200">
                                            <i class="bi bi-whatsapp"></i> Good (E.164 Phone)
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-1 mb-1">
                                        @foreach($c['sources'] as $src)
                                            @php $m = $sourceLabels[$src] ?? ['label' => ucfirst($src), 'badge' => 'bg-slate-100 text-slate-700 border-slate-200']; @endphp
                                            <span class="px-2 py-0.5 rounded-md text-[10px] font-bold border {{ $m['badge'] }}">{{ $m['label'] }}</span>
                                        @endforeach
                                    </div>
                                    <div class="text-[10px] text-slate-500 capitalize">
                                        Statuses: {{ implode(', ', $c['statuses']) }}
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    @if($c['total_booking_value'] > 0)
                                        <div class="font-bold text-slate-800">AED {{ number_format($c['total_booking_value'], 0) }}</div>
                                    @endif
                                    <div class="text-[11px] text-slate-400">
                                        {{ $c['last_seen_at'] ? \Carbon\Carbon::parse($c['last_seen_at'])->format('M d, Y') : '—' }}
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <form action="{{ route('admin.customer-match.suppressions.store') }}" method="POST" class="inline" onsubmit="return confirm('Suppress this contact from all future Google Ads Customer Match exports?');">
                                        @csrf
                                        <input type="hidden" name="email" value="{{ $c['email'] ?? '' }}">
                                        <input type="hidden" name="phone" value="{{ $c['phone'] ?? '' }}">
                                        <input type="hidden" name="reason" value="Suppressed from Customer Match table">
                                        <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-rose-200 hover:bg-rose-50 text-rose-600 text-[11px] font-bold transition cursor-pointer" title="Exclude this person permanently from Customer Match lists">
                                            <i class="bi bi-slash-circle"></i> Suppress
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-12 text-center text-slate-500">
                                    <i class="bi bi-people text-3xl text-slate-300 block mb-2"></i>
                                    <div class="font-bold text-slate-700">No eligible contacts matched the active filters.</div>
                                    <div class="text-xs mt-1">Try widening the date range, enabling more sources, or switching to <em>Any Valid Key (Email OR E.164 Phone)</em>.</div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($eligibleContacts->hasPages())
                <div class="px-5 py-3 border-t border-slate-100 bg-slate-50/40">
                    {{ $eligibleContacts->links() }}
                </div>
            @endif
        @endif

        <!-- TAB 2: EXCLUDED / INADEQUATE DIAGNOSTICS -->
        @if($activeTab === 'excluded')
            <div class="p-4 bg-amber-50/40 border-b border-slate-200 flex flex-wrap items-center gap-2">
                <span class="text-[11px] font-black uppercase tracking-wider text-amber-800 me-1">Exclusion Breakdown:</span>
                @forelse($stats['exclusion_breakdown'] as $code => $cnt)
                    <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-white border border-amber-200 text-amber-900">
                        {{ str_replace('_', ' ', ucfirst($code)) }}: <strong>{{ number_format($cnt) }}</strong>
                    </span>
                @empty
                    <span class="text-xs text-slate-500">Zero records excluded under current filters.</span>
                @endforelse
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-500">
                            <th class="px-4 py-3">Source &amp; Reference</th>
                            <th class="px-4 py-3">Raw Name</th>
                            <th class="px-4 py-3">Raw Email</th>
                            <th class="px-4 py-3">Raw Phone</th>
                            <th class="px-4 py-3">Exclusion Reason</th>
                            <th class="px-4 py-3">Captured</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse($excludedRecords as $ex)
                            <tr class="hover:bg-slate-50/60">
                                <td class="px-4 py-3">
                                    @php $m = $sourceLabels[$ex['source']] ?? ['label' => ucfirst($ex['source']), 'badge' => 'bg-slate-100 text-slate-700 border-slate-200']; @endphp
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-bold border {{ $m['badge'] }}">{{ $m['label'] }}</span>
                                    <div class="text-[11px] font-mono text-slate-500 mt-0.5">{{ $ex['reference'] ?: '#'.$ex['source_id'] }} ({{ $ex['status'] }})</div>
                                </td>
                                <td class="px-4 py-3 text-slate-700">{{ $ex['raw_name'] ?: '—' }}</td>
                                <td class="px-4 py-3 font-mono text-[11px] text-slate-600">{{ $ex['raw_email'] ?: '—' }}</td>
                                <td class="px-4 py-3 font-mono text-[11px] text-slate-600">{{ $ex['raw_phone'] ?: '—' }}</td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-extrabold bg-rose-50 text-rose-700 border border-rose-200">
                                        <i class="bi bi-x-circle-fill"></i> {{ $ex['reason_label'] }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-[11px] text-slate-400">
                                    {{ $ex['created_at'] ? \Carbon\Carbon::parse($ex['created_at'])->format('M d, Y') : '—' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-10 text-center text-slate-500">All scanned records met Google Ads Customer Match requirements.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($excludedRecords->hasPages())
                <div class="px-5 py-3 border-t border-slate-100 bg-slate-50/40">
                    {{ $excludedRecords->links() }}
                </div>
            @endif
        @endif

        <!-- TAB 3: MANUAL SUPPRESSIONS / OPT-OUTS -->
        @if($activeTab === 'suppressions')
            <div class="p-5 border-b border-slate-200 bg-slate-50/60">
                <form action="{{ route('admin.customer-match.suppressions.store') }}" method="POST" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                    @csrf
                    <div class="md:col-span-4">
                        <label for="supEmail" class="block text-[11px] font-bold text-slate-700 mb-1">Suppress Email Address</label>
                        <input type="email" id="supEmail" name="email" placeholder="customer@domain.com" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs outline-hidden focus:border-primary">
                    </div>
                    <div class="md:col-span-3">
                        <label for="supPhone" class="block text-[11px] font-bold text-slate-700 mb-1">Suppress E.164 Phone</label>
                        <input type="text" id="supPhone" name="phone" placeholder="+971501234567" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs outline-hidden focus:border-primary">
                    </div>
                    <div class="md:col-span-3">
                        <label for="supReason" class="block text-[11px] font-bold text-slate-700 mb-1">Reason (Optional)</label>
                        <input type="text" id="supReason" name="reason" placeholder="Opt-out / Staff / Competitor" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs outline-hidden focus:border-primary">
                    </div>
                    <div class="md:col-span-2">
                        <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs shadow-xs transition cursor-pointer">
                            <i class="bi bi-slash-circle"></i> Suppress
                        </button>
                    </div>
                </form>
                <p class="text-[11px] text-slate-500 mt-2">
                    Only a one-way SHA-256 hash and masked preview are stored. Suppressing either an email or phone automatically excludes the entire deduplicated identity cluster across all sources.
                </p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-500">
                            <th class="px-4 py-3">Type</th>
                            <th class="px-4 py-3">Masked Identifier</th>
                            <th class="px-4 py-3">SHA-256 Hash Prefix</th>
                            <th class="px-4 py-3">Reason</th>
                            <th class="px-4 py-3">Added</th>
                            <th class="px-4 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse($suppressions as $sup)
                            <tr class="hover:bg-slate-50/60">
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-extrabold uppercase {{ $sup->identifier_type === 'email' ? 'bg-blue-50 text-blue-700 border border-blue-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200' }}">
                                        {{ $sup->identifier_type }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 font-mono font-bold text-slate-800">{{ $sup->identifier_masked }}</td>
                                <td class="px-4 py-3 font-mono text-[11px] text-slate-400">{{ substr($sup->identifier_hash, 0, 16) }}…</td>
                                <td class="px-4 py-3 text-slate-600">{{ $sup->reason ?: '—' }}</td>
                                <td class="px-4 py-3 text-slate-400 text-[11px]">{{ $sup->created_at?->format('M d, Y H:i') }}</td>
                                <td class="px-4 py-3 text-right">
                                    <form action="{{ route('admin.customer-match.suppressions.destroy', $sup->id) }}" method="POST" class="inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 hover:bg-emerald-50 hover:text-emerald-700 hover:border-emerald-200 text-slate-600 text-[11px] font-bold transition cursor-pointer">
                                            <i class="bi bi-arrow-counterclockwise"></i> Restore
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-10 text-center text-slate-500">No manual suppressions added yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        <!-- TAB 4: EXPORT HISTORY -->
        @if($activeTab === 'history')
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-500">
                            <th class="px-4 py-3">Exported At (Dubai)</th>
                            <th class="px-4 py-3">Staff Member</th>
                            <th class="px-4 py-3">Template &amp; Format</th>
                            <th class="px-4 py-3">Unique Exported</th>
                            <th class="px-4 py-3">Merged / Excluded</th>
                            <th class="px-4 py-3">Filename</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse($exportHistory as $exp)
                            <tr class="hover:bg-slate-50/60">
                                <td class="px-4 py-3 font-semibold text-slate-800">{{ $exp->created_at?->timezone('Asia/Dubai')->format('M d, Y · h:i A') }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $exp->exported_by_name ?: 'Administrator' }}</td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200">{{ $exp->column_template }}</span>
                                    <span class="ms-1 px-2 py-0.5 rounded-md text-[10px] font-bold {{ $exp->export_format === 'sha256' ? 'bg-violet-50 text-violet-700 border border-violet-200' : 'bg-slate-100 text-slate-700 border border-slate-200' }}">{{ strtoupper($exp->export_format) }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="font-black text-emerald-700">{{ number_format($exp->exported_count) }}</span>
                                    <span class="text-[10px] text-slate-500 ms-1">({{ $exp->both_count }} dual · {{ $exp->email_count }} em · {{ $exp->phone_count }} ph)</span>
                                </td>
                                <td class="px-4 py-3 text-[11px] text-slate-600">
                                    Scanned {{ number_format($exp->raw_records_scanned) }} · Merged {{ number_format($exp->duplicates_merged) }} · Excluded {{ number_format($exp->excluded_count) }}
                                </td>
                                <td class="px-4 py-3 font-mono text-[11px] text-slate-500">{{ $exp->filename }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-10 text-center text-slate-500">No Google Ads Customer Match CSV files exported yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <!-- Live CSV Preview Modal -->
    <div x-show="previewOpen" x-cloak style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-xs" @keydown.escape.window="previewOpen = false">
        <div class="w-full max-w-4xl bg-white rounded-3xl shadow-2xl border border-slate-200 overflow-hidden" @click.stop>
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/70">
                <div>
                    <h3 class="text-base font-black text-slate-900 flex items-center gap-2">
                        <i class="bi bi-file-earmark-spreadsheet text-blue-600"></i>
                        Google Ads Customer Match CSV Preview (First 15 Rows)
                    </h3>
                    <p class="text-[11px] text-slate-500 mt-0.5">Exact UTF-8 (no BOM) output ready for Google Ads Audience Manager upload.</p>
                </div>
                <button type="button" @click="previewOpen = false" class="w-9 h-9 rounded-full bg-slate-200/70 hover:bg-slate-200 text-slate-600 flex items-center justify-center cursor-pointer" aria-label="Close Preview">
                    <i class="bi bi-x-lg text-xs"></i>
                </button>
            </div>

            <div class="p-6 space-y-4">
                <template x-if="previewLoading">
                    <div class="py-12 text-center text-xs font-bold text-slate-500">Generating exact Google Ads CSV preview…</div>
                </template>
                <template x-if="!previewLoading && previewError">
                    <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-bold" x-text="previewError"></div>
                </template>
                <template x-if="!previewLoading && previewData">
                    <div class="space-y-3">
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 font-bold">
                                Total Exportable Rows: <strong x-text="previewData.exported_count"></strong>
                            </span>
                            <span class="px-2.5 py-1 rounded-lg bg-blue-50 border border-blue-200 text-blue-800 font-bold">
                                Template: <code x-text="previewData.template"></code>
                            </span>
                            <span class="px-2.5 py-1 rounded-lg bg-violet-50 border border-violet-200 text-violet-800 font-bold">
                                Encoding: <code x-text="previewData.format.toUpperCase()"></code>
                            </span>
                            <span class="px-2.5 py-1 rounded-lg bg-slate-100 border border-slate-200 text-slate-700 font-bold">
                                Duplicates Removed: <strong x-text="previewData.duplicates_merged"></strong>
                            </span>
                        </div>

                        <pre class="p-4 rounded-2xl bg-slate-950 text-emerald-300 text-[11px] font-mono overflow-x-auto max-h-80 leading-relaxed" x-text="previewData.sample_csv"></pre>

                        <div class="flex items-center justify-end gap-2 pt-2">
                            <button type="button" @click="previewOpen = false" class="px-4 py-2 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-700 font-bold text-xs cursor-pointer">Close</button>
                            <a :href="buildUrl(baseExportUrl)" class="inline-flex items-center gap-1.5 px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs shadow-xs transition">
                                <i class="bi bi-download"></i> Download Full Google Ads CSV
                            </a>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>
@endsection
