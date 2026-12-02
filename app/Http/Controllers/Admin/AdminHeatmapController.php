<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\HeatmapService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminHeatmapController extends Controller
{
    protected HeatmapService $heatmapService;

    public function __construct(HeatmapService $heatmapService)
    {
        $this->heatmapService = $heatmapService;
    }

    /**
     * Display Heatmap analytics visualizer.
     */
    public function index(Request $request): View
    {
        try {
            $pages = $this->heatmapService->getAvailablePages();
            $selectedPage = $request->input('page', $pages[0]['page_path'] ?? '/');
            $selectedDevice = $request->input('device', 'all');
            $days = (int) $request->input('days', 30);

            $heatmapData = $this->heatmapService->getHeatmapData($selectedPage, $selectedDevice, $days);
            $isEnabled = $this->heatmapService->isEnabled();

            return view('admin.analytics.heatmaps.index', compact('pages', 'selectedPage', 'selectedDevice', 'days', 'heatmapData', 'isEnabled'));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Admin heatmap index error: ' . $e->getMessage(), [
                'exception' => $e,
            ]);

            $pages = [['page_path' => '/', 'count' => 0]];
            $selectedPage = '/';
            $selectedDevice = 'all';
            $days = 30;
            $heatmapData = [
                'page_path' => '/',
                'device_type' => 'all',
                'days' => 30,
                'total_clicks' => 0,
                'clicks' => collect(),
                'top_elements' => collect(),
                'scroll' => [
                    'total_records' => 0,
                    'avg_scroll_percent' => 0,
                    'reach_25' => 0,
                    'reach_50' => 0,
                    'reach_75' => 0,
                    'reach_100' => 0,
                ],
            ];
            $isEnabled = true;

            return view('admin.analytics.heatmaps.index', compact('pages', 'selectedPage', 'selectedDevice', 'days', 'heatmapData', 'isEnabled'));
        }
    }

    /**
     * Async JSON endpoint to get heatmap data for page/device.
     */
    public function getData(Request $request): JsonResponse
    {
        $page = $request->input('page', '/');
        $device = $request->input('device', 'all');
        $days = (int) $request->input('days', 30);

        $data = $this->heatmapService->getHeatmapData($page, $device, $days);

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Purge heatmap logs.
     */
    public function purge(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'days' => 'nullable|integer|min:0|max:3650',
        ]);
        $days = (int) ($validated['days'] ?? 30);
        $res = $this->heatmapService->purgeOldHeatmaps($days);

        return back()->with('success', "Purged {$res['deleted_clicks']} click logs and {$res['deleted_scrolls']} scroll logs older than {$days} days.");
    }

    /**
     * Update heatmap settings.
     */
    public function updateSettings(Request $request): RedirectResponse
    {
        $enabled = $request->boolean('heatmaps_enabled') ? '1' : '0';
        Setting::updateOrCreate(
            ['setting_key' => 'heatmaps_enabled'],
            ['setting_value' => $enabled]
        );
        app(\App\Services\Governance\ConfigAuditService::class)->log(
            section: 'telemetry',
            action: 'update',
            settingKey: 'heatmaps_enabled',
            newValue: $enabled,
            summary: 'Updated heatmap telemetry setting'
        );

        \Illuminate\Support\Facades\Cache::forget('site_settings_cache');
        \Illuminate\Support\Facades\Cache::forget('site_home_cache');
        app(\App\Services\SettingsService::class)->clearCache();

        return back()->with('success', 'Heatmap preferences updated successfully.');
    }
}
