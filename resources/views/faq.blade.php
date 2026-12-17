@extends('layouts.app')

@php
    $cmsSvc = app(\App\Services\CmsContentService::class);
    $faqPage = $cmsSvc->getPage('faq');
    $faqTitle = ($faqPage && $faqPage->title) ? $faqPage->title : __('ui.faq.title');
    $faqSubtitle = ($faqPage && $faqPage->subtitle) ? $faqPage->subtitle : __('ui.faq.subtitle');
    $faqsSec = $cmsSvc->getSection('faq', 'faqs');
    $supportSec = $cmsSvc->getSection('faq', 'support_banner');
@endphp

@section('content')
@push('schema')
<script type="application/ld+json">
{
  "@@context": "https://schema.org",
  "@graph": [
    {
      "@type": "BreadcrumbList",
      "@id": {!! json_encode($canonical . '#breadcrumb', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
      "itemListElement": [
        {
          "@type": "ListItem",
          "position": 1,
          "name": {!! json_encode(__('ui.nav.home') ?? 'Home', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
          "item": {!! json_encode(localized_route('home'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}
        },
        {
          "@type": "ListItem",
          "position": 2,
          "name": {!! json_encode(__('ui.nav.faq') ?? 'FAQ', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
          "item": {!! json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}
        }
      ]
    }
    @if(isset($faqs) && $faqs->count() > 0)
    ,
    {
      "@type": "FAQPage",
      "@id": {!! json_encode($canonical . '#faqpage', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
      "inLanguage": {!! json_encode($currentLocale ?? app()->getLocale() ?? 'en', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
      "mainEntity": [
        @foreach($faqs as $f)
        {
          "@type": "Question",
          "name": {!! json_encode(resolve_pricing_tokens($f->question), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
          "acceptedAnswer": {
            "@type": "Answer",
            "text": {!! json_encode(resolve_pricing_tokens($f->answer), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}
          }
        }{{ $loop->last ? '' : ',' }}
        @endforeach
      ]
    }
    @endif
  ]
}
</script>
@endpush

<!-- Page Header Section -->
<section class="hero-subpage bg-slate-950 text-white relative overflow-hidden" style="padding-top: calc(var(--header-h, 72px) + 2.5rem);">
    <div class="absolute inset-0 w-full h-full bg-[radial-gradient(ellipse_at_15%_20%,rgba(246,144,68,0.18)_0%,transparent_60%)]"></div>
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
        <nav aria-label="{{ __('ui.common.breadcrumb') }}">
            <ol class="flex items-center gap-2 text-xs sm:text-sm text-white/70 mb-4">
                <li><a href="{{ localized_route('home') }}" class="hover:text-white transition-colors">{{ __('ui.nav.home') }}</a></li>
                <li><span class="text-white/40">/</span></li>
                <li class="text-white font-semibold" aria-current="page">{{ __('ui.faq.title') }}</li>
            </ol>
        </nav>
        <div class="flex flex-col md:flex-row justify-between items-start md:items-end gap-4">
            <div>
                <span class="glass-dark text-white rounded-full px-3.5 py-1 text-xs font-semibold inline-flex items-center gap-1.5 mb-2 shadow-xs">
                    <i class="bi bi-patch-question-fill text-primary" aria-hidden="true"></i>{{ __('ui.faq.help_center') }}
                </span>
                <h1 class="text-3xl sm:text-4xl lg:text-5xl font-extrabold text-white tracking-tight mb-2">{{ $faqTitle }}</h1>
                <p class="text-sm sm:text-base text-white/80 max-w-2xl leading-relaxed">{{ $faqSubtitle }}</p>
            </div>
            <div class="hidden lg:block shrink-0">
                <span class="bg-primary/20 text-primary border border-primary/40 px-4 py-2 rounded-full font-bold text-sm inline-flex items-center gap-1.5">
                    <i class="bi bi-clock-history" aria-hidden="true"></i>{{ __('ui.faq.support_247') }}
                </span>
            </div>
        </div>
    </div>
</section>

<!-- Regulatory E-E-A-T & Trust Bar -->
<section class="bg-slate-50 py-3.5 border-b border-slate-200 shadow-xs">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3 sm:gap-6">
            <div class="flex items-center gap-2.5">
                <i class="bi bi-patch-check-fill text-primary text-xl shrink-0" aria-hidden="true"></i>
                <div>
                    <div class="font-bold text-slate-900 text-xs sm:text-sm leading-snug">{{ __('ui.trust_strip.dtcm_licensed') }}</div>
                    <div class="text-slate-500 text-[11px]">{{ __('ui.trust_strip.dtcm_desc') }}</div>
                </div>
            </div>
            <div class="flex items-center gap-2.5">
                <i class="bi bi-arrow-repeat text-emerald-600 text-xl shrink-0" aria-hidden="true"></i>
                <div>
                    <div class="font-bold text-slate-900 text-xs sm:text-sm leading-snug">{{ __('ui.trust_strip.free_cancel') }}</div>
                    <div class="text-slate-500 text-[11px]">{{ __('ui.trust_strip.free_cancel_desc') }}</div>
                </div>
            </div>
            <div class="flex items-center gap-2.5">
                <i class="bi bi-award-fill text-amber-500 text-xl shrink-0" aria-hidden="true"></i>
                <div>
                    <div class="font-bold text-slate-900 text-xs sm:text-sm leading-snug">{{ __('ui.trust_strip.halal_food') }}</div>
                    <div class="text-slate-500 text-[11px]">{{ __('ui.trust_strip.halal_food_desc') }}</div>
                </div>
            </div>
            <div class="flex items-center gap-2.5">
                <i class="bi bi-shield-lock-fill text-cyan-600 text-xl shrink-0" aria-hidden="true"></i>
                <div>
                    <div class="font-bold text-slate-900 text-xs sm:text-sm leading-snug">{{ __('ui.why_choose_us.instant_confirm') }}</div>
                    <div class="text-slate-500 text-[11px]">{{ __('ui.trust_strip.secure_checkout_desc') }}</div>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="py-12 sm:py-20 bg-white">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        @if($cmsSvc->isSectionVisible('faq', 'faqs'))
        <!-- Live Instant Search Bar for FAQs -->
        <div class="mb-10">
            <div class="bg-slate-50 rounded-2xl p-4 border border-slate-200 shadow-xs">
                <div class="relative">
                    <i class="bi bi-search absolute start-4 top-1/2 -translate-y-1/2 text-slate-500" aria-hidden="true"></i>
                    <input type="text" id="faqSearchInput" aria-label="{{ __('ui.faq.search_placeholder') }}" class="w-full rounded-full ps-11 pe-4 py-3 bg-white border border-slate-200 text-base sm:text-sm text-slate-800 placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-primary/40 shadow-xs" placeholder="{{ __('ui.faq.search_placeholder') }}" oninput="handleFaqSearch(this.value)">
                </div>
            </div>
        </div>

        <div x-data="{ openFaq: 0 }" class="space-y-3.5">
            @foreach($faqs as $i => $f)
            @php
                $faqQ = resolve_pricing_tokens($f->question);
                $faqA = resolve_pricing_tokens($f->answer);
            @endphp
            <div class="faq-item bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden transition-all duration-200" data-question="{{ strtolower($faqQ) }}" data-answer="{{ strtolower($faqA) }}">
                <button type="button" 
                        id="page-faq-btn-{{ $i }}"
                        class="w-full text-start px-5 sm:px-6 py-4 sm:py-5 min-h-[52px] font-bold text-slate-900 flex items-start justify-between gap-4 cursor-pointer"
                        @click="openFaq = (openFaq === {{ $i }} ? null : {{ $i }})"
                        :aria-expanded="openFaq === {{ $i }} ? 'true' : 'false'"
                        aria-controls="page-faq-panel-{{ $i }}">
                    <span class="inline-flex items-start gap-3 text-sm sm:text-base leading-snug">
                        <i class="bi bi-question-circle-fill text-primary shrink-0 mt-0.5" aria-hidden="true"></i>
                        <span>{{ $faqQ }}</span>
                    </span>
                    <i class="bi bi-chevron-down transition-transform duration-300 text-slate-500 shrink-0 mt-1"
                       :class="openFaq === {{ $i }} ? 'rotate-180 text-primary' : ''"
                       aria-hidden="true"></i>
                </button>
                <div id="page-faq-panel-{{ $i }}"
                     role="region"
                     aria-labelledby="page-faq-btn-{{ $i }}"
                     x-show="openFaq === {{ $i }}" 
                     x-collapse 
                     x-cloak 
                     class="px-5 sm:px-6 pb-5 text-slate-600 text-xs sm:text-sm leading-relaxed border-t border-slate-200 pt-3.5">
                    {{ $faqA }}
                </div>
            </div>
            @endforeach
        </div>

        <div id="noFaqResults" class="text-center py-12 hidden">
            <div class="w-16 h-16 bg-slate-100 rounded-full flex items-center justify-center mx-auto mb-3 text-2xl text-slate-500">
                <i class="bi bi-search" aria-hidden="true"></i>
            </div>
            <p class="text-base font-bold text-slate-900 mb-1">{{ __('ui.faq.no_results_title') }}</p>
            <p class="text-slate-500 text-sm">{{ __('ui.faq.no_results_desc') }}</p>
        </div>
        @endif

        @if($cmsSvc->isSectionVisible('faq', 'support_banner'))
        <div class="mt-14 p-8 sm:p-12 text-center bg-slate-50 rounded-3xl border border-slate-200">
            <div class="w-16 h-16 bg-white rounded-full flex items-center justify-center mx-auto mb-4 text-2xl text-primary shadow-xs">
                <i class="bi bi-chat-dots-fill" aria-hidden="true"></i>
            </div>
            <h2 class="text-2xl font-extrabold text-slate-900 mb-2">{{ $supportSec?->title ?: __('ui.faq.still_have_questions') }}</h2>
            <p class="text-slate-600 text-sm mb-6 max-w-md mx-auto">{{ $supportSec?->subtitle ?: __('ui.faq.team_ready') }}</p>
            <div class="flex flex-col sm:flex-row justify-center gap-3">
                <a href="https://wa.me/{{ preg_replace('/[^0-9]/','',$settings['site_whatsapp'] ?? '971502456056') }}?text={{ urlencode('Hi! I have a question about your tours.') }}" class="btn-whatsapp-animated rounded-full px-6 py-3 font-bold text-white text-sm inline-flex items-center justify-center gap-2 shadow-sm cursor-pointer w-full sm:w-auto min-h-[44px]" target="_blank" rel="noopener noreferrer" data-action="whatsapp">
                    <i class="bi bi-whatsapp" aria-hidden="true"></i>
                    <span>{{ __('ui.faq.whatsapp_247') }}</span>
                </a>
                <a href="{{ localized_route('contact') }}" class="btn-desert-animated rounded-full px-6 py-3 font-bold text-white text-sm inline-flex items-center justify-center gap-2 shadow-sm w-full sm:w-auto min-h-[44px]">
                    <i class="bi bi-envelope" aria-hidden="true"></i>
                    <span>{{ __('ui.nav.contact') }}</span>
                </a>
            </div>
        </div>
        @endif
    </div>
</section>

@push('scripts')
<script>
function handleFaqSearch(query) {
    const q = (query || '').trim().toLowerCase();
    const items = document.querySelectorAll('.faq-item');
    let visibleCount = 0;

    items.forEach(item => {
        const question = item.dataset.question || '';
        const answer = item.dataset.answer || '';
        if (!q || question.includes(q) || answer.includes(q)) {
            item.style.display = 'block';
            visibleCount++;
        } else {
            item.style.display = 'none';
        }
    });

    const noResults = document.getElementById('noFaqResults');
    if (noResults) {
        if (visibleCount > 0) {
            noResults.classList.add('hidden');
        } else {
            noResults.classList.remove('hidden');
        }
    }
}
</script>
@endpush
@endsection
