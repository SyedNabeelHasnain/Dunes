@extends('layouts.app')

@section('content')
@php
    $waNumber = preg_replace('/[^0-9]/', '', (string) ($settings['site_whatsapp'] ?? '971502456056'));
    $waHref = 'https://wa.me/' . $waNumber . '?text=' . urlencode((string) $landing['whatsapp_prefill']);
    $detLicense = $settings['company_license_number'] ?? '1430583';
    $defaultTourId = $tour?->id ?? 5;
    $defaultTierId = $preferredTier?->id ?? ($tiers->first()?->id ?? null);
    $heroSrc = !empty($landing['hero_image']) ? asset(ltrim((string) $landing['hero_image'], '/')) : asset('images/dubai-city-tour-hero.avif');
@endphp

<section class="relative bg-gradient-to-b from-slate-950 via-slate-900 to-slate-950 text-white pt-6 pb-12 lg:pt-10 lg:pb-16 overflow-hidden">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <!-- Verified Local Operator Trust Ribbon -->
        <div class="flex flex-wrap items-center gap-2 sm:gap-3 text-xs font-semibold text-slate-200 mb-5">
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-500/20 text-amber-300 border border-amber-400/30">
                <i class="bi bi-patch-check-fill" aria-hidden="true"></i>
                {{ $landing['badge'] }}
            </span>
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-500/15 text-emerald-300 border border-emerald-400/30">
                <i class="bi bi-award-fill" aria-hidden="true"></i>
                Rated {{ number_format($reviewAvg, 1) }}/5 ({{ number_format($reviewCount) }}+ Reviews)
            </span>
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/10 text-white border border-white/15">
                <i class="bi bi-shield-check" aria-hidden="true"></i>
                DET License #{{ $detLicense }}
            </span>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
            <!-- Left Column: High-Relevancy Hero Copy & Visual Proof -->
            <div class="lg:col-span-7 space-y-6">
                <div>
                    <h1 class="text-3xl sm:text-4xl lg:text-5xl font-black tracking-tight text-white leading-tight">
                        {{ $landing['h1'] }}
                    </h1>
                    <p class="mt-4 text-base sm:text-lg text-slate-200 leading-relaxed max-w-2xl">
                        {{ $landing['subtitle'] }}
                    </p>
                </div>

                <!-- Hero Visual (Fast Eager LCP with Fixed Aspect Ratio) -->
                <div class="relative rounded-3xl overflow-hidden border border-white/15 shadow-2xl bg-slate-800 aspect-[16/10]">
                    <img src="{{ $heroSrc }}"
                         alt="{{ $landing['h1'] }} with Dunes Discovery Tourism Dubai"
                         width="960"
                         height="600"
                         loading="eager"
                         fetchpriority="high"
                         decoding="async"
                         class="w-full h-full object-cover">
                    <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-slate-950/90 via-slate-950/40 to-transparent p-4 sm:p-5 flex flex-wrap items-center justify-between gap-2 text-xs font-bold text-white">
                        <span class="inline-flex items-center gap-1.5"><i class="bi bi-car-front-fill text-amber-400" aria-hidden="true"></i> {{ $landing['hero_caption_left'] ?? 'Air-Conditioned Hotel & Port Pickup' }}</span>
                        <span class="inline-flex items-center gap-1.5"><i class="bi bi-cash-coin text-emerald-400" aria-hidden="true"></i> {{ $landing['hero_caption_right'] ?? 'Pay Online or Cash on Pickup' }}</span>
                    </div>
                </div>

                <!-- Operational Quick Facts Grid -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    @foreach($landing['quick_facts'] as $fact)
                    <div class="rounded-2xl bg-white/5 border border-white/10 p-3.5">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-amber-300">{{ $fact['label'] }}</div>
                        <div class="text-xs sm:text-sm font-bold text-white mt-1 leading-snug">{{ $fact['value'] }}</div>
                    </div>
                    @endforeach
                </div>
            </div>

            <!-- Right Column: Live Package Selector & Instant Dual Conversion Box -->
            <div class="lg:col-span-5" id="packages">
                <div class="bg-white text-slate-900 rounded-3xl shadow-2xl border border-slate-200 p-5 sm:p-6">
                    <div class="flex items-center justify-between gap-3 pb-4 mb-4 border-b border-slate-200">
                        <div>
                            <div class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Direct Operator Rate</div>
                            <div class="text-2xl sm:text-3xl font-black text-primary leading-none mt-1" data-aed="{{ $minPrice }}">
                                From AED {{ number_format($minPrice) }}
                            </div>
                        </div>
                        <div class="text-end">
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-bold">
                                <i class="bi bi-check-circle-fill" aria-hidden="true"></i> Free 24h Cancel
                            </span>
                            <div class="text-[11px] text-slate-500 mt-1">Instant e-Ticket</div>
                        </div>
                    </div>

                    @if($tiers->isNotEmpty())
                    <div class="mb-5">
                        <p class="text-xs font-extrabold uppercase tracking-wider text-slate-700 mb-3">
                            Select Your City Tour Option
                        </p>
                        <div class="space-y-2.5">
                            @foreach($tiers as $tier)
                            @php
                                $tPrice = (float) ($tier->pivot?->price ?? 0);
                                $tOldPrice = (float) ($tier->pivot?->old_price ?? 0);
                                $tPriceType = strtolower(trim((string) ($tier->pivot?->price_type ?? 'per person')));
                                $tGuestCap = (int) ($tier->pivot?->guest_count ?? ($tier->guest_count ?? 1));
                                $tUnit = in_array($tPriceType, ['per vehicle', 'per_vehicle', 'per car'], true)
                                    ? 'Per Vehicle (Up to ' . max(1, $tGuestCap ?: 6) . ')'
                                    : 'Per Person';
                                $isPreferred = $preferredTier && $tier->id === $preferredTier->id;
                            @endphp
                            <button type="button"
                                    class="w-full text-start p-3.5 rounded-2xl border transition-all cursor-pointer relative min-h-[44px] {{ $isPreferred ? 'border-primary ring-2 ring-primary/20 bg-orange-50/60' : 'border-slate-200 bg-white hover:border-primary/60' }}"
                                    data-action="open-booking"
                                    data-tour="{{ $defaultTourId }}"
                                    data-tier="{{ $tier->id }}"
                                    @click.prevent.stop="$store.modal.open('booking', { tourId: {{ $defaultTourId }}, tierId: {{ $tier->id }} })">
                                @if($isPreferred)
                                <span class="bg-primary text-white text-[10px] font-black uppercase tracking-wider rounded-full px-2.5 py-0.5 absolute top-2.5 end-2.5">Recommended</span>
                                @elseif($tier->is_popular)
                                <span class="bg-slate-900 text-white text-[10px] font-black uppercase tracking-wider rounded-full px-2.5 py-0.5 absolute top-2.5 end-2.5">Most Popular</span>
                                @endif
                                <div class="flex justify-between items-start gap-3">
                                    <div class="pe-2">
                                        <div class="text-sm font-extrabold text-slate-900">{{ $tier->name }}</div>
                                        @if($tier->description)
                                        <span class="text-xs text-slate-600 mt-0.5 block leading-snug">{{ $tier->description }}</span>
                                        @endif
                                    </div>
                                    <div class="text-end shrink-0 {{ ($isPreferred || $tier->is_popular) ? 'mt-5' : '' }}">
                                        @if($tOldPrice > $tPrice)
                                        <span class="text-[11px] text-slate-400 line-through block" data-aed="{{ $tOldPrice }}">AED {{ number_format($tOldPrice) }}</span>
                                        @endif
                                        <span class="text-base font-black text-primary block" data-aed="{{ $tPrice }}">AED {{ number_format($tPrice) }}</span>
                                        <span class="text-[10px] font-semibold text-slate-500 block">{{ $tUnit }}</span>
                                    </div>
                                </div>
                            </button>
                            @endforeach
                        </div>
                    </div>
                    @endif

                    @if(isset($addons) && $addons->isNotEmpty())
                    <div class="mb-5 p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80">
                        <div class="text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-2">Optional Attraction Upgrades in Checkout</div>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($addons->take(5) as $addon)
                            @php $aPrice = (float) ($addon->pivot?->price ?? $addon->default_price ?? 0); @endphp
                            @if($aPrice > 0)
                            <span class="inline-flex items-center gap-1 rounded-full bg-white border border-slate-200 px-2.5 py-1 text-[11px] font-semibold text-slate-700">
                                <span>{{ $addon->name }}</span>
                                <span class="font-bold text-primary">+AED {{ number_format($aPrice) }}</span>
                            </span>
                            @endif
                            @endforeach
                        </div>
                    </div>
                    @endif

                    <!-- Primary Dual Conversion CTAs (Confirmed Booking + WhatsApp Inquiry) -->
                    <div class="space-y-3">
                        <button type="button"
                                class="w-full btn-desert-animated text-base font-extrabold rounded-full py-3.5 px-5 text-white shadow-lg cursor-pointer min-h-[48px] flex items-center justify-center gap-2"
                                @click.prevent.stop="$store.modal.open('booking', { tourId: {{ $defaultTourId }}{{ $defaultTierId ? ', tierId: ' . $defaultTierId : '' }} })">
                            <i class="bi bi-calendar-check-fill" aria-hidden="true"></i>
                            <span>Book Now (Online or Cash on Pickup)</span>
                        </button>

                        <a href="{{ $waHref }}"
                           target="_blank"
                           rel="noopener noreferrer"
                           data-action="whatsapp"
                           data-tour-name="{{ $landing['h1'] }}"
                           class="w-full btn-whatsapp-animated text-base font-extrabold rounded-full py-3.5 px-5 text-white shadow-sm cursor-pointer min-h-[48px] flex items-center justify-center gap-2">
                            <i class="bi bi-whatsapp text-lg" aria-hidden="true"></i>
                            <span>Instant WhatsApp Booking &amp; Questions</span>
                        </a>
                    </div>

                    <div class="mt-4 pt-4 border-t border-slate-100 grid grid-cols-3 gap-2 text-center text-[11px] font-bold text-slate-600">
                        <div class="bg-slate-50 rounded-xl py-2 px-1">Hotel &amp; Port Pickup</div>
                        <div class="bg-slate-50 rounded-xl py-2 px-1">Licensed Guide</div>
                        <div class="bg-slate-50 rounded-xl py-2 px-1">24h Free Cancel</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Verified Landmarks Route Strip -->
