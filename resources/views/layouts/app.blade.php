@php
    if (!isset($settings) || (!is_array($settings) && !($settings instanceof \ArrayAccess)) || (is_countable($settings) && count($settings) === 0)) {
        $settings = app(\App\Services\FrontendLayoutDataService::class)->getPublicSettings();
    }
    $allTours = $allTours ?? collect();
    $headerMenuItems = $headerMenuItems ?? collect();
    $pickupLocations = $pickupLocations ?? \App\Services\LocationLandingService::getLocations();

    $googleTagRuntime = app(\App\Services\GoogleTagManagerService::class)->resolveRuntimeConfig($settings);
    $googleExplicitlyDisabled = $googleTagRuntime['google_explicitly_disabled'];
    $googleActive = $googleTagRuntime['google_active'];
    $gtmId = $googleTagRuntime['gtm_id'];
    $ga4Id = $googleTagRuntime['ga4_id'];
    $googleConsentMode = $googleTagRuntime['google_consent_mode'];
    $googleTrackingMode = $googleTagRuntime['google_tracking_mode'];
    $effectiveGoogleTrackingMode = $googleTagRuntime['effective_tracking_mode'];
    $googleEnhancedConversions = $googleTagRuntime['google_enhanced_conversions'];
    $gtmServerBase = $googleTagRuntime['gtm_server_base'];
    $hasValidGtm = $googleTagRuntime['has_valid_gtm'];
    $shouldLoadGtm = $googleTagRuntime['should_load_gtm'] ?? $hasValidGtm;
    $shouldLoadDirectGtag = $googleTagRuntime['should_load_direct_gtag'];
    $emitStaticGtagHeadScript = $googleTagRuntime['emit_static_gtag_head_script'];
    $emitStaticGtmHeadScript = $googleTagRuntime['emit_static_gtm_head_script'];
    $primaryGtagLoader = $googleTagRuntime['primary_loader'];
    $primaryGtmTag = $googleTagRuntime['primary_gtm'];
    $googleConfigTags = $googleTagRuntime['config_tags'];

    $siteLogo = !empty($settings['site_logo'])
        ? (str_starts_with($settings['site_logo'], 'http') ? $settings['site_logo'] : asset(ltrim($settings['site_logo'], '/')))
        : asset('images/logo.png');

    $siteLogoWhite = !empty($settings['site_logo_white'])
        ? (str_starts_with($settings['site_logo_white'], 'http') ? $settings['site_logo_white'] : asset(ltrim($settings['site_logo_white'], '/')))
        : asset('images/logo-white.png');
    $adsId = $googleTagRuntime['ads_id'];
    $primaryGtagId = $googleTagRuntime['primary_gtag_id'];
    $conversionLabel = trim((string) ($settings['google_conversion_label'] ?? ''));
    $conversionSendTo = (!empty($adsId) && !empty($conversionLabel)) ? "{$adsId}/{$conversionLabel}" : '';
    // Strict Google Ads conversion policy: ONLY Confirmed Bookings (/thankyou) and WhatsApp Inquiries.
    $adsLabelsByAction = array_filter([
        'whatsapp' => trim((string) ($settings['google_ads_label_whatsapp'] ?? '')),
    ], fn ($v) => $v !== '');
    $gVerify = ($settings['google_site_verification'] ?? null) ?: (config('services.google.site_verification') ?: '');
    $bingVerify = ($settings['bing_site_verification'] ?? null) ?: (config('services.bing.site_verification') ?: '');
    $yandexVerify = ($settings['yandex_site_verification'] ?? null) ?: (config('services.yandex.site_verification') ?: '');
    $baiduVerify = ($settings['baidu_site_verification'] ?? null) ?: (config('services.baidu.site_verification') ?: '');
    $clarityId = ($settings['clarity_id'] ?? null) ?: (config('services.clarity.id') ?: 'z79y89wha9');
    $clarityActive = ($settings['clarity_active'] ?? '1') !== '0';

    $metaActive = isset($settings['meta_active']) && $settings['meta_active'] === '1';
    $metaCapi = isset($settings['meta_capi_enabled']) && $settings['meta_capi_enabled'] === '1';
    $metaPixelId = preg_replace('/[^0-9]/', '', (string) ($settings['meta_pixel_id'] ?? ''));
    $metaConsentMode = in_array(($settings['meta_pixel_consent_mode'] ?? 'consent_aware'), ['consent_aware', 'default_granted', 'strict_block'], true)
        ? ($settings['meta_pixel_consent_mode'] ?? 'consent_aware')
        : 'consent_aware';
    $metaAdvancedMatching = ($settings['meta_advanced_matching_enabled'] ?? '1') !== '0';

    $rcSiteKey = $settings['recaptcha_site_key'] ?? '';
    $waPhone = $settings['site_whatsapp'] ?? '971502456056';
    $phone = $settings['site_phone'] ?? '+971 50 245 6056';
    $email = $settings['site_email'] ?? 'info@dunesdiscoverytourism.com';
    $conciergePromoActive = isset($settings['concierge_promo_active']) && $settings['concierge_promo_active'] === '1';
    $conciergePromoDiscount = $settings['concierge_promo_discount'] ?? '5';

    $siteLat = $settings['site_latitude'] ?? '25.2048';
    $siteLng = $settings['site_longitude'] ?? '55.2708';
    $googlePlaceId = $settings['google_place_id'] ?? 'ChIJbWsIEIVEdEER4uHEhb2dbcQ';
    $googleCid = $settings['google_cid'] ?? '14154142641213989346';
    $googleReviewUrl = $settings['google_review_url'] ?? (!empty($googlePlaceId) ? "https://search.google.com/local/writereview?placeid={$googlePlaceId}" : '');
    $detLicense = $settings['company_license_number'] ?? ($settings['site_det_license'] ?? '1430583');
    $sitePostalCode = $settings['site_postal_code'] ?? '00000';
    $siteAddress = $settings['site_address'] ?? 'Al Fahidi, Bur Dubai, Dubai, United Arab Emirates';

    $currentYear = date('Y');
    $currentLocale = $currentLocale ?? app()->getLocale() ?? 'en';
    try {
        $activeLanguages = $activeLanguages ?? \App\Models\Language::getActive();
    } catch (\Throwable $langEx) {
        $activeLanguages = \App\Models\Language::fallbackCollection();
    }
    $yieldTitle = trim($__env->yieldContent('title') ?: $__env->yieldContent('page_title'));
    $yieldDesc = trim($__env->yieldContent('meta_description'));
    if (! isset($pageTitle) && $yieldTitle !== '') {
        $pageTitle = $yieldTitle;
    }
    if (! isset($pageDesc) && $yieldDesc !== '') {
        $pageDesc = $yieldDesc;
    }
    try {
        $resolvedOverrides = app(\App\Services\Seo\SeoResolverService::class)->applyToLayoutVariables(get_defined_vars(), request());
        foreach ($resolvedOverrides as $rKey => $rVal) {
            ${$rKey} = $rVal;
        }
    } catch (\Throwable $seoResolveEx) {
        if (app()->runningUnitTests()) {
            throw $seoResolveEx;
        }
    }
    $layoutTourCtx = (isset($tour) && $tour instanceof \App\Models\Tour) ? $tour : null;
    $pageTitle = resolve_pricing_tokens($pageTitle ?? (! empty($settings['seo_default_title']) ? $settings['seo_default_title'] : "Dunes Discovery Tourism | Dubai Desert Safari Tours ({$currentYear})"), $layoutTourCtx, $currentLocale);
    $pageDesc = resolve_pricing_tokens($pageDesc ?? (! empty($settings['seo_default_description']) ? $settings['seo_default_description'] : 'Book Dubai best desert safari tours from '.pricing_token('site_min_price', null, 'AED 79').'. Evening safari, city tours, dhow cruises with instant confirmation.'), $layoutTourCtx, $currentLocale);
    $pageRobots = $pageRobots ?? 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';
    $canonical = $canonical ?? (request()->is('/') ? rtrim(url('/'), '/') . '/' : request()->url());
    $ogImage = resolve_og_image($ogImage ?? null);
    $ogType = $ogType ?? 'website';

    $privacyStrictGating = ($settings['privacy_strict_consent_gating'] ?? '1') !== '0';
    $privacyConsentVersion = trim((string) ($settings['privacy_consent_version'] ?? '1.0'));
    $resolvedTwitterHandle = \App\Services\SocialProfileService::getTwitterHandle($settings);
    $ogLocaleMap = [
        'en' => 'en_US',
        'ar' => 'ar_AE',
        'ru' => 'ru_RU',
        'es' => 'es_ES',
        'it' => 'it_IT',
        'de' => 'de_DE',
        'fr' => 'fr_FR',
        'zh' => 'zh_CN',
    ];
    $activeLocaleCode = $currentLocale ?? app()->getLocale() ?? 'en';
    $currentOgLocale = $ogLocaleMap[$activeLocaleCode] ?? str_replace('-', '_', $activeLocaleCode);
