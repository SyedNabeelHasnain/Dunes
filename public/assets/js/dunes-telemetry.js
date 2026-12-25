/**
 * Dunes Discovery Tourism — Real-time Session Recording & Behavioral Telemetry Engine
 * Powered by rrweb-record & HTML5 Canvas Heatmaps (Self-Hosted, MIT License)
 * Human-only verification, automated bot exclusion, full unmasked DOM & input capture, gzip transport.
 */
(function () {
    'use strict';

    // 1. Bot & Headless Crawler Guard
    if (navigator.webdriver || window.__nightmare || window._phantom || window.callPhantom) {
        return;
    }

    // Don't record inside admin CMS, customer/driver portals, or authentication routes (including localized prefixes)
    const pathLower = (window.location.pathname || '').toLowerCase();
    const cleanPath = pathLower.replace(/^\/(en|ar|ru|es|it)(?=\/|$)/, '') || '/';
    if (
        pathLower.startsWith('/admin') ||
        pathLower === '/login' ||
        cleanPath.startsWith('/admin') ||
        cleanPath === '/login' ||
        cleanPath.startsWith('/login/') ||
        cleanPath === '/register' ||
        cleanPath === '/forgot-password' ||
        cleanPath.startsWith('/reset-password') ||
        cleanPath === '/confirm-password' ||
        cleanPath === '/password' ||
        cleanPath.startsWith('/password/') ||
        cleanPath.startsWith('/verify-email') ||
        cleanPath === '/two-factor-challenge' ||
        cleanPath === '/profile' ||
        cleanPath.startsWith('/profile/') ||
        cleanPath === '/driver' ||
        cleanPath.startsWith('/driver/') ||
        cleanPath.startsWith('/security/blocked')
    ) {
        return;
    }

    // Check if visitor has testing IP exclusion cookie
    if (document.cookie.indexOf('dunes_ip_ignored=1') !== -1) {
        return;
    }

    let sessionId = null;
    function startTelemetrySession() {
        if (sessionId || !hasAnalyticsConsent()) return;

        const newSessionId = 'dunes_' + Date.now() + '_' + Math.random().toString(36).substring(2, 10);
        try {
            sessionId = sessionStorage.getItem('dunes_telemetry_sid') || newSessionId;
            sessionStorage.setItem('dunes_telemetry_sid', sessionId);
        } catch (e) {
            sessionId = newSessionId;
        }
        trackVisitedPage();
    }

    // 3. State Management
    let eventBuffer = [];
    let isRecordingActive = false;
    let isLoadingRecorder = false;
    let initialSnapshotFlushed = false;
    let stopRecordingFn = null;
    let flushTimer = null;
    let maxScrollPercent = 0;
    let lastFlushedScrollPercent = 0;
    let lastClickTime = 0;

    function isRecordingEnabled() {
        return !window.DunesConfig || window.DunesConfig.recordings_enabled !== false;
    }

    function isHeatmapEnabled() {
        return !window.DunesConfig || window.DunesConfig.heatmaps_enabled !== false;
    }

    const BATCH_INTERVAL_MS = 6000;
    const MAX_BUFFER_SIZE = 40;
    const MAX_RETRY_BUFFER = 250;
    const BEACON_SAFE_LIMIT_BYTES = 48000; // Strictly under Chromium/Safari 64 KB sendBeacon/keepalive cap
    const ENDPOINT_RECORDING = '/api/telemetry/recordings/batch';
    const ENDPOINT_HEATMAP_CLICK = '/api/telemetry/heatmaps/click';
    const ENDPOINT_HEATMAP_SCROLL = '/api/telemetry/heatmaps/scroll';
    const ENDPOINT_PAGEVIEW = '/api/v1/telemetry/pageview';

    // Cached document dimensions to eliminate forced reflows during click/scroll handlers
    let cachedDocW = window.innerWidth || 1024;
    let cachedDocH = window.innerHeight || 768;
    let scrollRafPending = false;

    function refreshDocMetrics() {
        cachedDocW = Math.max(document.documentElement.scrollWidth || 0, window.innerWidth || 0);
        cachedDocH = Math.max(document.documentElement.scrollHeight || 0, window.innerHeight || 0);
    }

    if (typeof ResizeObserver !== 'undefined') {
        try {
            new ResizeObserver(function () {
                refreshDocMetrics();
            }).observe(document.documentElement);
        } catch (e) {}
    }
    window.addEventListener('load', refreshDocMetrics, { once: true, passive: true });
    window.addEventListener('resize', refreshDocMetrics, { passive: true });

    // Lightweight async pageview beacon — strictly gated on analytics consent
    function sendPageviewBeaconOnce() {
        try {
            if (window._dunesPvSent || !hasAnalyticsConsent()) return;
            window._dunesPvSent = true;
            const attr = getSessionAttribution() || {};
            const payload = JSON.stringify({
                path: window.location.pathname || '/',
                query: window.location.search || '',
                referrer: document.referrer || '',
                utm_source: attr.utm_source || '',
                utm_medium: attr.utm_medium || '',
                utm_campaign: attr.utm_campaign || '',
                traffic_channel: attr.traffic_channel || ''
            });
            if (navigator.sendBeacon) {
                const blob = new Blob([payload], { type: 'application/json' });
                if (navigator.sendBeacon(ENDPOINT_PAGEVIEW, blob)) return;
            }
            fetch(ENDPOINT_PAGEVIEW, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: payload,
                keepalive: true
            }).catch(function () {});
        } catch (e) {}
    }
    if ('requestIdleCallback' in window) {
        window.requestIdleCallback(sendPageviewBeaconOnce, { timeout: 4000 });
    } else {
        window.addEventListener('load', function () { setTimeout(sendPageviewBeaconOnce, 800); }, { once: true });
    }

    function getSessionAttribution() {
        if (!hasAnalyticsConsent()) return {};
        try {
            const rawAttr = sessionStorage.getItem('dunes_attribution') || sessionStorage.getItem('dunes_telemetry_attr');
            if (rawAttr) {
                const parsed = JSON.parse(rawAttr);
                if (parsed && typeof parsed === 'object') {
                    return parsed;
                }
            }
        } catch (e) {}

        try {
            const sp = new URLSearchParams(window.location.search || '');
            let rawRef = document.referrer ? String(document.referrer).trim() : '';
            if (rawRef) {
                try {
                    const refHost = new URL(rawRef).hostname.replace(/^www\./, '');
                    const curHost = window.location.hostname.replace(/^www\./, '');
                    if (refHost === curHost) {
                        rawRef = '';
                    }
                } catch (err) {}
            }

            const attr = {
                traffic_channel: null,
                utm_source: sp.get('utm_source') || null,
                utm_medium: sp.get('utm_medium') || null,
                utm_campaign: sp.get('utm_campaign') || null,
                gclid: sp.get('gclid') || sp.get('gbraid') || sp.get('wbraid') || null,
                fbclid: sp.get('fbclid') || null,
                gad_source: sp.get('gad_source') || null,
                ttclid: sp.get('ttclid') || null,
                msclkid: sp.get('msclkid') || null,
                referrer_url: rawRef || null,
                landing_url: window.location.pathname + window.location.search
            };
            sessionStorage.setItem('dunes_telemetry_attr', JSON.stringify(attr));
            return attr;
        } catch (e) {
            return {};
        }
    }

    function trackVisitedPage() {
        try {
            const p = window.location.pathname || '/';
            let pages = JSON.parse(sessionStorage.getItem('dunes_telemetry_pages') || '[]');
            if (!Array.isArray(pages)) pages = [];
            if (pages.indexOf(p) === -1) {
                pages.push(p);
                sessionStorage.setItem('dunes_telemetry_pages', JSON.stringify(pages.slice(0, 50)));
            }
            return pages.length;
        } catch (e) {
            return 1;
        }
    }

    function getSessionClicksCount() {
        try {
            return parseInt(sessionStorage.getItem('dunes_telemetry_clicks') || '0', 10) || 0;
        } catch (e) {
            return 0;
        }
    }

    function incrementSessionClicksCount() {
        const next = getSessionClicksCount() + 1;
        try {
            sessionStorage.setItem('dunes_telemetry_clicks', String(next));
        } catch (e) {}
        return next;
    }

    function buildSessionMeta(isFinal) {
        const attr = getSessionAttribution() || {};
        return {
            session_id: sessionId,
            current_page: window.location.pathname,
            landing_url: attr.landing_page || attr.landing_url || (window.location.pathname + window.location.search),
            traffic_channel: attr.traffic_channel || null,
            utm_source: attr.utm_source || null,
            utm_medium: attr.utm_medium || null,
            utm_campaign: attr.utm_campaign || null,
            referrer_url: attr.initial_referrer && attr.initial_referrer !== 'Direct / None'
                ? attr.initial_referrer
                : (attr.referrer_url || null),
            gclid: attr.gclid || null,
            fbclid: attr.fbclid || null,
            gad_source: attr.gad_source || null,
            ttclid: attr.ttclid || null,
            msclkid: attr.msclkid || null,
            max_scroll_percent: maxScrollPercent || 0,
            clicks_count: getSessionClicksCount(),
            pages_count: trackVisitedPage(),
            is_final: !!isFinal,
            is_webdriver: !!navigator.webdriver,
            device_type: getDeviceType()
        };
    }

    startTelemetrySession();

    function getDeviceType() {
        const w = window.innerWidth;
        if (w < 768) return 'mobile';
        if (w < 1024) return 'tablet';
        return 'desktop';
    }

    function hasAnalyticsConsent() {
        if (window.DunesConsent && typeof window.DunesConsent.has === 'function') {
            return window.DunesConsent.has('analytics');
        }
        return false;
    }

    async function gzipJsonBase64(jsonString) {
        if (typeof CompressionStream === 'undefined' || typeof TextEncoder === 'undefined') {
            return null;
        }
        try {
            const bytes = new TextEncoder().encode(jsonString);
            const stream = new Blob([bytes]).stream().pipeThrough(new CompressionStream('gzip'));
            const buffer = await new Response(stream).arrayBuffer();
            const u8 = new Uint8Array(buffer);
            let binary = '';
            const chunkSize = 0x8000;
            for (let i = 0; i < u8.length; i += chunkSize) {
                binary += String.fromCharCode.apply(null, u8.subarray(i, i + chunkSize));
            }
            return btoa(binary);
        } catch (e) {
            return null;
        }
    }

    // Helper: Small telemetry payloads (heatmaps clicks/scrolls)
    function transmitTelemetry(url, payload, useBeacon) {
        if (!hasAnalyticsConsent()) {
            return;
        }
        const body = JSON.stringify(payload);
        if (useBeacon && navigator.sendBeacon && body.length <= BEACON_SAFE_LIMIT_BYTES) {
            try {
                const blob = new Blob([body], { type: 'application/json' });
                if (navigator.sendBeacon(url, blob)) {
                    return;
                }
            } catch (err) {}
        }

        try {
            fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: body,
                keepalive: !!(useBeacon && body.length <= BEACON_SAFE_LIMIT_BYTES)
            }).catch(function () {});
        } catch (e) {}
    }

    // Dispatch a batch of events chunked safely when called during unload
    function sendBeaconChunked(eventsToSend, isFinal) {
        const chunks = [];
        let current = [];

        for (let i = 0; i < eventsToSend.length; i++) {
            const evt = eventsToSend[i];
            current.push(evt);
            const estSize = JSON.stringify(current).length;
            if (estSize >= BEACON_SAFE_LIMIT_BYTES && current.length > 1) {
                current.pop();
                chunks.push(current);
                current = [evt];
            }
        }
        if (current.length > 0) {
            chunks.push(current);
        }

        for (let c = 0; c < chunks.length; c++) {
            const chunkIsFinal = isFinal && (c === chunks.length - 1);
            const payload = Object.assign(buildSessionMeta(chunkIsFinal), {
                events: chunks[c]
            });
            const body = JSON.stringify(payload);

            // sendBeacon / keepalive ONLY if strictly below 64 KB browser limit
            if (body.length <= BEACON_SAFE_LIMIT_BYTES && navigator.sendBeacon) {
                try {
                    const blob = new Blob([body], { type: 'application/json' });
                    if (navigator.sendBeacon(ENDPOINT_RECORDING, blob)) {
                        continue;
                    }
                } catch (err) {}
            }

            try {
                fetch(ENDPOINT_RECORDING, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: body,
                    keepalive: body.length <= BEACON_SAFE_LIMIT_BYTES
                }).catch(function () {});
            } catch (e) {}
        }
    }

    // Flush recording buffer safely (never drop >64KB snapshots via keepalive)
    async function flushBuffer(isFinal) {
        if (!hasAnalyticsConsent() || eventBuffer.length === 0) {
            return;
        }

        const eventsToSend = eventBuffer.slice();
        eventBuffer = [];

        if (isFinal) {
            sendBeaconChunked(eventsToSend, true);
            return;
        }

        const baseMeta = buildSessionMeta(false);

        try {
            const rawEventsJson = JSON.stringify(eventsToSend);
            let requestBody = null;

            // Gzip-compress snapshots/batches > 1.5 KB to cut mobile bandwidth & server upload by ~15x
            if (rawEventsJson.length > 1500) {
                const b64 = await gzipJsonBase64(rawEventsJson);
                if (b64) {
                    requestBody = JSON.stringify(Object.assign({}, baseMeta, {
                        events_gz_b64: b64
                    }));
                }
            }

            if (!requestBody) {
                requestBody = JSON.stringify(Object.assign({}, baseMeta, {
                    events: eventsToSend
                }));
            }

            if (sessionId !== baseMeta.session_id || !hasAnalyticsConsent()) return;

            const res = await fetch(ENDPOINT_RECORDING, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: requestBody
            });

            if (!res.ok) {
                throw new Error('HTTP ' + res.status);
            }
        } catch (err) {
            // Re-queue failed events concisely so momentary blips don't erase initial FullSnapshot
            if (sessionId === baseMeta.session_id && hasAnalyticsConsent() && eventBuffer.length + eventsToSend.length <= MAX_RETRY_BUFFER) {
                eventBuffer = eventsToSend.concat(eventBuffer);
            }
        }
    }

    // Heatmap: Track Click (Zero forced layout reflow on click; deferred serialization for optimal INP)
    function handleHeatmapClick(e) {
        if (!sessionId || !hasAnalyticsConsent()) return;
        const now = Date.now();
        if (now - lastClickTime < 300) return;
        lastClickTime = now;
        incrementSessionClicksCount();

        const pageX = e.pageX;
        const pageY = e.pageY;
        const target = e.target;
        const targetTag = target ? (target.tagName || '').toUpperCase() : '';
        const targetText = target ? (target.textContent || target.value || target.getAttribute('aria-label') || '').replace(/\s+/g, ' ').slice(0, 60).trim() : '';
        const clickSessionId = sessionId;

        setTimeout(function () {
            if (sessionId !== clickSessionId) return;
            const docW = cachedDocW || window.innerWidth;
            const docH = cachedDocH || window.innerHeight;
            const xRatio = docW > 0 ? Number((pageX / docW).toFixed(4)) : 0;
            const yRatio = docH > 0 ? Number((pageY / docH).toFixed(4)) : 0;

            transmitTelemetry(ENDPOINT_HEATMAP_CLICK, {
                session_id: sessionId,
                page_path: window.location.pathname,
                device_type: getDeviceType(),
                x_ratio: xRatio,
                y_ratio: yRatio,
                click_x: Math.round(pageX),
                click_y: Math.round(pageY),
                viewport_width: window.innerWidth,
                viewport_height: window.innerHeight,
                target_tag: targetTag,
                target_text: targetText
            }, false);
        }, 0);
    }

    // Heatmap: Track Scroll (rAF-throttled using cached docHeight)
    function updateMaxScroll() {
        if (!sessionId || !hasAnalyticsConsent()) return;
        const docH = cachedDocH || window.innerHeight;
        const currentScrollBottom = window.scrollY + window.innerHeight;
        const currentPercent = docH > 0 ? Math.min(100, Math.round((currentScrollBottom / docH) * 100)) : 100;
        if (currentPercent > maxScrollPercent) {
            maxScrollPercent = currentPercent;
        }
    }

    function scheduleScrollUpdate() {
        if (scrollRafPending || !sessionId || !hasAnalyticsConsent()) return;
        scrollRafPending = true;
        requestAnimationFrame(function () {
            scrollRafPending = false;
            updateMaxScroll();
        });
    }

    function flushScrollDepth() {
        if (!isHeatmapEnabled() || maxScrollPercent <= 0 || maxScrollPercent <= lastFlushedScrollPercent) return;
        lastFlushedScrollPercent = maxScrollPercent;

        transmitTelemetry(ENDPOINT_HEATMAP_SCROLL, {
            session_id: sessionId,
            page_path: window.location.pathname,
            device_type: getDeviceType(),
            max_scroll_percent: maxScrollPercent,
            viewport_height: window.innerHeight,
            page_height: cachedDocH || window.innerHeight
        }, true);
    }

    // 4. Initialize rrweb recorder once vendor script loads
    function startRrwebRecording() {
        if (!sessionId || isRecordingActive || !isRecordingEnabled() || !hasAnalyticsConsent()) return;

        const recordFn = window.rrwebRecord || (window.rrweb && window.rrweb.record);
        if (typeof recordFn !== 'function') return;

        const recordingSessionId = sessionId;
        try {
            stopRecordingFn = recordFn({
                emit: function (event) {
                    if (sessionId !== recordingSessionId || !hasAnalyticsConsent()) return;
                    eventBuffer.push(event);

                    // Flush initial FullSnapshot + Meta during idle after paint so first interaction INP stays fast
                    if (event.type === 2 && !initialSnapshotFlushed) {
                        initialSnapshotFlushed = true;
                        const scheduleInitialFlush = function () {
                            if (sessionId === recordingSessionId) flushBuffer(false);
                        };
                        if ('requestIdleCallback' in window) {
                            window.requestIdleCallback(scheduleInitialFlush, { timeout: 2000 });
                        } else {
                            setTimeout(scheduleInitialFlush, 1000);
                        }
                    } else if (eventBuffer.length >= MAX_BUFFER_SIZE) {
                        flushBuffer(false);
                    }
                },
                sampling: {
                    mousemove: true,
                    mouseInteraction: true,
                    scroll: 150,
                    input: 'all'
                },
                slimDOMOptions: 'all',
                inlineStylesheet: true,
                maskAllInputs: false,
                maskInputOptions: {
                    password: true,
                    color: false,
                    date: false,
                    'datetime-local': false,
                    email: false,
                    month: false,
                    number: false,
                    range: false,
                    search: false,
                    tel: false,
                    text: false,
                    time: false,
                    url: false,
                    week: false,
                    textarea: false,
                    select: false
                },
                blockClass: '__dunes_no_block__',
                ignoreClass: '__dunes_no_ignore__',
                maskTextClass: '__dunes_no_mask__',
                maskTextSelector: null,
                inlineImages: false,
                collectFonts: false,
                recordCanvas: false
            });

            isRecordingActive = true;

            if (!flushTimer) {
                flushTimer = setInterval(function () {
                    flushBuffer(false);
                }, BATCH_INTERVAL_MS);
            }
        } catch (err) {
            // Non-blocking telemetry protection
        }
    }

    function ensureRecorderLoadedAndStart() {
        if (isRecordingActive || !isRecordingEnabled() || !hasAnalyticsConsent()) {
            return;
        }

        if (window.rrwebRecord || (window.rrweb && window.rrweb.record)) {
            startRrwebRecording();
            return;
        }

        if (isLoadingRecorder) {
            return;
        }
        isLoadingRecorder = true;

        const script = document.createElement('script');
        script.src = '/assets/vendor/rrweb/rrweb-record.min.js';
        script.async = true;
        script.onload = function () {
            isLoadingRecorder = false;
            if ('requestIdleCallback' in window) {
                window.requestIdleCallback(startRrwebRecording, { timeout: 3000 });
            } else {
                setTimeout(startRrwebRecording, 200);
            }
        };
        script.onerror = function () {
            isLoadingRecorder = false;
        };
        document.head.appendChild(script);
    }

    // 5. Bootstrap upon genuine Human interaction + Analytics Consent (Deferred off interaction frame for zero INP impact)
    function onFirstHumanInteraction() {
        if (!hasAnalyticsConsent()) {
            return;
        }
        ['pointerdown', 'mousemove', 'keydown', 'scroll', 'touchstart'].forEach(function (ev) {
            window.removeEventListener(ev, onFirstHumanInteraction, { passive: true });
        });

        scheduleScrollUpdate();
        const startDeferred = function () {
            refreshDocMetrics();
            ensureRecorderLoadedAndStart();
        };
        if ('requestIdleCallback' in window) {
            window.requestIdleCallback(startDeferred, { timeout: 3500 });
        } else {
            setTimeout(startDeferred, 1500);
        }
    }

    window.addEventListener('dunes:consent-updated', function () {
        if (hasAnalyticsConsent()) {
            startTelemetrySession();
            sendPageviewBeaconOnce();
            onFirstHumanInteraction();
            return;
        }

        sessionId = null;
        try { stopRecordingFn?.(); } catch (err) {}
        stopRecordingFn = null;
        clearInterval(flushTimer);
        flushTimer = null;
        eventBuffer = [];
        isRecordingActive = false;
        initialSnapshotFlushed = false;
        maxScrollPercent = 0;
        lastFlushedScrollPercent = 0;
        lastClickTime = 0;

        try {
            sessionStorage.removeItem('dunes_telemetry_sid');
            sessionStorage.removeItem('dunes_telemetry_attr');
            sessionStorage.removeItem('dunes_telemetry_pages');
            sessionStorage.removeItem('dunes_telemetry_clicks');
        } catch (err) {}
    });

    ['pointerdown', 'mousemove', 'keydown', 'scroll', 'touchstart'].forEach(function (ev) {
        window.addEventListener(ev, onFirstHumanInteraction, { once: true, passive: true });
    });

    if (isHeatmapEnabled()) {
        window.addEventListener('click', handleHeatmapClick, { passive: true });
        window.addEventListener('scroll', scheduleScrollUpdate, { passive: true });
    }

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') {
            flushBuffer(false);
            flushScrollDepth();
        }
    });

    window.addEventListener('pagehide', function (e) {
        flushBuffer(!e || !e.persisted);
        flushScrollDepth();
    });
})();
