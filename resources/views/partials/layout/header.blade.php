@php
    $allTours = $allTours ?? collect();
    $headerMenuItems = $headerMenuItems ?? collect();
    $pickupLocations = $pickupLocations ?? \App\Services\LocationLandingService::getLocations();
@endphp
<!-- Header Navigation -->
<header id="header" class="fixed top-0 inset-x-0 transition-all z-40">
    @include('partials.top-banner')
    <nav aria-label="Primary navigation" class="glass-nav border-b border-slate-200/80 shadow-xs">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16 sm:h-18 lg:h-20 xl:h-22">
                <!-- Brand Logo & Trust Badges -->
                <div class="flex items-center gap-3 xl:gap-4 flex-shrink-0">
                    <a class="flex items-center hover:opacity-90 transition-opacity" href="{{ localized_route('home') }}" aria-label="Dunes Discovery Tourism">
                        <img src="{{ $siteLogo }}" alt="{{ $settings['site_name'] ?? 'Dunes Discovery Tourism' }}" width="180" height="116" decoding="async" class="h-10 sm:h-12 lg:h-14 xl:h-16 w-auto object-contain transition-all">
                    </a>

                    <!-- Desktop Trust Badges (Google & TripAdvisor with Live Ratings) -->
                    <div class="hidden xl:flex items-center gap-2 border-s border-slate-200/90 ps-3">
                        <!-- Google Reviews Badge -->
                        <a href="{{ $settings['social_google'] ?? 'https://search.google.com/local/writereview?placeid=ChIJbWsIEIVEdEER4uHEhb2dbcQ' }}" 
                           target="_blank" 
                           rel="noopener" 
                           id="desktopGoogleBadge"
                           class="nav-review-circle inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-white hover:bg-slate-50 border border-slate-200/90 shadow-2xs hover:shadow-xs transition-all cursor-pointer group"
                           onclick="toggleReviewPopover(this, event)"
                           title="{{ __('ui.common.google_reviews') }}">
                            <img src="{{ asset('images/Google-G.avif') }}" alt="Google" width="16" height="16" decoding="async" class="w-4 h-4 object-contain">
                            <span class="text-xs font-black text-slate-800 group-hover:text-primary transition-colors">Google</span>
                            <div class="flex text-amber-400 text-[10px]">
                                <i class="bi bi-star-fill" aria-hidden="true"></i>
                            </div>
                            <span class="text-[10px] text-slate-600 font-semibold hidden 2xl:inline">Google</span>
                        </a>

                        <!-- TripAdvisor Reviews Badge -->
                        <a href="{{ $settings['social_tripadvisor'] ?? 'https://www.tripadvisor.com/Attraction_Review-g295424-d29026644-Reviews-Dunes_Discovery-Dubai_Emirate_of_Dubai.html' }}" 
                           target="_blank" 
                           rel="noopener" 
                           id="desktopTaBadge"
                           class="nav-review-circle inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-white hover:bg-slate-50 border border-slate-200/90 shadow-2xs hover:shadow-xs transition-all cursor-pointer group"
                           onclick="toggleReviewPopover(this, event)"
                           title="{{ __('ui.common.tripadvisor_reviews') }}">
                            <img src="{{ asset('images/tripadvisor-color-logo.svg') }}" alt="TripAdvisor" width="18" height="18" decoding="async" class="w-4.5 h-4.5 object-contain">
                            <span class="text-xs font-black text-slate-800 group-hover:text-emerald-600 transition-colors">Tripadvisor</span>
                            <div class="flex text-emerald-600 text-[10px]">
                                <i class="bi bi-star-fill" aria-hidden="true"></i>
                            </div>
                            <span class="text-[10px] text-slate-600 font-semibold hidden 2xl:inline">TripAdvisor</span>
                        </a>
                    </div>
                </div>

                <!-- Desktop Nav Links (Dynamic from CMS, with tours dropdown support) -->
                <ul class="hidden lg:flex items-center gap-0.5 xl:gap-1 text-sm font-semibold text-slate-700">
                    @if($headerMenuItems->count() > 0)
                        @foreach($headerMenuItems as $mItem)
                            @php
                                $isToursItem = ($mItem->route_name === 'tours.index' || $mItem->url === '/tours' || str_ends_with(rtrim($mItem->url, '/'), '/tours'));
                                $isActive = false;
                                if (!empty($mItem->route_name)) {
                                    $isActive = request()->routeIs($mItem->route_name, 'locale.' . $mItem->route_name)
                                        || ($isToursItem && request()->routeIs('tours.*', 'locale.tours.*'))
                                        || (str_starts_with($mItem->route_name, 'blog') && request()->routeIs('blog.*', 'locale.blog.*'))
                                        || (str_starts_with($mItem->route_name, 'gallery') && request()->routeIs('gallery.*', 'locale.gallery.*'));
                                } elseif (!empty($mItem->url)) {
                                    $cleanPath = trim($mItem->url, '/');
                                    $isActive = request()->is($cleanPath, $cleanPath . '/*', '{locale}/' . $cleanPath, '{locale}/' . $cleanPath . '/*');
                                }
                            @endphp

                            @if($isToursItem)
                                <li class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                                    <div class="inline-flex items-center rounded-xl {{ $isActive ? 'bg-slate-900 text-white font-bold shadow-xs' : '' }}">
                                        <a class="px-3 py-2 rounded-s-xl transition-all {{ $isActive ? 'text-white' : 'hover:text-primary hover:bg-orange-50/60' }}" href="{{ $mItem->resolved_url }}" target="{{ $mItem->target ?? '_self' }}">{{ $mItem->label }}</a>
                                        <button type="button" @click="open = !open" :aria-expanded="open" class="px-2.5 py-2 min-h-[40px] min-w-[36px] rounded-e-xl transition-all hover:opacity-80 cursor-pointer" aria-label="{{ $mItem->label }}">
                                            <i class="bi bi-chevron-down text-[10px] transition-transform duration-200" :class="{ 'rotate-180': open }" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                    <!-- Tours Dropdown Menu (Lazy-mounted on open to save initial DOM nodes) -->
                                    <template x-if="open">
                                    <div class="absolute start-0 mt-2 w-72 rounded-2xl bg-white p-2 shadow-xl border border-slate-200 z-50 focus:outline-none">
                                        <a class="flex items-center gap-2 px-3 py-2.5 rounded-xl font-bold text-primary hover:bg-orange-50 transition-colors text-xs" href="{{ localized_route('tours.customizer') }}">
                                            <i class="bi bi-sliders text-amber-500" aria-hidden="true"></i>
                                            <span>{{ __('ui.nav.customizer') }}</span>
                                        </a>
                                        <div class="my-1 border-t border-slate-200"></div>
                                        <div class="max-h-72 overflow-y-auto space-y-0.5">
                                            @foreach($allTours as $t)
                                            <a class="block px-3 py-2 rounded-xl text-xs font-medium text-slate-700 hover:bg-orange-50 hover:text-primary transition-colors line-clamp-1" href="{{ localized_route('tours.show', $t->slug) }}">
                                                {{ $t->name }}
                                            </a>
                                            @endforeach
                                        </div>
                                    </div>
                                    </template>
                                </li>
                                <!-- Pickup Hubs Dropdown (Lazy-mounted on open) -->
                                <li class="relative" x-data="{ openHubs: false }" @click.outside="openHubs = false" @keydown.escape.window="openHubs = false">
                                    <button type="button" @click="openHubs = !openHubs" :aria-expanded="openHubs" class="px-3 py-2 rounded-xl transition-all inline-flex items-center gap-1 hover:text-primary hover:bg-orange-50/60 cursor-pointer {{ request()->routeIs('tours.location', 'locale.tours.location') ? 'bg-slate-900 text-white font-bold shadow-xs' : 'text-slate-700' }}">
                                        <span>Pickup Hubs</span>
                                        <i class="bi bi-chevron-down text-xs transition-transform duration-200" :class="{ 'rotate-180': openHubs }" aria-hidden="true"></i>
                                    </button>
                                    <template x-if="openHubs">
                                    <div class="absolute start-0 mt-2 w-72 rounded-2xl bg-white p-2 shadow-xl border border-slate-200 z-50 focus:outline-none">
                                        <div class="px-3 py-1.5 text-xs font-black uppercase tracking-wider text-slate-500 border-b border-slate-100 mb-1">
                                            Hotel &amp; Residence Pickup Areas
                                        </div>
                                        <div class="max-h-72 overflow-y-auto space-y-0.5">
                                            @foreach($pickupLocations as $hub)
                                            <a class="block px-3 py-2 rounded-xl text-xs font-medium text-slate-700 hover:bg-orange-50 hover:text-primary transition-colors line-clamp-1" href="{{ url('/' . $hub['slug']) }}">
                                                {{ $hub['name'] }}
                                            </a>
                                            @endforeach
                                        </div>
                                    </div>
                                    </template>
                                </li>
                            @else
                                <li>
                                    <a class="px-3 py-2 rounded-xl transition-all {{ $isActive ? 'bg-slate-900 text-white font-bold shadow-xs' : 'hover:text-primary hover:bg-orange-50/60' }}" href="{{ $mItem->resolved_url }}" target="{{ $mItem->target ?? '_self' }}">{{ $mItem->label }}</a>
                                </li>
                            @endif
                        @endforeach
                    @else
                        {{-- Fallback default links if no header items in DB --}}
                        <li class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                            <div class="inline-flex items-center rounded-xl {{ request()->routeIs('tours.*', 'locale.tours.*') ? 'bg-slate-900 text-white font-bold shadow-xs' : '' }}">
                                <a class="px-3 py-2 rounded-s-xl transition-all {{ request()->routeIs('tours.*', 'locale.tours.*') ? 'text-white' : 'hover:text-primary hover:bg-orange-50/60' }}" href="{{ localized_route('tours.index') }}">{{ __('ui.nav.tours_short') ?? __('ui.nav.tours') }}</a>
                                <button type="button" @click="open = !open" :aria-expanded="open" class="px-2.5 py-2 min-h-[40px] min-w-[36px] rounded-e-xl transition-all hover:opacity-80 cursor-pointer" aria-label="{{ __('ui.nav.tours_short') ?? __('ui.nav.tours') }}">
                                    <i class="bi bi-chevron-down text-[10px] transition-transform duration-200" :class="{ 'rotate-180': open }" aria-hidden="true"></i>
                                </button>
                            </div>
                            <template x-if="open">
                            <div class="absolute start-0 mt-2 w-72 rounded-2xl bg-white p-2 shadow-xl border border-slate-200 z-50 focus:outline-none">
                                <a class="flex items-center gap-2 px-3 py-2.5 rounded-xl font-bold text-primary hover:bg-orange-50 transition-colors text-xs" href="{{ localized_route('tours.customizer') }}">
                                    <i class="bi bi-sliders text-amber-500" aria-hidden="true"></i>
                                    <span>{{ __('ui.nav.customizer') }}</span>
                                </a>
                                <div class="my-1 border-t border-slate-200"></div>
                                <div class="max-h-72 overflow-y-auto space-y-0.5">
                                    @foreach($allTours as $t)
                                    <a class="block px-3 py-2 rounded-xl text-xs font-medium text-slate-700 hover:bg-orange-50 hover:text-primary transition-colors line-clamp-1" href="{{ localized_route('tours.show', $t->slug) }}">
                                        {{ $t->name }}
                                    </a>
                                    @endforeach
                                </div>
                            </div>
                            </template>
                        </li>
                        <li class="relative" x-data="{ openHubs: false }" @click.outside="openHubs = false" @keydown.escape.window="openHubs = false">
                            <button type="button" @click="openHubs = !openHubs" :aria-expanded="openHubs" class="px-3 py-2 rounded-xl transition-all inline-flex items-center gap-1 hover:text-primary hover:bg-orange-50/60 cursor-pointer {{ request()->routeIs('tours.location', 'locale.tours.location') ? 'bg-slate-900 text-white font-bold shadow-xs' : 'text-slate-700' }}">
                                <span>Pickup Hubs</span>
                                <i class="bi bi-chevron-down text-xs transition-transform duration-200" :class="{ 'rotate-180': openHubs }" aria-hidden="true"></i>
                            </button>
                            <template x-if="openHubs">
                            <div class="absolute start-0 mt-2 w-72 rounded-2xl bg-white p-2 shadow-xl border border-slate-200 z-50 focus:outline-none">
                                <div class="px-3 py-1.5 text-xs font-black uppercase tracking-wider text-slate-500 border-b border-slate-100 mb-1">
                                    Hotel &amp; Residence Pickup Areas
                                </div>
                                <div class="max-h-72 overflow-y-auto space-y-0.5">
                                    @foreach($pickupLocations as $hub)
                                    <a class="block px-3 py-2 rounded-xl text-xs font-medium text-slate-700 hover:bg-orange-50 hover:text-primary transition-colors line-clamp-1" href="{{ url('/' . $hub['slug']) }}">
                                        {{ $hub['name'] }}
                                    </a>
                                    @endforeach
                                </div>
                            </div>
                            </template>
                        </li>
                        <li>
                            <a class="px-3 py-2 rounded-xl transition-all {{ request()->routeIs('gallery.*', 'locale.gallery.*') ? 'bg-slate-900 text-white font-bold shadow-xs' : 'hover:text-primary hover:bg-orange-50/60' }}" href="{{ localized_route('gallery.index') }}">{{ __('ui.nav.gallery') ?? 'Gallery' }}</a>
                        </li>
                        <li>
                            <a class="px-3 py-2 rounded-xl transition-all {{ request()->routeIs('about', 'locale.about') ? 'bg-slate-900 text-white font-bold shadow-xs' : 'hover:text-primary hover:bg-orange-50/60' }}" href="{{ localized_route('about') }}">{{ __('ui.nav.about_short') ?? __('ui.nav.about') }}</a>
                        </li>
                        <li>
                            <a class="px-3 py-2 rounded-xl transition-all {{ request()->routeIs('blog.*', 'locale.blog.*') ? 'bg-slate-900 text-white font-bold shadow-xs' : 'hover:text-primary hover:bg-orange-50/60' }}" href="{{ localized_route('blog.index') }}">{{ __('ui.nav.blogs') ?? __('ui.nav.blog') }}</a>
                        </li>
                        <li>
                            <a class="px-3 py-2 rounded-xl transition-all {{ request()->routeIs('faq', 'locale.faq') ? 'bg-slate-900 text-white font-bold shadow-xs' : 'hover:text-primary hover:bg-orange-50/60' }}" href="{{ localized_route('faq') }}">{{ __('ui.nav.faq') }}</a>
                        </li>
                        <li>
                            <a class="px-3 py-2 rounded-xl transition-all {{ request()->routeIs('contact', 'locale.contact') ? 'bg-slate-900 text-white font-bold shadow-xs' : 'hover:text-primary hover:bg-orange-50/60' }}" href="{{ localized_route('contact') }}">{{ __('ui.nav.contact') }}</a>
                        </li>
                    @endif
                </ul>

                <!-- Desktop Right Actions (Hidden on mobile/tablet) -->
                <div class="hidden lg:flex items-center gap-1.5 xl:gap-2 shrink-0">
                    <button type="button" class="w-9 h-9 rounded-full bg-white border border-slate-200/90 shadow-2xs flex items-center justify-center text-slate-600 hover:text-primary hover:border-primary/50 transition-all cursor-pointer" @click="$store.modal.open('search')" title="{{ __('ui.nav.search') }}" aria-label="{{ __('ui.nav.search') }}">
                        <i class="bi bi-search text-xs" aria-hidden="true"></i>
                    </button>
                    @include('partials.language-currency-switcher', ['switcherId' => 'desktopLangCurrencyDropdownBtn'])
                    <a class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full font-bold text-xs bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs hover:shadow-sm transition-all cursor-pointer btn-whatsapp" href="https://wa.me/{{ preg_replace('/[^0-9]/','',$waPhone) }}" target="_blank" rel="noopener" data-action="whatsapp">
                        <i class="bi bi-whatsapp" aria-hidden="true"></i><span>{{ __('ui.common.whatsapp') }}</span>
                    </a>
                    <button type="button" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full font-extrabold text-xs text-white bg-gradient-to-r from-orange-500 to-amber-500 hover:from-orange-600 hover:to-amber-600 shadow-sm hover:shadow-md transition-all cursor-pointer" data-action="open-booking">
                        <i class="bi bi-calendar-check" aria-hidden="true"></i><span>{{ __('ui.common.book_now') }}</span>
                    </button>
                </div>

                <!-- Mobile App Bar Actions (Spacious 44x44px Touch Targets & >=8px Gaps at 360px) -->
                <div class="flex items-center gap-2 lg:hidden">
                    <!-- Trust Badges on Tablet (sm+) — hidden on 360px phones to prevent crowding; also accessible in drawer -->
                    <a href="{{ $settings['social_google'] ?? 'https://maps.google.com/?cid=14154142641213989346' }}" 
                       target="_blank" 
                       rel="noopener" 
                       id="googleCircle" 
                       class="nav-review-circle hidden sm:inline-flex items-center gap-1.5 px-3 py-2 rounded-full bg-white border border-slate-200/90 shadow-2xs hover:bg-slate-50 transition-all cursor-pointer min-h-[44px] shrink-0"
                       onclick="toggleReviewPopover(this, event)"
                       title="{{ __('ui.common.google_reviews') }}">
                        <img src="{{ asset('images/Google-G.avif') }}" alt="Google" width="16" height="16" decoding="async" class="w-4 h-4 object-contain shrink-0">
                        <span class="text-xs font-black text-slate-800 leading-none">Google</span>
                        <i class="bi bi-star-fill text-amber-400 text-xs leading-none" aria-hidden="true"></i>
                    </a>

                    <a href="{{ $settings['social_tripadvisor'] ?? 'https://www.tripadvisor.com/Attraction_Review-g295424-d29026644-Reviews-Dunes_Discovery-Dubai_Emirate_of_Dubai.html' }}" 
                       target="_blank" 
                       rel="noopener" 
                       id="taCircle" 
                       class="nav-review-circle hidden sm:inline-flex items-center gap-1.5 px-3 py-2 rounded-full bg-white border border-slate-200/90 shadow-2xs hover:bg-slate-50 transition-all cursor-pointer min-h-[44px] shrink-0"
                       onclick="toggleReviewPopover(this, event)"
                       title="{{ __('ui.common.tripadvisor_reviews') }}">
                        <img src="{{ asset('images/tripadvisor-color-logo.svg') }}" alt="TripAdvisor" width="16" height="16" decoding="async" class="w-4 h-4 object-contain shrink-0">
                        <span class="text-xs font-black text-slate-800 leading-none">Tripadvisor</span>
                        <i class="bi bi-star-fill text-emerald-600 text-xs leading-none" aria-hidden="true"></i>
                    </a>

                    <!-- Quick Search Button (Min 44x44px Hit Target) -->
                    <button type="button" class="w-11 h-11 rounded-full text-slate-700 hover:bg-slate-100 flex items-center justify-center transition-colors cursor-pointer text-base shrink-0 focus:outline-none focus:ring-2 focus:ring-primary/40" @click="$store.modal.open('search')" aria-label="{{ __('ui.nav.search_placeholder') }}">
                        <i class="bi bi-search" aria-hidden="true"></i>
                    </button>

                    <!-- WhatsApp Direct Button (Min 44x44px Hit Target) -->
                    <a href="https://wa.me/{{ preg_replace('/[^0-9]/','',$waPhone) }}" class="w-11 h-11 rounded-full text-emerald-600 hover:bg-emerald-50 flex items-center justify-center transition-colors cursor-pointer text-lg btn-whatsapp shrink-0 focus:outline-none focus:ring-2 focus:ring-emerald-500/40" aria-label="{{ __('ui.common.whatsapp') }}" target="_blank" rel="noopener" data-action="whatsapp">
                        <i class="bi bi-whatsapp" aria-hidden="true"></i>
                    </a>

                    <!-- Hamburger Drawer Trigger (Min 44x44px Hit Target) -->
                    <button id="menuToggle" class="w-11 h-11 rounded-xl text-slate-800 hover:bg-slate-100 flex items-center justify-center transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-primary/40 shrink-0" type="button" data-action="toggle-mobile-menu" @click.stop.prevent="$store.mobileNav.toggle()" :aria-expanded="$store.mobileNav.open" aria-controls="mobileSheet" aria-label="{{ __('ui.nav.all_tours') ?? 'Menu' }}">
                        <i class="bi bi-list text-2xl" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
        </div>
    </nav>
</header>
