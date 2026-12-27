@extends('layouts.admin')

@section('page_title', 'Inventory, Cut-Offs & Dynamic Yield Pricing')

@section('content')
@php
    $dayLabels = [
        1 => 'Mon',
        2 => 'Tue',
        3 => 'Wed',
        4 => 'Thu',
        5 => 'Fri',
        6 => 'Sat',
        7 => 'Sun',
    ];
    $ruleTypeBadges = [
        'seasonal' => ['label' => 'Seasonal Window', 'badge' => 'bg-indigo-50 text-indigo-700 border-indigo-200'],
        'day_of_week' => ['label' => 'Day of Week', 'badge' => 'bg-blue-50 text-blue-700 border-blue-200'],
        'early_bird' => ['label' => 'Early Bird', 'badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200'],
        'occupancy_surge' => ['label' => 'Occupancy Surge', 'badge' => 'bg-amber-50 text-amber-800 border-amber-200'],
    ];
@endphp

<div class="space-y-6">
    <!-- Top Header -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5 flex-wrap">
                <h1 class="text-2xl font-black text-slate-900 tracking-tight flex items-center gap-2.5">
                    <span class="w-9 h-9 rounded-xl bg-amber-500 text-white inline-flex items-center justify-center text-base shadow-xs">
                        <i class="bi bi-calendar2-range-fill"></i>
                    </span>
                    Inventory, Cut-Offs &amp; Yield Engine
                </h1>
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-slate-100 text-slate-700 border border-slate-200">
                    Asia/Dubai Now: {{ now('Asia/Dubai')->format('D, M j · H:i') }} GST
                </span>
            </div>
            <p class="text-xs text-slate-500 mt-1">
                Enforce real-time daily guest &amp; 4x4 vehicle caps, Dubai cut-off deadlines, date blackouts, and automated seasonal/occupancy yield pricing at checkout.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.inventory.index', ['tab' => 'matrix']) }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs shadow-xs transition">
                <i class="bi bi-grid-3x3-gap text-primary"></i> 7-Day Availability Matrix
            </a>
            <a href="{{ route('admin.inventory.index', ['tab' => 'pricing']) }}" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-primary hover:bg-primary-dark text-white font-bold text-xs shadow-xs transition">
                <i class="bi bi-graph-up-arrow"></i> Manage Yield Rules
            </a>
        </div>
    </div>

    <!-- Flash & Validation Alerts -->
    @if(! $schemaReady)
        <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs font-bold text-amber-800 flex items-center gap-2">
            <i class="bi bi-exclamation-triangle-fill text-amber-600 text-sm"></i>
            <span>Enterprise inventory tables are not migrated yet. Run <code>php artisan migrate</code> to activate full capacity and yield persistence.</span>
        </div>
    @endif
    @if(session('success'))
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-800 flex items-center gap-2">
            <i class="bi bi-check-circle-fill text-emerald-600 text-sm"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if(session('error'))
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-800 flex items-center gap-2">
            <i class="bi bi-exclamation-octagon-fill text-rose-600 text-sm"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif
    @if($errors->any())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-800 space-y-1">
            <div class="font-extrabold flex items-center gap-1.5"><i class="bi bi-x-circle-fill text-rose-600"></i> Please correct the following:</div>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- 5 Executive KPI Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Managed Tours</span>
                <span class="w-8 h-8 rounded-lg bg-slate-100 text-slate-600 flex items-center justify-center border border-slate-200"><i class="bi bi-compass-fill"></i></span>
            </div>
            <div class="text-2xl font-black text-slate-900">{{ number_format($stats['total_tours']) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">{{ number_format($activeTours->count()) }} active for checkout</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Capacity Capped</span>
                <span class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center border border-blue-100"><i class="bi bi-people-fill"></i></span>
            </div>
            <div class="text-2xl font-black text-blue-700">{{ number_format($stats['capped_tours']) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">Tours with guest or 4x4 fleet limits</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Active Blackouts</span>
                <span class="w-8 h-8 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center border border-rose-100"><i class="bi bi-calendar-x-fill"></i></span>
            </div>
            <div class="text-2xl font-black text-rose-700">{{ number_format($stats['active_blackouts']) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">Current &amp; upcoming closed dates</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Active Yield Rules</span>
                <span class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center border border-emerald-100"><i class="bi bi-lightning-charge-fill"></i></span>
            </div>
            <div class="text-2xl font-black text-emerald-700">{{ number_format($stats['active_pricing_rules']) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">{{ number_format($pricingRules->count()) }} total rules configured</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs col-span-2 lg:col-span-1">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Waiver Enforced</span>
                <span class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center border border-amber-100"><i class="bi bi-file-earmark-check-fill"></i></span>
            </div>
            <div class="text-2xl font-black text-amber-700">{{ number_format($stats['waiver_tours']) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">Tours requiring digital safety waiver</div>
        </div>
    </div>

    <!-- Main Tabbed Workspace -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="flex flex-wrap items-center gap-1 px-4 pt-3 border-b border-slate-200 bg-slate-50/70">
            <a href="{{ route('admin.inventory.index', ['tab' => 'capacities']) }}"
               class="px-4 py-2.5 text-xs font-extrabold rounded-t-xl border-b-2 transition inline-flex items-center gap-2 {{ $activeTab === 'capacities' ? 'border-primary text-primary bg-white' : 'border-transparent text-slate-600 hover:text-slate-900' }}">
                <i class="bi bi-sliders"></i>
                <span>Tour Capacities &amp; Cut-Offs</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ $activeTab === 'capacities' ? 'bg-primary/15 text-primary' : 'bg-slate-200 text-slate-700' }}">{{ $tours->count() }}</span>
            </a>

            <a href="{{ route('admin.inventory.index', ['tab' => 'blackouts']) }}"
               class="px-4 py-2.5 text-xs font-extrabold rounded-t-xl border-b-2 transition inline-flex items-center gap-2 {{ $activeTab === 'blackouts' ? 'border-rose-500 text-rose-700 bg-white' : 'border-transparent text-slate-600 hover:text-slate-900' }}">
                <i class="bi bi-calendar-x"></i>
                <span>Blackouts &amp; Overrides</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ $activeTab === 'blackouts' ? 'bg-rose-100 text-rose-700' : 'bg-slate-200 text-slate-700' }}">{{ $availabilityRules->count() }}</span>
            </a>

            <a href="{{ route('admin.inventory.index', ['tab' => 'pricing']) }}"
               class="px-4 py-2.5 text-xs font-extrabold rounded-t-xl border-b-2 transition inline-flex items-center gap-2 {{ $activeTab === 'pricing' ? 'border-emerald-600 text-emerald-700 bg-white' : 'border-transparent text-slate-600 hover:text-slate-900' }}">
                <i class="bi bi-graph-up-arrow"></i>
                <span>Dynamic Yield Rules</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ $activeTab === 'pricing' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-700' }}">{{ $pricingRules->count() }}</span>
            </a>

            <a href="{{ route('admin.inventory.index', ['tab' => 'matrix']) }}"
               class="px-4 py-2.5 text-xs font-extrabold rounded-t-xl border-b-2 transition inline-flex items-center gap-2 {{ $activeTab === 'matrix' ? 'border-blue-600 text-blue-700 bg-white' : 'border-transparent text-slate-600 hover:text-slate-900' }}">
                <i class="bi bi-grid-3x3-gap"></i>
                <span>7-Day Availability Matrix</span>
            </a>
        </div>

        <!-- TAB 1: TOUR CAPACITIES & CUT-OFF CONTROLS -->
        @if($activeTab === 'capacities')
            <div class="p-4 bg-slate-50/50 border-b border-slate-100 text-[11px] text-slate-600 flex flex-wrap items-center justify-between gap-2">
                <span>Leave <strong>Daily Guests</strong> or <strong>Daily Vehicles</strong> blank (or 0) for unlimited capacity. Cut-off time is strictly evaluated in <strong>Asia/Dubai (GST)</strong>.</span>
                <span class="font-bold text-slate-700">1 Vehicle = up to 6 guests</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-500">
                            <th class="px-4 py-3">Tour</th>
                            <th class="px-3 py-3 w-36">Daily Guest Cap</th>
                            <th class="px-3 py-3 w-36">Daily 4x4 Cap</th>
                            <th class="px-3 py-3 w-36">Same-Day Cut-Off</th>
                            <th class="px-3 py-3 w-36">Lead Notice (Hrs)</th>
                            <th class="px-3 py-3 w-32 text-center">Safety Waiver</th>
                            <th class="px-4 py-3 w-28 text-right">Save</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse($tours as $tour)
                            <tr class="hover:bg-slate-50/60 transition">
                                <td class="px-4 py-3">
                                    <div class="font-bold text-slate-900">{{ $tour->name }}</div>
                                    <div class="text-[11px] text-slate-400 flex items-center gap-2 mt-0.5">
                                        <span class="font-mono">#{{ $tour->id }}</span>
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase {{ $tour->status === 'active' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-500 border border-slate-200' }}">{{ $tour->status }}</span>
                                    </div>
                                </td>
                                <td colspan="6" class="p-0">
                                    <form action="{{ route('admin.inventory.tour-settings', $tour) }}" method="POST" class="grid grid-cols-12 items-center gap-2 px-3 py-2.5">
                                        @csrf
                                        <div class="col-span-2">
                                            <input type="number" name="daily_guest_capacity" min="0" max="5000" value="{{ $tour->daily_guest_capacity }}" placeholder="Unlimited"
                                                   aria-label="Daily guest capacity for {{ $tour->name }}"
                                                   class="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-800 outline-hidden focus:border-primary">
                                        </div>
                                        <div class="col-span-2">
                                            <input type="number" name="daily_vehicle_capacity" min="0" max="500" value="{{ $tour->daily_vehicle_capacity }}" placeholder="Unlimited"
                                                   aria-label="Daily vehicle capacity for {{ $tour->name }}"
                                                   class="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-800 outline-hidden focus:border-primary">
                                        </div>
                                        <div class="col-span-2">
                                            <input type="text" name="cutoff_time_dubai" value="{{ $tour->cutoff_time_dubai }}" placeholder="e.g. 13:30" maxlength="5"
                                                   aria-label="Dubai cut-off time HH:MM for {{ $tour->name }}"
                                                   class="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-mono font-semibold text-slate-800 outline-hidden focus:border-primary">
                                        </div>
                                        <div class="col-span-2">
                                            <input type="number" name="cutoff_hours_before" min="0" max="720" value="{{ (int) ($tour->cutoff_hours_before ?? 0) }}" placeholder="0"
                                                   aria-label="Advance notice hours for {{ $tour->name }}"
                                                   class="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-800 outline-hidden focus:border-primary">
                                        </div>
                                        <div class="col-span-2 flex justify-center">
                                            <label class="inline-flex items-center gap-1.5 cursor-pointer text-[11px] font-bold text-slate-700">
                                                <input type="checkbox" name="requires_waiver" value="1" {{ $tour->requires_waiver ? 'checked' : '' }} class="rounded border-slate-300 text-primary focus:ring-primary/30">
                                                <span>Required</span>
                                            </label>
                                        </div>
                                        <div class="col-span-2 text-right">
                                            <button type="submit" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-slate-900 hover:bg-primary text-white text-[11px] font-bold transition cursor-pointer">
                                                <i class="bi bi-check2"></i> Save
                                            </button>
                                        </div>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-10 text-center text-slate-500">No tours found in the database.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        <!-- TAB 2: BLACKOUT DATES & CAPACITY OVERRIDES -->
        @if($activeTab === 'blackouts')
            <div class="p-5 bg-slate-50/60 border-b border-slate-200" x-data="{ isClosed: true }">
                <h2 class="text-xs font-black uppercase tracking-wider text-slate-700 mb-3 flex items-center gap-1.5">
                    <i class="bi bi-plus-circle-fill text-rose-500"></i> Add Blackout Window or Date Capacity Override
                </h2>
                <form action="{{ route('admin.inventory.availability.store') }}" method="POST" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                    @csrf
                    <div class="md:col-span-3">
                        <label for="avTourId" class="block text-[11px] font-bold text-slate-700 mb-1">Tour</label>
                        <select id="avTourId" name="tour_id" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 outline-hidden focus:border-primary">
                            @foreach($tours as $t)
                                <option value="{{ $t->id }}">{{ $t->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label for="avStart" class="block text-[11px] font-bold text-slate-700 mb-1">Start Date</label>
                        <input type="date" id="avStart" name="start_date" value="{{ old('start_date', now('Asia/Dubai')->toDateString()) }}" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-hidden focus:border-primary">
                    </div>
                    <div class="md:col-span-2">
                        <label for="avEnd" class="block text-[11px] font-bold text-slate-700 mb-1">End Date</label>
                        <input type="date" id="avEnd" name="end_date" value="{{ old('end_date', now('Asia/Dubai')->toDateString()) }}" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-hidden focus:border-primary">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Rule Action</label>
                        <div class="flex rounded-xl border border-slate-200 bg-white p-0.5 text-[11px] font-bold">
                            <button type="button" @click="isClosed = true" :class="isClosed ? 'bg-rose-600 text-white' : 'text-slate-600'" class="flex-1 py-1.5 rounded-lg transition cursor-pointer">Blackout</button>
                            <button type="button" @click="isClosed = false" :class="!isClosed ? 'bg-blue-600 text-white' : 'text-slate-600'" class="flex-1 py-1.5 rounded-lg transition cursor-pointer">Override</button>
                        </div>
                        <input type="hidden" name="is_closed" :value="isClosed ? 1 : 0">
                    </div>
                    <div class="md:col-span-1" x-show="!isClosed" x-cloak>
                        <label for="avCapOverride" class="block text-[11px] font-bold text-slate-700 mb-1">Seats Cap</label>
                        <input type="number" id="avCapOverride" name="capacity_override" min="0" max="5000" placeholder="24" class="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-2 text-xs outline-hidden focus:border-primary">
                    </div>
                    <div :class="isClosed ? 'md:col-span-3' : 'md:col-span-2'">
                        <label for="avReason" class="block text-[11px] font-bold text-slate-700 mb-1">Guest-Facing Reason / Note</label>
                        <input type="text" id="avReason" name="reason" placeholder="e.g. Private VIP Buyout / Sandstorm Advisory" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-hidden focus:border-primary">
                    </div>
                    <div class="md:col-span-12 flex justify-end">
                        <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs shadow-xs transition cursor-pointer">
                            <i class="bi bi-calendar-plus"></i> Save Availability Rule
                        </button>
                    </div>
                </form>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-500">
                            <th class="px-4 py-3">Tour</th>
                            <th class="px-4 py-3">Date Window</th>
                            <th class="px-4 py-3">Rule Effect</th>
                            <th class="px-4 py-3">Reason / Note</th>
                            <th class="px-4 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse($availabilityRules as $rule)
                            <tr class="hover:bg-slate-50/60">
                                <td class="px-4 py-3 font-bold text-slate-900">{{ $rule->tour?->name ?? 'Tour #'.$rule->tour_id }}</td>
                                <td class="px-4 py-3 font-mono text-[11px] text-slate-700">
                                    {{ $rule->start_date?->format('Y-m-d') }} &rarr; {{ $rule->end_date?->format('Y-m-d') }}
                                </td>
                                <td class="px-4 py-3">
                                    @if($rule->is_closed)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-50 text-rose-700 border border-rose-200">
                                            <i class="bi bi-lock-fill"></i> Closed (Blackout)
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-blue-50 text-blue-700 border border-blue-200">
                                            <i class="bi bi-people-fill"></i> Cap Override: {{ $rule->capacity_override }} seats
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-slate-600">{{ $rule->reason ?: '—' }}</td>
                                <td class="px-4 py-3 text-right">
                                    <form action="{{ route('admin.inventory.availability.destroy', $rule->id) }}" method="POST" class="inline" onsubmit="return confirm('Remove this availability rule?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-rose-200 hover:bg-rose-50 text-rose-600 text-[11px] font-bold transition cursor-pointer">
                                            <i class="bi bi-trash"></i> Delete
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-6 py-10 text-center text-slate-500">No blackout windows or capacity overrides configured yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        <!-- TAB 3: DYNAMIC YIELD PRICING RULES -->
        @if($activeTab === 'pricing')
            <div class="p-5 bg-slate-50/60 border-b border-slate-200" x-data="{ ruleType: '{{ old('rule_type', 'seasonal') }}' }">
                <h2 class="text-xs font-black uppercase tracking-wider text-slate-700 mb-3 flex items-center gap-1.5">
                    <i class="bi bi-lightning-charge-fill text-emerald-600"></i> Create Dynamic Seasonal / Weekend / Surge / Early-Bird Rule
                </h2>
                <form action="{{ route('admin.inventory.pricing.store') }}" method="POST" class="space-y-4">
                    @csrf
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-3">
                        <div class="md:col-span-4">
                            <label for="prName" class="block text-[11px] font-bold text-slate-700 mb-1">Rule Name</label>
                            <input type="text" id="prName" name="name" value="{{ old('name') }}" required placeholder="e.g. New Year Peak +25% or Early Bird -10%" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-hidden focus:border-primary">
                        </div>
                        <div class="md:col-span-3">
                            <label for="prRuleType" class="block text-[11px] font-bold text-slate-700 mb-1">Trigger Type</label>
                            <select id="prRuleType" name="rule_type" x-model="ruleType" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-slate-800 outline-hidden focus:border-primary">
                                <option value="seasonal">Seasonal Date Range</option>
                                <option value="day_of_week">Day of Week (Weekend / Weekday)</option>
                                <option value="early_bird">Early Bird (Days Ahead)</option>
                                <option value="occupancy_surge">Occupancy Surge (% Full)</option>
                            </select>
                        </div>
                        <div class="md:col-span-3">
                            <label for="prTourId" class="block text-[11px] font-bold text-slate-700 mb-1">Tour Scope</label>
                            <select id="prTourId" name="tour_id" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-hidden focus:border-primary">
                                <option value="">All Tours (Global)</option>
                                @foreach($tours as $t)
                                    <option value="{{ $t->id }}">{{ $t->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="md:col-span-2">
                            <label for="prTierId" class="block text-[11px] font-bold text-slate-700 mb-1">Tier Scope</label>
                            <select id="prTierId" name="tier_id" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-hidden focus:border-primary">
                                <option value="">All Tiers</option>
                                @foreach($tiers as $tier)
                                    <option value="{{ $tier->id }}">{{ $tier->display_name ?: $tier->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <!-- Conditional Trigger Fields -->
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                        <template x-if="ruleType === 'seasonal' || ruleType === 'day_of_week'">
                            <div class="md:col-span-2">
                                <label class="block text-[11px] font-bold text-slate-700 mb-1">Start Date <span x-show="ruleType === 'day_of_week'" class="text-slate-400 font-normal">(Optional)</span></label>
                                <input type="date" name="start_date" value="{{ old('start_date') }}" :required="ruleType === 'seasonal'" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-hidden focus:border-primary">
                            </div>
                        </template>
                        <template x-if="ruleType === 'seasonal' || ruleType === 'day_of_week'">
                            <div class="md:col-span-2">
                                <label class="block text-[11px] font-bold text-slate-700 mb-1">End Date <span x-show="ruleType === 'day_of_week'" class="text-slate-400 font-normal">(Optional)</span></label>
                                <input type="date" name="end_date" value="{{ old('end_date') }}" :required="ruleType === 'seasonal'" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-hidden focus:border-primary">
                            </div>
                        </template>
                        <template x-if="ruleType === 'day_of_week'">
                            <div class="md:col-span-4">
                                <label class="block text-[11px] font-bold text-slate-700 mb-1">Active Days (ISO Mon–Sun)</label>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach($dayLabels as $iso => $lbl)
                                        <label class="inline-flex items-center gap-1 px-2 py-1.5 rounded-lg border border-slate-200 bg-white text-[11px] font-bold cursor-pointer">
                                            <input type="checkbox" name="days_of_week[]" value="{{ $iso }}" class="rounded border-slate-300 text-primary">
                                            <span>{{ $lbl }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </template>
                        <template x-if="ruleType === 'early_bird'">
                            <div class="md:col-span-3">
                                <label class="block text-[11px] font-bold text-slate-700 mb-1">Minimum Days Ahead</label>
                                <input type="number" name="min_days_ahead" min="1" max="365" value="{{ old('min_days_ahead', 14) }}" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-hidden focus:border-primary">
                            </div>
                        </template>
                        <template x-if="ruleType === 'occupancy_surge'">
                            <div class="md:col-span-3">
                                <label class="block text-[11px] font-bold text-slate-700 mb-1">Min Occupancy Threshold (%)</label>
                                <input type="number" name="min_occupancy_pct" min="1" max="100" value="{{ old('min_occupancy_pct', 75) }}" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-hidden focus:border-primary">
                            </div>
                        </template>

                        <div class="md:col-span-2">
                            <label for="prAdjType" class="block text-[11px] font-bold text-slate-700 mb-1">Adjustment Type</label>
                            <select id="prAdjType" name="adjustment_type" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-hidden focus:border-primary">
                                <option value="percent">Percentage (%)</option>
                                <option value="fixed_aed">Fixed Amount (AED)</option>
                            </select>
                        </div>
                        <div class="md:col-span-2">
                            <label for="prAdjVal" class="block text-[11px] font-bold text-slate-700 mb-1">Value (+/-)</label>
                            <input type="number" step="0.01" id="prAdjVal" name="adjustment_value" value="{{ old('adjustment_value', '15') }}" required placeholder="+15 or -10" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono outline-hidden focus:border-primary">
                        </div>
                        <div class="md:col-span-1">
                            <label for="prPriority" class="block text-[11px] font-bold text-slate-700 mb-1">Priority</label>
                            <input type="number" id="prPriority" name="priority" value="{{ old('priority', 10) }}" class="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-2 text-xs outline-hidden focus:border-primary">
                        </div>
                        <div class="md:col-span-2 flex items-center justify-end gap-2">
                            <input type="hidden" name="is_active" value="1">
                            <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-xs transition cursor-pointer">
                                <i class="bi bi-plus-lg"></i> Add Rule
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-500">
                            <th class="px-4 py-3">Rule &amp; Scope</th>
                            <th class="px-4 py-3">Trigger Condition</th>
                            <th class="px-4 py-3">Price Adjustment</th>
                            <th class="px-4 py-3 text-center">Priority</th>
                            <th class="px-4 py-3 text-center">Status</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse($pricingRules as $pr)
                            @php
                                $badgeMeta = $ruleTypeBadges[$pr->rule_type] ?? ['label' => ucfirst($pr->rule_type), 'badge' => 'bg-slate-100 text-slate-700 border-slate-200'];
                                $isDiscount = (float) $pr->adjustment_value < 0;
                            @endphp
                            <tr class="hover:bg-slate-50/60">
                                <td class="px-4 py-3">
                                    <div class="font-bold text-slate-900">{{ $pr->name }}</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5">
                                        Tour: <strong class="text-slate-700">{{ $pr->tour?->name ?? 'All Tours' }}</strong> ·
                                        Tier: <strong class="text-slate-700">{{ $pr->tier ? ($pr->tier->display_name ?: $pr->tier->name) : 'All Tiers' }}</strong>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-bold border {{ $badgeMeta['badge'] }}">{{ $badgeMeta['label'] }}</span>
                                    <div class="text-[11px] text-slate-600 mt-1 font-mono">
                                        @if($pr->rule_type === 'seasonal')
                                            {{ $pr->start_date?->format('Y-m-d') }} &rarr; {{ $pr->end_date?->format('Y-m-d') }}
                                        @elseif($pr->rule_type === 'day_of_week')
                                            {{ collect((array) $pr->days_of_week)->map(fn ($d) => $dayLabels[(int) $d === 0 ? 7 : (int) $d] ?? $d)->implode(', ') }}
                                        @elseif($pr->rule_type === 'early_bird')
                                            &ge; {{ $pr->min_days_ahead }} days ahead
                                        @elseif($pr->rule_type === 'occupancy_surge')
                                            &ge; {{ $pr->min_occupancy_pct }}% booked capacity
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-extrabold font-mono {{ $isDiscount ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-800 border border-amber-200' }}">
                                        {{ (float) $pr->adjustment_value > 0 ? '+' : '' }}{{ number_format((float) $pr->adjustment_value, 2) }}{{ $pr->adjustment_type === 'percent' ? '%' : ' AED' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-center font-mono font-bold text-slate-600">{{ $pr->priority }}</td>
                                <td class="px-4 py-3 text-center">
                                    @if($pr->is_active)
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200">Active</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-slate-100 text-slate-500 border border-slate-200">Paused</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right space-x-1.5 whitespace-nowrap">
                                    <form action="{{ route('admin.inventory.pricing.toggle', $pr->id) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-700 text-[11px] font-bold transition cursor-pointer">
                                            <i class="bi {{ $pr->is_active ? 'bi-pause-fill' : 'bi-play-fill' }}"></i> {{ $pr->is_active ? 'Pause' : 'Enable' }}
                                        </button>
                                    </form>
                                    <form action="{{ route('admin.inventory.pricing.destroy', $pr->id) }}" method="POST" class="inline" onsubmit="return confirm('Delete pricing rule {{ addslashes($pr->name) }}?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-rose-200 hover:bg-rose-50 text-rose-600 text-[11px] font-bold transition cursor-pointer">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-10 text-center text-slate-500">No dynamic yield pricing rules configured. Base database prices apply uniformly across all dates.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        <!-- TAB 4: 7-DAY LIVE AVAILABILITY & OCCUPANCY MATRIX -->
        @if($activeTab === 'matrix')
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-500">
                            <th class="px-4 py-3 min-w-[220px]">Active Tour</th>
                            @foreach($horizonDates as $d)
                                <th class="px-3 py-3 text-center">
                                    <div>{{ $d['label'] }}</div>
                                    <div class="text-[10px] font-semibold text-slate-400">{{ $d['short'] }}</div>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse($activeTours as $tour)
                            <tr class="hover:bg-slate-50/50">
                                <td class="px-4 py-3">
                                    <div class="font-bold text-slate-900">{{ $tour->name }}</div>
                                    <div class="text-[10px] text-slate-400">
                                        Cap: {{ $tour->daily_guest_capacity ?: '∞' }} guests · {{ $tour->daily_vehicle_capacity ?: '∞' }} 4x4s
                                        @if($tour->cutoff_time_dubai) · Cut-off {{ $tour->cutoff_time_dubai }} @endif
                                    </div>
                                </td>
                                @foreach($horizonDates as $d)
                                    @php $cell = $matrix[$tour->id][$d['ymd']] ?? null; @endphp
                                    <td class="px-2 py-2.5 text-center">
                                        @if(! $cell)
                                            <span class="text-slate-300">—</span>
                                        @elseif(! $cell['available'])
                                            <div class="rounded-xl border border-rose-200 bg-rose-50 px-2 py-1.5 text-[10px] font-extrabold text-rose-700" title="{{ $cell['message'] }}">
                                                <div>{{ str_replace('_', ' ', ucfirst((string) $cell['reason_code'])) }}</div>
                                                <div class="font-mono font-normal text-rose-600">{{ $cell['booked'] }} booked</div>
                                            </div>
                                        @else
                                            @php
                                                $occ = $cell['occupancy_pct'];
                                                $tone = ($occ !== null && $occ >= 80)
                                                    ? 'border-amber-300 bg-amber-50 text-amber-800'
                                                    : 'border-emerald-200 bg-emerald-50/70 text-emerald-800';
                                            @endphp
                                            <div class="rounded-xl border {{ $tone }} px-2 py-1.5 text-[10px] font-bold">
                                                @if($cell['capacity'] !== null)
                                                    <div class="font-mono">{{ $cell['booked'] }}/{{ $cell['capacity'] }}</div>
                                                    <div class="text-[9px] opacity-80">{{ $cell['remaining'] }} left</div>
                                                @else
                                                    <div class="font-mono">{{ $cell['booked'] }} pax</div>
                                                    <div class="text-[9px] opacity-75">Open ∞</div>
                                                @endif
                                            </div>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-6 py-10 text-center text-slate-500">No active tours found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
