@php
    $footerSafaris = $footerSafaris ?? collect();
    $footerTours = $footerTours ?? collect();
    $footerPolicies = $footerPolicies ?? collect();
    $pickupLocations = $pickupLocations ?? \App\Services\LocationLandingService::getLocations();
    $footerSocialProfiles = array_values(array_filter(
        \App\Services\SocialProfileService::getActiveProfiles($settings),
        fn ($p) => ! in_array($p['key'], ['social_tripadvisor', 'social_google'], true)
    ));
@endphp
<!-- Footer Section -->
<footer class="bg-slate-950 text-slate-300 pt-14 pb-8 border-t border-slate-800/80">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-8 lg:gap-10 mb-12">
            <!-- Col 1: Brand & Bio -->
            <div class="sm:col-span-2 lg:col-span-4">
                <img src="{{ $siteLogoWhite }}" alt="{{ $settings['site_name'] ?? 'Dunes Discovery Tourism' }}" width="160" height="46" loading="lazy" decoding="async" class="h-9 w-auto object-contain mb-4">
                <p class="text-slate-300 text-xs sm:text-sm leading-relaxed max-w-sm mb-4">
                    {{ ($currentLocale === 'en' && !empty($settings['footer_about'])) ? $settings['footer_about'] : __('ui.footer.about_text') }}
                </p>
                <div class="flex flex-wrap items-center gap-2.5">
                    @foreach($footerSocialProfiles as $socialProfile)
                    <a href="{{ $socialProfile['url'] }}" target="_blank" rel="noopener noreferrer" class="w-11 h-11 rounded-full border border-slate-700 bg-slate-900/60 hover:bg-slate-800 hover:border-slate-500 text-slate-200 hover:text-white flex items-center justify-center transition-colors text-base" aria-label="{{ $socialProfile['label'] }}" title="{{ $socialProfile['label'] }}">
                        <i class="bi {{ $socialProfile['icon'] }}" aria-hidden="true"></i>
                    </a>
                    @endforeach
                    <a href="https://wa.me/{{ preg_replace('/[^0-9]/','',$waPhone) }}" target="_blank" rel="noopener noreferrer" class="w-11 h-11 rounded-full border border-slate-700 bg-slate-900/60 hover:bg-emerald-600 hover:border-emerald-500 text-slate-200 hover:text-white flex items-center justify-center transition-colors text-base" aria-label="{{ __('ui.common.whatsapp') }}" title="{{ __('ui.common.whatsapp') }}">
                        <i class="bi bi-whatsapp" aria-hidden="true"></i>
                    </a>
                </div>
                <div class="mt-4">
                    <button type="button" class="inline-flex items-center gap-2 px-4 py-2.5 min-h-[44px] rounded-full text-xs font-bold text-white bg-gradient-to-r from-orange-500 to-amber-500 hover:from-orange-600 hover:to-amber-600 shadow-sm hover:shadow-md transition-all cursor-pointer" @click="$store.modal.open('safari-matcher')">
                        <i class="bi bi-compass text-white" aria-hidden="true"></i>
                        <span>{{ __('ui.footer.safari_concierge_btn') }}</span>
                        @if($conciergePromoActive)
                        <span class="px-1.5 py-0.5 rounded-full bg-black/30 text-amber-200 text-xs font-black">{{ $conciergePromoDiscount }}% OFF</span>
                        @endif
                    </button>
                </div>
            </div>

            <!-- Col 2: Desert Safaris -->
            <h2 class="sr-only">Footer Navigation, Trust Policies &amp; Pickup Locations</h2>
            <div class="col-span-1 lg:col-span-2">
                <h3 class="text-xs font-black uppercase tracking-wider text-amber-400 mb-3">{{ __('ui.footer.desert_safaris') }}</h3>
                <ul class="space-y-1 text-sm">
                    @if($footerSafaris->count() > 0)
                        @foreach($footerSafaris as $fItem)
                        <li><a href="{{ $fItem->resolved_url }}" target="{{ $fItem->target }}" class="inline-flex items-center py-2 sm:py-1 text-slate-300 hover:text-white transition-colors">{{ $fItem->label }}</a></li>
                        @endforeach
                    @else
                        <li><a href="{{ localized_route('tours.show', 'evening-desert-safari-dubai') }}" class="inline-flex items-center py-2 sm:py-1 text-slate-300 hover:text-white transition-colors">{{ __('ui.footer.evening_safari') }}</a></li>
                        <li><a href="{{ localized_route('tours.show', 'morning-desert-safari-dubai') }}" class="inline-flex items-center py-2 sm:py-1 text-slate-300 hover:text-white transition-colors">{{ __('ui.footer.morning_safari') }}</a></li>
                        <li><a href="{{ localized_route('tours.show', 'overnight-desert-safari-dubai') }}" class="inline-flex items-center py-2 sm:py-1 text-slate-300 hover:text-white transition-colors">{{ __('ui.footer.overnight_safari') }}</a></li>
                        <li><a href="{{ localized_route('tours.show', 'desert-safari-quad-biking-dubai') }}" class="inline-flex items-center py-2 sm:py-1 text-slate-300 hover:text-white transition-colors">{{ __('ui.footer.quad_biking') }}</a></li>
                        <li><a href="{{ localized_route('tours.show', 'evening-desert-safari-dubai') }}" class="inline-flex items-center py-2 sm:py-1 text-slate-300 hover:text-white transition-colors">{{ __('ui.footer.vip_safari') }}</a></li>
                    @endif
                </ul>
            </div>

            <!-- Col 3: Tours & Cruises -->
            <div class="col-span-1 lg:col-span-2">
                <h3 class="text-xs font-black uppercase tracking-wider text-amber-400 mb-3">{{ __('ui.footer.tours_cruises') }}</h3>
                <ul class="space-y-1 text-sm">
                    @if($footerTours->count() > 0)
                        @foreach($footerTours as $fItem)
                        <li><a href="{{ $fItem->resolved_url }}" target="{{ $fItem->target }}" class="inline-flex items-center py-2 sm:py-1 text-slate-300 hover:text-white transition-colors">{{ $fItem->label }}</a></li>
                        @endforeach
                    @else
                        <li><a href="{{ localized_route('tours.show', 'dubai-city-tour') }}" class="inline-flex items-center py-2 sm:py-1 text-slate-300 hover:text-white transition-colors">{{ __('ui.footer.dubai_city_tour') }}</a></li>
                        <li><a href="{{ localized_route('tours.show', 'abu-dhabi-city-tour-from-dubai') }}" class="inline-flex items-center py-2 sm:py-1 text-slate-300 hover:text-white transition-colors">{{ __('ui.footer.abu_dhabi_tour') }}</a></li>
                        <li><a href="{{ localized_route('tours.show', 'dhow-cruise-catamaran-cruise-dinner-dubai') }}" class="inline-flex items-center py-2 sm:py-1 text-slate-300 hover:text-white transition-colors">{{ __('ui.footer.marina_cruise') }}</a></li>
                        <li><a href="{{ localized_route('rate-card') }}" class="inline-flex items-center gap-1.5 py-2 sm:py-1 text-slate-300 hover:text-white transition-colors"><i class="bi bi-file-earmark-pdf text-amber-400" aria-hidden="true"></i>{{ __('ui.footer.rate_card_pdf') }}</a></li>
                        <li><a href="{{ localized_route('gallery.index') }}" class="inline-flex items-center py-2 sm:py-1 text-slate-300 hover:text-white transition-colors">{{ __('ui.nav.gallery') }}</a></li>
                        <li><a href="{{ localized_route('blog.index') }}" class="inline-flex items-center py-2 sm:py-1 text-slate-300 hover:text-white transition-colors">{{ __('ui.nav.blog') }}</a></li>
                        <li><a href="{{ localized_route('sunset.guide') }}" class="inline-flex items-center py-2 sm:py-1 text-slate-300 hover:text-white transition-colors">Dubai Desert Sunset Times</a></li>
                        <li><a href="{{ localized_route('press.kit') }}" class="inline-flex items-center py-2 sm:py-1 text-slate-300 hover:text-white transition-colors">Press Kit &amp; Partner Badges</a></li>
                    @endif
                </ul>
            </div>

            <!-- Col 4: Trust & Policies -->
            <div class="col-span-1 lg:col-span-2">
                <h3 class="text-xs font-black uppercase tracking-wider text-amber-400 mb-3">{{ __('ui.footer.trust_policies') }}</h3>
                <ul class="space-y-1 text-sm">
                    @if($footerPolicies->count() > 0)
                        @foreach($footerPolicies as $fItem)
                        <li><a href="{{ $fItem->resolved_url }}" target="{{ $fItem->target }}" class="inline-flex items-center py-2 sm:py-1 text-slate-300 hover:text-white transition-colors">{{ $fItem->label }}</a></li>
                        @endforeach
                    @else
                        <li><a href="{{ localized_route('terms') }}" class="inline-flex items-center py-2 sm:py-1 text-slate-300 hover:text-white transition-colors">{{ __('ui.footer.terms') }}</a></li>
                        <li><a href="{{ localized_route('privacy') }}" class="inline-flex items-center py-2 sm:py-1 text-slate-300 hover:text-white transition-colors">{{ __('ui.footer.privacy') }}</a></li>
                        <li><a href="{{ localized_route('cookies') }}" class="inline-flex items-center py-2 sm:py-1 text-slate-300 hover:text-white transition-colors">{{ __('ui.footer.cookies') }}</a></li>
                        <li><a href="{{ localized_route('cancellation') }}" class="inline-flex items-center py-2 sm:py-1 text-slate-300 hover:text-white transition-colors">{{ __('ui.footer.refund') }}</a></li>
                        <li><a href="{{ localized_route('payment.security') }}" class="inline-flex items-center py-2 sm:py-1 text-slate-300 hover:text-white transition-colors">{{ __('ui.footer.payment_security') }}</a></li>
                    @endif
                        <li><button type="button" id="cookiePreferencesTrigger" onclick="window.dispatchEvent(new CustomEvent('open-cookie-preferences', { detail: this }))" class="inline-flex items-center py-2 sm:py-1 text-slate-300 hover:text-white transition-colors cursor-pointer text-start">Cookie Preferences</button></li>
                </ul>
            </div>

            <!-- Col 5: Contact & Help -->
            <div class="col-span-1 sm:col-span-1 lg:col-span-2">
                <h3 class="text-xs font-black uppercase tracking-wider text-amber-400 mb-3">{{ __('ui.footer.contact_help') }}</h3>
                <ul class="space-y-1.5 text-sm">
                    <li><a href="tel:{{ preg_replace('/[^0-9+]/','',$phone) }}" class="text-slate-300 hover:text-white transition-colors inline-flex items-center gap-2 py-1.5 sm:py-1"><i class="bi bi-telephone text-primary" aria-hidden="true"></i><span>{{ $phone }}</span></a></li>
                    <li><a href="mailto:{{ $email }}" class="text-slate-300 hover:text-white transition-colors inline-flex items-center gap-2 py-1.5 sm:py-1"><i class="bi bi-envelope text-primary" aria-hidden="true"></i><span class="break-all">{{ $email }}</span></a></li>
                    @if(!empty($settings['site_support_email']) && strtolower(trim($settings['site_support_email'])) !== strtolower(trim($email)))
                    <li><a href="mailto:{{ trim($settings['site_support_email']) }}" class="text-slate-300 hover:text-white transition-colors inline-flex items-center gap-2 py-1.5 sm:py-1"><i class="bi bi-headset text-primary" aria-hidden="true"></i><span class="break-all">{{ trim($settings['site_support_email']) }}</span></a></li>
                    @endif
                    <li><a href="https://wa.me/{{ preg_replace('/[^0-9]/','',$waPhone) }}" target="_blank" rel="noopener" class="text-slate-300 hover:text-white transition-colors inline-flex items-center gap-2 py-1.5 sm:py-1 btn-whatsapp cursor-pointer" data-action="whatsapp"><i class="bi bi-whatsapp text-emerald-400" aria-hidden="true"></i><span>24/7 WhatsApp</span></a></li>
                    <li class="text-slate-300 inline-flex items-start gap-2 py-1"><i class="bi bi-geo-alt text-primary shrink-0 mt-0.5" aria-hidden="true"></i><span>{{ $settings['site_address'] ?? 'Al Fahidi, Bur Dubai, Dubai, United Arab Emirates' }}</span></li>
                </ul>

                <div class="flex flex-wrap gap-2 mt-4">
                    <a href="{{ $settings['social_tripadvisor'] ?? 'https://www.tripadvisor.com/Attraction_Review-g295424-d29026644-Reviews-Dunes_Discovery-Dubai_Emirate_of_Dubai.html' }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 px-3 py-2 min-h-[44px] rounded-xl bg-slate-900 border border-slate-800 hover:border-slate-700 transition-colors">
                        <img src="{{ asset('images/tripadvisor-color-logo.svg') }}" alt="TripAdvisor" width="20" height="20" loading="lazy" decoding="async" class="w-5 h-5 object-contain">
                        <span class="text-white font-bold text-xs leading-tight">Tripadvisor</span>
                    </a>
                    <a href="{{ $settings['social_google'] ?? 'https://maps.google.com/?cid=14154142641213989346' }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 px-3 py-2 min-h-[44px] rounded-xl bg-slate-900 border border-slate-800 hover:border-slate-700 transition-colors">
                        <img src="{{ asset('images/Google-G.avif') }}" alt="Google" width="20" height="20" loading="lazy" decoding="async" class="w-5 h-5 object-contain">
                        <span class="text-white font-bold text-xs leading-tight">Google</span>
                    </a>
                    @if(!empty($googleReviewUrl))
                    <a href="{{ $googleReviewUrl }}" target="_blank" rel="nofollow noopener noreferrer" class="inline-flex items-center gap-1.5 px-3 py-2 min-h-[44px] rounded-xl bg-slate-900/70 border border-slate-800 hover:border-amber-500/40 text-xs font-semibold text-slate-300 hover:text-white transition-colors">
                        <i class="bi bi-pencil-square text-amber-400" aria-hidden="true"></i> Review on Google
                    </a>
                    @endif
                </div>
            </div>
        </div>

        <!-- Doorstep Hotel Pickup Hubs Internal Linking Matrix -->
        <div class="border-t border-slate-800/80 pt-8 pb-4 mb-8">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-2 mb-4">
                <div>
                    <h3 class="text-xs font-black uppercase tracking-wider text-amber-400">Doorstep Hotel Pickup Hubs Across Dubai</h3>
                    <p class="text-slate-300 text-xs sm:text-sm mt-1">Complimentary 4x4 Land Cruiser hotel &amp; residence pickup available across all major Dubai and Sharjah districts.</p>
                </div>
                <span class="text-xs font-bold text-emerald-400 inline-flex items-center gap-1.5"><i class="bi bi-shield-check" aria-hidden="true"></i> DTCM Licensed Fleet</span>
            </div>
            <div class="flex flex-wrap gap-2 text-xs">
                @foreach($pickupLocations as $hub)
                    <a href="{{ url('/' . $hub['slug']) }}" class="px-3.5 py-2.5 min-h-[44px] rounded-xl bg-slate-900 border border-slate-800 text-slate-300 hover:text-white hover:border-amber-500/50 hover:bg-slate-800/80 transition-all font-medium inline-flex items-center">{{ $hub['name'] }}</a>
                @endforeach
            </div>
        </div>
        
        <!-- Bottom Bar with Legal Links and Payment Badges -->
        <div class="border-t border-slate-800/80 pt-6">
            <div class="flex flex-col lg:flex-row items-center justify-between gap-4 text-center lg:text-start">
                <div>
                    @if(!empty($settings['site_copyright']))
                    <p class="text-slate-300 text-xs mb-1 font-medium">{{ str_replace('{year}', date('Y'), (string) $settings['site_copyright']) }}</p>
                    @endif
                    <p class="text-slate-400 text-xs mb-1">{!! __('ui.footer.license_line', [
                        'year' => date('Y'),
                        'name' => e($settings['site_name'] ?? 'Dunes Discovery Tourism L.L.C.'),
                        'license' => '<a href="https://www.dubaitourism.gov.ae" target="_blank" rel="noopener noreferrer" class="text-amber-400 hover:text-amber-300 underline font-semibold">' . e($settings['company_license_number'] ?? '1430583') . '</a>'
                    ]) !!}</p>
                    <div class="flex flex-wrap justify-center lg:justify-start items-center gap-x-4 gap-y-1 text-xs text-slate-300">
                        <a href="{{ localized_route('terms') }}" class="hover:text-white transition-colors py-2 inline-flex items-center min-h-[44px]">{{ __('ui.footer.terms') }}</a>
                        <a href="{{ localized_route('privacy') }}" class="hover:text-white transition-colors py-2 inline-flex items-center min-h-[44px]">{{ __('ui.footer.privacy') }}</a>
                        <a href="{{ localized_route('cookies') }}" class="hover:text-white transition-colors py-2 inline-flex items-center min-h-[44px]">{{ __('ui.footer.cookies') }}</a>
                        <a href="{{ localized_route('cancellation') }}" class="hover:text-white transition-colors py-2 inline-flex items-center min-h-[44px]">{{ __('ui.footer.refund_100') }}</a>
                        <a href="{{ localized_route('payment.security') }}" class="hover:text-white transition-colors py-2 inline-flex items-center min-h-[44px]">{{ __('ui.footer.payment_security') }}</a>
                        <a href="{{ localized_route('safety.waiver') }}" class="hover:text-white transition-colors py-2 inline-flex items-center min-h-[44px]">{{ __('ui.footer.safety_waiver') }}</a>
                        <a href="{{ localized_route('ai.editorial') }}" class="hover:text-white transition-colors py-2 inline-flex items-center min-h-[44px]">{{ __('ui.footer.ai_editorial') }}</a>
                        <a href="{{ localized_route('responsible.tourism') }}" class="hover:text-white transition-colors py-2 inline-flex items-center min-h-[44px]">{{ __('ui.footer.responsible_tourism') }}</a>
                    </div>
                </div>
                <div class="inline-flex items-center gap-2 bg-slate-900 border border-slate-800 px-4 py-2.5 rounded-2xl lg:rounded-full flex-wrap justify-center">
                    <span class="text-slate-300 text-xs inline-flex items-center gap-1 font-semibold"><i class="bi bi-shield-lock-fill text-emerald-400" aria-hidden="true"></i>{{ __('ui.footer.secure_checkout') }}</span>
                    <span class="bg-white rounded px-2 py-0.5 inline-flex items-center justify-center shadow-2xs h-6"><img src="{{ asset('images/visa-card.svg') }}" alt="Visa" width="32" height="20" loading="lazy" decoding="async" class="h-3.5 w-auto object-contain"></span>
                    <span class="bg-white rounded px-2 py-0.5 inline-flex items-center justify-center shadow-2xs h-6"><img src="{{ asset('images/mastercard.svg') }}" alt="Mastercard" width="28" height="20" loading="lazy" decoding="async" class="h-3.5 w-auto object-contain"></span>
                    <span class="bg-white rounded px-2 py-0.5 inline-flex items-center justify-center shadow-2xs h-6"><img src="{{ asset('images/americanexpress.svg') }}" alt="American Express" width="28" height="20" loading="lazy" decoding="async" class="h-3.5 w-auto object-contain"></span>
                    <span class="bg-white rounded px-2 py-0.5 inline-flex items-center justify-center shadow-2xs h-6"><img src="{{ asset('images/applepay.svg') }}" alt="Apple Pay" width="32" height="20" loading="lazy" decoding="async" class="h-3.5 w-auto object-contain"></span>
                    <span class="bg-white rounded px-2 py-0.5 inline-flex items-center justify-center shadow-2xs h-6"><img src="{{ asset('images/googlepay.svg') }}" alt="Google Pay" width="32" height="20" loading="lazy" decoding="async" class="h-3.5 w-auto object-contain"></span>
                    <span class="bg-white rounded px-2 py-0.5 inline-flex items-center justify-center shadow-2xs h-6"><img src="{{ asset('images/ziina-icon.png') }}" alt="Ziina Payment Gateway" width="18" height="18" loading="lazy" decoding="async" class="h-3.5 w-auto object-contain"></span>
                </div>
            </div>
        </div>
    </div>
</footer>
