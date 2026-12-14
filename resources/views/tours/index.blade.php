@extends('layouts.app')

@php
    $cmsSvc = app(\App\Services\CmsContentService::class);
    $toursPage = $cmsSvc->getPage('tours');
    $defaultToursTitle = ($toursPage && $toursPage->title) ? $toursPage->title : 'Explore Dubai Safari Tours & Experiences';
    $defaultToursSubtitle = ($toursPage && $toursPage->subtitle) ? $toursPage->subtitle : 'Discover top-rated desert adventures, high-power dune buggies, skyline dhow cruises & city tours.';
    $whyBookSec = $cmsSvc->getSection('tours', 'why_book');
    $categoriesSec = $cmsSvc->getSection('tours', 'categories');
@endphp

@section('content')
<!-- Page Header Section -->
<section class="hero-subpage bg-slate-950 text-white relative overflow-hidden" style="padding-top: calc(var(--header-h, 72px) + 2.5rem);">
    <div class="absolute inset-0 w-full h-full bg-[radial-gradient(ellipse_at_15%_20%,rgba(246,144,68,0.2)_0%,transparent_60%)]"></div>
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
        <nav aria-label="{{ __('ui.common.breadcrumb') }}">
            <ol class="flex items-center gap-2 text-xs sm:text-sm text-white/70 mb-4">
                <li><a href="{{ localized_route('home') }}" class="hover:text-white transition-colors">{{ __('ui.nav.home') ?? 'Home' }}</a></li>
                <li><span class="text-white/40">/</span></li>
                <li class="text-white font-semibold" aria-current="page">{{ __('ui.nav.tours') ?? 'Tours' }}</li>
            </ol>
        </nav>
        <div class="flex flex-col md:flex-row justify-between items-start md:items-end gap-4">
            <div>
                <div class="flex flex-wrap gap-2 mb-3">
                    <span class="glass-dark text-white rounded-full px-3.5 py-1 text-xs font-semibold inline-flex items-center gap-1.5 shadow-xs">
                        <i class="bi bi-star-fill text-amber-400" aria-hidden="true"></i>Rated 4.9/5 by 2,847+ Travelers
                    </span>
                    <span class="bg-emerald-600/90 rounded-full px-3.5 py-1 text-xs font-semibold text-white inline-flex items-center gap-1.5 shadow-xs">
                        <i class="bi bi-patch-check-fill text-emerald-200" aria-hidden="true"></i>DTCM Licensed Operator
                    </span>
                </div>
                <h1 class="text-3xl sm:text-4xl lg:text-5xl font-extrabold text-white tracking-tight mb-2">
                    @if(request('q'))
                        Search: "{{ request('q') }}"
                    @elseif($selectedCategorySlug)
                        {{ ucwords(str_replace('-', ' ', $selectedCategorySlug)) }}
                    @else
                        {{ $defaultToursTitle }}
                    @endif
                </h1>
                <p class="text-sm sm:text-base text-white/80 max-w-2xl leading-relaxed">
                    @if(!request('q') && !$selectedCategorySlug)
                        {{ $defaultToursSubtitle }}
                    @else
                        Discover top-rated desert adventures, high-power dune buggies, skyline dhow cruises & city tours.
                    @endif
                </p>
            </div>
            <div class="hidden lg:block shrink-0">
                <span class="bg-primary/20 text-primary border border-primary/40 px-4 py-2 rounded-full font-bold text-sm inline-flex items-center gap-1.5">
                    <i class="bi bi-shield-check" aria-hidden="true"></i>Best Price Guarantee
                </span>
            </div>
        </div>
    </div>
</section>