@if(!empty($landing['landmarks']))
<section class="py-10 bg-slate-50 border-b border-slate-200/80">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <h2 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight mb-4">{{ $landing['landmarks_title'] ?? 'Verified Sightseeing Route Stops' }}</h2>
        <div class="flex flex-wrap gap-2">
            @foreach($landing['landmarks'] as $stop)
            <span class="inline-flex items-center gap-1.5 rounded-full bg-white border border-slate-200 px-3.5 py-1.5 text-xs font-bold text-slate-700 shadow-2xs">
                <i class="bi bi-geo-alt-fill text-primary" aria-hidden="true"></i>
                <span>{{ $stop }}</span>
            </span>
            @endforeach
        </div>
        @if(!empty($landing['dress_code_note']))
        <div class="mt-5 p-4 rounded-2xl bg-amber-50 border border-amber-200 text-xs sm:text-sm text-amber-950 leading-relaxed flex items-start gap-2.5">
            <i class="bi bi-info-circle-fill text-amber-600 mt-0.5 shrink-0" aria-hidden="true"></i>
            <span>{{ $landing['dress_code_note'] }}</span>
        </div>
        @endif
    </div>
</section>
@endif

<!-- What Is Included Section -->
<section class="py-12 lg:py-16 bg-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="max-w-3xl mb-8">
            <h2 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">What Is Included in Your {{ $landing['h1'] }}</h2>
            <p class="text-sm sm:text-base text-slate-600 mt-2">Every inclusion below is confirmed in writing on your instant WhatsApp and email e-ticket.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($landing['highlights'] as $item)
            <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 flex items-start gap-3">
                <span class="w-7 h-7 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0 mt-0.5">
                    <i class="bi bi-check-lg font-bold" aria-hidden="true"></i>
                </span>
                <p class="text-sm font-medium text-slate-800 leading-relaxed">{{ $item }}</p>
            </div>
            @endforeach
        </div>
    </div>
