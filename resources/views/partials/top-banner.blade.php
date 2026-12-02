@php
    $settingsService = app(\App\Services\SettingsService::class);
    $bannerEnabled = $settingsService->get('promo_top_banner_enabled');
    $bannerActive = $settingsService->get('top_promo_banner_active');

    // If either setting explicitly says '0', it is definitively disabled
    $topBannerActive = true;
    if ($bannerEnabled === '0' || $bannerActive === '0') {
        $topBannerActive = false;
    } elseif ($bannerEnabled !== '1' && $bannerActive !== '1') {
        // If neither is explicitly enabled as '1', default to false
        $topBannerActive = false;
    }

    $topBannerCode = trim($settingsService->get('promo_top_banner_code', $settingsService->get('top_promo_banner_code', 'DUNESWELCOME')));

    // If promo code exists in DB and is marked inactive, do NOT display banner (cached 300s to avoid per-request SQL)
    if ($topBannerActive && !empty($topBannerCode)) {
        try {
            $couponStatuses = \Illuminate\Support\Facades\Cache::remember('site_promo_coupon_status_v1', 300, function () {
                return \App\Models\Coupon::whereIn('code', ['DUNESWELCOME', 'FIRST25', 'MATCH5', 'SAVE5'])
                    ->pluck('status', 'code')
                    ->all();
            });
            $upperCode = strtoupper($topBannerCode);
            $status = is_array($couponStatuses) && array_key_exists($upperCode, $couponStatuses)
                ? $couponStatuses[$upperCode]
                : \App\Models\Coupon::where('code', $topBannerCode)->value('status');
            if ($status !== null && $status !== 'active') {
                $topBannerActive = false;
            }
        } catch (\Throwable $e) {}
    }

    $topBannerBadge = $settingsService->get('promo_top_banner_badge', 'Limited Time Offer');
    $rawBannerText = $settingsService->get('promo_top_banner_text', $settingsService->get('top_promo_banner_text', 'Special Online Exclusive: Get 25% OFF on all Desert Safari Tours! • 100% Free 24h Cancellation'));
    $topBannerText = trim(preg_replace('/[\x{1F300}-\x{1F64F}\x{1F680}-\x{1F6FF}\x{1F900}-\x{1F9FF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}]/u', '', $rawBannerText));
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
<script>
document.addEventListener('click', function(e) {
    var btn = e.target.closest('.top-banner-copy-btn');
    if (!btn) return;
    e.preventDefault();
    var code = btn.dataset.code || 'FIRST25';
    var openBooking = function() {
        if (window.Alpine && Alpine.store('modal')) {
            Alpine.store('modal').open('booking', { promo: code });
        }
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(code).then(function() {
            var orig = btn.innerHTML;
            btn.innerHTML = '<span class="text-emerald-950 font-bold">COPIED!</span> <i class="bi bi-check-lg text-emerald-950" aria-hidden="true"></i>';
            setTimeout(function() { btn.innerHTML = orig; }, 2000);
            openBooking();
        }).catch(openBooking);
    } else {
        openBooking();
    }
});
</script>
@endif
