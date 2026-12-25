<?php

namespace App\Http\Controllers;

use App\Models\WebVitalsMetric;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class RumVitalsController extends Controller
{
    public const BUDGETS = [
        'LCP' => ['good' => 2500.0, 'poor' => 4000.0],
        'INP' => ['good' => 200.0, 'poor' => 500.0],
        'CLS' => ['good' => 0.1, 'poor' => 0.25],
        'FCP' => ['good' => 1800.0, 'poor' => 3000.0],
        'TTFB' => ['good' => 800.0, 'poor' => 1800.0],
    ];

    /**
     * Resolve effective Core Web Vitals budgets combining CMS overrides with Google standards.
     *
     * @return array<string, array{good: float, poor: float}>
     */
    public static function resolveBudgets(): array
    {
        $budgets = self::BUDGETS;
        try {
            $svc = app(SettingsService::class);
            $settingMap = [
                'LCP' => 'rum_budget_lcp',
                'INP' => 'rum_budget_inp',
                'CLS' => 'rum_budget_cls',
                'FCP' => 'rum_budget_fcp',
                'TTFB' => 'rum_budget_ttfb',
            ];
            foreach ($settingMap as $metric => $key) {
                $val = $svc->get($key);
                if (is_numeric($val) && (float) $val > 0) {
                    $good = (float) $val;
                    $budgets[$metric]['good'] = $good;
                    if ($budgets[$metric]['poor'] <= $good) {
                        $budgets[$metric]['poor'] = round($good * 1.6, $metric === 'CLS' ? 3 : 1);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::debug('RumVitalsController custom budget resolution failed, using defaults', ['error' => $e->getMessage()]);
        }

        return $budgets;
    }

    public function store(Request $request): JsonResponse
    {
        // Server-side bot User-Agent filter so crawlers cannot pollute field CWV percentiles
        $ua = strtolower((string) $request->userAgent());
        if ($ua !== '' && preg_match('/bot|crawl|spider|slurp|headlesschrome|lighthouse|pagespeed|gtmetrix|pingdom|curl|wget|python-requests/i', $ua)) {
            return response()->json(['success' => true, 'ignored' => 'bot'], 202);
        }

        $budgets = self::resolveBudgets();
        $allowedMetrics = array_keys($budgets);
        $hasSourceCol = Schema::hasColumn('web_vitals_metrics', 'source');

        // Support batched beacon payload ({ metrics: [{metric_name, metric_value}, ...] })
        if ($request->has('metrics') && is_array($request->input('metrics'))) {
            $validated = $request->validate([
                'page_path' => ['required', 'string', 'max:255'],
                'route_name' => ['nullable', 'string', 'max:128'],
                'locale' => ['nullable', 'string', 'max:12'],
                'device_type' => ['nullable', 'in:mobile,tablet,desktop'],
                'source' => ['nullable', 'in:field,synthetic'],
                'navigation_type' => ['nullable', 'string', 'max:32'],
                'connection_type' => ['nullable', 'string', 'max:32'],
                'metrics' => ['required', 'array', 'min:1', 'max:10'],
                'metrics.*.metric_name' => ['required', Rule::in($allowedMetrics)],
                'metrics.*.metric_value' => ['required', 'numeric', 'min:0', 'max:120000'],
            ]);

            $normalizedPath = '/'.ltrim((string) parse_url($validated['page_path'], PHP_URL_PATH), '/');
            $ratings = [];
            $now = now();
            $sessionId = $request->hasSession() ? $request->session()->getId() : null;

            foreach ($validated['metrics'] as $item) {
                $metric = $item['metric_name'];
                $value = (float) $item['metric_value'];
                $threshold = $budgets[$metric];
                $rating = $value <= $threshold['good']
                    ? 'good'
                    : ($value <= $threshold['poor'] ? 'needs-improvement' : 'poor');

                $row = [
                    'page_path' => $normalizedPath,
                    'route_name' => $validated['route_name'] ?? null,
                    'locale' => $validated['locale'] ?? (app()->getLocale() ?: 'en'),
                    'device_type' => $validated['device_type'] ?? 'desktop',
                    'metric_name' => $metric,
                    'metric_value' => $value,
                    'rating' => $rating,
                    'navigation_type' => $validated['navigation_type'] ?? null,
                    'connection_type' => $validated['connection_type'] ?? null,
                    'session_id' => $sessionId,
                    'recorded_at' => $now,
                ];
                if ($hasSourceCol) {
                    $row['source'] = $validated['source'] ?? 'field';
                }

                WebVitalsMetric::create($row);
                $ratings[$metric] = $rating;
            }

            return response()->json(['success' => true, 'ratings' => $ratings, 'count' => count($ratings)], 201);
        }

        // Backwards-compatible single-metric payload
        $validated = $request->validate([
            'page_path' => ['required', 'string', 'max:255'],
            'route_name' => ['nullable', 'string', 'max:128'],
            'locale' => ['nullable', 'string', 'max:12'],
            'device_type' => ['nullable', 'in:mobile,tablet,desktop'],
            'source' => ['nullable', 'in:field,synthetic'],
            'metric_name' => ['required', Rule::in($allowedMetrics)],
            'metric_value' => ['required', 'numeric', 'min:0', 'max:120000'],
            'navigation_type' => ['nullable', 'string', 'max:32'],
            'connection_type' => ['nullable', 'string', 'max:32'],
        ]);

        $metric = $validated['metric_name'];
        $value = (float) $validated['metric_value'];
        $threshold = $budgets[$metric];
        $rating = $value <= $threshold['good']
            ? 'good'
            : ($value <= $threshold['poor'] ? 'needs-improvement' : 'poor');

        $row = [
            'page_path' => '/'.ltrim((string) parse_url($validated['page_path'], PHP_URL_PATH), '/'),
            'route_name' => $validated['route_name'] ?? null,
            'locale' => $validated['locale'] ?? (app()->getLocale() ?: 'en'),
            'device_type' => $validated['device_type'] ?? 'desktop',
            'metric_name' => $metric,
            'metric_value' => $value,
            'rating' => $rating,
            'navigation_type' => $validated['navigation_type'] ?? null,
            'connection_type' => $validated['connection_type'] ?? null,
            'session_id' => $request->hasSession() ? $request->session()->getId() : null,
            'recorded_at' => now(),
        ];
        if ($hasSourceCol) {
            $row['source'] = $validated['source'] ?? 'field';
        }

        WebVitalsMetric::create($row);

        return response()->json(['success' => true, 'rating' => $rating], 201);
    }
}
