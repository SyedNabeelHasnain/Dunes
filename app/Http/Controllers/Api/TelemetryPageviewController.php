<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\IpSecurityService;
use App\Services\VisitorTrackerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class TelemetryPageviewController extends Controller
{
    /**
     * Record a lightweight asynchronous pageview beacon for LiteSpeed edge-cached guest pages.
     * Deduplicated per IP+path within a 5-second window so origin misses and beacons never double-count.
     */
    public function store(Request $request, VisitorTrackerService $tracker): JsonResponse
    {
        if ($request->attributes->get('is_analytics_ignored') === true) {
            return response()->json(['status' => 'ignored'], 200);
        }

        $ua = strtolower((string) $request->userAgent());
        foreach (['bot', 'crawler', 'spider', 'slurp', 'curl', 'wget', 'lighthouse', 'pagespeed', 'headlesschrome', 'inspect', 'uptime', 'pingdom'] as $botPat) {
            if ($ua !== '' && str_contains($ua, $botPat)) {
                return response()->json(['status' => 'skipped_bot'], 200);
            }
        }

        $ipInfo = $tracker->resolveClientIp();
        $clientIp = (string) ($ipInfo['client_ip'] ?? $request->ip() ?? '');
        if ($clientIp !== '' && app(IpSecurityService::class)->isIpIgnoredFromAnalytics($clientIp)) {
            return response()->json(['status' => 'ignored_ip'], 200);
        }

        $rawPath = trim((string) $request->input('path', '/'));
        $path = '/'.ltrim(preg_replace('/[\r\n]+/', '', $rawPath), '/');
        $path = mb_substr($path, 0, 255);

        if (preg_match('#^/(admin|api|assets|build|storage|images|uploads|security|driver|login|register|logout)#i', $path)) {
            return response()->json(['status' => 'skipped_path'], 200);
        }

        // Deduplicate within 5 seconds against origin-rendered TrackVisitor logs
        $dedupeKey = 'pv_dedupe_'.md5($clientIp.'|'.$path);
        if (Cache::has($dedupeKey)) {
            return response()->json(['status' => 'deduped'], 200);
        }
        Cache::put($dedupeKey, 1, 5);

        try {
            $submitData = [
                'utm_source' => $request->input('utm_source'),
                'utm_medium' => $request->input('utm_medium'),
                'utm_campaign' => $request->input('utm_campaign'),
                'utm_term' => $request->input('utm_term'),
                'utm_content' => $request->input('utm_content'),
                'traffic_channel' => $request->input('traffic_channel'),
            ];
            $ctx = $tracker->collectRequestContext('navigation', array_filter($submitData, fn ($v) => $v !== null && $v !== ''));
            $ctx['request_method'] = 'GET';
            $ctx['request_uri'] = ltrim($path, '/') ?: '/';
            $ctx['query_string'] = mb_substr(ltrim((string) $request->input('query', ''), '?'), 0, 500);
            $ref = trim((string) $request->input('referrer', ''));
            if ($ref !== '') {
                $ctx['referrer_url'] = mb_substr($ref, 0, 500);
                $ctx['initial_referrer'] = $ctx['referrer_url'];
            }

            $tracker->logRequest('page_view', 0, 'navigation', $ctx);
        } catch (\Throwable) {
            return response()->json(['status' => 'error'], 200);
        }

        return response()->json(['status' => 'ok'], 200, [
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
