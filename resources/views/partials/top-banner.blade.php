@php
    if (!isset($topBannerActive)) {
        $bannerState = app(\App\Services\FrontendLayoutDataService::class)->resolveTopBannerState($settings ?? []);
        $topBannerActive = $bannerState['topBannerActive'];
        $topBannerCode = $bannerState['topBannerCode'];
        $topBannerBadge = $bannerState['topBannerBadge'];
        $topBannerText = $bannerState['topBannerText'];
    }
@endphp

@if($topBannerActive)
<div id="dunesTopPromoBanner" class="py-2.5 ps-3 pe-12 text-white text-center relative z-30 shadow-sm flex items-center justify-center flex-wrap gap-x-2 gap-y-1.5 text-xs sm:text-sm" style="background: linear-gradient(90deg, #111827 0%, #1f2937 50%, #0f172a 100%); border-bottom: 2px solid #F69044;">
    @if(!empty($topBannerBadge))
    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] sm:text-xs font-black uppercase bg-amber-400 text-slate-950 tracking-wider shrink-0">{{ $topBannerBadge }}</span>
    @endif
    <span class="font-bold flex items-center gap-1.5 min-w-0">
        <i class="bi bi-tag-fill text-amber-400 shrink-0" aria-hidden="true"></i>
        <span class="line-clamp-2 sm:line-clamp-none max-w-[260px] sm:max-w-none text-start sm:text-center">{{ $topBannerText }}</span>
    </span>
    <button type="button" class="inline-flex items-center gap-1.5 px-3.5 py-2 min-h-[44px] rounded-full text-xs font-extrabold bg-amber-400 hover:bg-amber-300 text-slate-950 shadow-sm transition-all top-banner-copy-btn cursor-pointer shrink-0" data-code="{{ $topBannerCode }}">
        <span>CODE: <strong class="font-mono font-black">{{ $topBannerCode }}</strong></span>
        <i class="bi bi-clipboard" aria-hidden="true"></i>
    </button>
    <button type="button" class="text-white/70 hover:text-white transition-colors absolute end-1.5 top-1/2 -translate-y-1/2 w-11 h-11 flex items-center justify-center text-sm cursor-pointer" aria-label="{{ __('ui.common.close') }}" onclick="document.getElementById('dunesTopPromoBanner').style.display='none'; if(window.syncHeaderHeight) window.syncHeaderHeight();">
        <i class="bi bi-x-lg" aria-hidden="true"></i>
    </button>
</div>
@endif
