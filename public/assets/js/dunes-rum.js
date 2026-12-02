/**
 * Dunes Discovery Tourism - Lightweight Real-User Monitoring (RUM) Core Web Vitals Beacon
 * Captures LCP, INP (p98 interactionId-grouped), CLS, FCP, and TTFB via native PerformanceObserver APIs.
 * Fail-closed consent gating: transmits strictly when DunesConsent.has('analytics') is true.
 * Sends a single batched JSON payload on visibilitychange / pagehide to avoid beacon fan-out.
 */
(function () {
    'use strict';

    if (typeof window === 'undefined' || !('PerformanceObserver' in window) || navigator.webdriver) {
        return;
    }

    var csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    var pagePath = window.location.pathname || '/';
    var routeName = document.querySelector('meta[name="route-name"]')?.getAttribute('content') || null;
    var locale = document.documentElement.lang || 'en';
    var deviceType = window.innerWidth < 768 ? 'mobile' : (window.innerWidth < 1024 ? 'tablet' : 'desktop');
    var conn = navigator.connection && navigator.connection.effectiveType ? navigator.connection.effectiveType : null;
    var metrics = {};
    var interactionDurations = {};
    var flushed = false;

    function canReport() {
        // Fail-closed: never send RUM telemetry unless DunesConsent explicitly authorizes analytics
        if (window.DunesConsent && typeof window.DunesConsent.has === 'function') {
            return !!window.DunesConsent.has('analytics');
        }
        return false;
    }

    // TTFB & FCP
    try {
        var navEntries = performance.getEntriesByType && performance.getEntriesByType('navigation');
        if (navEntries && navEntries[0] && navEntries[0].responseStart > 0) {
            metrics.TTFB = navEntries[0].responseStart;
        }
        new PerformanceObserver(function (list) {
            list.getEntries().forEach(function (entry) {
                if (entry.name === 'first-contentful-paint') {
                    metrics.FCP = entry.startTime;
                }
            });
        }).observe({ type: 'paint', buffered: true });
    } catch (e) {}

    // LCP
    try {
        new PerformanceObserver(function (list) {
            var entries = list.getEntries();
            if (entries.length) {
                metrics.LCP = entries[entries.length - 1].startTime;
            }
        }).observe({ type: 'largest-contentful-paint', buffered: true });
    } catch (e) {}

    // CLS (Standard Web Vitals max session window: <= 1s gap, <= 5s total duration)
    try {
        var maxClsValue = 0;
        var sessionValue = 0;
        var sessionEntries = [];
        new PerformanceObserver(function (list) {
            list.getEntries().forEach(function (entry) {
                if (entry.hadRecentInput) {
                    return;
                }
                var firstEntry = sessionEntries[0];
                var lastEntry = sessionEntries[sessionEntries.length - 1];
                if (
                    sessionValue > 0
                    && lastEntry
                    && firstEntry
                    && (entry.startTime - lastEntry.startTime < 1000)
                    && (entry.startTime - firstEntry.startTime < 5000)
                ) {
                    sessionValue += entry.value;
                    sessionEntries.push(entry);
                } else {
                    sessionValue = entry.value;
                    sessionEntries = [entry];
                }
                if (sessionValue > maxClsValue) {
                    maxClsValue = sessionValue;
                    metrics.CLS = maxClsValue;
                }
            });
        }).observe({ type: 'layout-shift', buffered: true });
    } catch (e) {}

    // INP (Web Vitals spec: group by interactionId, take max per interaction, report p98 worst)
    try {
        new PerformanceObserver(function (list) {
            list.getEntries().forEach(function (entry) {
                var id = entry.interactionId;
                if (!id) return;
                if (!interactionDurations[id] || entry.duration > interactionDurations[id]) {
                    interactionDurations[id] = entry.duration;
                }
            });
        }).observe({ type: 'event', durationThreshold: 16, buffered: true });
    } catch (e) {}

    function computeP98Inp() {
        var vals = Object.keys(interactionDurations).map(function (k) { return interactionDurations[k]; });
        if (!vals.length) return null;
        vals.sort(function (a, b) { return b - a; });
        var idx = Math.min(vals.length - 1, Math.floor(vals.length / 50));
        return vals[idx];
    }

    function flushAll() {
        if (flushed || !canReport()) {
            return;
        }
        var inpVal = computeP98Inp();
        if (typeof inpVal === 'number' && isFinite(inpVal) && inpVal >= 0) {
            metrics.INP = inpVal;
        }

        var batch = [];
        Object.keys(metrics).forEach(function (name) {
            var val = metrics[name];
            if (typeof val === 'number' && isFinite(val) && val >= 0) {
                batch.push({
                    metric_name: name,
                    metric_value: name === 'CLS' ? Number(val.toFixed(3)) : Math.round(val)
                });
            }
        });

        if (!batch.length) {
            return;
        }
        flushed = true;

        var navEntry = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
        var payload = JSON.stringify({
            page_path: pagePath,
            route_name: routeName,
            locale: locale,
            device_type: deviceType,
            source: 'field',
            navigation_type: navEntry ? navEntry.type : 'navigate',
            connection_type: conn,
            metrics: batch
        });

        try {
            if (navigator.sendBeacon) {
                var blob = new Blob([payload], { type: 'application/json' });
                if (navigator.sendBeacon('/api/v1/rum/vitals', blob)) {
                    return;
                }
            }
            fetch('/api/v1/rum/vitals', {
                method: 'POST',
                keepalive: true,
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: payload
            }).catch(function () {});
        } catch (e) {}
    }

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') {
            flushAll();
        }
    });
    window.addEventListener('pagehide', flushAll);
})();
