@extends('layouts.admin')

@section('page_title', 'B2B Partners & Concierge Desk')

@section('content')
<div class="space-y-6"
     x-data="{
        createOpen: {{ $errors->any() && old('_modal') === 'create' ? 'true' : 'false' }},
        editOpen: {{ $errors->any() && old('_modal') === 'edit' ? 'true' : 'false' }},
        copyToast: '',
        editAction: '{{ old('_edit_action', '') }}',
        editForm: {
            id: {{ json_encode(old('_edit_id', '')) }},
            name: {{ json_encode(old('name', '')) }},
            company_name: {{ json_encode(old('company_name', '')) }},
            partner_type: {{ json_encode(old('partner_type', 'hotel_concierge')) }},
            code: {{ json_encode(old('code', '')) }},
            contact_email: {{ json_encode(old('contact_email', '')) }},
            contact_phone: {{ json_encode(old('contact_phone', '')) }},
            commission_type: {{ json_encode(old('commission_type', 'percent')) }},
            commission_rate: {{ json_encode(old('commission_rate', '10')) }},
            guest_discount_pct: {{ json_encode(old('guest_discount_pct', '0')) }},
            notes: {{ json_encode(old('notes', '')) }},
        },
        openEdit(partner, actionUrl) {
            this.editAction = actionUrl;
            this.editForm = {
                id: partner.id,
                name: partner.name || '',
                company_name: partner.company_name || '',
                partner_type: partner.partner_type || 'hotel_concierge',
                code: partner.code || '',
                contact_email: partner.contact_email || '',
                contact_phone: partner.contact_phone || '',
                commission_type: partner.commission_type || 'percent',
                commission_rate: partner.commission_rate ?? 10,
                guest_discount_pct: partner.guest_discount_pct ?? 0,
                notes: partner.notes || '',
            };
            this.editOpen = true;
        },
        copyUrl(text, label) {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(() => {
                    this.copyToast = label + ' copied to clipboard';
                    setTimeout(() => { this.copyToast = ''; }, 2600);
                });
            } else {
                const ta = document.createElement('textarea');
                ta.value = text;
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                document.body.removeChild(ta);
                this.copyToast = label + ' copied to clipboard';
                setTimeout(() => { this.copyToast = ''; }, 2600);
            }
        }
     }">

    <!-- Clipboard Toast -->
    <div x-show="copyToast !== ''"
         x-transition
         x-cloak
         class="fixed bottom-5 right-5 z-50 px-4 py-2.5 rounded-xl bg-slate-900 text-white text-xs font-bold shadow-xl border border-slate-700 flex items-center gap-2">
        <i class="bi bi-clipboard-check-fill text-emerald-400"></i>
        <span x-text="copyToast"></span>
    </div>

    <!-- Top Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-900 tracking-tight">B2B Partners &amp; Hotel Concierge Desk</h1>
            <p class="text-xs text-slate-500 mt-0.5">Manage hotel concierges, travel agencies, holiday-home hosts &amp; affiliates, track earned commissions, settle payouts, and issue tokenized booking desks.</p>
        </div>
        <div class="flex items-center gap-2">
            <button type="button"
                    @click="createOpen = true"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-primary hover:bg-primary-dark text-white font-bold text-xs shadow-xs transition-all cursor-pointer">
                <i class="bi bi-building-add text-sm"></i>
                <span>Add B2B Partner</span>
            </button>
        </div>
    </div>

    <!-- Flash & Validation Alerts -->
    @if (session('success'))
        <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold flex items-center gap-2">
            <i class="bi bi-check-circle-fill text-emerald-600 text-sm shrink-0"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if (session('info'))
        <div class="p-3.5 rounded-xl bg-sky-50 border border-sky-200 text-sky-800 text-xs font-bold flex items-center gap-2">
            <i class="bi bi-info-circle-fill text-sky-600 text-sm shrink-0"></i>
            <span>{{ session('info') }}</span>
        </div>
    @endif
    @if (session('error'))
        <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold flex items-center gap-2">
            <i class="bi bi-exclamation-octagon-fill text-rose-600 text-sm shrink-0"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif
    @if ($errors->any())
        <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
            <div class="font-bold flex items-center gap-1.5">
                <i class="bi bi-exclamation-triangle-fill text-rose-600"></i>
                <span>Please correct the following errors:</span>
            </div>
            <ul class="list-disc pl-5 space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- 4 Key Performance Metric Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-5">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Active Partners</span>
                <span class="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                    <i class="bi bi-buildings-fill text-sm"></i>
                </span>
            </div>
            <div class="text-2xl font-black text-slate-900">
                {{ number_format($kpis['active_partners']) }}
                <span class="text-sm font-bold text-slate-400">/ {{ number_format($kpis['total_partners']) }}</span>
            </div>
            <span class="text-[11px] text-slate-400 mt-1 block">{{ number_format($kpis['total_bookings']) }} attributed bookings</span>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-5">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Gross Revenue</span>
                <span class="w-8 h-8 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center">
                    <i class="bi bi-cash-stack text-sm"></i>
                </span>
            </div>
            <div class="text-2xl font-black text-slate-900">AED {{ number_format($kpis['gross_revenue'], 2) }}</div>
            <span class="text-[11px] text-slate-400 mt-1 block">Confirmed &amp; completed B2B sales</span>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-5">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Earned Commission</span>
                <span class="w-8 h-8 rounded-xl bg-primary/10 text-primary flex items-center justify-center">
                    <i class="bi bi-award-fill text-sm"></i>
                </span>
            </div>
            <div class="text-2xl font-black text-primary">AED {{ number_format($kpis['total_commission'], 2) }}</div>
            <span class="text-[11px] text-slate-400 mt-1 block">Lifetime partner earnings</span>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-5">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Unpaid vs Settled</span>
                <span class="w-8 h-8 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
                    <i class="bi bi-wallet2 text-sm"></i>
                </span>
            </div>
            <div class="text-2xl font-black text-amber-600">AED {{ number_format($kpis['unpaid_commission'], 2) }}</div>
            <span class="text-[11px] text-emerald-600 font-bold mt-1 block">
                Settled: AED {{ number_format($kpis['settled_commission'], 2) }}
            </span>
        </div>
    </div>

    <!-- Filters & Partner Ledger Table -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-5 space-y-5">
        <form method="GET" action="{{ route('admin.partners.index') }}">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                <div class="lg:col-span-5 sm:col-span-2">
                    <label class="block text-xs font-bold uppercase text-slate-500 tracking-wider mb-1.5">Search Partner</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                            <i class="bi bi-search text-xs"></i>
                        </div>
                        <input type="text"
                               name="search"
                               value="{{ $search }}"
                               placeholder="Partner name, hotel/company, code, email..."
                               class="w-full rounded-xl border border-slate-200 pl-9 pr-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all outline-hidden">
                    </div>
                </div>

                <div class="lg:col-span-3">
                    <label class="block text-xs font-bold uppercase text-slate-500 tracking-wider mb-1.5">Partner Type</label>
                    <select name="partner_type"
                            onchange="this.form.submit()"
                            class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs text-slate-800 focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all outline-hidden bg-white">
                        <option value="">All Partner Types</option>
                        @foreach ($partnerTypes as $typeKey => $typeLabel)
                            <option value="{{ $typeKey }}" {{ $partnerType === $typeKey ? 'selected' : '' }}>{{ $typeLabel }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="lg:col-span-2">
                    <label class="block text-xs font-bold uppercase text-slate-500 tracking-wider mb-1.5">Status</label>
                    <select name="status"
                            onchange="this.form.submit()"
                            class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs text-slate-800 focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all outline-hidden bg-white">
                        <option value="">All Statuses</option>
                        <option value="active" {{ $status === 'active' ? 'selected' : '' }}>Active</option>
                        <option value="suspended" {{ $status === 'suspended' ? 'selected' : '' }}>Suspended</option>
                    </select>
                </div>

                <div class="lg:col-span-2 flex items-center gap-2">
                    <button type="submit" class="flex-1 inline-flex items-center justify-center px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition shadow-xs cursor-pointer">
                        Filter
                    </button>
                    @if ($search !== '' || $partnerType !== '' || $status !== '')
                        <a href="{{ route('admin.partners.index') }}"
                           class="inline-flex items-center justify-center p-2.5 rounded-xl border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 text-xs font-bold shadow-2xs transition"
                           title="Reset Filters">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    @endif
                </div>
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs text-slate-700">
                <thead class="bg-slate-50/80 text-[11px] font-bold text-slate-500 uppercase tracking-wider border-b border-slate-200">
                    <tr>
                        <th class="py-3 px-4">Partner &amp; Contact</th>
                        <th class="py-3 px-4">Code &amp; Desk Links</th>
                        <th class="py-3 px-4">Commission &amp; Perk</th>
                        <th class="py-3 px-4 text-right">Bookings / Revenue</th>
                        <th class="py-3 px-4 text-right">Commission Ledger</th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse ($partners as $partner)
                        @php
                            $referralUrl = url('/?partner='.$partner->code);
                            $portalUrl = route('partner.portal.show', $partner->portal_token);
                            $typeBadge = match ($partner->partner_type) {
                                'hotel_concierge' => 'bg-amber-50 text-amber-800 border-amber-200',
                                'travel_agent' => 'bg-sky-50 text-sky-800 border-sky-200',
                                'holiday_home' => 'bg-violet-50 text-violet-800 border-violet-200',
                                default => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                            };
                        @endphp
                        <tr class="hover:bg-slate-50/60 transition-colors align-top">
                            <td class="py-3.5 px-4 min-w-[200px]">
                                <div class="font-bold text-slate-900 text-sm">{{ $partner->name }}</div>
                                @if ($partner->company_name)
                                    <div class="text-slate-500 font-medium mt-0.5">{{ $partner->company_name }}</div>
                                @endif
                                <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $typeBadge }}">
                                        {{ $partnerTypes[$partner->partner_type] ?? ucfirst(str_replace('_', ' ', (string) $partner->partner_type)) }}
                                    </span>
                                </div>
                                @if ($partner->contact_email || $partner->contact_phone)
                                    <div class="mt-1.5 text-[11px] text-slate-400 space-y-0.5">
                                        @if ($partner->contact_email)
                                            <div class="truncate max-w-[220px]"><i class="bi bi-envelope me-1"></i>{{ $partner->contact_email }}</div>
                                        @endif
                                        @if ($partner->contact_phone)
                                            <div><i class="bi bi-telephone me-1"></i>{{ $partner->contact_phone }}</div>
                                        @endif
                                    </div>
                                @endif
                            </td>

                            <td class="py-3.5 px-4 min-w-[240px]">
                                <div class="flex items-center gap-1.5 mb-2">
                                    <span class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-mono font-bold text-[11px] tracking-wider">
                                        {{ $partner->code }}
                                    </span>
                                </div>
                                <div class="space-y-1.5">
                                    <div class="flex items-center gap-1.5">
                                        <button type="button"
                                                @click="copyUrl(@js($referralUrl), 'Referral URL')"
                                                class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-semibold transition cursor-pointer"
                                                title="{{ $referralUrl }}">
                                            <i class="bi bi-link-45deg text-primary"></i>
                                            <span>Copy Referral URL</span>
                                        </button>
                                        <a href="{{ $referralUrl }}" target="_blank" rel="noopener" class="text-slate-400 hover:text-primary p-1" title="Open Referral Link">
                                            <i class="bi bi-box-arrow-up-right text-[11px]"></i>
                                        </a>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <button type="button"
                                                @click="copyUrl(@js($portalUrl), 'Concierge Desk URL')"
                                                class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 border border-amber-200 text-amber-900 text-[11px] font-semibold transition cursor-pointer"
                                                title="{{ $portalUrl }}">
                                            <i class="bi bi-key-fill text-amber-600"></i>
                                            <span>Copy Concierge Desk</span>
                                        </button>
                                        <a href="{{ $portalUrl }}" target="_blank" rel="noopener" class="text-amber-600 hover:text-amber-800 p-1" title="Open Tokenized Concierge Portal">
                                            <i class="bi bi-box-arrow-up-right text-[11px]"></i>
                                        </a>
                                    </div>
                                </div>
                            </td>

                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <div class="font-bold text-slate-900">
                                    @if ($partner->commission_type === 'fixed_per_guest')
                                        AED {{ number_format($partner->commission_rate, 2) }} <span class="text-slate-400 font-normal">/ guest</span>
                                    @else
                                        {{ rtrim(rtrim(number_format($partner->commission_rate, 2), '0'), '.') }}% <span class="text-slate-400 font-normal">of net</span>
                                    @endif
                                </div>
                                <div class="text-[11px] mt-1">
                                    @if ($partner->guest_discount_pct > 0)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 font-bold">
                                            <i class="bi bi-tag-fill text-[10px]"></i>
                                            {{ rtrim(rtrim(number_format($partner->guest_discount_pct, 2), '0'), '.') }}% guest perk
                                        </span>
                                    @else
                                        <span class="text-slate-400">Standard public pricing</span>
                                    @endif
                                </div>
                            </td>

                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <div class="font-black text-slate-900">{{ number_format($partner->bookings_count) }} <span class="font-medium text-slate-400">bookings</span></div>
                                <div class="text-[11px] font-bold text-slate-600 mt-0.5">AED {{ number_format($partner->gross_revenue, 2) }}</div>
                                <div class="text-[10px] text-slate-400 mt-0.5">{{ number_format($partner->confirmed_bookings_count) }} confirmed/completed</div>
                            </td>

                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <div class="font-black text-slate-900">AED {{ number_format($partner->total_commission, 2) }}</div>
                                <div class="text-[11px] font-bold {{ $partner->unpaid_commission > 0 ? 'text-amber-600' : 'text-slate-400' }} mt-0.5">
                                    Unpaid: AED {{ number_format($partner->unpaid_commission, 2) }}
                                </div>
                                <div class="text-[11px] font-semibold text-emerald-600 mt-0.5">
                                    Settled: AED {{ number_format($partner->settled_commission, 2) }}
                                </div>
                            </td>

                            <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                @if ($partner->status === 'active')
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold text-[11px]">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Active
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-rose-50 text-rose-700 border border-rose-200 font-bold text-[11px]">
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span> Suspended
                                    </span>
                                @endif
                            </td>

                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button"
                                            @click="openEdit(@js($partner->only(['id', 'name', 'company_name', 'partner_type', 'code', 'contact_email', 'contact_phone', 'commission_type', 'commission_rate', 'guest_discount_pct', 'notes'])), @js(route('admin.partners.update', $partner->id)))"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-[11px] transition cursor-pointer"
                                            title="Edit Partner">
                                        <i class="bi bi-pencil-square"></i> Edit
                                    </button>

                                    <form method="POST" action="{{ route('admin.partners.toggle', $partner->id) }}" class="inline">
                                        @csrf
                                        <button type="submit"
                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border text-[11px] font-bold transition cursor-pointer {{ $partner->status === 'active' ? 'border-amber-200 bg-amber-50 hover:bg-amber-100 text-amber-800' : 'border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800' }}"
                                                title="{{ $partner->status === 'active' ? 'Suspend Partner' : 'Activate Partner' }}">
                                            <i class="bi {{ $partner->status === 'active' ? 'bi-pause-circle' : 'bi-play-circle' }}"></i>
                                            {{ $partner->status === 'active' ? 'Suspend' : 'Activate' }}
                                        </button>
                                    </form>

                                    <form method="POST"
                                          action="{{ route('admin.partners.settle', $partner->id) }}"
                                          class="inline"
                                          onsubmit="return confirm('Mark {{ $partner->unsettled_bookings_count }} unsettled booking(s) totaling AED {{ number_format($partner->unpaid_commission, 2) }} as settled for {{ addslashes($partner->name) }}?');">
                                        @csrf
                                        <button type="submit"
                                                @disabled($partner->unsettled_bookings_count === 0)
                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] font-bold transition {{ $partner->unsettled_bookings_count > 0 ? 'bg-emerald-600 hover:bg-emerald-700 text-white shadow-2xs cursor-pointer' : 'bg-slate-100 text-slate-400 cursor-not-allowed' }}"
                                                title="Settle Unpaid Commissions">
                                            <i class="bi bi-check2-all"></i> Settle
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-12 px-4 text-center text-slate-400">
                                <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3 text-xl">
                                    <i class="bi bi-buildings"></i>
                                </div>
                                <div class="font-bold text-slate-700 text-sm">No B2B partners configured yet</div>
                                <p class="text-xs text-slate-500 mt-1">Onboard your first hotel concierge desk, travel agency, or holiday-home partner to unlock instant referral tracking &amp; commission ledgers.</p>
                                <button type="button" @click="createOpen = true" class="mt-3 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-primary hover:bg-primary-dark text-white text-xs font-bold shadow-xs transition cursor-pointer">
                                    <i class="bi bi-plus-lg"></i> Add B2B Partner
                                </button>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Create Partner Modal -->
    <div x-show="createOpen"
         x-cloak
         x-transition.opacity
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
        <div @click.outside="createOpen = false"
             class="w-full max-w-xl bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
            <div class="px-5 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <h2 class="text-base font-black text-slate-900">Add B2B Partner</h2>
                    <p class="text-[11px] text-slate-500">Generates a unique referral code and secure concierge booking desk token.</p>
                </div>
                <button type="button" @click="createOpen = false" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 transition cursor-pointer">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
            <form method="POST" action="{{ route('admin.partners.store') }}" class="p-5 space-y-4 text-xs">
                @csrf
                <input type="hidden" name="_modal" value="create">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Partner / Contact Name *</label>
                        <input type="text" name="name" required value="{{ old('_modal') === 'create' ? old('name') : '' }}" placeholder="e.g. Concierge Desk — Atlantis" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-slate-800 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-hidden">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Hotel / Agency / Company</label>
                        <input type="text" name="company_name" value="{{ old('_modal') === 'create' ? old('company_name') : '' }}" placeholder="e.g. Atlantis The Palm LLC" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-slate-800 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-hidden">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Partner Type *</label>
                        <select name="partner_type" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-slate-800 bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-hidden">
                            @foreach ($partnerTypes as $k => $label)
                                <option value="{{ $k }}" {{ (old('_modal') === 'create' ? old('partner_type', 'hotel_concierge') : 'hotel_concierge') === $k ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Unique Partner Code *</label>
                        <input type="text" name="code" required value="{{ old('_modal') === 'create' ? old('code') : '' }}" placeholder="e.g. ATLANTIS01" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-mono uppercase text-slate-800 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-hidden">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Contact Email</label>
                        <input type="email" name="contact_email" value="{{ old('_modal') === 'create' ? old('contact_email') : '' }}" placeholder="concierge@hotel.ae" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-slate-800 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-hidden">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Contact Phone / WhatsApp</label>
                        <input type="text" name="contact_phone" value="{{ old('_modal') === 'create' ? old('contact_phone') : '' }}" placeholder="+971 50 000 0000" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-slate-800 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-hidden">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Commission Structure *</label>
                        <select name="commission_type" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-slate-800 bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-hidden">
                            @foreach ($commissionTypes as $k => $label)
                                <option value="{{ $k }}" {{ (old('_modal') === 'create' ? old('commission_type', 'percent') : 'percent') === $k ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Commission Rate *</label>
                            <input type="number" step="0.01" min="0" name="commission_rate" required value="{{ old('_modal') === 'create' ? old('commission_rate', '10') : '10' }}" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-slate-800 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-hidden">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Guest Discount %</label>
                            <input type="number" step="0.01" min="0" max="100" name="guest_discount_pct" value="{{ old('_modal') === 'create' ? old('guest_discount_pct', '0') : '0' }}" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-slate-800 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-hidden">
                        </div>
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Internal Notes / Payout Terms</label>
                    <textarea name="notes" rows="2" placeholder="Bank transfer details, settlement cadence (weekly/monthly), key desk contacts..." class="w-full rounded-xl border border-slate-200 px-3 py-2 text-slate-800 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-hidden">{{ old('_modal') === 'create' ? old('notes') : '' }}</textarea>
                </div>
                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="createOpen = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 font-bold cursor-pointer">Cancel</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-primary hover:bg-primary-dark text-white font-bold shadow-xs cursor-pointer">Create Partner</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Partner Modal -->
    <div x-show="editOpen"
         x-cloak
         x-transition.opacity
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
        <div @click.outside="editOpen = false"
             class="w-full max-w-xl bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
            <div class="px-5 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <h2 class="text-base font-black text-slate-900">Edit B2B Partner</h2>
                    <p class="text-[11px] text-slate-500">Update contact details, commission rate, or guest discount perk.</p>
                </div>
                <button type="button" @click="editOpen = false" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 transition cursor-pointer">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
            <form method="POST" :action="editAction" class="p-5 space-y-4 text-xs">
                @csrf
                @method('PUT')
                <input type="hidden" name="_modal" value="edit">
                <input type="hidden" name="_edit_id" :value="editForm.id">
                <input type="hidden" name="_edit_action" :value="editAction">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Partner / Contact Name *</label>
                        <input type="text" name="name" required x-model="editForm.name" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-slate-800 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-hidden">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Hotel / Agency / Company</label>
                        <input type="text" name="company_name" x-model="editForm.company_name" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-slate-800 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-hidden">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Partner Type *</label>
                        <select name="partner_type" required x-model="editForm.partner_type" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-slate-800 bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-hidden">
                            @foreach ($partnerTypes as $k => $label)
                                <option value="{{ $k }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Unique Partner Code *</label>
                        <input type="text" name="code" required x-model="editForm.code" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-mono uppercase text-slate-800 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-hidden">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Contact Email</label>
                        <input type="email" name="contact_email" x-model="editForm.contact_email" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-slate-800 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-hidden">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Contact Phone / WhatsApp</label>
                        <input type="text" name="contact_phone" x-model="editForm.contact_phone" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-slate-800 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-hidden">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Commission Structure *</label>
                        <select name="commission_type" required x-model="editForm.commission_type" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-slate-800 bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-hidden">
                            @foreach ($commissionTypes as $k => $label)
                                <option value="{{ $k }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Commission Rate *</label>
                            <input type="number" step="0.01" min="0" name="commission_rate" required x-model="editForm.commission_rate" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-slate-800 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-hidden">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Guest Discount %</label>
                            <input type="number" step="0.01" min="0" max="100" name="guest_discount_pct" x-model="editForm.guest_discount_pct" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-slate-800 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-hidden">
                        </div>
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Internal Notes / Payout Terms</label>
                    <textarea name="notes" rows="2" x-model="editForm.notes" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-slate-800 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-hidden"></textarea>
                </div>
                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="editOpen = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 font-bold cursor-pointer">Cancel</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-primary hover:bg-primary-dark text-white font-bold shadow-xs cursor-pointer">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