</section>

<!-- Direct Local Operator Comparison -->
<section class="py-12 lg:py-16 bg-slate-50 border-y border-slate-200/80">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center max-w-2xl mx-auto mb-8">
            <h2 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Why Book Direct With Dunes Discovery Tourism</h2>
            <p class="text-sm sm:text-base text-slate-600 mt-2">Licensed Dubai operator (DET #{{ $detLicense }}) with direct AC fleet dispatch, transparent flat car rates, and 24/7 WhatsApp support.</p>
        </div>

        <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-xs">
            <table class="w-full text-start border-collapse text-sm">
                <thead class="bg-slate-900 text-white text-xs uppercase tracking-wider">
                    <tr>
                        <th class="py-3.5 px-4 text-start font-bold">Key Standard</th>
                        <th class="py-3.5 px-4 text-start font-bold text-amber-300">Dunes Discovery (Direct)</th>
                        <th class="py-3.5 px-4 text-start font-bold text-slate-300">Hop-On Buses &amp; Resellers</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @foreach($landing['comparison'] as $row)
                    <tr>
                        <td class="py-4 px-4 font-bold text-slate-900">{{ $row['topic'] }}</td>
                        <td class="py-4 px-4 text-emerald-800 bg-emerald-50/40 font-semibold">{{ $row['dunes'] }}</td>
                        <td class="py-4 px-4 text-slate-600">{{ $row['others'] }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</section>

<!-- Verified Guest Reviews -->
@if($reviews->isNotEmpty())
<section class="py-12 lg:py-16 bg-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex flex-wrap items-end justify-between gap-4 mb-8">
            <div>
                <h2 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Recent Verified Guest Reviews</h2>
                <p class="text-sm text-slate-600 mt-1">Rated {{ number_format($reviewAvg, 1) }} out of 5 across {{ number_format($reviewCount) }}+ verified Google and TripAdvisor reviews.</p>
            </div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
            @foreach($reviews as $rev)
            <article class="rounded-2xl border border-slate-200 bg-slate-50/60 p-5 flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between text-xs font-bold text-amber-600 mb-3">
                        <span>{{ number_format((float) $rev->rating, 1) }} / 5.0 Verified</span>
                        <span class="text-slate-400 uppercase">{{ $rev->source ?: 'Guest' }}</span>
                    </div>
                    <p class="text-sm text-slate-700 leading-relaxed">"{{ \Illuminate\Support\Str::limit((string) $rev->review_text, 220) }}"</p>
                </div>
                <div class="mt-4 pt-3 border-t border-slate-200/80 text-xs font-bold text-slate-900">
                    {{ $rev->reviewer_name ?: 'Verified Guest' }}
                </div>
            </article>
            @endforeach
        </div>
    </div>
</section>
@endif

<!-- Essential FAQs -->
<section class="py-12 lg:py-16 bg-slate-50 border-t border-slate-200/80 pb-24 lg:pb-16">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <h2 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight text-center mb-8">Common Questions Before Booking</h2>
        <div class="space-y-3">
            @foreach($landing['faqs'] as $idx => $faq)
            <details class="group rounded-2xl border border-slate-200 bg-white p-5" {{ $idx === 0 ? 'open' : '' }}>
                <summary class="flex items-center justify-between gap-4 cursor-pointer list-none font-bold text-slate-900 text-sm sm:text-base">
                    <span>{{ $faq['q'] }}</span>
                    <i class="bi bi-chevron-down text-primary transition-transform group-open:rotate-180 shrink-0" aria-hidden="true"></i>
                </summary>
                <p class="mt-3 text-sm text-slate-600 leading-relaxed">{{ $faq['a'] }}</p>
            </details>
            @endforeach
        </div>

        <div class="mt-10 rounded-3xl bg-slate-900 text-white p-6 sm:p-8 text-center">
            <h3 class="text-xl sm:text-2xl font-black">Ready to Reserve Your {{ $landing['h1'] }}?</h3>
            <p class="text-sm text-slate-300 mt-2 max-w-xl mx-auto">Book online in 60 seconds with card or cash on pickup, or message our Dubai dispatch team directly on WhatsApp.</p>
            <div class="mt-6 flex flex-col sm:flex-row justify-center gap-3">
                <button type="button"
                        class="btn-desert-animated font-extrabold rounded-full px-7 py-3.5 text-white shadow-lg cursor-pointer min-h-[48px]"
                        @click.prevent.stop="$store.modal.open('booking', { tourId: {{ $defaultTourId }}{{ $defaultTierId ? ', tierId: ' . $defaultTierId : '' }} })">
                    Book Online or Pay Cash
                </button>
                <a href="{{ $waHref }}"
                   target="_blank"
                   rel="noopener noreferrer"
                   data-action="whatsapp"
                   data-tour-name="{{ $landing['h1'] }}"
                   class="btn-whatsapp-animated font-extrabold rounded-full px-7 py-3.5 text-white shadow-lg cursor-pointer min-h-[48px] inline-flex items-center justify-center gap-2">
                    <i class="bi bi-whatsapp" aria-hidden="true"></i>
                    <span>Chat on WhatsApp Now</span>
                </a>
            </div>
        </div>
    </div>
</section>

<!-- Sticky Mobile Conversion Bar -->
<div x-data x-show="!$store.modal.active && !$store.mobileNav.open" x-cloak class="mobile-sticky-bar lg:hidden fixed bottom-0 inset-x-0 z-40 bg-white/95 backdrop-blur border-t border-slate-200 px-3 py-2.5 shadow-lg pb-safe">
    <div class="grid grid-cols-2 gap-2.5 max-w-md mx-auto">
        <button type="button"
                class="btn-desert-animated text-white text-xs sm:text-sm font-extrabold rounded-full py-3 px-3 min-h-[44px] cursor-pointer"
                @click.prevent.stop="$store.modal.open('booking', { tourId: {{ $defaultTourId }}{{ $defaultTierId ? ', tierId: ' . $defaultTierId : '' }} })">
            Book From AED {{ number_format($minPrice) }}
        </button>
        <a href="{{ $waHref }}"
           target="_blank"
           rel="noopener noreferrer"
           data-action="whatsapp"
           data-tour-name="{{ $landing['h1'] }}"
           class="btn-whatsapp-animated text-white text-xs sm:text-sm font-extrabold rounded-full py-3 px-3 min-h-[44px] inline-flex items-center justify-center gap-1.5">
            <i class="bi bi-whatsapp" aria-hidden="true"></i>
            <span>WhatsApp Now</span>
        </a>
    </div>
</div>

@if($tour)
<script>
document.addEventListener('DOMContentLoaded', function() {
    if (window.DunesTracker && typeof window.DunesTracker.track === 'function') {
        window.DunesTracker.track('view_item', {
            currency: 'AED',
            value: {{ (float) $minPrice }},
            items: [{
                item_id: @json('TOUR-' . $tour->id),
                item_name: @json((string) $landing['h1']),
                item_category: 'City Tour Ad Landing',
                price: {{ (float) $minPrice }},
                quantity: 1
            }]
        });
    }
});
</script>
@endif
@endsection
