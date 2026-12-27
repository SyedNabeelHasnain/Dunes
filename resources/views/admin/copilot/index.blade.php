@extends('layouts.admin')

@section('page_title', 'Executive Briefing & AI Operations Copilot')

@section('content')
<div class="space-y-6" x-data="{
    question: '',
    loading: false,
    messages: [
        {
            role: 'assistant',
            intent: 'executive_summary',
            authorized: true,
            answer: 'Welcome to the Dunes Discovery AI Operations Copilot. Every response is grounded strictly on live RBAC-authorized SQL telemetry across Asia/Dubai dispatch manifests, net-profit ledgers, WhatsApp 15-min SLAs, and checkout drafts. Choose a quick prompt below or ask any operational question.',
            recommendations: [],
            facts: null,
            showFacts: false,
            llm_enhanced: false
        }
    ],
    askQuestion(preset = null) {
        const q = (preset !== null ? preset : this.question).trim();
        if (!q || this.loading) return;
        if (preset === null) {
            this.question = '';
        }
        this.messages.push({ role: 'user', text: q });
        this.loading = true;

        fetch('{{ route('admin.copilot.ask') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || ''
            },
            body: JSON.stringify({ question: q })
        })
        .then(async (res) => {
            const data = await res.json();
            this.messages.push({
                role: 'assistant',
                intent: data.intent || 'unknown',
                authorized: data.authorized !== false && res.status !== 403,
                answer: data.answer || data.message || 'Unable to process request.',
                recommendations: Array.isArray(data.recommendations) ? data.recommendations : [],
                facts: data.facts && Object.keys(data.facts).length > 0 ? data.facts : null,
                showFacts: false,
                llm_enhanced: !!data.llm_enhanced
            });
        })
        .catch(() => {
            this.messages.push({
                role: 'assistant',
                intent: 'error',
                authorized: false,
                answer: 'Network or server error communicating with Copilot endpoint.',
                recommendations: [],
                facts: null,
                showFacts: false,
                llm_enhanced: false
            });
        })
        .finally(() => {
            this.loading = false;
            this.$nextTick(() => {
                const box = document.getElementById('copilotTranscriptBox');
                if (box) box.scrollTop = box.scrollHeight;
            });
        });
    },
    formatMarkdown(raw) {
        if (!raw) return '';
        const escaped = String(raw)
            .replace(/&/g, '\x26amp;')
            .replace(/</g, '\x26lt;')
            .replace(/>/g, '\x26gt;');
        return escaped
            .replace(/^###\s+(.+)$/gm, '<div class=\'font-extrabold text-slate-900 text-sm mb-1.5\'>$1</div>')
            .replace(/\*\*(.+?)\*\*/g, '<strong class=\'font-extrabold text-slate-900\'>$1</strong>')
            .replace(/`([^`]+)`/g, '<code class=\'px-1.5 py-0.5 rounded bg-slate-100 text-slate-800 font-mono text-[11px]\'>$1</code>')
            .replace(/\n/g, '<br>');
    }
}">
    @if(session('success'))
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-5 py-3.5 text-xs font-bold text-emerald-800 flex items-center gap-2">
            <i class="bi bi-check-circle-fill text-emerald-600 text-sm"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    {{-- Top Executive Header --}}
    <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-xs flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="flex items-start gap-4">
            <div class="w-14 h-14 rounded-2xl bg-linear-to-br from-primary to-amber-600 text-white flex items-center justify-center text-2xl shadow-md shrink-0">
                <i class="bi bi-stars"></i>
            </div>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl font-extrabold text-slate-900 tracking-tight">Morning Executive Briefing &amp; AI Operations Copilot</h1>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-900 text-amber-300">
                        {{ $briefing['date_dubai'] }} · Asia/Dubai
                    </span>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                        RBAC-Grounded SQL Facts
                    </span>
                </div>
                <p class="text-xs text-slate-500 mt-1">{{ $briefing['headline'] }}</p>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a href="{{ route('admin.copilot.index') }}" class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold transition">
                <i class="bi bi-arrow-clockwise"></i> Refresh Snapshot
            </a>
            <form action="{{ route('admin.copilot.send-briefing') }}" method="POST" class="inline">
                @csrf
                <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition shadow-xs cursor-pointer">
                    <i class="bi bi-send-check-fill text-amber-400"></i> Dispatch Morning Briefing Now
                </button>
            </form>
        </div>
    </div>

    {{-- Live Morning Executive Briefing KPI Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        @if($canBookings)
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Today's Departures</span>
                    <i class="bi bi-truck-flatbed text-primary text-base"></i>
                </div>
                <div class="text-2xl font-black text-slate-900">
                    {{ $briefing['operations']['today_departures_count'] }}
                    <span class="text-xs font-bold text-slate-500">({{ $briefing['operations']['today_total_pax'] }} pax)</span>
                </div>
                <div class="text-[11px] flex items-center justify-between pt-1 border-t border-slate-100">
                    <span class="text-slate-500">Unassigned Pickups:</span>
                    <span class="font-extrabold {{ $briefing['operations']['today_unassigned_pickups_count'] > 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                        {{ $briefing['operations']['today_unassigned_pickups_count'] }}
                    </span>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Cash on Pickup Today</span>
                    <i class="bi bi-cash-stack text-emerald-600 text-base"></i>
                </div>
                <div class="text-2xl font-black text-slate-900">
                    AED {{ number_format($briefing['operations']['today_cash_to_collect_aed'], 0) }}
                </div>
                <div class="text-[11px] flex items-center justify-between pt-1 border-t border-slate-100">
                    <span class="text-slate-500">Tomorrow Scheduled:</span>
                    <span class="font-bold text-slate-800">{{ $briefing['operations']['tomorrow_departures_count'] }} ({{ $briefing['operations']['tomorrow_total_pax'] }} pax)</span>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Yesterday vs 7-Day Avg</span>
                    <i class="bi bi-graph-up-arrow text-sky-600 text-base"></i>
                </div>
                <div class="text-2xl font-black text-slate-900">
                    {{ $briefing['revenue_trend']['yesterday_bookings'] }}
                    <span class="text-xs font-bold text-slate-500">AED {{ number_format($briefing['revenue_trend']['yesterday_revenue_aed'], 0) }}</span>
                </div>
                <div class="text-[11px] flex items-center justify-between pt-1 border-t border-slate-100">
                    <span class="text-slate-500">Prior 7d Avg:</span>
                    <span class="font-bold {{ $briefing['revenue_trend']['is_anomaly'] ? 'text-rose-600' : 'text-slate-700' }}">
                        {{ $briefing['revenue_trend']['prior_7d_avg_bookings'] }}/day
                    </span>
                </div>
            </div>
        @endif

        @if($canCrm)
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">CRM SLA &amp; Recovery</span>
                    <i class="bi bi-whatsapp text-emerald-500 text-base"></i>
                </div>
                <div class="text-2xl font-black {{ $briefing['signals']['whatsapp_sla_breaches_count'] > 0 ? 'text-rose-600' : 'text-slate-900' }}">
                    {{ $briefing['signals']['whatsapp_sla_breaches_count'] }}
                    <span class="text-xs font-bold text-slate-500">SLA Breaches</span>
                </div>
                <div class="text-[11px] flex items-center justify-between pt-1 border-t border-slate-100">
                    <span class="text-slate-500">High-Value Drafts (24h):</span>
                    <span class="font-bold text-amber-700">{{ $briefing['signals']['high_value_abandoned_drafts_24h'] }}</span>
                </div>
            </div>
        @endif
    </div>

    {{-- Anomaly Alert Cards --}}
    <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-xs space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-sm font-extrabold text-slate-900 uppercase tracking-wider flex items-center gap-2">
                    <i class="bi bi-bell-fill text-amber-500"></i> Live Operational &amp; Revenue Anomaly Alerts
                </h2>
                <p class="text-xs text-slate-500 mt-0.5">Ranked by operational severity across dispatch pickups, WhatsApp SLAs, booking velocity, and worker queues.</p>
            </div>
            <span class="px-2.5 py-1 rounded-full text-xs font-bold {{ count($anomalies) > 0 ? 'bg-amber-100 text-amber-900' : 'bg-emerald-100 text-emerald-800' }}">
                {{ count($anomalies) }} Active {{ Str::plural('Alert', count($anomalies)) }}
            </span>
        </div>

        @if(count($anomalies) === 0)
            <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 flex items-center gap-3 text-xs text-emerald-900">
                <i class="bi bi-shield-check text-emerald-600 text-xl"></i>
                <div>
                    <div class="font-extrabold">Zero Active Anomalies Detected</div>
                    <div class="text-emerald-700">All monitored dispatch pickups, 15-minute WhatsApp SLAs, booking trends, and background queues are operating within target thresholds.</div>
                </div>
            </div>
        @else
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                @foreach($anomalies as $anomaly)
                    @php
                        $cardStyle = match($anomaly['severity'] ?? 'info') {
                            'critical' => 'border-rose-200 bg-rose-50/60',
                            'warning' => 'border-amber-200 bg-amber-50/60',
                            default => 'border-sky-200 bg-sky-50/60',
                        };
                        $pillStyle = match($anomaly['severity'] ?? 'info') {
                            'critical' => 'bg-rose-600 text-white',
                            'warning' => 'bg-amber-500 text-white',
                            default => 'bg-sky-600 text-white',
                        };
                    @endphp
                    <div class="rounded-xl border p-4 flex flex-col justify-between gap-3 {{ $cardStyle }}">
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider {{ $pillStyle }}">
                                    {{ $anomaly['severity'] }} · {{ $anomaly['domain'] }}
                                </span>
                            </div>
                            <h3 class="text-xs font-extrabold text-slate-900">{{ $anomaly['title'] }}</h3>
                            <p class="text-[11px] text-slate-600">{{ $anomaly['description'] }}</p>
                        </div>
                        <div>
                            <a href="{{ $anomaly['action_url'] }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-[11px] font-bold transition">
                                <span>{{ $anomaly['action_label'] }}</span>
                                <i class="bi bi-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Interactive Alpine.js AI Operations Copilot Chat Console --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden flex flex-col">
        <div class="p-5 border-b border-slate-100 bg-slate-950 text-white flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-amber-500/20 border border-amber-400/40 text-amber-300 flex items-center justify-center text-lg">
                    <i class="bi bi-cpu-fill"></i>
                </div>
                <div>
                    <h2 class="text-sm font-extrabold tracking-tight">Interactive AI Operations Copilot Console</h2>
                    <p class="text-[11px] text-slate-400">Zero-hallucination SQL analyzers with domain-level RBAC enforcement</p>
                </div>
            </div>
            <span class="text-[10px] font-mono uppercase tracking-wider px-2.5 py-1 rounded-lg bg-slate-900 border border-slate-800 text-slate-300">
                POST /admin/api/copilot/ask
            </span>
        </div>

        {{-- 6 One-Click Quick Prompts --}}
        <div class="p-4 bg-slate-50 border-b border-slate-200/80">
            <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mb-2">One-Click Quick Prompts</div>
            <div class="flex flex-wrap gap-2">
                <button type="button"
                        @click="askQuestion('Show today & tomorrow departures and unassigned pickups')"
                        class="px-3 py-1.5 rounded-xl bg-white hover:bg-primary hover:text-white border border-slate-200 text-slate-700 text-xs font-bold transition shadow-2xs cursor-pointer">
                    Show today &amp; tomorrow departures and unassigned pickups
                </button>
                <button type="button"
                        @click="askQuestion('Summarize revenue & net profit P&L')"
                        class="px-3 py-1.5 rounded-xl bg-white hover:bg-primary hover:text-white border border-slate-200 text-slate-700 text-xs font-bold transition shadow-2xs cursor-pointer">
                    Summarize revenue &amp; net profit P&amp;L
                </button>
                <button type="button"
                        @click="askQuestion('Show WhatsApp SLA breaches & lead conversion')"
                        class="px-3 py-1.5 rounded-xl bg-white hover:bg-primary hover:text-white border border-slate-200 text-slate-700 text-xs font-bold transition shadow-2xs cursor-pointer">
                    Show WhatsApp SLA breaches &amp; lead conversion
                </button>
                <button type="button"
                        @click="askQuestion('Inspect high-value abandoned drafts')"
                        class="px-3 py-1.5 rounded-xl bg-white hover:bg-primary hover:text-white border border-slate-200 text-slate-700 text-xs font-bold transition shadow-2xs cursor-pointer">
                    Inspect high-value abandoned drafts
                </button>
                <button type="button"
                        @click="askQuestion('Check tour capacities & blackouts (capacity & blackout availability)')"
                        class="px-3 py-1.5 rounded-xl bg-white hover:bg-primary hover:text-white border border-slate-200 text-slate-700 text-xs font-bold transition shadow-2xs cursor-pointer">
                    Check tour capacities &amp; blackouts
                </button>
                <button type="button"
                        @click="askQuestion('Check system & audit health')"
                        class="px-3 py-1.5 rounded-xl bg-white hover:bg-primary hover:text-white border border-slate-200 text-slate-700 text-xs font-bold transition shadow-2xs cursor-pointer">
                    Check system &amp; audit health
                </button>
            </div>
        </div>

        {{-- Chat Messages Transcript --}}
        <div id="copilotTranscriptBox" class="p-5 space-y-4 max-h-[520px] overflow-y-auto bg-slate-50/40">
            <template x-for="(msg, idx) in messages" :key="idx">
                <div>
                    <template x-if="msg.role === 'user'">
                        <div class="flex justify-end">
                            <div class="max-w-xl rounded-2xl rounded-tr-sm bg-slate-900 text-white px-4 py-2.5 text-xs font-semibold shadow-2xs" x-text="msg.text"></div>
                        </div>
                    </template>

                    <template x-if="msg.role === 'assistant'">
                        <div class="flex justify-start">
                            <div class="max-w-3xl w-full rounded-2xl rounded-tl-sm border p-4 space-y-3 text-xs shadow-2xs"
                                 :class="msg.authorized ? 'bg-white border-slate-200 text-slate-700' : 'bg-rose-50 border-rose-200 text-rose-900'">
                                <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-slate-100">
                                    <div class="flex items-center gap-2">
                                        <span class="font-extrabold text-slate-900">Dunes Ops Copilot</span>
                                        <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 font-mono text-[10px]" x-text="msg.intent"></span>
                                        <template x-if="msg.llm_enhanced">
                                            <span class="px-2 py-0.5 rounded-md bg-amber-100 text-amber-900 font-bold text-[10px]">LLM Narrative Enhanced</span>
                                        </template>
                                    </div>
                                    <template x-if="!msg.authorized">
                                        <span class="px-2 py-0.5 rounded-full bg-rose-600 text-white text-[10px] font-black uppercase">HTTP 403 · RBAC Restricted</span>
                                    </template>
                                </div>

                                <div class="leading-relaxed" x-html="formatMarkdown(msg.answer)"></div>

                                <template x-if="msg.recommendations && msg.recommendations.length > 0">
                                    <div class="rounded-xl bg-emerald-50/80 border border-emerald-200 p-3 space-y-1">
                                        <div class="text-[10px] font-extrabold uppercase tracking-wider text-emerald-800">Recommended Next Actions</div>
                                        <ul class="list-disc pl-4 space-y-0.5 text-[11px] text-emerald-950 font-medium">
                                            <template x-for="(rec, rIdx) in msg.recommendations" :key="rIdx">
                                                <li x-text="rec"></li>
                                            </template>
                                        </ul>
                                    </div>
                                </template>

                                <template x-if="msg.facts">
                                    <div class="pt-1">
                                        <button type="button" @click="msg.showFacts = !msg.showFacts" class="text-[11px] font-bold text-primary hover:underline cursor-pointer">
                                            <span x-text="msg.showFacts ? 'Hide Grounded SQL Telemetry JSON' : 'Inspect Grounded SQL Telemetry JSON'"></span>
                                        </button>
                                        <pre x-show="msg.showFacts" class="mt-2 rounded-xl bg-slate-950 text-emerald-300 p-3 font-mono text-[10px] overflow-x-auto max-h-56" x-text="JSON.stringify(msg.facts, null, 2)"></pre>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </template>

            <div x-show="loading" x-cloak class="flex items-center gap-2 text-xs font-bold text-slate-500">
                <div class="w-4 h-4 border-2 border-slate-300 border-t-primary rounded-full animate-spin"></div>
                <span>Querying live Asia/Dubai operational &amp; ledger tables...</span>
            </div>
        </div>

        {{-- Ask Input Bar --}}
        <form @submit.prevent="askQuestion()" class="p-4 bg-white border-t border-slate-200 flex items-center gap-2">
            <input type="text"
                   x-model="question"
                   maxlength="500"
                   placeholder="Ask about today's safari pickups, cash to collect, MTD net profit, WhatsApp SLA breaches, abandoned drafts, or capacities..."
                   class="flex-1 rounded-xl border border-slate-200 px-4 py-2.5 text-xs font-medium focus:outline-none focus:border-primary">
            <button type="submit"
                    :disabled="loading || !question.trim()"
                    class="px-5 py-2.5 rounded-xl bg-primary hover:bg-primary-dark disabled:opacity-50 text-white text-xs font-bold transition inline-flex items-center gap-1.5 cursor-pointer">
                <i class="bi bi-send-fill"></i>
                <span>Ask Copilot</span>
            </button>
        </form>
    </div>
</div>
@endsection
