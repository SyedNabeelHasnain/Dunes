<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="{{ $pageRobots ?? 'noindex, nofollow' }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>B2B Concierge Desk — {{ $partner->name }} | Dunes Discovery Tourism</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-icons/1.11.3/font/bootstrap-icons.min.css') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-950 text-slate-100 min-h-screen font-sans antialiased">
@php
    $referralUrl = url('/?partner='.$partner->code);
    $partnerTypeLabels = [
        'hotel_concierge' => 'Hotel Concierge',
        'travel_agent' => 'Travel Agent',
        'holiday_home' => 'Holiday Home Partner',
        'affiliate' => 'Affiliate Partner',
    ];
    $toursCatalog = $tours->map(function ($tour) {
        $tiers = $tour->tiers->map(function ($tier) use ($tour) {
            $price = (float) ($tier->pivot->price ?? 0);
            $childPrice = isset($tier->pivot->child_price) && (float) $tier->pivot->child_price > 0
                ? (float) $tier->pivot->child_price
                : round($price * 0.70, 2);
            $priceType = \App\Models\Tier::normalizePriceType($tier->pivot->price_type ?? 'per person', $tour);
            $isUnit = \App\Models\Tier::isUnitPriceType($priceType, $tour);
            $capacity = $isUnit ? \App\Models\Tier::resolveUnitCapacity($tier->pivot, $tier, $priceType) : 1;

            return [
                'id' => (int) $tier->id,
                'name' => (string) ($tier->display_name ?: $tier->name),
                'price' => $price,
                'child_price' => $childPrice,
                'price_type' => $priceType,
                'is_unit' => $isUnit,
                'capacity' => max(1, (int) $capacity),
            ];
        })->values();

        return [
            'id' => (int) $tour->id,
            'name' => (string) $tour->name,
            'tiers' => $tiers,
        ];
    })->values();
@endphp

<!-- Top Navigation Header -->
<header class="sticky top-0 z-30 bg-slate-950/95 backdrop-blur-md border-b border-slate-800/90">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
            <div class="w-10 h-10 rounded-xl bg-amber-500/15 border border-amber-500/35 text-amber-400 flex items-center justify-center shrink-0">
                <i class="bi bi-building-check text-lg"></i>
            </div>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-sm sm:text-base font-black text-white tracking-tight truncate">{{ $partner->name }}</h1>
                    <span class="px-2 py-0.5 rounded-full bg-amber-500/15 border border-amber-500/30 text-amber-300 text-[10px] font-bold uppercase tracking-wider">
                        {{ $partnerTypeLabels[$partner->partner_type] ?? 'B2B Partner' }}
                    </span>
                </div>
                <div class="text-xs text-slate-400 flex flex-wrap items-center gap-x-3 gap-y-0.5 mt-0.5">
                    @if ($partner->company_name)
                        <span>{{ $partner->company_name }}</span>
                    @endif
                    <span class="font-mono text-slate-300">Code: <strong>{{ $partner->code }}</strong></span>
                    <span class="text-emerald-400 font-semibold">
                        @if ($partner->commission_type === 'fixed_per_guest')
                            AED {{ number_format($partner->commission_rate, 2) }} / guest commission
                        @else
                            {{ rtrim(rtrim(number_format($partner->commission_rate, 2), '0'), '.') }}% commission
                        @endif
                    </span>
                    @if ($partner->guest_discount_pct > 0)
                        <span class="text-sky-300 font-semibold">
                            {{ rtrim(rtrim(number_format($partner->guest_discount_pct, 2), '0'), '.') }}% guest discount
                        </span>
                    @endif
                </div>
            </div>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            <button type="button"
                    id="copyReferralBtn"
                    data-url="{{ $referralUrl }}"
                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 border border-slate-700 text-xs font-bold text-slate-200 transition cursor-pointer">
                <i class="bi bi-link-45deg text-amber-400"></i>
                <span id="copyReferralLabel">Copy Guest Referral Link</span>
            </button>
        </div>
    </div>
