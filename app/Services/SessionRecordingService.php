<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Contact;
use App\Models\RequestLog;
use App\Models\Setting;
use App\Models\VisitorSessionRecording;
use App\Models\WhatsappInquiry;
use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class SessionRecordingService
{
    protected IpSecurityService $ipSecurity;

    protected const MAX_EVENTS_PER_SESSION = 5000;
    protected const MAX_BYTES_PER_SESSION = 5242880; // 5 MB

    public function __construct(IpSecurityService $ipSecurity)
    {
        $this->ipSecurity = $ipSecurity;
    }

    /**
     * Check if session recordings are globally enabled.
     */
    public function isEnabled(): bool
    {
        try {
            $val = Setting::where('setting_key', 'session_recordings_enabled')->value('setting_value');
            return $val === null || $val === '1' || $val === 'true';
        } catch (\Throwable $e) {
            return true;
        }
    }

    /**
     * Get configured retention days.
     */
    public function getRetentionDays(): int
    {
        try {
            $val = Setting::where('setting_key', 'session_recordings_retention_days')->value('setting_value');
            return ! empty($val) && is_numeric($val) ? (int) $val : 14;
        } catch (\Throwable $e) {
            return 14;
        }
    }

    /**
     * Ingest a batch of rrweb events for a visitor session.
     */
    public function ingestBatch(string $sessionId, array $events, array $meta = []): ?VisitorSessionRecording
    {
        if (empty($sessionId) || empty($events) || ! $this->isEnabled()) {
            return null;
        }

        $clientIp = $meta['client_ip'] ?? request()->ip();

        // 1. Strict Exclusion Checks (Firewall & Ignored IPs)
        if ($this->ipSecurity->isIpBlocked($clientIp) || $this->ipSecurity->isIpIgnoredFromAnalytics($clientIp)) {
            return null;
        }

        // 2. Strict Bot Guard
        if (($meta['is_bot'] ?? false) === true) {
            return null;
        }

        // Clean & bound session id
        $safeSessionId = substr((string) preg_replace('/[^a-zA-Z0-9_\-]/', '', $sessionId), 0, 100);
        if (empty($safeSessionId)) {
            $safeSessionId = md5($clientIp . '_' . date('Ymd'));
        }

        // Reuse existing recording storage_path across month boundaries so playback never splits across directories
        $existingRecord = VisitorSessionRecording::where('session_id', $safeSessionId)->first();
        if ($existingRecord && ! empty($existingRecord->storage_path)) {
            $relativeFilePath = $existingRecord->storage_path;
            $fullDir = dirname(storage_path('app/' . $relativeFilePath));
        } else {
            $subDir = 'recordings/' . date('Y-m');
            $fullDir = storage_path('app/' . $subDir);
            $relativeFilePath = $subDir . '/' . $safeSessionId . '.json.gz';
        }

        if (! File::exists($fullDir)) {
            File::makeDirectory($fullDir, 0755, true, true);
        }

        $absoluteFilePath = storage_path('app/' . $relativeFilePath);
        $lockFilePath = $absoluteFilePath . '.lock';

        $lockHandle = @fopen($lockFilePath, 'c+b');
        if ($lockHandle) {
            @flock($lockHandle, LOCK_EX);
        }

        $recording = null;

        try {
            // Load existing events if recording file exists
            $existingEvents = [];
            if (File::exists($absoluteFilePath)) {
                $raw = File::get($absoluteFilePath);
                if ($raw !== false && ! empty($raw)) {
                    $decoded = @gzdecode($raw, self::MAX_BYTES_PER_SESSION * 4);
                    if ($decoded !== false) {
                        $existingEvents = json_decode($decoded, true) ?: [];
                    } else {
                        $existingEvents = json_decode($raw, true) ?: [];
                    }
                }
            }

            // Merge, deduplicate, cap, and chronologically sort events so multi-batch/unload requests never break playback
            $mergedEvents = $this->normalizeEvents(array_merge($existingEvents, $events));
            if (count($mergedEvents) > self::MAX_EVENTS_PER_SESSION) {
                // Keep earliest Meta/FullSnapshot events + latest tail up to cap
                $mergedEvents = array_slice($mergedEvents, 0, self::MAX_EVENTS_PER_SESSION);
            }
            $eventsCount = count($mergedEvents);

            // Calculate accurate session duration across chronological timestamps
            $durationSeconds = 0;
            if (! empty($mergedEvents)) {
                $firstTs = (float) ($mergedEvents[0]['timestamp'] ?? 0);
                $lastTs = (float) (end($mergedEvents)['timestamp'] ?? 0);
                if ($firstTs > 0 && $lastTs >= $firstTs) {
                    $durationSeconds = (int) round(($lastTs - $firstTs) / 1000);
                }
            }

            // Compress and write atomically via temp file + rename under exclusive lock
            $jsonPayload = json_encode($mergedEvents, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $compressed = gzencode($jsonPayload, 6);
            $bytesToWrite = $compressed !== false ? $compressed : $jsonPayload;
            if (strlen($bytesToWrite) <= self::MAX_BYTES_PER_SESSION) {
                $tmpPath = $absoluteFilePath . '.tmp.' . uniqid('', true);
                File::put($tmpPath, $bytesToWrite);
                @rename($tmpPath, $absoluteFilePath);
                $fileSizeBytes = strlen($bytesToWrite);
            } else {
                $fileSizeBytes = File::exists($absoluteFilePath) ? (int) filesize($absoluteFilePath) : strlen($bytesToWrite);
            }

            // Check for inquiry associations (draft, whatsapp, contact — contacts table uses ip_address)
            $hasInquiry = false;
            try {
                $hasInquiry = Booking::where(function ($q) use ($safeSessionId, $clientIp) {
                    $q->where('draft_token', $safeSessionId)->orWhere('ip_address', $clientIp);
                })->exists()
                || Contact::where('ip_address', $clientIp)->exists()
                || WhatsappInquiry::where('client_ip', $clientIp)->exists();
            } catch (\Throwable $e) {
                Log::debug('SessionRecordingService inquiry lookup failed: ' . $e->getMessage());
            }

            // Resolve traffic attribution (with bounded RequestLog fallback if client payload omitted it)
            $attribution = self::classifyTrafficSource($meta);
            if ($attribution['traffic_channel'] === 'Direct'
                && empty($attribution['utm_source'])
                && empty($attribution['referrer_url'])
                && empty($attribution['gclid'])
                && empty($attribution['fbclid'])
            ) {
                try {
                    $recentLogs = RequestLog::where('client_ip', $clientIp)
                        ->where('request_timestamp', '>=', now()->subMinutes(20))
                        ->orderByDesc('request_timestamp')
                        ->limit(5)
                        ->get(['utm_source', 'utm_medium', 'utm_campaign', 'referrer_url', 'query_string']);

                    foreach ($recentLogs as $rLog) {
                        $cand = self::classifyTrafficSource([
                            'utm_source' => $rLog->utm_source,
                            'utm_medium' => $rLog->utm_medium,
                            'utm_campaign' => $rLog->utm_campaign,
                            'referrer_url' => $rLog->referrer_url,
                            'query_string' => $rLog->query_string,
                            'landing_page' => $meta['current_page'] ?? null,
                        ]);
                        if ($cand['traffic_channel'] !== 'Direct' || ! empty($cand['referrer_url']) || ! empty($cand['utm_source'])) {
                            $attribution = $cand;
                            break;
                        }
                    }
                } catch (\Throwable $e) {
                    Log::debug('SessionRecordingService RequestLog fallback failed: ' . $e->getMessage());
                }
            }

            // Upsert database record inside the lock so concurrent batches stay consistent
            $recording = VisitorSessionRecording::firstOrNew(['session_id' => $safeSessionId]);
            $isNew = ! $recording->exists;

            if ($isNew) {
                $recording->client_ip = $clientIp;
                $recording->country = $meta['country'] ?? null;
                $recording->city = $meta['city'] ?? null;
                $recording->device_type = $meta['device_type'] ?? 'desktop';
                $recording->browser_name = $meta['browser_name'] ?? null;
                $recording->os_name = $meta['os_name'] ?? null;
                $recording->landing_page = $meta['landing_url'] ?? ($meta['current_page'] ?? null);
                $recording->started_at = now();
            }

            // Preserve stronger first-touch non-Direct attribution if an earlier or later batch detects it
            $existingChannel = $recording->traffic_channel;
            if ($isNew || empty($existingChannel) || ($existingChannel === 'Direct' && $attribution['traffic_channel'] !== 'Direct')) {
                $recording->traffic_channel = $attribution['traffic_channel'];
                $recording->utm_source = $attribution['utm_source'] ?: $recording->utm_source;
                $recording->utm_medium = $attribution['utm_medium'] ?: $recording->utm_medium;
                $recording->utm_campaign = $attribution['utm_campaign'] ?: $recording->utm_campaign;
                $recording->referrer_url = $attribution['referrer_url'] ?: $recording->referrer_url;
                $recording->gclid = $attribution['gclid'] ?: $recording->gclid;
                $recording->fbclid = $attribution['fbclid'] ?: $recording->fbclid;
            }

            $recording->exit_page = $meta['current_page'] ?? $recording->exit_page;
            $recording->duration_seconds = max((int) ($recording->duration_seconds ?? 0), $durationSeconds);
            $recording->events_count = $eventsCount;

            $incomingScroll = max(0, min(100, (int) ($meta['max_scroll_percent'] ?? 0)));
            $incomingClicks = max(0, (int) ($meta['clicks_count'] ?? 0));
            $incomingPages = max(1, (int) ($meta['pages_count'] ?? 1));
            $minMultiPage = ($recording->clean_exit_page !== '' && $recording->clean_exit_page !== $recording->clean_landing_page) ? 2 : 1;

            $recording->max_scroll_percent = max((int) ($recording->max_scroll_percent ?? 0), $incomingScroll);
            $recording->clicks_count = max((int) ($recording->clicks_count ?? 0), $incomingClicks);
            $recording->pages_count = max((int) ($recording->pages_count ?: 1), $incomingPages, $minMultiPage);

            $recording->storage_path = $relativeFilePath;
            $recording->file_size_bytes = $fileSizeBytes;
            $recording->has_inquiry = $hasInquiry || (bool) $recording->has_inquiry;
            $recording->status = ($meta['is_final'] ?? false) ? 'completed' : 'recording';
            $recording->last_event_at = now();
            $recording->save();
        } finally {
            if ($lockHandle) {
                @flock($lockHandle, LOCK_UN);
                @fclose($lockHandle);
            }
        }

        return $recording;
    }

    /**
     * Retrieve events array for session replay.
     */
    public function getRecordingEvents(VisitorSessionRecording $recording): array
    {
        if (empty($recording->storage_path)) {
            return [];
        }

        $absolutePath = storage_path('app/' . $recording->storage_path);
        if (! File::exists($absolutePath)) {
            return [];
        }

        $raw = File::get($absolutePath);
        if ($raw === false || empty($raw)) {
            return [];
        }

        // Check if gzipped (magic bytes 0x1f 0x8b) and always normalize events
        $isGzipped = (strlen($raw) >= 2 && substr($raw, 0, 2) === "\x1f\x8b");
        if ($isGzipped) {
            $decompressed = @gzdecode($raw);
            if ($decompressed !== false) {
                $events = json_decode($decompressed, true) ?: [];

                return $this->normalizeEvents(is_array($events) ? $events : []);
            }
        }

        $events = json_decode($raw, true) ?: [];

        return $this->normalizeEvents(is_array($events) ? $events : []);
    }

    /**
     * Prepare a recording stream for rrweb-player playback: validates FullSnapshot availability,
     * strips leading orphan mutations before the first FullSnapshot, guarantees valid Meta dimensions,
     * and extracts multi-page navigation timeline markers.
     *
     * @return array{
     *   events: array<int, array<string, mixed>>,
     *   replayable: bool,
     *   has_full_snapshot: bool,
     *   has_meta: bool,
     *   raw_events_count: int,
     *   duration_ms: int,
     *   pages: array<int, array{url: string, path: string, offset_ms: int, timestamp: int}>,
     *   reason: ?string
     * }
     */
    public function prepareEventsForPlayback(VisitorSessionRecording $recording): array
    {
        $events = $this->getRecordingEvents($recording);
        $rawCount = count($events);

        if ($rawCount === 0) {
            return [
                'events' => [],
                'replayable' => false,
                'has_full_snapshot' => false,
                'has_meta' => false,
                'raw_events_count' => 0,
                'duration_ms' => 0,
                'pages' => [],
                'reason' => 'No recorded DOM events were found on disk for this session.',
            ];
        }

        $firstSnapIdx = null;
        foreach ($events as $idx => $evt) {
            if ((int) ($evt['type'] ?? -1) === 2) {
                $firstSnapIdx = $idx;
                break;
            }
        }

        if ($firstSnapIdx === null) {
            return [
                'events' => $events,
                'replayable' => false,
                'has_full_snapshot' => false,
                'has_meta' => false,
                'raw_events_count' => $rawCount,
                'duration_ms' => 0,
                'pages' => [],
                'reason' => "Captured {$rawCount} telemetry event(s), but the visitor navigated away before an initial DOM FullSnapshot reached the server.",
            ];
        }

        // Keep any matching Meta/Load event at or right before the first FullSnapshot, dropping leading orphan incremental events
        $startIdx = $firstSnapIdx;
        for ($i = $firstSnapIdx - 1; $i >= 0; $i--) {
            $t = (int) ($events[$i]['type'] ?? -1);
            if ($t === 3) {
                break;
            }
            $startIdx = $i;
        }
        $stream = array_slice($events, $startIdx);

        $isMob = strtolower((string) ($recording->device_type ?? '')) === 'mobile';
        $fallbackMeta = [
            'href' => $recording->landing_page ? url($recording->landing_page) : url('/'),
            'width' => $isMob ? 390 : 1280,
            'height' => $isMob ? 844 : 800,
        ];

        // Normalize existing Meta events so width/height are always >= 320x240 (prevents Infinity scale in rrweb-player)
        $hasMeta = false;
        foreach ($stream as &$evt) {
            if ((int) ($evt['type'] ?? -1) === 4) {
                $hasMeta = true;
                $data = is_array($evt['data'] ?? null) ? $evt['data'] : [];
                $w = (int) ($data['width'] ?? 0);
                $h = (int) ($data['height'] ?? 0);
                if ($w < 320 || $h < 240) {
                    $data['width'] = $w >= 320 ? $w : $fallbackMeta['width'];
                    $data['height'] = $h >= 240 ? $h : $fallbackMeta['height'];
                }
                if (empty($data['href'])) {
                    $data['href'] = $fallbackMeta['href'];
                }
                $evt['data'] = $data;
            }
        }
        unset($evt);

        $startTs = (int) ($stream[0]['timestamp'] ?? 0);
        $endTs = (int) (end($stream)['timestamp'] ?? $startTs);
        $durationMs = max(0, $endTs - $startTs);

        $pages = [];
        foreach ($stream as $evt) {
            if ((int) ($evt['type'] ?? -1) === 4 && ! empty($evt['data']['href'])) {
                $href = (string) $evt['data']['href'];
                $path = parse_url($href, PHP_URL_PATH) ?: '/';
                $ts = (int) ($evt['timestamp'] ?? $startTs);
                $pages[] = [
                    'url' => $href,
                    'path' => $path,
                    'offset_ms' => max(0, $ts - $startTs),
                    'timestamp' => $ts,
                ];
            }
        }

        return [
            'events' => $stream,
            'replayable' => count($stream) >= 2,
            'has_full_snapshot' => true,
            'has_meta' => $hasMeta,
            'recommended_meta' => $fallbackMeta,
            'raw_events_count' => $rawCount,
            'duration_ms' => $durationMs,
            'pages' => $pages,
            'reason' => null,
        ];
    }

    /**
     * Build rich behavioral analytics, attribution insights, and linked lead metadata for the replay modal & MP4 export.
     *
     * @param  array<string, mixed>  $prepared
     * @return array<string, mixed>
     */
    public function buildSessionInsights(VisitorSessionRecording $recording, array $prepared): array
    {
        $events = is_array($prepared['events'] ?? null) ? $prepared['events'] : [];
        $pages = is_array($prepared['pages'] ?? null) ? $prepared['pages'] : [];
        $fallbackMeta = is_array($prepared['recommended_meta'] ?? null)
            ? $prepared['recommended_meta']
            : ['width' => strtolower((string) ($recording->device_type ?? '')) === 'mobile' ? 390 : 1280, 'height' => strtolower((string) ($recording->device_type ?? '')) === 'mobile' ? 844 : 800];

        $domClicks = 0;
        $formInputs = 0;
        $scrollEvents = 0;
        $viewportWidth = (int) ($fallbackMeta['width'] ?? 1280);
        $viewportHeight = (int) ($fallbackMeta['height'] ?? 800);
        $foundViewport = false;

        foreach ($events as $evt) {
            if (! is_array($evt)) {
                continue;
            }
            $type = (int) ($evt['type'] ?? -1);
            $data = is_array($evt['data'] ?? null) ? $evt['data'] : [];

            if ($type === 4 && ! $foundViewport) {
                $w = (int) ($data['width'] ?? 0);
                $h = (int) ($data['height'] ?? 0);
                if ($w >= 320 && $h >= 240) {
                    $viewportWidth = $w;
                    $viewportHeight = $h;
                    $foundViewport = true;
                }
            } elseif ($type === 3) {
                $source = (int) ($data['source'] ?? -1);
                if ($source === 2 && in_array((int) ($data['type'] ?? -1), [2, 9], true)) {
                    $domClicks++;
                } elseif ($source === 5) {
                    $formInputs++;
                } elseif ($source === 3) {
                    $scrollEvents++;
                }
            }
        }

        $linkedLead = $this->resolveLinkedLead($recording);
        $engMeta = $recording->engagement_meta;
        $recordedAt = $recording->started_at ?? $recording->created_at;

        return [
            'engagement_label' => (string) ($engMeta['label'] ?? 'Browsing'),
            'recorded_at' => $recordedAt?->format('M d, Y h:i A') ?? now()->format('M d, Y h:i A'),
            'recorded_at_iso' => $recordedAt?->toIso8601String(),
            'attribution' => [
                'channel' => $recording->normalized_channel,
                'source_detail' => $recording->source_detail,
                'utm_source' => $recording->utm_source,
                'utm_medium' => $recording->utm_medium,
                'utm_campaign' => $recording->utm_campaign,
                'referrer_url' => $recording->referrer_url,
                'has_gclid' => ! empty($recording->gclid),
                'has_fbclid' => ! empty($recording->fbclid),
            ],
            'visitor' => [
                'city' => $recording->city ?: 'Unknown City',
                'country' => $recording->country ?: 'Global',
                'client_ip' => $recording->client_ip ?: 'N/A',
                'device_type' => ucfirst(strtolower((string) ($recording->device_type ?: 'desktop'))),
                'browser_name' => $recording->browser_name ?: 'Web Browser',
                'os_name' => $recording->os_name ?: 'Unknown OS',
                'viewport_width' => $viewportWidth,
                'viewport_height' => $viewportHeight,
            ],
            'metrics' => [
                'duration_seconds' => (int) ($recording->duration_seconds ?? 0),
                'formatted_duration' => $recording->formatted_duration,
                'duration_ms' => (int) ($prepared['duration_ms'] ?? 0),
                'max_scroll_percent' => (int) ($recording->max_scroll_percent ?? 0),
                'clicks_count' => max((int) ($recording->clicks_count ?? 0), $domClicks),
                'dom_clicks' => $domClicks,
                'form_inputs' => $formInputs,
                'scroll_events' => $scrollEvents,
                'pages_count' => max((int) ($recording->pages_count ?: 1), count($pages)),
                'events_count' => (int) ($recording->events_count ?: count($events)),
                'file_size' => $recording->formatted_file_size,
            ],
            'journey' => [
                'landing_page' => $recording->clean_landing_page,
                'exit_page' => $recording->clean_exit_page ?: $recording->clean_landing_page,
                'pages' => $pages,
            ],
            'linked_lead' => $linkedLead,
        ];
    }

    /**
     * Resolve the closest matching Booking, WhatsApp Lead, or Contact Inquiry linked to this recording session.
     *
     * @return array<string, mixed>|null
     */
    protected function resolveLinkedLead(VisitorSessionRecording $recording): ?array
    {
        $anchor = $recording->started_at ?? $recording->created_at ?? now();
        $windowStart = $anchor->copy()->subHours(24);
        $windowEnd = $anchor->copy()->addHours(24);
        $ip = trim((string) ($recording->client_ip ?? ''));
        $sid = trim((string) ($recording->session_id ?? ''));

        try {
            $booking = Booking::query()
                ->where(function ($q) use ($sid, $ip, $windowStart, $windowEnd) {
                    if ($sid !== '') {
                        $q->where('draft_token', $sid);
                    }
                    if ($ip !== '') {
                        $method = $sid !== '' ? 'orWhere' : 'where';
                        $q->{$method}(function ($q2) use ($ip, $windowStart, $windowEnd) {
                            $q2->where('ip_address', $ip)
                                ->whereBetween('created_at', [$windowStart, $windowEnd]);
                        });
                    }
                })
                ->orderByRaw("CASE WHEN status IN ('confirmed','completed','pending') THEN 0 ELSE 1 END ASC")
                ->orderByDesc('created_at')
                ->first();

            if ($booking) {
                return [
                    'type' => $booking->status === 'draft' ? 'Draft Booking' : 'Booking',
                    'reference' => $booking->reference,
                    'name' => $booking->name ?: null,
                    'email' => $booking->email ?: null,
                    'phone' => $booking->phone ?: null,
                    'tour_name' => $booking->tour_name ?: null,
                    'total_aed' => $booking->total !== null ? (float) $booking->total : null,
                    'status' => ucfirst((string) ($booking->status ?: 'pending')),
                    'created_at' => $booking->created_at?->format('M d, Y h:i A'),
                ];
            }

            if ($ip !== '') {
                $wa = WhatsappInquiry::query()
                    ->where('client_ip', $ip)
                    ->whereBetween('created_at', [$windowStart, $windowEnd])
                    ->orderByDesc('created_at')
                    ->first();

                if ($wa) {
                    return [
                        'type' => 'WhatsApp Lead',
                        'reference' => $wa->ref_code ?: ('WA-' . $wa->id),
                        'name' => $wa->name ?: null,
                        'email' => $wa->email ?: null,
                        'phone' => $wa->phone ?: null,
                        'tour_name' => $wa->tour_name ?: 'General Inquiry',
                        'total_aed' => null,
                        'status' => ucfirst((string) ($wa->status ?: 'new')),
                        'created_at' => $wa->created_at?->format('M d, Y h:i A'),
                    ];
                }

                $contact = Contact::query()
                    ->clean()
                    ->where('ip_address', $ip)
                    ->whereBetween('created_at', [$windowStart, $windowEnd])
                    ->orderByDesc('created_at')
                    ->first();

                if ($contact) {
                    return [
                        'type' => 'Contact Inquiry',
                        'reference' => 'CT-' . $contact->id,
                        'name' => $contact->name ?: null,
                        'email' => $contact->email ?: null,
                        'phone' => $contact->phone ?: null,
                        'tour_name' => $contact->subject ?: 'Website Contact',
                        'total_aed' => null,
                        'status' => ucfirst((string) ($contact->status ?: 'new')),
                        'created_at' => $contact->created_at?->format('M d, Y h:i A'),
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::debug('SessionRecordingService::resolveLinkedLead failed: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Delete an individual recording and its stored file.
     */
    public function deleteRecording(VisitorSessionRecording $recording): bool
    {
        if (! empty($recording->storage_path)) {
            $absolutePath = storage_path('app/' . $recording->storage_path);
            if (File::exists($absolutePath)) {
                @File::delete($absolutePath);
            }
            if (File::exists($absolutePath . '.lock')) {
                @File::delete($absolutePath . '.lock');
            }
        }

        return (bool) $recording->delete();
    }

    /**
     * Chronologically sort and deduplicate rrweb events while preserving Meta -> FullSnapshot ordering on equal timestamps.
     *
     * @param  array<int, mixed>  $events
     * @return array<int, array<string, mixed>>
     */
    protected function normalizeEvents(array $events): array
    {
        $indexed = [];
        $seen = [];

        foreach ($events as $seq => $evt) {
            if (! is_array($evt) || ! isset($evt['type'], $evt['timestamp'])) {
                continue;
            }
            $type = (int) $evt['type'];
            $ts = (float) $evt['timestamp'];

            // Deduplicate identical retries/double-unload emissions
            $sig = $type . '|' . $ts . '|' . md5(json_encode($evt['data'] ?? null));
            if (isset($seen[$sig])) {
                continue;
            }
            $seen[$sig] = true;

            $indexed[] = [
                'event' => $evt,
                'ts' => $ts,
                'prio' => match ($type) {
                    0 => 0, // DomContentLoaded
                    1 => 1, // Load
                    4 => 2, // Meta (must precede FullSnapshot!)
                    2 => 3, // FullSnapshot
                    5 => 4, // Custom
                    6 => 5, // Plugin
                    default => 6, // IncrementalSnapshot
                },
                'seq' => $seq,
            ];
        }

        usort($indexed, static function (array $a, array $b): int {
            if ($a['ts'] !== $b['ts']) {
                return $a['ts'] <=> $b['ts'];
            }
            if ($a['prio'] !== $b['prio']) {
                return $a['prio'] <=> $b['prio'];
            }

            return $a['seq'] <=> $b['seq'];
        });

        return array_map(static fn (array $item): array => $item['event'], $indexed);
    }

    /**
     * Purge recordings older than configured or specified retention days.
     * Starred sessions are permanently protected.
     */
    public function purgeOldRecordings(?int $days = null): array
    {
        $retentionDays = $days ?? $this->getRetentionDays();
        if ($retentionDays <= 0) {
            return [
                'deleted_count' => 0,
                'freed_bytes' => 0,
                'retention_days' => $retentionDays,
                'cutoff' => null,
            ];
        }

        $cutoff = now()->subDays($retentionDays);
        $deletedCount = 0;
        $freedBytes = 0;

        VisitorSessionRecording::where('is_starred', false)
            ->where('created_at', '<', $cutoff)
            ->chunkById(100, function ($recordings) use (&$deletedCount, &$freedBytes) {
                foreach ($recordings as $rec) {
                    $bytes = (int) $rec->file_size_bytes;
                    $lockPath = ! empty($rec->storage_path) ? storage_path('app/' . $rec->storage_path . '.lock') : null;
                    if ($this->deleteRecording($rec)) {
                        if ($lockPath && File::exists($lockPath)) {
                            @unlink($lockPath);
                        }
                        $deletedCount++;
                        $freedBytes += $bytes;
                    }
                }
            });

        return [
            'deleted_count' => $deletedCount,
            'freed_bytes' => $freedBytes,
            'retention_days' => $retentionDays,
            'cutoff' => $cutoff->toDateTimeString(),
        ];
    }

    /**
     * Bulk purge recordings.
     */
    public function purgeAllRecordings(bool $keepStarred = true): array
    {
        $query = VisitorSessionRecording::query();
        if ($keepStarred) {
            $query->where('is_starred', false);
        }

        $deletedCount = 0;
        $freedBytes = 0;

        $query->chunkById(100, function ($recordings) use (&$deletedCount, &$freedBytes) {
            foreach ($recordings as $rec) {
                $bytes = (int) $rec->file_size_bytes;
                $lockPath = ! empty($rec->storage_path) ? storage_path('app/' . $rec->storage_path . '.lock') : null;
                if ($this->deleteRecording($rec)) {
                    if ($lockPath && File::exists($lockPath)) {
                        @unlink($lockPath);
                    }
                    $deletedCount++;
                    $freedBytes += $bytes;
                }
            }
        });

        return [
            'deleted_count' => $deletedCount,
            'freed_bytes' => $freedBytes,
        ];
    }

    /**
     * Get aggregate storage statistics in a single SQL query.
     */
    public function getStorageStats(): array
    {
        $agg = VisitorSessionRecording::query()
            ->selectRaw('COUNT(*) as total_count, SUM(CASE WHEN is_starred = 1 THEN 1 ELSE 0 END) as starred_count, SUM(CASE WHEN has_inquiry = 1 THEN 1 ELSE 0 END) as inquiries_count, COALESCE(SUM(file_size_bytes), 0) as total_bytes, COALESCE(SUM(duration_seconds), 0) as total_duration_sec')
            ->first();

        $totalCount = (int) ($agg->total_count ?? 0);
        $starredCount = (int) ($agg->starred_count ?? 0);
        $inquiriesCount = (int) ($agg->inquiries_count ?? 0);
        $totalBytes = (int) ($agg->total_bytes ?? 0);
        $totalDurationSec = (int) ($agg->total_duration_sec ?? 0);

        $formattedBytes = '0 KB';
        if ($totalBytes >= 1048576) {
            $formattedBytes = round($totalBytes / 1048576, 1) . ' MB';
        } elseif ($totalBytes > 0) {
            $formattedBytes = round($totalBytes / 1024, 1) . ' KB';
        }

        $formattedDuration = '0m';
        if ($totalDurationSec >= 3600) {
            $h = floor($totalDurationSec / 3600);
            $m = floor(($totalDurationSec % 3600) / 60);
            $formattedDuration = "{$h}h {$m}m";
        } elseif ($totalDurationSec > 0) {
            $formattedDuration = floor($totalDurationSec / 60) . 'm ' . ($totalDurationSec % 60) . 's';
        }

        return [
            'total_recordings' => $totalCount,
            'starred_recordings' => $starredCount,
            'inquiries_recordings' => $inquiriesCount,
            'total_bytes' => $totalBytes,
            'formatted_bytes' => $formattedBytes,
            'total_duration_sec' => $totalDurationSec,
            'formatted_duration' => $formattedDuration,
            'retention_days' => $this->getRetentionDays(),
            'is_enabled' => $this->isEnabled(),
        ];
    }

    /**
     * Classify canonical traffic channel & sanitized attribution metadata from request/query/referrer signals.
     *
     * @return array{
     *   traffic_channel: string,
     *   utm_source: ?string,
     *   utm_medium: ?string,
     *   utm_campaign: ?string,
     *   referrer_url: ?string,
     *   gclid: ?string,
     *   fbclid: ?string
     * }
     */
    public static function classifyTrafficSource(array $data): array
    {
        $cleanSentinel = static function ($val, int $maxLen = 250): ?string {
            if (! is_string($val) && ! is_numeric($val)) {
                return null;
            }
            $s = trim((string) $val);
            if ($s === '' || in_array(strtolower($s), ['not available', 'direct / none', 'null', 'undefined', 'none'], true)) {
                return null;
            }

            return mb_substr($s, 0, $maxLen);
        };

        $utmSource = $cleanSentinel($data['utm_source'] ?? null, 100);
        $utmMedium = $cleanSentinel($data['utm_medium'] ?? null, 100);
        $utmCampaign = $cleanSentinel($data['utm_campaign'] ?? null, 150);
        $gclid = $cleanSentinel($data['gclid'] ?? ($data['gbraid'] ?? ($data['wbraid'] ?? null)), 150);
        $fbclid = $cleanSentinel($data['fbclid'] ?? null, 150);
        $gadSource = $cleanSentinel($data['gad_source'] ?? null, 50);
        $ttclid = $cleanSentinel($data['ttclid'] ?? null, 150);
        $msclkid = $cleanSentinel($data['msclkid'] ?? null, 150);
        $igshid = $cleanSentinel($data['igshid'] ?? null, 150);
        $rawChannel = $cleanSentinel($data['traffic_channel'] ?? null, 120);

        // Extract campaign suffix from labels like "Google Ads (Desert Campaign)"
        if ($rawChannel && empty($utmCampaign) && preg_match('/^[^(]+\((.+)\)$/', $rawChannel, $m)) {
            $extractedCamp = $cleanSentinel($m[1], 150);
            if ($extractedCamp && strtolower($extractedCamp) !== 'twitter') {
                $utmCampaign = $extractedCamp;
            }
        }

        // Parse query parameters from query_string, landing_url, and landing_page
        foreach (['query_string', 'landing_url', 'landing_page'] as $urlKey) {
            $rawVal = $cleanSentinel($data[$urlKey] ?? null, 1000);
            if (! $rawVal) {
                continue;
            }
            $qs = $urlKey === 'query_string'
                ? ltrim($rawVal, '?')
                : (string) (parse_url($rawVal, PHP_URL_QUERY) ?? '');
            if ($qs === '') {
                continue;
            }
            parse_str($qs, $qp);
            if (! is_array($qp)) {
                continue;
            }
            $gclid = $gclid ?: $cleanSentinel($qp['gclid'] ?? ($qp['gbraid'] ?? ($qp['wbraid'] ?? null)), 150);
            $gadSource = $gadSource ?: $cleanSentinel($qp['gad_source'] ?? null, 50);
            $fbclid = $fbclid ?: $cleanSentinel($qp['fbclid'] ?? null, 150);
            $ttclid = $ttclid ?: $cleanSentinel($qp['ttclid'] ?? null, 150);
            $msclkid = $msclkid ?: $cleanSentinel($qp['msclkid'] ?? null, 150);
            $igshid = $igshid ?: $cleanSentinel($qp['igshid'] ?? null, 150);
            $utmSource = $utmSource ?: $cleanSentinel($qp['utm_source'] ?? null, 100);
            $utmMedium = $utmMedium ?: $cleanSentinel($qp['utm_medium'] ?? null, 100);
            $utmCampaign = $utmCampaign ?: $cleanSentinel($qp['utm_campaign'] ?? null, 150);
        }

        // Filter out internal domain referrers
        $referrer = $cleanSentinel($data['referrer_url'] ?? ($data['initial_referrer'] ?? null), 500);
        if ($referrer) {
            $refHost = strtolower((string) (parse_url($referrer, PHP_URL_HOST) ?? ''));
            if ($refHost !== '' && (str_contains($refHost, 'dunesdiscoverytourism.com') || in_array($refHost, ['localhost', '127.0.0.1'], true))) {
                $referrer = null;
            }
        }

        $src = strtolower((string) $utmSource);
        $med = strtolower((string) $utmMedium);
        $ref = strtolower((string) $referrer);
        $chanHint = strtolower((string) $rawChannel);

        $isPaidMedium = in_array($med, ['cpc', 'ppc', 'paid', 'ad', 'ads', 'sponsored', 'paidsearch', 'paid_social'], true);

        if (! empty($gclid) || ! empty($gadSource)
            || str_starts_with($chanHint, 'google ads')
            || str_contains($src, 'google ads') || str_contains($src, 'google_ads') || str_contains($src, 'adwords')
            || (str_contains($src, 'google') && $isPaidMedium)
            || str_contains($ref, 'syndicatedsearch.goog')
        ) {
            $channel = 'Google Ads';
        } elseif ($chanHint === 'meta ads' || $chanHint === 'facebook ads' || $chanHint === 'instagram ads'
            || ((! empty($fbclid) || in_array($src, ['facebook', 'instagram', 'meta', 'fb', 'ig'], true) || str_contains($ref, 'facebook.com') || str_contains($ref, 'instagram.com')) && $isPaidMedium)
        ) {
            $channel = 'Meta Ads';
        } elseif ($chanHint === 'instagram' || ! empty($igshid) || in_array($src, ['instagram', 'ig'], true) || str_contains($src, 'instagram') || str_contains($ref, 'instagram.com') || str_contains($ref, 'l.instagram.com')) {
            $channel = 'Instagram';
        } elseif ($chanHint === 'facebook' || ! empty($fbclid) || in_array($src, ['facebook', 'fb'], true) || str_contains($src, 'facebook') || str_contains($ref, 'facebook.com') || str_contains($ref, 'fb.com') || str_contains($ref, 'fb.me')) {
            $channel = 'Facebook';
        } elseif (str_contains($chanHint, 'tiktok') && $isPaidMedium || (str_contains($src, 'tiktok') && $isPaidMedium)) {
            $channel = 'TikTok Ads';
        } elseif ($chanHint === 'tiktok' || ! empty($ttclid) || str_contains($src, 'tiktok') || str_contains($ref, 'tiktok.com')) {
            $channel = 'TikTok';
        } elseif ($chanHint === 'youtube' || str_contains($src, 'youtube') || str_contains($ref, 'youtube.com') || str_contains($ref, 'youtu.be')) {
            $channel = 'YouTube';
        } elseif (str_contains($chanHint, 'twitter') || $chanHint === 'x (twitter)' || in_array($src, ['twitter', 'x'], true) || str_contains($ref, 'twitter.com') || str_contains($ref, 'x.com') || str_contains($ref, 't.co')) {
            $channel = 'X (Twitter)';
        } elseif ($chanHint === 'linkedin' || str_contains($src, 'linkedin') || str_contains($ref, 'linkedin.com') || str_contains($ref, 'lnkd.in')) {
            $channel = 'LinkedIn';
        } elseif (str_contains($chanHint, 'social') || in_array($med, ['social', 'organic_social'], true) || str_contains($src, 'pinterest') || str_contains($src, 'threads') || str_contains($src, 'snapchat') || str_contains($ref, 'pinterest.')) {
            $channel = 'Social';
        } elseif ($chanHint === 'bing ads' || ! empty($msclkid) || (str_contains($src, 'bing') && $isPaidMedium)) {
            $channel = 'Bing Ads';
        } elseif (str_contains($chanHint, 'organic') || $med === 'organic' || str_contains($src, 'organic')
            || str_contains($ref, 'google.') || str_contains($ref, 'bing.com') || str_contains($ref, 'duckduckgo.com')
            || str_contains($ref, 'yandex.') || str_contains($ref, 'yahoo.com') || str_contains($ref, 'ecosia.org') || str_contains($ref, 'baidu.com')
        ) {
            $channel = 'Organic Search';
        } elseif (str_starts_with($chanHint, 'email') || in_array($med, ['email', 'newsletter'], true) || str_contains($src, 'newsletter') || str_contains($src, 'email')) {
            $channel = 'Email';
        } elseif (str_starts_with($chanHint, 'referral') || $med === 'referral' || ! empty($referrer) || (! empty($src) && $src !== 'direct')) {
            $channel = 'Referral';
        } else {
            $channel = 'Direct';
        }

        return [
            'traffic_channel' => $channel,
            'utm_source' => ($utmSource && strtolower($utmSource) !== 'direct') ? $utmSource : null,
            'utm_medium' => $utmMedium,
            'utm_campaign' => $utmCampaign,
            'referrer_url' => $referrer,
            'gclid' => $gclid,
            'fbclid' => $fbclid,
        ];
    }

    /**
     * Apply source channel filter to VisitorSessionRecording query.
     */
    public static function applySourceFilter($query, string $source): void
    {
        $key = strtolower(trim($source));

        match ($key) {
            'google_ads' => $query->where(function ($q) {
                $q->whereRaw("LOWER(COALESCE(traffic_channel, '')) LIKE 'google ads%'")
                    ->orWhere(function ($q2) {
                        $q2->whereNotNull('gclid')->where('gclid', '!=', '');
                    });
            }),
            'social' => $query->where(function ($q) {
                $q->whereRaw("LOWER(COALESCE(traffic_channel, '')) IN ('facebook', 'instagram', 'meta ads', 'facebook ads', 'instagram ads', 'tiktok', 'tiktok ads', 'youtube', 'x (twitter)', 'linkedin', 'social')")
                    ->orWhere(function ($q2) {
                        $q2->whereNotNull('fbclid')->where('fbclid', '!=', '');
                    });
            }),
            'facebook' => $query->whereRaw("LOWER(COALESCE(traffic_channel, '')) IN ('facebook', 'facebook ads', 'meta ads')"),
            'instagram' => $query->whereRaw("LOWER(COALESCE(traffic_channel, '')) IN ('instagram', 'instagram ads')"),
            'tiktok' => $query->whereRaw("LOWER(COALESCE(traffic_channel, '')) IN ('tiktok', 'tiktok ads')"),
            'organic' => $query->whereRaw("LOWER(COALESCE(traffic_channel, '')) LIKE '%organic%'"),
            'referral' => $query->where(function ($q) {
                $q->whereRaw("LOWER(COALESCE(traffic_channel, '')) IN ('referral', 'email', 'bing ads')")
                    ->orWhereRaw("LOWER(COALESCE(traffic_channel, '')) LIKE 'referral%'");
            }),
            'direct' => $query->where(function ($q) {
                $q->whereNull('traffic_channel')
                    ->orWhere('traffic_channel', '')
                    ->orWhereRaw("LOWER(traffic_channel) = 'direct'");
            }),
            default => null,
        };
    }

    /**
     * Aggregate traffic source & conversion breakdown across recorded human sessions in one SQL query.
     */
    public function getTrafficSourceInsights(): array
    {
        $gadsExpr = "(LOWER(COALESCE(traffic_channel, '')) LIKE 'google ads%' OR (gclid IS NOT NULL AND gclid != ''))";
        $socialExpr = "(LOWER(COALESCE(traffic_channel, '')) IN ('facebook', 'instagram', 'meta ads', 'facebook ads', 'instagram ads', 'tiktok', 'tiktok ads', 'youtube', 'x (twitter)', 'linkedin', 'social') OR (fbclid IS NOT NULL AND fbclid != ''))";
        $organicExpr = "(LOWER(COALESCE(traffic_channel, '')) LIKE '%organic%')";
        $referralExpr = "(LOWER(COALESCE(traffic_channel, '')) IN ('referral', 'email', 'bing ads') OR LOWER(COALESCE(traffic_channel, '')) LIKE 'referral%')";

        $row = VisitorSessionRecording::query()
            ->selectRaw("
                COUNT(*) as total_count,
                SUM(CASE WHEN {$gadsExpr} THEN 1 ELSE 0 END) as gads_count,
                SUM(CASE WHEN {$gadsExpr} AND has_inquiry = 1 THEN 1 ELSE 0 END) as gads_leads,
                SUM(CASE WHEN {$socialExpr} THEN 1 ELSE 0 END) as social_count,
                SUM(CASE WHEN {$socialExpr} AND has_inquiry = 1 THEN 1 ELSE 0 END) as social_leads,
                SUM(CASE WHEN LOWER(COALESCE(traffic_channel, '')) IN ('facebook', 'facebook ads') THEN 1 ELSE 0 END) as fb_count,
                SUM(CASE WHEN LOWER(COALESCE(traffic_channel, '')) IN ('instagram', 'instagram ads') THEN 1 ELSE 0 END) as ig_count,
                SUM(CASE WHEN LOWER(COALESCE(traffic_channel, '')) = 'meta ads' THEN 1 ELSE 0 END) as meta_ads_count,
                SUM(CASE WHEN LOWER(COALESCE(traffic_channel, '')) IN ('tiktok', 'tiktok ads') THEN 1 ELSE 0 END) as tiktok_count,
                SUM(CASE WHEN LOWER(COALESCE(traffic_channel, '')) IN ('youtube', 'x (twitter)', 'linkedin', 'social') THEN 1 ELSE 0 END) as other_social_count,
                SUM(CASE WHEN {$organicExpr} THEN 1 ELSE 0 END) as organic_count,
                SUM(CASE WHEN {$organicExpr} AND has_inquiry = 1 THEN 1 ELSE 0 END) as organic_leads,
                SUM(CASE WHEN {$referralExpr} THEN 1 ELSE 0 END) as referral_count,
                SUM(CASE WHEN {$referralExpr} AND has_inquiry = 1 THEN 1 ELSE 0 END) as referral_leads,
                SUM(CASE WHEN NOT {$gadsExpr} AND NOT {$socialExpr} AND NOT {$organicExpr} AND NOT {$referralExpr} THEN 1 ELSE 0 END) as direct_count,
                SUM(CASE WHEN NOT {$gadsExpr} AND NOT {$socialExpr} AND NOT {$organicExpr} AND NOT {$referralExpr} AND has_inquiry = 1 THEN 1 ELSE 0 END) as direct_leads
            ")
            ->first();

        $total = (int) ($row->total_count ?? 0);
        $pct = static fn (int $n): float => $total > 0 ? round(($n / $total) * 100, 1) : 0.0;

        $gadsCount = (int) ($row->gads_count ?? 0);
        $socialCount = (int) ($row->social_count ?? 0);
        $directCount = (int) ($row->direct_count ?? 0);
        $organicCount = (int) ($row->organic_count ?? 0);
        $referralCount = (int) ($row->referral_count ?? 0);

        return [
            'total_sessions' => $total,
            'google_ads' => [
                'count' => $gadsCount,
                'leads' => (int) ($row->gads_leads ?? 0),
                'percent' => $pct($gadsCount),
            ],
            'social' => [
                'count' => $socialCount,
                'leads' => (int) ($row->social_leads ?? 0),
                'percent' => $pct($socialCount),
                'facebook' => (int) ($row->fb_count ?? 0),
                'instagram' => (int) ($row->ig_count ?? 0),
                'meta_ads' => (int) ($row->meta_ads_count ?? 0),
                'tiktok' => (int) ($row->tiktok_count ?? 0),
                'other' => (int) ($row->other_social_count ?? 0),
            ],
            'direct' => [
                'count' => $directCount,
                'leads' => (int) ($row->direct_leads ?? 0),
                'percent' => $pct($directCount),
            ],
            'organic' => [
                'count' => $organicCount,
                'leads' => (int) ($row->organic_leads ?? 0),
                'percent' => $pct($organicCount),
            ],
            'referral' => [
                'count' => $referralCount,
                'leads' => (int) ($row->referral_leads ?? 0),
                'percent' => $pct($referralCount),
            ],
        ];
    }
}