@endphp
<!DOCTYPE html>
<html lang="{{ $currentLocale }}" dir="{{ ($isRtl ?? ($currentLocale === 'ar')) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @stack('preloads')
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $pageDesc }}">
    <meta name="robots" content="{{ $pageRobots }}">
    @if(!($isErrorPage ?? false))
    <link rel="canonical" href="{{ $canonical }}">
    @endif
    @if(!str_contains(strtolower($pageRobots ?? ''), 'noindex') && !($isErrorPage ?? false) && empty($hasNonSelfCanonicalOverride))
    <link rel="alternate" hreflang="x-default" href="{{ switch_locale_url('en') }}">
    @if(isset($activeLanguages) && is_iterable($activeLanguages))
        @foreach($activeLanguages as $langItem)
            <link rel="alternate" hreflang="{{ $langItem->code }}" href="{{ switch_locale_url($langItem->code) }}">
        @endforeach
    @else
        <link rel="alternate" hreflang="en" href="{{ switch_locale_url('en') }}">
    @endif
    @endif

    <script>
        window.CSRF_TOKEN = "{{ csrf_token() }}";
        window.WHATSAPP_FORM_ENABLED = "{{ (string)($settings['whatsapp_form_enabled'] ?? '1') }}";
        window.WHATSAPP_NUMBER = "{{ (string)($settings['site_whatsapp'] ?? '971502456056') }}";
        window.WHATSAPP_PREFILL_MESSAGE = @json((string) ($settings['whatsapp_prefill_message'] ?? ''));
        window.RECAPTCHA_SITE_KEY = @json(app()->environment('testing') ? '' : (string) ($rcSiteKey ?? ''));

        window.DunesConsent = (function() {
            var strictGating = {{ $privacyStrictGating ? 'true' : 'false' }};
            var policyVersion = {!! json_encode($privacyConsentVersion, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!};
            var cookieName = 'ddt_consent_v1=';
            function readStored() {
                try {
                    var parts = document.cookie.split(';');
                    for (var i = 0; i < parts.length; i++) {
                        var c = parts[i].trim();
                        if (c.indexOf(cookieName) === 0) {
                            var parsed = JSON.parse(decodeURIComponent(c.substring(cookieName.length)));
                            if (parsed && typeof parsed === 'object') {
                                if (parsed.version && String(parsed.version) !== String(policyVersion)) {
                                    return { necessary: true, analytics: false, marketing: false, functional: false, decided: false, version: policyVersion };
                                }
                                parsed.decided = true;
                                return parsed;
                            }
                        }
                    }
                    var ls = localStorage.getItem('ddt_consent_v1');
                    if (ls) {
                        var parsedLs = JSON.parse(ls);
                        if (parsedLs && typeof parsedLs === 'object') {
                            if (parsedLs.version && String(parsedLs.version) !== String(policyVersion)) {
                                return { necessary: true, analytics: false, marketing: false, functional: false, decided: false, version: policyVersion };
                            }
                            return parsedLs;
                        }
                    }
                } catch (e) {}
                return { necessary: true, analytics: false, marketing: false, functional: false, decided: false, version: policyVersion };
            }
            var state = readStored();
            function syncGtagConsent(s) {
                if (typeof window.gtag === 'function') {
                    window.gtag('consent', 'update', {
                        'ad_storage': s.marketing ? 'granted' : 'denied',
                        'ad_user_data': s.marketing ? 'granted' : 'denied',
                        'ad_personalization': s.marketing ? 'granted' : 'denied',
                        'analytics_storage': s.analytics ? 'granted' : 'denied',
                        'functionality_storage': s.functional ? 'granted' : 'denied',
                        'personalization_storage': s.functional ? 'granted' : 'denied',
                        'security_storage': 'granted'
                    });
                }
            }
            return {
                isStrict: strictGating,
                version: policyVersion,
                get: function() { return state; },
                has: function(cat) {
                    if (cat === 'necessary') return true;
                    if (!strictGating && !state.decided) return true;
                    return !!(state && state[cat]);
                },
                update: function(next) {
                    state = Object.assign({ necessary: true, decided: true, version: policyVersion }, next || {}, { version: policyVersion });
                    var serialized = JSON.stringify(state);
                    try {
                        localStorage.setItem('ddt_consent_v1', serialized);
                    } catch (e) {}
                    try {
                        var secureFlag = window.location && window.location.protocol === 'https:' ? '; Secure' : '';
                        document.cookie = 'ddt_consent_v1=' + encodeURIComponent(serialized) + '; path=/; max-age=15552000; SameSite=Lax' + secureFlag;
                    } catch (e) {}
                    syncGtagConsent(state);
                    window.dispatchEvent(new CustomEvent('dunes:consent-updated', { detail: state }));
                }
            };
        })();

        @if(!empty($primaryGtagId) || $shouldLoadGtm)
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        (function() {
            var c = window.DunesConsent ? window.DunesConsent.get() : {};
            var fallbackAllow = window.DunesConsent && !window.DunesConsent.isStrict && !c.decided;
            gtag('consent', 'default', {
                'ad_storage': ((c.marketing || fallbackAllow) ? 'granted' : 'denied'),
                'ad_user_data': ((c.marketing || fallbackAllow) ? 'granted' : 'denied'),
                'ad_personalization': ((c.marketing || fallbackAllow) ? 'granted' : 'denied'),
                'analytics_storage': (c.analytics ? 'granted' : 'denied'),
                'functionality_storage': ((c.functional || fallbackAllow) ? 'granted' : 'denied'),
                'personalization_storage': ((c.functional || fallbackAllow) ? 'granted' : 'denied'),
                'security_storage': 'granted',
                'wait_for_update': 500
            });
            gtag('set', 'ads_data_redaction', true);
            gtag('set', 'url_passthrough', true);
        })();
        @if($emitStaticGtagHeadScript && !empty($primaryGtagLoader['script_url']))
        window._gtagLoaded = true;
        @endif
        @if($emitStaticGtmHeadScript && !empty($primaryGtmTag['script_url']))
        window._gtmLoaded = true;
        window.dataLayer.push({'gtm.start': new Date().getTime(), event: 'gtm.js'});
        @endif
        gtag('js', new Date());
        @foreach($googleConfigTags as $gTagCfg)
        @if($gTagCfg['tag_type'] === \App\Models\GoogleTag::TYPE_GA4)
        gtag('config', @json((string) $gTagCfg['tag_id']), {
            'send_page_view': {{ !empty($gTagCfg['send_page_view']) ? 'true' : 'false' }},
            'anonymize_ip': true
            @if($gtmServerBase !== 'https://www.googletagmanager.com')
            , 'transport_url': {!! json_encode($gtmServerBase, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
            'first_party_collection': true
            @endif
        });
        @else
        gtag('config', @json((string) $gTagCfg['tag_id']), { 'allow_enhanced_conversions': {{ !empty($gTagCfg['enhanced_conversions']) ? 'true' : 'false' }} });
        @endif
        @endforeach
        @if($shouldLoadDirectGtag && !empty($primaryGtagLoader['script_url']))
        function loadGoogleAnalytics() {
            if (window._gtagLoaded) return;
            var consentMode = @json($googleConsentMode);
            if (consentMode === 'basic' && window.DunesConsent && !window.DunesConsent.has('analytics') && !window.DunesConsent.has('marketing')) return;
            window._gtagLoaded = true;
            var s = document.createElement('script');
            s.async = true;
            s.src = {!! json_encode((string) $primaryGtagLoader['script_url'], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!};
            document.head.appendChild(s);
        }
        window.loadGoogleAnalytics = loadGoogleAnalytics;
        @endif
        function gtagSendEvent(url, eventName, params) {
            if (typeof loadGoogleAnalytics === 'function') loadGoogleAnalytics();
            var navigated = false;
            var callback = function () {
                if (!navigated && typeof url === 'string' && url) { navigated = true; window.location = url; }
            };
            setTimeout(callback, 1500);
            if (typeof eventName === 'object' && eventName !== null && !params) { params = eventName; eventName = null; }
            var eventData = Object.assign({ 'event_callback': callback, 'event_timeout': 1500 }, params || {});
            if (typeof gtag === 'function' && eventName && eventName !== 'conversion') { gtag('event', eventName, eventData); } else { callback(); }
            return false;
        }
        window.gtagSendEvent = gtagSendEvent;
        function gtagReportConversion(url) {
            if (typeof loadGoogleAnalytics === 'function') loadGoogleAnalytics();
            if (typeof url === 'string' && url) { window.location = url; }
            return false;
        }
        window.gtagReportConversion = gtagReportConversion;
        @else
        window.gtagSendEvent = function(url) { if (url) window.location = url; return false; };
        window.gtagReportConversion = window.gtagSendEvent;
        @endif

        @if($metaActive && !empty($metaPixelId))
        (function() {
            if (window.fbq) return;
            var META_PIXEL_ID = @json((string) $metaPixelId);
            var META_CONSENT_MODE = @json((string) $metaConsentMode);
            window._ddtPendingMetaEvents = window._ddtPendingMetaEvents || [];

            function isTrackingCommand(command) {
                return command === 'track' || command === 'trackCustom' || command === 'trackSingle' || command === 'trackSingleCustom';
            }

            function canSendMeta() {
                if (!window.DunesConsent) return META_CONSENT_MODE === 'default_granted';
                var st = window.DunesConsent.get ? window.DunesConsent.get() : {};
                if (META_CONSENT_MODE === 'default_granted') {
                    return !(st && st.decided && !st.marketing);
                }
                return !!window.DunesConsent.has('marketing');
            }

            function isExplicitlyDenied() {
                if (!window.DunesConsent || !window.DunesConsent.get) return false;
                var st = window.DunesConsent.get();
                return !!(st && st.decided && !st.marketing);
            }

            var pixel = window.fbq = function() {
                var args = Array.prototype.slice.call(arguments);
                if (isTrackingCommand(args[0]) && !canSendMeta()) {
                    if (!isExplicitlyDenied() && window._ddtPendingMetaEvents.length < 30) {
                        var incomingId = args[3] && args[3].eventID ? String(args[3].eventID) : '';
                        var alreadyQueued = incomingId && window._ddtPendingMetaEvents.some(function(item) {
                            return item[3] && item[3].eventID === incomingId;
                        });
                        if (!alreadyQueued) {
                            window._ddtPendingMetaEvents.push(args);
                        }
                    }
                    return;
                }
                if (pixel.callMethod) {
                    pixel.callMethod.apply(pixel, args);
                } else {
                    pixel.queue.push(args);
                }
            };
            window._fbq = window._fbq || pixel;
            pixel.push = pixel;
            pixel.loaded = true;
            pixel.version = '2.0';
            pixel.queue = [];

            var marketingGranted = canSendMeta();
            var pageViewSent = false;
            pixel('consent', marketingGranted ? 'grant' : 'revoke');
            pixel('init', META_PIXEL_ID);

            function flushPendingMetaEvents() {
                if (!canSendMeta()) return;
                if (!pageViewSent) {
                    pageViewSent = true;
                    var pvId = 'PV-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 8);
                    pixel('track', 'PageView', {}, { eventID: pvId });
                }
                if (window._ddtPendingMetaEvents.length > 0) {
                    var pending = window._ddtPendingMetaEvents.splice(0, window._ddtPendingMetaEvents.length);
                    for (var i = 0; i < pending.length; i++) {
                        pixel.apply(null, pending[i]);
                    }
                }
            }

            window._flushMetaQueue = flushPendingMetaEvents;

            window._syncMetaPixelConsent = function() {
                var granted = canSendMeta();
                if (marketingGranted !== granted) {
                    marketingGranted = granted;
                    if (!granted) {
                        window._ddtPendingMetaEvents = [];
                        if (!pixel.callMethod) {
                            pixel.queue = pixel.queue.filter(function(args) {
                                return !isTrackingCommand(args[0]) && !(args[0] === 'consent' && args[1] === 'grant');
                            });
                        }
                    }
                    pixel('consent', granted ? 'grant' : 'revoke');
                }
                if (granted) {
                    if (typeof window._loadMetaPixel === 'function') window._loadMetaPixel();
                    flushPendingMetaEvents();
                }
            };

            window._loadMetaPixel = function() {
                if (window._metaPixelLoaded) return;
                if (META_CONSENT_MODE === 'strict_block' && !canSendMeta()) return;
                window._metaPixelLoaded = true;
                var script = document.createElement('script');
                script.async = true;
                script.src = 'https://connect.facebook.net/en_US/fbevents.js';
                script.onload = function() { flushPendingMetaEvents(); };
                script.onerror = function() { window._metaPixelLoaded = false; };
                document.head.appendChild(script);
            };

            if (marketingGranted) {
                flushPendingMetaEvents();
            }
        })();
        @else
        window.fbq = window.fbq || function() {};
        @endif

        @if($clarityActive && !empty($clarityId))
        var lastClarityConsent = '';
        window._syncClarityConsent = function() {
            if (!window._clarityLoaded || typeof window.clarity !== 'function') return;
            var analytics = window.DunesConsent.has('analytics') ? 'granted' : 'denied';
            var marketing = window.DunesConsent.has('marketing') ? 'granted' : 'denied';
            var consent = analytics + ':' + marketing;
            if (consent === lastClarityConsent) return;
            lastClarityConsent = consent;
            window.clarity('consentv2', {
                analytics_Storage: analytics,
                ad_Storage: marketing
            });
        };
        window._loadClarity = function() {
            if (window._clarityLoaded) return;
            if (!window.DunesConsent.has('analytics')) return;
            window._clarityLoaded = true;
            window.clarity = window.clarity || function() {
                (window.clarity.q = window.clarity.q || []).push(arguments);
            };
            window._syncClarityConsent();
            var script = document.createElement('script');
            script.async = true;
            script.src = @json('https://www.clarity.ms/tag/' . $clarityId . '?ref=bwt', JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
            script.onerror = function() { window._clarityLoaded = false; };
            document.head.appendChild(script);
        };
        @endif

        @if($shouldLoadGtm)
        window._loadGtm = function() {
            if (window._gtmLoaded) return;
            var consentMode = @json($googleConsentMode);
            if (consentMode === 'basic' && window.DunesConsent && !window.DunesConsent.has('analytics') && !window.DunesConsent.has('marketing')) return;
            window._gtmLoaded = true;
            window.dataLayer = window.dataLayer || [];
            window.dataLayer.push({'gtm.start': new Date().getTime(), event: 'gtm.js'});
            var s = document.createElement('script');
            s.async = true;
            s.src = {!! json_encode($gtmServerBase . '/gtm.js?id=' . $gtmId, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!};
            document.head.appendChild(s);
        };
        @endif

        window.DunesTracker = (function() {
            var cfg = {
                googleActive: {{ $googleActive ? 'true' : 'false' }},
                googleConsentMode: @json($googleConsentMode),
                googleTrackingMode: @json($effectiveGoogleTrackingMode),
                googleEnhancedConversions: {{ $googleEnhancedConversions ? 'true' : 'false' }},
                ga4Id: @json($googleActive ? $ga4Id : ''),
                adsId: @json($adsId),
                gtmId: @json($shouldLoadGtm ? $gtmId : ''),
                adsLabels: {!! json_encode($adsLabelsByAction, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!},
                metaActive: {{ ($metaActive && !empty($metaPixelId)) ? 'true' : 'false' }},
                metaPixelId: @json((string) $metaPixelId),
                metaConsentMode: @json($metaConsentMode),
                metaAdvancedMatching: {{ $metaAdvancedMatching ? 'true' : 'false' }}
            };

            var lastUserData = null;

            function readCookie(name) {
                try {
                    var prefix = name + '=';
                    var parts = document.cookie.split(';');
                    for (var i = 0; i < parts.length; i++) {
                        var item = parts[i].trim();
                        if (item.indexOf(prefix) === 0) return decodeURIComponent(item.substring(prefix.length));
                    }
                } catch (e) {}
                return '';
            }

            function canSendMarketing() {
                if (!window.DunesConsent) return cfg.metaConsentMode === 'default_granted';
                var st = window.DunesConsent.get ? window.DunesConsent.get() : {};
                if (cfg.metaConsentMode === 'default_granted') {
                    return !(st && st.decided && !st.marketing);
                }
                return !!window.DunesConsent.has('marketing');
            }

            function canSendAnalytics() {
                if (!window.DunesConsent) return true;
                if (cfg.googleConsentMode === 'advanced') return true;
                return !!window.DunesConsent.has('analytics');
            }

            function captureClickIds() {
                try {
                    var sp = new URLSearchParams(window.location.search || '');
                    var stored = {};
                    try {
                        stored = JSON.parse(sessionStorage.getItem('ddt_click_ids_v1') || '{}') || {};
                    } catch (e) { stored = {}; }

                    var keys = ['fbclid', 'gclid', 'gbraid', 'wbraid', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];
                    var changed = false;
                    for (var i = 0; i < keys.length; i++) {
                        var k = keys[i];
                        var v = sp.get(k);
                        if (v && v.trim() !== '') {
                            stored[k] = v.trim();
                            changed = true;
                        }
                    }
                    if (changed) {
                        sessionStorage.setItem('ddt_click_ids_v1', JSON.stringify(stored));
                    }

                    if (stored.fbclid && canSendMarketing()) {
                        var existingFbc = readCookie('_fbc');
                        if (!existingFbc || existingFbc.indexOf(stored.fbclid) === -1) {
                            var secureFlag = window.location && window.location.protocol === 'https:' ? '; Secure' : '';
                            var fbcVal = 'fb.1.' + Date.now() + '.' + stored.fbclid;
                            document.cookie = '_fbc=' + encodeURIComponent(fbcVal) + '; path=/; max-age=7776000; SameSite=Lax' + secureFlag;
                        }
                    }
                    return stored;
                } catch (e) {
                    return {};
                }
            }

            function normalizePhone(phone) {
                var digits = String(phone || '').replace(/[^0-9+]/g, '');
                if (!digits) return '';
                if (digits.indexOf('00') === 0) digits = '+' + digits.substring(2);
                else if (digits.charAt(0) === '0' && digits.length >= 9 && digits.length <= 10) digits = '+971' + digits.substring(1);
                else if (digits.charAt(0) !== '+') digits = '+' + digits;
                return digits.length >= 8 ? digits : '';
            }

            function setUserData(user) {
                if (!user || typeof user !== 'object') return;
                var email = String(user.email || '').trim().toLowerCase();
                if (email && email.indexOf('@') === -1) email = '';
                var phone = normalizePhone(user.phone || user.phone_number || '');
                var fn = String(user.first_name || '').trim();
                var ln = String(user.last_name || '').trim();
                if (!fn && user.name) {
                    var parts = String(user.name).trim().split(/\s+/);
                    fn = parts[0] || '';
                    ln = parts.length > 1 ? parts.slice(1).join(' ') : '';
                }
                var city = String(user.city || '').trim();
                var country = String(user.country || '').trim().toUpperCase();
                if (!email && !phone && !fn) return;

                lastUserData = { email: email, phone: phone, fn: fn, ln: ln, city: city, country: country };

                if (cfg.googleEnhancedConversions && typeof window.gtag === 'function' && window.DunesConsent && window.DunesConsent.has('marketing')) {
                    var gUser = {};
                    if (email) gUser.email = email;
                    if (phone) gUser.phone_number = phone;
                    var addr = {};
                    if (fn) addr.first_name = fn;
                    if (ln) addr.last_name = ln;
                    if (city) addr.city = city;
                    if (country) addr.country = country;
                    if (Object.keys(addr).length > 0) gUser.address = addr;
                    try { window.gtag('set', 'user_data', gUser); } catch (e) {}
                }

                if (cfg.metaAdvancedMatching && cfg.metaActive && cfg.metaPixelId && typeof window.fbq === 'function' && canSendMarketing()) {
                    var mUser = {};
                    if (email) mUser.em = email;
                    if (phone) mUser.ph = phone.replace(/[^0-9]/g, '');
                    if (fn) mUser.fn = fn.toLowerCase().replace(/[^a-z0-9]/g, '');
                    if (ln) mUser.ln = ln.toLowerCase().replace(/[^a-z0-9]/g, '');
                    if (city) mUser.ct = city.toLowerCase().replace(/[^a-z0-9]/g, '');
                    if (country) mUser.country = country.toLowerCase();
                    try { window.fbq('init', cfg.metaPixelId, mUser); } catch (e) {}
                }
            }

            function generateEventId(prefix) {
                var p = String(prefix || 'EVT').replace(/[^A-Za-z0-9_-]/g, '');
                return p + '-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10);
            }

            function normalizeTourContentId(rawId) {
                var s = String(rawId || '').trim();
                if (!s) return '';
                if (/^[0-9]+$/.test(s)) return 'TOUR-' + s;
                return s;
            }

            var META_STANDARD_MAP = {
                view_item: 'ViewContent',
                add_to_cart: 'AddToCart',
                begin_checkout: 'InitiateCheckout',
                add_payment_info: 'AddPaymentInfo',
                purchase: 'Purchase',
                generate_lead: 'Lead',
                contact: 'Contact',
                sign_up: 'CompleteRegistration',
                search: 'Search'
            };

            var META_CUSTOM_MAP = {
                view_item_list: 'ViewTourCatalog',
                select_item: 'SelectTourPackage',
                apply_coupon: 'ApplyPromoCode',
                select_promotion: 'SelectPromotion',
                select_content: 'ExploreContent'
            };

            function buildMetaPayload(eventName, params) {
                var p = params || {};
                var out = {};
                if (typeof p.value !== 'undefined' && !isNaN(Number(p.value)) && Number(p.value) >= 0) {
                    out.value = Number(p.value);
                    out.currency = String(p.currency || 'AED').toUpperCase();
                }
                if (Array.isArray(p.items) && p.items.length > 0) {
                    var ids = [];
                    var contents = [];
                    var numItems = 0;
                    for (var i = 0; i < p.items.length; i++) {
                        var it = p.items[i] || {};
                        var cid = normalizeTourContentId(it.item_id || it.id || '');
                        var qty = Math.max(1, parseInt(it.quantity || 1, 10) || 1);
                        if (cid) {
                            ids.push(cid);
                            contents.push({ id: cid, quantity: qty, item_price: Number(it.price || 0) });
                        }
                        numItems += qty;
                    }
                    if (ids.length > 0) {
                        out.content_ids = ids;
                        out.contents = contents;
                        out.content_type = 'product';
                        out.num_items = numItems;
                    }
                    if (p.items[0].item_name) out.content_name = String(p.items[0].item_name);
                    if (p.items[0].item_category) out.content_category = String(p.items[0].item_category);
                }
                if (p.search_term) out.search_string = String(p.search_term);
                if (!out.content_name && (p.content_name || p.form_name || p.tour_name || p.method)) {
                    out.content_name = String(p.content_name || p.tour_name || p.form_name || p.method);
                }
                if (!out.content_category && (p.content_category || p.method || p.payment_type || p.item_list_name)) {
                    out.content_category = String(p.content_category || p.method || p.payment_type || p.item_list_name);
                }
                if (p.coupon) out.coupon = String(p.coupon);
                return out;
            }

            function track(eventName, params, options) {
                var opts = options || {};
                var p = Object.assign({}, params || {});
                var eventId = String(opts.eventId || p.event_id || generateEventId(eventName.toUpperCase().slice(0, 6)));

                if (opts.userData) {
                    setUserData(opts.userData);
                }

                // 1. Google Analytics 4 / GTM (Zero Double-Counting Router)
                if (!opts.skipGoogle && canSendAnalytics()) {
                    var isEcom = Array.isArray(p.items) || typeof p.transaction_id !== 'undefined';
                    if (cfg.googleTrackingMode === 'gtm_managed' && cfg.gtmId) {
                        window.dataLayer = window.dataLayer || [];
                        if (isEcom) {
                            window.dataLayer.push({ ecommerce: null });
                            window.dataLayer.push({ event: eventName, event_id: eventId, ecommerce: p });
                        } else {
                            window.dataLayer.push(Object.assign({ event: eventName, event_id: eventId }, p));
                        }
                    } else {
                        if (typeof window.gtag === 'function') {
                            window.gtag('event', eventName, Object.assign({ event_id: eventId }, p));
                        } else if (Array.isArray(window.dataLayer)) {
                            window.dataLayer.push(Object.assign({ event: eventName, event_id: eventId }, p));
                        }
                        if (cfg.googleTrackingMode === 'hybrid' && cfg.gtmId && Array.isArray(window.dataLayer)) {
                            window.dataLayer.push(Object.assign({ event: 'ddt_' + eventName, event_id: eventId }, p));
                        }
                    }

                    // Strict Google Ads Conversion Gate: ONLY verified WhatsApp Inquiries fire from DunesTracker.
                    if (opts.adsAction === 'whatsapp' && cfg.adsId && cfg.adsLabels && cfg.adsLabels.whatsapp && typeof window.gtag === 'function') {
                        var waConvKey = 'dunes_gads_wa_' + eventId;
                        var waAlreadySent = false;
                        try {
                            waAlreadySent = !!sessionStorage.getItem(waConvKey);
                            if (!waAlreadySent) sessionStorage.setItem(waConvKey, '1');
                        } catch (e) {}
                        if (!waAlreadySent) {
                            if (typeof window.loadGoogleAnalytics === 'function') {
                                window.loadGoogleAnalytics();
                            }
                            var adsEvtName = 'conv' + 'ersion';
                            var adsPayload = {
                                send_to: cfg.adsId + '/' + cfg.adsLabels.whatsapp,
                                transaction_id: eventId
                            };
                            if (typeof p.value !== 'undefined' && !isNaN(Number(p.value)) && Number(p.value) > 0) {
                                adsPayload.value = Number(p.value);
                                adsPayload.currency = String(p.currency || 'AED').toUpperCase();
                            }
                            window.gtag('event', adsEvtName, adsPayload);
                        }
                    }
                }

                // 2. Meta Pixel Browser Event (Standard/Custom + Deduplicated eventID + Consent Queue)
                if (!opts.skipMeta && cfg.metaActive && cfg.metaPixelId && typeof window.fbq === 'function') {
                    var stdName = opts.metaEvent || META_STANDARD_MAP[eventName];
                    var customName = !stdName ? META_CUSTOM_MAP[eventName] : null;
                    if (stdName || customName) {
                        var cmd = stdName ? 'track' : 'trackCustom';
                        var metaName = stdName || customName;
                        var metaPayload = Object.assign(buildMetaPayload(eventName, p), opts.metaParams || {});
                        window.fbq(cmd, metaName, metaPayload, { eventID: eventId });
                    }
                }

                return eventId;
            }

            captureClickIds();

            window.addEventListener('dunes:consent-updated', function() {
                captureClickIds();
                if (lastUserData) setUserData(lastUserData);
            });

            return {
                config: cfg,
                captureClickIds: captureClickIds,
                setUserData: setUserData,
                generateEventId: generateEventId,
                track: track,
                flushMetaQueue: function() {
                    if (typeof window._flushMetaQueue === 'function') window._flushMetaQueue();
                }
            };
        })();

        (function() {
            function initTags() {
                var gMode = @json($googleConsentMode);
                var hasGoogleConsent = window.DunesConsent && (window.DunesConsent.has('analytics') || window.DunesConsent.has('marketing'));
                if (gMode === 'advanced' || hasGoogleConsent) {
                    if (typeof loadGoogleAnalytics === 'function') loadGoogleAnalytics();
                    if (typeof window._loadGtm === 'function') window._loadGtm();
                }

                var mMode = @json($metaConsentMode);
                var hasMarketingConsent = window.DunesConsent && window.DunesConsent.has('marketing');
                if (mMode !== 'strict_block' || hasMarketingConsent) {
                    if (typeof window._loadMetaPixel === 'function') window._loadMetaPixel();
                }

                if (window.DunesConsent && window.DunesConsent.has('analytics')) {
                    if (typeof window._loadClarity === 'function') window._loadClarity();
                }
            }
            window.addEventListener('dunes:consent-updated', function() {
                if (typeof window._syncMetaPixelConsent === 'function') window._syncMetaPixelConsent();
                if (typeof window._syncClarityConsent === 'function') window._syncClarityConsent();
                initTags();
            });
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', function() {
                    if ('requestIdleCallback' in window) {
                        window.requestIdleCallback(initTags, { timeout: 350 });
                    } else {
                        setTimeout(initTags, 100);
                    }
                });
            } else {
                initTags();
            }
        })();
    </script>
    @if($emitStaticGtagHeadScript && !empty($primaryGtagLoader['script_url']))
    <script async src="{{ $primaryGtagLoader['script_url'] }}"></script>
    @endif
    @if($emitStaticGtmHeadScript && !empty($primaryGtmTag['script_url']))
    <script async src="{{ $primaryGtmTag['script_url'] }}"></script>
    @endif

    @if(($isRtl ?? false) || ($currentLocale ?? app()->getLocale()) === 'ar')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    @endif

    <!-- OpenGraph Metadata -->
    <meta property="og:type" content="{{ $ogType }}">
    <meta property="og:url" content="{{ $canonicalUrl ?? $canonical }}">
    <meta property="og:title" content="{{ $ogTitle ?? $pageTitle }}">
    <meta property="og:description" content="{{ $ogDesc ?? $pageDesc }}">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta property="og:site_name" content="{{ $settings['site_name'] ?? 'Dunes Discovery Tourism' }}">
    <meta property="og:locale" content="{{ $currentOgLocale }}">
    @if(isset($activeLanguages) && is_iterable($activeLanguages))
        @foreach($activeLanguages as $langItem)
            @php $altOgLocale = $ogLocaleMap[$langItem->code] ?? str_replace('-', '_', $langItem->code); @endphp
            @if($altOgLocale !== $currentOgLocale)
                <meta property="og:locale:alternate" content="{{ $altOgLocale }}">
            @endif
        @endforeach
    @endif

    <!-- Twitter Card Metadata -->
    <meta name="twitter:card" content="{{ $twitterCard ?? 'summary_large_image' }}">
    <meta name="twitter:site" content="{{ $resolvedTwitterHandle }}">
    <meta name="twitter:title" content="{{ $ogTitle ?? $pageTitle }}">
    <meta name="twitter:description" content="{{ $ogDesc ?? $pageDesc }}">
    <meta name="twitter:image" content="{{ $ogImage }}">
    @if(!empty($seoCustomSchemaJson))
    @php
        $decodedCustomSchema = json_decode((string) $seoCustomSchemaJson, true);
    @endphp
    @if(json_last_error() === JSON_ERROR_NONE && is_array($decodedCustomSchema))
    <script type="application/ld+json">{!! json_encode($decodedCustomSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    @endif
    @endif

    <meta name="geo.region" content="AE-DU">
    <meta name="geo.placename" content="Dubai">
    <meta name="geo.position" content="{{ $siteLat }};{{ $siteLng }}">
    <meta name="ICBM" content="{{ $siteLat }}, {{ $siteLng }}">
    <meta name="theme-color" content="#F69044">

    @if(!empty($gVerify))
    <meta name="google-site-verification" content="{{ $gVerify }}">
    @endif
    @if(!empty($bingVerify))
    <meta name="msvalidate.01" content="{{ $bingVerify }}">
    @endif
    @if(!empty($yandexVerify))
    <meta name="yandex-verification" content="{{ $yandexVerify }}">
    @endif
    @if(!empty($baiduVerify))
    <meta name="baidu-site-verification" content="{{ $baiduVerify }}">
    @endif

    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32x32.png') }}">
    <link rel="apple-touch-icon" sizes="192x192" href="{{ asset('images/icon-192.png') }}">
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <link rel="search" type="application/opensearchdescription+xml" title="Dunes Discovery Tourism" href="{{ asset('opensearch.xml') }}">
    <link rel="alternate" type="application/rss+xml" title="Dunes Discovery Tourism Travel Blog" href="{{ url('/feed.xml') }}">

    <!-- Prevent Alpine.js modal/drawer flashing during page hydration -->
    <style>[x-cloak] { display: none !important; }</style>

    <!-- Stylesheets: Tailwind v4 Token System & Non-blocking Vendor Icons -->
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-icons/1.11.3/font/bootstrap-icons.min.css') }}" media="print" onload="this.media='all'">
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @stack('styles')

    @include('partials.layout.schema-graph')
    @stack('schema')
</head>
<body class="flex flex-col min-h-screen bg-slate-50 text-slate-900 antialiased font-sans selection:bg-orange-500 selection:text-white" x-data="{}" :class="{ 'overflow-hidden': $store.mobileNav.open || $store.modal.active }">

    <!-- WCAG 2.2 SC 2.4.1 Skip to Main Content Link -->
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:start-4 focus:z-50 focus:px-4 focus:py-2.5 focus:bg-primary focus:text-white focus:rounded-xl focus:shadow-lg focus:font-bold">{{ __('ui.common.skip_to_content') !== 'ui.common.skip_to_content' ? __('ui.common.skip_to_content') : 'Skip to main content' }}</a>

    @include('partials.layout.header')
    @include('partials.layout.mobile-sheet')

    <!-- Main Content -->
    <main id="main" tabindex="-1">
        @yield('content')
    </main>

    <!-- Newsletter Subscription Section -->
    @include('partials.newsletter-subscription')

    @include('partials.layout.footer')

    @include('partials.booking-modal')
    @include('partials.welcome-offer-modal')
    @if(($settings['social_proof_enabled'] ?? '1') === '1')
        @include('partials.social-proof')
    @endif
    @include('partials.comparison-drawer')
    @include('partials.search-modal')
    @if(($settings['safari_matcher_enabled'] ?? '1') === '1')
        @include('partials.safari-matcher-modal')
    @endif
    @if(($settings['exit_intent_promo_active'] ?? '0') === '1')
        @include('partials.exit-intent-modal')
    @endif
    @include('partials.custom-safari-modal')
    @include('partials.whatsapp-modal')

    <!-- Global Toast Container for App.toast notifications (Elevated on mobile to prevent blocking sticky bottom bars) -->
    <div id="toastContainer" class="toast-container fixed top-[calc(var(--header-h,72px)+0.75rem)] sm:top-auto sm:bottom-5 end-4 sm:end-5 z-[9999] flex flex-col gap-2.5 max-w-sm w-[calc(100%-2rem)] sm:w-full pointer-events-none" aria-live="polite" aria-atomic="true"></div>

    <script>
        window.DunesRates = {
            'AED': 1.0,
            'USD': {{ (float) ($settings['currency_rate_usd'] ?? 0.2723) }},
            'EUR': {{ (float) ($settings['currency_rate_eur'] ?? 0.2510) }},
            'GBP': {{ (float) ($settings['currency_rate_gbp'] ?? 0.2150) }},
            'SAR': {{ (float) ($settings['currency_rate_sar'] ?? 1.0210) }},
            'INR': {{ (float) ($settings['currency_rate_inr'] ?? 22.85) }}
        };
        window.DunesConfig = {
            email_verification_required: {{ ($settings['email_verification_required'] ?? '1') === '1' ? 'true' : 'false' }},
            contact_email_otp_required: {{ ($settings['contact_email_otp_required'] ?? '1') === '1' ? 'true' : 'false' }},
            turnstile_enabled: {{ ($settings['turnstile_enabled'] ?? '0') === '1' && !empty($settings['turnstile_site_key'] ?? '') ? 'true' : 'false' }},
            turnstile_site_key: @json($settings['turnstile_site_key'] ?? ''),
            recaptcha_site_key: @json($rcSiteKey),
            recordings_enabled: {{ ($settings['session_recordings_enabled'] ?? $settings['recordings_enabled'] ?? '1') === '1' ? 'true' : 'false' }},
            heatmaps_enabled: {{ ($settings['heatmaps_enabled'] ?? '1') === '1' ? 'true' : 'false' }},
            whatsapp_prefill_message: @json($settings['whatsapp_prefill_message'] ?? ''),
            site_phone: @json($settings['site_phone'] ?? '+971 50 245 6056'),
            site_whatsapp: @json($settings['site_whatsapp'] ?? '971502456056'),
            intl_tel_css: @json(asset('assets/vendor/intl-tel-input/26.0.6/build/intlTelInput.css')),
            intl_tel_js: @json(asset('assets/vendor/intl-tel-input/26.0.6/build/intlTelInput.min.js'))
        };
    </script>

    <!-- Real-time Session Recording & Heatmap Telemetry (Self-Hosted, Consent-Gated, Idle-Deferred) -->
    <script defer src="{{ asset('assets/js/dunes-telemetry.js') }}?v={{ @filemtime(public_path('assets/js/dunes-telemetry.js')) ?: '20261202' }}"></script>
    <!-- Core Web Vitals Real-User Monitoring (RUM) Beacon -->
    <script defer src="{{ asset('assets/js/dunes-rum.js') }}?v={{ @filemtime(public_path('assets/js/dunes-rum.js')) ?: '20261202' }}"></script>

    <!-- Persistent Floating WhatsApp Action Button (Auto-lifts above mobile/tablet sticky booking bars, hides while modal/drawer open) -->
    <a href="https://wa.me/{{ preg_replace('/[^0-9]/','',$waPhone) }}?text={{ urlencode(($settings['whatsapp_prefill_message'] ?? '') !== '' ? $settings['whatsapp_prefill_message'] : 'Hi Dunes Discovery! I would like to inquire about booking a Dubai Desert Safari.') }}"
       target="_blank"
       rel="noopener"
       id="globalWhatsappFloat"
       x-show="!$store.modal.active && !$store.mobileNav.open"
       class="whatsapp-floating-btn fixed bottom-5 end-4 sm:end-5 z-40 flex items-center justify-center gap-2.5 min-w-[48px] min-h-[48px] px-3.5 py-2.5 rounded-full bg-emerald-500 hover:bg-emerald-600 text-white shadow-lg hover:shadow-xl transition-all duration-300 hover:scale-105 group cursor-pointer focus:outline-none focus:ring-2 focus:ring-emerald-400 focus:ring-offset-2"
       aria-label="Chat with Safari Concierge on WhatsApp"
       data-action="whatsapp">
        <i class="bi bi-whatsapp text-xl leading-none" aria-hidden="true"></i>
        <span class="text-xs font-bold tracking-tight hidden sm:inline-block pe-1">Chat with Us</span>
        <span class="relative flex h-2.5 w-2.5 sm:hidden">
            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-100 opacity-75"></span>
            <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-white"></span>
        </span>
    </a>

    @include('partials.cookie-banner')

    @stack('scripts')
</body>
</html>