</header>

<main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <!-- Partner Commission & Sales KPIs -->
    <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-2xl bg-slate-900/90 border border-slate-800 p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Earned Commission</div>
            <div class="text-2xl font-black text-amber-400 mt-1">AED {{ number_format($kpis['earned_commission'], 2) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">Total accrued earnings</div>
        </div>

        <div class="rounded-2xl bg-slate-900/90 border border-slate-800 p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Unsettled Balance</div>
            <div class="text-2xl font-black text-white mt-1">AED {{ number_format($kpis['unsettled_balance'], 2) }}</div>
            <div class="text-[11px] text-amber-300/90 mt-1">Awaiting next payout settlement</div>
        </div>

        <div class="rounded-2xl bg-slate-900/90 border border-slate-800 p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Settled Total</div>
            <div class="text-2xl font-black text-emerald-400 mt-1">AED {{ number_format($kpis['settled_total'], 2) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">Paid out commissions</div>
        </div>

        <div class="rounded-2xl bg-slate-900/90 border border-slate-800 p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Confirmed Bookings</div>
            <div class="text-2xl font-black text-sky-400 mt-1">{{ number_format($kpis['total_bookings']) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">Gross sales: AED {{ number_format($kpis['gross_revenue'], 2) }}</div>
        </div>
    </section>

    <!-- Flash Feedback Banners -->
    @if (session('success'))
        <div class="p-4 rounded-2xl bg-emerald-500/10 border border-emerald-500/35 text-emerald-200 text-xs sm:text-sm space-y-2.5">
            <div class="flex items-start gap-2.5 font-bold">
                <i class="bi bi-check-circle-fill text-emerald-400 text-base mt-0.5 shrink-0"></i>
                <span>{{ session('success') }}</span>
            </div>
            @if (session('voucher_url'))
                <div class="flex flex-wrap items-center gap-2 pl-6">
                    <a href="{{ session('voucher_url') }}"
                       target="_blank"
                       rel="noopener"
                       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-600 text-slate-950 font-black text-xs transition">
                        <i class="bi bi-qr-code"></i> Open Guest Boarding Voucher
                    </a>
                    @if (session('booking_reference'))
                        <a href="{{ route('booking.voucher.pdf', ['reference' => session('booking_reference')]) }}"
                           target="_blank"
                           rel="noopener"
                           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 border border-emerald-500/40 text-emerald-200 font-bold text-xs transition">
                            <i class="bi bi-file-earmark-pdf-fill text-rose-400"></i> Download PDF Ticket
                        </a>
                    @endif
                </div>
            @endif
        </div>
    @endif

    @if (session('error'))
        <div class="p-4 rounded-2xl bg-rose-500/10 border border-rose-500/35 text-rose-200 text-xs sm:text-sm font-bold flex items-start gap-2.5">
            <i class="bi bi-exclamation-octagon-fill text-rose-400 text-base mt-0.5 shrink-0"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    @if ($errors->any())
        <div class="p-4 rounded-2xl bg-rose-500/10 border border-rose-500/35 text-rose-200 text-xs space-y-1">
            <div class="font-bold flex items-center gap-1.5">
                <i class="bi bi-exclamation-triangle-fill text-rose-400"></i>
                <span>Please check the booking fields below:</span>
            </div>
            <ul class="list-disc pl-5 space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Main 2-Column Workspace -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

        <!-- Left Column: Instant Concierge Booking Form -->
        <section class="lg:col-span-5 rounded-2xl bg-slate-900/90 border border-slate-800 overflow-hidden shadow-xl">
            <div class="px-5 py-4 border-b border-slate-800 bg-slate-900 flex items-center justify-between">
                <div>
                    <h2 class="text-sm font-black text-white flex items-center gap-2">
                        <i class="bi bi-calendar-plus-fill text-amber-400"></i>
                        <span>Instant Guest Reservation</span>
                    </h2>
                    <p class="text-[11px] text-slate-400 mt-0.5">Zero advance — Cash on Pickup with instant QR voucher.</p>
                </div>
                <span class="px-2.5 py-1 rounded-lg bg-emerald-500/15 border border-emerald-500/30 text-emerald-300 text-[10px] font-extrabold uppercase">
                    Instant Confirm
                </span>
            </div>

            <form method="POST" action="{{ route('partner.portal.book', $partner->portal_token) }}" class="p-5 space-y-4 text-xs" id="partnerBookingForm">
                @csrf

                <div class="space-y-3">
                    <div>
                        <label for="tourSelect" class="block font-bold text-slate-300 mb-1">Experience / Tour *</label>
                        <select id="tourSelect"
                                name="tour_id"
                                required
                                class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2.5 text-slate-100 focus:border-amber-400 focus:ring-2 focus:ring-amber-400/20 outline-none">
                            <option value="">Select a Dubai experience...</option>
                            @foreach ($tours as $tour)
                                <option value="{{ $tour->id }}" {{ (string) old('tour_id') === (string) $tour->id ? 'selected' : '' }}>
                                    {{ $tour->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="tierSelect" class="block font-bold text-slate-300 mb-1">Package Tier *</label>
                            <select id="tierSelect"
                                    name="tier_id"
                                    required
                                    class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2.5 text-slate-100 focus:border-amber-400 focus:ring-2 focus:ring-amber-400/20 outline-none">
                                <option value="">Select package tier...</option>
                            </select>
                        </div>
                        <div>
                            <label for="tourDateInput" class="block font-bold text-slate-300 mb-1">Tour Date (Dubai) *</label>
                            <input id="tourDateInput"
                                   type="date"
                                   name="date"
                                   required
                                   min="{{ $todayDubai }}"
                                   value="{{ old('date', $todayDubai) }}"
                                   class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2.5 text-slate-100 focus:border-amber-400 focus:ring-2 focus:ring-amber-400/20 outline-none">
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-2.5">
                        <div>
                            <label for="adultsInput" class="block font-bold text-slate-300 mb-1">Adults *</label>
                            <input id="adultsInput" type="number" name="adults" min="1" max="100" required value="{{ old('adults', 2) }}" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-slate-100 focus:border-amber-400 outline-none">
                        </div>
                        <div>
                            <label for="childrenInput" class="block font-bold text-slate-300 mb-1">Children</label>
                            <input id="childrenInput" type="number" name="children" min="0" max="100" value="{{ old('children', 0) }}" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-slate-100 focus:border-amber-400 outline-none">
                        </div>
                        <div>
                            <label for="infantsInput" class="block font-bold text-slate-300 mb-1">Infants</label>
                            <input id="infantsInput" type="number" name="infants" min="0" max="50" value="{{ old('infants', 0) }}" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-slate-100 focus:border-amber-400 outline-none">
                        </div>
                    </div>
                </div>

                <!-- Live Estimate Box -->
                <div id="quotePreviewBox" class="rounded-xl bg-slate-950/90 border border-slate-800 p-3.5 space-y-1.5">
                    <div class="flex items-center justify-between text-[11px] text-slate-400">
                        <span>Estimated Base Subtotal</span>
                        <span id="estSubtotal" class="font-mono text-slate-200">AED 0.00</span>
                    </div>
                    @if ($partner->guest_discount_pct > 0)
                        <div class="flex items-center justify-between text-[11px] text-sky-300">
                            <span>Partner Guest Discount ({{ rtrim(rtrim(number_format($partner->guest_discount_pct, 2), '0'), '.') }}%)</span>
                            <span id="estDiscount" class="font-mono">- AED 0.00</span>
                        </div>
                    @endif
                    <div class="flex items-center justify-between text-xs font-black text-white pt-1.5 border-t border-slate-800">
                        <span>Cash to Collect from Guest</span>
                        <span id="estTotal" class="font-mono text-amber-400">AED 0.00</span>
                    </div>
                    <div class="flex items-center justify-between text-[11px] font-bold text-emerald-400">
                        <span>Your Estimated Commission</span>
                        <span id="estCommission" class="font-mono">AED 0.00</span>
                    </div>
                    <p class="text-[10px] text-slate-500 pt-1">Final quote automatically reflects live seasonal yield rules on confirmation.</p>
                </div>

                <div class="space-y-3 pt-1 border-t border-slate-800/80">
                    <div>
                        <label for="guestNameInput" class="block font-bold text-slate-300 mb-1">Lead Guest Full Name *</label>
                        <input id="guestNameInput" type="text" name="name" required value="{{ old('name') }}" placeholder="e.g. Sarah Al Mansoori" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2.5 text-slate-100 placeholder-slate-500 focus:border-amber-400 outline-none">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="guestEmailInput" class="block font-bold text-slate-300 mb-1">Guest Email *</label>
                            <input id="guestEmailInput" type="email" name="email" required value="{{ old('email') }}" placeholder="guest@example.com" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2.5 text-slate-100 placeholder-slate-500 focus:border-amber-400 outline-none">
                        </div>
                        <div>
                            <label for="guestPhoneInput" class="block font-bold text-slate-300 mb-1">Guest WhatsApp / Phone *</label>
                            <input id="guestPhoneInput" type="text" name="phone" required value="{{ old('phone') }}" placeholder="+971 50 123 4567" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2.5 text-slate-100 placeholder-slate-500 focus:border-amber-400 outline-none">
                        </div>
                    </div>

                    <div>
                        <label for="pickupLocationInput" class="block font-bold text-slate-300 mb-1">Hotel / Pickup Location &amp; Room # *</label>
                        <input id="pickupLocationInput" type="text" name="pickup_location" required value="{{ old('pickup_location') }}" placeholder="e.g. JW Marriott Marquis Lobby, Room 1804" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2.5 text-slate-100 placeholder-slate-500 focus:border-amber-400 outline-none">
                    </div>

                    <div>
                        <label for="specialRequestsInput" class="block font-bold text-slate-300 mb-1">Special Requests / Concierge Notes</label>
                        <textarea id="specialRequestsInput" name="special_requests" rows="2" placeholder="Child seat, vegetarian BBQ, VIP table, concierge contact name..." class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-slate-100 placeholder-slate-500 focus:border-amber-400 outline-none">{{ old('special_requests') }}</textarea>
                    </div>
                </div>

                <button type="submit" class="w-full py-3 px-4 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs uppercase tracking-wider shadow-lg transition cursor-pointer flex items-center justify-center gap-2">
                    <i class="bi bi-check-circle-fill text-sm"></i>
                    <span>Confirm Booking &amp; Issue Voucher</span>
                </button>
            </form>
        </section>

        <!-- Right Column: Recent Partner Bookings Ledger -->
        <section class="lg:col-span-7 rounded-2xl bg-slate-900/90 border border-slate-800 overflow-hidden shadow-xl">
            <div class="px-5 py-4 border-b border-slate-800 bg-slate-900 flex items-center justify-between">
                <div>
                    <h2 class="text-sm font-black text-white flex items-center gap-2">
                        <i class="bi bi-journal-check text-amber-400"></i>
                        <span>Recent Partner Bookings</span>
                    </h2>
                    <p class="text-[11px] text-slate-400 mt-0.5">Latest 30 bookings attributed to {{ $partner->code }}</p>
                </div>
                <span class="text-xs font-mono font-bold text-slate-400">{{ $recentBookings->count() }} shown</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead class="bg-slate-950/70 text-[10px] font-bold uppercase tracking-wider text-slate-400 border-b border-slate-800">
                        <tr>
                            <th class="py-3 px-4">Reference &amp; Tour</th>
                            <th class="py-3 px-4">Guest &amp; Date</th>
                            <th class="py-3 px-4 text-right">Net Total</th>
                            <th class="py-3 px-4 text-right">Commission</th>
                            <th class="py-3 px-4 text-right">Voucher</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/80">
                        @forelse ($recentBookings as $booking)
                            <tr class="hover:bg-slate-800/40 transition-colors align-top">
                                <td class="py-3 px-4">
                                    <div class="font-mono font-black text-amber-400">#{{ $booking->reference }}</div>
                                    <div class="font-bold text-slate-100 mt-0.5">{{ $booking->tour_name ?: ($booking->tour?->name ?? 'Dubai Experience') }}</div>
                                    <div class="text-[11px] text-slate-400">{{ $booking->tier_name ?: ($booking->tier?->name ?? '') }}</div>
                                </td>
                                <td class="py-3 px-4">
                                    <div class="font-bold text-slate-200">{{ $booking->name }}</div>
                                    <div class="text-[11px] text-slate-400 mt-0.5">
                                        {{ $booking->tour_date ? $booking->tour_date->format('D, d M Y') : 'TBD' }}
                                        &bull; {{ (int) $booking->adults }}A{{ (int) $booking->children > 0 ? ' / '.(int) $booking->children.'C' : '' }}{{ (int) $booking->infants > 0 ? ' / '.(int) $booking->infants.'I' : '' }}
                                    </div>
                                    <div class="text-[10px] text-slate-500 truncate max-w-[200px]" title="{{ $booking->pickup_location }}">{{ $booking->pickup_location }}</div>
                                </td>
                                <td class="py-3 px-4 text-right whitespace-nowrap">
                                    <div class="font-mono font-bold text-white">AED {{ number_format((float) $booking->total, 2) }}</div>
                                    <div class="text-[10px] mt-0.5 uppercase font-bold {{ $booking->status === 'cancelled' ? 'text-rose-400' : 'text-emerald-400' }}">
                                        {{ $booking->status }}
                                    </div>
                                </td>
                                <td class="py-3 px-4 text-right whitespace-nowrap">
                                    <div class="font-mono font-bold text-amber-300">AED {{ number_format((float) $booking->partner_commission, 2) }}</div>
                                    <div class="mt-0.5">
                                        @if ($booking->partner_settled_at)
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-300 text-[10px] font-bold">Settled</span>
                                        @else
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-amber-500/15 text-amber-300 text-[10px] font-bold">Unsettled</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-3 px-4 text-right whitespace-nowrap">
                                    @if ($booking->isVoucherEligible())
                                        <div class="inline-flex items-center gap-1.5">
                                            <a href="{{ route('booking.voucher', ['reference' => $booking->reference]) }}"
                                               target="_blank"
                                               rel="noopener"
                                               class="px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 font-bold text-[11px] transition"
                                               title="Open Digital Voucher">
                                                <i class="bi bi-qr-code"></i>
                                            </a>
                                            <a href="{{ route('booking.voucher.pdf', ['reference' => $booking->reference]) }}"
                                               target="_blank"
                                               rel="noopener"
                                               class="px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-rose-300 font-bold text-[11px] transition"
                                               title="Download PDF Voucher">
                                                <i class="bi bi-file-earmark-pdf"></i>
                                            </a>
                                        </div>
                                    @else
                                        <span class="text-slate-600">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-12 px-4 text-center text-slate-400">
                                    <i class="bi bi-calendar2-week text-2xl text-slate-600 block mb-2"></i>
                                    <div class="font-bold text-slate-300">No bookings recorded yet</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5">Use the instant reservation desk on the left or share your referral link to start earning commissions.</div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</main>

<script>
(function () {
    const catalog = @json($toursCatalog);
    const partnerConfig = {
        commissionType: @json($partner->commission_type),
        commissionRate: Number(@json((float) $partner->commission_rate)),
        guestDiscountPct: Number(@json((float) $partner->guest_discount_pct)),
    };
    const oldTierId = @json((string) old('tier_id', ''));

    const tourSelect = document.getElementById('tourSelect');
    const tierSelect = document.getElementById('tierSelect');
    const adultsInput = document.getElementById('adultsInput');
    const childrenInput = document.getElementById('childrenInput');
    const estSubtotal = document.getElementById('estSubtotal');
    const estDiscount = document.getElementById('estDiscount');
    const estTotal = document.getElementById('estTotal');
    const estCommission = document.getElementById('estCommission');
    const copyBtn = document.getElementById('copyReferralBtn');
    const copyLabel = document.getElementById('copyReferralLabel');

    function fmt(n) {
        return 'AED ' + (Number(n) || 0).toFixed(2);
    }

    function populateTiers() {
        const selectedTourId = Number(tourSelect.value);
        const tour = catalog.find(t => t.id === selectedTourId);
        tierSelect.innerHTML = '<option value="">Select package tier...</option>';

        if (tour && Array.isArray(tour.tiers)) {
            tour.tiers.forEach((tier, idx) => {
                const opt = document.createElement('option');
                opt.value = String(tier.id);
                opt.textContent = `${tier.name} — AED ${tier.price.toFixed(0)} (${tier.price_type})`;
                if ((oldTierId && oldTierId === String(tier.id)) || (!oldTierId && idx === 0)) {
                    opt.selected = true;
                }
                tierSelect.appendChild(opt);
            });
        }

        recalculateEstimate();
    }

    function recalculateEstimate() {
        const selectedTourId = Number(tourSelect.value);
        const selectedTierId = Number(tierSelect.value);
        const adults = Math.max(1, parseInt(adultsInput.value || '1', 10) || 1);
        const children = Math.max(0, parseInt(childrenInput.value || '0', 10) || 0);
        const payingGuests = Math.max(1, adults + children);

        const tour = catalog.find(t => t.id === selectedTourId);
        const tier = tour ? tour.tiers.find(x => x.id === selectedTierId) : null;

        if (!tier) {
            estSubtotal.textContent = fmt(0);
            if (estDiscount) estDiscount.textContent = '- ' + fmt(0);
            estTotal.textContent = fmt(0);
            estCommission.textContent = fmt(0);
            return;
        }

        let subtotal = 0;
        if (tier.is_unit) {
            const units = Math.ceil((adults + children) / Math.max(1, tier.capacity));
            subtotal = units * tier.price;
        } else {
            subtotal = (tier.price * adults) + (tier.child_price * children);
        }

        const discount = partnerConfig.guestDiscountPct > 0
            ? Math.round((subtotal * (partnerConfig.guestDiscountPct / 100)) * 100) / 100
            : 0;
        const total = Math.max(0, Math.round((subtotal - discount) * 100) / 100);
        const commission = partnerConfig.commissionType === 'fixed_per_guest'
            ? Math.round((Math.max(0, partnerConfig.commissionRate) * payingGuests) * 100) / 100
            : Math.round(((total * Math.max(0, Math.min(100, partnerConfig.commissionRate))) / 100) * 100) / 100;

        estSubtotal.textContent = fmt(subtotal);
        if (estDiscount) estDiscount.textContent = '- ' + fmt(discount);
        estTotal.textContent = fmt(total);
        estCommission.textContent = fmt(commission);
    }

    if (tourSelect && !tourSelect.value && catalog.length > 0) {
        tourSelect.value = String(catalog[0].id);
    }

    tourSelect.addEventListener('change', populateTiers);
    tierSelect.addEventListener('change', recalculateEstimate);
    adultsInput.addEventListener('input', recalculateEstimate);
    childrenInput.addEventListener('input', recalculateEstimate);
    populateTiers();

    if (copyBtn) {
        copyBtn.addEventListener('click', function () {
            const url = copyBtn.getAttribute('data-url') || '';
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url);
            }
            copyLabel.textContent = 'Copied Referral Link!';
            setTimeout(() => { copyLabel.textContent = 'Copy Guest Referral Link'; }, 2400);
        });
    }
})();
</script>
</body>
</html>
