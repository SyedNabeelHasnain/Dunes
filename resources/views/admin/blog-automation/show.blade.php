@extends('layouts.admin')

@section('page_title', 'Run #' . $run->id . ' Waterfall & Multilingual Preview')

@section('content')
<div class="space-y-6" x-data="autoBlogRunShowApp()">

    @if(session('success'))
        <div class="p-3.5 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold">{{ session('error') }}</div>
    @endif

    <!-- Header -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <a href="{{ route('admin.blog-automation.index', ['tab' => 'runs']) }}" class="text-xs font-bold text-slate-500 hover:text-primary">&larr; Back to Autonomous Blog Studio</a>
            <div class="flex items-center gap-2.5 flex-wrap mt-1">
                <h1 class="text-xl sm:text-2xl font-black text-slate-900">Run #{{ $run->id }} Waterfall</h1>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-black uppercase {{ in_array($run->status, ['published', 'dry_run_completed'], true) ? 'bg-emerald-100 text-emerald-800' : ($run->status === 'awaiting_approval' ? 'bg-amber-100 text-amber-900' : ($run->status === 'running' ? 'bg-sky-100 text-sky-800' : 'bg-rose-100 text-rose-800')) }}">
                    {{ str_replace('_', ' ', $run->status) }}
                </span>
                @if($run->overall_quality_score !== null)
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-black bg-emerald-50 text-emerald-800 border border-emerald-200">Editor Score: {{ $run->overall_quality_score }}/100</span>
                @endif
            </div>
            <div class="text-xs text-slate-500 mt-1">
                Trigger: <strong>{{ $run->trigger_type }}</strong> &bull; Model: <strong>{{ $run->llm_model ?: '—' }}</strong> &bull; Tokens: <strong>{{ number_format($run->prompt_tokens + $run->completion_tokens) }}</strong> &bull; Est. Cost: <strong>${{ number_format((float) $run->estimated_cost_usd, 4) }}</strong>
            </div>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
            @if($run->status === 'awaiting_approval')
                <form method="POST" action="{{ route('admin.blog-automation.runs.approve', $run->id) }}">
                    @csrf
                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black shadow-xs cursor-pointer">
                        <i class="bi bi-check2-circle me-1"></i> Approve &amp; Publish Live
                    </button>
                </form>
            @endif
            @if($run->status === 'failed')
                <form method="POST" action="{{ route('admin.blog-automation.runs.resume', $run->id) }}">
                    @csrf
                    <button type="submit" class="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold cursor-pointer">
                        <i class="bi bi-play-fill me-1"></i> Resume From {{ $run->current_stage }}
                    </button>
                </form>
            @endif
            @if($run->blogPost)
                <a href="{{ route('admin.blogs.edit', $run->blogPost->id) }}" class="px-3.5 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-bold">
                    Edit in Blog CMS
                </a>
                @if($run->blogPost->status === 'published')
                    <a href="{{ url('/blog/' . $run->blogPost->slug) }}" target="_blank" class="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold">
                        View Live Blog <i class="bi bi-box-arrow-up-right ms-1"></i>
                    </a>
                @endif
            @endif
        </div>
    </div>

    @if($run->error_message)
        <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">
            <strong>Run Error:</strong> {{ $run->error_message }}
        </div>
    @endif

    <!-- 6-Keyword Brief & Human-Editor Scorecard -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-3">
            <h2 class="text-sm font-black text-slate-900">6-Keyword Editorial Brief (3 UAE Trends + 3 Niche Keywords)</h2>
            <div>
                <div class="text-[10px] font-bold uppercase text-amber-700 mb-1.5">Top 3 Dubai / UAE Trends</div>
                <div class="flex flex-wrap gap-1.5">
                    @forelse((array) ($run->selected_trends_json ?? []) as $t)
                        <span class="px-2.5 py-1 rounded-lg bg-amber-50 border border-amber-200 text-amber-900 text-xs font-bold">
                            {{ $t['keyword'] ?? '' }} <span class="text-[10px] text-amber-600">({{ $t['approx_traffic'] ?? 'UAE' }})</span>
                        </span>
                    @empty
                        <span class="text-xs text-slate-400">Pending</span>
                    @endforelse
                </div>
            </div>
            <div>
                <div class="text-[10px] font-bold uppercase text-indigo-700 mb-1.5">3 Randomly Sampled CMS Niche Keywords</div>
                <div class="flex flex-wrap gap-1.5">
                    @forelse((array) ($run->selected_niche_keywords_json ?? []) as $nk)
                        <span class="px-2.5 py-1 rounded-lg bg-indigo-50 border border-indigo-200 text-indigo-900 text-xs font-bold">{{ $nk['keyword'] ?? '' }}</span>
                    @empty
                        <span class="text-xs text-slate-400">Pending</span>
                    @endforelse
                </div>
            </div>
            @if(! empty($run->chosen_topic_json['topic_angle']))
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-700">
                    <strong class="text-slate-900">Bridge Angle:</strong> {{ $run->chosen_topic_json['topic_angle'] }}
                </div>
            @endif
        </div>

        <!-- 6-Dimension Editorial Critique & Hard Gate -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-3">
            <h2 class="text-sm font-black text-slate-900">Human-Editor Scorecard &amp; Hard Quality Gate</h2>
            @php
                $crit = $run->quality_report_json['editorial_critique'] ?? [];
                $det = $run->quality_report_json['deterministic'] ?? [];
            @endphp
            @if(! empty($crit['scores']))
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5 text-xs">
                    @foreach($crit['scores'] as $dim => $val)
                        <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                            <div class="text-[10px] font-bold text-slate-500 uppercase">{{ str_replace('_', ' ', $dim) }}</div>
                            <div class="text-base font-black {{ $val >= 85 ? 'text-emerald-700' : ($val >= 75 ? 'text-amber-700' : 'text-rose-700') }}">{{ $val }}/100</div>
                        </div>
                    @endforeach
                </div>
            @endif
            @if(! empty($det))
                <div class="flex flex-wrap gap-2 text-[11px] font-bold pt-1">
                    <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-800">Words: {{ $det['word_count'] ?? 0 }}</span>
                    <span class="px-2.5 py-1 rounded-lg {{ ($det['dash_count'] ?? 0) === 0 ? 'bg-emerald-50 text-emerald-800' : 'bg-rose-50 text-rose-800' }}">Em-Dashes: {{ $det['dash_count'] ?? 0 }}</span>
                    <span class="px-2.5 py-1 rounded-lg {{ ($det['emoji_count'] ?? 0) === 0 ? 'bg-emerald-50 text-emerald-800' : 'bg-rose-50 text-rose-800' }}">Emojis: {{ $det['emoji_count'] ?? 0 }}</span>
                    <span class="px-2.5 py-1 rounded-lg {{ empty($det['cliches_found']) ? 'bg-emerald-50 text-emerald-800' : 'bg-rose-50 text-rose-800' }}">Clichés: {{ count((array) ($det['cliches_found'] ?? [])) }}</span>
                    <span class="px-2.5 py-1 rounded-lg {{ empty($det['broken_links']) ? 'bg-emerald-50 text-emerald-800' : 'bg-rose-50 text-rose-800' }}">Broken Links: {{ count((array) ($det['broken_links'] ?? [])) }}</span>
                </div>
            @endif
        </div>
    </div>

    <!-- Stage-by-Stage Execution Waterfall -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-100 font-black text-sm text-slate-900">11-Stage Execution Waterfall</div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 border-b border-slate-200 text-[10px] uppercase text-slate-500 font-bold">
                    <tr>
                        <th class="py-2.5 px-4">Stage</th>
                        <th class="py-2.5 px-4">Attempt</th>
                        <th class="py-2.5 px-4">Status</th>
                        <th class="py-2.5 px-4">Summary</th>
                        <th class="py-2.5 px-4 text-end">Duration</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($run->steps as $step)
                        <tr>
                            <td class="py-2.5 px-4 font-mono font-bold text-slate-800">{{ $step->stage_key }}</td>
                            <td class="py-2.5 px-4">#{{ $step->attempt_number }}</td>
                            <td class="py-2.5 px-4">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase {{ $step->status === 'passed' ? 'bg-emerald-100 text-emerald-800' : ($step->status === 'retried' ? 'bg-amber-100 text-amber-900' : ($step->status === 'skipped' ? 'bg-slate-100 text-slate-600' : 'bg-rose-100 text-rose-800')) }}">
                                    {{ $step->status }}
                                </span>
                            </td>
                            <td class="py-2.5 px-4 text-slate-700">{{ $step->summary }}</td>
                            <td class="py-2.5 px-4 text-end font-mono text-slate-500">{{ number_format($step->duration_ms) }} ms</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- Multilingual Preview (All Active Languages Including Arabic RTL) -->
    @if($run->blogPost)
        @php $post = $run->blogPost; @endphp
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between flex-wrap gap-2">
                <h2 class="text-sm font-black text-slate-900">Multilingual Copy Preview (All Active Languages)</h2>
                <div class="flex items-center gap-1.5">
                    @foreach($activeLanguages as $lang)
                        <button type="button"
                                @click="previewLocale = '{{ $lang->code }}'"
                                class="px-3 py-1 rounded-lg text-xs font-bold transition cursor-pointer"
                                :class="previewLocale === '{{ $lang->code }}' ? 'bg-primary text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'">
                            {{ strtoupper($lang->code) }} ({{ $lang->name }})
                        </button>
                    @endforeach
                </div>
            </div>

            @foreach($activeLanguages as $lang)
                @php $lc = strtolower((string) $lang->code); @endphp
                <div x-show="previewLocale === '{{ $lc }}'" class="p-6 space-y-4" dir="{{ $lang->direction ?? ($lc === 'ar' ? 'rtl' : 'ltr') }}">
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-1">
                        <div><strong>Meta Title:</strong> {{ $post->getTranslation('meta_title', $lc, false) ?: '—' }}</div>
                        <div><strong>Meta Desc:</strong> {{ $post->getTranslation('meta_desc', $lc, false) ?: '—' }}</div>
                    </div>
                    <h2 class="text-2xl font-black text-slate-900">{{ $post->getTranslation('title', $lc, false) ?: 'Missing translation' }}</h2>
                    <p class="text-sm text-slate-600">{{ $post->getTranslation('subtitle', $lc, false) }}</p>
                    <div class="prose max-w-none text-slate-800 text-sm leading-relaxed border-t border-slate-100 pt-4">
                        {!! $post->getTranslation('content', $lc, false) !!}
                    </div>
                    @if($post->faqs->isNotEmpty())
                        <div class="border-t border-slate-200 pt-4 space-y-2">
                            <h3 class="text-base font-bold text-slate-900">FAQs ({{ strtoupper($lc) }})</h3>
                            @foreach($post->faqs as $faq)
                                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
                                    <div class="font-bold text-slate-900">{{ $faq->getTranslation('question', $lc, false) }}</div>
                                    <div class="text-slate-600 mt-1">{{ $faq->getTranslation('answer', $lc, false) }}</div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

</div>
@endsection

@push('scripts')
<script>
function autoBlogRunShowApp() {
    return {
        previewLocale: 'en',
        init() {
            const params = new URLSearchParams(window.location.search);
            if (params.get('autostep') === '1' && {{ $run->isTerminal() ? 'false' : 'true' }}) {
                this.continueStepping();
            }
        },
        async continueStepping() {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            for (let i = 0; i < 30; i++) {
                const res = await fetch('{{ route('admin.blog-automation.runs.step', $run->id) }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
                });
                const data = await res.json();
                if (data.is_terminal) {
                    window.location.href = '{{ route('admin.blog-automation.runs.show', $run->id) }}';
                    return;
                }
            }
        }
    };
}
</script>
@endpush
