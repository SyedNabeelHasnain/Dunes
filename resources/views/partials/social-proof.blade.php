<!-- Real-Time Social Proof & Urgency Toast Component (Tailwind v4 — Lazy-mounted on first toast) -->
@php
    $spEnabled = (string) ($settings['social_proof_enabled'] ?? '1') === '1';
    $spMobileEnabled = (string) ($settings['social_proof_mobile_enabled'] ?? '1') === '1';
    $spInitialDelayMs = max(1, (int) ($settings['social_proof_initial_delay'] ?? 8)) * 1000;
    $spDurationMs = max(2, (int) ($settings['social_proof_duration'] ?? 6)) * 1000;
    $spIntervalMs = max(5, (int) ($settings['social_proof_interval'] ?? 24)) * 1000;
@endphp
@if($spEnabled)
<div id="dunesSocialProofToast"
     class="fixed bottom-24 sm:bottom-6 start-4 sm:start-6 z-40 max-w-sm w-[calc(100%-2rem)] pb-safe opacity-0 translate-y-6 scale-95 pointer-events-none transition-all duration-500 ease-out {{ $spMobileEnabled ? '' : 'hidden sm:block' }}"
     data-mobile-enabled="{{ $spMobileEnabled ? '1' : '0' }}"
     data-initial-delay="{{ $spInitialDelayMs }}"
     data-duration="{{ $spDurationMs }}"
     data-interval="{{ $spIntervalMs }}"
     aria-live="polite"
     role="status"
     style="display: none;">
    <template id="dunesSocialProofCardTpl">
    <div class="p-3 bg-white/95 backdrop-blur-md rounded-2xl shadow-2xl border border-slate-200/90 flex items-center gap-3 relative">
        <button type="button"
                class="absolute top-1 end-1 w-11 h-11 rounded-full text-slate-500 hover:text-slate-800 hover:bg-slate-100 flex items-center justify-center transition-colors cursor-pointer text-lg leading-none"
                id="socialProofCloseBtn"
                aria-label="{{ __('ui.common.close') }}">&times;</button>

        <div class="relative shrink-0 w-12 h-12 rounded-xl overflow-hidden bg-slate-100 shadow-2xs">
            <img id="spTourImage" src="{{ asset('images/evening-desert-safari-dubai-hero.avif') }}" alt="Tour" class="w-full h-full object-cover" width="48" height="48" loading="lazy">
            <span class="absolute -bottom-1 -end-1 bg-white rounded-full p-0.5 shadow-2xs text-emerald-500 text-xs flex items-center justify-center" title="{{ __('ui.trust.instant_confirmation') }}">
                <i class="bi bi-patch-check-fill" aria-hidden="true"></i>
            </span>
        </div>

        <div class="flex-1 min-w-0 pe-8">
            <div class="flex items-center gap-1 mb-0.5">
                <span class="font-bold text-slate-900 text-xs truncate max-w-[130px]" id="spCustomerName">Michael R.</span>
                <span class="text-slate-600 text-xs">booked</span>
            </div>
            <a href="{{ localized_route('tours.index') }}" id="spTourLink" class="block font-bold text-xs text-primary hover:text-primary-dark transition-colors truncate">
                Premium Evening Desert Safari
            </a>
            <div class="flex items-center gap-1.5 text-slate-600 text-xs mt-0.5">
                <span id="spTimeAgo" class="flex items-center gap-1"><i class="bi bi-clock" aria-hidden="true"></i>12m ago</span>
                <span>&bull;</span>
                <span class="text-emerald-600 font-semibold flex items-center gap-0.5"><i class="bi bi-shield-check" aria-hidden="true"></i> Verified</span>
            </div>
        </div>
    </div>
    </template>
</div>
@endif
