@extends('layouts.admin')

@section('page_title', 'Customer 360° CRM & WhatsApp Sales Desk')

@section('content')
@php
    $stageBadges = [
        'VIP Repeat' => 'bg-amber-50 text-amber-800 border-amber-300',
        'Confirmed Guest' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'Pending / Active Lead' => 'bg-sky-50 text-sky-700 border-sky-200',
        'Abandoned Checkout' => 'bg-orange-50 text-orange-700 border-orange-200',
        'Subscriber' => 'bg-slate-100 text-slate-700 border-slate-200',
    ];
    $pipelineStats = $pipeline['stats'] ?? [];
    $toursJson = $tours->map(fn ($t) => [
        'id' => (int) $t->id,
        'name' => (string) $t->name,
        'tiers' => $t->tiers->map(fn ($tr) => [
            'id' => (int) $tr->id,
            'name' => (string) ($tr->display_name ?: $tr->name),
            'price' => (float) ($tr->pivot->price ?? 0),
        ])->values()->all(),
    ])->values()->all();
@endphp

<div class="space-y-6"
     x-data="{
         convertModalOpen: false,
         convertLeadId: null,
         convertActionUrl: '',
         convertName: '',
         convertPhone: '',
         convertEmail: '',
         convertTourId: '{{ $tours->first()?->id ?? '' }}',
         convertTierId: '{{ $tours->first()?->tiers->first()?->id ?? '' }}',
         convertDate: '{{ now('Asia/Dubai')->addDay()->toDateString() }}',
         convertAdults: 2,
         convertChildren: 0,
         convertTotal: '',
         convertPickup: '',
         convertStatus: 'confirmed',
         toursCatalog: @js($toursJson),
         get availableTiers() {
             const found = this.toursCatalog.find(t => String(t.id) === String(this.convertTourId));
             return found ? found.tiers : [];
         },
         onTourChange() {
             const tiers = this.availableTiers;
             this.convertTierId = tiers.length > 0 ? String(tiers[0].id) : '';
         },
         openConvertModal(lead, actionUrl) {
             this.convertLeadId = lead.id;
             this.convertActionUrl = actionUrl;
             this.convertName = lead.name || '';
             this.convertPhone = lead.phone || '';
             this.convertEmail = lead.email || '';
             this.convertModalOpen = true;
         }
     }">

    <!-- Top Header -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5 flex-wrap">
                <h1 class="text-2xl font-black text-slate-900 tracking-tight flex items-center gap-2.5">
                    <span class="w-9 h-9 rounded-xl bg-emerald-600 text-white inline-flex items-center justify-center text-base shadow-xs">
                        <i class="bi bi-person-lines-fill"></i>
                    </span>
                    Customer 360° Directory &amp; WhatsApp Sales Desk
                </h1>
                @if(($pipelineStats['sla_breached_count'] ?? 0) > 0)
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-rose-100 text-rose-800 border border-rose-200 animate-pulse">
                        <i class="bi bi-alarm-fill"></i> {{ number_format($pipelineStats['sla_breached_count']) }} SLA Breached (&gt;{{ $pipeline['sla_minutes'] }}m)
                    </span>
                @endif
            </div>
            <p class="text-xs text-slate-500 mt-1">
                Transitively unified guest profiles across Bookings, Abandoned Checkouts, WhatsApp Leads, Contact Forms, and Subscribers — with GCLID-preserving 1-click lead conversion.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if(\Illuminate\Support\Facades\Route::has('admin.customer-match.index'))
                <a href="{{ route('admin.customer-match.index') }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs shadow-2xs transition">
                    <i class="bi bi-google text-blue-600"></i> Google Ads &amp; Meta Export Hub
                </a>
            @endif
        </div>
    </div>

    <!-- Flash Messages -->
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
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-800">
            <ul class="list-disc ps-4 space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- 5 Executive KPI Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Unified Guests</span>
                <span class="w-8 h-8 rounded-lg bg-slate-100 text-slate-700 flex items-center justify-center"><i class="bi bi-people-fill"></i></span>
            </div>
            <div class="text-2xl font-black text-slate-900">{{ number_format($kpis['total_customers']) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">{{ number_format($kpis['duplicates_merged']) }} cross-source records unified</div>
        </div>

        <div class="bg-white rounded-2xl border border-amber-200/80 p-4 shadow-xs">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[11px] font-bold uppercase tracking-wider text-amber-700">VIP Repeat</span>
                <span class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center border border-amber-200"><i class="bi bi-trophy-fill"></i></span>
            </div>
            <div class="text-2xl font-black text-amber-700">{{ number_format($kpis['vip_repeat_count']) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">Confirmed: {{ number_format($kpis['confirmed_guests_count']) }}</div>
        </div>

        <div class="bg-white rounded-2xl border border-emerald-200/80 p-4 shadow-xs">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">Lifetime Value</span>
                <span class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center border border-emerald-200"><i class="bi bi-cash-coin"></i></span>
            </div>
            <div class="text-2xl font-black text-emerald-700">AED {{ number_format($kpis['total_ltv_aed'], 0) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">Avg LTV: AED {{ number_format($kpis['avg_ltv_aed'], 0) }}</div>
        </div>

        <div class="bg-white rounded-2xl border border-teal-200/80 p-4 shadow-xs">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[11px] font-bold uppercase tracking-wider text-teal-700">WA Close Rate</span>
                <span class="w-8 h-8 rounded-lg bg-teal-50 text-teal-600 flex items-center justify-center border border-teal-200"><i class="bi bi-whatsapp"></i></span>
            </div>
            <div class="text-2xl font-black text-teal-700">{{ $pipelineStats['conversion_rate_pct'] ?? 0 }}%</div>
            <div class="text-[11px] text-slate-500 mt-1">
                {{ number_format($pipelineStats['converted_count'] ?? 0) }} converted · Avg SLA {{ $pipelineStats['avg_response_minutes'] ?? 0 }}m
            </div>
        </div>

        <div class="bg-white rounded-2xl border {{ ($pipelineStats['sla_breached_count'] ?? 0) > 0 ? 'border-rose-300 bg-rose-50/30' : 'border-slate-200/80' }} p-4 shadow-xs col-span-2 lg:col-span-1">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[11px] font-bold uppercase tracking-wider text-rose-700">SLA Breaches</span>
                <span class="w-8 h-8 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center border border-rose-200"><i class="bi bi-stopwatch-fill"></i></span>
            </div>
            <div class="text-2xl font-black {{ ($pipelineStats['sla_breached_count'] ?? 0) > 0 ? 'text-rose-700' : 'text-slate-900' }}">
                {{ number_format($pipelineStats['sla_breached_count'] ?? 0) }}
            </div>
            <div class="text-[11px] text-slate-500 mt-1">Unanswered &gt; {{ $pipeline['sla_minutes'] }} mins</div>
        </div>
    </div>

    <!-- Main Tabbed Hub -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <!-- Tab Bar -->
        <div class="flex flex-wrap items-center gap-1 px-4 pt-3 border-b border-slate-200 bg-slate-50/70">
            <a href="{{ route('admin.crm.customers.index', ['tab' => 'directory']) }}"
               class="px-4 py-2.5 text-xs font-extrabold rounded-t-xl border-b-2 transition inline-flex items-center gap-2 {{ $activeTab === 'directory' ? 'border-emerald-600 text-emerald-700 bg-white' : 'border-transparent text-slate-600 hover:text-slate-900' }}">
                <i class="bi bi-people-fill"></i>
                <span>Customer 360° Directory</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-slate-200 text-slate-700">{{ number_format($kpis['filtered_count']) }}</span>
            </a>

            <a href="{{ route('admin.crm.customers.index', ['tab' => 'pipeline']) }}"
               class="px-4 py-2.5 text-xs font-extrabold rounded-t-xl border-b-2 transition inline-flex items-center gap-2 {{ $activeTab === 'pipeline' ? 'border-teal-600 text-teal-700 bg-white' : 'border-transparent text-slate-600 hover:text-slate-900' }}">
                <i class="bi bi-whatsapp"></i>
                <span>WhatsApp Sales Pipeline &amp; SLAs</span>
                @if(($pipelineStats['sla_breached_count'] ?? 0) > 0)
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-rose-100 text-rose-700 font-black">{{ number_format($pipelineStats['sla_breached_count']) }} SLA</span>
                @else
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-slate-200 text-slate-700">{{ number_format($pipelineStats['pending_count'] ?? 0) }}</span>
                @endif
            </a>

            <a href="{{ route('admin.crm.customers.index', ['tab' => 'templates']) }}"
               class="px-4 py-2.5 text-xs font-extrabold rounded-t-xl border-b-2 transition inline-flex items-center gap-2 {{ $activeTab === 'templates' ? 'border-indigo-600 text-indigo-700 bg-white' : 'border-transparent text-slate-600 hover:text-slate-900' }}">
                <i class="bi bi-chat-quote-fill"></i>
                <span>Smart WhatsApp Templates</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-slate-200 text-slate-700">{{ number_format($templates->count()) }}</span>
            </a>
        </div>

        <!-- TAB 1: CUSTOMER 360° DIRECTORY -->
        @if($activeTab === 'directory')
            <div class="p-4 border-b border-slate-100 bg-slate-50/40">
                <form action="{{ route('admin.crm.customers.index') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                    <input type="hidden" name="tab" value="directory">
                    <div class="lg:col-span-4">
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Search Guest</label>
                        <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Name, email, +971..., booking ref..." class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs outline-hidden focus:border-primary">
                    </div>
                    <div class="lg:col-span-3">
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Lifecycle Stage</label>
                        <select name="lifecycle_stage" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-hidden focus:border-primary">
                            <option value="">All Lifecycle Stages</option>
                            @foreach($lifecycleStages as $st)
                                <option value="{{ $st }}" {{ ($filters['lifecycle_stage'] ?? '') === $st ? 'selected' : '' }}>{{ $st }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="lg:col-span-3 flex items-center gap-4 pb-2 text-xs font-bold text-slate-700">
                        <label class="inline-flex items-center gap-1.5 cursor-pointer">
                            <input type="checkbox" name="only_vip" value="1" {{ !empty($filters['only_vip']) ? 'checked' : '' }} class="rounded border-slate-300 text-amber-600">
                            <span>VIP Repeat Only</span>
                        </label>
                        <label class="inline-flex items-center gap-1.5 cursor-pointer">
                            <input type="checkbox" name="only_gclid" value="1" {{ !empty($filters['only_gclid']) ? 'checked' : '' }} class="rounded border-slate-300 text-blue-600">
                            <span>GCLID Clicks</span>
                        </label>
                    </div>
                    <div class="lg:col-span-2 flex items-center gap-2">
                        <button type="submit" class="flex-1 inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-primary hover:bg-primary-dark text-white font-bold text-xs shadow-2xs transition cursor-pointer">
                            <i class="bi bi-funnel-fill"></i> Filter
                        </button>
                        <a href="{{ route('admin.crm.customers.index', ['tab' => 'directory']) }}" class="px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 text-xs font-bold">Reset</a>
                    </div>
                </form>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-500">
                            <th class="px-4 py-3">Guest &amp; Identity Cluster</th>
                            <th class="px-4 py-3">Lifecycle Stage</th>
                            <th class="px-4 py-3">Canonical Email &amp; E.164 Phone</th>
                            <th class="px-4 py-3">Touchpoints</th>
                            <th class="px-4 py-3">Total LTV</th>
                            <th class="px-4 py-3 text-right">360° Timeline</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse($customers as $c)
                            <tr class="hover:bg-slate-50/70 transition">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="font-black text-slate-900">{{ $c['display_name'] }}</span>
                                        @if($c['is_vip'])
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-100 text-amber-800 border border-amber-300">
                                                <i class="bi bi-trophy-fill"></i> VIP Repeat
                                            </span>
                                        @endif
                                        @if($c['has_gclid'])
                                            <span class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-bold">GCLID</span>
                                        @endif
                                    </div>
                                    <div class="text-[11px] text-slate-400 font-mono mt-0.5">
                                        Cluster #{{ $c['cluster_key'] }}
                                        @if($c['country']) · ISO {{ $c['country'] }} @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    @php $badgeCls = $stageBadges[$c['lifecycle_stage']] ?? 'bg-slate-100 text-slate-700 border-slate-200'; @endphp
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-extrabold border {{ $badgeCls }}">
                                        {{ $c['lifecycle_stage'] }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 font-mono text-[11px] space-y-0.5">
                                    @if($c['email'])
                                        <div class="text-slate-800"><i class="bi bi-envelope text-blue-500 me-1"></i>{{ $c['email'] }}</div>
                                    @endif
                                    @if($c['phone'])
                                        <div class="text-slate-800"><i class="bi bi-whatsapp text-emerald-600 me-1"></i>{{ $c['phone'] }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-bold text-slate-800">{{ $c['merged_count'] }} record(s)</div>
                                    <div class="text-[10px] text-slate-500 capitalize">{{ implode(', ', str_replace('_', ' ', $c['sources'])) }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-black text-slate-900">AED {{ number_format((float) $c['total_booking_value'], 2) }}</div>
                                    <div class="text-[10px] text-slate-400">
                                        {{ $c['last_seen_at'] ? \Carbon\Carbon::parse($c['last_seen_at'])->format('M d, Y') : '—' }}
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        @if($c['wa_url'])
                                            <a href="{{ $c['wa_url'] }}" target="_blank" rel="noopener noreferrer" class="px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 font-bold text-[11px] transition" title="Open WhatsApp Chat">
                                                <i class="bi bi-whatsapp"></i>
                                            </a>
                                        @endif
                                        <a href="{{ route('admin.crm.customers.show', ['clusterKey' => $c['cluster_key']]) }}" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold text-[11px] transition">
                                            <span>360° Timeline</span> <i class="bi bi-arrow-right"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-12 text-center text-slate-500">
                                    No unified customers matched your active CRM filters.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($customers->hasPages())
                <div class="px-5 py-3 border-t border-slate-100 bg-slate-50/40">
                    {{ $customers->links() }}
                </div>
            @endif
        @endif

        <!-- TAB 2: WHATSAPP SALES PIPELINE & SLAS -->
        @if($activeTab === 'pipeline')
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-500">
                            <th class="px-4 py-3">Lead &amp; Attribution</th>
                            <th class="px-4 py-3">Tour &amp; Message</th>
                            <th class="px-4 py-3">SLA Status</th>
                            <th class="px-4 py-3">1-Click Smart WhatsApp Reply</th>
                            <th class="px-4 py-3">Desk Update &amp; Convert</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse($pipeline['leads'] as $lead)
                            <tr class="{{ $lead['is_sla_breached'] ? 'bg-rose-50/40' : 'hover:bg-slate-50/60' }} transition align-top">
                                <td class="px-4 py-3 space-y-1">
                                    <div class="font-black text-slate-900 flex items-center gap-1.5 flex-wrap">
                                        <span>{{ $lead['name'] }}</span>
                                        <span class="font-mono text-[10px] text-slate-400">#{{ $lead['ref_code'] }}</span>
                                    </div>
                                    <div class="font-mono text-[11px] text-slate-700">{{ $lead['phone_e164'] ?: $lead['phone'] }}</div>
                                    <div class="flex flex-wrap gap-1">
                                        @if($lead['gclid'])
                                            <span class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-bold">GCLID</span>
                                        @endif
                                        @if($lead['fbclid'])
                                            <span class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-bold">FBCLID</span>
                                        @endif
                                        @if($lead['utm_campaign'])
                                            <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-mono">{{ \Illuminate\Support\Str::limit($lead['utm_campaign'], 22) }}</span>
                                        @endif
                                    </div>
                                    <div class="text-[10px] text-slate-400">
                                        {{ $lead['created_at']?->timezone('Asia/Dubai')->format('M d, Y · h:i A') }}
                                    </div>
                                </td>

                                <td class="px-4 py-3 max-w-xs">
                                    <div class="font-bold text-slate-800">{{ $lead['tour_name'] }}</div>
                                    @if($lead['message_text'])
                                        <p class="text-[11px] text-slate-500 mt-0.5 line-clamp-2">{{ $lead['message_text'] }}</p>
                                    @endif
                                    @if($lead['internal_notes'])
                                        <div class="mt-1 p-1.5 rounded-lg bg-amber-50 border border-amber-200 text-[10px] text-amber-900">
                                            <strong>Note:</strong> {{ $lead['internal_notes'] }}
                                        </div>
                                    @endif
                                </td>

                                <td class="px-4 py-3">
                                    @if($lead['is_converted'])
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-extrabold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                            <i class="bi bi-check-circle-fill"></i> Converted
                                        </span>
                                    @elseif($lead['is_sla_breached'])
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-800 border border-rose-300">
                                            <i class="bi bi-alarm-fill"></i> SLA Breached ({{ $lead['age_minutes'] }}m)
                                        </span>
                                    @elseif($lead['first_responded_at'])
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-extrabold bg-sky-50 text-sky-700 border border-sky-200">
                                            <i class="bi bi-reply-fill"></i> Replied ({{ $lead['response_minutes'] ?? 0 }}m)
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-extrabold bg-amber-50 text-amber-800 border border-amber-200">
                                            <i class="bi bi-hourglass-split"></i> New ({{ $lead['age_minutes'] }}m)
                                        </span>
                                    @endif
                                </td>

                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-1.5 max-w-xs">
                                        @foreach(array_slice($lead['template_links'], 0, 3) as $tplLink)
                                            @if($tplLink['wa_url'])
                                                <a href="{{ $tplLink['wa_url'] }}" target="_blank" rel="noopener noreferrer"
                                                   class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-[10px] font-bold transition">
                                                    <i class="bi bi-whatsapp"></i> {{ \Illuminate\Support\Str::limit($tplLink['name'], 22) }}
                                                </a>
                                            @endif
                                        @endforeach
                                    </div>
                                </td>

                                <td class="px-4 py-3">
                                    <div class="space-y-2">
                                        <form action="{{ route('admin.crm.whatsapp.respond', $lead['id']) }}" method="POST" class="flex flex-wrap items-center gap-1.5">
                                            @csrf
                                            <select name="status" class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] font-bold text-slate-700">
                                                @foreach(['new', 'read', 'replied', 'follow_up', 'converted', 'closed'] as $stOpt)
                                                    <option value="{{ $stOpt }}" {{ $lead['status'] === $stOpt ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $stOpt)) }}</option>
                                                @endforeach
                                            </select>
                                            <select name="assigned_to" class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] text-slate-700">
                                                <option value="">Assign Staff</option>
                                                @foreach($staffUsers as $u)
                                                    <option value="{{ $u->id }}" {{ (int) ($lead['assigned_to'] ?? 0) === (int) $u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                                                @endforeach
                                            </select>
                                            <input type="text" name="internal_notes" value="{{ $lead['internal_notes'] }}" placeholder="Quick note..." class="rounded-lg border border-slate-200 px-2 py-1 text-[11px] w-28">
                                            <button type="submit" class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-[11px] font-bold cursor-pointer">
                                                Stamp SLA
                                            </button>
                                        </form>

                                        @if(!$lead['is_converted'])
                                            <button type="button"
                                                    @click="openConvertModal(@js(['id' => $lead['id'], 'name' => $lead['name'], 'phone' => $lead['phone_e164'] ?: $lead['phone'], 'email' => $lead['email']]), @js(route('admin.crm.whatsapp.convert', $lead['id'])))"
                                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px] shadow-2xs transition cursor-pointer">
                                                <i class="bi bi-calendar2-check-fill"></i> Convert to Booking (Keep GCLID)
                                            </button>
                                        @elseif($lead['converted_booking_id'] && \Illuminate\Support\Facades\Route::has('admin.bookings.show'))
                                            <a href="{{ route('admin.bookings.show', $lead['converted_booking_id']) }}" class="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-700 hover:underline">
                                                <i class="bi bi-box-arrow-up-right"></i> View Booking #{{ $lead['converted_booking_id'] }}
                                            </a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-6 py-12 text-center text-slate-500">No WhatsApp inquiries recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        <!-- TAB 3: SMART WHATSAPP TEMPLATES -->
        @if($activeTab === 'templates')
            <div class="p-5 border-b border-slate-200 bg-slate-50/60">
                <h3 class="text-sm font-black text-slate-900 mb-1">Create Smart WhatsApp Closing / Dispatch Template</h3>
                <p class="text-[11px] text-slate-500 mb-3">
                    Supported placeholders: <code>{guest_name}</code>, <code>{tour_name}</code>, <code>{tour_date}</code>, <code>{total_aed}</code>, <code>{reference}</code>, <code>{pickup_time}</code>, <code>{driver_name}</code>, <code>{vehicle_plate}</code>, <code>{manage_url}</code>, <code>{waiver_url}</code>, <code>{payment_url}</code>.
                </p>
                <form action="{{ route('admin.crm.templates.store') }}" method="POST" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                    @csrf
                    <div class="md:col-span-4">
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Template Name</label>
                        <input type="text" name="name" required placeholder="VIP Private Car Upgrade Offer" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs">
                    </div>
                    <div class="md:col-span-3">
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Category</label>
                        <select name="category" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                            <option value="lead_closing">Lead Closing &amp; Quote</option>
                            <option value="abandoned_draft">Abandoned Draft Recovery</option>
                            <option value="dispatch_pickup">Dispatch &amp; Pickup</option>
                            <option value="payment_link">Payment Link Follow-Up</option>
                        </select>
                    </div>
                    <div class="md:col-span-5 flex items-center gap-2">
                        <label class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-700">
                            <input type="checkbox" name="is_active" value="1" checked class="rounded border-slate-300 text-emerald-600">
                            <span>Active</span>
                        </label>
                    </div>
                    <div class="md:col-span-10">
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Message Body Template</label>
                        <textarea name="body_template" rows="2" required placeholder="Hello {guest_name}, your {tour_name} for {tour_date} is available at AED {total_aed}..." class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs"></textarea>
                    </div>
                    <div class="md:col-span-2">
                        <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs shadow-xs cursor-pointer">
                            <i class="bi bi-plus-lg"></i> Save Template
                        </button>
                    </div>
                </form>
            </div>

            <div class="divide-y divide-slate-100">
                @forelse($templates as $tpl)
                    <div class="p-4 hover:bg-slate-50/50 transition">
                        <form action="{{ route('admin.crm.templates.update', $tpl->id) }}" method="POST" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-start">
                            @csrf
                            @method('PUT')
                            <div class="md:col-span-3">
                                <input type="text" name="name" value="{{ $tpl->name }}" required class="w-full rounded-xl border border-slate-200 px-3 py-1.5 text-xs font-bold text-slate-900">
                                <div class="text-[10px] font-mono text-slate-400 mt-1">slug: {{ $tpl->slug }}</div>
                            </div>
                            <div class="md:col-span-2">
                                <select name="category" class="w-full rounded-xl border border-slate-200 px-2.5 py-1.5 text-xs">
                                    @foreach(['lead_closing', 'abandoned_draft', 'dispatch_pickup', 'payment_link'] as $cat)
                                        <option value="{{ $cat }}" {{ $tpl->category === $cat ? 'selected' : '' }}>{{ str_replace('_', ' ', ucfirst($cat)) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="md:col-span-5">
                                <textarea name="body_template" rows="2" required class="w-full rounded-xl border border-slate-200 px-3 py-1.5 text-xs font-mono text-slate-700">{{ $tpl->body_template }}</textarea>
                            </div>
                            <div class="md:col-span-2 flex items-center justify-end gap-2">
                                <label class="inline-flex items-center gap-1 text-xs font-bold text-slate-700">
                                    <input type="checkbox" name="is_active" value="1" {{ $tpl->is_active ? 'checked' : '' }} class="rounded border-slate-300 text-emerald-600">
                                    <span>On</span>
                                </label>
                                <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold cursor-pointer">Save</button>
                            </div>
                        </form>
                        <div class="flex justify-end mt-1">
                            <form action="{{ route('admin.crm.templates.destroy', $tpl->id) }}" method="POST" onsubmit="return confirm('Delete this WhatsApp template?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-[11px] font-bold text-rose-600 hover:underline cursor-pointer">Delete Template</button>
                            </form>
                        </div>
                    </div>
                @empty
                    <div class="p-10 text-center text-xs text-slate-500">No WhatsApp templates configured yet.</div>
                @endforelse
            </div>
        @endif
    </div>

    <!-- Convert WhatsApp Lead to Booking Modal -->
    <div x-show="convertModalOpen" x-cloak style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-xs" @keydown.escape.window="convertModalOpen = false">
        <div class="w-full max-w-xl bg-white rounded-3xl shadow-2xl border border-slate-200 overflow-hidden" @click.stop>
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/70">
                <div>
                    <h3 class="text-base font-black text-slate-900 flex items-center gap-2">
                        <i class="bi bi-whatsapp text-emerald-600"></i>
                        Convert WhatsApp Lead to Booking
                    </h3>
                    <p class="text-[11px] text-slate-500">Automatically preserves GCLID, FBCLID, UTM campaign &amp; session telemetry.</p>
                </div>
                <button type="button" @click="convertModalOpen = false" class="w-8 h-8 rounded-full bg-slate-200/70 text-slate-600 flex items-center justify-center cursor-pointer">
                    <i class="bi bi-x-lg text-xs"></i>
                </button>
            </div>

            <form :action="convertActionUrl" method="POST" class="p-6 space-y-4 text-xs">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Guest Full Name</label>
                        <input type="text" name="name" x-model="convertName" required class="w-full rounded-xl border border-slate-200 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Phone (E.164)</label>
                        <input type="text" name="phone" x-model="convertPhone" required class="w-full rounded-xl border border-slate-200 px-3 py-2 font-mono">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block font-bold text-slate-700 mb-1">Guest Email <span class="text-slate-400 font-normal">(Optional)</span></label>
                        <input type="email" name="email" x-model="convertEmail" placeholder="guest@example.com" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Select Tour</label>
                        <select name="tour_id" x-model="convertTourId" @change="onTourChange()" class="w-full rounded-xl border border-slate-200 px-3 py-2 bg-white">
                            @foreach($tours as $t)
                                <option value="{{ $t->id }}">{{ $t->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Package Tier</label>
                        <select name="tier_id" x-model="convertTierId" class="w-full rounded-xl border border-slate-200 px-3 py-2 bg-white">
                            <template x-for="tr in availableTiers" :key="tr.id">
                                <option :value="tr.id" x-text="tr.name + ' (AED ' + tr.price + ')'"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Tour Date</label>
                        <input type="date" name="tour_date" x-model="convertDate" required class="w-full rounded-xl border border-slate-200 px-3 py-2">
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Adults</label>
                            <input type="number" name="adults" min="1" max="200" x-model="convertAdults" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Children</label>
                            <input type="number" name="children" min="0" max="200" x-model="convertChildren" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                        </div>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Booking Status</label>
                        <select name="status" x-model="convertStatus" class="w-full rounded-xl border border-slate-200 px-3 py-2 bg-white">
                            <option value="confirmed">Confirmed (Cash on Pickup)</option>
                            <option value="pending">Pending Confirmation</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Override Total AED <span class="text-slate-400 font-normal">(Blank = Auto)</span></label>
                        <input type="number" step="0.01" min="0" name="total" x-model="convertTotal" placeholder="Auto-quoted from tier" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block font-bold text-slate-700 mb-1">Hotel / Pickup Location</label>
                        <input type="text" name="pickup_location" x-model="convertPickup" placeholder="Hotel name, room number, or Dubai area" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button" @click="convertModalOpen = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-bold cursor-pointer">Cancel</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold shadow-xs cursor-pointer">
                        <i class="bi bi-check2-circle me-1"></i> Create Attributed Booking
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
