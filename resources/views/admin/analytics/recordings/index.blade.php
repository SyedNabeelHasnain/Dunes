@extends('layouts.admin')

@section('page_title', 'Session Recordings & Replay Hub')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/vendor/rrweb/rrweb-player.min.css') }}?v={{ @filemtime(public_path('assets/vendor/rrweb/rrweb-player.min.css')) ?: '20261215' }}">
<style>
    .rr-player-cinema {
        background: transparent;
        border-radius: 0.75rem;
        overflow: visible;
    }
    .rr-player {
        margin: 0 auto !important;
        float: none !important;
        display: flex !important;
        flex-direction: column !important;
        height: auto !important;
        max-width: 100% !important;
        box-shadow: 0 20px 45px -12px rgba(0, 0, 0, 0.55) !important;
        border: 1px solid rgba(255, 255, 255, 0.1) !important;
        border-radius: 0.75rem !important;
    }
    .rr-player .rr-player__frame {
        flex: 0 0 auto !important;
        max-width: 100% !important;
    }
    .rr-player .rr-controller {
        background: rgba(15, 23, 42, 0.98) !important;
        backdrop-filter: blur(8px);
        border-top: 1px solid rgba(255, 255, 255, 0.1) !important;
        color: #f1f5f9 !important;
        height: auto !important;
        min-height: 76px !important;
        flex-shrink: 0 !important;
        position: relative !important;
        z-index: 25 !important;
    }
    .rr-player .rr-timeline__time {
        color: #94a3b8 !important;
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace !important;
        font-size: 11px !important;
    }
    .rr-player:fullscreen,
    .rr-player:-webkit-full-screen {
        width: 100vw !important;
        height: 100vh !important;
        max-width: 100vw !important;
        max-height: 100vh !important;
        border-radius: 0 !important;
        border: none !important;
    }
    .rr-player:fullscreen .rr-player__frame,
    .rr-player:-webkit-full-screen .rr-player__frame {
        width: 100% !important;
        flex: 1 1 auto !important;
        min-height: 0 !important;
    }
</style>
@endpush

