@php
    $pageRobots = 'noindex, nofollow';
@endphp
@extends('layouts.app')

@section('content')
@php
    $googleExplicitlyDisabled = isset($settings['google_active']) && $settings['google_active'] === '0';
    $googleActive = !$googleExplicitlyDisabled && (($settings['google_active'] ?? '0') === '1');
    $metaActive = ($settings['meta_active'] ?? '0') === '1';
    $metaPixelId = $settings['meta_pixel_id'] ?? null;
    $adsIdSetting = $googleExplicitlyDisabled ? '' : normalize_google_ads_id($settings['google_ads_id'] ?? '');
    $conversionLabel = trim((string) ($settings['google_conversion_label'] ?? ''));
    $conversionSendTo = (!empty($adsIdSetting) && !empty($conversionLabel)) ? "{$adsIdSetting}/{$conversionLabel}" : '';
    $whatsappVal = $settings['site_whatsapp'] ?? '971502456056';

    $isBookingConfirmed = $booking && $paymentStatus === 'completed';
@endphp

@if($isBookingConfirmed)
    @php
        $bookingGuestCount = max(1, (int) ($booking->adults ?? 1) + (int) ($booking->children ?? 0));
    @endphp
    <!-- Enhanced Conversions + Meta Advanced Matching User Context (Consent-Gated) -->
    <script>
    (function() {
        if (window.DunesTracker && typeof window.DunesTracker.setUserData === 'function') {
            window.DunesTracker.setUserData({
                email: @json((string) ($booking->email ?? ''), JSON_HEX_TAG),
                phone: @json((string) ($booking->phone ?? ''), JSON_HEX_TAG),
                name: @json((string) ($booking->name ?? ''), JSON_HEX_TAG),
                city: 'Dubai',
                country: 'AE'
            });
        }
    })();
    </script>

    <!-- Google Ads Conversion Tag: ONLY for verified confirmed bookings (Paid Online or Cash) when CMS label is configured -->
    @if(!empty($conversionSendTo))
    <script>
    (function() {
        var txnId = '{{ $booking->reference }}';
        var storageKey = 'dunes_gads_conv_' + txnId;
        if (!sessionStorage.getItem(storageKey)) {
            sessionStorage.setItem(storageKey, '1');
            window.dataLayer = window.dataLayer || [];
            if (typeof window.loadGoogleAnalytics === 'function') {
                window.loadGoogleAnalytics();
            }
            if (typeof window.gtag === 'function') {
                window.gtag('event', 'conversion', {
                    'send_to': '{{ $conversionSendTo }}',
                    'value': {{ (float)$booking->total }},
                    'currency': 'AED',
                    'transaction_id': txnId
                });
            }
        }
    })();
    </script>
    @endif

    <!-- Google Ecommerce Purchase Conversion (Deduplicated & Routing-Mode Aware) -->
    @if($googleActive)
    <script>
    (function() {
        var txnId = '{{ $booking->reference }}';
        var storageKey = 'dunes_ga4_purch_' + txnId;
        if (!sessionStorage.getItem(storageKey)) {
            sessionStorage.setItem(storageKey, '1');
            var purchasePayload = {
                transaction_id: txnId,
                value: {{ (float)$booking->total }},
                currency: 'AED',
                payment_type: @json((string) ($booking->payment_method ?? $method ?? 'cash'), JSON_HEX_TAG),
                @if(!empty($booking->coupon_code))
                coupon: @json((string) $booking->coupon_code, JSON_HEX_TAG),
                @endif
                items: [{
                    item_name: @json($booking->tour_name, JSON_HEX_TAG),
                    item_id: @json('TOUR-' . $booking->tour_id, JSON_HEX_TAG),
                    price: {{ (float)$booking->total }},
                    item_category: 'Tours',
                    quantity: {{ $bookingGuestCount }}
                }]
            };
            if (window.DunesTracker && typeof window.DunesTracker.track === 'function') {
                window.DunesTracker.track('purchase', purchasePayload, {
                    eventId: 'BOOK-' + txnId,
                    skipMeta: true
                });
            } else {
                window.dataLayer = window.dataLayer || [];
                window.dataLayer.push({ ecommerce: null });
                window.dataLayer.push({ event: 'purchase', ecommerce: purchasePayload });
            }
        }
    })();
    </script>
    @endif

    <!-- Meta Pixel Purchase Conversion (Deduplicated 1:1 with CAPI via eventID & Zero-Drop Queue) -->
    @if($metaActive && !empty($metaPixelId))
    <script>
    (function() {
        var txnId = '{{ $booking->reference }}';
        var storageKey = 'dunes_meta_purch_' + txnId;
        if (!sessionStorage.getItem(storageKey)) {
            sessionStorage.setItem(storageKey, '1');
            if (window.fbq) {
                fbq('track', 'Purchase', {
                    value: {{ (float)$booking->total }},
                    currency: 'AED',
                    content_name: @json((string) $booking->tour_name, JSON_HEX_TAG),
                    content_ids: ['TOUR-{{ $booking->tour_id }}'],
                    contents: [{
                        id: 'TOUR-{{ $booking->tour_id }}',
                        quantity: {{ $bookingGuestCount }},
                        item_price: {{ (float)$booking->total }}
                    }],
                    content_type: 'product',
                    num_items: {{ $bookingGuestCount }}
                }, {
                    eventID: 'BOOK-' + txnId
                });
            }
        }
    })();
    </script>
    @endif
