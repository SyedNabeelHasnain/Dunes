<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AbExperiment;
use App\Models\ConversionGoal;
use App\Models\SearchLog;
use App\Services\Cro\ExperimentService;
use App\Services\Governance\ConfigAuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AdminCroController extends Controller
{
    public function index(): View
    {
        $goals = Schema::hasTable('conversion_goals')
            ? ConversionGoal::orderByDesc('is_primary')->orderBy('name')->get()
            : collect();

        $experiments = Schema::hasTable('ab_experiments')
            ? AbExperiment::latest('id')->get()
            : collect();

        $zeroResultSearches = collect();
        $topSearches = collect();
        if (Schema::hasTable('search_logs')) {
            $zeroResultSearches = SearchLog::where('is_zero_result', true)
                ->select('query_normalized', 'scope', DB::raw('COUNT(*) as hits'), DB::raw('MAX(searched_at) as last_seen'))
                ->groupBy('query_normalized', 'scope')
                ->orderByDesc('hits')
                ->limit(20)
                ->get();

            $topSearches = SearchLog::select('query_normalized', 'scope', DB::raw('COUNT(*) as hits'), DB::raw('AVG(results_count) as avg_results'))
                ->groupBy('query_normalized', 'scope')
                ->orderByDesc('hits')
                ->limit(20)
                ->get();
        }

        return view('admin.cro.index', compact('goals', 'experiments', 'zeroResultSearches', 'topSearches'));
    }

    public function storeGoal(Request $request, ConfigAuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'event_name' => 'required|string|max:80|regex:/^[a-zA-Z0-9_\-]+$/',
            'target_route' => 'nullable|string|max:120',
            'value_aed' => 'nullable|numeric|min:0|max:100000',
            'description' => 'nullable|string|max:500',
            'is_primary' => 'nullable|boolean',
        ]);

        $slug = Str::slug($validated['name']);
        $goal = ConversionGoal::updateOrCreate(
            ['slug' => $slug],
            [
                'name' => trim($validated['name']),
                'event_name' => trim($validated['event_name']),
                'target_route' => trim((string) ($validated['target_route'] ?? '')) ?: null,
                'value_aed' => isset($validated['value_aed']) ? (float) $validated['value_aed'] : 0,
                'description' => trim((string) ($validated['description'] ?? '')) ?: null,
                'is_primary' => $request->boolean('is_primary'),
                'is_active' => true,
            ]
        );

        $audit->log(
            section: 'cro',
            action: 'create',
            entityType: ConversionGoal::class,
            entityId: $goal->id,
            newValue: ['slug' => $goal->slug, 'event_name' => $goal->event_name],
            summary: "Saved conversion goal '{$goal->name}'"
        );

        return redirect()->route('admin.cro.index')->with('success', "Conversion goal '{$goal->name}' saved.");
    }

    public function storeExperiment(Request $request, ConfigAuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:160',
            'key' => 'required|string|max:80|regex:/^[a-z0-9_\-]+$/',
            'target_path' => 'nullable|string|max:255',
            'traffic_allocation' => 'required|integer|min:1|max:100',
            'primary_goal_slug' => 'nullable|string|max:120',
            'variant_b_label' => 'nullable|string|max:120',
            'bot_safe_control' => 'nullable|boolean',
        ]);

        $variants = [
            ['key' => 'control', 'label' => 'Control (Original)', 'weight' => 50, 'payload' => []],
            ['key' => 'variant_b', 'label' => trim((string) ($validated['variant_b_label'] ?? 'Variant B')) ?: 'Variant B', 'weight' => 50, 'payload' => []],
        ];

        $experiment = AbExperiment::updateOrCreate(
            ['key' => strtolower(trim($validated['key']))],
            [
                'name' => trim($validated['name']),
                'target_path' => trim((string) ($validated['target_path'] ?? '/')) ?: '/',
                'traffic_allocation' => (int) $validated['traffic_allocation'],
                'primary_goal_slug' => trim((string) ($validated['primary_goal_slug'] ?? '')) ?: null,
                'variants' => $variants,
                'bot_safe_control' => $request->has('bot_safe_control') ? $request->boolean('bot_safe_control') : true,
                'status' => 'draft',
            ]
        );

        ExperimentService::clearCache();
        $audit->log(
            section: 'cro',
            action: 'create',
            entityType: AbExperiment::class,
            entityId: $experiment->id,
            newValue: ['key' => $experiment->key, 'bot_safe_control' => (bool) $experiment->bot_safe_control],
            summary: "Saved A/B experiment '{$experiment->key}'"
        );

        return redirect()->route('admin.cro.index')->with('success', "A/B experiment '{$experiment->name}' saved in draft mode.");
    }

    public function updateExperimentStatus(Request $request, int $id, ConfigAuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:draft,running,paused,completed',
        ]);

        $experiment = AbExperiment::findOrFail($id);
        $oldStatus = $experiment->status;
        $experiment->status = $validated['status'];
        if ($validated['status'] === 'running' && ! $experiment->started_at) {
            $experiment->started_at = now();
        }
        if ($validated['status'] === 'completed') {
            $experiment->ended_at = now();
        }
        $experiment->save();

        ExperimentService::clearCache();
        $audit->log(
            section: 'cro',
            action: 'update',
            entityType: AbExperiment::class,
            entityId: $experiment->id,
            oldValue: ['status' => $oldStatus],
            newValue: ['status' => $experiment->status],
            summary: "Changed A/B experiment '{$experiment->key}' status {$oldStatus} -> {$experiment->status}"
        );

        return redirect()->route('admin.cro.index')->with('success', "Experiment '{$experiment->name}' is now {$experiment->status}.");
    }
}
