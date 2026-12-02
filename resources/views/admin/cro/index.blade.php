@extends('layouts.admin')

@section('title', 'CRO, Conversion Goals, A/B Experiments & Search Intelligence')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold text-slate-900">CRO, Conversion Goals &amp; Search Intelligence</h1>
            <p class="text-sm text-slate-500 mt-1">Manage tracked conversion goals, bot-safe SEO-compliant A/B experiments, and zero-result internal search diagnostics.</p>
        </div>
    </div>

    @if(session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">{{ session('success') }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Conversion Goals -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-6 space-y-4">
            <h2 class="text-base font-extrabold text-slate-900">Conversion Goals Registry</h2>
            <form method="POST" action="{{ route('admin.cro.goals.store') }}" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @csrf
                <input type="text" name="name" placeholder="Goal Name (e.g. Booking Completed)" required class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
                <input type="text" name="event_name" placeholder="GA4 Event (e.g. purchase)" required class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-mono">
                <input type="text" name="target_route" placeholder="Route or Path (optional)" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
                <input type="number" step="0.01" min="0" name="value_aed" placeholder="Default Value AED" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700">
                    <input type="checkbox" name="is_primary" value="1" class="rounded"> Primary Funnel Goal
                </label>
                <button type="submit" class="px-4 py-2 rounded-xl bg-primary text-white text-xs font-bold hover:opacity-90">Save Goal</button>
            </form>

            <div class="divide-y divide-slate-100">
                @forelse($goals as $goal)
                    <div class="py-2.5 flex items-center justify-between text-xs">
                        <div>
                            <span class="font-bold text-slate-900">{{ $goal->name }}</span>
                            @if($goal->is_primary)
                                <span class="ms-1.5 rounded-full bg-amber-100 text-amber-800 px-2 py-0.5 text-[10px] font-bold">Primary</span>
                            @endif
                            <div class="text-slate-500 font-mono text-[11px]">Event: {{ $goal->event_name }} {{ $goal->target_route ? '· ' . $goal->target_route : '' }}</div>
                        </div>
                        <span class="font-bold text-slate-700">AED {{ number_format((float) $goal->value_aed, 2) }}</span>
                    </div>
                @empty
                    <p class="text-xs text-slate-500 py-3">No conversion goals registered yet.</p>
                @endforelse
            </div>
        </div>

        <!-- SEO-Safe A/B Experiments -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-6 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-extrabold text-slate-900">Bot-Safe A/B Experiments</h2>
                <span class="rounded-full bg-emerald-100 text-emerald-800 px-2.5 py-0.5 text-[10px] font-bold">Crawlers Always See Control</span>
            </div>
            <form method="POST" action="{{ route('admin.cro.experiments.store') }}" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @csrf
                <input type="text" name="name" placeholder="Experiment Name" required class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
                <input type="text" name="key" placeholder="key_slug (e.g. hero_cta_copy)" required class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-mono">
                <input type="text" name="target_path" value="/" placeholder="Target path (e.g. /)" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-mono">
                <input type="number" min="1" max="100" name="traffic_allocation" value="100" placeholder="Traffic %" required class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700">
                    <input type="checkbox" name="bot_safe_control" value="1" checked class="rounded"> Serve Control to Bots (SEO Safe)
                </label>
                <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold hover:opacity-90">Create Experiment</button>
            </form>

            <div class="divide-y divide-slate-100">
                @forelse($experiments as $exp)
                    <div class="py-3 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <div>
                            <div class="font-bold text-slate-900">{{ $exp->name }} <code class="text-slate-500 font-normal">({{ $exp->key }})</code></div>
                            <div class="text-[11px] text-slate-500">Path: {{ $exp->target_path }} · Allocation: {{ $exp->traffic_allocation }}% · Bot-Safe: {{ $exp->bot_safe_control ? 'Yes' : 'No' }}</div>
                        </div>
                        <form method="POST" action="{{ route('admin.cro.experiments.status', $exp->id) }}" class="flex items-center gap-1.5">
                            @csrf
                            <select name="status" class="rounded-lg border border-slate-200 px-2 py-1 text-xs font-bold">
                                @foreach(['draft', 'running', 'paused', 'completed'] as $st)
                                    <option value="{{ $st }}" @selected($exp->status === $st)>{{ ucfirst($st) }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="px-2.5 py-1 rounded-lg bg-primary text-white font-bold">Update</button>
                        </form>
                    </div>
                @empty
                    <p class="text-xs text-slate-500 py-3">No A/B experiments created yet.</p>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Internal Search Intelligence & Zero-Result Diagnostics -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-6 space-y-3">
            <h2 class="text-base font-extrabold text-slate-900">Zero-Result Search Queries (Content &amp; Synonym Gaps)</h2>
            <div class="divide-y divide-slate-100 text-xs">
                @forelse($zeroResultSearches as $row)
                    <div class="py-2 flex items-center justify-between">
                        <div>
                            <span class="font-bold text-rose-700">"{{ $row->query_normalized }}"</span>
                            <span class="ms-2 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] text-slate-600">{{ $row->scope }}</span>
                        </div>
                        <span class="font-bold text-slate-800">{{ $row->hits }} searches</span>
                    </div>
                @empty
                    <p class="text-xs text-slate-500 py-3">No zero-result searches recorded yet.</p>
                @endforelse
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-6 space-y-3">
            <h2 class="text-base font-extrabold text-slate-900">Top Internal Search Queries</h2>
            <div class="divide-y divide-slate-100 text-xs">
                @forelse($topSearches as $row)
                    <div class="py-2 flex items-center justify-between">
                        <div>
                            <span class="font-bold text-slate-900">"{{ $row->query_normalized }}"</span>
                            <span class="ms-2 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] text-slate-600">{{ $row->scope }}</span>
                        </div>
                        <span class="text-slate-600">{{ $row->hits }} hits · avg {{ round((float) $row->avg_results, 1) }} results</span>
                    </div>
                @empty
                    <p class="text-xs text-slate-500 py-3">No internal searches logged yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