@endif

<section class="page-standalone-clearance bg-slate-50 min-h-[85vh] flex items-center">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 w-full">

        <!-- Success Header Card -->
        <div class="bg-white rounded-3xl shadow-xs border border-slate-200 p-6 sm:p-10 mb-6 text-center">
            <div class="inline-flex items-center justify-center rounded-full bg-emerald-50 text-emerald-600 w-20 h-20 mb-4 text-3xl">
                <i class="bi bi-check-lg" aria-hidden="true"></i>
            </div>
            <h1 class="text-3xl sm:text-4xl font-black text-slate-900 mb-2">Thank You!</h1>
            <p class="text-slate-600 text-base sm:text-lg leading-relaxed">
                We are thrilled that you chose Dunes Discovery Tourism.<br class="hidden sm:inline">Your adventure awaits!
            </p>
        </div>

        <!-- Details Card -->
        <div class="bg-white rounded-3xl shadow-xs border border-slate-200 p-6 sm:p-10 mb-6">
            @if(!$booking)
                <div class="text-center py-6">
                    <h2 class="text-xl font-bold text-slate-900 mb-2">Booking Not Found</h2>
                    <p class="text-slate-500 text-sm">We couldn't retrieve the booking details at this moment.</p>
                </div>
            @else
                @php
                    $title = 'Booking Received';
                    $subtitle = 'We have received your booking request.';
                    if($paymentStatus === 'completed' && $method !== 'cash'){
                        if ($method === 'advance') {
                            $title = 'Advance Payment Received';
                            $subtitle = 'Your booking slot is held and confirmed for your selected date.';
                        } else {
                            $title = 'Payment Successful';
                            $subtitle = 'Your booking is confirmed.';
                        }
                    } elseif($method !== 'cash' && $paymentStatus === 'pending'){
                        if ($booking->payment_status === 'partial') {
                            $title = 'Partial Payment Received';
                            $subtitle = 'Your booking is awaiting the remaining balance.';
                        } else {
                            $title = 'Payment Processing';
                            $subtitle = 'We are verifying your payment status.';
                        }
                    } elseif($method !== 'cash' && $paymentStatus === 'failed'){
                        $title = 'Payment Failed';
                        $subtitle = 'Your payment could not be completed.';
                    } elseif($method === 'cash'){
                        $title = 'Booking Received';
                        $subtitle = 'Pay on pickup.';
                    }
                @endphp
                <h2 class="text-2xl font-extrabold text-slate-900 mb-1">{{ $title }}</h2>
                <p class="text-slate-500 text-sm mb-3">{{ $subtitle }}</p>
                @if($isBookingConfirmed && $booking->id)
                <div class="p-3.5 bg-amber-500/10 border border-amber-500/20 rounded-xl mb-6">
                    <p class="font-semibold text-primary text-sm flex items-center gap-2 mb-0">
                        <i class="bi bi-info-circle-fill shrink-0" aria-hidden="true"></i>
                        <span>Dunes Discovery will contact you shortly to confirm the exact pickup time.</span>
                    </p>
                </div>
                @endif
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <!-- Left: Tour Details -->
                    <div class="p-5 bg-slate-50 rounded-2xl border border-slate-200 space-y-3.5">
                        @if(!empty($booking->name))
                        <div>
                            <div class="text-slate-500 text-xs font-bold uppercase tracking-wider">Lead Guest</div>
                            <div class="font-semibold text-slate-800 text-sm sm:text-base">{{ $booking->name }}</div>
                        </div>
                        @endif
                        <div>
                            <div class="text-slate-500 text-xs font-bold uppercase tracking-wider">Reference</div>
                            <div class="font-extrabold text-slate-900 text-lg sm:text-xl font-mono">#{{ $booking->reference }}</div>
                        </div>
                        <div>
                            <div class="text-slate-500 text-xs font-bold uppercase tracking-wider">Tour</div>
                            <div class="font-semibold text-slate-800 text-sm sm:text-base">{{ $booking->tour_name }}</div>
                        </div>
                        <div>
                            <div class="text-slate-500 text-xs font-bold uppercase tracking-wider">Date</div>
                            <div class="font-semibold text-slate-800 text-sm sm:text-base">{{ $booking->tour_date ? ($booking->tour_date instanceof \DateTimeInterface ? $booking->tour_date->format('M j, Y') : date('M j, Y', strtotime($booking->tour_date))) : 'To be confirmed' }}</div>
                        </div>
                    </div>

                    <!-- Right: Financial Summary -->
                    <div class="p-5 bg-slate-50 rounded-2xl border border-slate-200 space-y-3">
                        <div>
                            <div class="text-slate-500 text-xs font-bold uppercase tracking-wider">Payment Method</div>
                            <div class="font-semibold capitalize text-slate-800 text-sm sm:text-base">{{ $method }}</div>
                        </div>
                        @if($booking->coupon_code && $booking->discount_amount > 0)
                        <div>
                            <div class="text-slate-500 text-xs font-bold uppercase tracking-wider">Original Subtotal</div>
                            <div class="font-semibold text-slate-500 line-through text-sm">AED {{ number_format((float) ($booking->original_total ?? 0), 2) }}</div>
                            <div class="text-slate-500 text-xs font-bold uppercase tracking-wider mt-1">Promo Discount ({{ $booking->coupon_code }})</div>
                            <div class="font-bold text-emerald-600 text-sm">-AED {{ number_format((float) ($booking->discount_amount ?? 0), 2) }}</div>
                        </div>
                        @endif
                        <div class="pt-2 border-t border-slate-200">
                            <div class="flex justify-between items-center text-sm">
                                <span class="text-slate-500 font-medium">Total Package:</span>
                                <span class="font-extrabold text-primary text-lg">AED {{ number_format((float) ($booking->total ?? 0), 2) }}</span>
                            </div>
                            <div class="flex justify-between items-center text-xs text-slate-600 mt-1">
                                <span>Amount Paid:</span>
                                <span class="font-semibold text-emerald-600">AED {{ number_format((float) ($booking->payment_amount ?? 0), 2) }}</span>
                            </div>
                            <div class="flex justify-between items-center text-xs text-slate-600 mt-1">
                                <span>Balance Due:</span>
                                <span class="font-semibold text-rose-600">AED {{ number_format((float) ($booking->balance_due ?? 0), 2) }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                @if($method === 'full' && $paymentStatus === 'completed')
                    <div class="mt-6 p-4 bg-white border border-slate-200 rounded-2xl space-y-1.5 text-xs sm:text-sm">
                        <div class="font-bold text-slate-900 text-sm mb-2">Invoice Summary</div>
                        <div class="flex justify-between text-slate-500"><span>Subtotal</span><span>AED {{ number_format((float) ($booking->subtotal ?? 0), 2) }}</span></div>
                        <div class="flex justify-between text-slate-500"><span>Addons</span><span>AED {{ number_format((float) ($booking->addons_total ?? 0), 2) }}</span></div>
                        @if($booking->coupon_code && $booking->discount_amount > 0)
                        <div class="flex justify-between text-emerald-600"><span>Promo Code ({{ $booking->coupon_code }})</span><span>-AED {{ number_format((float) ($booking->discount_amount ?? 0), 2) }}</span></div>
                        @endif
                        <div class="flex justify-between font-bold pt-2 border-t border-slate-200 text-slate-900"><span>Total Paid</span><span>AED {{ number_format((float) ($booking->payment_amount ?? 0), 2) }}</span></div>
                    </div>
                @endif
            @endif
        </div>

        @if($isBookingConfirmed && $booking->id)
        <!-- Official E-Ticket Voucher Card -->
        <div class="bg-white rounded-3xl shadow-xs border border-slate-200 border-t-4 border-t-primary p-6 sm:p-10 mb-6 text-center relative overflow-hidden">
            <div class="inline-flex items-center justify-center rounded-full bg-amber-500/15 text-primary w-16 h-16 mb-4 mx-auto text-2xl">
                <i class="bi bi-ticket-perforated-fill" aria-hidden="true"></i>
            </div>
            <h3 class="text-xl sm:text-2xl font-black text-slate-900 mb-2">Your Official E-Ticket & Boarding Pass</h3>
            <p class="text-slate-500 text-sm sm:text-base mb-6 max-w-xl mx-auto leading-relaxed">
                Your DTCM-certified digital voucher with real-time driver verification QR code is ready. You can present it directly from your phone or download an official PDF copy.
            </p>
            <div class="flex flex-col sm:flex-row justify-center gap-3">
                <a href="{{ route('booking.voucher', ['reference' => $booking->reference]) }}" target="_blank" rel="noopener noreferrer" class="btn-desert-animated font-bold rounded-full px-6 py-3.5 text-white shadow-md inline-flex items-center justify-center gap-2 text-sm sm:text-base">
                    <i class="bi bi-phone text-lg" aria-hidden="true"></i> View Digital Boarding Pass
                </a>
                <a href="{{ route('booking.voucher.pdf', ['reference' => $booking->reference]) }}" class="border border-slate-800 hover:bg-slate-900 hover:text-white text-slate-800 font-bold rounded-full px-6 py-3.5 transition-colors inline-flex items-center justify-center gap-2 text-sm sm:text-base">
                    <i class="bi bi-file-earmark-pdf text-rose-500 text-lg" aria-hidden="true"></i> Download PDF Voucher
                </a>
            </div>
        </div>
        @endif

        <!-- Action Links -->
        <div class="bg-white rounded-3xl shadow-xs border border-slate-200 p-6 sm:p-10">
            <h4 class="text-lg font-extrabold text-slate-900 mb-4 text-center">What's Next?</h4>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <a href="{{ localized_route('home') }}" class="btn-desert-animated w-full font-bold rounded-full py-3.5 text-white text-center inline-flex items-center justify-center gap-2 text-sm shadow-sm">
                    <i class="bi bi-house-door-fill" aria-hidden="true"></i> Home
                </a>
                <a href="{{ localized_route('tours.index') }}" class="btn-desert-animated-dark w-full font-bold rounded-full py-3.5 text-white text-center inline-flex items-center justify-center gap-2 text-sm shadow-sm">
                    <i class="bi bi-compass-fill" aria-hidden="true"></i> Explore Tours
                </a>
                @php
                    $waLink = "https://wa.me/" . preg_replace('/[^0-9]/','',$whatsappVal);
                    if($booking) {
                        $waMsg = "Hi Dunes Discovery Tourism, I have a question regarding my booking #".$booking->reference;
                        $waLink .= "?text=" . urlencode($waMsg);
                    }
                @endphp
                <a href="{{ $waLink }}" target="_blank" rel="noopener" data-skip-wa-conversion="1" class="btn-whatsapp-animated w-full font-bold rounded-full py-3.5 text-white text-center inline-flex items-center justify-center gap-2 text-sm shadow-sm">
                    <i class="bi bi-whatsapp" aria-hidden="true"></i> {{ __('ui.home_cta.whatsapp_btn') }}
                </a>
            </div>
        </div>

    </div>
</section>
@endsection
