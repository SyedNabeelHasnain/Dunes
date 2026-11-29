<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\HeatmapService;
use App\Services\IpSecurityService;
use App\Services\SessionRecordingService;
use App\Services\VisitorTrackerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessionTelemetryController extends Controller
{
    protected SessionRecordingService $recordingService;
    protected HeatmapService $heatmapService;
    protected VisitorTrackerService $tracker;
    protected IpSecurityService $ipSecurity;

    public function __construct(
        SessionRecordingService $recordingService,
        HeatmapService $heatmapService,
        VisitorTrackerService $tracker,
        IpSecurityService $ipSecurity
    ) {
        $this->recordingService = $recordingService;
        $this->heatmapService = $heatmapService;
        $this->tracker = $tracker;
        $this->ipSecurity = $ipSecurity;
    }

    /**
     * Ingest batch of rrweb session recording events.
     */
    public function ingestRecordingBatch(Request $request): JsonResponse
    {
        try {
            if (! $this->recordingService->isEnabled()) {
                return response()->json(['skipped' => 'recordings_disabled'], 200);
            }

            // Parse raw request body once so beacons (text/plain or application/json) hydrate all fields cleanly
            $rawContent = $request->getContent();
            $parsedBody = is_string($rawContent) && $rawContent !== '' ? json_decode($rawContent, true) : null;
            $bodyData = is_array($parsedBody) ? $parsedBody : [];

            $clientIp = $request->ip() ?: '0.0.0.0';

            // Strict Exclusion: Firewall and Ignored IPs (always use server-trusted request IP)
            if ($this->ipSecurity->isIpBlocked($clientIp) || $this->ipSecurity->isIpIgnoredFromAnalytics($clientIp)) {
                return response()->json(['skipped' => 'ip_excluded'], 200);
            }

            // Strict Exclusion: Bot Detection
            $uaData = $this->tracker->parseUserAgent();
            $isWebdriver = $request->boolean('is_webdriver') || ! empty($bodyData['is_webdriver']);
            $isBot = ($this->tracker->classifyBot($uaData) === 'Likely Bot') || $isWebdriver;
            if ($isBot) {
                return response()->json(['skipped' => 'bot_excluded'], 200);
            }

            // Decode incoming events payload (bounded gzip+base64 to prevent zip-bomb DoS)
            $events = [];
            $gzB64 = $request->input('events_gz_b64', $bodyData['events_gz_b64'] ?? null);
            if (is_string($gzB64) && $gzB64 !== '' && strlen($gzB64) <= 2097152) {
                $compressed = base64_decode($gzB64, true);
                if ($compressed !== false && strlen($compressed) <= 1572864) {
                    $inflated = @gzdecode($compressed, 8388608);
                    if ($inflated !== false) {
                        $decodedGz = json_decode($inflated, true);
                        if (is_array($decodedGz)) {
                            $events = $decodedGz;
                        }
                    }
                }
            }

            if (empty($events)) {
                $rawEvents = $request->input('events', $bodyData['events'] ?? null);
                if (is_string($rawEvents) && strlen($rawEvents) <= 4194304) {
                    $events = json_decode($rawEvents, true) ?: [];
                } elseif (is_array($rawEvents)) {
                    $events = $rawEvents;
                }
            }

            $events = array_slice(array_values(array_filter(
                is_array($events) ? $events : [],
                static fn ($evt) => is_array($evt) && isset($evt['type'], $evt['timestamp'])
            )), 0, 1000);

            if (empty($events)) {
                return response()->json(['error' => 'empty_events'], 422);
            }

            $rawSessionId = (string) ($request->input('session_id')
                ?: ($bodyData['session_id'] ?? '')
                ?: ($request->cookie('dunes_session') ?: session()->getId()));
            $sessionId = substr((string) preg_replace('/[^a-zA-Z0-9_\-]/', '', $rawSessionId), 0, 100);
            $geo = $this->tracker->ipLookup($clientIp);

            $currentPage = $request->input('current_page', $bodyData['current_page'] ?? $request->header('referer'));
            $isFinal = $request->boolean('is_final') || ! empty($bodyData['is_final']);

            $pickStr = static function (string $key, int $max = 500) use ($request, $bodyData): ?string {
                $val = $request->input($key, $bodyData[$key] ?? null);

                return is_string($val) && trim($val) !== '' ? mb_substr(trim($val), 0, $max) : null;
            };

            $meta = [
                'client_ip' => $clientIp,
                'country' => $geo['country'] ?? null,
                'city' => $geo['city'] ?? null,
                'device_type' => $uaData['device_type'] ?? ($bodyData['device_type'] ?? 'desktop'),
                'browser_name' => $uaData['browser_name'] ?? null,
                'os_name' => $uaData['os_name'] ?? null,
                'current_page' => is_string($currentPage) ? mb_substr($currentPage, 0, 500) : null,
                'landing_url' => $pickStr('landing_url', 500),
                'traffic_channel' => $pickStr('traffic_channel', 120),
                'utm_source' => $pickStr('utm_source', 100),
                'utm_medium' => $pickStr('utm_medium', 100),
                'utm_campaign' => $pickStr('utm_campaign', 150),
                'referrer_url' => $pickStr('referrer_url', 500),
                'gclid' => $pickStr('gclid', 150),
                'fbclid' => $pickStr('fbclid', 150),
                'gad_source' => $pickStr('gad_source', 50),
                'ttclid' => $pickStr('ttclid', 150),
                'msclkid' => $pickStr('msclkid', 150),
                'max_scroll_percent' => (int) ($request->input('max_scroll_percent', $bodyData['max_scroll_percent'] ?? 0)),
                'clicks_count' => (int) ($request->input('clicks_count', $bodyData['clicks_count'] ?? 0)),
                'pages_count' => (int) ($request->input('pages_count', $bodyData['pages_count'] ?? 1)),
                'is_final' => $isFinal,
                'is_bot' => false,
            ];

            $recording = $this->recordingService->ingestBatch($sessionId, $events, $meta);

            return response()->json([
                'success' => (bool) $recording,
                'session_id' => $recording?->session_id,
                'events_count' => $recording?->events_count,
                'duration' => $recording?->duration_seconds,
            ], 200);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Recording batch ingestion error: ' . $e->getMessage(), [
                'exception' => $e
            ]);
            return response()->json(['success' => false, 'error' => 'telemetry_ingestion_failed'], 200);
        }
    }

    /**
     * Ingest click coordinates for heatmaps.
     */
    public function recordHeatmapClick(Request $request): JsonResponse
    {
        try {
            if (! $this->heatmapService->isEnabled()) {
                return response()->json(['skipped' => 'heatmaps_disabled'], 200);
            }

            $clientIp = $request->ip() ?: '0.0.0.0';

            if ($this->ipSecurity->isIpBlocked($clientIp) || $this->ipSecurity->isIpIgnoredFromAnalytics($clientIp)) {
                return response()->json(['skipped' => 'ip_excluded'], 200);
            }

            $uaData = $this->tracker->parseUserAgent();
            if ($this->tracker->classifyBot($uaData) === 'Likely Bot') {
                return response()->json(['skipped' => 'bot_excluded'], 200);
            }

            $data = [
                'session_id' => $request->input('session_id'),
                'page_path' => $request->input('page_path', '/'),
                'device_type' => $uaData['device_type'] ?? 'desktop',
                'x_ratio' => $request->input('x_ratio'),
                'y_ratio' => $request->input('y_ratio'),
                'click_x' => $request->input('click_x'),
                'click_y' => $request->input('click_y'),
                'viewport_width' => $request->input('viewport_width'),
                'viewport_height' => $request->input('viewport_height'),
                'target_tag' => $request->input('target_tag'),
                'target_text' => $request->input('target_text'),
            ];

            $saved = $this->heatmapService->recordClick($data, $clientIp);

            return response()->json(['success' => $saved], 200);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Heatmap click ingestion error: ' . $e->getMessage(), [
                'exception' => $e
            ]);
            return response()->json(['success' => false, 'error' => 'heatmap_click_failed'], 200);
        }
    }

    /**
     * Ingest max scroll depth for heatmaps.
     */
    public function recordHeatmapScroll(Request $request): JsonResponse
    {
        try {
            if (! $this->heatmapService->isEnabled()) {
                return response()->json(['skipped' => 'heatmaps_disabled'], 200);
            }

            $clientIp = $request->ip() ?: '0.0.0.0';

            if ($this->ipSecurity->isIpBlocked($clientIp) || $this->ipSecurity->isIpIgnoredFromAnalytics($clientIp)) {
                return response()->json(['skipped' => 'ip_excluded'], 200);
            }

            $uaData = $this->tracker->parseUserAgent();
            if ($this->tracker->classifyBot($uaData) === 'Likely Bot') {
                return response()->json(['skipped' => 'bot_excluded'], 200);
            }

            $data = [
                'session_id' => $request->input('session_id'),
                'page_path' => $request->input('page_path', '/'),
                'device_type' => $uaData['device_type'] ?? 'desktop',
                'max_scroll_percent' => $request->input('max_scroll_percent'),
                'viewport_height' => $request->input('viewport_height'),
                'page_height' => $request->input('page_height'),
            ];

            $saved = $this->heatmapService->recordScroll($data, $clientIp);

            return response()->json(['success' => $saved], 200);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Heatmap scroll ingestion error: ' . $e->getMessage(), [
                'exception' => $e
            ]);
            return response()->json(['success' => false, 'error' => 'heatmap_scroll_failed'], 200);
        }
    }
}
