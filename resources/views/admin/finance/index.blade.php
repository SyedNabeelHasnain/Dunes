@extends('layouts.admin')

@section('page_title', 'Financial Ledger, UAE 5% VAT & P&L')

@section('content')
@php
    $nowDubai = now('Asia/Dubai');
    $currentQuery = [
        'from_date' => $filters['from_date'],
        'to_date' => $filters['to_date'],
        'tour_id' => $filters['tour_id'],
        'date_field' => $filters['date_field'],
    ];
    $totalDeductions = round(
        (float) $summary['supplier_and_camp_cogs']
        + (float) $summary['gateway_fees_estimated']
        + (float) $summary['partner_commissions_total'],
        2
    );
@endphp

<div class="space-y-6">
    <!-- Top Header & Primary Export -->
    <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5 flex-wrap">
                <h1 class="text-2xl font-black text-slate-900 tracking-tight flex items-center gap-2.5">
                    <span class="w-9 h-9 rounded-xl bg-emerald-600 text-white inline-flex items-center justify-center text-base shadow-xs">
                        <i class="bi bi-cash-coin"></i>
                    </span>
                    Financial Ledger &amp; UAE VAT Center
                </h1>
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200 font-mono">
                    TRN: {{ $companyTrn ?: 'Not Set' }}
                </span>
            </div>
            <p class="text-xs text-slate-500 mt-1">
                Real-time True Net Profit P&amp;L (Excl. 5% UAE VAT, Supplier/Camp COGS, Ziina Gateway Fees &amp; B2B Partner Commissions) plus FTA-compliant sequential Tax Invoices.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.finance.index', array_merge($currentQuery, ['tab' => 'cost_rules'])) }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs shadow-xs transition">
                <i class="bi bi-sliders2 text-primary"></i> Unit Cost Rules ({{ $costRules->count() }})
            </a>
            <a href="{{ route('admin.finance.export-csv', $currentQuery) }}" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-xs transition">
                <i class="bi bi-file-earmark-spreadsheet"></i> Export P&amp;L CSV ({{ number_format($summary['bookings_count']) }} rows)
            </a>
        </div>
    </div>

    <!-- Alerts -->
    @if(! $schemaReady)
        <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs font-bold text-amber-800 flex items-center gap-2">
            <i class="bi bi-exclamation-triangle-fill text-amber-600 text-sm"></i>
            <span>Financial tables (<code>tour_cost_rules</code>, <code>tax_invoices</code>) are not migrated yet. Run <code>php artisan migrate</code>.</span>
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
            <div class="font-extrabold flex items-center gap-1.5"><i class="bi bi-x-circle-fill text-rose-600"></i> Validation failed:</div>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Period Filter & Quick Presets -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-4 space-y-3">
        <div class="flex flex-wrap items-center gap-2 pb-2.5 border-b border-slate-100">
            <span class="text-[11px] font-black uppercase tracking-wider text-slate-400 me-1">Period Presets:</span>
            <a href="{{ route('admin.finance.index', ['tab' => $activeTab, 'from_date' => $nowDubai->copy()->startOfMonth()->toDateString(), 'to_date' => $nowDubai->copy()->endOfMonth()->toDateString(), 'date_field' => $filters['date_field']]) }}"
               class="px-2.5 py-1 rounded-full text-[11px] font-bold border border-slate-200 bg-slate-50 hover:bg-primary/10 hover:text-primary text-slate-700 transition">This Month</a>
            <a href="{{ route('admin.finance.index', ['tab' => $activeTab, 'from_date' => $nowDubai->copy()->subDays(29)->toDateString(), 'to_date' => $nowDubai->toDateString(), 'date_field' => $filters['date_field']]) }}"
               class="px-2.5 py-1 rounded-full text-[11px] font-bold border border-slate-200 bg-slate-50 hover:bg-primary/10 hover:text-primary text-slate-700 transition">Last 30 Days</a>
            <a href="{{ route('admin.finance.index', ['tab' => $activeTab, 'from_date' => $nowDubai->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), 'to_date' => $nowDubai->copy()->subMonthNoOverflow()->endOfMonth()->toDateString(), 'date_field' => $filters['date_field']]) }}"
               class="px-2.5 py-1 rounded-full text-[11px] font-bold border border-slate-200 bg-slate-50 hover:bg-primary/10 hover:text-primary text-slate-700 transition">Last Month</a>
            <a href="{{ route('admin.finance.index', ['tab' => $activeTab, 'from_date' => $nowDubai->copy()->startOfQuarter()->toDateString(), 'to_date' => $nowDubai->copy()->endOfQuarter()->toDateString(), 'date_field' => $filters['date_field']]) }}"
               class="px-2.5 py-1 rounded-full text-[11px] font-bold border border-slate-200 bg-slate-50 hover:bg-primary/10 hover:text-primary text-slate-700 transition">This Quarter (FTA VAT)</a>
            <a href="{{ route('admin.finance.index', ['tab' => $activeTab, 'from_date' => $nowDubai->copy()->startOfYear()->toDateString(), 'to_date' => $nowDubai->toDateString(), 'date_field' => $filters['date_field']]) }}"
               class="px-2.5 py-1 rounded-full text-[11px] font-bold border border-slate-200 bg-slate-50 hover:bg-primary/10 hover:text-primary text-slate-700 transition">Year to Date</a>
        </div>

        <form action="{{ route('admin.finance.index') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
            <input type="hidden" name="tab" value="{{ $activeTab }}">
            <div class="lg:col-span-2">
                <label for="finFrom" class="block text-[11px] font-bold text-slate-600 mb-1">From Date</label>
                <input type="date" id="finFrom" name="from_date" value="{{ $filters['from_date'] }}" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-800 outline-hidden focus:border-primary">
            </div>
            <div class="lg:col-span-2">
                <label for="finTo" class="block text-[11px] font-bold text-slate-600 mb-1">To Date</label>
                <input type="date" id="finTo" name="to_date" value="{{ $filters['to_date'] }}" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-800 outline-hidden focus:border-primary">
            </div>
            <div class="lg:col-span-4">
                <label for="finTour" class="block text-[11px] font-bold text-slate-600 mb-1">Filter by Tour</label>
                <select id="finTour" name="tour_id" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 outline-hidden focus:border-primary">
                    <option value="">All Tours</option>
                    @foreach($tours as $t)
                        <option value="{{ $t->id }}" {{ (int) ($filters['tour_id'] ?? 0) === (int) $t->id ? 'selected' : '' }}>{{ $t->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-2">
                <label for="finDateField" class="block text-[11px] font-bold text-slate-600 mb-1">Date Basis</label>
                <select id="finDateField" name="date_field" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 outline-hidden focus:border-primary">
                    <option value="tour_date" {{ $filters['date_field'] === 'tour_date' ? 'selected' : '' }}>Tour Supply Date</option>
                    <option value="created_at" {{ $filters['date_field'] === 'created_at' ? 'selected' : '' }}>Booking Created Date</option>
                </select>
            </div>
            <div class="lg:col-span-2">
                <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-primary hover:bg-primary-dark text-white font-bold text-xs shadow-xs transition cursor-pointer">
                    <i class="bi bi-funnel-fill"></i> Run P&amp;L
                </button>
            </div>
        </form>
    </div>

    <!-- 6 Executive Financial KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Gross Revenue (Incl. VAT)</div>
            <div class="text-xl font-black text-slate-900 mt-1">AED {{ number_format($summary['gross_revenue'], 2) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">{{ number_format($summary['bookings_count']) }} confirmed · {{ number_format($summary['guests_count']) }} pax</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Net Ex-VAT / 5% VAT</div>
            <div class="text-xl font-black text-indigo-700 mt-1">AED {{ number_format($summary['net_ex_vat_revenue'], 2) }}</div>
            <div class="text-[11px] text-amber-700 font-bold mt-1">FTA VAT Payable: AED {{ number_format($summary['vat_collected_5pct'], 2) }}</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Online (Ziina) Collected</div>
            <div class="text-xl font-black text-blue-700 mt-1">AED {{ number_format($summary['ziina_online_collected'], 2) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">Cash Collected: AED {{ number_format($summary['cash_on_pickup_collected'], 2) }}</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Outstanding Due</div>
            <div class="text-xl font-black text-amber-700 mt-1">AED {{ number_format($summary['outstanding_balance_due'], 2) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">Cash on pickup &amp; partial balances</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">COGS + Fees + B2B</div>
            <div class="text-xl font-black text-rose-700 mt-1">AED {{ number_format($totalDeductions, 2) }}</div>
            <div class="text-[10px] text-slate-500 mt-1">
                COGS {{ number_format($summary['supplier_and_camp_cogs'], 0) }} · Fee {{ number_format($summary['gateway_fees_estimated'], 0) }} · B2B {{ number_format($summary['partner_commissions_total'], 0) }}
            </div>
        </div>

        <div class="bg-white rounded-2xl border {{ $summary['true_net_profit'] >= 0 ? 'border-emerald-200 bg-emerald-50/30' : 'border-rose-200 bg-rose-50/30' }} p-4 shadow-xs">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">True Net Profit</div>
            <div class="text-xl font-black {{ $summary['true_net_profit'] >= 0 ? 'text-emerald-700' : 'text-rose-700' }} mt-1">AED {{ number_format($summary['true_net_profit'], 2) }}</div>
            <div class="text-[11px] font-bold {{ $summary['true_net_profit'] >= 0 ? 'text-emerald-700' : 'text-rose-700' }} mt-1">
                Margin: {{ number_format($summary['net_margin_pct'], 1) }}% · Rules: {{ $summary['cost_rule_coverage_pct'] }}%
            </div>
        </div>
    </div>

    <!-- Main Tabbed Container -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="flex flex-wrap items-center gap-1 px-4 pt-3 border-b border-slate-200 bg-slate-50/70">
            <a href="{{ route('admin.finance.index', array_merge($currentQuery, ['tab' => 'overview'])) }}"
               class="px-4 py-2.5 text-xs font-extrabold rounded-t-xl border-b-2 transition inline-flex items-center gap-2 {{ $activeTab === 'overview' ? 'border-emerald-600 text-emerald-700 bg-white' : 'border-transparent text-slate-600 hover:text-slate-900' }}">
                <i class="bi bi-pie-chart-fill"></i>
                <span>P&amp;L Breakdown</span>
            </a>

            <a href="{{ route('admin.finance.index', array_merge($currentQuery, ['tab' => 'ledger'])) }}"
               class="px-4 py-2.5 text-xs font-extrabold rounded-t-xl border-b-2 transition inline-flex items-center gap-2 {{ $activeTab === 'ledger' ? 'border-blue-600 text-blue-700 bg-white' : 'border-transparent text-slate-600 hover:text-slate-900' }}">
                <i class="bi bi-journal-text"></i>
                <span>Booking Ledger &amp; Invoices</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ $activeTab === 'ledger' ? 'bg-blue-100 text-blue-700' : 'bg-slate-200 text-slate-700' }}">{{ $summary['bookings_count'] }}</span>
            </a>

            <a href="{{ route('admin.finance.index', array_merge($currentQuery, ['tab' => 'cost_rules'])) }}"
               class="px-4 py-2.5 text-xs font-extrabold rounded-t-xl border-b-2 transition inline-flex items-center gap-2 {{ $activeTab === 'cost_rules' ? 'border-amber-500 text-amber-700 bg-white' : 'border-transparent text-slate-600 hover:text-slate-900' }}">
                <i class="bi bi-calculator"></i>
                <span>Tour Unit Cost Rules</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ $activeTab === 'cost_rules' ? 'bg-amber-100 text-amber-800' : 'bg-slate-200 text-slate-700' }}">{{ $costRules->count() }}</span>
            </a>

            <a href="{{ route('admin.finance.index', array_merge($currentQuery, ['tab' => 'invoices'])) }}"
               class="px-4 py-2.5 text-xs font-extrabold rounded-t-xl border-b-2 transition inline-flex items-center gap-2 {{ $activeTab === 'invoices' ? 'border-indigo-600 text-indigo-700 bg-white' : 'border-transparent text-slate-600 hover:text-slate-900' }}">
                <i class="bi bi-receipt"></i>
                <span>UAE VAT TRN &amp; Issued Invoices</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ $activeTab === 'invoices' ? 'bg-indigo-100 text-indigo-700' : 'bg-slate-200 text-slate-700' }}">{{ $recentInvoices->count() }}</span>
            </a>
        </div>

        <!-- TAB 1: P&L BREAKDOWNS (BY TOUR & BY CHANNEL) -->
        @if($activeTab === 'overview')
            <div class="p-5 space-y-6">
                <!-- P&L Waterfall Strip -->
                <div class="rounded-2xl border border-slate-200 bg-slate-50/60 p-4 grid grid-cols-2 md:grid-cols-6 gap-3 text-xs">
                    <div>
                        <div class="text-[10px] font-bold uppercase text-slate-400">1. Gross Sales</div>
                        <div class="font-black text-slate-900 text-sm font-mono mt-0.5">AED {{ number_format($summary['gross_revenue'], 2) }}</div>
                    </div>
                    <div>
                        <div class="text-[10px] font-bold uppercase text-amber-600">2. Less 5% VAT</div>
                        <div class="font-black text-amber-700 text-sm font-mono mt-0.5">-{{ number_format($summary['vat_collected_5pct'], 2) }}</div>
                    </div>
                    <div>
                        <div class="text-[10px] font-bold uppercase text-slate-400">3. Net Revenue</div>
                        <div class="font-black text-indigo-700 text-sm font-mono mt-0.5">{{ number_format($summary['net_ex_vat_revenue'], 2) }}</div>
                    </div>
                    <div>
                        <div class="text-[10px] font-bold uppercase text-rose-600">4. Less COGS</div>
                        <div class="font-black text-rose-700 text-sm font-mono mt-0.5">-{{ number_format($summary['supplier_and_camp_cogs'], 2) }}</div>
                    </div>
                    <div>
                        <div class="text-[10px] font-bold uppercase text-rose-600">5. Fees &amp; B2B</div>
                        <div class="font-black text-rose-700 text-sm font-mono mt-0.5">-{{ number_format($summary['gateway_fees_estimated'] + $summary['partner_commissions_total'], 2) }}</div>
                    </div>
                    <div>
                        <div class="text-[10px] font-bold uppercase text-emerald-700">6. Net Profit</div>
                        <div class="font-black text-emerald-700 text-sm font-mono mt-0.5">AED {{ number_format($summary['true_net_profit'], 2) }}</div>
                    </div>
                </div>

                <!-- Profitability by Tour -->
                <div>
                    <h2 class="text-xs font-black uppercase tracking-wider text-slate-700 mb-3">Profitability by Tour</h2>
                    <div class="overflow-x-auto rounded-xl border border-slate-200">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-black uppercase tracking-wider text-slate-500">
                                    <th class="px-4 py-2.5">Tour</th>
                                    <th class="px-3 py-2.5 text-center">Bookings</th>
                                    <th class="px-3 py-2.5 text-center">Guests</th>
                                    <th class="px-3 py-2.5 text-right">Gross (AED)</th>
                                    <th class="px-3 py-2.5 text-right">Net Ex-VAT</th>
                                    <th class="px-3 py-2.5 text-right">COGS</th>
                                    <th class="px-3 py-2.5 text-right">Fees + B2B</th>
                                    <th class="px-4 py-2.5 text-right">Net Profit</th>
                                    <th class="px-3 py-2.5 text-right">Margin</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse($summary['by_tour'] as $tb)
                                    <tr class="hover:bg-slate-50/70">
                                        <td class="px-4 py-2.5 font-bold text-slate-900">{{ $tb['tour_name'] }}</td>
                                        <td class="px-3 py-2.5 text-center font-mono">{{ $tb['bookings_count'] }}</td>
                                        <td class="px-3 py-2.5 text-center font-mono">{{ $tb['guests_count'] }}</td>
                                        <td class="px-3 py-2.5 text-right font-mono">{{ number_format($tb['gross_revenue'], 2) }}</td>
                                        <td class="px-3 py-2.5 text-right font-mono">{{ number_format($tb['net_ex_vat_revenue'], 2) }}</td>
                                        <td class="px-3 py-2.5 text-right font-mono text-rose-600">{{ number_format($tb['supplier_and_camp_cogs'], 2) }}</td>
                                        <td class="px-3 py-2.5 text-right font-mono text-rose-600">{{ number_format($tb['gateway_fees_estimated'] + $tb['partner_commissions_total'], 2) }}</td>
                                        <td class="px-4 py-2.5 text-right font-mono font-bold {{ $tb['true_net_profit'] >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ number_format($tb['true_net_profit'], 2) }}</td>
                                        <td class="px-3 py-2.5 text-right font-mono font-bold">{{ number_format($tb['net_margin_pct'], 1) }}%</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="9" class="px-4 py-8 text-center text-slate-500">No confirmed or completed bookings in this period.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Profitability by Traffic Channel -->
                <div>
                    <h2 class="text-xs font-black uppercase tracking-wider text-slate-700 mb-3">Profitability by Acquisition Channel</h2>
                    <div class="overflow-x-auto rounded-xl border border-slate-200">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-black uppercase tracking-wider text-slate-500">
                                    <th class="px-4 py-2.5">Traffic Channel</th>
                                    <th class="px-3 py-2.5 text-center">Bookings</th>
                                    <th class="px-3 py-2.5 text-center">Guests</th>
                                    <th class="px-3 py-2.5 text-right">Gross Revenue (AED)</th>
                                    <th class="px-3 py-2.5 text-right">Net Ex-VAT (AED)</th>
                                    <th class="px-4 py-2.5 text-right">True Net Profit (AED)</th>
                                    <th class="px-3 py-2.5 text-right">Margin</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse($summary['by_channel'] as $cb)
                                    <tr class="hover:bg-slate-50/70">
                                        <td class="px-4 py-2.5 font-bold text-slate-900">{{ $cb['channel'] }}</td>
                                        <td class="px-3 py-2.5 text-center font-mono">{{ $cb['bookings_count'] }}</td>
                                        <td class="px-3 py-2.5 text-center font-mono">{{ $cb['guests_count'] }}</td>
                                        <td class="px-3 py-2.5 text-right font-mono">{{ number_format($cb['gross_revenue'], 2) }}</td>
                                        <td class="px-3 py-2.5 text-right font-mono">{{ number_format($cb['net_ex_vat_revenue'], 2) }}</td>
                                        <td class="px-4 py-2.5 text-right font-mono font-bold {{ $cb['true_net_profit'] >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ number_format($cb['true_net_profit'], 2) }}</td>
                                        <td class="px-3 py-2.5 text-right font-mono font-bold">{{ number_format($cb['net_margin_pct'], 1) }}%</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="px-4 py-8 text-center text-slate-500">No channel data available for this period.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif

        <!-- TAB 2: BOOKING LEDGER WITH 1-CLICK TAX INVOICE PDF -->
        @if($activeTab === 'ledger')
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-slate-200 text-[10px] font-black uppercase tracking-wider text-slate-500">
                            <th class="px-4 py-3">Booking &amp; Guest</th>
                            <th class="px-3 py-3">Tour / Pax</th>
                            <th class="px-3 py-3">Payment</th>
                            <th class="px-3 py-3 text-right">Gross / VAT</th>
                            <th class="px-3 py-3 text-right">COGS / Fees</th>
                            <th class="px-3 py-3 text-right">Net Profit</th>
                            <th class="px-4 py-3 text-right">UAE Tax Invoice</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($summary['rows'] as $row)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-3">
                                    <div class="font-mono font-bold text-slate-900">#{{ $row['reference'] }}</div>
                                    <div class="text-[11px] text-slate-600">{{ $row['customer_name'] }}</div>
                                    <div class="text-[10px] text-slate-400">Supply: {{ $row['tour_date'] ?: '—' }} · {{ $row['traffic_channel'] }}</div>
                                </td>
                                <td class="px-3 py-3">
                                    <div class="font-bold text-slate-800">{{ $row['tour_name'] }}</div>
                                    <div class="text-[11px] text-slate-500">{{ $row['tier_name'] }} · {{ $row['adults'] }}A/{{ $row['children'] }}C ({{ $row['vehicles'] }}x 4x4)</div>
                                </td>
                                <td class="px-3 py-3">
                                    <div class="capitalize font-bold text-slate-700">{{ $row['payment_method'] }}</div>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $row['payment_status'] === 'paid' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-800 border border-amber-200' }}">
                                        {{ $row['payment_status'] }}
                                    </span>
                                    @if($row['outstanding_balance_due'] > 0)
                                        <div class="text-[10px] text-amber-700 font-mono mt-0.5">Due: {{ number_format($row['outstanding_balance_due'], 2) }}</div>
                                    @endif
                                </td>
                                <td class="px-3 py-3 text-right font-mono">
                                    <div class="font-bold text-slate-900">{{ number_format($row['gross_revenue'], 2) }}</div>
                                    <div class="text-[10px] text-slate-500">VAT: {{ number_format($row['vat_collected_5pct'], 2) }}</div>
                                </td>
                                <td class="px-3 py-3 text-right font-mono">
                                    <div class="text-rose-600">{{ number_format($row['supplier_and_camp_cogs'], 2) }}</div>
                                    <div class="text-[10px] text-slate-500">
                                        Fee {{ number_format($row['gateway_fees_estimated'], 2) }}
                                        @if($row['partner_commissions_total'] > 0) · B2B {{ number_format($row['partner_commissions_total'], 2) }} @endif
                                    </div>
                                </td>
                                <td class="px-3 py-3 text-right font-mono">
                                    <div class="font-bold {{ $row['true_net_profit'] >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ number_format($row['true_net_profit'], 2) }}</div>
                                    <div class="text-[10px] text-slate-400">{{ number_format($row['net_margin_pct'], 1) }}%</div>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <a href="{{ route('admin.finance.invoices.download', $row['booking_id']) }}"
                                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-indigo-200 bg-indigo-50 hover:bg-indigo-600 hover:text-white text-indigo-700 text-[11px] font-bold transition">
                                        <i class="bi bi-file-earmark-pdf-fill"></i>
                                        <span>{{ $row['invoice_number'] ?: 'Issue VAT PDF' }}</span>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-10 text-center text-slate-500">No confirmed/completed bookings matched the selected date range.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        <!-- TAB 3: TOUR UNIT COST RULES (COGS & GATEWAY FEES) -->
        @if($activeTab === 'cost_rules')
            <div class="p-5 bg-slate-50/60 border-b border-slate-200">
                <h2 class="text-xs font-black uppercase tracking-wider text-slate-700 mb-3 flex items-center gap-1.5">
                    <i class="bi bi-plus-circle-fill text-amber-500"></i> Configure Supplier, Camp, Vehicle &amp; Gateway Cost Rule
                </h2>
                <form action="{{ route('admin.finance.cost-rules.store') }}" method="POST" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                    @csrf
                    <div class="md:col-span-3">
                        <label for="crTour" class="block text-[11px] font-bold text-slate-700 mb-1">Tour</label>
                        <select id="crTour" name="tour_id" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-hidden focus:border-primary">
                            @foreach($tours as $t)
                                <option value="{{ $t->id }}">{{ $t->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label for="crTier" class="block text-[11px] font-bold text-slate-700 mb-1">Tier (Optional)</label>
                        <select id="crTier" name="tier_id" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-hidden focus:border-primary">
                            <option value="">All Tiers (Tour Default)</option>
                            @foreach($tiers as $tier)
                                <option value="{{ $tier->id }}">{{ $tier->display_name ?: $tier->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label for="crAdult" class="block text-[11px] font-bold text-slate-700 mb-1">Adult Cost (AED)</label>
                        <input type="number" step="0.01" min="0" id="crAdult" name="adult_unit_cost" value="{{ old('adult_unit_cost', '45.00') }}" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono outline-hidden focus:border-primary">
                    </div>
                    <div class="md:col-span-2">
                        <label for="crChild" class="block text-[11px] font-bold text-slate-700 mb-1">Child Cost (AED)</label>
                        <input type="number" step="0.01" min="0" id="crChild" name="child_unit_cost" value="{{ old('child_unit_cost', '30.00') }}" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono outline-hidden focus:border-primary">
                    </div>
                    <div class="md:col-span-3">
                        <label for="crVehicle" class="block text-[11px] font-bold text-slate-700 mb-1">Vehicle Dispatch Cost (AED / 4x4)</label>
                        <input type="number" step="0.01" min="0" id="crVehicle" name="vehicle_dispatch_cost" value="{{ old('vehicle_dispatch_cost', '150.00') }}" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono outline-hidden focus:border-primary">
                    </div>

                    <div class="md:col-span-2">
                        <label for="crGwPct" class="block text-[11px] font-bold text-slate-700 mb-1">Gateway Fee (%)</label>
                        <input type="number" step="0.01" min="0" max="30" id="crGwPct" name="gateway_fee_pct" value="{{ old('gateway_fee_pct', '2.90') }}" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono outline-hidden focus:border-primary">
                    </div>
                    <div class="md:col-span-2">
                        <label for="crGwFixed" class="block text-[11px] font-bold text-slate-700 mb-1">Gateway Fixed (AED)</label>
                        <input type="number" step="0.01" min="0" max="500" id="crGwFixed" name="gateway_fixed_aed" value="{{ old('gateway_fixed_aed', '1.00') }}" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono outline-hidden focus:border-primary">
                    </div>
                    <div class="md:col-span-6">
                        <label for="crNotes" class="block text-[11px] font-bold text-slate-700 mb-1">Cost Breakdown Notes</label>
                        <input type="text" id="crNotes" name="notes" value="{{ old('notes') }}" placeholder="e.g. Camp dinner + Lahbab fuel + driver allowance" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-hidden focus:border-primary">
                    </div>
                    <div class="md:col-span-2">
                        <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-white font-bold text-xs shadow-xs transition cursor-pointer">
                            <i class="bi bi-save"></i> Save Cost Rule
                        </button>
                    </div>
                </form>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-slate-200 text-[10px] font-black uppercase tracking-wider text-slate-500">
                            <th class="px-4 py-3">Tour &amp; Tier</th>
                            <th class="px-3 py-3 text-right">Adult COGS</th>
                            <th class="px-3 py-3 text-right">Child COGS</th>
                            <th class="px-3 py-3 text-right">Vehicle Dispatch</th>
                            <th class="px-3 py-3 text-right">Online Gateway Fee</th>
                            <th class="px-3 py-3">Notes</th>
                            <th class="px-4 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($costRules as $cr)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-3">
                                    <div class="font-bold text-slate-900">{{ $cr->tour?->name ?? 'Tour #'.$cr->tour_id }}</div>
                                    <div class="text-[11px] text-slate-500">{{ $cr->tier ? ($cr->tier->display_name ?: $cr->tier->name) : 'All Tiers (Default Fallback)' }}</div>
                                </td>
                                <td class="px-3 py-3 text-right font-mono">AED {{ number_format((float) $cr->adult_unit_cost, 2) }}</td>
                                <td class="px-3 py-3 text-right font-mono">AED {{ number_format((float) $cr->child_unit_cost, 2) }}</td>
                                <td class="px-3 py-3 text-right font-mono">AED {{ number_format((float) $cr->vehicle_dispatch_cost, 2) }}</td>
                                <td class="px-3 py-3 text-right font-mono">{{ number_format((float) $cr->gateway_fee_pct, 2) }}% + {{ number_format((float) $cr->gateway_fixed_aed, 2) }} AED</td>
                                <td class="px-3 py-3 text-slate-500">{{ $cr->notes ?: '—' }}</td>
                                <td class="px-4 py-3 text-right">
                                    <form action="{{ route('admin.finance.cost-rules.destroy', $cr->id) }}" method="POST" class="inline" onsubmit="return confirm('Delete this unit cost rule?');">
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
                                <td colspan="7" class="px-6 py-10 text-center text-slate-500">No unit cost rules defined yet. Add rules above to compute accurate Supplier COGS &amp; Net Margin.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        <!-- TAB 4: UAE VAT TRN SETTINGS & ISSUED TAX INVOICES -->
        @if($activeTab === 'invoices')
            <div class="p-5 bg-slate-50/60 border-b border-slate-200">
                <h2 class="text-xs font-black uppercase tracking-wider text-slate-700 mb-3 flex items-center gap-1.5">
                    <i class="bi bi-building-check text-indigo-600"></i> UAE Federal Tax Authority (FTA) Legal Entity &amp; TRN
                </h2>
                <form action="{{ route('admin.finance.trn.update') }}" method="POST" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                    @csrf
                    <div class="md:col-span-5">
                        <label for="companyLegalName" class="block text-[11px] font-bold text-slate-700 mb-1">Registered Company Legal Name</label>
                        <input type="text" id="companyLegalName" name="company_legal_name" value="{{ old('company_legal_name', $companyLegalName) }}" required class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold outline-hidden focus:border-primary">
                    </div>
                    <div class="md:col-span-4">
                        <label for="companyTrnNumber" class="block text-[11px] font-bold text-slate-700 mb-1">UAE Tax Registration Number (15-Digit TRN)</label>
                        <input type="text" id="companyTrnNumber" name="company_trn_number" value="{{ old('company_trn_number', $companyTrn) }}" required placeholder="100000000000003" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-mono font-bold outline-hidden focus:border-primary">
                    </div>
                    <div class="md:col-span-3">
                        <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs shadow-xs transition cursor-pointer">
                            <i class="bi bi-shield-check"></i> Save TRN Profile
                        </button>
                    </div>
                </form>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-slate-200 text-[10px] font-black uppercase tracking-wider text-slate-500">
                            <th class="px-4 py-3">Invoice Number</th>
                            <th class="px-3 py-3">Booking / Guest</th>
                            <th class="px-3 py-3 text-right">Net Ex-VAT</th>
                            <th class="px-3 py-3 text-right">VAT 5%</th>
                            <th class="px-3 py-3 text-right">Gross Total</th>
                            <th class="px-3 py-3 text-right">Balance Due</th>
                            <th class="px-3 py-3">Issued At</th>
                            <th class="px-4 py-3 text-right">PDF</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($recentInvoices as $inv)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-3 font-mono font-bold text-indigo-700">{{ $inv->invoice_number }}</td>
                                <td class="px-3 py-3">
                                    <div class="font-bold text-slate-900">{{ $inv->customer_name }}</div>
                                    <div class="text-[11px] text-slate-500 font-mono">
                                        @if($inv->booking) #{{ $inv->booking->reference }} · {{ $inv->booking->tour_name }} @else Booking #{{ $inv->booking_id }} @endif
                                    </div>
                                </td>
                                <td class="px-3 py-3 text-right font-mono">{{ number_format((float) $inv->net_taxable_amount, 2) }}</td>
                                <td class="px-3 py-3 text-right font-mono text-amber-700">{{ number_format((float) $inv->vat_amount, 2) }}</td>
                                <td class="px-3 py-3 text-right font-mono font-bold">{{ number_format((float) $inv->gross_total, 2) }}</td>
                                <td class="px-3 py-3 text-right font-mono {{ (float) $inv->balance_due > 0 ? 'text-rose-600 font-bold' : 'text-emerald-700' }}">
                                    {{ number_format((float) $inv->balance_due, 2) }}
                                </td>
                                <td class="px-3 py-3 text-[11px] text-slate-500">{{ $inv->issued_at?->timezone('Asia/Dubai')->format('M d, Y H:i') }}</td>
                                <td class="px-4 py-3 text-right">
                                    @if($inv->booking)
                                        <a href="{{ route('admin.finance.invoices.download', $inv->booking_id) }}" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 hover:bg-indigo-600 hover:text-white text-indigo-700 text-[11px] font-bold transition">
                                            <i class="bi bi-download"></i> PDF
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-6 py-10 text-center text-slate-500">No tax invoices issued yet. Click <strong>Issue VAT PDF</strong> on any booking in the <em>Booking Ledger &amp; Invoices</em> tab.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