@section('content')
<div class="space-y-6" x-data="recordingsHubApp()">

    <!-- Header & Quick Nav -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 flex-wrap">
                <h1 class="text-2xl font-black text-slate-900 tracking-tight">Session Recordings &amp; Replay</h1>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-100 text-amber-900 border border-amber-300 inline-flex items-center gap-1.5">
                    <i class="bi bi-camera-video-fill text-amber-600"></i>
                    Self-Hosted (Zero-Cost rrweb)
                </span>
                @if(($stats['is_enabled'] ?? true))
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-300 inline-flex items-center gap-1">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        Recording Active (Humans Only)
                    </span>
                @else
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-rose-100 text-rose-800 border border-rose-300">
                        Recording Paused
                    </span>
                @endif
            </div>
            <p class="text-xs text-slate-500 mt-1">
                Visual screen replay of genuine human guest sessions: inspect mouse movements, clicks, scrolls, form interactions, and checkout friction without third-party subscriptions.
            </p>
        </div>

        <!-- Action Buttons -->
        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" 
                    @click="openSettingsModal = true"
                    class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 text-xs font-bold shadow-2xs transition cursor-pointer">
                <i class="bi bi-gear-fill text-slate-500"></i>
                <span>Retention &amp; Policy</span>
            </button>

            <a href="{{ route('admin.analytics.heatmaps.index') }}" 
               class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 text-xs font-bold shadow-2xs transition cursor-pointer">
                <i class="bi bi-fire text-orange-500"></i>
                <span>Heatmaps &amp; Scroll</span>
            </a>

            <a href="{{ route('admin.analytics.live-visitors') }}" 
               class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold shadow-xs transition">
                <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                <span>Live Hub</span>
            </a>
        </div>
    </div>

    <!-- 4 High-Impact Metrics Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- Total Sessions -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 relative overflow-hidden">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Recorded Sessions</span>
                <span class="w-8 h-8 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
                    <i class="bi bi-camera-reels-fill text-sm"></i>
                </span>
            </div>
            <div class="text-2xl font-black text-slate-900">{{ number_format($stats['total_recordings'] ?? 0) }}</div>
            <div class="text-[11px] text-slate-500 mt-1 flex items-center justify-between">
                <span>Starred / Pinned: <strong>{{ $stats['starred_recordings'] ?? 0 }}</strong></span>
                <span class="text-emerald-700 font-bold">100% Human</span>
            </div>
        </div>

        <!-- Total Watch Time -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 relative overflow-hidden">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Total Playback Time</span>
                <span class="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
                    <i class="bi bi-clock-history text-sm"></i>
                </span>
            </div>
            <div class="text-2xl font-black text-slate-900">{{ $stats['formatted_duration'] ?? '0m' }}</div>
            <div class="text-[11px] text-slate-500 mt-1 flex items-center justify-between">
                <span>Avg Session: <strong>{{ ($stats['total_recordings'] ?? 0) > 0 ? round(($stats['total_duration_sec'] ?? 0) / $stats['total_recordings']) . 's' : '0s' }}</strong></span>
                <span class="text-indigo-600 font-medium">Replayable</span>
            </div>
        </div>

        <!-- Inquiries / Leads Converted -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 relative overflow-hidden">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Inquiry &amp; Leads</span>
                <span class="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                    <i class="bi bi-check2-circle text-sm"></i>
                </span>
            </div>
            <div class="text-2xl font-black text-slate-900">{{ number_format($stats['inquiries_recordings'] ?? 0) }}</div>
            <div class="text-[11px] text-slate-500 mt-1 flex items-center justify-between">
                <span>Drafts &amp; Contacts</span>
                <span class="text-emerald-600 font-bold">High Intent</span>
            </div>
        </div>

        <!-- Storage & Retention -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 relative overflow-hidden">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Storage Footprint</span>
                <span class="w-8 h-8 rounded-xl bg-slate-100 text-slate-600 flex items-center justify-center">
                    <i class="bi bi-hdd-network-fill text-sm"></i>
                </span>
            </div>
            <div class="text-2xl font-black text-slate-900">{{ $stats['formatted_bytes'] ?? '0 KB' }}</div>
            <div class="text-[11px] text-slate-500 mt-1 flex items-center justify-between">
                <span>Auto-Purge: <strong>{{ $stats['retention_days'] ?? 14 }} days</strong></span>
                <span class="text-slate-600 font-medium">Gzip Compressed</span>
            </div>
        </div>
    </div>

    <!-- Traffic Sources & Acquisition Insights Card -->
    @php
        $si = $sourceInsights ?? [];
        $siTotal = (int) ($si['total_sessions'] ?? 0);
        $gads = $si['google_ads'] ?? ['count' => 0, 'leads' => 0, 'percent' => 0];
        $social = $si['social'] ?? ['count' => 0, 'leads' => 0, 'percent' => 0, 'facebook' => 0, 'instagram' => 0, 'meta_ads' => 0, 'tiktok' => 0, 'other' => 0];
        $direct = $si['direct'] ?? ['count' => 0, 'leads' => 0, 'percent' => 0];
        $organic = $si['organic'] ?? ['count' => 0, 'leads' => 0, 'percent' => 0];
        $referral = $si['referral'] ?? ['count' => 0, 'leads' => 0, 'percent' => 0];
        $activeSource = request('source', 'all');
        $toggleSourceUrl = static fn (string $srcKey) => route(
            'admin.analytics.recordings.index',
            array_filter(array_merge(request()->except('page'), [
                'source' => $activeSource === $srcKey ? null : $srcKey,
            ]), static fn ($v) => $v !== null && $v !== '')
        );
    @endphp
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-xl bg-orange-50 text-primary border border-orange-200/70 flex items-center justify-center shrink-0">
                    <i class="bi bi-diagram-3-fill text-sm"></i>
                </span>
                <div>
                    <h2 class="text-sm font-black text-slate-900">Traffic Sources &amp; Acquisition Insights</h2>
                    <p class="text-[11px] text-slate-500">
                        Attributed click volume across Google Ads, Social Media (Facebook, Instagram, Meta Ads, TikTok), Direct, and Search — click any card to filter.
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-[11px] font-bold">
                    {{ number_format($siTotal) }} Attributed Sessions
                </span>
                @if($activeSource !== 'all' && $activeSource !== '')
                    <a href="{{ route('admin.analytics.recordings.index', request()->except(['source', 'page'])) }}"
                       class="px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-[11px] font-bold transition">
                        <i class="bi bi-x-circle me-0.5"></i> Clear Source
                    </a>
                @endif
            </div>
        </div>

        <!-- Proportional Acquisition Distribution Bar -->
        <div class="w-full h-2.5 rounded-full bg-slate-100 overflow-hidden flex">
            @if($siTotal > 0)
                @if(($gads['percent'] ?? 0) > 0)
                    <div class="bg-amber-500 h-full transition-all" style="width: {{ $gads['percent'] }}%" title="Google Ads: {{ $gads['count'] }} ({{ $gads['percent'] }}%)"></div>
                @endif
                @if(($social['percent'] ?? 0) > 0)
                    <div class="bg-blue-600 h-full transition-all" style="width: {{ $social['percent'] }}%" title="Social Media: {{ $social['count'] }} ({{ $social['percent'] }}%)"></div>
                @endif
                @if(($direct['percent'] ?? 0) > 0)
                    <div class="bg-slate-600 h-full transition-all" style="width: {{ $direct['percent'] }}%" title="Direct: {{ $direct['count'] }} ({{ $direct['percent'] }}%)"></div>
                @endif
                @if(($organic['percent'] ?? 0) > 0)
                    <div class="bg-emerald-500 h-full transition-all" style="width: {{ $organic['percent'] }}%" title="Organic Search: {{ $organic['count'] }} ({{ $organic['percent'] }}%)"></div>
                @endif
                @if(($referral['percent'] ?? 0) > 0)
                    <div class="bg-purple-500 h-full transition-all" style="width: {{ $referral['percent'] }}%" title="Referral & Other: {{ $referral['count'] }} ({{ $referral['percent'] }}%)"></div>
                @endif
            @endif
        </div>

        <!-- 5 Clickable Channel Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-3">
            <!-- Google Ads -->
            <a href="{{ $toggleSourceUrl('google_ads') }}"
               class="block rounded-xl border p-3.5 transition hover:shadow-xs {{ $activeSource === 'google_ads' ? 'border-amber-500 bg-amber-50/70 ring-2 ring-amber-400/40' : 'border-slate-200 bg-slate-50/40 hover:bg-amber-50/30 hover:border-amber-300' }}">
                <div class="flex items-center justify-between mb-1.5">
                    <span class="inline-flex items-center gap-1.5 text-xs font-extrabold text-slate-800">
                        <span class="w-6 h-6 rounded-lg bg-amber-100 text-amber-700 flex items-center justify-center"><i class="bi bi-google text-xs"></i></span>
                        Google Ads
                    </span>
                    <span class="text-[11px] font-bold text-amber-700">{{ $gads['percent'] }}%</span>
                </div>
                <div class="flex items-baseline justify-between">
                    <span class="text-xl font-black text-slate-900">{{ number_format($gads['count']) }}</span>
                    <span class="text-[11px] font-bold text-emerald-700">{{ number_format($gads['leads']) }} leads</span>
                </div>
                <div class="text-[10px] text-slate-500 mt-1">GCLID &bull; Paid Search</div>
            </a>

            <!-- Social Media (FB, Insta, Meta Ads, TikTok) -->
            <a href="{{ $toggleSourceUrl('social') }}"
               class="block rounded-xl border p-3.5 transition hover:shadow-xs {{ in_array($activeSource, ['social', 'facebook', 'instagram', 'tiktok'], true) ? 'border-blue-500 bg-blue-50/70 ring-2 ring-blue-400/40' : 'border-slate-200 bg-slate-50/40 hover:bg-blue-50/30 hover:border-blue-300' }}">
                <div class="flex items-center justify-between mb-1.5">
                    <span class="inline-flex items-center gap-1.5 text-xs font-extrabold text-slate-800">
                        <span class="w-6 h-6 rounded-lg bg-blue-100 text-blue-700 flex items-center justify-center"><i class="bi bi-share-fill text-xs"></i></span>
                        Social Media
                    </span>
                    <span class="text-[11px] font-bold text-blue-700">{{ $social['percent'] }}%</span>
                </div>
                <div class="flex items-baseline justify-between">
                    <span class="text-xl font-black text-slate-900">{{ number_format($social['count']) }}</span>
                    <span class="text-[11px] font-bold text-emerald-700">{{ number_format($social['leads']) }} leads</span>
                </div>
                <div class="text-[10px] text-slate-600 mt-1.5 flex items-center gap-1.5 flex-wrap font-semibold">
                    <span class="px-1.5 py-0.5 rounded bg-blue-100/80 text-blue-800">FB {{ $social['facebook'] }}</span>
                    <span class="px-1.5 py-0.5 rounded bg-pink-100/80 text-pink-800">IG {{ $social['instagram'] }}</span>
                    <span class="px-1.5 py-0.5 rounded bg-indigo-100/80 text-indigo-800">Meta {{ $social['meta_ads'] }}</span>
                    @if(($social['tiktok'] ?? 0) > 0)
                        <span class="px-1.5 py-0.5 rounded bg-slate-200 text-slate-800">TT {{ $social['tiktok'] }}</span>
                    @endif
                </div>
            </a>

            <!-- Direct -->
            <a href="{{ $toggleSourceUrl('direct') }}"
               class="block rounded-xl border p-3.5 transition hover:shadow-xs {{ $activeSource === 'direct' ? 'border-slate-600 bg-slate-100 ring-2 ring-slate-400/40' : 'border-slate-200 bg-slate-50/40 hover:bg-slate-100/70 hover:border-slate-300' }}">
                <div class="flex items-center justify-between mb-1.5">
                    <span class="inline-flex items-center gap-1.5 text-xs font-extrabold text-slate-800">
                        <span class="w-6 h-6 rounded-lg bg-slate-200 text-slate-700 flex items-center justify-center"><i class="bi bi-globe2 text-xs"></i></span>
                        Direct
                    </span>
                    <span class="text-[11px] font-bold text-slate-700">{{ $direct['percent'] }}%</span>
                </div>
                <div class="flex items-baseline justify-between">
                    <span class="text-xl font-black text-slate-900">{{ number_format($direct['count']) }}</span>
                    <span class="text-[11px] font-bold text-emerald-700">{{ number_format($direct['leads']) }} leads</span>
                </div>
                <div class="text-[10px] text-slate-500 mt-1">Typed URL &bull; Bookmarks</div>
            </a>

            <!-- Organic Search -->
            <a href="{{ $toggleSourceUrl('organic') }}"
               class="block rounded-xl border p-3.5 transition hover:shadow-xs {{ $activeSource === 'organic' ? 'border-emerald-500 bg-emerald-50/70 ring-2 ring-emerald-400/40' : 'border-slate-200 bg-slate-50/40 hover:bg-emerald-50/30 hover:border-emerald-300' }}">
                <div class="flex items-center justify-between mb-1.5">
                    <span class="inline-flex items-center gap-1.5 text-xs font-extrabold text-slate-800">
                        <span class="w-6 h-6 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center"><i class="bi bi-search text-xs"></i></span>
                        Organic Search
                    </span>
                    <span class="text-[11px] font-bold text-emerald-700">{{ $organic['percent'] }}%</span>
                </div>
                <div class="flex items-baseline justify-between">
                    <span class="text-xl font-black text-slate-900">{{ number_format($organic['count']) }}</span>
                    <span class="text-[11px] font-bold text-emerald-700">{{ number_format($organic['leads']) }} leads</span>
                </div>
                <div class="text-[10px] text-slate-500 mt-1">Google &amp; Bing SEO</div>
            </a>

            <!-- Referral & Other -->
            <a href="{{ $toggleSourceUrl('referral') }}"
               class="block rounded-xl border p-3.5 transition hover:shadow-xs {{ $activeSource === 'referral' ? 'border-purple-500 bg-purple-50/70 ring-2 ring-purple-400/40' : 'border-slate-200 bg-slate-50/40 hover:bg-purple-50/30 hover:border-purple-300' }}">
                <div class="flex items-center justify-between mb-1.5">
                    <span class="inline-flex items-center gap-1.5 text-xs font-extrabold text-slate-800">
                        <span class="w-6 h-6 rounded-lg bg-purple-100 text-purple-700 flex items-center justify-center"><i class="bi bi-link-45deg text-xs"></i></span>
                        Referral &amp; Other
                    </span>
                    <span class="text-[11px] font-bold text-purple-700">{{ $referral['percent'] }}%</span>
                </div>
                <div class="flex items-baseline justify-between">
                    <span class="text-xl font-black text-slate-900">{{ number_format($referral['count']) }}</span>
                    <span class="text-[11px] font-bold text-emerald-700">{{ number_format($referral['leads']) }} leads</span>
                </div>
                <div class="text-[10px] text-slate-500 mt-1">Partners &bull; Email &bull; Bing</div>
            </a>
        </div>
    </div>

    <!-- Filter & Search Bar -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-4">
        <form method="GET" action="{{ route('admin.analytics.recordings.index') }}" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-7 gap-3">
            
            <!-- Search -->
            <div class="sm:col-span-2 md:col-span-3 xl:col-span-2">
                <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">Search Sessions</label>
                <div class="relative">
                    <i class="bi bi-search absolute left-3 top-2.5 text-slate-400 text-xs"></i>
                    <input type="text" 
                           name="search" 
                           value="{{ request('search') }}" 
                           placeholder="Session ID, IP, City, URL, or Source..." 
                           class="w-full pl-8 pr-3 py-2 text-xs rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent">
                </div>
            </div>

            <!-- Traffic Source -->
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">Traffic Source</label>
                <select name="source" class="w-full py-2 px-3 text-xs rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-primary">
                    <option value="all">All Sources</option>
                    <option value="google_ads" {{ request('source') === 'google_ads' ? 'selected' : '' }}>Google Ads</option>
                    <option value="social" {{ request('source') === 'social' ? 'selected' : '' }}>Social Media (All)</option>
                    <option value="facebook" {{ request('source') === 'facebook' ? 'selected' : '' }}>Facebook / Meta Ads</option>
                    <option value="instagram" {{ request('source') === 'instagram' ? 'selected' : '' }}>Instagram</option>
                    <option value="tiktok" {{ request('source') === 'tiktok' ? 'selected' : '' }}>TikTok</option>
                    <option value="direct" {{ request('source') === 'direct' ? 'selected' : '' }}>Direct</option>
                    <option value="organic" {{ request('source') === 'organic' ? 'selected' : '' }}>Organic Search</option>
                    <option value="referral" {{ request('source') === 'referral' ? 'selected' : '' }}>Referral &amp; Other</option>
                </select>
            </div>

            <!-- Device -->
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">Device Form Factor</label>
                <select name="device" class="w-full py-2 px-3 text-xs rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-primary">
                    <option value="all">All Devices</option>
                    <option value="desktop" {{ request('device') === 'desktop' ? 'selected' : '' }}>Desktop</option>
                    <option value="mobile" {{ request('device') === 'mobile' ? 'selected' : '' }}>Mobile</option>
                    <option value="tablet" {{ request('device') === 'tablet' ? 'selected' : '' }}>Tablet</option>
                </select>
            </div>

            <!-- Country -->
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">Country</label>
                <select name="country" class="w-full py-2 px-3 text-xs rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-primary">
                    <option value="all">All Countries</option>
                    @foreach($countries as $c)
                        <option value="{{ $c }}" {{ request('country') === $c ? 'selected' : '' }}>{{ $c }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Lead / Inquiries -->
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">Inquiry Status</label>
                <select name="inquiry" class="w-full py-2 px-3 text-xs rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-primary">
                    <option value="">All Visitors</option>
                    <option value="yes" {{ request('inquiry') === 'yes' ? 'selected' : '' }}>With Leads / Inquiries</option>
                    <option value="no" {{ request('inquiry') === 'no' ? 'selected' : '' }}>Browsing Only</option>
                </select>
            </div>

            <!-- Filter Buttons -->
            <div class="flex items-end gap-2">
                <button type="submit" class="flex-1 py-2 px-3 bg-primary hover:bg-primary-dark text-white text-xs font-bold rounded-xl transition cursor-pointer">
                    <i class="bi bi-funnel-fill me-1"></i> Filter
                </button>
                @if(request()->anyFilled(['search', 'source', 'device', 'country', 'inquiry', 'starred', 'days']))
                    <a href="{{ route('admin.analytics.recordings.index') }}" class="py-2 px-3 bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-bold rounded-xl transition" title="Clear Filters">
                        <i class="bi bi-x-lg"></i>
                    </a>
                @endif
            </div>
        </form>

        <!-- Quick filter pills -->
        <div class="flex items-center gap-2 mt-3 pt-3 border-t border-slate-100 text-xs overflow-x-auto">
            <span class="text-slate-400 text-[11px] font-bold uppercase tracking-wider shrink-0">Quick Views:</span>
            <a href="{{ route('admin.analytics.recordings.index', ['source' => 'google_ads']) }}" 
               class="px-2.5 py-1 rounded-lg text-xs font-semibold transition shrink-0 {{ request('source') === 'google_ads' ? 'bg-amber-100 text-amber-900 border border-amber-300' : 'bg-slate-50 text-slate-600 hover:bg-slate-100 border border-slate-200' }}">
                <i class="bi bi-google text-amber-600 me-1"></i> Google Ads
            </a>
            <a href="{{ route('admin.analytics.recordings.index', ['source' => 'social']) }}" 
               class="px-2.5 py-1 rounded-lg text-xs font-semibold transition shrink-0 {{ request('source') === 'social' ? 'bg-blue-100 text-blue-900 border border-blue-300' : 'bg-slate-50 text-slate-600 hover:bg-slate-100 border border-slate-200' }}">
                <i class="bi bi-share-fill text-blue-600 me-1"></i> Social Media
            </a>
            <a href="{{ route('admin.analytics.recordings.index', ['source' => 'direct']) }}" 
               class="px-2.5 py-1 rounded-lg text-xs font-semibold transition shrink-0 {{ request('source') === 'direct' ? 'bg-slate-200 text-slate-900 border border-slate-300' : 'bg-slate-50 text-slate-600 hover:bg-slate-100 border border-slate-200' }}">
                <i class="bi bi-globe2 text-slate-600 me-1"></i> Direct
            </a>
            <a href="{{ route('admin.analytics.recordings.index', ['starred' => '1']) }}" 
               class="px-2.5 py-1 rounded-lg text-xs font-semibold transition shrink-0 {{ request('starred') === '1' ? 'bg-amber-100 text-amber-800 border border-amber-300' : 'bg-slate-50 text-slate-600 hover:bg-slate-100 border border-slate-200' }}">
                <i class="bi bi-star-fill text-amber-500 me-1"></i> Starred Sessions Only
            </a>
            <a href="{{ route('admin.analytics.recordings.index', ['inquiry' => 'yes']) }}" 
               class="px-2.5 py-1 rounded-lg text-xs font-semibold transition shrink-0 {{ request('inquiry') === 'yes' ? 'bg-emerald-100 text-emerald-800 border border-emerald-300' : 'bg-slate-50 text-slate-600 hover:bg-slate-100 border border-slate-200' }}">
                <i class="bi bi-check-circle-fill text-emerald-500 me-1"></i> Sessions with Inquiries
            </a>
            <a href="{{ route('admin.analytics.recordings.index', ['days' => '1']) }}" 
               class="px-2.5 py-1 rounded-lg text-xs font-semibold transition shrink-0 {{ request('days') === '1' ? 'bg-primary/10 text-primary border border-primary/30' : 'bg-slate-50 text-slate-600 hover:bg-slate-100 border border-slate-200' }}">
                <i class="bi bi-calendar-event me-1"></i> Today
            </a>
            <a href="{{ route('admin.analytics.recordings.index', ['days' => '7']) }}" 
               class="px-2.5 py-1 rounded-lg text-xs font-semibold transition shrink-0 {{ request('days') === '7' ? 'bg-primary/10 text-primary border border-primary/30' : 'bg-slate-50 text-slate-600 hover:bg-slate-100 border border-slate-200' }}">
                <i class="bi bi-calendar-week me-1"></i> Last 7 Days
            </a>
        </div>
    </div>

    <!-- Recordings Data Table -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        @if($recordings->isEmpty())
            <div class="p-12 text-center">
                <div class="w-16 h-16 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
                    <i class="bi bi-camera-video-off text-2xl"></i>
                </div>
                <h3 class="text-base font-bold text-slate-800">No session recordings match criteria</h3>
                <p class="text-xs text-slate-500 max-w-sm mx-auto mt-1">
                    Recordings will automatically appear as genuine human visitors explore the site. Headless bots and ignored admin testing IPs are automatically filtered out.
                </p>
                <div class="mt-4 flex items-center justify-center gap-2">
                    <a href="{{ url('/') }}" target="_blank" class="px-3.5 py-2 rounded-xl bg-primary text-white text-xs font-bold hover:bg-primary-dark transition">
                        Open Public Site <i class="bi bi-box-arrow-up-right ms-1"></i>
                    </a>
                </div>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-500 uppercase tracking-wider text-[10px] font-bold">
                        <tr>
                            <th class="py-3 px-2.5 w-9 text-center">Pin</th>
                            <th class="py-3 px-3 xl:px-4">Visitor &amp; Location</th>
                            <th class="py-3 px-3 xl:px-4">Traffic Source</th>
                            <th class="py-3 px-3 xl:px-4">Device &amp; System</th>
                            <th class="py-3 px-3 xl:px-4">Journey / Pages</th>
                            <th class="py-3 px-3 xl:px-4">Engagement</th>
                            <th class="py-3 px-3 xl:px-4">Duration &amp; Events</th>
                            <th class="py-3 px-3 xl:px-4">Lead Status</th>
                            <th class="py-3 px-3 xl:px-4 text-end sticky right-0 z-10 bg-slate-50 shadow-[-10px_0_14px_-10px_rgba(15,23,42,0.16)]">Replay Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                        @foreach($recordings as $rec)
                            <tr class="group hover:bg-slate-50/80 transition" id="rec-row-{{ $rec->id }}">
                                
                                <!-- Star Pin Toggle -->
                                <td class="py-3.5 px-2.5 text-center">
                                    <button type="button" 
                                            @click="toggleStar({{ $rec->id }})" 
                                            class="text-base transition hover:scale-110 cursor-pointer"
                                            :class="isStarred({{ $rec->id }}, {{ $rec->is_starred ? 'true' : 'false' }}) ? 'text-amber-500' : 'text-slate-300 hover:text-amber-400'"
                                            title="Star to permanently prevent auto-purge">
                                        <i class="bi" :class="isStarred({{ $rec->id }}, {{ $rec->is_starred ? 'true' : 'false' }}) ? 'bi-star-fill' : 'bi-star'"></i>
                                    </button>
                                </td>

                                <!-- Visitor & Location -->
                                <td class="py-3.5 px-3 xl:px-4">
                                    <div class="flex items-center gap-2.5">
                                        <div class="w-7 h-7 rounded-lg bg-slate-100 flex items-center justify-center text-slate-600 font-bold text-[11px] shrink-0">
                                            {{ strtoupper(substr($rec->country ?? 'UN', 0, 2)) }}
                                        </div>
                                        <div>
                                            <div class="font-bold text-slate-900 flex items-center gap-1.5">
                                                <span>{{ $rec->city ?: 'Unknown City' }}</span>
                                                <span class="text-slate-400 font-normal">({{ $rec->country ?: 'Global' }})</span>
                                            </div>
                                            <div class="text-[11px] text-slate-400 font-mono flex items-center gap-2 mt-0.5">
                                                <span>{{ $rec->client_ip }}</span>
                                                <span>&bull;</span>
                                                <span>{{ $rec->last_event_at?->diffForHumans() ?? $rec->created_at?->diffForHumans() }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <!-- Traffic Source -->
                                <td class="py-3.5 px-3 xl:px-4">
                                    <div>
                                        @include('partials.admin.channel-badge', ['channel' => $rec->normalized_channel])
                                    </div>
                                    <div class="text-[11px] text-slate-400 truncate max-w-[165px] mt-1" title="{{ $rec->source_detail }}">
                                        {{ $rec->source_detail }}
                                    </div>
                                </td>

                                <!-- Device & System -->
                                <td class="py-3.5 px-3 xl:px-4">
                                    <div class="flex items-center gap-2">
                                        <i class="bi {{ $rec->device_icon }} text-slate-500 text-sm"></i>
                                        <div>
                                            <div class="font-bold capitalize text-slate-800">{{ $rec->device_type }}</div>
                                            <div class="text-[11px] text-slate-400">
                                                {{ $rec->browser_name ?: 'Web Browser' }} {{ $rec->os_name ? '(' . $rec->os_name . ')' : '' }}
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <!-- Journey / Pages -->
                                <td class="py-3.5 px-3 xl:px-4 max-w-[180px] xl:max-w-xs">
                                    <div class="truncate font-semibold text-slate-900" title="{{ $rec->landing_page }}">
                                        {{ $rec->clean_landing_page }}
                                    </div>
                                    @if($rec->exit_page && $rec->clean_exit_page !== $rec->clean_landing_page)
                                        <div class="truncate text-[11px] text-slate-400 flex items-center gap-1 mt-0.5" title="{{ $rec->exit_page }}">
                                            <i class="bi bi-arrow-right text-[10px]"></i>
                                            <span>{{ $rec->clean_exit_page }}</span>
                                        </div>
                                    @endif
                                </td>

                                <!-- Engagement (Scroll Depth, Clicks & Page Depth) -->
                                @php $eng = $rec->engagement_meta; @endphp
                                <td class="py-3.5 px-3 xl:px-4 whitespace-nowrap">
                                    <div class="flex items-center gap-2">
                                        <div class="w-16 h-1.5 rounded-full bg-slate-100 overflow-hidden shrink-0">
                                            <div class="h-full rounded-full {{ $eng['bar_class'] }}" style="width: {{ min(100, (int) ($rec->max_scroll_percent ?? 0)) }}%"></div>
                                        </div>
                                        <span class="text-[11px] font-bold text-slate-800">{{ (int) ($rec->max_scroll_percent ?? 0) }}%</span>
                                    </div>
                                    <div class="text-[11px] text-slate-500 mt-1 flex items-center gap-1.5">
                                        <span>{{ number_format((int) ($rec->clicks_count ?? 0)) }} clicks</span>
                                        <span>&bull;</span>
                                        <span>{{ (int) ($rec->pages_count ?: 1) }} {{ ((int) ($rec->pages_count ?: 1)) === 1 ? 'pg' : 'pgs' }}</span>
                                        <span class="px-1.5 py-0.5 rounded border text-[9px] font-bold {{ $eng['badge_class'] }}">{{ $eng['label'] }}</span>
                                    </div>
                                </td>

                                <!-- Duration & Activity -->
                                <td class="py-3.5 px-3 xl:px-4 whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-bold bg-slate-100 text-slate-800">
                                        <i class="bi bi-stopwatch text-slate-500"></i>
                                        <span>{{ $rec->formatted_duration }}</span>
                                    </div>
                                    <div class="text-[11px] text-slate-400 mt-1 flex items-center gap-2">
                                        <span>{{ number_format($rec->events_count) }} events</span>
                                        <span>&bull;</span>
                                        <span>{{ $rec->formatted_file_size }}</span>
                                    </div>
                                </td>

                                <!-- Lead Status -->
                                <td class="py-3.5 px-3 xl:px-4 whitespace-nowrap">
                                    @if($rec->has_inquiry)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                            <i class="bi bi-check-circle-fill text-emerald-600"></i>
                                            Lead Submitted
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-medium text-slate-400 bg-slate-50">
                                            Browsing
                                        </span>
                                    @endif
                                </td>

                                <!-- Actions -->
                                <td class="py-3.5 px-3 xl:px-4 text-end whitespace-nowrap sticky right-0 z-10 bg-white group-hover:bg-slate-50 transition shadow-[-10px_0_14px_-10px_rgba(15,23,42,0.16)]">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button type="button" 
                                                @click="playSession({{ $rec->id }})" 
                                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-primary hover:bg-primary-dark text-white text-xs font-bold shadow-2xs transition cursor-pointer whitespace-nowrap">
                                            <i class="bi bi-play-circle-fill"></i>
                                            <span>Play Replay</span>
                                        </button>

                                        <button type="button" 
                                                @click="confirmDelete({{ $rec->id }})"
                                                class="p-1.5 rounded-xl text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition cursor-pointer" 
                                                title="Delete Recording">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            @if($recordings->hasPages())
                <div class="p-4 border-t border-slate-100">
                    {{ $recordings->links() }}
                </div>
            @endif
        @endif
    </div>

    <!-- ========================================== -->
    <!-- INTERACTIVE RRWEB REPLAYER MODAL           -->
    <!-- ========================================== -->
    <div x-show="playerModalOpen" 
         @keydown.escape.window="if (playerModalOpen) closePlayerModal()"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed inset-0 z-50 overflow-hidden bg-slate-950/85 backdrop-blur-md flex items-center justify-center p-1.5 sm:p-3"
         style="display: none;">
        
        <div class="bg-slate-900 border border-slate-800 rounded-2xl sm:rounded-3xl shadow-2xl w-full max-w-6xl h-[calc(100dvh-12px)] sm:h-[calc(100dvh-24px)] max-h-[96dvh] flex flex-col overflow-hidden text-slate-100"
             @click.outside="closePlayerModal()">
            
            <!-- Modal Header -->
            <div class="px-3.5 sm:px-5 py-2.5 sm:py-3 border-b border-slate-800 flex items-center justify-between gap-3 bg-slate-900/95 shrink-0">
                <div class="flex items-center gap-2.5 sm:gap-3 min-w-0">
                    <div class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-primary/20 text-primary-light flex items-center justify-center text-base font-black shrink-0">
                        <i class="bi bi-play-fill text-xl text-amber-400"></i>
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="text-xs sm:text-sm font-black text-white tracking-tight truncate">
                                Session Replay: <span class="text-amber-400 font-mono text-[11px] sm:text-xs" x-text="currentSession?.session_id || 'Loading...'"></span>
                            </h3>
                            <template x-if="currentSession?.is_starred">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/20 text-amber-300 border border-amber-500/30">
                                    <i class="bi bi-star-fill text-amber-400 me-0.5"></i> Starred
                                </span>
                            </template>
                        </div>
                        <div class="text-[11px] text-slate-400 flex items-center gap-1.5 sm:gap-2 flex-wrap mt-0.5">
                            <span x-text="currentSession?.city ? `${currentSession.city}, ${currentSession.country}` : 'Global'"></span>
                            <span>&bull;</span>
                            <span class="font-mono" x-text="currentSession?.client_ip"></span>
                            <span>&bull;</span>
                            <span class="capitalize" x-text="currentSession?.device_type"></span>
                            <span>&bull;</span>
                            <span x-text="currentSession?.formatted_duration"></span>
                        </div>
                    </div>
                </div>

                <!-- Header Actions -->
                <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
                    <button type="button" 
                            @click="toggleStarCurrent()"
                            class="p-1.5 sm:p-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-amber-400 transition cursor-pointer"
                            :title="currentSession?.is_starred ? 'Unstar Session' : 'Star Session'">
                        <i class="bi text-sm sm:text-base" :class="currentSession?.is_starred ? 'bi-star-fill text-amber-400' : 'bi-star'"></i>
                    </button>
                    <button type="button" 
                            @click="quickIgnoreCurrentIp()"
                            class="p-1.5 sm:p-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-rose-400 transition text-xs font-semibold hidden sm:inline-flex items-center gap-1.5 cursor-pointer"
                            title="Exclude this IP from analytics & recordings">
                        <i class="bi bi-shield-slash"></i>
                        <span>Exclude IP</span>
                    </button>
                    <button type="button" 
                            @click="closePlayerModal()"
                            class="p-1.5 sm:p-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-white transition cursor-pointer">
                        <i class="bi bi-x-lg text-sm sm:text-base"></i>
                    </button>
                </div>
            </div>

            <!-- Replayer Canvas Cinema Body -->
            <div id="rrweb-cinema-body" class="flex-1 min-h-0 p-2 sm:p-3.5 overflow-y-auto overflow-x-hidden flex flex-col items-center bg-slate-950 relative">
                
                <!-- Multi-Page Journey Jump Pills -->
                <template x-if="!loadingEvents && !playerError && sessionPages.length > 0">
                    <div id="rrweb-journey-bar" class="w-full max-w-5xl mb-2 shrink-0 flex items-center gap-1.5 overflow-x-auto whitespace-nowrap pb-1 text-[11px]">
                        <span class="text-slate-500 font-bold uppercase tracking-wider me-1 shrink-0">Journey Pages:</span>
                        <template x-for="(pg, idx) in sessionPages" :key="idx">
                            <button type="button"
                                    @click="jumpToOffset(pg.offset_ms)"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-800/90 hover:bg-amber-500/20 border border-slate-700 hover:border-amber-500/40 text-slate-200 hover:text-amber-300 transition cursor-pointer font-mono shrink-0">
                                <i class="bi bi-file-earmark-code text-amber-400"></i>
                                <span x-text="pg.path || '/'"></span>
                                <span class="text-slate-400" x-text="'@ ' + formatMs(pg.offset_ms)"></span>
                            </button>
                        </template>
                    </div>
                </template>

                <!-- Loading State -->
                <div x-show="loadingEvents" class="text-center py-12 my-auto">
                    <div class="w-12 h-12 rounded-full border-4 border-amber-400/20 border-t-amber-400 animate-spin mx-auto mb-3"></div>
                    <div class="text-sm font-bold text-slate-300">Decompressing Session Stream...</div>
                    <div class="text-xs text-slate-500 mt-1">Loading DOM mutations, mouse paths, and scroll events</div>
                </div>

                <!-- Error / Incomplete Stream Diagnostic State -->
                <div x-show="!loadingEvents && playerError" class="text-center py-12 my-auto max-w-lg px-4">
                    <div class="w-12 h-12 rounded-full bg-amber-500/20 text-amber-400 flex items-center justify-center mx-auto mb-3">
                        <i class="bi bi-exclamation-triangle-fill text-xl"></i>
                    </div>
                    <div class="text-sm font-bold text-white" x-text="playerError"></div>
                    <div class="text-xs text-slate-400 mt-2 leading-relaxed">
                        Visual replay requires an initial DOM FullSnapshot plus interaction events. Short single-click bounces or pre-fix cached streams without a FullSnapshot cannot reconstruct a viewport frame.
                    </div>
                </div>

                <!-- rrweb-player Mount Container -->
                <div x-show="!loadingEvents && !playerError" 
                     id="rrweb-player-target" 
                     class="w-full shrink-0 my-auto flex items-center justify-center rr-player-cinema">
                </div>
            </div>

            <!-- Footer Details Bar -->
            <div class="px-3.5 sm:px-5 py-2 sm:py-2.5 border-t border-slate-800 bg-slate-900/95 text-[11px] text-slate-400 flex items-center justify-between flex-wrap gap-x-3 gap-y-1 shrink-0">
                <div class="flex items-center gap-2 sm:gap-3 flex-wrap min-w-0">
                    <span>Source: <strong class="text-amber-300" x-text="currentSession?.traffic_channel || 'Direct'"></strong></span>
                    <span>&bull;</span>
                    <span>Scroll: <strong class="text-white" x-text="(currentSession?.max_scroll_percent || 0) + '%'"></strong></span>
                    <span>&bull;</span>
                    <span>Clicks: <strong class="text-white" x-text="currentSession?.clicks_count || 0"></strong></span>
                    <span>&bull;</span>
                    <span>Events: <strong class="text-white" x-text="currentSession?.events_count || 0"></strong></span>
                    <span class="hidden md:inline">&bull;</span>
                    <span class="hidden md:inline-flex items-center gap-1 max-w-xs truncate">Landing: <strong class="text-white truncate" x-text="currentSession?.landing_page || '/'"></strong></span>
                </div>
                <div class="flex items-center gap-1.5 shrink-0">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                    <span class="text-[11px] text-emerald-300/90 font-medium">Real Unmasked DOM &amp; Form Capture</span>
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================== -->
    <!-- SETTINGS & RETENTION CONFIG MODAL          -->
    <!-- ========================================== -->
    <div x-show="openSettingsModal" 
         x-transition 
         class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4"
         style="display: none;">
        
        <div class="bg-white rounded-3xl shadow-2xl border border-slate-200 w-full max-w-lg overflow-hidden"
             @click.outside="openSettingsModal = false">
            
            <form method="POST" action="{{ route('admin.analytics.recordings.settings') }}">
                @csrf
                <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
                            <i class="bi bi-sliders text-base"></i>
                        </div>
                        <h3 class="text-base font-bold text-slate-900">Recording Retention &amp; Policy</h3>
                    </div>
                    <button type="button" @click="openSettingsModal = false" class="text-slate-400 hover:text-slate-600">
                        <i class="bi bi-x-lg text-base"></i>
                    </button>
                </div>

                <div class="p-6 space-y-5">
                    <!-- Enable Recording Toggle -->
                    <div class="flex items-center justify-between p-3.5 rounded-2xl bg-slate-50 border border-slate-200">
                        <div>
                            <div class="text-xs font-bold text-slate-900">Enable Session Recordings</div>
                            <div class="text-[11px] text-slate-500">Record genuine human visitor sessions (bots always excluded)</div>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" name="session_recordings_enabled" value="1" class="sr-only peer" {{ ($stats['is_enabled'] ?? true) ? 'checked' : '' }}>
                            <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-emerald-500"></div>
                        </label>
                    </div>

                    <!-- Retention Duration Slider -->
                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="text-xs font-bold text-slate-800">Auto-Purge Retention Duration</label>
                            <span class="text-xs font-black text-primary font-mono" x-text="retentionDays + ' Days'"></span>
                        </div>
                        <input type="range" 
                               name="session_recordings_retention_days" 
                               min="3" 
                               max="90" 
                               step="1"
                               x-model="retentionDays"
                               class="w-full accent-primary h-2 bg-slate-200 rounded-lg cursor-pointer">
                        <div class="flex justify-between text-[10px] text-slate-400 mt-1 font-semibold">
                            <span>3 Days (Light)</span>
                            <span>14 Days (Recommended)</span>
                            <span>30 Days</span>
                            <span>90 Days</span>
                        </div>
                        <p class="text-[11px] text-slate-500 mt-2">
                            Recordings older than this threshold will be automatically removed daily via scheduled cron. <strong>Starred recordings are permanently protected</strong> from auto-purge.
                        </p>
                    </div>

                    <!-- Bulk Purge Actions Box -->
                    <div class="pt-4 border-t border-slate-100 space-y-2">
                        <div class="text-xs font-bold text-slate-800 uppercase tracking-wider text-[10px]">Manual Storage Cleanup</div>
                        <div class="flex items-center gap-2">
                            <button type="button" 
                                    @click="purgeExpiredNow()"
                                    class="flex-1 py-2 px-3 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition">
                                <i class="bi bi-trash3 me-1"></i> Purge Expired ({{ $stats['retention_days'] ?? 14 }}d+)
                            </button>
                            <button type="button" 
                                    @click="purgeAllNow()"
                                    class="py-2 px-3 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold transition">
                                <i class="bi bi-radioactive me-1"></i> Purge All
                            </button>
                        </div>
                    </div>
                </div>

                <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex items-center justify-end gap-2">
                    <button type="button" @click="openSettingsModal = false" class="py-2 px-4 rounded-xl border border-slate-200 text-slate-700 text-xs font-bold hover:bg-slate-100 transition">
                        Cancel
                    </button>
                    <button type="submit" class="py-2 px-5 rounded-xl bg-primary hover:bg-primary-dark text-white text-xs font-bold shadow-xs transition">
                        Save Preferences
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Hidden Purge Form for POST dispatch -->
    <form id="purge-form" method="POST" action="{{ route('admin.analytics.recordings.purge') }}" style="display: none;">
        @csrf
        <input type="hidden" name="mode" id="purge-mode" value="expired">
    </form>

</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/vendor/rrweb/rrweb-player.min.js') }}?v={{ @filemtime(public_path('assets/vendor/rrweb/rrweb-player.min.js')) ?: '20261215' }}"></script>
<script>
function recordingsHubApp() {
    return {
        playerModalOpen: false,
        openSettingsModal: false,
        retentionDays: {{ $stats['retention_days'] ?? 14 }},
        loadingEvents: false,
        playerError: null,
        currentSession: null,
        currentViewportMeta: null,
        sessionPages: [],
        playerInstance: null,
        activeFetchAbort: null,
        resizeTimer: null,
        starredMap: {},

        init() {
            const scheduleResize = () => {
                if (!this.playerModalOpen || !this.playerInstance) return;
                clearTimeout(this.resizeTimer);
                this.resizeTimer = setTimeout(() => this.resizePlayer(), 80);
            };
            window.addEventListener('resize', scheduleResize, { passive: true });
            ['fullscreenchange', 'webkitfullscreenchange', 'mozfullscreenchange'].forEach((evtName) => {
                document.addEventListener(evtName, () => {
                    if (!this.playerModalOpen || !this.playerInstance) return;
                    // Run immediately after rrweb-player's internal setTimeout(..., 0) fullscreen resize so controller bar stays pinned inside 100vh
                    setTimeout(() => this.resizePlayer(), 60);
                });
            });
        },

        destroyPlayerInstance() {
            if (this.playerInstance) {
                try {
                    if (typeof this.playerInstance.pause === 'function') {
                        this.playerInstance.pause();
                    }
                    if (typeof this.playerInstance.$destroy === 'function') {
                        this.playerInstance.$destroy();
                    }
                } catch (e) {}
                this.playerInstance = null;
            }
        },

        computePlayerDimensions() {
            const bodyEl = document.getElementById('rrweb-cinema-body');
            const journeyEl = document.getElementById('rrweb-journey-bar');
            const isFs = !!(document.fullscreenElement || document.webkitFullscreenElement || document.mozFullScreenElement);

            if (isFs) {
                const fsControllerH = window.innerWidth < 560 ? 116 : 84;
                return {
                    width: Math.max(300, Math.floor(window.innerWidth)),
                    height: Math.max(200, Math.floor(window.innerHeight - fsControllerH))
                };
            }

            const bodyStyle = bodyEl ? window.getComputedStyle(bodyEl) : null;
            const padX = bodyStyle ? (parseFloat(bodyStyle.paddingLeft) || 0) + (parseFloat(bodyStyle.paddingRight) || 0) : 28;
            const padY = bodyStyle ? (parseFloat(bodyStyle.paddingTop) || 0) + (parseFloat(bodyStyle.paddingBottom) || 0) : 28;

            const rawAvailW = bodyEl && bodyEl.clientWidth > 0
                ? bodyEl.clientWidth - padX - 8
                : Math.min(1080, window.innerWidth - 48);
            const availW = Math.max(280, Math.min(1080, Math.floor(rawAvailW)));

            const controllerH = availW < 560 ? 116 : 84;
            const journeyH = journeyEl ? (journeyEl.offsetHeight + 10) : 0;

            const rawAvailH = bodyEl && bodyEl.clientHeight > 0
                ? bodyEl.clientHeight - padY - journeyH - controllerH - 12
                : window.innerHeight - 280 - controllerH;

            const maxFrameH = Math.max(180, Math.min(620, Math.floor(rawAvailH)));
            const meta = this.currentViewportMeta;
            const isPortrait = meta && Number(meta.height) > Number(meta.width);
            const idealH = isPortrait
                ? maxFrameH
                : Math.min(maxFrameH, Math.round(availW * 0.62));

            return {
                width: availW,
                height: Math.max(180, Math.min(maxFrameH, idealH))
            };
        },

        resizePlayer() {
            if (!this.playerInstance) return;
            const dims = this.computePlayerDimensions();
            try {
                if (typeof this.playerInstance.$set === 'function') {
                    this.playerInstance.$set({
                        width: dims.width,
                        height: dims.height
                    });
                }
                if (typeof this.playerInstance.triggerResize === 'function') {
                    this.playerInstance.triggerResize();
                }
            } catch (e) {}
        },

        isStarred(id, initialVal) {
            if (this.starredMap[id] !== undefined) {
                return this.starredMap[id];
            }
            return initialVal;
        },

        toggleStar(id) {
            const self = this;
            fetch(`/admin/analytics/recordings/${id}/toggle-star`, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Accept': 'application/json'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    self.starredMap[id] = data.is_starred;
                    if (self.currentSession && self.currentSession.id === id) {
                        self.currentSession.is_starred = data.is_starred;
                    }
                }
            })
            .catch(err => console.error('Failed to toggle star:', err));
        },

        toggleStarCurrent() {
            if (this.currentSession && this.currentSession.id) {
                this.toggleStar(this.currentSession.id);
            }
        },

        quickIgnoreCurrentIp() {
            if (!this.currentSession || !this.currentSession.client_ip) return;
            const ip = this.currentSession.client_ip;
            if (!confirm(`Exclude IP ${ip} from all visitor telemetry and recordings?`)) return;

            fetch('/admin/api/visitors/quick-ignore', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ ip: ip, reason: 'Excluded via Session Replay' })
            })
            .then(res => res.json())
            .then(data => {
                alert(`IP ${ip} has been added to Ignore Rules.`);
            })
            .catch(err => alert('Failed to exclude IP: ' + err.message));
        },

        formatMs(ms) {
            const totalSec = Math.max(0, Math.floor((ms || 0) / 1000));
            const m = Math.floor(totalSec / 60);
            const s = totalSec % 60;
            return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
        },

        jumpToOffset(offsetMs) {
            if (this.playerInstance && typeof this.playerInstance.goto === 'function') {
                this.playerInstance.goto(Math.max(0, offsetMs || 0), true);
            }
        },

        playSession(id) {
            if (this.activeFetchAbort) {
                try { this.activeFetchAbort.abort(); } catch (e) {}
            }
            this.destroyPlayerInstance();

            this.playerModalOpen = true;
            this.loadingEvents = true;
            this.playerError = null;
            this.currentSession = null;
            this.currentViewportMeta = null;
            this.sessionPages = [];

            const target = document.getElementById('rrweb-player-target');
            if (target) {
                target.innerHTML = '';
            }

            this.activeFetchAbort = typeof AbortController !== 'undefined' ? new AbortController() : null;

            fetch(`/admin/analytics/recordings/${id}/events`, this.activeFetchAbort ? { signal: this.activeFetchAbort.signal } : {})
                .then(res => res.json())
                .then(data => {
                    this.loadingEvents = false;
                    this.currentSession = data.recording || null;
                    this.sessionPages = Array.isArray(data.pages) ? data.pages : [];

                    if (!data.success || !data.replayable || !data.events || data.events.length < 2) {
                        this.playerError = data.reason || 'No DOM FullSnapshot or playable activity captured in this session.';
                        return;
                    }

                    this.$nextTick(() => {
                        this.mountPlayer(data.events, data.recommended_meta);
                    });
                })
                .catch(err => {
                    if (err && err.name === 'AbortError') return;
                    this.loadingEvents = false;
                    this.playerError = 'Failed to load recording events: ' + (err?.message || 'Unknown error');
                });
        },

        mountPlayer(events, recommendedMeta) {
            const target = document.getElementById('rrweb-player-target');
            if (!target) return;
            target.innerHTML = '';

            if (typeof window.rrwebPlayer !== 'function') {
                this.playerError = 'Session replay player asset failed to load. Please hard-refresh the page.';
                return;
            }

            // Guarantee Meta (type 4) event with valid viewport dimensions precedes FullSnapshot so rrwebPlayer unhides & scales cleanly
            let stream = Array.isArray(events) ? events.slice() : [];
            if (stream.length > 0 && !stream.some(e => Number(e.type) === 4)) {
                const fallback = recommendedMeta || {
                    href: window.location.origin + (this.currentSession?.landing_page || '/'),
                    width: this.currentSession?.device_type === 'mobile' ? 390 : 1280,
                    height: this.currentSession?.device_type === 'mobile' ? 844 : 800
                };
                stream.unshift({
                    type: 4,
                    data: fallback,
                    timestamp: stream[0].timestamp || Date.now()
                });
            }

            try {
                const metaEvent = stream.find(e => Number(e.type) === 4 && e.data && Number(e.data.width) > 0 && Number(e.data.height) > 0);
                this.currentViewportMeta = metaEvent ? metaEvent.data : (recommendedMeta || null);

                const dims = this.computePlayerDimensions();

                this.playerInstance = new rrwebPlayer({
                    target: target,
                    props: {
                        events: stream,
                        width: dims.width,
                        height: dims.height,
                        autoPlay: true,
                        showController: true,
                        speedOption: [1, 2, 4, 8],
                        skipInactive: true,
                        mouseTail: {
                            strokeStyle: '#f59e0b',
                            lineWidth: 2
                        }
                    }
                });

                // Re-measure once after modal transition & DOM paint so controls never clip on compact laptops
                requestAnimationFrame(() => {
                    requestAnimationFrame(() => this.resizePlayer());
                });
            } catch (err) {
                this.playerError = 'Player initialization error: ' + (err?.message || 'Unknown error');
            }
        },

        closePlayerModal() {
            if (this.activeFetchAbort) {
                try { this.activeFetchAbort.abort(); } catch (e) {}
                this.activeFetchAbort = null;
            }
            clearTimeout(this.resizeTimer);
            this.destroyPlayerInstance();
            this.playerModalOpen = false;
            const target = document.getElementById('rrweb-player-target');
            if (target) {
                target.innerHTML = '';
            }
            this.currentViewportMeta = null;
            this.sessionPages = [];
        },

        confirmDelete(id) {
            if (!confirm('Are you sure you want to delete this session recording? This will free up storage immediately.')) {
                return;
            }

            fetch(`/admin/analytics/recordings/${id}`, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Accept': 'application/json'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    const row = document.getElementById(`rec-row-${id}`);
                    if (row) row.remove();
                }
            })
            .catch(err => alert('Failed to delete recording: ' + err.message));
        },

        purgeExpiredNow() {
            if (!confirm(`Purge all recordings older than ${this.retentionDays} days? Starred recordings will NOT be deleted.`)) {
                return;
            }
            document.getElementById('purge-mode').value = 'expired';
            document.getElementById('purge-form').submit();
        },

        purgeAllNow() {
            if (!confirm('CAUTION: Are you sure you want to purge ALL session recordings? Starred recordings will remain safe.')) {
                return;
            }
            document.getElementById('purge-mode').value = 'all';
            document.getElementById('purge-form').submit();
        }
    };
}
</script>
@endpush
