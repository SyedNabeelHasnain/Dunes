@extends('layouts.admin')

@section('page_title', 'Autonomous Blog Studio')

@section('content')
<div class="space-y-6" x-data="autoBlogStudioApp()">

    @if(session('success'))
        <div class="p-3.5 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold flex items-center gap-2">
            <i class="bi bi-check-circle-fill text-emerald-600 text-sm"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if(session('error'))
        <div class="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold flex items-center gap-2">
            <i class="bi bi-exclamation-triangle-fill text-rose-600 text-sm"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif
    @if($errors->any())
        <div class="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">
            <div class="font-bold mb-1">Please fix the following validation issues:</div>
            <ul class="list-disc ps-5 space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Header & Primary Actions -->
    <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 flex-wrap">
                <h1 class="text-2xl font-black text-slate-900 tracking-tight">Autonomous Blog Studio</h1>
                @if($kpis['enabled'])
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-300 inline-flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        Autopilot Active ({{ $kpis['daily_quota'] }}/day)
                    </span>
                @else
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-slate-100 text-slate-700 border border-slate-300">
                        Autopilot Paused
                    </span>
                @endif
                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold {{ ($cfg['auto_blog_publish_mode'] ?? 'approval_queue') === 'auto' ? 'bg-amber-100 text-amber-900 border border-amber-300' : 'bg-indigo-100 text-indigo-800 border border-indigo-300' }}">
                    {{ ($cfg['auto_blog_publish_mode'] ?? 'approval_queue') === 'auto' ? 'Auto-Publish Live' : 'Approval Queue Mode' }}
                </span>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-sky-50 text-sky-800 border border-sky-200">
                    {{ $kpis['active_languages_count'] }} Active Languages
                </span>
            </div>
            <p class="text-xs text-slate-500 mt-1">
                11-Stage Editorial Engine: Daily UAE Google Trends (Top 3) + 3 CMS Niche Keywords, Human-Editor Critique, 4-Layer Deduplication, Free Stock DAM Media, and Multi-Language RTL QA.
            </p>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
            <form method="POST" action="{{ route('admin.blog-automation.toggle-master') }}">
                @csrf
                <button type="submit" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border text-xs font-bold transition cursor-pointer {{ $kpis['enabled'] ? 'bg-rose-50 border-rose-200 text-rose-700 hover:bg-rose-100' : 'bg-emerald-50 border-emerald-200 text-emerald-700 hover:bg-emerald-100' }}">
                    <i class="bi {{ $kpis['enabled'] ? 'bi-pause-circle-fill' : 'bi-play-circle-fill' }}"></i>
                    <span>{{ $kpis['enabled'] ? 'Pause Autopilot' : 'Enable Autopilot' }}</span>
                </button>
            </form>

            <button type="button"
                    @click="launchLiveRun('dry_run')"
                    :disabled="runningLive"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-bold shadow-2xs transition cursor-pointer disabled:opacity-50">
                <i class="bi bi-flask text-indigo-600"></i>
                <span>Dry-Run Test</span>
            </button>

            <button type="button"
                    @click="launchLiveRun('manual')"
                    :disabled="runningLive"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-primary hover:bg-primary-dark text-white text-xs font-bold shadow-xs transition cursor-pointer disabled:opacity-50">
                <i class="bi bi-stars"></i>
                <span>Generate Blog Now</span>
            </button>
        </div>
    </div>

    @if(! $kpis['llm_configured'])
        <div class="p-4 rounded-2xl bg-amber-50 border border-amber-300 text-amber-900 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-start gap-2.5 text-xs">
                <i class="bi bi-key-fill text-amber-600 text-base mt-0.5"></i>
                <div>
                    <div class="font-extrabold">AI LLM API Key Required to Run Generation</div>
                    <div class="text-amber-800 mt-0.5">Add your Gemini, OpenAI, Anthropic Claude, or OpenRouter API key in the Settings tab (stored encrypted) and click Test Connection.</div>
                </div>
            </div>
            <a href="{{ route('admin.blog-automation.index', ['tab' => 'settings']) }}" class="px-3.5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold shrink-0 text-center">
                Configure AI Key
            </a>
        </div>
    @endif

    <!-- 5 Executive KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Auto-Published</div>
            <div class="text-2xl font-black text-slate-900 mt-1">{{ number_format($kpis['published_total']) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">Catalog Total: <strong>{{ $kpis['existing_blogs_count'] }}</strong> live</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Today's Quota</div>
            <div class="text-2xl font-black text-slate-900 mt-1">{{ $kpis['runs_today'] }} / {{ $kpis['daily_quota'] }}</div>
            <div class="text-[11px] text-slate-500 mt-1">Slots: <strong>{{ $cfg['auto_blog_schedule_times'] ?? '09:30' }}</strong> DXB</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Avg Editor Score</div>
            <div class="text-2xl font-black text-emerald-700 mt-1">{{ $kpis['avg_editor_score'] > 0 ? $kpis['avg_editor_score'] . '/100' : '—' }}</div>
            <div class="text-[11px] text-slate-500 mt-1">Pass Gate: <strong>&ge; {{ $cfg['auto_blog_min_quality_score'] ?? 85 }}/100</strong></div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Niche Keyword Bank</div>
            <div class="text-2xl font-black text-slate-900 mt-1">{{ $kpis['active_keywords'] }}</div>
            <div class="text-[11px] text-slate-500 mt-1">Active of {{ $kpis['total_keywords'] }} stored</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Monthly AI Spend</div>
            <div class="text-2xl font-black text-slate-900 mt-1">${{ number_format($kpis['monthly_spend_usd'], 3) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">Cap: <strong>${{ number_format($kpis['monthly_budget_usd'], 2) }}</strong>/mo</div>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <div class="flex items-center gap-2 border-b border-slate-200 overflow-x-auto pb-0.5">
        @php
            $tabs = [
                'runs' => ['label' => 'Pipeline Runs', 'icon' => 'bi-activity', 'badge' => null],
                'approvals' => ['label' => 'Approval Queue', 'icon' => 'bi-check2-square', 'badge' => $kpis['pending_approvals'] > 0 ? $kpis['pending_approvals'] : null],
                'keywords' => ['label' => 'Niche Keyword Bank', 'icon' => 'bi-tags-fill', 'badge' => $kpis['active_keywords']],
                'trends' => ['label' => 'Dubai / UAE Trends', 'icon' => 'bi-graph-up-arrow', 'badge' => $trends->count()],
                'settings' => ['label' => 'AI, Stock & Rules Settings', 'icon' => 'bi-sliders', 'badge' => null],
            ];
        @endphp
        @foreach($tabs as $tKey => $tMeta)
            <a href="{{ route('admin.blog-automation.index', ['tab' => $tKey]) }}"
               class="inline-flex items-center gap-2 px-4 py-2.5 text-xs font-bold border-b-2 transition whitespace-nowrap {{ $tab === $tKey ? 'border-primary text-primary' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
                <i class="bi {{ $tMeta['icon'] }}"></i>
                <span>{{ $tMeta['label'] }}</span>
                @if($tMeta['badge'] !== null)
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-black {{ $tKey === 'approvals' ? 'bg-amber-100 text-amber-900' : 'bg-slate-100 text-slate-600' }}">{{ $tMeta['badge'] }}</span>
                @endif
            </a>
        @endforeach
    </div>

    <!-- TAB 1: PIPELINE RUNS -->
    @if($tab === 'runs')
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            @if($runs->isEmpty())
                <div class="p-12 text-center">
                    <div class="w-14 h-14 rounded-2xl bg-orange-50 text-primary flex items-center justify-center mx-auto mb-3 text-2xl">
                        <i class="bi bi-cpu-fill"></i>
                    </div>
                    <h3 class="text-base font-bold text-slate-900">No Autonomous Blog Runs Yet</h3>
                    <p class="text-xs text-slate-500 max-w-md mx-auto mt-1">
                        Configure your AI provider key in Settings, then click <strong>Dry-Run Test</strong> or <strong>Generate Blog Now</strong> to watch the 11-stage editorial pipeline execute live.
                    </p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 border-b border-slate-200 text-slate-500 uppercase tracking-wider text-[10px] font-bold">
                            <tr>
                                <th class="py-3 px-4">Run</th>
                                <th class="py-3 px-4">Topic &amp; Keywords</th>
                                <th class="py-3 px-4">Stage / Attempts</th>
                                <th class="py-3 px-4">Editor Score</th>
                                <th class="py-3 px-4">Cost &amp; Model</th>
                                <th class="py-3 px-4">Status</th>
                                <th class="py-3 px-4 text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($runs as $run)
                                <tr class="hover:bg-slate-50/70 transition">
                                    <td class="py-3.5 px-4 whitespace-nowrap">
                                        <div class="font-black text-slate-900">#{{ $run->id }}</div>
                                        <div class="text-[11px] text-slate-400 capitalize">{{ str_replace('_', ' ', $run->trigger_type) }} &bull; {{ $run->created_at?->diffForHumans() }}</div>
                                    </td>
                                    <td class="py-3.5 px-4 max-w-md">
                                        <div class="font-bold text-slate-900 truncate">{{ $run->chosen_topic_json['title'] ?? 'Topic ideation in progress...' }}</div>
                                        <div class="text-[11px] text-slate-500 truncate mt-0.5">
                                            Trends: {{ implode(', ', array_slice(array_column((array) ($run->selected_trends_json ?? []), 'keyword'), 0, 3)) ?: '—' }}
                                        </div>
                                    </td>
                                    <td class="py-3.5 px-4 whitespace-nowrap">
                                        <span class="font-mono text-[11px] text-slate-700">{{ $run->current_stage }}</span>
                                        <div class="text-[10px] text-slate-400 mt-0.5">Attempts: {{ $run->attempts_count }}/{{ $run->max_attempts }} &bull; {{ $run->steps->count() }} steps</div>
                                    </td>
                                    <td class="py-3.5 px-4 whitespace-nowrap">
                                        @if($run->overall_quality_score !== null)
                                            <span class="px-2 py-0.5 rounded-full text-[11px] font-black {{ $run->overall_quality_score >= 85 ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                                {{ $run->overall_quality_score }}/100
                                            </span>
                                        @else
                                            <span class="text-slate-400">—</span>
                                        @endif
                                    </td>
                                    <td class="py-3.5 px-4 whitespace-nowrap">
                                        <div class="font-semibold text-slate-800">${{ number_format((float) $run->estimated_cost_usd, 4) }}</div>
                                        <div class="text-[10px] text-slate-400">{{ $run->llm_model ?: '—' }}</div>
                                    </td>
                                    <td class="py-3.5 px-4 whitespace-nowrap">
                                        @php
                                            $badgeClass = match ($run->status) {
                                                'published' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                                'awaiting_approval' => 'bg-amber-100 text-amber-900 border-amber-300',
                                                'dry_run_completed' => 'bg-indigo-100 text-indigo-800 border-indigo-200',
                                                'running', 'queued' => 'bg-sky-100 text-sky-800 border-sky-200',
                                                default => 'bg-rose-100 text-rose-800 border-rose-200',
                                            };
                                        @endphp
                                        <span class="px-2.5 py-0.5 rounded-full border text-[10px] font-black uppercase {{ $badgeClass }}">
                                            {{ str_replace('_', ' ', $run->status) }}
                                        </span>
                                    </td>
                                    <td class="py-3.5 px-4 text-end whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1.5">
                                            <a href="{{ route('admin.blog-automation.runs.show', $run->id) }}" class="px-2.5 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-[11px] font-bold">
                                                Inspect
                                            </a>
                                            @if($run->status === 'failed')
                                                <form method="POST" action="{{ route('admin.blog-automation.runs.resume', $run->id) }}">
                                                    @csrf
                                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-amber-100 hover:bg-amber-200 text-amber-900 text-[11px] font-bold cursor-pointer">Resume</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($runs->hasPages())
                    <div class="p-4 border-t border-slate-100">{{ $runs->links() }}</div>
                @endif
            @endif
        </div>
    @endif

    <!-- TAB 2: HUMAN APPROVAL QUEUE -->
    @if($tab === 'approvals')
        <div class="space-y-4">
            @forelse($pendingApprovals as $appRun)
                @php $post = $appRun->blogPost; @endphp
                <div class="bg-white rounded-2xl border border-amber-200 shadow-xs p-5 flex flex-col lg:flex-row items-start justify-between gap-4">
                    <div class="flex items-start gap-4 min-w-0">
                        @if($post)
                            <img src="{{ $post->featured_image_url }}" alt="{{ $post->featured_image_alt ?: $post->title }}" width="160" height="100" class="w-36 h-24 rounded-xl object-cover border border-slate-200 shrink-0">
                        @endif
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-amber-100 text-amber-900">Run #{{ $appRun->id }}</span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-800">Editor Score: {{ $appRun->overall_quality_score ?? 0 }}/100</span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 text-sky-800">{{ count((array) ($appRun->verification_report_json['locales'] ?? [])) }} Locales Verified</span>
                            </div>
                            <h3 class="text-base font-black text-slate-900 mt-1.5">{{ $post?->getTranslation('title', 'en', true) ?: ($appRun->chosen_topic_json['title'] ?? 'Draft Article') }}</h3>
                            @if($post && $post->hasTranslation('title', 'ar'))
                                <div class="text-sm font-bold text-slate-600 mt-0.5" dir="rtl">{{ $post->getTranslation('title', 'ar', false) }}</div>
                            @endif
                            <p class="text-xs text-slate-500 mt-1 line-clamp-2">{{ $post?->getTranslation('excerpt', 'en', true) }}</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0 flex-wrap">
                        <a href="{{ route('admin.blog-automation.runs.show', $appRun->id) }}" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold">
                            Preview EN &amp; AR
                        </a>
                        @if($post)
                            <a href="{{ route('admin.blogs.edit', $post->id) }}" class="px-3.5 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-bold">
                                Edit Draft
                            </a>
                        @endif
                        <form method="POST" action="{{ route('admin.blog-automation.runs.approve', $appRun->id) }}">
                            @csrf
                            <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs cursor-pointer">
                                <i class="bi bi-check2-circle me-1"></i> Approve &amp; Publish Live
                            </button>
                        </form>
                    </div>
                </div>
            @empty
                <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center text-xs text-slate-500">
                    No drafts waiting in the Approval Queue.
                </div>
            @endforelse
        </div>
    @endif

    <!-- TAB 3: NICHE KEYWORD BANK -->
    @if($tab === 'keywords')
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <!-- Add Single & Bulk Import -->
            <div class="space-y-5">
                <form method="POST" action="{{ route('admin.blog-automation.keywords.store') }}" class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-3">
                    @csrf
                    <h3 class="text-sm font-black text-slate-900">Add Niche Keyword</h3>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Market / Audience Keyword</label>
                        <input type="text" name="keyword" required placeholder="e.g. private red dune safari Dubai families" class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200">
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Cluster</label>
                            <select name="cluster" class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200">
                                @foreach(\App\Models\AutoBlogKeyword::CLUSTERS as $cKey => $cLabel)
                                    <option value="{{ $cKey }}">{{ $cLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Weight (1-10)</label>
                            <input type="number" name="priority_weight" value="7" min="1" max="10" class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200">
                        </div>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Target Commercial Tour (Optional)</label>
                        <select name="target_tour_slug" class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200">
                            <option value="">Auto-detect best tour</option>
                            @foreach($tours as $tour)
                                <option value="{{ $tour->slug }}">{{ $tour->getTranslation('name', 'en', true) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="w-full py-2 rounded-xl bg-primary hover:bg-primary-dark text-white text-xs font-bold cursor-pointer">
                        <i class="bi bi-plus-lg me-1"></i> Save Keyword
                    </button>
                </form>

                <form method="POST" action="{{ route('admin.blog-automation.keywords.bulk') }}" class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-3">
                    @csrf
                    <h3 class="text-sm font-black text-slate-900">Bulk Import (One Per Line)</h3>
                    <textarea name="bulk_keywords" rows="5" required placeholder="Dubai sunrise quad biking&#10;Abu Dhabi Louvre tour from Dubai&#10;Marina catamaran sunset dinner" class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200"></textarea>
                    <div class="grid grid-cols-2 gap-2.5">
                        <select name="cluster" class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200">
                            @foreach(\App\Models\AutoBlogKeyword::CLUSTERS as $cKey => $cLabel)
                                <option value="{{ $cKey }}">{{ $cLabel }}</option>
                            @endforeach
                        </select>
                        <input type="number" name="priority_weight" value="6" min="1" max="10" class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200">
                    </div>
                    <input type="hidden" name="target_tour_slug" value="">
                    <button type="submit" class="w-full py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold cursor-pointer">
                        Import Keywords
                    </button>
                </form>
            </div>

            <!-- Keyword Table -->
            <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 border-b border-slate-200 text-slate-500 uppercase tracking-wider text-[10px] font-bold">
                            <tr>
                                <th class="py-3 px-4">Keyword</th>
                                <th class="py-3 px-4">Cluster</th>
                                <th class="py-3 px-4 text-center">Weight</th>
                                <th class="py-3 px-4 text-center">Used</th>
                                <th class="py-3 px-4">Status</th>
                                <th class="py-3 px-4 text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($keywords as $kw)
                                <tr class="hover:bg-slate-50/70">
                                    <td class="py-3 px-4">
                                        <div class="font-bold text-slate-900">{{ $kw->keyword }}</div>
                                        @if($kw->target_tour_slug)
                                            <div class="text-[10px] text-slate-400 font-mono">/{{ $kw->target_tour_slug }}</div>
                                        @endif
                                    </td>
                                    <td class="py-3 px-4">
                                        <span class="px-2 py-0.5 rounded-lg bg-slate-100 text-slate-700 text-[10px] font-bold">{{ \App\Models\AutoBlogKeyword::CLUSTERS[$kw->cluster] ?? $kw->cluster }}</span>
                                    </td>
                                    <td class="py-3 px-4 text-center font-bold">{{ $kw->priority_weight }}</td>
                                    <td class="py-3 px-4 text-center">
                                        <span class="font-bold">{{ $kw->usage_count }}</span>
                                        @if($kw->last_used_at)
                                            <div class="text-[10px] text-slate-400">{{ $kw->last_used_at->diffForHumans() }}</div>
                                        @endif
                                    </td>
                                    <td class="py-3 px-4">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $kw->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500' }}">
                                            {{ $kw->is_active ? 'Active' : 'Paused' }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-4 text-end whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1">
                                            <form method="POST" action="{{ route('admin.blog-automation.keywords.toggle', $kw->id) }}">
                                                @csrf
                                                <button type="submit" class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-semibold cursor-pointer">
                                                    {{ $kw->is_active ? 'Pause' : 'Enable' }}
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.blog-automation.keywords.destroy', $kw->id) }}" onsubmit="return confirm('Delete this niche keyword?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 cursor-pointer"><i class="bi bi-trash"></i></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <!-- TAB 4: LIVE DUBAI / UAE TRENDS EXPLORER -->
    @if($tab === 'trends')
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="p-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-black text-slate-900">Today's Dubai / UAE Trending Signals ({{ strtoupper($cfg['auto_blog_trend_geo'] ?? 'AE') }})</h3>
                    <p class="text-[11px] text-slate-500">Live feed from Google Trends UAE RSS + Dubai Tourism/Events RSS. Pin high-value trends or block off-brand terms.</p>
                </div>
                <form method="POST" action="{{ route('admin.blog-automation.trends.refresh') }}">
                    @csrf
                    <button type="submit" class="px-3.5 py-2 rounded-xl bg-primary hover:bg-primary-dark text-white text-xs font-bold cursor-pointer">
                        <i class="bi bi-arrow-clockwise me-1"></i> Refresh UAE Trends Now
                    </button>
                </form>
            </div>

            @if($trends->isEmpty())
                <div class="p-10 text-center text-xs text-slate-500">
                    No trend snapshot cached for today yet. Click <strong>Refresh UAE Trends Now</strong> above.
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 border-b border-slate-200 text-slate-500 uppercase tracking-wider text-[10px] font-bold">
                            <tr>
                                <th class="py-3 px-4">Trend Keyword</th>
                                <th class="py-3 px-4">Feed &amp; Volume</th>
                                <th class="py-3 px-4">Bridgeability</th>
                                <th class="py-3 px-4">Editorial Angle</th>
                                <th class="py-3 px-4">Safety</th>
                                <th class="py-3 px-4 text-end">Controls</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($trends as $tr)
                                <tr class="hover:bg-slate-50/70 {{ $tr->is_pinned ? 'bg-amber-50/40' : '' }}">
                                    <td class="py-3 px-4">
                                        <div class="font-bold text-slate-900 flex items-center gap-1.5">
                                            @if($tr->is_pinned)<i class="bi bi-pin-angle-fill text-amber-500"></i>@endif
                                            <span>{{ $tr->keyword }}</span>
                                        </div>
                                        @if(! empty($tr->news_context_json[0]))
                                            <div class="text-[10px] text-slate-400 truncate max-w-xs mt-0.5">{{ $tr->news_context_json[0] }}</div>
                                        @endif
                                    </td>
                                    <td class="py-3 px-4 whitespace-nowrap">
                                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-bold">{{ $tr->source_feed }}</span>
                                        <div class="text-[10px] text-slate-400 mt-0.5">{{ $tr->approx_traffic ?: 'Trending' }}</div>
                                    </td>
                                    <td class="py-3 px-4 whitespace-nowrap">
                                        @php $bs = (int) ($tr->bridge_score ?? 0); @endphp
                                        <div class="flex items-center gap-2">
                                            <div class="w-16 h-1.5 rounded-full bg-slate-100 overflow-hidden">
                                                <div class="h-full rounded-full {{ $bs >= 70 ? 'bg-emerald-500' : ($bs >= 55 ? 'bg-amber-500' : 'bg-rose-400') }}" style="width: {{ $bs }}%"></div>
                                            </div>
                                            <span class="font-bold text-slate-800">{{ $bs }}/100</span>
                                        </div>
                                    </td>
                                    <td class="py-3 px-4 max-w-xs text-[11px] text-slate-600">{{ $tr->bridge_angle ?: '—' }}</td>
                                    <td class="py-3 px-4 whitespace-nowrap">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $tr->safety_status === 'safe' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                            {{ $tr->safety_status }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-4 text-end whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1">
                                            <form method="POST" action="{{ route('admin.blog-automation.trends.pin', $tr->id) }}">
                                                @csrf
                                                <button type="submit" class="px-2 py-1 rounded-lg text-[11px] font-semibold cursor-pointer {{ $tr->is_pinned ? 'bg-amber-200 text-amber-900' : 'bg-slate-100 hover:bg-amber-100 text-slate-700' }}">
                                                    {{ $tr->is_pinned ? 'Unpin' : 'Pin' }}
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.blog-automation.trends.block', $tr->id) }}">
                                                @csrf
                                                <button type="submit" class="px-2 py-1 rounded-lg text-[11px] font-semibold cursor-pointer {{ $tr->safety_status === 'blocked_manual' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-50 hover:bg-rose-100 text-rose-700' }}">
                                                    {{ $tr->safety_status === 'blocked_manual' ? 'Restore' : 'Block' }}
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif

    <!-- TAB 5: SETTINGS & AI / STOCK CONFIGURATION -->
    @if($tab === 'settings')
        <form method="POST" action="{{ route('admin.blog-automation.settings.update') }}" class="space-y-5">
            @csrf

            <!-- Schedule & Publishing -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-4">
                <h3 class="text-sm font-black text-slate-900 border-b border-slate-100 pb-2">1. Schedule, Cadence &amp; Publish Governance</h3>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                    <div class="flex items-center justify-between p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <div>
                            <div class="font-bold text-slate-900">Enable Scheduled Autopilot</div>
                            <div class="text-[11px] text-slate-500">Cron checks Dubai schedule slots</div>
                        </div>
                        <input type="checkbox" name="auto_blog_enabled" value="1" {{ ($cfg['auto_blog_enabled'] ?? '0') === '1' ? 'checked' : '' }} class="w-4 h-4 accent-primary">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Posts Per Day (1-5)</label>
                        <input type="number" name="auto_blog_posts_per_day" min="1" max="5" value="{{ $cfg['auto_blog_posts_per_day'] ?? 1 }}" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Schedule Times (HH:MM comma-separated)</label>
                        <input type="text" name="auto_blog_schedule_times" value="{{ $cfg['auto_blog_schedule_times'] ?? '09:30,16:30' }}" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Timezone</label>
                        <input type="text" name="auto_blog_timezone" value="{{ $cfg['auto_blog_timezone'] ?? 'Asia/Dubai' }}" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Publish Mode</label>
                        <select name="auto_blog_publish_mode" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                            <option value="approval_queue" {{ ($cfg['auto_blog_publish_mode'] ?? '') === 'approval_queue' ? 'selected' : '' }}>Human Approval Queue (Recommended Initial)</option>
                            <option value="auto" {{ ($cfg['auto_blog_publish_mode'] ?? '') === 'auto' ? 'selected' : '' }}>100% Auto-Publish After All QA Checks Pass</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Google Trends Strategy</label>
                        <select name="auto_blog_trend_mode" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                            <option value="bridgeable_top3" {{ ($cfg['auto_blog_trend_mode'] ?? '') === 'bridgeable_top3' ? 'selected' : '' }}>Travel-Bridgeable Top 3 + Dubai Events RSS</option>
                            <option value="strict_raw_top3" {{ ($cfg['auto_blog_trend_mode'] ?? '') === 'strict_raw_top3' ? 'selected' : '' }}>Strict Raw Top 3 Google Trends UAE</option>
                        </select>
                    </div>
                </div>
                <div class="flex items-center gap-3 flex-wrap text-xs pt-1">
                    <span class="text-[11px] font-bold text-slate-500 uppercase">Active Days:</span>
                    @php $selDays = explode(',', strtolower((string) ($cfg['auto_blog_active_days'] ?? 'mon,tue,wed,thu,fri,sat,sun'))); @endphp
                    @foreach(['mon' => 'Mon', 'tue' => 'Tue', 'wed' => 'Wed', 'thu' => 'Thu', 'fri' => 'Fri', 'sat' => 'Sat', 'sun' => 'Sun'] as $dk => $dl)
                        <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-50 border border-slate-200 cursor-pointer">
                            <input type="checkbox" name="auto_blog_active_days[]" value="{{ $dk }}" {{ in_array($dk, $selDays, true) ? 'checked' : '' }} class="accent-primary">
                            <span>{{ $dl }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

            <!-- AI / LLM Providers -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                    <h3 class="text-sm font-black text-slate-900">2. AI / LLM Providers &amp; Monthly Cost Circuit-Breaker</h3>
                    <div class="flex items-center gap-2">
                        <button type="button" @click="testLlm('writer')" class="px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-[11px] font-bold cursor-pointer">Test Writer LLM</button>
                        <button type="button" @click="testLlm('critic')" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold cursor-pointer">Test Critic LLM</button>
                    </div>
                </div>
                <div x-show="diagMessage" x-cloak class="p-3 rounded-xl text-xs font-bold" :class="diagOk ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-rose-50 text-rose-800 border border-rose-200'" x-text="diagMessage"></div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Writer Provider</label>
                        <select name="auto_blog_llm_provider" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                            @foreach(\App\Services\Ai\LlmGatewayService::PROVIDERS as $pk => $pl)
                                <option value="{{ $pk }}" {{ ($cfg['auto_blog_llm_provider'] ?? 'gemini') === $pk ? 'selected' : '' }}>{{ $pl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Writer Model</label>
                        <input type="text" name="auto_blog_llm_model" value="{{ $cfg['auto_blog_llm_model'] ?? 'gemini-2.5-pro' }}" placeholder="gemini-2.5-pro / gpt-4.1 / claude-sonnet-4-5" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Writer API Key (Encrypted)</label>
                        <input type="password" name="auto_blog_llm_api_key" value="" placeholder="{{ $maskedSecrets['auto_blog_llm_api_key'] ?: 'Paste API key...' }}" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Adversarial Critic Provider</label>
                        <select name="auto_blog_critic_provider" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                            <option value="same" {{ ($cfg['auto_blog_critic_provider'] ?? 'same') === 'same' ? 'selected' : '' }}>Same as Writer Provider</option>
                            @foreach(\App\Services\Ai\LlmGatewayService::PROVIDERS as $pk => $pl)
                                <option value="{{ $pk }}" {{ ($cfg['auto_blog_critic_provider'] ?? '') === $pk ? 'selected' : '' }}>{{ $pl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Critic / Triage Model</label>
                        <input type="text" name="auto_blog_critic_model" value="{{ $cfg['auto_blog_critic_model'] ?? 'gemini-2.5-flash' }}" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Monthly Spend Cap (USD)</label>
                        <input type="number" step="0.50" min="0" name="auto_blog_monthly_budget_usd" value="{{ $cfg['auto_blog_monthly_budget_usd'] ?? '25.00' }}" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    </div>
                    <input type="hidden" name="auto_blog_critic_api_key" value="">
                    <input type="hidden" name="auto_blog_openrouter_base_url" value="{{ $cfg['auto_blog_openrouter_base_url'] ?? 'https://openrouter.ai/api/v1' }}">
                </div>
            </div>

            <!-- Stock Media & DAM -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                    <h3 class="text-sm font-black text-slate-900">3. Open-Source Free Stock Images &amp; DAM Optimization</h3>
                    <div class="flex items-center gap-1.5">
                        <button type="button" @click="testStock('pexels')" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold cursor-pointer">Test Pexels</button>
                        <button type="button" @click="testStock('pixabay')" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold cursor-pointer">Test Pixabay</button>
                        <button type="button" @click="testStock('wikimedia')" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold cursor-pointer">Test Wikimedia</button>
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Provider Priority</label>
                        <input type="text" name="auto_blog_stock_priority" value="{{ $cfg['auto_blog_stock_priority'] ?? 'pexels,pixabay,wikimedia,dam_fallback' }}" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Pexels API Key (Free)</label>
                        <input type="password" name="auto_blog_pexels_api_key" value="" placeholder="{{ $maskedSecrets['auto_blog_pexels_api_key'] ?: 'Optional free Pexels key...' }}" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Pixabay API Key (Free)</label>
                        <input type="password" name="auto_blog_pixabay_api_key" value="" placeholder="{{ $maskedSecrets['auto_blog_pixabay_api_key'] ?: 'Optional free Pixabay key...' }}" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Images Per Blog (1-3)</label>
                        <input type="number" min="1" max="3" name="auto_blog_images_per_post" value="{{ $cfg['auto_blog_images_per_post'] ?? 2 }}" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">DAM Output Format</label>
                        <select name="auto_blog_image_format" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                            <option value="webp" {{ ($cfg['auto_blog_image_format'] ?? 'webp') === 'webp' ? 'selected' : '' }}>WebP (Universal Fast)</option>
                            <option value="avif" {{ ($cfg['auto_blog_image_format'] ?? '') === 'avif' ? 'selected' : '' }}>AVIF (Smallest Size, WebP Fallback)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Multi-Language Translation Engine</label>
                        <select name="auto_blog_translation_engine" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                            <option value="llm" {{ ($cfg['auto_blog_translation_engine'] ?? 'llm') === 'llm' ? 'selected' : '' }}>LLM Editorial Transcreation (Best Arabic RTL)</option>
                            <option value="translation_manager" {{ ($cfg['auto_blog_translation_engine'] ?? '') === 'translation_manager' ? 'selected' : '' }}>CMS Translation Manager (DeepL / Google)</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Hard Quality, Deduplication & Safety Gates -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-4">
                <h3 class="text-sm font-black text-slate-900 border-b border-slate-100 pb-2">4. Hard Quality, Word Count, Deduplication &amp; Anti-AI-Cliché Gates</h3>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-xs">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Min Words</label>
                        <input type="number" name="auto_blog_word_min" value="{{ $cfg['auto_blog_word_min'] ?? 750 }}" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Max Words</label>
                        <input type="number" name="auto_blog_word_max" value="{{ $cfg['auto_blog_word_max'] ?? 1150 }}" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Min Editor Score</label>
                        <input type="number" name="auto_blog_min_quality_score" value="{{ $cfg['auto_blog_min_quality_score'] ?? 85 }}" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Max Topic Retries</label>
                        <input type="number" name="auto_blog_max_topic_attempts" value="{{ $cfg['auto_blog_max_topic_attempts'] ?? 4 }}" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Trends Geo</label>
                        <input type="text" name="auto_blog_trend_geo" value="{{ $cfg['auto_blog_trend_geo'] ?? 'AE' }}" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Min Bridge Score</label>
                        <input type="number" name="auto_blog_min_bridge_score" value="{{ $cfg['auto_blog_min_bridge_score'] ?? 55 }}" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Max Title Sim (0-1)</label>
                        <input type="number" step="0.05" name="auto_blog_max_title_similarity" value="{{ $cfg['auto_blog_max_title_similarity'] ?? '0.55' }}" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Max Body Sim (0-1)</label>
                        <input type="number" step="0.05" name="auto_blog_max_body_similarity" value="{{ $cfg['auto_blog_max_body_similarity'] ?? '0.35' }}" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    </div>
                    <input type="hidden" name="auto_blog_trend_cooldown_days" value="{{ $cfg['auto_blog_trend_cooldown_days'] ?? 30 }}">
                    <input type="hidden" name="auto_blog_keyword_cooldown_days" value="{{ $cfg['auto_blog_keyword_cooldown_days'] ?? 7 }}">
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Banned AI Clichés (one per line)</label>
                        <textarea name="auto_blog_cliche_blacklist" rows="6" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-mono text-[11px]">{{ $cfg['auto_blog_cliche_blacklist'] ?? '' }}</textarea>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Brand-Safety Blocked Terms (one per line)</label>
                        <textarea name="auto_blog_safety_blocklist" rows="6" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-mono text-[11px]">{{ $cfg['auto_blog_safety_blocklist'] ?? '' }}</textarea>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs pt-1">
                    <label class="inline-flex items-center gap-2 p-3 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer">
                        <input type="checkbox" name="auto_blog_auto_indexnow" value="1" {{ ($cfg['auto_blog_auto_indexnow'] ?? '1') === '1' ? 'checked' : '' }} class="accent-primary">
                        <span class="font-bold text-slate-800">Auto-Submit to IndexNow on Publish</span>
                    </label>
                    <label class="inline-flex items-center gap-2 p-3 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer">
                        <input type="checkbox" name="auto_blog_notify_admin" value="1" {{ ($cfg['auto_blog_notify_admin'] ?? '1') === '1' ? 'checked' : '' }} class="accent-primary">
                        <span class="font-bold text-slate-800">Email Admin Summary Alert</span>
                    </label>
                    <div>
                        <input type="email" name="auto_blog_notify_email" value="{{ $cfg['auto_blog_notify_email'] ?? '' }}" placeholder="Notification email (defaults to system From)" class="w-full px-3 py-2.5 rounded-xl border border-slate-200">
                    </div>
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="px-6 py-2.5 rounded-xl bg-primary hover:bg-primary-dark text-white text-xs font-black shadow-sm cursor-pointer">
                    <i class="bi bi-save2-fill me-1.5"></i> Save All Studio Settings
                </button>
            </div>
        </form>
    @endif

    <!-- LIVE STEP-BY-STEP PIPELINE RUNNER MODAL (Zero 504 Timeout Risk on Hostinger) -->
    <div x-show="liveModalOpen" x-transition class="fixed inset-0 z-50 bg-slate-950/75 backdrop-blur-xs flex items-center justify-center p-4" style="display: none;">
        <div class="bg-white rounded-3xl border border-slate-200 shadow-2xl w-full max-w-2xl overflow-hidden">
            <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <span class="w-2.5 h-2.5 rounded-full" :class="runningLive ? 'bg-amber-400 animate-ping' : (liveFinalStatus === 'published' || liveFinalStatus === 'awaiting_approval' || liveFinalStatus === 'dry_run_completed' ? 'bg-emerald-400' : 'bg-rose-400')"></span>
                    <h3 class="text-sm font-black">Live 11-Stage Autonomous Blog Pipeline <span class="text-amber-300 font-mono" x-show="liveRunId" x-text="'#' + liveRunId"></span></h3>
                </div>
                <button type="button" @click="if(!runningLive) liveModalOpen = false" class="text-slate-400 hover:text-white"><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="p-5 max-h-[65vh] overflow-y-auto space-y-2.5">
                <div class="text-xs font-bold text-slate-600" x-text="liveStatusText"></div>
                <template x-for="(step, idx) in liveSteps" :key="idx">
                    <div class="p-3 rounded-xl border text-xs flex items-start justify-between gap-3"
                         :class="step.status === 'passed' ? 'bg-emerald-50/70 border-emerald-200' : (step.status === 'retried' ? 'bg-amber-50/70 border-amber-200' : (step.status === 'skipped' ? 'bg-slate-50 border-slate-200' : 'bg-rose-50 border-rose-200'))">
                        <div>
                            <div class="font-extrabold text-slate-900 font-mono text-[11px]" x-text="step.stage_key + ' (attempt ' + step.attempt_number + ')'"></div>
                            <div class="text-slate-700 mt-0.5" x-text="step.summary"></div>
                        </div>
                        <span class="text-[10px] font-bold text-slate-500 shrink-0" x-text="(step.duration_ms || 0) + ' ms'"></span>
                    </div>
                </template>
                <div x-show="liveError" x-cloak class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold" x-text="liveError"></div>
            </div>
            <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-100 flex items-center justify-between">
                <span class="text-[11px] text-slate-500">Executes 1 stage per request for Hostinger timeout immunity</span>
                <div class="flex items-center gap-2">
                    <a x-show="liveShowUrl" :href="liveShowUrl" class="px-4 py-2 rounded-xl bg-primary hover:bg-primary-dark text-white text-xs font-bold">
                        Open Waterfall &amp; Preview
                    </a>
                    <button type="button" @click="liveModalOpen = false" x-show="!runningLive" class="px-3.5 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-700 text-xs font-bold cursor-pointer">
                        Close
                    </button>
                </div>
            </div>
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script>
function autoBlogStudioApp() {
    return {
        liveModalOpen: false,
        runningLive: false,
        liveRunId: null,
        liveShowUrl: null,
        liveFinalStatus: null,
        liveStatusText: '',
        liveError: '',
        liveSteps: [],
        diagMessage: '',
        diagOk: false,

        csrf() {
            const el = document.querySelector('meta[name="csrf-token"]');
            return el ? el.getAttribute('content') : '';
        },

        async launchLiveRun(mode) {
            this.liveModalOpen = true;
            this.runningLive = true;
            this.liveRunId = null;
            this.liveShowUrl = null;
            this.liveFinalStatus = null;
            this.liveError = '';
            this.liveSteps = [];
            this.liveStatusText = 'Initializing pipeline run...';

            try {
                const startRes = await fetch('{{ route('admin.blog-automation.run') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrf(),
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ mode: mode })
                });
                const startData = await startRes.json();
                if (!startRes.ok || !startData.success) {
                    throw new Error(startData.message || 'Could not start pipeline run.');
                }

                this.liveRunId = startData.run_id;
                this.liveShowUrl = startData.show_url;

                let guard = 0;
                while (guard < 40) {
                    guard++;
                    this.liveStatusText = 'Executing stage ' + guard + '...';
                    const stepRes = await fetch(`/admin/blog-automation/runs/${this.liveRunId}/step`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': this.csrf(),
                            'Accept': 'application/json'
                        }
                    });
                    const stepData = await stepRes.json();
                    if (stepData.latest_step) {
                        this.liveSteps.push(stepData.latest_step);
                    }
                    this.liveFinalStatus = stepData.status;
                    if (stepData.error_message) {
                        this.liveError = stepData.error_message;
                    }
                    if (stepData.is_terminal) {
                        this.liveStatusText = 'Completed with status: ' + String(stepData.status || '').replace(/_/g, ' ');
                        break;
                    }
                }
            } catch (e) {
                this.liveError = e.message || 'Pipeline execution interrupted.';
                this.liveStatusText = 'Run halted.';
            } finally {
                this.runningLive = false;
            }
        },

        async testLlm(role) {
            this.diagMessage = 'Testing ' + role + ' LLM connection...';
            this.diagOk = true;
            try {
                const res = await fetch('{{ route('admin.blog-automation.test-llm') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrf(),
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ role: role })
                });
                const data = await res.json();
                this.diagOk = !!data.success;
                this.diagMessage = (data.message || 'Done') + (data.latency_ms ? ` (${data.latency_ms} ms)` : '');
            } catch (e) {
                this.diagOk = false;
                this.diagMessage = 'Connection test failed: ' + e.message;
            }
        },

        async testStock(provider) {
            this.diagMessage = 'Testing ' + provider + ' stock API...';
            this.diagOk = true;
            try {
                const res = await fetch('{{ route('admin.blog-automation.test-stock') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrf(),
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ provider: provider })
                });
                const data = await res.json();
                this.diagOk = !!data.success;
                this.diagMessage = (data.message || 'Done') + (data.latency_ms ? ` (${data.latency_ms} ms)` : '');
            } catch (e) {
                this.diagOk = false;
                this.diagMessage = 'Stock test failed: ' + e.message;
            }
        }
    };
}
</script>
@endpush
