<div class="flex flex-wrap items-center justify-center gap-3 mb-6">
    @if(!empty($googleReviewUrl))
        <a href="{{ $googleReviewUrl }}" target="_blank" rel="noopener noreferrer" class="border border-white/20 hover:bg-white/10 text-white text-xs sm:text-sm font-bold rounded-full px-5 py-2.5 min-h-[44px] inline-flex items-center gap-2">
            <i class="bi bi-google" aria-hidden="true"></i> {{ __('ui.review_submit.google_review') }}
        </a>
    @endif
    <a href="{{ $privateFeedbackUrl }}" class="border border-white/20 hover:bg-white/10 text-white text-xs sm:text-sm font-bold rounded-full px-5 py-2.5 min-h-[44px] inline-flex items-center gap-2">
        <i class="bi bi-chat-heart" aria-hidden="true"></i> {{ __('ui.review_submit.submit_feedback') }}
    </a>
</div>
