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
    $templateLabels = [
        'data_manager_9col_ip' => 'Data Manager 9-Col + IP & Timestamps (Email,Phone,Name,Country,Zip,IP,First/Last TS)',
        'data_manager_13col_full' => 'Data Manager 13-Col All Signals (Multi-Key + IP/Timestamps + EU Consent)',
        'full_6col' => 'Full 6-Col (Email,Phone,First Name,Last Name,Country,Zip)',
        'manual_multi_key_8col' => 'Manual Multi-Key 8-Col (Email,Email,Phone,Phone,...)',
        'multi_key_8col' => 'Data Manager Multi-Key 8-Col (Email,Email 2,Phone,Phone 2,...)',
        'data_manager_10col_consent' => 'Data Manager 10-Col (Multi-Key + EU Consent)',
        'email_phone' => 'Email,Phone (Dual Contact)',
        'email_only' => 'Email Only',
        'phone_only' => 'Phone Only (E.164)',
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
    $connections = $connections ?? collect();
    $syncLogs = $syncLogs ?? collect();
    $canManageConnections = $canManageConnections ?? false;
    $googleDataManagerCidrs = $googleDataManagerCidrs ?? [];

    $connectionsPayload = $connections->map(function ($conn) use ($canManageConnections) {
        $f = is_array($conn->filters_json) ? $conn->filters_json : [];
        return [
            'id' => $conn->id,
            'update_url' => route('admin.customer-match.connections.update', $conn->id),
            'name' => $conn->name,
            'google_ads_customer_id' => $conn->formattedCustomerId(),
            'google_ads_account_name' => $conn->google_ads_account_name ?? '',
            'login_customer_id' => $conn->login_customer_id ?? '',
            'audience_list_name' => $conn->audience_list_name ?? '',
            'product_destination_id' => $conn->product_destination_id ?? '',
            'sync_mode' => $conn->sync_mode ?: 'https_pull',
            'basic_auth_username' => $conn->basic_auth_username ?? '',
            'restrict_to_google_cidrs' => (bool) $conn->restrict_to_google_cidrs,
            'csv_template' => $conn->csv_template ?: 'data_manager_9col_ip',
            'csv_format' => $conn->csv_format ?: 'plain',
            'default_ad_user_data_consent' => $conn->default_ad_user_data_consent ?: 'CONSENT_GRANTED',
            'default_ad_personalization_consent' => $conn->default_ad_personalization_consent ?: 'CONSENT_GRANTED',
            'membership_lifespan_days' => (int) ($conn->membership_lifespan_days ?: 540),
            'api_auth_type' => $conn->api_auth_type ?: 'none',
            'oauth_client_id' => $canManageConnections ? ($conn->oauth_client_id ?? '') : '',
            'has_oauth_secret' => $conn->getOauthClientSecret() !== null,
            'has_oauth_refresh' => $conn->getOauthRefreshToken() !== null,
            'has_service_account' => $conn->getServiceAccountJson() !== null,
            'auto_sync_enabled' => (bool) $conn->auto_sync_enabled,
            'sync_frequency' => $conn->sync_frequency ?: 'daily',
            'auto_push_removals' => (bool) $conn->auto_push_removals,
            'conn_sources' => $f['sources'] ?? ['booking', 'incomplete_booking', 'whatsapp_lead'],
            'conn_booking_statuses' => $f['booking_statuses'] ?? [],
            'conn_whatsapp_statuses' => $f['whatsapp_statuses'] ?? [],
            'conn_identifier_mode' => $f['identifier_mode'] ?? 'any',
            'conn_tour_id' => ! empty($f['tour_id']) ? (string) $f['tour_id'] : '',
            'conn_exclude_test_and_internal' => (bool) ($f['exclude_test_and_internal'] ?? true),
            'conn_respect_suppressions' => (bool) ($f['respect_suppressions'] ?? true),
            'conn_exclude_eea' => (bool) ($f['exclude_eea'] ?? false),
            'conn_only_gclid' => (bool) ($f['only_gclid'] ?? false),
        ];
    })->keyBy('id');
@endphp

<div class="space-y-6"
     x-data="{
         exportTemplate: 'email_phone',
         exportFormat: 'plain',
         metaFormat: 'plain',
         showGuide: false,
         showCidrs: false,
         copiedField: '',
         revealedPasswords: {},
         previewOpen: false,
         previewLoading: false,
         previewError: '',
         previewData: null,
         feedTestOpen: false,
         feedTestLoading: false,
         feedTestError: '',
         feedTestData: null,
         connModalOpen: false,
         connEditMode: false,
         connFormAction: @js(route('admin.customer-match.connections.store')),
         connectionsMap: @js($connectionsPayload),
         connForm: {
             name: 'Primary Customer List — All Bookings, Drafts & WhatsApp Leads',
             google_ads_customer_id: '239-224-5533',
             google_ads_account_name: 'Dunes Discovery Tourism LLC',
             login_customer_id: '',
             audience_list_name: 'DDT - All Bookings & WhatsApp Leads (Auto-Sync)',
             product_destination_id: '',
             sync_mode: 'https_pull',
             basic_auth_username: 'ddt_gads_2392245533',
             basic_auth_password: '',
             restrict_to_google_cidrs: false,
             csv_template: 'data_manager_9col_ip',
             csv_format: 'plain',
             default_ad_user_data_consent: 'CONSENT_GRANTED',
             default_ad_personalization_consent: 'CONSENT_GRANTED',
             membership_lifespan_days: 540,
             api_auth_type: 'none',
             oauth_client_id: '',
             oauth_client_secret: '',
             oauth_refresh_token: '',
             service_account_json: '',
             has_oauth_secret: false,
             has_oauth_refresh: false,
             has_service_account: false,
             auto_sync_enabled: true,
             sync_frequency: 'daily',
             auto_push_removals: true,
             conn_sources: ['booking', 'incomplete_booking', 'whatsapp_lead'],
             conn_booking_statuses: [],
             conn_whatsapp_statuses: [],
             conn_identifier_mode: 'any',
             conn_tour_id: '',
             conn_exclude_test_and_internal: true,
             conn_respect_suppressions: true,
             conn_exclude_eea: false,
             conn_only_gclid: false
         },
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
         async copyText(val, key) {
             try {
                 await navigator.clipboard.writeText(val);
                 this.copiedField = key;
                 setTimeout(() => { if (this.copiedField === key) this.copiedField = ''; }, 2200);
             } catch (e) {}
         },
         togglePassword(id) {
             this.revealedPasswords[id] = !this.revealedPasswords[id];
         },
         openCreateConnection() {
             this.connEditMode = false;
             this.connFormAction = @js(route('admin.customer-match.connections.store'));
             this.connForm = {
                 name: 'Google Ads Customer Match — Segmented Audience',
                 google_ads_customer_id: '239-224-5533',
                 google_ads_account_name: 'Dunes Discovery Tourism LLC',
                 login_customer_id: '',
                 audience_list_name: 'DDT - Segmented Customer List',
                 product_destination_id: '',
                 sync_mode: 'https_pull',
                 basic_auth_username: 'ddt_gads_2392245533',
                 basic_auth_password: '',
                 restrict_to_google_cidrs: false,
                 csv_template: 'data_manager_9col_ip',
                 csv_format: 'plain',
                 default_ad_user_data_consent: 'CONSENT_GRANTED',
                 default_ad_personalization_consent: 'CONSENT_GRANTED',
                 membership_lifespan_days: 540,
                 api_auth_type: 'none',
                 oauth_client_id: '',
                 oauth_client_secret: '',
                 oauth_refresh_token: '',
                 service_account_json: '',
                 has_oauth_secret: false,
                 has_oauth_refresh: false,
                 has_service_account: false,
                 auto_sync_enabled: true,
                 sync_frequency: 'daily',
                 auto_push_removals: true,
                 conn_sources: ['booking', 'incomplete_booking', 'whatsapp_lead'],
                 conn_booking_statuses: [],
                 conn_whatsapp_statuses: [],
                 conn_identifier_mode: 'any',
                 conn_tour_id: '',
                 conn_exclude_test_and_internal: true,
                 conn_respect_suppressions: true,
                 conn_exclude_eea: false,
                 conn_only_gclid: false
             };
             this.connModalOpen = true;
         },
         openEditConnection(id) {
             const existing = this.connectionsMap[id];
             if (!existing) return;
             this.connEditMode = true;
             this.connFormAction = existing.update_url;
             this.connForm = JSON.parse(JSON.stringify(existing));
             this.connForm.basic_auth_password = '';
             this.connForm.oauth_client_secret = '';
             this.connForm.oauth_refresh_token = '';
             this.connForm.service_account_json = '';
             this.connModalOpen = true;
         },
         async runFeedSelfTest(testUrl) {
             this.feedTestOpen = true;
             this.feedTestLoading = true;
             this.feedTestError = '';
             this.feedTestData = null;
             try {
                 const res = await fetch(testUrl, {
                     method: 'POST',
                     headers: {
                         'Accept': 'application/json',
                         'X-Requested-With': 'XMLHttpRequest',
                         'X-CSRF-TOKEN': @js(csrf_token())
                     }
                 });
                 if (!res.ok) throw new Error('HTTP ' + res.status);
                 this.feedTestData = await res.json();
             } catch (err) {
                 this.feedTestError = 'Unable to verify HTTPS feed right now. Please try again.';
             } finally {
                 this.feedTestLoading = false;
             }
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
                @if($connections->where('is_active', true)->count() > 0)
                    <a href="{{ route('admin.customer-match.index', array_merge($currentQuery, ['tab' => 'connections'])) }}"
                       class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100 transition inline-flex items-center gap-1">
                        <i class="bi bi-broadcast-pin"></i>
                        {{ $connections->where('is_active', true)->count() }} Auto-Sync Data Source(s) Active
                    </a>
                @endif
            </div>
            <p class="text-xs text-slate-500 mt-1">
                Transitively deduplicated, multi-key normalized (E.164 Phone &amp; Gmail-canonical Email), automated Google Ads Data Manager <strong>HTTPS</strong> &amp; <strong>API v1</strong> audience sync across Bookings (all statuses), Incomplete Drafts, and WhatsApp Leads.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 bg-white border border-slate-200/90 rounded-2xl p-2 shadow-xs">
            <select id="cmExportTemplate" name="export_template" x-model="exportTemplate" aria-label="Google Ads CSV Template" class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-800 outline-hidden focus:border-primary">
                <option value="email_phone">Email,Phone (Recommended Manual — Zero Warnings)</option>
                <option value="data_manager_9col_ip">Data Manager 9-Col (+IP Address &amp; First/Last Timestamps)</option>
                <option value="data_manager_13col_full">Data Manager 13-Col (Multi-Key + IP/Timestamps + EU Consent)</option>
                <option value="full_6col">Full 6-Col (Email,Phone,First Name,Last Name,Country,Zip)</option>
                <option value="manual_multi_key_8col">Manual Multi-Key 8-Col (Email,Email,Phone,Phone,...)</option>
                <option value="multi_key_8col">Data Manager Multi-Key 8-Col (+Email 2, +Phone 2)</option>
                <option value="data_manager_10col_consent">Data Manager 10-Col (Multi-Key + EU Consent)</option>
                <option value="email_only">Email Only</option>
                <option value="phone_only">Phone Only (E.164)</option>
            </select>
            <select id="cmExportFormat" name="export_format" x-model="exportFormat" aria-label="CSV Encoding Format" class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-800 outline-hidden focus:border-primary">
                <option value="plain">Plain Text (Google Smart Hash)</option>
                <option value="sha256">Pre-Hashed SHA-256 (Hex · Country/Zip/IP Plain)</option>
                <option value="sha256_base64">Pre-Hashed SHA-256 (Base64 · Country/Zip/IP Plain)</option>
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
    @if($errors->any())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-800 space-y-1">
            @foreach($errors->all() as $err)
                <div class="flex items-center gap-2"><i class="bi bi-exclamation-circle-fill text-rose-600"></i> <span>{{ $err }}</span></div>
            @endforeach
        </div>
    @endif

    <!-- Automated Google Ads Data Manager Connection Strip -->
    <div class="rounded-2xl border border-blue-200 bg-gradient-to-r from-blue-50/80 via-white to-indigo-50/60 p-4 sm:p-5 shadow-xs">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="space-y-1 max-w-3xl">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-blue-600 text-white shadow-2xs">
                        <i class="bi bi-arrow-repeat"></i> Automated Google Ads Data Source Sync
                    </span>
                    <span class="text-xs font-black text-slate-800">
                        Recommended Option in Google Ads: <code class="px-1.5 py-0.5 rounded bg-blue-100 text-blue-800">Connect a new product → HTTPS</code> (or Direct Data Manager API v1 Push)
                    </span>
                </div>
                <p class="text-[11px] text-slate-600 leading-relaxed">
                    Connect Google Ads directly to your live, HTTP Basic-Auth protected <code>.csv</code> Data Source endpoint (all <strong>27 Google Data Manager IPv4 CIDRs</strong> pre-allowlisted) for zero-maintenance Daily automated pulls — or configure Direct <strong>Google Data Manager API v1</strong> push (<code>audienceMembers:ingest</code> &amp; instant opt-out <code>:remove</code>).
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <a href="{{ route('admin.customer-match.index', array_merge($currentQuery, ['tab' => 'connections'])) }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-blue-200 bg-white hover:bg-blue-50 text-blue-700 text-xs font-extrabold transition">
                    <i class="bi bi-hdd-network"></i>
                    <span>Open Connected Data Sources ({{ $connections->count() }})</span>
                </a>
                @if($canManageConnections)
                    <button type="button" @click="openCreateConnection()"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-extrabold shadow-xs transition cursor-pointer">
                        <i class="bi bi-plus-lg"></i>
                        <span>Connect Google Ads Account</span>
                    </button>
                @endif
            </div>
        </div>
    </div>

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
                        UTF-8 (No BOM) · Zero Duplicates · Multi-Key Email/Phone Graph · Strict E.164 &amp; Gmail Canonicalization
                    </span>
                </div>
                <p class="text-[11px] text-slate-600 leading-relaxed">
                    Google Ads requires at least <strong>100 active matched users</strong> before a Customer Match segment actively serves on Search/YouTube/Display (connecting via <strong>HTTPS Data Source</strong> automatically grows your list daily as new Bookings, Drafts, and WhatsApp Leads arrive).
                    @if($stats['eea_count'] > 0)
                        <strong>{{ number_format($stats['eea_count']) }}</strong> contact(s) resolve to EEA/UK countries — confirm Google's EU User Consent Policy (<code>ad_user_data</code> &amp; <code>ad_personalization</code>) during setup, or enable <em>Exclude EEA/UK</em> on a segmented Data Source.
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
                    <span x-text="showGuide ? 'Hide Setup Steps' : 'Google Ads Setup Guide'"></span>
                </button>
            </div>
        </div>

        <!-- Collapsible Setup Guide (HTTPS Auto-Sync + Manual CSV) -->
        <div x-show="showGuide" x-collapse style="display: none;" class="mt-4 pt-4 border-t border-slate-200/80 grid grid-cols-1 md:grid-cols-4 gap-3 text-[11px] text-slate-700">
            <div class="p-3 rounded-xl bg-white border border-slate-200/80">
                <div class="font-black text-blue-700 mb-1">1. Select HTTPS in Google Ads</div>
                <p>In Google Ads (<strong>239-224-5533</strong>) → <strong>New customer list</strong> → <strong>Connect a new product</strong>, click the <strong>HTTPS</strong> tile, check the Customer Match policy box, and click <strong>Continue</strong>.</p>
            </div>
            <div class="p-3 rounded-xl bg-white border border-slate-200/80">
                <div class="font-black text-blue-700 mb-1">2. Paste Feed URL &amp; Basic Auth</div>
                <p>Open the <strong>Data Sources &amp; Auto-Sync</strong> tab below and copy-paste your dedicated <code>https://.../customer-match/*.csv</code> URL, <strong>Username</strong>, and <strong>Password</strong> into Google Ads.</p>
            </div>
            <div class="p-3 rounded-xl bg-white border border-slate-200/80">
                <div class="font-black text-blue-700 mb-1">3. 9-Field Smart-Hash Mapping</div>
                <p>Maps all 9 Google Data Manager fields: <code>Email</code>, <code>Phone</code>, <code>IP Address</code>, <code>First Name</code>, <code>Last Name</code>, <code>Country</code>, <code>Zip</code>, and <code>First/Last Timestamp From IP Address</code> (EEA/UK/CH IPs auto-omitted).</p>
            </div>
            <div class="p-3 rounded-xl bg-white border border-slate-200/80">
                <div class="font-black text-blue-700 mb-1">4. Set Daily Automated Schedule</div>
                <p>Choose <strong>Daily</strong> schedule (<code>Asia/Dubai</code>) with <strong>540-day</strong> membership duration and save. Google Ads will pull fresh deduplicated leads &amp; bookings every day automatically.</p>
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
            <div class="text-[11px] text-slate-500 mt-1">Unified across email, phone &amp; CRM</div>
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
            <div class="text-[11px] text-slate-500 mt-1">GCLID: <strong class="text-slate-700">{{ number_format($stats['gclid_count']) }}</strong> · Public IP: <strong class="text-slate-700">{{ number_format($stats['with_ip_count'] ?? 0) }}</strong> · ISO: {{ number_format($stats['with_country_count']) }}</div>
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
                <select id="cmMetaFormat" name="meta_format" x-model="metaFormat" aria-label="Meta Audience Encoding" class="rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-[11px] font-bold text-slate-700 outline-hidden focus:border-indigo-500">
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
                    <div class="block text-[11px] font-black uppercase tracking-wider text-slate-500 mb-2">Included CMS Data Sources</div>
                    <div class="flex flex-wrap gap-2">
                        @foreach($sourceLabels as $srcKey => $meta)
                            <label for="cmSrc_{{ $srcKey }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border text-xs font-bold cursor-pointer transition {{ in_array($srcKey, $selectedSources, true) ? 'border-primary bg-primary/10 text-primary' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}">
                                <input type="checkbox" id="cmSrc_{{ $srcKey }}" name="sources[]" value="{{ $srcKey }}" {{ in_array($srcKey, $selectedSources, true) ? 'checked' : '' }} class="rounded border-slate-300 text-primary focus:ring-primary/30">
                                <span>{{ $meta['label'] }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="lg:col-span-4">
                    <div class="block text-[11px] font-black uppercase tracking-wider text-slate-500 mb-2">Booking Statuses <span class="font-normal text-slate-400">(Empty = All)</span></div>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach($availableBookingStatuses as $bStatus)
                            <label for="cmBkSt_{{ $bStatus }}" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border text-[11px] font-bold capitalize cursor-pointer {{ in_array($bStatus, $selectedBookingStatuses, true) ? 'border-emerald-400 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-50 text-slate-600 hover:bg-white' }}">
                                <input type="checkbox" id="cmBkSt_{{ $bStatus }}" name="booking_statuses[]" value="{{ $bStatus }}" {{ in_array($bStatus, $selectedBookingStatuses, true) ? 'checked' : '' }} class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-300 w-3.5 h-3.5">
                                <span>{{ $bStatus === 'draft' ? 'Incomplete (Draft)' : $bStatus }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="lg:col-span-3">
                    <div class="block text-[11px] font-black uppercase tracking-wider text-slate-500 mb-2">WhatsApp Statuses <span class="font-normal text-slate-400">(Empty = All)</span></div>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach($availableWhatsappStatuses as $wStatus)
                            <label for="cmWaSt_{{ $wStatus }}" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border text-[11px] font-bold capitalize cursor-pointer {{ in_array($wStatus, $selectedWaStatuses, true) ? 'border-teal-400 bg-teal-50 text-teal-800' : 'border-slate-200 bg-slate-50 text-slate-600 hover:bg-white' }}">
                                <input type="checkbox" id="cmWaSt_{{ $wStatus }}" name="whatsapp_statuses[]" value="{{ $wStatus }}" {{ in_array($wStatus, $selectedWaStatuses, true) ? 'checked' : '' }} class="rounded border-slate-300 text-teal-600 focus:ring-teal-300 w-3.5 h-3.5">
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
                    <label for="cmExclTest" class="inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" id="cmExclTest" name="exclude_test_and_internal" value="1" {{ $filters['exclude_test_and_internal'] ? 'checked' : '' }} class="rounded border-slate-300 text-primary focus:ring-primary/30">
                        <span>Exclude Internal, Synthetic QA &amp; Staff IPs</span>
                    </label>
                    <label for="cmRespSup" class="inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" id="cmRespSup" name="respect_suppressions" value="1" {{ $filters['respect_suppressions'] ? 'checked' : '' }} class="rounded border-slate-300 text-primary focus:ring-primary/30">
                        <span>Apply Manual Suppressions ({{ $suppressions->count() }})</span>
                    </label>
                    <label for="cmExclEea" class="inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" id="cmExclEea" name="exclude_eea" value="1" {{ $filters['exclude_eea'] ? 'checked' : '' }} class="rounded border-slate-300 text-primary focus:ring-primary/30">
                        <span>Exclude EEA / UK Countries</span>
                    </label>
                    <label for="cmOnlyGclid" class="inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" id="cmOnlyGclid" name="only_gclid" value="1" {{ $filters['only_gclid'] ? 'checked' : '' }} class="rounded border-slate-300 text-primary focus:ring-primary/30">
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

            <a href="{{ route('admin.customer-match.index', array_merge($currentQuery, ['tab' => 'connections'])) }}"
               class="px-4 py-2.5 text-xs font-extrabold rounded-t-xl border-b-2 transition inline-flex items-center gap-2 {{ $activeTab === 'connections' ? 'border-indigo-600 text-indigo-700 bg-white' : 'border-transparent text-slate-600 hover:text-slate-900' }}">
                <i class="bi bi-hdd-network"></i>
                <span>Data Sources &amp; Auto-Sync</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ $activeTab === 'connections' ? 'bg-indigo-100 text-indigo-700' : 'bg-slate-200 text-slate-700' }}">{{ number_format($connections->count()) }}</span>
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
                                    <div class="text-[11px] text-slate-400 font-mono flex flex-wrap gap-1 mt-0.5">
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
                                            @if(!empty($c['secondary_email']))
                                                <span class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 font-sans font-bold text-[9px]" title="{{ $c['secondary_email'] }}">+1 email</span>
                                            @endif
                                        </div>
                                    @endif
                                    @if($c['phone'])
                                        <div class="text-slate-800 flex items-center gap-1.5">
                                            <i class="bi bi-telephone-fill text-emerald-500"></i>
                                            <span>{{ $c['phone'] }}</span>
                                            @if(!empty($c['secondary_phone']))
                                                <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 font-sans font-bold text-[9px]" title="{{ $c['secondary_phone'] }}">+1 phone</span>
                                            @endif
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
                                    @if(!empty($c['ip_address']))
                                        <div class="text-[10px] font-mono text-slate-500 mt-1" title="First: {{ $c['first_ip_timestamp'] ?? '—' }} · Last: {{ $c['last_ip_timestamp'] ?? '—' }}">
                                            <i class="bi bi-globe2 text-blue-500"></i> {{ $c['ip_address'] }}
                                        </div>
                                    @elseif(!empty($c['is_ip_restricted']))
                                        <div class="text-[10px] text-amber-700 mt-1" title="IP & timestamps automatically omitted per Google EEA/UK/Switzerland policy">
                                            IP omitted (EEA/UK/CH)
                                        </div>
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
                                    <form action="{{ route('admin.customer-match.suppressions.store') }}" method="POST" class="inline" data-confirm="Suppress this contact from all future Google Ads Customer Match exports?">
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

        <!-- TAB 2: CONNECTED GOOGLE ADS ACCOUNTS & AUTOMATED DATA SOURCES -->
        @if($activeTab === 'connections')
            <div class="p-5 space-y-6">
                <!-- Header & Step-by-Step Google Ads HTTPS Instructions -->
                <div class="rounded-2xl border border-indigo-200 bg-indigo-50/40 p-4 sm:p-5 space-y-3">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                        <div>
                            <h2 class="text-sm font-black text-slate-900 flex items-center gap-2">
                                <i class="bi bi-google text-blue-600"></i>
                                Connected Google Ads Accounts &amp; Automated Customer Match Data Sources
                            </h2>
                            <p class="text-[11px] text-slate-600 mt-0.5">
                                In Google Ads (<strong>New customer list → Connect a new product</strong>), choose <strong>HTTPS</strong> and paste the URL, Username, and Password below for zero-maintenance Daily auto-sync — or enable Direct <strong>Google Data Manager API v1</strong> push per account.
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <button type="button" @click="showCidrs = !showCidrs"
                                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold transition cursor-pointer">
                                <i class="bi bi-shield-check text-emerald-600"></i>
                                <span x-text="showCidrs ? 'Hide 27 Google CIDRs' : '27 Allowlisted Google CIDRs'"></span>
                            </button>
                            @if($canManageConnections)
                                <button type="button" @click="openCreateConnection()"
                                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-extrabold shadow-xs transition cursor-pointer">
                                    <i class="bi bi-plus-lg"></i>
                                    <span>Add Google Ads Account / Audience</span>
                                </button>
                            @endif
                        </div>
                    </div>

                    <div x-show="showCidrs" x-collapse style="display: none;" class="pt-3 border-t border-indigo-200/70">
                        <div class="text-[11px] font-bold text-slate-700 mb-2">
                            All 27 official Google Ads Data Manager IPv4 CIDR ranges are pre-allowlisted in your firewall for <code>/feeds/google-ads/customer-match/*.csv</code>:
                        </div>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($googleDataManagerCidrs as $cidr)
                                <code class="px-2 py-0.5 rounded bg-white border border-slate-200 text-[10px] font-mono text-slate-700">{{ $cidr }}</code>
                            @endforeach
                        </div>
                    </div>
                </div>

                <!-- Connection Cards -->
                <div class="space-y-4">
                    @forelse($connections as $conn)
                        @php
                            $connFilters = is_array($conn->filters_json) ? $conn->filters_json : [];
                            $connSources = $connFilters['sources'] ?? ['booking', 'incomplete_booking', 'whatsapp_lead'];
                            $plainBasicPass = $canManageConnections ? ($conn->getBasicAuthPassword() ?? '') : '';
                            $feedUrl = $conn->feedUrl();
                        @endphp
                        <div class="rounded-2xl border {{ $conn->is_active ? 'border-slate-200 bg-white' : 'border-slate-200/70 bg-slate-50/70 opacity-80' }} p-5 shadow-xs space-y-4">
                            <!-- Card Top Header -->
                            <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-3">
                                <div class="space-y-1">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold {{ $conn->is_active ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : 'bg-slate-200 text-slate-700' }}">
                                            {{ $conn->is_active ? 'ACTIVE' : 'PAUSED' }}
                                        </span>
                                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-blue-50 text-blue-700 border border-blue-200 font-mono">
                                            Account {{ $conn->formattedCustomerId() }}
                                        </span>
                                        @if($conn->google_ads_account_name)
                                            <span class="text-xs font-bold text-slate-600">{{ $conn->google_ads_account_name }}</span>
                                        @endif
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                            @if($conn->sync_mode === 'hybrid')
                                                Hybrid (HTTPS Pull + API v1 Push)
                                            @elseif($conn->sync_mode === 'api_push')
                                                Direct Data Manager API v1 Push
                                            @else
                                                Google Ads Data Manager · HTTPS Pull
                                            @endif
                                        </span>
                                        @if($conn->restrict_to_google_cidrs)
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-50 text-amber-800 border border-amber-200">
                                                Locked to 27 Google CIDRs
                                            </span>
                                        @endif
                                    </div>
                                    <h3 class="text-base font-black text-slate-900">{{ $conn->name }}</h3>
                                    <div class="flex flex-wrap items-center gap-2 text-[11px] text-slate-500">
                                        @if($conn->audience_list_name)
                                            <span>Target Segment: <strong class="text-slate-700">{{ $conn->audience_list_name }}</strong></span>
                                            <span>·</span>
                                        @endif
                                        @if($conn->product_destination_id)
                                            <span>UserList ID: <code class="text-slate-800 font-bold">{{ $conn->product_destination_id }}</code></span>
                                            <span>·</span>
                                        @endif
                                        <span>Schema: <strong class="text-slate-700">{{ $templateLabels[$conn->csv_template] ?? $conn->csv_template }}</strong> ({{ strtoupper($conn->csv_format) }})</span>
                                        <span>·</span>
                                        <span>Lifespan: <strong>{{ $conn->membership_lifespan_days }} days</strong></span>
                                    </div>
                                </div>

                                @if($canManageConnections)
                                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                                        @if($conn->hasHttpsPullEnabled())
                                            <button type="button"
                                                    @click="runFeedSelfTest(@js(route('admin.customer-match.connections.test-feed', $conn->id)))"
                                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-extrabold transition cursor-pointer">
                                                <i class="bi bi-check2-circle"></i> Test HTTPS Feed
                                            </button>
                                        @endif

                                        @if($conn->hasApiPushEnabled() && $conn->hasApiCredentialsConfigured())
                                            <form action="{{ route('admin.customer-match.connections.push', $conn->id) }}" method="POST" class="inline">
                                                @csrf
                                                <input type="hidden" name="validate_only" value="1">
                                                <button type="submit" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl border border-blue-200 bg-blue-50 hover:bg-blue-100 text-blue-800 text-xs font-bold transition cursor-pointer" title="Dry-run validate payload against Google Data Manager API v1">
                                                    <i class="bi bi-shield-check"></i> Validate API
                                                </button>
                                            </form>
                                            <form action="{{ route('admin.customer-match.connections.push', $conn->id) }}" method="POST" class="inline">
                                                @csrf
                                                <button type="submit" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-extrabold shadow-2xs transition cursor-pointer">
                                                    <i class="bi bi-cloud-arrow-up-fill"></i> Push to Google Now
                                                </button>
                                            </form>
                                            @if($conn->last_request_id)
                                                <form action="{{ route('admin.customer-match.connections.check-status', $conn->id) }}" method="POST" class="inline">
                                                    @csrf
                                                    <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl border border-slate-200 hover:bg-slate-100 text-slate-700 text-xs font-bold transition cursor-pointer" title="Check Google ingestion diagnostics for {{ $conn->last_request_id }}">
                                                        <i class="bi bi-activity"></i> Status
                                                    </button>
                                                </form>
                                            @endif
                                        @endif

                                        <button type="button" @click="openEditConnection({{ $conn->id }})"
                                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl border border-slate-200 hover:bg-slate-100 text-slate-700 text-xs font-bold transition cursor-pointer">
                                            <i class="bi bi-sliders"></i> Configure
                                        </button>

                                        <form action="{{ route('admin.customer-match.connections.toggle', $conn->id) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl border border-slate-200 hover:bg-slate-100 text-slate-600 text-xs font-bold transition cursor-pointer">
                                                <i class="bi {{ $conn->is_active ? 'bi-pause-fill' : 'bi-play-fill' }}"></i>
                                                {{ $conn->is_active ? 'Pause' : 'Resume' }}
                                            </button>
                                        </form>

                                        <form action="{{ route('admin.customer-match.connections.destroy', $conn->id) }}" method="POST" class="inline" data-confirm="Delete this Google Ads Data Source connection permanently?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl border border-rose-200 hover:bg-rose-50 text-rose-600 text-xs font-bold transition cursor-pointer" aria-label="Delete Connection">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                @endif
                            </div>

                            <!-- HTTPS Credentials Copy Grid (Only for Authorized Connection Managers) -->
                            @if($canManageConnections && $conn->hasHttpsPullEnabled())
                                <div class="grid grid-cols-1 lg:grid-cols-12 gap-3 p-3.5 rounded-2xl bg-slate-50 border border-slate-200/90">
                                    <div class="lg:col-span-6">
                                        <div class="text-[10px] font-black uppercase tracking-wider text-slate-500 mb-1">
                                            1. Google Ads HTTPS File URL (Paste into Google Ads → HTTPS → URL)
                                        </div>
                                        <div class="flex items-center gap-1.5">
                                            <input type="text" id="feedUrl_{{ $conn->id }}" name="feed_url_display_{{ $conn->id }}" readonly value="{{ $feedUrl }}" aria-label="HTTPS Feed URL" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-1.5 font-mono text-[11px] text-slate-800">
                                            <button type="button" @click="copyText(@js($feedUrl), 'url_{{ $conn->id }}')" class="px-3 py-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-[11px] font-bold shrink-0 cursor-pointer">
                                                <span x-text="copiedField === 'url_{{ $conn->id }}' ? 'Copied!' : 'Copy URL'"></span>
                                            </button>
                                        </div>
                                    </div>

                                    <div class="lg:col-span-3">
                                        <div class="text-[10px] font-black uppercase tracking-wider text-slate-500 mb-1">
                                            2. Basic Auth Username
                                        </div>
                                        <div class="flex items-center gap-1.5">
                                            <input type="text" id="feedUser_{{ $conn->id }}" name="feed_user_display_{{ $conn->id }}" readonly value="{{ $conn->basic_auth_username }}" aria-label="Basic Auth Username" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-1.5 font-mono text-[11px] text-slate-800">
                                            <button type="button" @click="copyText(@js($conn->basic_auth_username), 'user_{{ $conn->id }}')" class="px-2.5 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 text-[11px] font-bold shrink-0 cursor-pointer">
                                                <span x-text="copiedField === 'user_{{ $conn->id }}' ? 'Copied!' : 'Copy'"></span>
                                            </button>
                                        </div>
                                    </div>

                                    <div class="lg:col-span-3">
                                        <div class="text-[10px] font-black uppercase tracking-wider text-slate-500 mb-1 flex items-center justify-between">
                                            <span>3. Basic Auth Password</span>
                                            <form action="{{ route('admin.customer-match.connections.rotate-password', $conn->id) }}" method="POST" class="inline" data-confirm="Rotate HTTP Basic Auth password? Update Google Ads Data Manager afterward if already connected.">
                                                @csrf
                                                <button type="submit" class="text-[10px] font-bold text-indigo-600 hover:underline cursor-pointer">Rotate</button>
                                            </form>
                                        </div>
                                        <div class="flex items-center gap-1.5">
                                            <input :type="revealedPasswords[{{ $conn->id }}] ? 'text' : 'password'"
                                                   id="feedPass_{{ $conn->id }}"
                                                   name="feed_pass_display_{{ $conn->id }}"
                                                   readonly
                                                   value="{{ $plainBasicPass }}"
                                                   aria-label="Basic Auth Password"
                                                   class="w-full rounded-xl border border-slate-200 bg-white px-3 py-1.5 font-mono text-[11px] text-slate-800">
                                            <button type="button" @click="togglePassword({{ $conn->id }})" class="px-2 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-slate-600 text-[11px] cursor-pointer" aria-label="Show or Hide Password">
                                                <i class="bi" :class="revealedPasswords[{{ $conn->id }}] ? 'bi-eye-slash' : 'bi-eye'"></i>
                                            </button>
                                            <button type="button" @click="copyText(@js($plainBasicPass), 'pass_{{ $conn->id }}')" class="px-2.5 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 text-[11px] font-bold shrink-0 cursor-pointer">
                                                <span x-text="copiedField === 'pass_{{ $conn->id }}' ? 'Copied!' : 'Copy'"></span>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            @endif

                            <!-- Telemetry & Scope Footer -->
                            <div class="flex flex-col md:flex-row md:items-center justify-between gap-2 pt-2 border-t border-slate-100 text-[11px] text-slate-600">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="font-bold text-slate-500">Included Sources:</span>
                                    @foreach($connSources as $sKey)
                                        @php $m = $sourceLabels[$sKey] ?? ['label' => ucfirst($sKey), 'badge' => 'bg-slate-100 text-slate-700 border-slate-200']; @endphp
                                        <span class="px-2 py-0.5 rounded-md text-[10px] font-bold border {{ $m['badge'] }}">{{ $m['label'] }}</span>
                                    @endforeach
                                    <span class="ms-1 text-slate-400">·</span>
                                    <span>Ready Contacts: <strong class="text-emerald-700">{{ number_format($conn->last_synced_count) }}</strong> ({{ $conn->last_both_count }} dual · {{ $conn->last_email_count }} em · {{ $conn->last_phone_count }} ph)</span>
                                </div>

                                <div class="flex flex-wrap items-center gap-3 text-[11px]">
                                    <span>
                                        Last Google HTTPS Pull:
                                        @if($conn->last_pulled_at)
                                            <strong class="text-slate-800">{{ $conn->last_pulled_at->timezone('Asia/Dubai')->format('M d, H:i') }}</strong>
                                            ({{ $conn->total_pull_count }}x)
                                            @if($conn->last_pulled_from_google_cidr)
                                                <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[9px] font-extrabold">Google CIDR</span>
                                            @endif
                                        @else
                                            <span class="text-slate-400">Awaiting first Google pull</span>
                                        @endif
                                    </span>
                                    @if($conn->hasApiPushEnabled())
                                        <span>
                                            Last API v1 Push:
                                            <strong class="text-slate-800">{{ $conn->last_pushed_at ? $conn->last_pushed_at->timezone('Asia/Dubai')->format('M d, H:i') : 'Never' }}</strong>
                                        </span>
                                    @endif
                                </div>
                            </div>
                            @if($conn->last_sync_message)
                                <div class="text-[11px] px-3 py-1.5 rounded-xl {{ $conn->last_sync_status === 'error' || $conn->last_sync_status === 'auth_failed' ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-slate-50 text-slate-600 border border-slate-200/70' }}">
                                    <strong class="uppercase text-[10px]">{{ $conn->last_sync_status }}:</strong> {{ $conn->last_sync_message }}
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="p-10 text-center rounded-2xl border border-dashed border-slate-300 text-slate-500">
                            <i class="bi bi-hdd-network text-3xl text-slate-300 block mb-2"></i>
                            <div class="font-bold text-slate-700">No Google Ads Data Source connections configured yet.</div>
                            @if($canManageConnections)
                                <button type="button" @click="openCreateConnection()" class="mt-3 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-extrabold cursor-pointer">
                                    <i class="bi bi-plus-lg"></i> Connect First Google Ads Account
                                </button>
                            @endif
                        </div>
                    @endforelse
                </div>

                <!-- Automated Sync & Pull Audit Trail -->
                <div class="space-y-2 pt-2">
                    <h3 class="text-xs font-black uppercase tracking-wider text-slate-500">Recent Automated HTTPS Pulls &amp; API v1 Sync Audit Logs</h3>
                    <div class="overflow-x-auto rounded-2xl border border-slate-200">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-black uppercase tracking-wider text-slate-500">
                                    <th class="px-4 py-2.5">Timestamp (Dubai)</th>
                                    <th class="px-4 py-2.5">Data Source</th>
                                    <th class="px-4 py-2.5">Direction</th>
                                    <th class="px-4 py-2.5">Status</th>
                                    <th class="px-4 py-2.5">Contacts</th>
                                    <th class="px-4 py-2.5">Client IP / Request ID</th>
                                    <th class="px-4 py-2.5">Details</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-xs">
                                @forelse($syncLogs as $log)
                                    <tr class="hover:bg-slate-50/70">
                                        <td class="px-4 py-2.5 font-semibold text-slate-800 whitespace-nowrap">
                                            {{ $log->created_at?->timezone('Asia/Dubai')->format('M d, Y · H:i:s') }}
                                        </td>
                                        <td class="px-4 py-2.5 text-slate-700 font-bold">
                                            {{ $log->connection?->name ?: ('Connection #'.$log->connection_id) }}
                                        </td>
                                        <td class="px-4 py-2.5 font-mono text-[11px] text-slate-600">{{ $log->direction }}</td>
                                        <td class="px-4 py-2.5">
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold {{ $log->status === 'success' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200' }}">
                                                {{ strtoupper($log->status) }} (HTTP {{ $log->http_status }})
                                            </span>
                                        </td>
                                        <td class="px-4 py-2.5 font-bold text-slate-800">
                                            {{ number_format($log->records_total) }}
                                            <span class="text-[10px] font-normal text-slate-400">({{ $log->duration_ms }}ms)</span>
                                        </td>
                                        <td class="px-4 py-2.5 font-mono text-[11px] text-slate-600">
                                            @if($log->client_ip)
                                                {{ $log->client_ip }}
                                                @if($log->matched_google_cidr)
                                                    <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 font-sans font-bold text-[9px]">Google CIDR</span>
                                                @endif
                                            @elseif($log->google_request_id)
                                                {{ $log->google_request_id }}
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="px-4 py-2.5 text-[11px] text-slate-600">{{ $log->message }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="px-6 py-8 text-center text-slate-500">
                                            No automated HTTPS pulls or API sync events recorded yet. Click <strong>Test HTTPS Feed</strong> above to run a live verification.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif

        <!-- TAB 3: EXCLUDED / INADEQUATE DIAGNOSTICS -->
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

        <!-- TAB 4: MANUAL SUPPRESSIONS / OPT-OUTS -->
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
                    Only a one-way SHA-256 hash and masked preview are stored. Suppressing either an email or phone automatically excludes the entire deduplicated identity cluster from all HTTPS feeds and pushes immediate removal to configured API v1 destinations.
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

        <!-- TAB 5: EXPORT HISTORY -->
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

    <!-- Live HTTPS Data Source Self-Test Modal -->
    <div x-show="feedTestOpen" x-cloak style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-xs" @keydown.escape.window="feedTestOpen = false">
        <div class="w-full max-w-4xl bg-white rounded-3xl shadow-2xl border border-slate-200 overflow-hidden" @click.stop>
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-emerald-50/70">
                <div>
                    <h3 class="text-base font-black text-slate-900 flex items-center gap-2">
                        <i class="bi bi-patch-check-fill text-emerald-600"></i>
                        Live HTTPS Data Source Feed Verification
                    </h3>
                    <p class="text-[11px] text-slate-600 mt-0.5">Exact payload Google Ads Data Manager receives when pulling your authenticated <code>.csv</code> feed.</p>
                </div>
                <button type="button" @click="feedTestOpen = false" class="w-9 h-9 rounded-full bg-slate-200/70 hover:bg-slate-200 text-slate-600 flex items-center justify-center cursor-pointer" aria-label="Close Feed Verification">
                    <i class="bi bi-x-lg text-xs"></i>
                </button>
            </div>

            <div class="p-6 space-y-4">
                <template x-if="feedTestLoading">
                    <div class="py-12 text-center text-xs font-bold text-slate-500">Verifying live deduplicated HTTPS CSV feed…</div>
                </template>
                <template x-if="!feedTestLoading && feedTestError">
                    <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-bold" x-text="feedTestError"></div>
                </template>
                <template x-if="!feedTestLoading && feedTestData">
                    <div class="space-y-3">
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 font-bold">
                                HTTP 200 OK · <strong x-text="feedTestData.exported_count"></strong> Unique Contacts
                            </span>
                            <span class="px-2.5 py-1 rounded-lg bg-blue-50 border border-blue-200 text-blue-800 font-bold">
                                Dual Key: <strong x-text="feedTestData.both_count"></strong> · Email: <strong x-text="feedTestData.email_count"></strong> · Phone: <strong x-text="feedTestData.phone_count"></strong> · IP Signal: <strong x-text="feedTestData.ip_count ?? 0"></strong>
                            </span>
                            <span class="px-2.5 py-1 rounded-lg bg-slate-100 border border-slate-200 text-slate-700 font-bold">
                                Size: <strong x-text="feedTestData.byte_length"></strong> bytes · UTF-8 (No BOM)
                            </span>
                        </div>
                        <div class="text-[11px] font-mono text-slate-500 break-all">
                            Feed URL: <strong class="text-slate-800" x-text="feedTestData.feed_url"></strong>
                        </div>
                        <pre class="p-4 rounded-2xl bg-slate-950 text-emerald-300 text-[11px] font-mono overflow-x-auto max-h-80 leading-relaxed" x-text="feedTestData.sample_csv"></pre>
                        <div class="flex items-center justify-end">
                            <button type="button" @click="feedTestOpen = false" class="px-5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs cursor-pointer">Done</button>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <!-- Create / Edit Google Ads Data Source Connection Modal -->
    @if($canManageConnections)
        <div x-show="connModalOpen" x-cloak style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-xs overflow-y-auto" @keydown.escape.window="connModalOpen = false">
            <div class="w-full max-w-4xl bg-white rounded-3xl shadow-2xl border border-slate-200 overflow-hidden my-8" @click.stop>
                <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/80">
                    <div>
                        <h3 class="text-base font-black text-slate-900 flex items-center gap-2">
                            <i class="bi bi-google text-blue-600"></i>
                            <span x-text="connEditMode ? 'Configure Google Ads Account & Customer Match Data Source' : 'Connect Google Ads Account & Customer Match Data Source'"></span>
                        </h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">Configure Google Ads Data Manager <strong>HTTPS</strong> scheduled pull credentials, audience filters, EU consent, and optional Direct Data Manager API v1 push.</p>
                    </div>
                    <button type="button" @click="connModalOpen = false" class="w-9 h-9 rounded-full bg-slate-200/70 hover:bg-slate-200 text-slate-600 flex items-center justify-center cursor-pointer" aria-label="Close Modal">
                        <i class="bi bi-x-lg text-xs"></i>
                    </button>
                </div>

                <form :action="connFormAction" method="POST" class="p-6 space-y-5 max-h-[82vh] overflow-y-auto">
                    @csrf
                    <template x-if="connEditMode">
                        <input type="hidden" name="_method" value="PUT">
                    </template>

                    <!-- Section 1: Google Ads Account & Sync Method -->
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-3">
                        <div class="md:col-span-6">
                            <label for="connName" class="block text-[11px] font-bold text-slate-700 mb-1">Data Source Connection Name *</label>
                            <input type="text" id="connName" name="name" x-model="connForm.name" required maxlength="140" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs text-slate-800">
                        </div>
                        <div class="md:col-span-3">
                            <label for="connCustomerId" class="block text-[11px] font-bold text-slate-700 mb-1">Google Ads Customer ID *</label>
                            <input type="text" id="connCustomerId" name="google_ads_customer_id" x-model="connForm.google_ads_customer_id" required placeholder="239-224-5533" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-mono text-slate-800">
                        </div>
                        <div class="md:col-span-3">
                            <label for="connAccountName" class="block text-[11px] font-bold text-slate-700 mb-1">Google Ads Account Name</label>
                            <input type="text" id="connAccountName" name="google_ads_account_name" x-model="connForm.google_ads_account_name" placeholder="Dunes Discovery Tourism LLC" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs text-slate-800">
                        </div>

                        <div class="md:col-span-5">
                            <label for="connAudienceName" class="block text-[11px] font-bold text-slate-700 mb-1">Target Audience List Name in Google Ads</label>
                            <input type="text" id="connAudienceName" name="audience_list_name" x-model="connForm.audience_list_name" placeholder="DDT - All Bookings & WhatsApp Leads" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs text-slate-800">
                        </div>
                        <div class="md:col-span-4">
                            <label for="connSyncMode" class="block text-[11px] font-bold text-slate-700 mb-1">Synchronization Engine *</label>
                            <select id="connSyncMode" name="sync_mode" x-model="connForm.sync_mode" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-bold text-slate-800 bg-white">
                                <option value="https_pull">HTTPS Pull (Recommended — Google Ads Data Manager)</option>
                                <option value="hybrid">Hybrid (HTTPS Pull + Direct Data Manager API v1 Push)</option>
                                <option value="api_push">Direct Data Manager API v1 Push Only</option>
                            </select>
                        </div>
                        <div class="md:col-span-3">
                            <label for="connLifespan" class="block text-[11px] font-bold text-slate-700 mb-1">Membership Days (Max 540)</label>
                            <input type="number" id="connLifespan" name="membership_lifespan_days" x-model="connForm.membership_lifespan_days" min="1" max="540" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-800">
                        </div>
                    </div>

                    <!-- Section 2: HTTPS Data Source Format & Basic Auth -->
                    <div x-show="connForm.sync_mode === 'https_pull' || connForm.sync_mode === 'hybrid'" class="p-4 rounded-2xl bg-blue-50/50 border border-blue-200/80 space-y-3">
                        <div class="text-xs font-black text-blue-900 flex items-center gap-1.5">
                            <i class="bi bi-lock-fill"></i> Google Ads Data Manager — HTTPS Data Source Settings
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-3">
                            <div class="md:col-span-5">
                                <label for="connCsvTemplate" class="block text-[11px] font-bold text-slate-700 mb-1">CSV Column Schema *</label>
                                <select id="connCsvTemplate" name="csv_template" x-model="connForm.csv_template" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-800 bg-white">
                                    <option value="data_manager_9col_ip">Data Manager 9-Col + IP &amp; Timestamps (Recommended for HTTPS)</option>
                                    <option value="data_manager_13col_full">Data Manager 13-Col All Signals (Multi-Key + IP/Timestamps + EU Consent)</option>
                                    <option value="full_6col">Full 6-Col (Email,Phone,First Name,Last Name,Country,Zip)</option>
                                    <option value="multi_key_8col">Data Manager Multi-Key 8-Col (+Email 2 &amp; Phone 2)</option>
                                    <option value="data_manager_10col_consent">Data Manager 10-Col (Multi-Key + EU Consent)</option>
                                    <option value="manual_multi_key_8col">Repeated Headers 8-Col (Email,Email,Phone,Phone,...)</option>
                                    <option value="email_phone">Dual Contact (Email,Phone)</option>
                                    <option value="email_only">Email Only</option>
                                    <option value="phone_only">Phone Only (E.164)</option>
                                </select>
                            </div>
                            <div class="md:col-span-3">
                                <label for="connCsvFormat" class="block text-[11px] font-bold text-slate-700 mb-1">Field Encoding *</label>
                                <select id="connCsvFormat" name="csv_format" x-model="connForm.csv_format" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-800 bg-white">
                                    <option value="plain">Plain UTF-8 (Google Smart Hash)</option>
                                    <option value="sha256">Pre-Hashed SHA-256 (Hex)</option>
                                    <option value="sha256_base64">Pre-Hashed SHA-256 (Base64)</option>
                                </select>
                            </div>
                            <div class="md:col-span-2">
                                <label for="connBasicUser" class="block text-[11px] font-bold text-slate-700 mb-1">Basic Auth User</label>
                                <input type="text" id="connBasicUser" name="basic_auth_username" x-model="connForm.basic_auth_username" autocomplete="off" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono">
                            </div>
                            <div class="md:col-span-2">
                                <label for="connBasicPass" class="block text-[11px] font-bold text-slate-700 mb-1">New Password</label>
                                <input type="password" id="connBasicPass" name="basic_auth_password" x-model="connForm.basic_auth_password" autocomplete="new-password" placeholder="Auto / Keep" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono">
                            </div>
                        </div>
                        <label for="connRestrictCidrs" class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                            <input type="checkbox" id="connRestrictCidrs" name="restrict_to_google_cidrs" value="1" x-model="connForm.restrict_to_google_cidrs" class="rounded border-slate-300 text-blue-600">
                            <span>Strictly reject HTTPS requests outside Google Ads Data Manager's 27 official IPv4 CIDR blocks</span>
                        </label>
                    </div>

                    <!-- Section 3: Audience Inclusion Scope & Filters -->
                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-3">
                        <div class="text-xs font-black text-slate-800">Audience Inclusion Scope (Bookings, Drafts &amp; WhatsApp Leads)</div>
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-3">
                            <div class="md:col-span-7">
                                <div class="text-[11px] font-bold text-slate-600 mb-1.5">Included CMS Sources</div>
                                <div class="flex flex-wrap gap-2">
                                    @foreach($sourceLabels as $sKey => $meta)
                                        <label for="modalSrc_{{ $sKey }}" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-slate-200 bg-white text-xs font-bold cursor-pointer">
                                            <input type="checkbox" id="modalSrc_{{ $sKey }}" name="conn_sources[]" value="{{ $sKey }}" x-model="connForm.conn_sources" class="rounded border-slate-300 text-primary">
                                            <span>{{ $meta['label'] }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                            <div class="md:col-span-3">
                                <label for="modalIdMode" class="block text-[11px] font-bold text-slate-600 mb-1">Identifier Rule</label>
                                <select id="modalIdMode" name="conn_identifier_mode" x-model="connForm.conn_identifier_mode" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs">
                                    <option value="any">Email OR E.164 Phone (Max Reach)</option>
                                    <option value="both">Both Email AND Phone</option>
                                    <option value="email_only">Valid Email Required</option>
                                    <option value="phone_only">Valid E.164 Phone Required</option>
                                </select>
                            </div>
                            <div class="md:col-span-2">
                                <label for="modalTourId" class="block text-[11px] font-bold text-slate-600 mb-1">Tour Filter</label>
                                <select id="modalTourId" name="conn_tour_id" x-model="connForm.conn_tour_id" class="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs">
                                    <option value="">All Tours</option>
                                    @foreach($availableTours as $t)
                                        <option value="{{ $t['id'] }}">{{ $t['name'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div>
                                <div class="text-[11px] font-bold text-slate-600 mb-1">Booking Statuses <span class="font-normal text-slate-400">(Leave unchecked for ALL statuses)</span></div>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach($availableBookingStatuses as $bSt)
                                        <label for="modalBk_{{ $bSt }}" class="inline-flex items-center gap-1 px-2 py-1 rounded border border-slate-200 bg-white text-[11px] font-semibold capitalize cursor-pointer">
                                            <input type="checkbox" id="modalBk_{{ $bSt }}" name="conn_booking_statuses[]" value="{{ $bSt }}" x-model="connForm.conn_booking_statuses" class="rounded border-slate-300 text-emerald-600 w-3.5 h-3.5">
                                            <span>{{ $bSt === 'draft' ? 'Incomplete (Draft)' : $bSt }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                            <div>
                                <div class="text-[11px] font-bold text-slate-600 mb-1">WhatsApp Statuses <span class="font-normal text-slate-400">(Leave unchecked for ALL statuses)</span></div>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach($availableWhatsappStatuses as $wSt)
                                        <label for="modalWa_{{ $wSt }}" class="inline-flex items-center gap-1 px-2 py-1 rounded border border-slate-200 bg-white text-[11px] font-semibold capitalize cursor-pointer">
                                            <input type="checkbox" id="modalWa_{{ $wSt }}" name="conn_whatsapp_statuses[]" value="{{ $wSt }}" x-model="connForm.conn_whatsapp_statuses" class="rounded border-slate-300 text-teal-600 w-3.5 h-3.5">
                                            <span>{{ $wSt }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-2 border-t border-slate-200/70">
                            <div>
                                <label for="connConsentUser" class="block text-[11px] font-bold text-slate-600 mb-1">Default EU Ad User Data Consent</label>
                                <select id="connConsentUser" name="default_ad_user_data_consent" x-model="connForm.default_ad_user_data_consent" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs">
                                    <option value="CONSENT_GRANTED">CONSENT_GRANTED (Granted)</option>
                                    <option value="CONSENT_STATUS_UNSPECIFIED">CONSENT_STATUS_UNSPECIFIED</option>
                                    <option value="CONSENT_DENIED">CONSENT_DENIED</option>
                                </select>
                            </div>
                            <div>
                                <label for="connConsentPers" class="block text-[11px] font-bold text-slate-600 mb-1">Default EU Ad Personalization Consent</label>
                                <select id="connConsentPers" name="default_ad_personalization_consent" x-model="connForm.default_ad_personalization_consent" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs">
                                    <option value="CONSENT_GRANTED">CONSENT_GRANTED (Granted)</option>
                                    <option value="CONSENT_STATUS_UNSPECIFIED">CONSENT_STATUS_UNSPECIFIED</option>
                                    <option value="CONSENT_DENIED">CONSENT_DENIED</option>
                                </select>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-4 text-xs font-semibold text-slate-700 pt-1">
                            <input type="hidden" name="conn_exclude_test_and_internal" value="0">
                            <label for="modalExclTest" class="inline-flex items-center gap-1.5 cursor-pointer">
                                <input type="checkbox" id="modalExclTest" name="conn_exclude_test_and_internal" value="1" x-model="connForm.conn_exclude_test_and_internal" class="rounded border-slate-300 text-primary">
                                <span>Exclude Test / Synthetic / Staff IPs</span>
                            </label>
                            <input type="hidden" name="conn_respect_suppressions" value="0">
                            <label for="modalRespSup" class="inline-flex items-center gap-1.5 cursor-pointer">
                                <input type="checkbox" id="modalRespSup" name="conn_respect_suppressions" value="1" x-model="connForm.conn_respect_suppressions" class="rounded border-slate-300 text-primary">
                                <span>Respect Manual Suppressions</span>
                            </label>
                            <label for="modalExclEea" class="inline-flex items-center gap-1.5 cursor-pointer">
                                <input type="checkbox" id="modalExclEea" name="conn_exclude_eea" value="1" x-model="connForm.conn_exclude_eea" class="rounded border-slate-300 text-primary">
                                <span>Exclude EEA / UK</span>
                            </label>
                            <label for="modalOnlyGclid" class="inline-flex items-center gap-1.5 cursor-pointer">
                                <input type="checkbox" id="modalOnlyGclid" name="conn_only_gclid" value="1" x-model="connForm.conn_only_gclid" class="rounded border-slate-300 text-primary">
                                <span>Only GCLID Contacts</span>
                            </label>
                        </div>
                    </div>

                    <!-- Section 4: Optional Direct Google Data Manager API v1 Push -->
                    <div class="p-4 rounded-2xl bg-indigo-50/40 border border-indigo-200/80 space-y-3">
                        <div class="text-xs font-black text-indigo-950 flex items-center justify-between">
                            <span><i class="bi bi-cloud-arrow-up-fill text-indigo-600"></i> Direct Google Data Manager API v1 Push (Optional Upgrade — No Developer Token Required)</span>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-3">
                            <div class="md:col-span-3">
                                <label for="connDestId" class="block text-[11px] font-bold text-slate-700 mb-1">Google Ads UserList ID</label>
                                <input type="text" id="connDestId" name="product_destination_id" x-model="connForm.product_destination_id" placeholder="e.g. 8812345678" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono">
                            </div>
                            <div class="md:col-span-3">
                                <label for="connLoginId" class="block text-[11px] font-bold text-slate-700 mb-1">MCC Login Account (Optional)</label>
                                <input type="text" id="connLoginId" name="login_customer_id" x-model="connForm.login_customer_id" placeholder="Leave blank if direct" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono">
                            </div>
                            <div class="md:col-span-3">
                                <label for="connApiAuth" class="block text-[11px] font-bold text-slate-700 mb-1">API Auth Method</label>
                                <select id="connApiAuth" name="api_auth_type" x-model="connForm.api_auth_type" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                                    <option value="none">None (HTTPS Pull Only)</option>
                                    <option value="oauth_refresh">OAuth 2.0 Refresh Token</option>
                                    <option value="service_account">GCP Service Account JSON</option>
                                </select>
                            </div>
                            <div class="md:col-span-3">
                                <label for="connFreq" class="block text-[11px] font-bold text-slate-700 mb-1">Auto-Push Schedule</label>
                                <select id="connFreq" name="sync_frequency" x-model="connForm.sync_frequency" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                                    <option value="daily">Daily</option>
                                    <option value="every_6_hours">Every 6 Hours</option>
                                    <option value="hourly">Hourly</option>
                                    <option value="weekly">Weekly</option>
                                    <option value="manual">Manual Only</option>
                                </select>
                            </div>
                        </div>

                        <div x-show="connForm.api_auth_type === 'oauth_refresh'" class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <div>
                                <label for="connOauthClient" class="block text-[11px] font-bold text-slate-700 mb-1">OAuth 2.0 Client ID</label>
                                <input type="text" id="connOauthClient" name="oauth_client_id" x-model="connForm.oauth_client_id" autocomplete="off" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono">
                            </div>
                            <div>
                                <label for="connOauthSecret" class="block text-[11px] font-bold text-slate-700 mb-1">
                                    OAuth Client Secret <span x-show="connForm.has_oauth_secret" class="text-emerald-700">(Saved)</span>
                                </label>
                                <input type="password" id="connOauthSecret" name="oauth_client_secret" x-model="connForm.oauth_client_secret" autocomplete="new-password" placeholder="Leave blank to keep existing" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono">
                            </div>
                            <div>
                                <label for="connOauthRefresh" class="block text-[11px] font-bold text-slate-700 mb-1">
                                    OAuth Refresh Token <span x-show="connForm.has_oauth_refresh" class="text-emerald-700">(Saved)</span>
                                </label>
                                <input type="password" id="connOauthRefresh" name="oauth_refresh_token" x-model="connForm.oauth_refresh_token" autocomplete="new-password" placeholder="Scope: auth/datamanager" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono">
                            </div>
                        </div>

                        <div x-show="connForm.api_auth_type === 'service_account'">
                            <label for="connSaJson" class="block text-[11px] font-bold text-slate-700 mb-1">
                                Google Cloud Service Account Key JSON <span x-show="connForm.has_service_account" class="text-emerald-700">(Encrypted Key Saved — leave blank to keep)</span>
                            </label>
                            <textarea id="connSaJson" name="service_account_json" x-model="connForm.service_account_json" rows="3" placeholder='{"type":"service_account","client_email":"...","private_key":"-----BEGIN PRIVATE KEY-----..."}' class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono"></textarea>
                        </div>

                        <div class="flex flex-wrap items-center gap-4 text-xs font-semibold text-slate-700">
                            <input type="hidden" name="auto_sync_enabled" value="0">
                            <label for="connAutoSync" class="inline-flex items-center gap-1.5 cursor-pointer">
                                <input type="checkbox" id="connAutoSync" name="auto_sync_enabled" value="1" x-model="connForm.auto_sync_enabled" class="rounded border-slate-300 text-indigo-600">
                                <span>Enable Scheduled Cron Sync</span>
                            </label>
                            <input type="hidden" name="auto_push_removals" value="0">
                            <label for="connAutoRemove" class="inline-flex items-center gap-1.5 cursor-pointer">
                                <input type="checkbox" id="connAutoRemove" name="auto_push_removals" value="1" x-model="connForm.auto_push_removals" class="rounded border-slate-300 text-indigo-600">
                                <span>Push Instant Opt-Out Removals (<code>audienceMembers:remove</code>)</span>
                            </label>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" @click="connModalOpen = false" class="px-4 py-2 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-700 font-bold text-xs cursor-pointer">Cancel</button>
                        <button type="submit" class="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-extrabold text-xs shadow-xs cursor-pointer">
                            <i class="bi bi-check2-circle"></i>
                            <span x-text="connEditMode ? 'Save Data Source Changes' : 'Create Google Ads Data Source'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
@endsection
