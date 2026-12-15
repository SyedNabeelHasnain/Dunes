<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\VisitorSessionRecording;
use App\Services\SessionRecordingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminSessionRecordingController extends Controller
{
    protected SessionRecordingService $recordingService;

    public function __construct(SessionRecordingService $recordingService)
    {
        $this->recordingService = $recordingService;
    }

    /**
     * Display session recordings dashboard with filters & KPIs.
     */
    public function index(Request $request): View
    {
        try {
            $query = VisitorSessionRecording::query()->orderByRaw('COALESCE(last_event_at, created_at) desc');

            if ($request->filled('device') && $request->device !== 'all') {
                $query->where('device_type', $request->device);
            }

            if ($request->filled('country') && $request->country !== 'all') {
                $query->where('country', $request->country);
            }

            if ($request->filled('inquiry')) {
                if ($request->inquiry === 'yes') {
                    $query->where('has_inquiry', true);
                } elseif ($request->inquiry === 'no') {
                    $query->where('has_inquiry', false);
                }
            }

            if ($request->filled('starred') && $request->starred === '1') {
                $query->where('is_starred', true);
            }

            if ($request->filled('source') && $request->source !== 'all') {
                SessionRecordingService::applySourceFilter($query, (string) $request->source);
            }

            if ($request->filled('search')) {
                $s = trim($request->search);
                $query->where(function ($q) use ($s) {
                    $q->where('session_id', 'like', "%{$s}%")
                      ->orWhere('client_ip', 'like', "%{$s}%")
                      ->orWhere('city', 'like', "%{$s}%")
                      ->orWhere('landing_page', 'like', "%{$s}%")
                      ->orWhere('traffic_channel', 'like', "%{$s}%")
                      ->orWhere('utm_source', 'like', "%{$s}%")
                      ->orWhere('utm_campaign', 'like', "%{$s}%")
                      ->orWhere('referrer_url', 'like', "%{$s}%");
                });
            }

            if ($request->filled('days') && is_numeric($request->days)) {
                $query->where('created_at', '>=', now()->subDays((int) $request->days));
            }

            $recordings = $query->paginate(25)->withQueryString();
            $stats = $this->recordingService->getStorageStats();
            $sourceInsights = $this->recordingService->getTrafficSourceInsights();

            // Get unique countries for filter dropdown
            $countries = VisitorSessionRecording::whereNotNull('country')
                ->where('country', '!=', '')
                ->distinct()
                ->orderBy('country')
                ->pluck('country');

            return view('admin.analytics.recordings.index', compact('recordings', 'stats', 'sourceInsights', 'countries'));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Admin recordings index error: ' . $e->getMessage(), [
                'exception' => $e,
            ]);

            $recordings = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 25);
            $stats = [
                'total_recordings' => 0,
                'starred_recordings' => 0,
                'inquiries_recordings' => 0,
                'total_bytes' => 0,
                'formatted_bytes' => '0 KB',
                'total_duration_sec' => 0,
                'formatted_duration' => '0m',
                'retention_days' => 14,
                'is_enabled' => true,
            ];
            $sourceInsights = [
                'total_sessions' => 0,
                'google_ads' => ['count' => 0, 'leads' => 0, 'percent' => 0.0],
                'social' => ['count' => 0, 'leads' => 0, 'percent' => 0.0, 'facebook' => 0, 'instagram' => 0, 'meta_ads' => 0, 'tiktok' => 0, 'other' => 0],
                'direct' => ['count' => 0, 'leads' => 0, 'percent' => 0.0],
                'organic' => ['count' => 0, 'leads' => 0, 'percent' => 0.0],
                'referral' => ['count' => 0, 'leads' => 0, 'percent' => 0.0],
            ];
            $countries = collect();

            return view('admin.analytics.recordings.index', compact('recordings', 'stats', 'sourceInsights', 'countries'));
        }
    }

    /**
     * Return events for a session replay via JSON.
     */
    public function events(int|string $id): JsonResponse
    {
        $recording = is_numeric($id)
            ? VisitorSessionRecording::find($id)
            : VisitorSessionRecording::where('session_id', $id)->first();

        if (! $recording) {
            return response()->json(['success' => false, 'message' => 'Recording not found.'], 404);
        }

        $prepared = $this->recordingService->prepareEventsForPlayback($recording);
        $insights = $this->recordingService->buildSessionInsights($recording, $prepared);

        return response()->json([
            'success' => true,
            'replayable' => $prepared['replayable'],
            'has_full_snapshot' => $prepared['has_full_snapshot'],
            'has_meta' => $prepared['has_meta'],
            'recommended_meta' => $prepared['recommended_meta'] ?? null,
            'reason' => $prepared['reason'],
            'pages' => $prepared['pages'],
            'duration_ms' => $prepared['duration_ms'],
            'insights' => $insights,
            'recording' => [
                'id' => $recording->id,
                'session_id' => $recording->session_id,
                'client_ip' => $recording->client_ip,
                'country' => $recording->country,
                'city' => $recording->city,
                'device_type' => $recording->device_type,
                'browser_name' => $recording->browser_name,
                'os_name' => $recording->os_name,
                'landing_page' => $recording->landing_page,
                'exit_page' => $recording->exit_page,
                'traffic_channel' => $recording->normalized_channel,
                'source_detail' => $recording->source_detail,
                'utm_source' => $recording->utm_source,
                'utm_medium' => $recording->utm_medium,
                'utm_campaign' => $recording->utm_campaign,
                'referrer_url' => $recording->referrer_url,
                'has_gclid' => ! empty($recording->gclid),
                'has_fbclid' => ! empty($recording->fbclid),
                'engagement_label' => $insights['engagement_label'] ?? 'Browsing',
                'max_scroll_percent' => (int) ($recording->max_scroll_percent ?? 0),
                'clicks_count' => (int) ($recording->clicks_count ?? 0),
                'pages_count' => (int) ($recording->pages_count ?: 1),
                'duration_seconds' => $recording->duration_seconds,
                'formatted_duration' => $recording->formatted_duration,
                'events_count' => $recording->events_count,
                'file_size' => $recording->formatted_file_size,
                'is_starred' => (bool) $recording->is_starred,
                'has_inquiry' => (bool) $recording->has_inquiry,
                'created_at' => $recording->created_at?->format('M d, Y h:i A'),
                'relative_time' => $recording->last_event_at?->diffForHumans() ?? $recording->created_at?->diffForHumans(),
            ],
            'events' => $prepared['events'],
            'events_count' => count($prepared['events']),
        ]);
    }

    /**
     * Toggle starred status on a recording.
     */
    public function toggleStar(int $id, Request $request): JsonResponse|RedirectResponse
    {
        $recording = VisitorSessionRecording::findOrFail($id);
        $recording->is_starred = ! $recording->is_starred;
        $recording->save();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'is_starred' => (bool) $recording->is_starred,
                'message' => $recording->is_starred ? 'Recording starred and protected from auto-purge.' : 'Recording unstarred.',
            ]);
        }

        return back()->with('success', $recording->is_starred ? 'Recording starred.' : 'Recording unstarred.');
    }

    /**
     * Delete an individual recording.
     */
    public function destroy(int $id, Request $request): JsonResponse|RedirectResponse
    {
        $recording = VisitorSessionRecording::findOrFail($id);
        $this->recordingService->deleteRecording($recording);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Recording deleted successfully.',
            ]);
        }

        return back()->with('success', 'Session recording deleted successfully.');
    }

    /**
     * Bulk purge recordings.
     */
    public function purge(Request $request): RedirectResponse
    {
        $request->validate([
            'mode' => 'nullable|in:expired,all',
            'days' => 'nullable|integer|min:1|max:365',
        ]);

        $mode = $request->input('mode', 'expired');

        if ($mode === 'all') {
            $keepStarred = ! $request->boolean('include_starred');
            $res = $this->recordingService->purgeAllRecordings($keepStarred);
            $count = $res['deleted_count'];
            return back()->with('success', "Purged {$count} recording(s) completely.");
        }

        $days = $request->filled('days') ? (int) $request->days : null;
        $res = $this->recordingService->purgeOldRecordings($days);
        $count = $res['deleted_count'];
        $d = $res['retention_days'] ?? ($days ?? 14);

        return back()->with('success', "Purged {$count} recording(s) older than {$d} days.");
    }

    /**
     * Update session recording settings.
     */
    public function updateSettings(Request $request): RedirectResponse
    {
        $request->validate([
            'session_recordings_retention_days' => 'required|integer|min:1|max:365',
            'session_recordings_enabled' => 'nullable|boolean',
        ]);

        $enabled = $request->boolean('session_recordings_enabled') ? '1' : '0';
        Setting::updateOrCreate(
            ['setting_key' => 'session_recordings_retention_days'],
            ['setting_value' => (string) $request->session_recordings_retention_days]
        );

        Setting::updateOrCreate(
            ['setting_key' => 'session_recordings_enabled'],
            ['setting_value' => $enabled]
        );
        app(\App\Services\Governance\ConfigAuditService::class)->log(
            section: 'telemetry',
            action: 'update',
            newValue: ['session_recordings_enabled' => $enabled, 'retention_days' => (int) $request->session_recordings_retention_days],
            summary: 'Updated session recording settings'
        );

        app(\App\Services\SettingsService::class)->clearCache();

        return back()->with('success', 'Session recording preferences updated successfully.');
    }
}
