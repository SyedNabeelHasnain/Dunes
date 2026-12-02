<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\RunAutoBlogPipelineJob;
use App\Models\AutoBlogKeyword;
use App\Models\AutoBlogRun;
use App\Models\AutoBlogTrendSnapshot;
use App\Models\BlogPost;
use App\Models\Language;
use App\Models\Tour;
use App\Services\Ai\LlmGatewayService;
use App\Services\AutoBlog\AutoBlogPipelineOrchestrator;
use App\Services\AutoBlog\AutoBlogSettingsService;
use App\Services\AutoBlog\DubaiTrendDiscoveryService;
use App\Services\AutoBlog\StockImageAcquisitionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AdminAutoBlogController extends Controller
{
    public function __construct(
        protected AutoBlogSettingsService $settings,
        protected AutoBlogPipelineOrchestrator $orchestrator,
        protected DubaiTrendDiscoveryService $trendService,
        protected LlmGatewayService $llm,
        protected StockImageAcquisitionService $stockMedia
    ) {}

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), ['runs', 'approvals', 'keywords', 'trends', 'settings'], true)
            ? (string) $request->query('tab')
            : 'runs';

        $cfg = $this->settings->all();
        $maskedSecrets = $this->settings->getMaskedSecrets();

        $tz = (string) ($cfg['auto_blog_timezone'] ?? 'Asia/Dubai');
        $todayLocal = now($tz)->toDateString();
        $todayStartUtc = now($tz)->startOfDay()->setTimezone(config('app.timezone', 'UTC'));

        $kpis = [
            'enabled' => $this->settings->isEnabled(),
            'published_total' => AutoBlogRun::where('status', 'published')->count(),
            'pending_approvals' => AutoBlogRun::where('status', 'awaiting_approval')->count(),
            'runs_today' => AutoBlogRun::where('created_at', '>=', $todayStartUtc)->whereIn('status', ['published', 'awaiting_approval', 'running'])->count(),
            'daily_quota' => (int) ($cfg['auto_blog_posts_per_day'] ?? 1),
            'active_keywords' => AutoBlogKeyword::where('is_active', true)->count(),
            'total_keywords' => AutoBlogKeyword::count(),
            'monthly_spend_usd' => $this->llm->getMonthlySpendUsd(),
            'monthly_budget_usd' => (float) ($cfg['auto_blog_monthly_budget_usd'] ?? 25.0),
            'llm_configured' => $this->llm->isConfigured('writer'),
            'active_languages_count' => Language::getActive()->count(),
            'existing_blogs_count' => BlogPost::where('status', 'published')->count(),
        ];

        $recentScores = AutoBlogRun::whereNotNull('quality_report_json')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (AutoBlogRun $r) => $r->overall_quality_score)
            ->filter(fn ($s) => is_int($s));
        $kpis['avg_editor_score'] = $recentScores->isNotEmpty() ? (int) round($recentScores->avg()) : 0;

        $runs = AutoBlogRun::with(['blogPost:id,slug,title,status', 'steps'])
            ->orderByDesc('id')
            ->paginate(15, ['*'], 'runs_page')
            ->withQueryString();

        $pendingApprovals = AutoBlogRun::with(['blogPost.category', 'blogPost.faqs'])
            ->where('status', 'awaiting_approval')
            ->orderByDesc('id')
            ->get();

        $keywords = AutoBlogKeyword::orderByDesc('is_active')
            ->orderByDesc('priority_weight')
            ->orderBy('usage_count')
            ->get();

        $trends = AutoBlogTrendSnapshot::whereDate('trend_date', $todayLocal)
            ->orderByDesc('is_pinned')
            ->orderByRaw("CASE WHEN safety_status = 'safe' THEN 0 ELSE 1 END")
            ->orderByDesc('bridge_score')
            ->orderByDesc('traffic_numeric')
            ->get();

        $tours = Tour::where('status', 'active')->orderBy('priority')->get(['id', 'slug', 'name']);
        $activeLanguages = Language::getActive();

        return view('admin.blog-automation.index', compact(
            'tab',
            'cfg',
            'maskedSecrets',
            'kpis',
            'runs',
            'pendingApprovals',
            'keywords',
            'trends',
            'tours',
            'activeLanguages'
        ));
    }

    public function showRun(int $id): View
    {
        $run = AutoBlogRun::with(['steps', 'blogPost.category', 'blogPost.faqs', 'blogPost.tags'])->findOrFail($id);
        $activeLanguages = Language::getActive();

        return view('admin.blog-automation.show', compact('run', 'activeLanguages'));
    }

    public function startRun(Request $request): JsonResponse|RedirectResponse
    {
        if (! $this->llm->isConfigured('writer')) {
            $msg = 'Please configure an AI LLM API key in Blog Automation > Settings before starting a run.';
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }

            return redirect()->route('admin.blog-automation.index', ['tab' => 'settings'])->with('error', $msg);
        }

        $mode = $request->input('mode', 'manual'); // manual | dry_run | async
        $triggerType = $mode === 'dry_run' ? 'dry_run' : 'manual';

        $run = $this->orchestrator->createRun($triggerType, $request->user()?->id);

        if ($mode === 'async') {
            $run->update(['status' => 'queued']);
            RunAutoBlogPipelineJob::dispatch($run->id);

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'run_id' => $run->id,
                    'status' => $run->status,
                    'message' => "Run #{$run->id} queued for background execution.",
                ]);
            }

            return redirect()->route('admin.blog-automation.runs.show', $run->id)
                ->with('success', "Autonomous blog run #{$run->id} queued cleanly.");
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'run_id' => $run->id,
                'status' => $run->status,
                'current_stage' => $run->current_stage,
                'show_url' => route('admin.blog-automation.runs.show', $run->id),
            ]);
        }

        return redirect()->route('admin.blog-automation.runs.show', $run->id);
    }

    /**
     * Advance exactly one stage via AJAX (prevents Hostinger HTTP timeouts while showing live progress).
     */
    public function stepRun(int $id): JsonResponse
    {
        $run = AutoBlogRun::findOrFail($id);
        $updated = $this->orchestrator->advanceOneStage($run);
        $latestStep = $updated->steps->last();

        return response()->json([
            'success' => $updated->status !== 'failed' && $updated->status !== 'aborted',
            'run_id' => $updated->id,
            'status' => $updated->status,
            'current_stage' => $updated->current_stage,
            'is_terminal' => $updated->isTerminal(),
            'attempts_count' => $updated->attempts_count,
            'max_attempts' => $updated->max_attempts,
            'blog_post_id' => $updated->blog_post_id,
            'quality_score' => $updated->overall_quality_score,
            'error_message' => $updated->error_message,
            'show_url' => route('admin.blog-automation.runs.show', $updated->id),
            'latest_step' => $latestStep ? [
                'stage_key' => $latestStep->stage_key,
                'attempt_number' => $latestStep->attempt_number,
                'status' => $latestStep->status,
                'duration_ms' => $latestStep->duration_ms,
                'score' => $latestStep->score,
                'summary' => $latestStep->summary,
            ] : null,
        ]);
    }

    public function resumeRun(int $id): RedirectResponse
    {
        $run = AutoBlogRun::findOrFail($id);
        $run->update([
            'status' => 'running',
            'error_message' => null,
            'completed_at' => null,
        ]);

        return redirect()->route('admin.blog-automation.runs.show', ['id' => $run->id, 'autostep' => '1'])
            ->with('success', "Resuming Run #{$run->id} from stage [{$run->current_stage}].");
    }

    public function approveRun(Request $request, int $id): RedirectResponse
    {
        $run = AutoBlogRun::findOrFail($id);
        try {
            $post = $this->orchestrator->approveAndPublish($run, $request->user()?->id);

            return redirect()->route('admin.blog-automation.runs.show', $run->id)
                ->with('success', "Approved & published live at /blog/{$post->slug} (all caches flushed & IndexNow pinged).");
        } catch (\Throwable $e) {
            return back()->with('error', 'Approval failed: ' . $e->getMessage());
        }
    }

    public function deleteRun(Request $request, int $id): RedirectResponse
    {
        $run = AutoBlogRun::findOrFail($id);
        if ($request->boolean('delete_draft') && $run->blogPost && $run->blogPost->status === 'draft') {
            $run->blogPost->delete();
        }
        $run->delete();

        return redirect()->route('admin.blog-automation.index', ['tab' => 'runs'])
            ->with('success', 'Run record deleted.');
    }

    public function refreshTrends(): RedirectResponse
    {
        $snapshots = $this->trendService->refreshDailyTrends(true);

        return redirect()->route('admin.blog-automation.index', ['tab' => 'trends'])
            ->with('success', 'Refreshed ' . $snapshots->count() . ' UAE/Dubai trending signals for today.');
    }

    public function togglePinTrend(int $id): RedirectResponse
    {
        $snap = AutoBlogTrendSnapshot::findOrFail($id);
        $snap->is_pinned = ! $snap->is_pinned;
        if ($snap->is_pinned && $snap->safety_status !== 'safe') {
            $snap->safety_status = 'safe';
        }
        $snap->save();

        return redirect()->route('admin.blog-automation.index', ['tab' => 'trends'])
            ->with('success', $snap->is_pinned ? "Pinned '{$snap->keyword}' for next blog run." : "Unpinned '{$snap->keyword}'.");
    }

    public function toggleBlockTrend(int $id): RedirectResponse
    {
        $snap = AutoBlogTrendSnapshot::findOrFail($id);
        $snap->safety_status = $snap->safety_status === 'blocked_manual' ? 'safe' : 'blocked_manual';
        if ($snap->safety_status === 'blocked_manual') {
            $snap->is_pinned = false;
        }
        $snap->save();

        return redirect()->route('admin.blog-automation.index', ['tab' => 'trends'])
            ->with('success', $snap->safety_status === 'blocked_manual' ? "Blocked '{$snap->keyword}'." : "Restored '{$snap->keyword}'.");
    }

    public function storeKeyword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'keyword' => 'required|string|max:180|unique:auto_blog_keywords,keyword',
            'cluster' => 'required|string|max:60',
            'target_tour_slug' => 'nullable|string|max:160',
            'priority_weight' => 'required|integer|min:1|max:10',
            'notes' => 'nullable|string|max:255',
        ]);

        AutoBlogKeyword::create(array_merge($data, ['is_active' => true]));

        return redirect()->route('admin.blog-automation.index', ['tab' => 'keywords'])
            ->with('success', "Added niche keyword '{$data['keyword']}'.");
    }

    public function bulkImportKeywords(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bulk_keywords' => 'required|string|max:20000',
            'cluster' => 'required|string|max:60',
            'target_tour_slug' => 'nullable|string|max:160',
            'priority_weight' => 'required|integer|min:1|max:10',
        ]);

        $lines = preg_split('/[\r\n]+/', $data['bulk_keywords']) ?: [];
        $added = 0;
        foreach ($lines as $line) {
            $kw = trim((string) $line);
            if ($kw === '' || mb_strlen($kw) > 180) {
                continue;
            }
            $exists = AutoBlogKeyword::whereRaw('LOWER(keyword) = ?', [mb_strtolower($kw, 'UTF-8')])->exists();
            if (! $exists) {
                AutoBlogKeyword::create([
                    'keyword' => $kw,
                    'cluster' => $data['cluster'],
                    'target_tour_slug' => ($data['target_tour_slug'] ?? null) ?: null,
                    'priority_weight' => (int) $data['priority_weight'],
                    'is_active' => true,
                ]);
                $added++;
            }
        }

        return redirect()->route('admin.blog-automation.index', ['tab' => 'keywords'])
            ->with('success', "Imported {$added} new niche keyword(s).");
    }

    public function toggleKeyword(int $id): RedirectResponse
    {
        $kw = AutoBlogKeyword::findOrFail($id);
        $kw->is_active = ! $kw->is_active;
        $kw->save();

        return redirect()->route('admin.blog-automation.index', ['tab' => 'keywords'])
            ->with('success', "Keyword '{$kw->keyword}' " . ($kw->is_active ? 'enabled.' : 'paused.'));
    }

    public function destroyKeyword(int $id): RedirectResponse
    {
        $kw = AutoBlogKeyword::findOrFail($id);
        $kw->delete();

        return redirect()->route('admin.blog-automation.index', ['tab' => 'keywords'])
            ->with('success', 'Niche keyword removed.');
    }

    public function toggleMaster(Request $request): RedirectResponse
    {
        $next = $this->settings->isEnabled() ? '0' : '1';
        $this->settings->update(['auto_blog_enabled' => $next]);

        return back()->with('success', $next === '1'
            ? 'Autonomous Blog Engine ENABLED (scheduled slots active).'
            : 'Autonomous Blog Engine PAUSED (manual runs remain available).');
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'auto_blog_posts_per_day' => 'required|integer|min:1|max:5',
            'auto_blog_schedule_times' => 'required|string|max:100',
            'auto_blog_timezone' => 'required|string|max:60',
            'auto_blog_publish_mode' => 'required|in:approval_queue,auto',
            'auto_blog_trend_mode' => 'required|in:bridgeable_top3,strict_raw_top3',
            'auto_blog_trend_geo' => 'required|string|max:10',
            'auto_blog_min_bridge_score' => 'required|integer|min:0|max:95',
            'auto_blog_trend_cooldown_days' => 'required|integer|min:1|max:365',
            'auto_blog_keyword_cooldown_days' => 'required|integer|min:0|max:180',
            'auto_blog_word_min' => 'required|integer|min:400|max:1500',
            'auto_blog_word_max' => 'required|integer|min:600|max:2500|gte:auto_blog_word_min',
            'auto_blog_min_quality_score' => 'required|integer|min:60|max:98',
            'auto_blog_max_topic_attempts' => 'required|integer|min:1|max:6',
            'auto_blog_max_title_similarity' => 'required|numeric|min:0.2|max:0.9',
            'auto_blog_max_body_similarity' => 'required|numeric|min:0.15|max:0.8',
            'auto_blog_llm_provider' => 'required|in:gemini,openai,anthropic,openrouter',
            'auto_blog_llm_model' => 'required|string|max:100',
            'auto_blog_llm_api_key' => 'nullable|string|max:500',
            'auto_blog_critic_provider' => 'required|in:same,gemini,openai,anthropic,openrouter',
            'auto_blog_critic_model' => 'nullable|string|max:100',
            'auto_blog_critic_api_key' => 'nullable|string|max:500',
            'auto_blog_openrouter_base_url' => 'nullable|url|max:255',
            'auto_blog_monthly_budget_usd' => 'required|numeric|min:0|max:5000',
            'auto_blog_stock_priority' => 'required|string|max:120',
            'auto_blog_pexels_api_key' => 'nullable|string|max:500',
            'auto_blog_pixabay_api_key' => 'nullable|string|max:500',
            'auto_blog_images_per_post' => 'required|integer|min:1|max:3',
            'auto_blog_image_format' => 'required|in:webp,avif',
            'auto_blog_translation_engine' => 'required|in:llm,translation_manager',
            'auto_blog_notify_email' => 'nullable|email|max:160',
            'auto_blog_cliche_blacklist' => 'nullable|string|max:15000',
            'auto_blog_safety_blocklist' => 'nullable|string|max:15000',
        ]);

        $payload = array_merge($validated, [
            'auto_blog_enabled' => $request->boolean('auto_blog_enabled') ? '1' : '0',
            'auto_blog_auto_indexnow' => $request->boolean('auto_blog_auto_indexnow') ? '1' : '0',
            'auto_blog_notify_admin' => $request->boolean('auto_blog_notify_admin') ? '1' : '0',
            'auto_blog_active_days' => implode(',', array_values((array) $request->input('auto_blog_active_days', ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun']))),
        ]);

        $this->settings->update($payload);
        app(\App\Services\Governance\ConfigAuditService::class)->log(
            section: 'blog_automation',
            action: 'update',
            newValue: ['keys' => array_keys($payload)],
            summary: 'Updated Autonomous Blog Studio settings'
        );

        return redirect()->route('admin.blog-automation.index', ['tab' => 'settings'])
            ->with('success', 'Autonomous Blog Studio settings saved securely.');
    }

    public function testLlm(Request $request): JsonResponse
    {
        $role = $request->input('role') === 'critic' ? 'critic' : 'writer';

        return response()->json($this->llm->testConnection($role));
    }

    public function testStock(Request $request): JsonResponse
    {
        $provider = (string) $request->input('provider', 'wikimedia');

        return response()->json($this->stockMedia->testProvider($provider));
    }
}