<!-- Regulatory E-E-A-T & Trust Bar -->
<section class="bg-slate-50 py-3.5 border-b border-slate-200 shadow-xs">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 sm:gap-6">
            <div class="flex items-center gap-2.5">
                <i class="bi bi-patch-check-fill text-primary text-xl shrink-0" aria-hidden="true"></i>
                <div>
                    <div class="font-bold text-slate-900 text-xs sm:text-sm leading-snug">{{ __('ui.trust_strip.dtcm_licensed') }}</div>
                    <div class="text-slate-500 text-[11px]">{{ __('ui.trust_strip.dtcm_desc') }}</div>
                </div>
            </div>
            <div class="flex items-center gap-2.5">
                <i class="bi bi-arrow-repeat text-emerald-600 text-xl shrink-0" aria-hidden="true"></i>
                <div>
                    <div class="font-bold text-slate-900 text-xs sm:text-sm leading-snug">{{ __('ui.trust_strip.free_cancel') }}</div>
                    <div class="text-slate-500 text-[11px]">{{ __('ui.trust_strip.free_cancel_desc') }}</div>
                </div>
            </div>
            <div class="flex items-center gap-2.5">
                <i class="bi bi-award-fill text-amber-500 text-xl shrink-0" aria-hidden="true"></i>
                <div>
                    <div class="font-bold text-slate-900 text-xs sm:text-sm leading-snug">{{ __('ui.trust_strip.halal_food') }}</div>
                    <div class="text-slate-500 text-[11px]">{{ __('ui.trust_strip.halal_food_desc') }}</div>
                </div>
            </div>
            <div class="flex items-center gap-2.5">
                <i class="bi bi-shield-lock-fill text-cyan-600 text-xl shrink-0" aria-hidden="true"></i>
                <div>
                    <div class="font-bold text-slate-900 text-xs sm:text-sm leading-snug">{{ __('ui.trust_strip.secure_checkout') }}</div>
                    <div class="text-slate-500 text-[11px]">{{ __('ui.trust_strip.secure_checkout_desc') }}</div>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="py-10 sm:py-16 bg-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
@php
    $settingsService = app(\App\Services\SettingsService::class);
    $conciergePromoActive = ($settingsService->get('concierge_promo_active', '0') === '1');
    $conciergePromoDiscount = $settingsService->get('concierge_promo_discount', '5');
    $conciergePromoCode = $settingsService->get('concierge_promo_code', 'MATCH5');
