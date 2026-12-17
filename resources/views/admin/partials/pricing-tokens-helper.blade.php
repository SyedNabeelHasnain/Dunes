@php
    $tokenHelperTour = $tokenTour ?? null;
    $tokenHelperItems = app(\App\Services\DynamicPricingTokenService::class)->availableTokensForAdmin($tokenHelperTour);
@endphp
@if(! empty($tokenHelperItems))
<div class="rounded-2xl border border-amber-200/80 bg-amber-50/70 p-3.5 space-y-2.5" x-data="{ copiedToken: '', openTokens: false }">
    <div class="flex items-center justify-between gap-2">
        <button type="button"
                @click="openTokens = !openTokens"
                class="flex items-center gap-2 text-left text-xs font-extrabold text-amber-900 cursor-pointer">
            <i class="bi bi-braces-asterisk text-primary"></i>
            <span>Live Dynamic Price Variables</span>
            <span class="rounded-full bg-white px-2 py-0.5 text-[10px] font-bold text-amber-700 border border-amber-200">Auto-Syncs with Pricing</span>
        </button>
        <button type="button"
                @click="openTokens = !openTokens"
                class="text-[11px] font-bold text-amber-800 hover:text-primary cursor-pointer inline-flex items-center gap-1">
            <span x-text="openTokens ? 'Hide' : 'Show ({{ count($tokenHelperItems) }})'">Show ({{ count($tokenHelperItems) }})</span>
            <i class="bi" :class="openTokens ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
        </button>
    </div>
    <p class="text-[11px] text-amber-900/80 leading-relaxed">
        Paste any variable below into titles, meta descriptions, descriptions, or FAQs. Whenever you update a live price in CMS, every page, schema, and feed updates automatically. Click any chip to copy.
    </p>
    <div x-show="openTokens" x-cloak class="flex flex-wrap gap-1.5 pt-1">
        @foreach($tokenHelperItems as $tItem)
        <button type="button"
                @click="navigator.clipboard && navigator.clipboard.writeText(@js($tItem['token'])); copiedToken = @js($tItem['token']); setTimeout(() => { if (copiedToken === @js($tItem['token'])) copiedToken = ''; }, 1800)"
                class="inline-flex items-center gap-1.5 rounded-xl border border-amber-200 bg-white px-2.5 py-1.5 text-[11px] hover:border-primary hover:bg-orange-50/60 transition cursor-pointer"
                title="Click to copy {{ $tItem['token'] }}">
            <code class="font-mono font-bold text-slate-800">{{ $tItem['token'] }}</code>
            <span class="text-slate-400">&rarr;</span>
            <span class="font-bold text-emerald-700">{{ $tItem['preview'] }}</span>
            <span class="text-[10px] text-slate-400 hidden sm:inline">({{ $tItem['label'] }})</span>
            <span x-show="copiedToken === @js($tItem['token'])" x-cloak class="text-[10px] font-black text-primary">Copied</span>
        </button>
        @endforeach
    </div>
</div>
@endif
