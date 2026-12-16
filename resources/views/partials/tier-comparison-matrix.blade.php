@if(isset($tour) && $tour->tiers && $tour->tiers->count() > 1)
@php
    $isOvernight = ($tour->id === 3 || str_contains($tour->slug, 'overnight'));
    $isMorningTour = ($tour->id === 2 || str_contains(strtolower((string) $tour->slug), 'morning'));
    $isBuggyTour = ($tour->id === 8 || str_contains($tour->slug, 'buggy'));
    $isCityTour = str_contains(strtolower((string) $tour->slug), 'city-tour');
    $isCruiseTour = str_contains(strtolower((string) $tour->slug), 'cruise');
@endphp
<div class="rounded-3xl bg-white p-5 sm:p-8 mb-8 shadow-sm border border-slate-200/80" id="packageMatrixSection">
    <div class="flex justify-between items-center mb-6 flex-wrap gap-3">
        <div>
            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-black bg-orange-50 text-primary border border-orange-200/60 uppercase tracking-wider mb-2">
                <i class="bi bi-layers" aria-hidden="true"></i> {{ __('ui.tier_matrix.badge') }}
            </div>
            <h2 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight mb-1">{{ __('ui.tier_matrix.title') }}</h2>
            <p class="text-slate-500 text-xs sm:text-sm">{{ __('ui.tier_matrix.subtitle') }}</p>
        </div>
        <div class="flex items-center gap-2">
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-slate-50 border border-slate-200 text-xs font-bold text-slate-700">
                <i class="bi bi-shield-check text-emerald-500" aria-hidden="true"></i> {{ __('ui.tier_matrix.instant_confirm') }}
            </span>
        </div>
    </div>
    <div class="sm:hidden text-[11px] text-slate-500 font-medium flex items-center gap-1.5 mb-3 bg-slate-50 border border-slate-200 rounded-xl px-3 py-2">
        <i class="bi bi-arrow-left-right text-primary" aria-hidden="true"></i> {{ __('ui.tier_matrix.swipe_hint') }}
    </div>

    <div class="overflow-x-auto rounded-2xl border border-slate-200">
        <table class="w-full text-center text-sm border-collapse min-w-[620px]">
            <thead class="bg-slate-50 border-b border-slate-200">
                <tr>
                    <th class="text-start py-4 px-4 text-slate-500 font-bold uppercase text-xs w-[28%] min-w-[180px] sticky start-0 bg-slate-50 z-10 shadow-[1px_0_0_0_#e2e8f0]">{{ __('ui.tier_matrix.feature_col') }}</th>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    @php
                        $isOvernight = ($tour->id === 3 || str_contains($tour->slug, 'overnight'));
                        $isBuggyTour = ($tour->id === 8 || str_contains($tour->slug, 'buggy'));
                        $isTierSelected = isset($activeTier) && $activeTier && $tier->id === $activeTier->id;
                    @endphp
                    <th class="py-4 px-3 min-w-[140px] {{ $isTierSelected ? 'bg-orange-100/70 border-x-2 border-primary' : ($tier->is_popular ? 'bg-orange-50/60 border-x border-orange-200' : '') }}">
                        @if($isTierSelected)
                        <span class="inline-block px-2 py-0.5 rounded-full bg-emerald-600 text-white text-[9px] font-black uppercase mb-1">{{ __('ui.tier_matrix.selected_badge') }}</span>
                        @elseif($tier->is_popular)
                        <span class="inline-block px-2 py-0.5 rounded-full bg-primary text-white text-[9px] font-black uppercase mb-1">{{ __('ui.tier_matrix.popular_badge') }}</span>
                        @endif
                        <div class="font-extrabold text-slate-900 text-sm">{{ $tier->name }}</div>
                        <div class="text-lg font-black text-primary font-mono mt-0.5" data-aed="{{ $tier->pivot?->price ?? 0 }}">AED {{ number_format($tier->pivot?->price ?? 0) }}</div>
                        @php
                            $mPriceType = strtolower(trim((string) ($tier->pivot?->price_type ?? 'per person')));
                            $mGuestCap = (int) ($tier->pivot?->guest_count ?: ($tier->guest_count ?: 1));
                        @endphp
                        @if($isOvernight)
                        <small class="text-slate-500 block text-[10px] font-normal">Per Tent ({{ max(2, $mGuestCap) }} Guests)</small>
                        @elseif($isBuggyTour)
                        <small class="text-slate-500 block text-[10px] font-normal">Per Buggy (Vehicle)</small>
                        @elseif(in_array($mPriceType, ['per vehicle', 'per_vehicle', 'per car'], true))
                        <small class="text-slate-500 block text-[10px] font-normal">Per Vehicle (Up to {{ $mGuestCap > 1 ? $mGuestCap : 6 }} Persons)</small>
                        @elseif(in_array($mPriceType, ['per group', 'per_group', 'per package'], true))
                        <small class="text-slate-500 block text-[10px] font-normal">Per Package (Up to {{ max(1, $mGuestCap) }} Guests)</small>
                        @else
                        <small class="text-slate-500 block text-[10px] font-normal">{{ ($mPriceType && !in_array($mPriceType, ['person', 'per person'], true)) ? ucwords($mPriceType) : __('ui.rate_card.per_person') }}</small>
                        @endif
                    </th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 text-xs sm:text-sm">
                @if($isBuggyTour)
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-speedometer2 text-primary" aria-hidden="true"></i> {!! __('ui.tier_matrix.feat_buggy_engine') !!}
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    <td class="py-3.5 px-3 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        @if(stripos($tier->name, '4') !== false || stripos($tier->name, 'four') !== false)
                            <span class="font-bold text-slate-900">Can-Am Maverick Max Turbo (195 HP)</span>
                        @elseif(stripos($tier->name, '2') !== false || stripos($tier->name, 'two') !== false)
                            <span class="font-bold text-slate-900">Can-Am Maverick X3 Turbo (172 HP)</span>
                        @else
                            <span class="font-bold text-slate-900">Polaris RZR 1000cc (100 HP)</span>
                        @endif
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-people-fill text-primary" aria-hidden="true"></i> {{ __('ui.tier_matrix.feat_seating') }}
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    <td class="py-3.5 px-3 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        @if(stripos($tier->name, '4') !== false || stripos($tier->name, 'four') !== false)
                            <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 font-bold text-xs">4 Guests (Driver + 3)</span>
                        @elseif(stripos($tier->name, '2') !== false || stripos($tier->name, 'two') !== false)
                            <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 font-bold text-xs">2 Guests (Driver + 1)</span>
                        @else
                            <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 font-bold text-xs">1 Guest (Solo Pilot)</span>
                        @endif
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-stopwatch-fill text-primary" aria-hidden="true"></i> {{ __('ui.tier_matrix.feat_drive_duration') }}
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    <td class="py-3.5 px-3 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        <span class="font-bold text-emerald-600">60-Min High Dune Trail</span>
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-shield-shaded text-primary" aria-hidden="true"></i> Roll Cage & Safety
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    <td class="py-3.5 px-3 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        <span class="text-slate-800 font-medium">FIA Roll Cage & 4-Point Harness</span>
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-eyeglasses text-primary" aria-hidden="true"></i> Safety Gear & Guide
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    <td class="py-3.5 px-3 text-emerald-600 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        <i class="bi bi-check-circle-fill text-base" aria-hidden="true"></i>
                        <small class="block text-slate-500 text-[10px]">Helmet, Goggles & Lead Marshal</small>
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-truck text-primary" aria-hidden="true"></i> Hotel Transfer
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    <td class="py-3.5 px-3 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        <span class="text-slate-700">Doorstep 4x4 Land Cruiser Pickup</span>
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-person-check-fill text-primary" aria-hidden="true"></i> {{ __('ui.tour_glance.driver_age_label') }}
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    <td class="py-3.5 px-3 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 font-bold text-xs">{{ __('ui.tour_glance.driver_age_val') }}</span>
                    </td>
                    @endforeach
                </tr>
                @elseif($isCityTour)
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-car-front-fill text-primary" aria-hidden="true"></i> Transfer Vehicle
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    @php
                        $cPriceType = strtolower(trim((string) ($tier->pivot?->price_type ?? 'per person')));
                        $cIsPrivate = in_array($cPriceType, ['per vehicle', 'per_vehicle', 'per car'], true) || stripos((string) $tier->name, 'private') !== false;
                        $cGuestCap = (int) ($tier->pivot?->guest_count ?: ($tier->guest_count ?: ($cIsPrivate ? 6 : 1)));
                    @endphp
                    <td class="py-3.5 px-3 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        @if($cIsPrivate)
                            <span class="px-2.5 py-1 rounded-full bg-orange-50 text-primary font-bold text-xs">Private Land Cruiser (Up to {{ $cGuestCap }})</span>
                        @else
                            <span class="text-slate-600 font-medium">Shared Air-Conditioned Transfer</span>
                        @endif
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-clock-fill text-primary" aria-hidden="true"></i> Tour Duration
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    <td class="py-3.5 px-3 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        @if(stripos((string) $tier->name, 'half day') !== false)
                            <span class="font-bold text-slate-800">Half Day (Approx. 4 Hours)</span>
                        @elseif(stripos((string) $tier->name, 'full day') !== false)
                            <span class="font-bold text-emerald-700">Full Day (Approx. 8 Hours)</span>
                        @else
                            <span class="font-bold text-slate-800">{{ $tour->duration ?: 'Full Day' }}</span>
                        @endif
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-people-fill text-primary" aria-hidden="true"></i> Pricing Basis
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    @php
                        $cPriceType = strtolower(trim((string) ($tier->pivot?->price_type ?? 'per person')));
                        $cIsPrivate = in_array($cPriceType, ['per vehicle', 'per_vehicle', 'per car'], true);
                        $cGuestCap = (int) ($tier->pivot?->guest_count ?: ($tier->guest_count ?: ($cIsPrivate ? 6 : 1)));
                    @endphp
                    <td class="py-3.5 px-3 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        @if($cIsPrivate)
                            <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 font-bold text-xs">Per Vehicle (Up to {{ $cGuestCap }} Persons)</span>
                        @else
                            <span class="text-slate-700 font-semibold">Per Person</span>
                        @endif
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-building text-primary" aria-hidden="true"></i> Guided Landmarks &amp; Photo Stops
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    <td class="py-3.5 px-3 text-emerald-600 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        <i class="bi bi-check-circle-fill text-base" aria-hidden="true"></i>
                        <small class="block text-slate-500 text-[10px]">Licensed Guide &amp; Major Sights</small>
                    </td>
                    @endforeach
                </tr>
                @elseif($isCruiseTour)
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-water text-primary" aria-hidden="true"></i> Vessel Type
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    @php
                        $isYachtDinnerTier = stripos((string) $tier->name, 'yacht') !== false
                            || stripos((string) $tier->name, 'catamaran') !== false
                            || str_contains(strtolower((string) $tier->slug), 'catamaran')
                            || str_contains(strtolower((string) $tier->slug), 'yacht');
                    @endphp
                    <td class="py-3.5 px-3 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        @if($isYachtDinnerTier)
                            <span class="px-2.5 py-1 rounded-full bg-sky-50 text-sky-700 font-bold text-xs">Yacht Dinner</span>
                        @else
                            <span class="px-2.5 py-1 rounded-full bg-amber-50 text-amber-800 font-bold text-xs">Wooden Cruise Dinner</span>
                        @endif
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-car-front-fill text-primary" aria-hidden="true"></i> Hotel Pick &amp; Drop
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    @php
                        $withoutTransfer = stripos((string) $tier->name, 'without') !== false || str_contains(strtolower((string) $tier->slug), 'without');
                    @endphp
                    <td class="py-3.5 px-3 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        @if($withoutTransfer)
                            <span class="text-slate-500 font-medium text-xs">Not Included (Direct Boarding)</span>
                        @else
                            <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 font-bold text-xs">Pick &amp; Drop Included</span>
                        @endif
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-cup-hot-fill text-primary" aria-hidden="true"></i> International Buffet Dinner
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    <td class="py-3.5 px-3 text-emerald-600 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        <i class="bi bi-check-circle-fill text-base" aria-hidden="true"></i>
                        <small class="block text-slate-500 text-[10px]">Veg &amp; Non-Veg Buffet + Soft Drinks</small>
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-music-note-beamed text-primary" aria-hidden="true"></i> Live Shows &amp; Skyline Views
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    <td class="py-3.5 px-3 text-emerald-600 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        <i class="bi bi-check-circle-fill text-base" aria-hidden="true"></i>
                        <small class="block text-slate-500 text-[10px]">Tanoura Dance &amp; Marina Cruise</small>
                    </td>
                    @endforeach
                </tr>
                @elseif($isMorningTour)
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-truck text-primary" aria-hidden="true"></i> Transfer Vehicle
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    @php
                        $mIsPrivate = stripos((string) $tier->name, 'private') !== false
                            || str_contains(strtolower((string) $tier->slug), 'private')
                            || in_array(strtolower(trim((string) ($tier->pivot?->price_type ?? ''))), ['per vehicle', 'per_vehicle', 'per car'], true);
                    @endphp
                    <td class="py-3.5 px-3 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        @if($mIsPrivate)
                            <span class="px-2.5 py-1 rounded-full bg-orange-50 text-primary font-bold text-xs">Private 4x4 Land Cruiser / Patrol (Up to 6)</span>
                        @else
                            <span class="text-slate-700 font-semibold text-xs">Shared 4x4 Land Cruiser / Patrol</span>
                        @endif
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-compass text-primary" aria-hidden="true"></i> Red Dune Bashing &amp; Sandboarding
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    @php
                        $mIsPrivate = stripos((string) $tier->name, 'private') !== false
                            || str_contains(strtolower((string) $tier->slug), 'private')
                            || in_array(strtolower(trim((string) ($tier->pivot?->price_type ?? ''))), ['per vehicle', 'per_vehicle', 'per car'], true);
                    @endphp
                    <td class="py-3.5 px-3 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        @if($mIsPrivate)
                            <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 font-bold text-xs">25-30 Min (Custom Pace) + Sandboarding</span>
                        @else
                            <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 font-bold text-xs">25-30 Min High Red Dunes + Sandboarding</span>
                        @endif
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-clock-history text-primary" aria-hidden="true"></i> Tour Duration &amp; Schedule
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    @php
                        $mIsPrivate = stripos((string) $tier->name, 'private') !== false
                            || str_contains(strtolower((string) $tier->slug), 'private')
                            || in_array(strtolower(trim((string) ($tier->pivot?->price_type ?? ''))), ['per vehicle', 'per_vehicle', 'per car'], true);
                    @endphp
                    <td class="py-3.5 px-3 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        @if($mIsPrivate)
                            <span class="font-bold text-slate-900 text-xs">4 Hours (Flexible Morning Pickup)</span>
                        @else
                            <span class="text-slate-700 text-xs">4 Hours (Pickup 7:00-7:30 AM, Back ~11 AM)</span>
                        @endif
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-camera-fill text-primary" aria-hidden="true"></i> Camel Ride &amp; Refreshments
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    <td class="py-3.5 px-3 text-emerald-600 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        <i class="bi bi-check-circle-fill text-base" aria-hidden="true"></i>
                        <small class="block text-slate-500 text-[10px]">Short Camel Ride, Water &amp; Soft Drinks</small>
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-speedometer2 text-primary" aria-hidden="true"></i> Quad Biking / Dune Buggy
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    <td class="py-3.5 px-3 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        <span class="text-slate-600 text-xs">Available as Optional Add-on</span>
                    </td>
                    @endforeach
                </tr>
                @else
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-compass text-primary" aria-hidden="true"></i> Dune Bashing &amp; Duration
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    @php
                        $eIsPrivate = stripos((string) $tier->name, 'private') !== false || str_contains(strtolower((string) $tier->slug), 'private');
                        $eIsPremium = stripos((string) $tier->name, 'premium') !== false || stripos((string) $tier->name, 'vip') !== false;
                    @endphp
                    <td class="py-3.5 px-3 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        @if($eIsPrivate)
                            <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 font-bold text-xs">Extended Duration (Custom Pace)</span>
                        @elseif($eIsPremium)
                            <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 font-bold text-xs">Extended Time &amp; High Red Dunes</span>
                        @else
                            <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 font-bold text-xs">Standard Red Dunes &amp; Duration</span>
                        @endif
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-house-door text-primary" aria-hidden="true"></i> Desert Camp &amp; Seating
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    @php
                        $eIsPrivate = stripos((string) $tier->name, 'private') !== false || str_contains(strtolower((string) $tier->slug), 'private');
                        $eIsPremium = stripos((string) $tier->name, 'premium') !== false || stripos((string) $tier->name, 'vip') !== false;
                    @endphp
                    <td class="py-3.5 px-3 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        @if($eIsPrivate || $eIsPremium)
                            <span class="font-bold text-primary text-xs">Upgraded Camp &amp; Upgraded Seating</span>
                        @else
                            <span class="text-slate-600 text-xs">Standard Camp &amp; Seating</span>
                        @endif
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-stars text-primary" aria-hidden="true"></i> Camp Amenities
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    @php
                        $eIsPrivate = stripos((string) $tier->name, 'private') !== false || str_contains(strtolower((string) $tier->slug), 'private');
                        $eIsPremium = stripos((string) $tier->name, 'premium') !== false || stripos((string) $tier->name, 'vip') !== false;
                    @endphp
                    <td class="py-3.5 px-3 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        @if($eIsPrivate || $eIsPremium)
                            <span class="font-semibold text-slate-900 text-xs">Upgraded Camp Amenities</span>
                        @else
                            <span class="text-slate-600 text-xs">Standard Camp Amenities</span>
                        @endif
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-fire text-primary" aria-hidden="true"></i> Live Desert Shows
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    <td class="py-3.5 px-3 text-emerald-600 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        <i class="bi bi-check-circle-fill text-base" aria-hidden="true"></i>
                        <small class="block text-slate-500 text-[10px]">Tanoura, Fire &amp; Belly Dance</small>
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-egg-fried text-primary" aria-hidden="true"></i> BBQ Buffet Dinner
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    <td class="py-3.5 px-3 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        <span class="text-slate-700 text-xs">Live BBQ Open Buffet (Veg &amp; Non-Veg)</span>
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-truck text-primary" aria-hidden="true"></i> Transfer Vehicle
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    <td class="py-3.5 px-3 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        @if(stripos((string) $tier->name, 'private') !== false || str_contains(strtolower((string) $tier->slug), 'private') || in_array(strtolower(trim((string) ($tier->pivot?->price_type ?? ''))), ['per vehicle', 'per_vehicle', 'per car'], true))
                            <span class="px-2.5 py-1 rounded-full bg-orange-50 text-primary font-bold text-xs">Private 4x4 Land Cruiser / Patrol (Up to 6)</span>
                        @else
                            <span class="text-slate-600 text-xs">Shared 4x4 Land Cruiser / Patrol</span>
                        @endif
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-speedometer2 text-primary" aria-hidden="true"></i> Quad Biking / Buggy
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    <td class="py-3.5 px-3 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        @if(stripos($tier->name, 'quad') !== false || stripos($tier->name, 'buggy') !== false || $tour->id === 4 || str_contains($tour->slug, 'quad'))
                            <span class="px-2.5 py-1 rounded-full bg-emerald-500 text-white font-bold text-xs">INCLUDED</span>
                        @else
                            <span class="text-slate-500 text-xs">Available as Add-on</span>
                        @endif
                    </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-800 flex items-center gap-2 sticky start-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">
                        <i class="bi bi-heart text-primary" aria-hidden="true"></i> Camel Ride & Henna
                    </td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    <td class="py-3.5 px-3 text-emerald-600 {{ $tier->is_popular ? 'bg-orange-50/30 border-x border-orange-200/60' : '' }}">
                        <i class="bi bi-check-circle-fill text-base" aria-hidden="true"></i>
                    </td>
                    @endforeach
                </tr>
                @endif
            </tbody>
            <tfoot class="bg-slate-50 border-t border-slate-200">
                <tr>
                    <td class="text-start py-3.5 px-4 font-bold text-slate-500 text-xs sticky start-0 bg-slate-50 z-10 shadow-[1px_0_0_0_#e2e8f0]">Select Package:</td>
                    @foreach($tour->tiers->sortBy('priority') as $tier)
                    @php
                        $isTierSelected = isset($activeTier) && $activeTier && $tier->id === $activeTier->id;
                    @endphp
                    <td class="py-3.5 px-3 {{ $isTierSelected ? 'bg-orange-100/70 border-x-2 border-primary' : ($tier->is_popular ? 'bg-orange-50/60 border-x border-orange-200' : '') }}">
                        <button type="button" 
                                class="w-full py-2.5 px-3 rounded-full text-xs font-bold transition-all shadow-xs cursor-pointer min-h-[44px] inline-flex items-center justify-center {{ ($isTierSelected || $tier->is_popular) ? 'bg-gradient-to-r from-orange-500 to-amber-500 hover:from-orange-600 hover:to-amber-600 text-white shadow-sm' : 'border border-primary text-primary hover:bg-primary hover:text-white' }}" 
                                data-action="open-booking" 
                                data-tour="{{ $tour->id }}" 
                                data-tier="{{ $tier->id }}"
                                @click.prevent.stop="$store.modal.open('booking', { tourId: {{ $tour->id }}, tierId: {{ $tier->id }} })">
                            Select {{ $tier->name }}
                        </button>
                    </td>
                    @endforeach
                </tr>
            </tfoot>
        </table>
    </div>
</div>
@endif