@endphp

        <!-- Safari Match Concierge Recommendation Banner -->
        <div class="rounded-2xl p-6 sm:p-8 mb-8 shadow-sm relative overflow-hidden bg-gradient-to-r from-slate-900 via-slate-850 to-slate-900 border border-primary/30">
            <div class="flex flex-col lg:flex-row items-center justify-between gap-6 relative z-10">
                <div class="text-center lg:text-start">
                    <div class="flex flex-wrap items-center justify-center lg:justify-start gap-2 mb-2">
                        <span class="rounded-full px-3 py-1 font-bold text-xs bg-primary/20 border border-primary/40 text-primary inline-flex items-center gap-1">
                            <i class="bi bi-stars" aria-hidden="true"></i> {{ __('ui.home_concierge.badge') }}
                        </span>
                        @if($conciergePromoActive)
                        <span class="bg-amber-400 text-slate-950 rounded-full px-2.5 py-0.5 text-xs font-bold inline-flex items-center gap-1">
                            <i class="bi bi-gift-fill" aria-hidden="true"></i> {{ __('ui.home_concierge.discount_badge') }}
                        </span>
                        @endif
                    </div>
                    <p class="font-extrabold text-white text-xl sm:text-2xl mb-1.5">{{ __('ui.home_concierge.heading') }}</p>
                    <p class="text-slate-300 text-xs sm:text-sm max-w-2xl leading-relaxed">
                        {{ __('ui.home_concierge.subheading') }}
                    </p>
                </div>
                <div class="shrink-0 w-full sm:w-auto text-center lg:text-end">
                    <button type="button" class="w-full sm:w-auto btn-desert-animated rounded-full px-6 py-3 font-bold text-white text-sm shadow-md inline-flex items-center justify-center gap-2 cursor-pointer" @click="$store.modal.open('safari-matcher')">
                        <i class="bi bi-compass text-base" aria-hidden="true"></i>
                        <span>{{ __('ui.home_concierge.quiz_btn') }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Interactive Search & Category Filter Controls (In-Flow, Zero-Collision, Responsive) -->
        <div class="bg-slate-50/90 rounded-2xl sm:rounded-3xl p-3 sm:p-4 mb-8 border border-slate-200/90 shadow-xs relative z-10">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 sm:gap-4">
                <!-- Search Input with Focus Ring and Interactive Clear Button -->
                <div class="w-full lg:w-72 xl:w-80 shrink-0">
                    <div class="relative flex items-center bg-white rounded-full border border-slate-200 shadow-2xs hover:border-slate-300 focus-within:border-primary focus-within:ring-2 focus-within:ring-primary/20 transition-all p-1.5 ps-4">
                        <i class="bi bi-search text-slate-400 text-sm shrink-0 me-2.5" aria-hidden="true"></i>
                        <input type="text" 
                               id="tourSearchInput" 
                               aria-label="{{ __('ui.nav.search_placeholder') }}"
                               class="w-full bg-transparent border-none text-base sm:text-sm font-semibold text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-0 py-1.5" 
                               placeholder="{{ __('ui.nav.search_placeholder') }}" 
                               oninput="handleTourSearch(this.value)">
                        <button type="button" 
                                id="tourSearchClearBtn"
                                onclick="resetFilters()" 
                                title="{{ __('ui.common.clear_search') ?? 'Clear search' }}"
                                class="text-slate-400 hover:text-slate-600 w-9 h-9 transition-colors text-sm items-center justify-center shrink-0 cursor-pointer hidden">
                            <i class="bi bi-x-circle-fill" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                <!-- Desktop Divider -->
                <div class="hidden lg:block h-7 w-px bg-slate-200/90 shrink-0"></div>

                <!-- Category Filter Pills with Smooth Snap Scroll -->
                <div class="flex-1 min-w-0 flex items-center gap-2 overflow-x-auto no-scrollbar scrollbar-none pb-1 -mx-2 px-2 sm:mx-0 sm:px-0 snap-x justify-start lg:justify-end">
                    <button type="button" onclick="filterTours('')" data-category="" class="filter-btn {{ !$selectedCategorySlug ? 'bg-slate-900 text-white shadow-xs' : 'bg-white text-slate-700 border border-slate-200 hover:border-slate-300' }} rounded-full px-4 py-2 text-xs sm:text-sm font-semibold flex items-center gap-1.5 shrink-0 whitespace-nowrap cursor-pointer transition-colors min-h-[44px] snap-start">
                        <i class="bi bi-grid-fill" aria-hidden="true"></i> {{ __('ui.common.view_all') }} ({{ $tours->count() }})
                    </button>
                    @foreach($categories as $cat)
                        @php
                            $catCount = $tours->where('category_id', $cat->id)->count();
                            $iconMap = [
                                'desert-safari' => 'bi-sun-fill',
                                'city-tour' => 'bi-building-fill',
                                'water-activity' => 'bi-water',
                                'day-trip' => 'bi-map-fill'
                            ];
                            $icon = $iconMap[$cat->slug] ?? 'bi-compass-fill';
                        @endphp
                        <button type="button" onclick="filterTours('{{ $cat->slug }}')" data-category="{{ $cat->slug }}" class="filter-btn {{ $selectedCategorySlug === $cat->slug ? 'bg-slate-900 text-white shadow-xs' : 'bg-white text-slate-700 border border-slate-200 hover:border-slate-300' }} rounded-full px-4 py-2 text-xs sm:text-sm font-semibold flex items-center gap-1.5 shrink-0 whitespace-nowrap cursor-pointer transition-colors min-h-[44px] snap-start">
                            <i class="bi {{ $icon }}" aria-hidden="true"></i> {{ $cat->name }} ({{ $catCount }})
                        </button>
                    @endforeach
                </div>
            </div>
        </div>

        @if($tours->count() > 0)
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6" id="tours-grid">
            @foreach($tours as $t)
                @php
                    $minPrice = $t->tiers->min('pivot.price') ?? 0;
                    $tourCat = $categories->firstWhere('id', $t->category_id);
                    $tourCatSlug = $tourCat ? $tourCat->slug : '';
                @endphp
                <div class="tour-item flex flex-col h-full" data-category="{{ $tourCatSlug }}" data-name="{{ strtolower($t->name) }}" @if($selectedCategorySlug && $tourCatSlug !== $selectedCategorySlug) style="display: none;" @endif>
                    <article class="bg-white rounded-2xl overflow-hidden shadow-xs hover:shadow-xl transition-all duration-300 border border-slate-200 hover:border-slate-300 flex flex-col h-full group">
                        <a href="{{ localized_route('tours.show', $t->slug) }}" class="flex flex-col h-full text-inherit" data-track-tour-id="{{ $t->id }}" data-track-tour-name="{{ $t->name }}" data-track-tour-price="{{ (float) $minPrice }}" data-track-tour-category="{{ $tourCatSlug ?: 'tours' }}" data-track-list-name="All Tours Catalog" data-track-index="{{ $loop->iteration }}">
                        @include('partials.tour-card-slider', ['tour' => $t, 'categoryName' => $tourCat ? $tourCat->name : 'Tours'])
                            <div class="p-5 flex flex-col flex-grow">
                                <div class="flex justify-between items-center text-xs mb-2">
                                    <div class="text-slate-500 inline-flex items-center gap-1">
                                        <i class="bi bi-clock text-primary" aria-hidden="true"></i>{{ $t->duration }}
                                    </div>
                                    <div class="text-amber-500 font-bold inline-flex items-center gap-1">
                                        <i class="bi bi-star-fill" aria-hidden="true"></i>{{ $t->rating ?: '4.9' }}
                                    </div>
                                </div>
                                <h2 class="text-base font-bold text-slate-900 mb-2 line-clamp-2 group-hover:text-primary transition-colors leading-snug">{{ $t->name }}</h2>
                                @php $bookingsRecent = (int) ($recentTourBookingCounts[$t->id] ?? 0); @endphp
                                @if($bookingsRecent > 0)
                                <div class="inline-flex items-center gap-1.5 text-red-600 text-xs font-bold mb-3">
                                    <i class="bi bi-fire text-red-500" aria-hidden="true"></i>
                                    <span>{{ __('ui.home_popular.booked_recent', ['count' => $bookingsRecent]) }}</span>
                                </div>
                                @endif
                                
                                <div class="flex flex-wrap gap-1.5 mb-4">
                                    <span class="bg-slate-50 text-slate-600 border border-slate-200 text-[10px] font-medium px-2 py-0.5 rounded-full inline-flex items-center gap-1">
                                        <i class="bi bi-check2 text-emerald-600" aria-hidden="true"></i>{{ __('ui.rate_card.free_pickup') }}
                                    </span>
                                    <span class="bg-slate-50 text-slate-600 border border-slate-200 text-[10px] font-medium px-2 py-0.5 rounded-full inline-flex items-center gap-1">
                                        <i class="bi bi-check2 text-emerald-600" aria-hidden="true"></i>{{ __('ui.trust_strip.halal_food') }}
                                    </span>
                                    <span class="bg-slate-50 text-slate-600 border border-slate-200 text-[10px] font-medium px-2 py-0.5 rounded-full inline-flex items-center gap-1">
                                        <i class="bi bi-check2 text-emerald-600" aria-hidden="true"></i>{{ __('ui.trust_strip.free_cancel') }}
                                    </span>
                                </div>

                                <div class="flex justify-between items-end mt-auto pt-3 border-t border-slate-200">
                                    <div>
                                        <span class="block text-[10px] uppercase font-bold text-slate-500">{{ __('ui.common.starting_from') }}</span>
                                        <span class="text-lg font-black text-primary" data-aed="{{ $minPrice }}">{{ __('ui.common.aed') }} {{ number_format($minPrice) }}</span>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <button type="button" class="border border-slate-300 hover:border-primary text-slate-700 bg-white hover:text-primary text-xs font-semibold rounded-full px-2.5 py-1 transition-colors btn-toggle-compare inline-flex items-center gap-1 cursor-pointer min-h-[36px]" data-tour-id="{{ $t->id }}" aria-label="{{ __('ui.common.compare') }} {{ $t->name }}" onclick="event.preventDefault(); event.stopPropagation(); window.DunesCompare && window.DunesCompare.toggle(this);">
                                            <i class="bi bi-shuffle" aria-hidden="true"></i> <span class="compare-btn-text hidden sm:inline">{{ __('ui.common.compare') }}</span>
                                        </button>
                                        <span role="button" tabindex="0" class="btn-circle-whatsapp fab-whatsapp w-9 h-9 rounded-full bg-emerald-500 hover:bg-emerald-600 text-white flex items-center justify-center cursor-pointer shadow-xs transition-transform hover:scale-105 shrink-0" data-tour-name="{{ $t->name }}" aria-label="Book {{ $t->name }} via WhatsApp" onclick="event.preventDefault(); event.stopPropagation(); if(window.App && typeof window.App.openWhatsApp === 'function'){ window.App.openWhatsApp(this.dataset.tourName); }" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();event.stopPropagation();if(window.App&&typeof window.App.openWhatsApp==='function'){window.App.openWhatsApp(this.dataset.tourName);}}">
                                            <i class="bi bi-whatsapp text-sm" aria-hidden="true"></i>
                                        </span>
                                        <div class="w-9 h-9 rounded-full bg-primary/10 text-primary group-hover:bg-primary group-hover:text-white flex items-center justify-center transition-colors shrink-0">
                                            <i class="bi bi-arrow-right rtl:rotate-180 text-sm" aria-hidden="true"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </a>
                    </article>
                </div>
            @endforeach
        </div>
        <script>
        (function() {
            if (!window.DunesTracker || typeof window.DunesTracker.track !== 'function') return;
            window.DunesTracker.track('view_item_list', {
                item_list_id: 'all_tours_catalog',
                item_list_name: 'All Tours Catalog',
                currency: 'AED',
                items: {!! json_encode($tours->values()->map(fn ($ct, $idx) => [
                    'item_id' => 'TOUR-' . $ct->id,
                    'item_name' => (string) $ct->name,
                    'item_category' => optional($categories->firstWhere('id', $ct->category_id))->slug ?: 'tours',
                    'price' => (float) ($ct->tiers->min('pivot.price') ?? 0),
                    'index' => $idx + 1,
                ])->all(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}
            });
        })();
        </script>

        <div id="no-tours-message" class="text-center py-12" style="display: none;">
            <div class="w-20 h-20 bg-slate-100 rounded-full flex items-center justify-center mx-auto mb-4 text-3xl text-slate-500">
                <i class="bi bi-search" aria-hidden="true"></i>
            </div>
            <p class="text-2xl font-bold text-slate-900 mb-2">No Tours Found</p>
            <p class="text-slate-500 mb-6 text-sm">We couldn't find any tours matching your criteria.</p>
            <button onclick="resetFilters()" class="btn-desert-animated-dark font-bold text-white text-sm rounded-full px-6 py-3 min-h-[44px] cursor-pointer shadow-md">{{ __('ui.common.view_all_tours') }}</button>
        </div>
        @else
        <div class="text-center py-12">
            <div class="w-20 h-20 bg-slate-100 rounded-full flex items-center justify-center mx-auto mb-4 text-3xl text-slate-500">
                <i class="bi bi-search" aria-hidden="true"></i>
            </div>
            <p class="text-2xl font-bold text-slate-900 mb-2">No Tours Found</p>
            <p class="text-slate-500 mb-6 text-sm">We couldn't find any tours matching your search query. Try exploring all our amazing experiences!</p>
            <a href="{{ localized_route('tours.index') }}" class="btn-desert-animated-dark font-bold text-white text-sm rounded-full px-6 py-3 inline-block shadow-md">{{ __('ui.common.view_all_tours') }}</a>
        </div>
        @endif
    </div>
</section>

<!-- GEO & AI Direct-Answer Catalog Buyer's Guide -->
@if($cmsSvc->isSectionVisible('tours', 'why_book'))
<section class="py-12 sm:py-16 bg-slate-50 border-t border-slate-200">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-10 sm:mb-12">
            <h2 class="text-3xl sm:text-4xl font-extrabold text-slate-900 mb-3 tracking-tight">
                {{ $whyBookSec?->title ?: 'Dubai Tour Selection Guide & FAQ' }}
            </h2>
            <p class="text-slate-600 text-base sm:text-lg max-w-xl mx-auto leading-relaxed">
                {{ $whyBookSec?->subtitle ?: 'Expert tips to help you choose the best desert safari or city adventure for your group.' }}
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs hover:shadow-md transition-shadow">
                <div class="flex items-center gap-2.5 mb-2.5">
                    <i class="bi bi-sun-fill text-amber-500 text-xl" aria-hidden="true"></i>
                    <h3 class="text-base font-bold text-slate-900">Best for First-Timers</h3>
                </div>
                <p class="text-slate-600 text-sm leading-relaxed">The <strong>Evening Desert Safari</strong> offers the complete Dubai experience: dune bashing in Lahbab Red Dunes, camel ride, sandboarding, 5-star live BBQ dinner, and live shows.</p>
            </div>
            <div class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs hover:shadow-md transition-shadow">
                <div class="flex items-center gap-2.5 mb-2.5">
                    <i class="bi bi-speedometer2 text-primary text-xl" aria-hidden="true"></i>
                    <h3 class="text-base font-bold text-slate-900">Best for Thrill-Seekers</h3>
                </div>
                <p class="text-slate-600 text-sm leading-relaxed">Choose our <strong>1000cc Dune Buggy (Can-Am / Polaris)</strong> or <strong>Quad Biking ATV tours</strong> for self-drive high-speed excitement across open dunes with full safety gear included.</p>
            </div>
            <div class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs hover:shadow-md transition-shadow">
                <div class="flex items-center gap-2.5 mb-2.5">
                    <i class="bi bi-star-fill text-amber-500 text-xl" aria-hidden="true"></i>
                    <h3 class="text-base font-bold text-slate-900">Best for Luxury & VIPs</h3>
                </div>
                <p class="text-slate-600 text-sm leading-relaxed">Book the <strong>VIP Chalet Desert Safari</strong> or <strong>Dubai Marina Yacht Dinner</strong> featuring private air-conditioned seating, dedicated waiter service, and gourmet cuisine.</p>
            </div>
        </div>
    </div>
</section>
@endif

<!-- Complete Semantic HTML Comparison Matrix for AI Engines & Travelers -->
<section class="py-12 sm:py-16 bg-white border-t border-slate-200">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-8">
            <div>
                <span class="inline-block px-3 py-1 rounded-full bg-primary/10 text-primary text-xs font-bold uppercase tracking-wider mb-2">
                    Commercial Catalogue Matrix
                </span>
                <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">
                    Compare All Dubai Safari & City Tours
                </h2>
                <p class="text-slate-600 text-sm mt-1 max-w-2xl">
                    Side-by-side comparison of duration, departure timings, starting prices, and ideal traveler suitability.
                </p>
            </div>
            <div class="flex items-center gap-2 text-xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 px-3 py-1.5 rounded-full w-fit">
                <i class="bi bi-shield-check" aria-hidden="true"></i> DET Licensed Pricing
            </div>
        </div>

        <div class="tour-comparison-table-wrapper overflow-x-auto rounded-2xl border border-slate-200 shadow-xs">
            <table class="w-full text-start text-xs sm:text-sm border-collapse min-w-[720px]">
                <thead class="bg-slate-50 border-b border-slate-200 text-slate-700 font-bold uppercase text-[11px] tracking-wider">
                    <tr>
                        <th scope="col" class="py-3.5 px-4 text-start">Tour Experience</th>
                        <th scope="col" class="py-3.5 px-3 text-start">Category</th>
                        <th scope="col" class="py-3.5 px-3 text-center">Duration</th>
                        <th scope="col" class="py-3.5 px-3 text-center">Pickup / Drop-off</th>
                        <th scope="col" class="py-3.5 px-3 text-center">Starting Price (AED)</th>
                        <th scope="col" class="py-3.5 px-4 text-end">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @foreach($tours as $t)
                    @php
                        $tMinPrice = $t->tiers->min('pivot.price') ?? 79;
                    @endphp
                    <tr class="hover:bg-slate-50/80 transition-colors">
                        <td class="py-3.5 px-4 font-bold text-slate-900">
                            <a href="{{ localized_route('tours.show', $t->slug) }}" class="hover:text-primary transition-colors flex items-center gap-2">
                                <span>{{ $t->name }}</span>
                                @if($t->is_bestseller)
                                <span class="px-1.5 py-0.5 rounded-md bg-amber-500/15 text-amber-700 text-[10px] font-black uppercase">Bestseller</span>
                                @endif
                            </a>
                        </td>
                        <td class="py-3.5 px-3 text-slate-600">
                            <span class="inline-block px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 text-xs font-medium">
                                {{ $t->category?->name ?? 'Desert Safari' }}
                            </span>
                        </td>
                        <td class="py-3.5 px-3 text-center text-slate-700 font-medium">
                            {{ $t->duration ?: '6 - 7 Hours' }}
                        </td>
                        <td class="py-3.5 px-3 text-center text-slate-600 text-xs font-mono">
                            <div>{{ $t->pickup_time ?: 'Flexible' }}</div>
                            <div class="text-[11px] text-slate-400">Return: {{ $t->dropoff_time ?: 'Hotel Return' }}</div>
                        </td>
                        <td class="py-3.5 px-3 text-center font-bold text-primary font-mono">
                            AED {{ number_format($tMinPrice) }}
                        </td>
                        <td class="py-3.5 px-4 text-end">
                            <a href="{{ localized_route('tours.show', $t->slug) }}" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full bg-slate-900 hover:bg-primary text-white text-xs font-bold transition-colors">
                                <span>View Tour</span>
                                <i class="bi bi-chevron-right text-[10px]" aria-hidden="true"></i>
                            </a>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</section>

@push('scripts')
<script>
let currentCategory = @json($selectedCategorySlug ?? '');
let currentSearch = '';

function applyTourFilters() {
    const items = document.querySelectorAll('.tour-item');
    let hasVisible = false;

    items.forEach(item => {
        const itemCat = (item.dataset.category || '').toLowerCase();
        const itemName = (item.dataset.name || '').toLowerCase();

        const matchesCat = !currentCategory || itemCat === currentCategory.toLowerCase();
        const matchesSearch = !currentSearch || itemName.includes(currentSearch.toLowerCase());

        if (matchesCat && matchesSearch) {
            item.style.display = 'flex';
            hasVisible = true;
        } else {
            item.style.display = 'none';
        }
    });

    const noResults = document.getElementById('no-tours-message');
    if (noResults) {
        noResults.style.display = hasVisible ? 'none' : 'block';
    }
}

function filterTours(category) {
    currentCategory = category;
    document.querySelectorAll('.filter-btn').forEach(btn => {
        if (btn.dataset.category === category) {
            btn.classList.remove('bg-white', 'text-slate-700', 'border', 'border-slate-200', 'border-slate-300');
            btn.classList.add('bg-slate-900', 'text-white', 'shadow-xs');
        } else {
            btn.classList.remove('bg-slate-900', 'text-white', 'shadow-xs');
            btn.classList.add('bg-white', 'text-slate-700', 'border', 'border-slate-200');
        }
    });

    const url = new URL(window.location);
    if (category) {
        url.searchParams.set('category', category);
    } else {
        url.searchParams.delete('category');
    }
    window.history.pushState({}, '', url);

    applyTourFilters();
}

function handleTourSearch(val) {
    currentSearch = (val || '').trim();
    const clearBtn = document.getElementById('tourSearchClearBtn');
    if (clearBtn) {
        if (currentSearch.length > 0) {
            clearBtn.classList.remove('hidden');
            clearBtn.classList.add('inline-flex');
        } else {
            clearBtn.classList.add('hidden');
            clearBtn.classList.remove('inline-flex');
        }
    }
    applyTourFilters();
}

function resetFilters() {
    const input = document.getElementById('tourSearchInput');
    if (input) input.value = '';
    const clearBtn = document.getElementById('tourSearchClearBtn');
    if (clearBtn) {
        clearBtn.classList.add('hidden');
        clearBtn.classList.remove('inline-flex');
    }
    currentSearch = '';
    filterTours('');
}

document.addEventListener('DOMContentLoaded', () => {
    if (currentCategory) {
        applyTourFilters();
    }
});

window.addEventListener('popstate', () => {
    const urlParams = new URLSearchParams(window.location.search);
    const cat = urlParams.get('category') || '';
    filterTours(cat);
});
</script>
@endpush

@push('schema')
<!-- Schema.org 2026 CollectionPage, ItemList & BreadcrumbList -->
<script type="application/ld+json">
{
  "@@context": "https://schema.org",
  "@graph": [
    {
      "@type": "CollectionPage",
      "@id": {!! json_encode($canonical . '#collection', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
      "url": {!! json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
      "name": {!! json_encode($pageTitle, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
      "description": {!! json_encode($pageDesc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
      "inLanguage": {!! json_encode($currentLocale ?? app()->getLocale() ?? 'en', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
      "breadcrumb": {
        "@type": "BreadcrumbList",
        "itemListElement": [
          {
            "@type": "ListItem",
            "position": 1,
            "name": {!! json_encode(__('ui.nav.home') ?? 'Home', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
            "item": {!! json_encode(localized_route('home'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}
          },
          {
            "@type": "ListItem",
            "position": 2,
            "name": {!! json_encode(__('ui.nav.tours') ?? 'Tours', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
            "item": {!! json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}
          }
        ]
      },
      "mainEntity": {
        "@type": "ItemList",
        "numberOfItems": {{ $tours->count() }},
        "itemListElement": [
          @foreach($tours as $t)
          {
            "@type": "ListItem",
            "position": {{ $loop->iteration }},
            "name": {!! json_encode($t->name, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
            "url": {!! json_encode(localized_route('tours.show', ['slug' => $t->slug]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}
          }{{ $loop->last ? '' : ',' }}
          @endforeach
        ]
      }
    }
  ]
}
</script>
@endpush
@endsection
