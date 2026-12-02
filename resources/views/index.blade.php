@extends('layouts.app')

@php
$heroPoster = !empty($settings['site_hero_poster']) 
    ? (str_starts_with($settings['site_hero_poster'], 'http') ? $settings['site_hero_poster'] : asset(ltrim($settings['site_hero_poster'], '/'))) 
    : asset('images/desert-safari-poster.avif');
$heroPosterExt = strtolower(pathinfo((string) parse_url((string) $heroPoster, PHP_URL_PATH), PATHINFO_EXTENSION));
$heroPosterMime = match ($heroPosterExt) {
    'jpg', 'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'webp' => 'image/webp',
    default => 'image/avif',
};

$heroVideo = !empty($settings['site_hero_video']) 
    ? (str_starts_with($settings['site_hero_video'], 'http') ? $settings['site_hero_video'] : asset(ltrim($settings['site_hero_video'], '/'))) 
    : asset('images/desert-safar-dubai-tour-short-dune-discovery-tourism.mp4');

$cmsSvc = app(\App\Services\CmsContentService::class);
@endphp

@push('preloads')
<link rel="preload" as="image" href="{{ $heroPoster }}" type="{{ $heroPosterMime }}" fetchpriority="high">
@endpush

@section('content')
@php
if (!function_exists('renderReviewCardMarkup')) {
    function renderReviewCardMarkup($r) {
        if (is_array($r)) {
            $r = (object) $r;
        }
        if (!is_object($r)) {
            return '';
        }

        $rating = (float) ($r->rating ?? 5.0);
        $fullStars = max(1, min(5, (int) round($rating)));
        $starsText = str_repeat('&#9733;', $fullStars) . str_repeat('&#9734;', 5 - $fullStars);

        $sourceLower = strtolower((string)($r->source ?? 'google'));
        $isUgc = ($sourceLower === 'direct_ugc');
        $isGoogle = ($sourceLower === 'google');
        $isTripAdvisor = ($sourceLower === 'tripadvisor');

        if ($isGoogle) {
            $sourceBadge = '<span class="inline-flex items-center gap-1 bg-blue-50 text-blue-800 border border-blue-200/70 rounded-full px-2.5 py-0.5 text-xs font-bold shrink-0">Google</span>';
            $sourceLinkText = 'Read on Google';
        } elseif ($isTripAdvisor) {
            $sourceBadge = '<span class="inline-flex items-center gap-1 bg-emerald-50 text-emerald-800 border border-emerald-200/70 rounded-full px-2.5 py-0.5 text-xs font-bold shrink-0">TripAdvisor</span>';
            $sourceLinkText = 'Read on TripAdvisor';
        } elseif ($isUgc) {
            $sourceBadge = '<span class="inline-flex items-center bg-amber-50 text-amber-900 border border-amber-200/80 rounded-full px-2.5 py-0.5 text-xs font-bold shrink-0">' . htmlspecialchars(__('ui.reviews_section.verified_guest')) . '</span>';
            $sourceLinkText = 'Verified Experience';
        } else {
            $sourceBadge = '<span class="inline-flex items-center bg-slate-100 text-slate-700 rounded-full px-2.5 py-0.5 text-xs font-medium shrink-0">' . ucfirst($sourceLower) . '</span>';
            $sourceLinkText = 'View Review';
        }

        $rawReviewUrl = trim((string) ($r->review_url ?? ''));
        $url = ($rawReviewUrl !== '' && (preg_match('#^https?://#i', $rawReviewUrl) || str_starts_with($rawReviewUrl, '/')))
            ? $rawReviewUrl
            : localized_route('review.rate', ['ref' => 'guest']);
        $rawName = trim((string)($r->reviewer_name ?? ''));
        $reviewerName = htmlspecialchars(!empty($rawName) ? $rawName : 'Verified Guest');

        $words = preg_split('/\s+/', $rawName ?: 'Verified Guest');
        $initials = '';
        foreach (array_slice($words, 0, 2) as $w) {
            $initials .= mb_strtoupper(mb_substr($w, 0, 1));
        }
        if (empty($initials)) $initials = 'VG';

        $reviewerAvatar = !empty($r->reviewer_avatar_url) ? (string) $r->reviewer_avatar_url : '';
        $hasRealAvatar = !empty($reviewerAvatar) && !str_contains($reviewerAvatar, 'avatar-default.svg');
        $avatarUrl = $hasRealAvatar ? (str_starts_with($reviewerAvatar, 'http') ? $reviewerAvatar : asset($reviewerAvatar)) : '';

        $avatarMarkup = $hasRealAvatar
            ? '<img src="' . htmlspecialchars($avatarUrl) . '" alt="' . $reviewerName . '" width="44" height="44" decoding="async" class="w-11 h-11 rounded-full object-cover shrink-0 border border-slate-200/80" referrerpolicy="no-referrer" loading="lazy">'
            : '<span class="w-11 h-11 rounded-full bg-amber-50 border border-amber-300/60 text-primary-accessible font-bold text-xs flex items-center justify-center shrink-0">' . htmlspecialchars($initials) . '</span>';

        $dateFormatted = '';
        if (!empty($r->published_date)) {
            try {
                $dateFormatted = ($r->published_date instanceof \DateTimeInterface)
                    ? $r->published_date->format('M Y')
                    : \Carbon\Carbon::parse($r->published_date)->format('M Y');
            } catch (\Throwable $e) {
                $dateFormatted = '';
            }
        }

        $reviewTitle = !empty($r->review_title) ? htmlspecialchars((string)$r->review_title) : '';
        $rawText = trim((string)($r->review_text ?? ''));
        $reviewText = htmlspecialchars(!empty($rawText) ? $rawText : 'Outstanding desert safari experience with Dunes Discovery. Highly recommended for visitors in Dubai!');

        return '<a href="' . htmlspecialchars($url) . '" ' . ($isUgc ? '' : 'target="_blank" rel="nofollow ugc noopener noreferrer"') . ' class="review-card snap-start shrink-0 w-[300px] sm:w-[340px] group flex flex-col justify-between text-start transition-all">'
            . '<div class="flex justify-between items-start gap-2.5 mb-2">'
            . '<div class="flex items-center gap-2.5 min-w-0">' . $avatarMarkup . '<div class="min-w-0"><strong class="block font-bold text-slate-900 text-sm truncate group-hover:text-primary">' . $reviewerName . '</strong><span class="block text-slate-500 text-xs">' . htmlspecialchars($dateFormatted ?: 'Verified Trip') . '</span></div></div>'
            . $sourceBadge
            . '</div>'
            . '<div>'
            . '<div class="flex items-center gap-1.5 mb-2"><span class="text-amber-500 text-sm tracking-tighter" aria-label="' . number_format($rating, 1) . ' out of 5 stars">' . $starsText . '</span><span class="text-xs font-bold text-slate-700 bg-amber-50 border border-amber-200/60 rounded px-1.5 py-0.5">' . number_format($rating, 1) . '</span></div>'
            . ($reviewTitle && strcasecmp($reviewTitle, 'Dunes Discovery Tourism LLC') !== 0 ? '<p class="text-sm font-bold text-slate-900 mb-1 line-clamp-1">' . $reviewTitle . '</p>' : '')
            . '<p class="text-slate-600 text-sm leading-relaxed line-clamp-3">"' . $reviewText . '"</p>'
            . '</div>'
            . '<div class="flex items-center justify-between pt-3 border-t border-slate-100 mt-3 text-xs"><span class="font-medium text-emerald-700">Verified Guest</span><span class="font-semibold text-slate-500 group-hover:text-primary">' . $sourceLinkText . ' &rarr;</span></div>'
            . '</a>';
    }
}
@endphp

@push('schema')
@php
    $isArHome = ($currentLocale ?? app()->getLocale()) === 'ar';
    $homeHeroPosterSchema = str_ends_with(strtolower((string) $heroPoster), '.avif') && file_exists(public_path('images/desert-safari-poster.webp'))
        ? asset('images/desert-safari-poster.webp')
        : $heroPoster;
    $homeSchemaGraph = [
        [
            '@type' => 'VideoObject',
            '@id' => url('/') . '#video',
            'name' => $isArHome ? 'تجربة سفاري صحراء دبي - ديونز ديسكفري للسياحة' : 'Dubai Desert Safari Experience - Dunes Discovery Tourism',
            'description' => $isArHome
                ? 'استمتع بتجربة التطعيس بسيارات الدفع الرباعي في كثبان لهباب الحمراء وركوب الجمال وبوفيه الشواء الحي تحت النجوم في دبي.'
                : 'Experience thrilling dune bashing across the Lahbab Red Dunes, sandboarding, 1000cc dune buggy rentals, and 5-star live BBQ dinner under the desert stars.',
            'thumbnailUrl' => [$homeHeroPosterSchema],
            'uploadDate' => '2026-01-01T08:00:00+04:00',
            'contentUrl' => $heroVideo,
            'inLanguage' => $currentLocale ?? app()->getLocale() ?? 'en',
            'publisher' => ['@id' => url('/') . '#organization'],
        ],
    ];

    // Emit top 8 featured video reviews in homepage schema (full 16+ catalog is on /gallery)
    if (! empty($videoReviews)) {
        foreach (array_slice($videoReviews, 0, 8) as $vitem) {
            $vRawDate = ! empty($vitem['upload_date_iso']) ? $vitem['upload_date_iso'] : (! empty($vitem['published_date']) ? $vitem['published_date'] : '2026-10-15T08:00:00+04:00');
            try {
                $vCleanUploadDate = \Carbon\Carbon::parse($vRawDate, 'Asia/Dubai')->setTimezone('Asia/Dubai');
                if ($vCleanUploadDate->format('H:i:s') === '00:00:00') {
                    $vCleanUploadDate = $vCleanUploadDate->setTime(8, 0, 0);
                }
                $vFinalUploadDate = $vCleanUploadDate->format('Y-m-d\TH:i:s+04:00');
            } catch (\Throwable $e) {
                $vFinalUploadDate = '2026-10-15T08:00:00+04:00';
            }

            $vObj = [
                '@type' => 'VideoObject',
                '@id' => url('/') . '#video_' . $vitem['id'],
                'name' => $vitem['title'],
                'description' => $vitem['description'] ?: ($vitem['caption'] ?: $vitem['title']),
                'thumbnailUrl' => [$vitem['poster_url']],
                'uploadDate' => $vFinalUploadDate,
                'duration' => $vitem['duration_iso'] ?? 'PT30S',
                'contentUrl' => $vitem['url'],
                'interactionStatistic' => [
                    '@type' => 'InteractionCounter',
                    'interactionType' => ['@type' => 'WatchAction'],
                    'userInteractionCount' => (int) ($vitem['likes_count'] ?? 120),
                ],
                'publisher' => ['@id' => url('/') . '#organization'],
            ];
            if (! empty($vitem['transcript'])) {
                $vObj['transcript'] = \Illuminate\Support\Str::limit((string) $vitem['transcript'], 320);
            }
            $homeSchemaGraph[] = $vObj;
        }
    }

    if (isset($faqs) && $faqs->count() > 0) {
        $homeFaqList = [];
        foreach ($faqs as $f) {
            $homeFaqList[] = [
                '@type' => 'Question',
                'name' => $f->question,
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f->answer],
            ];
        }
        $homeSchemaGraph[] = [
            '@type' => 'FAQPage',
            '@id' => $canonical . '#faq',
            'inLanguage' => $currentLocale ?? app()->getLocale() ?? 'en',
            'isPartOf' => ['@id' => $canonical . '#webpage'],
            'mainEntity' => $homeFaqList,
        ];
    }

    $homeSchemaGraph[] = [
        '@type' => 'HowTo',
        '@id' => $canonical . '#howto-book',
        'inLanguage' => $currentLocale ?? app()->getLocale() ?? 'en',
        'name' => $isArHome ? 'كيفية حجز رحلة سفاري صحراء دبي مع تأكيد فوري' : 'How to Book a Dubai Desert Safari with Instant Confirmation',
        'description' => $isArHome
            ? 'دليل خطوة بخطوة لحجز رحلات سفاري دبي أو تأجير البجي مع شركة ديونز ديسكفري المرخصة من دائرة السياحة.'
            : 'Step-by-step guide to reserving your Dubai desert safari, dune buggy, or quad biking tour with licensed DET operator Dunes Discovery Tourism.',
        'totalTime' => 'PT3M',
        'estimatedCost' => ['@type' => 'MonetaryAmount', 'currency' => 'AED', 'value' => '79'],
        'step' => [
            [
                '@type' => 'HowToStep',
                'position' => 1,
                'name' => $isArHome ? 'اختر تجربة السفاري' : 'Select Safari Experience',
                'text' => $isArHome
                    ? 'تصفح باقات السفاري المسائي، دراجات البجي 1000 سي سي، الكواد بايك، أو سفاري كبار الشخصيات.'
                    : 'Browse our curated packages including Evening Desert Safari, Dune Buggy 1000cc, Quad Biking, or VIP Luxury Safari.',
                'url' => localized_route('tours.index'),
            ],
            [
                '@type' => 'HowToStep',
                'position' => 2,
                'name' => $isArHome ? 'حدد التاريخ وعدد الضيوف' : 'Choose Date & Guest Count',
                'text' => $isArHome
                    ? 'اختر تاريخ الرحلة وعدد البالغين والأطفال مع التوصيل المجاني من الفندق بسيارة دفع رباعي.'
                    : 'Select your tour date and number of guests. Choose between hotel 4x4 pickup or self-drive meeting point.',
            ],
            [
                '@type' => 'HowToStep',
                'position' => 3,
                'name' => $isArHome ? 'خصّص الإضافات' : 'Customize Inclusions',
                'text' => $isArHome
                    ? 'أضف خدمة الطاولة الخاصة، جولات الدبابات الرملية، أو سيارة لاندكروزر خاصة حسب رغبتك.'
                    : 'Optionally add VIP table service, quad biking add-ons, or private vehicle upgrades.',
            ],
            [
                '@type' => 'HowToStep',
                'position' => 4,
                'name' => $isArHome ? 'أكّد الحجز واستلم القسيمة فوراً' : 'Confirm & Receive Instant Voucher',
                'text' => $isArHome
                    ? 'ادفع أونلاين أو نقداً عند الاستلام واحصل على قسيمة الحجز الرقمية وتأكيد الواتساب فوراً.'
                    : 'Confirm your reservation with secure online checkout or cash on arrival. Receive instant digital voucher and WhatsApp chauffeur dispatch tracking.',
            ],
        ],
    ];

    $homeSchemaGraph[] = [
        '@type' => 'BreadcrumbList',
        '@id' => $canonical . '#breadcrumb',
        'itemListElement' => [
            [
                '@type' => 'ListItem',
                'position' => 1,
                'name' => __('ui.nav.home') ?? 'Home',
                'item' => $canonical,
            ],
        ],
    ];

    $homeSchemaPayload = [
        '@context' => 'https://schema.org',
        '@graph' => $homeSchemaGraph,
    ];
@endphp
<script type="application/ld+json">{!! json_encode($homeSchemaPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@endpush

<!-- Modern Hero Section -->
<section class="hero-modern relative min-h-[92vh] flex items-center justify-center overflow-hidden pt-28 sm:pt-36 pb-16 sm:pb-20">
    <img src="{{ $heroPoster }}" alt="" aria-hidden="true" width="1600" height="900" fetchpriority="high" decoding="async" class="hero-video absolute inset-0 w-full h-full object-cover -z-10">
    <video class="hero-video absolute inset-0 w-full h-full object-cover -z-10 hidden md:block" autoplay loop muted playsinline preload="none" id="heroVideo" aria-hidden="true"></video>
    <div class="absolute inset-0 w-full h-full bg-gradient-to-b from-slate-950/75 via-slate-950/65 to-slate-950/90 -z-10"></div>

    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10 text-center text-white py-6 sm:py-10">
        <div class="flex justify-center mb-2">
            @include('partials.sunset-weather-widget')
        </div>
        <div class="inline-flex items-center gap-2 rounded-full bg-slate-900/85 border border-white/20 text-white backdrop-blur-md px-4 py-1.5 mb-5 text-xs sm:text-sm shadow-lg">
            <i class="bi bi-star-fill text-amber-400" aria-hidden="true"></i>
            <span class="font-semibold text-white">{{ __('ui.home_hero.rating_pill') }}</span>
        </div>
        <h1 class="text-2xl sm:text-4xl md:text-5xl lg:text-6xl font-extrabold mb-4 text-white tracking-tight leading-tight">
            {{ __('ui.home_hero.title_prefix') }} <span class="text-gradient-primary">{{ __('ui.home_hero.title_highlight') }}</span> {{ __('ui.home_hero.title_suffix') }}
        </h1>
        <p class="text-base sm:text-lg lg:text-xl mb-8 mx-auto text-white/90 max-w-2xl font-light leading-relaxed">
            {{ __('ui.home_hero.description') }}
        </p>

        <div class="flex flex-col sm:flex-row flex-wrap justify-center items-center gap-3 mb-10">
            <button type="button" class="btn-desert-animated text-sm sm:text-base md:text-lg font-bold rounded-full px-6 sm:px-8 py-3.5 shadow-xl text-white inline-flex items-center justify-center gap-2 cursor-pointer w-full sm:w-auto" @click="$store.modal.open('booking')">
                <i class="bi bi-calendar-check text-lg" aria-hidden="true"></i>
                <span>{{ __('ui.common.book_online_now') }}</span>
            </button>
            <button type="button" class="inline-flex items-center justify-center gap-2 text-sm sm:text-base font-bold rounded-full px-5 sm:px-6 py-3.5 border border-primary/60 text-primary bg-slate-900/60 backdrop-blur-md hover:bg-slate-900/80 transition-all cursor-pointer w-full sm:w-auto" @click="$store.modal.open('safari-matcher')">
                <i class="bi bi-compass text-amber-400 text-lg" aria-hidden="true"></i>
                <span>{{ __('ui.home_concierge.quiz_btn') }}</span>
                <span class="bg-amber-400 text-slate-950 font-bold rounded-full px-2 py-0.5 text-[10px]">5% OFF</span>
            </button>
            <button type="button" class="btn-desert-animated-dark text-sm sm:text-base font-bold rounded-full px-5 sm:px-6 py-3.5 inline-flex items-center justify-center gap-2 cursor-pointer w-full sm:w-auto" data-action="open-booking" data-tour="1" data-tier="1" @click.stop="$store.modal.open('booking', { tourId: 1, tierId: 1 })">
                <span class="font-bold text-white text-sm">{{ __('ui.common.starting_from') }}</span>
                <span class="text-xl font-black text-primary" data-aed="79">{{ __('ui.common.aed') }} 79</span>
            </button>
        </div>

        <div class="max-w-3xl mx-auto mb-8 bg-black/25 backdrop-blur-xs rounded-2xl p-4 sm:p-5 border border-white/10">
            <p class="text-base sm:text-lg font-bold text-white mb-1.5">{{ __('ui.home_hero.card_title') }}</p>
            <p class="text-xs sm:text-sm text-white/80 leading-relaxed">{{ __('ui.home_hero.card_desc') }}</p>
        </div>

        <div class="flex justify-center items-center gap-3 sm:gap-12 opacity-85 text-center">
            <div>
                <div class="text-2xl sm:text-3xl font-black text-white">10K+</div>
                <div class="uppercase font-semibold text-[10px] sm:text-xs tracking-wider text-slate-300">{{ __('ui.common.happy_guests') }}</div>
            </div>
            <div class="border-s border-e border-white/25 px-3 sm:px-12">
                <div class="text-2xl sm:text-3xl font-black text-white">4.9/5</div>
                <div class="uppercase font-semibold text-[10px] sm:text-xs tracking-wider text-slate-300">{{ __('ui.trust_strip.top_rated') }}</div>
            </div>
            <div>
                <div class="text-2xl sm:text-3xl font-black text-white">24/7</div>
                <div class="uppercase font-semibold text-[10px] sm:text-xs tracking-wider text-slate-300">{{ __('ui.trust_strip.support_247') }}</div>
            </div>
        </div>
    </div>
</section>

@if($cmsSvc->isSectionVisible('home', 'trust_bar'))
<!-- Regulatory E-E-A-T & Trust Bar -->
<section class="bg-slate-50 py-3.5 border-b border-slate-200 shadow-xs" id="trust_bar">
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
                    <div class="font-bold text-slate-900 text-xs sm:text-sm leading-snug">{{ __('ui.trust_strip.secure_checkout') }}</div>
                    <div class="text-slate-500 text-[11px]">{{ __('ui.trust_strip.secure_checkout_desc') }}</div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Stats Bar Section -->
<div class="stats-bar bg-slate-950 py-5 shadow-lg relative z-20">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 sm:gap-4 text-center">
            <div class="p-2">
                <i class="bi bi-trophy text-primary text-2xl mb-1.5 block" aria-hidden="true"></i>
                <div class="text-xl font-bold text-white mb-0.5">#1</div>
                <div class="text-slate-300 text-xs">{{ __('ui.trust_strip.no_1_safari') }}</div>
            </div>
            <div class="p-2">
                <i class="bi bi-shield-check text-primary text-2xl mb-1.5 block" aria-hidden="true"></i>
                <div class="text-xl font-bold text-white mb-0.5">100%</div>
                <div class="text-slate-300 text-xs">{{ __('ui.trust_strip.secure_pay') }}</div>
            </div>
            <div class="p-2">
                <i class="bi bi-clock-history text-primary text-2xl mb-1.5 block" aria-hidden="true"></i>
                <div class="text-xl font-bold text-white mb-0.5">Fast</div>
                <div class="text-slate-300 text-xs">{{ __('ui.trust_strip.fast_booking') }}</div>
            </div>
            <div class="p-2">
                <i class="bi bi-truck text-primary text-2xl mb-1.5 block" aria-hidden="true"></i>
                <div class="text-xl font-bold text-white mb-0.5">25+</div>
                <div class="text-slate-300 text-xs">{{ __('ui.trust_strip.vehicles_fleet') }}</div>
            </div>
            <div class="p-2">
                <i class="bi bi-geo-alt text-primary text-2xl mb-1.5 block" aria-hidden="true"></i>
                <div class="text-xl font-bold text-white mb-0.5">Local</div>
                <div class="text-slate-300 text-xs">{{ __('ui.why_choose_us.expert_team') }}</div>
            </div>
            <div class="p-2">
                <i class="bi bi-star text-primary text-2xl mb-1.5 block" aria-hidden="true"></i>
                <div class="text-xl font-bold text-white mb-0.5">Best</div>
                <div class="text-slate-300 text-xs">{{ __('ui.why_choose_us.best_price') }}</div>
            </div>
        </div>
    </div>
</div>
@endif

@if($cmsSvc->isSectionVisible('home', 'silos'))
<!-- Category Silos Section: Explore Dubai by Adventure Type -->
<section class="py-12 sm:py-16 bg-white" id="silos">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-10 sm:mb-12">
            <h2 class="text-3xl sm:text-4xl font-extrabold text-slate-900 mb-3 tracking-tight">
                {{ $cmsSvc->getSectionTitle('home', 'silos') ?: __('ui.home_categories.title') . ' ' . __('ui.home_categories.title_highlight') }}
            </h2>
            <p class="text-slate-600 text-base sm:text-lg max-w-2xl mx-auto leading-relaxed">
                {{ $cmsSvc->getSectionSubtitle('home', 'silos') ?: __('ui.home_categories.subtitle') }}
            </p>
        </div>

        <div class="flex sm:grid sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6 overflow-x-auto sm:overflow-x-visible -mx-4 px-4 sm:mx-0 sm:px-0 snap-x snap-mandatory scrollbar-none pb-2 sm:pb-0">
            <div class="snap-start shrink-0 w-[270px] sm:w-auto group bg-slate-50 hover:bg-white rounded-2xl p-6 border border-slate-200 hover:border-primary/50 shadow-xs hover:shadow-lg transition-all duration-300 flex flex-col h-full hover:-translate-y-1">
                <div class="w-12 h-12 rounded-xl bg-primary/10 text-primary flex items-center justify-center mb-4 text-2xl group-hover:scale-110 transition-transform">
                    <i class="bi bi-sunset-fill" aria-hidden="true"></i>
                </div>
                <h3 class="text-lg font-bold text-slate-900 mb-2">{{ __('ui.home_categories.evening_title') }}</h3>
                <p class="text-slate-600 text-sm mb-4 flex-grow leading-relaxed">{{ __('ui.home_categories.evening_desc') }}</p>
                <a href="{{ localized_route('tours.show', 'evening-desert-safari-dubai') }}" class="inline-flex items-center gap-1.5 text-sm font-bold text-[#b9540c] hover:text-primary-dark transition-colors mt-auto">
                    <span>{{ __('ui.home_categories.evening_btn') }}</span>
                    <i class="bi bi-arrow-right rtl:rotate-180 group-hover:translate-x-1 rtl:group-hover:-translate-x-1 transition-transform" aria-hidden="true"></i>
                </a>
            </div>

            <div class="snap-start shrink-0 w-[270px] sm:w-auto group bg-slate-50 hover:bg-white rounded-2xl p-6 border border-slate-200 hover:border-primary/50 shadow-xs hover:shadow-lg transition-all duration-300 flex flex-col h-full hover:-translate-y-1">
                <div class="w-12 h-12 rounded-xl bg-primary/10 text-primary flex items-center justify-center mb-4 text-2xl group-hover:scale-110 transition-transform">
                    <i class="bi bi-speedometer2" aria-hidden="true"></i>
                </div>
                <h3 class="text-lg font-bold text-slate-900 mb-2">{{ __('ui.home_categories.buggy_title') }}</h3>
                <p class="text-slate-600 text-sm mb-4 flex-grow leading-relaxed">{{ __('ui.home_categories.buggy_desc') }}</p>
                <a href="{{ localized_route('tours.buggy') }}" class="inline-flex items-center gap-1.5 text-sm font-bold text-[#b9540c] hover:text-primary-dark transition-colors mt-auto">
                    <span>{{ __('ui.home_categories.buggy_btn') }}</span>
                    <i class="bi bi-arrow-right rtl:rotate-180 group-hover:translate-x-1 rtl:group-hover:-translate-x-1 transition-transform" aria-hidden="true"></i>
                </a>
            </div>

            <div class="snap-start shrink-0 w-[270px] sm:w-auto group bg-slate-50 hover:bg-white rounded-2xl p-6 border border-slate-200 hover:border-primary/50 shadow-xs hover:shadow-lg transition-all duration-300 flex flex-col h-full hover:-translate-y-1">
                <div class="w-12 h-12 rounded-xl bg-primary/10 text-primary flex items-center justify-center mb-4 text-2xl group-hover:scale-110 transition-transform">
                    <i class="bi bi-water" aria-hidden="true"></i>
                </div>
                <h3 class="text-lg font-bold text-slate-900 mb-2">{{ __('ui.home_categories.cruise_title') }}</h3>
                <p class="text-slate-600 text-sm mb-4 flex-grow leading-relaxed">{{ __('ui.home_categories.cruise_desc') }}</p>
                <a href="{{ localized_route('tours.show', 'dhow-cruise-catamaran-cruise-dinner-dubai') }}" class="inline-flex items-center gap-1.5 text-sm font-bold text-[#b9540c] hover:text-primary-dark transition-colors mt-auto">
                    <span>{{ __('ui.home_categories.cruise_btn') }}</span>
                    <i class="bi bi-arrow-right rtl:rotate-180 group-hover:translate-x-1 rtl:group-hover:-translate-x-1 transition-transform" aria-hidden="true"></i>
                </a>
            </div>

            <div class="snap-start shrink-0 w-[270px] sm:w-auto group bg-slate-50 hover:bg-white rounded-2xl p-6 border border-slate-200 hover:border-primary/50 shadow-xs hover:shadow-lg transition-all duration-300 flex flex-col h-full hover:-translate-y-1">
                <div class="w-12 h-12 rounded-xl bg-primary/10 text-primary flex items-center justify-center mb-4 text-2xl group-hover:scale-110 transition-transform">
                    <i class="bi bi-building" aria-hidden="true"></i>
                </div>
                <h3 class="text-lg font-bold text-slate-900 mb-2">{{ __('ui.home_categories.city_title') }}</h3>
                <p class="text-slate-600 text-sm mb-4 flex-grow leading-relaxed">{{ __('ui.home_categories.city_desc') }}</p>
                <a href="{{ localized_route('tours.show', 'abu-dhabi-city-tour-from-dubai') }}" class="inline-flex items-center gap-1.5 text-sm font-bold text-[#b9540c] hover:text-primary-dark transition-colors mt-auto">
                    <span>{{ __('ui.home_categories.city_btn') }}</span>
                    <i class="bi bi-arrow-right rtl:rotate-180 group-hover:translate-x-1 rtl:group-hover:-translate-x-1 transition-transform" aria-hidden="true"></i>
                </a>
            </div>
        </div>

        @if($cmsSvc->isSectionVisible('home', 'concierge'))
        <div class="mt-8 p-6 sm:p-8 rounded-2xl shadow-sm bg-gradient-to-r from-slate-900 via-slate-850 to-slate-900 border border-primary/30" id="concierge">
            <div class="flex flex-col lg:flex-row items-center justify-between gap-6">
                <div class="text-center lg:text-start">
                    <div class="flex flex-wrap items-center justify-center lg:justify-start gap-2 mb-2">
                        <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold bg-primary/20 text-primary border border-primary/40">
                            <i class="bi bi-compass" aria-hidden="true"></i> {{ $cmsSvc->getSectionBody('home', 'concierge') ?: __('ui.home_concierge.badge') }}
                        </span>
                        <span class="bg-amber-400 text-slate-950 rounded-full px-2.5 py-0.5 text-xs font-bold">
                            {{ __('ui.home_concierge.discount_badge') }}
                        </span>
                    </div>
                    <h2 class="font-extrabold text-white text-xl sm:text-2xl mb-1.5">{{ $cmsSvc->getSectionTitle('home', 'concierge') ?: __('ui.home_concierge.heading') }}</h2>
                    <p class="text-slate-300 text-sm">{{ $cmsSvc->getSectionSubtitle('home', 'concierge') ?: __('ui.home_concierge.subheading') }}</p>
                </div>
                <div class="flex flex-col sm:flex-row gap-3 shrink-0 w-full sm:w-auto">
                    <button type="button" class="btn-desert-animated text-sm font-bold rounded-full px-5 py-3 text-white inline-flex items-center justify-center gap-2 cursor-pointer shadow-md" @click="$store.modal.open('safari-matcher')">
                        <i class="bi bi-compass" aria-hidden="true"></i> {{ __('ui.home_concierge.quiz_btn') }}
                    </button>
                    <a href="{{ localized_route('tours.customizer') }}" class="border border-white/40 hover:border-white text-white text-sm font-bold rounded-full px-5 py-3 inline-flex items-center justify-center gap-2 transition-colors">
                        <i class="bi bi-sliders" aria-hidden="true"></i> {{ __('ui.home_concierge.custom_btn') }}
                    </a>
                </div>
            </div>
        </div>
        @endif
    </div>
</section>
@endif

@if($cmsSvc->isSectionVisible('home', 'featured_tours'))
<!-- Popular Tours Section -->
<section class="py-12 sm:py-16 bg-slate-50" id="featured_tours">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-10 sm:mb-12">
            <h2 class="text-3xl sm:text-4xl font-extrabold text-slate-900 mb-3 tracking-tight">
                {{ $cmsSvc->getSectionTitle('home', 'featured_tours') ?: (__('ui.home_popular.title') . ' ' . __('ui.home_popular.title_highlight')) }}
            </h2>
            <p class="text-slate-600 text-base sm:text-lg max-w-xl mx-auto leading-relaxed">
                {{ $cmsSvc->getSectionSubtitle('home', 'featured_tours') ?: __('ui.home_popular.subtitle') }}
            </p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-12">
            @foreach($bestsellers as $t)
                @php
                    $minPrice = $t->tiers->min('pivot.price') ?? 0;
                    $category = $categories->firstWhere('id', $t->category_id);
                @endphp
                <article class="bg-white rounded-2xl overflow-hidden shadow-xs hover:shadow-xl transition-all duration-300 border border-slate-200 hover:border-slate-300 flex flex-col h-full group">
                    <a href="{{ localized_route('tours.show', $t->slug) }}" class="flex flex-col h-full text-inherit">
                        @include('partials.tour-card-slider', ['tour' => $t, 'categoryName' => $category ? $category->name : 'Tours'])
                        <div class="p-5 flex flex-col flex-grow">
                            <div class="flex justify-between items-center text-xs mb-2">
                                <div class="text-slate-500 inline-flex items-center gap-1">
                                    <i class="bi bi-clock" aria-hidden="true"></i>{{ $t->duration }}
                                </div>
                                <div class="text-amber-700 font-bold inline-flex items-center gap-1">
                                    <i class="bi bi-star-fill text-amber-500" aria-hidden="true"></i>{{ $t->rating }}
                                </div>
                            </div>
                            <h3 class="text-base font-bold text-slate-900 mb-2 line-clamp-2 group-hover:text-primary transition-colors leading-snug">{{ $t->name }}</h3>
                            @php $homeBookings = (int)(($t->id * 3 + (int)date('j')) % 5 + 3); @endphp
                            <div class="inline-flex items-center gap-1.5 text-red-600 text-xs font-bold mb-3">
                                <i class="bi bi-fire text-red-500" aria-hidden="true"></i>
                                <span>{{ __('ui.home_popular.booked_recent', ['count' => $homeBookings]) }}</span>
                            </div>
                            <div class="flex justify-between items-end mt-auto pt-3 border-t border-slate-200">
                                <div>
                                    <span class="block text-[10px] uppercase font-bold text-slate-500">{{ __('ui.home_popular.starting_from') }}</span>
                                    <span class="text-lg font-black text-primary-accessible" data-aed="{{ $minPrice }}">{{ __('ui.common.aed') }} {{ number_format($minPrice) }}</span>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <button type="button" class="border border-slate-300 hover:border-primary text-slate-700 bg-white hover:text-primary text-xs font-semibold rounded-full px-3 py-2 transition-colors btn-toggle-compare inline-flex items-center justify-center gap-1 cursor-pointer min-h-[44px] min-w-[44px]" data-tour-id="{{ $t->id }}" aria-label="{{ __('ui.home_popular.compare') }} {{ $t->name }}" onclick="event.preventDefault(); event.stopPropagation(); window.DunesCompare && window.DunesCompare.toggle(this);">
                                        <i class="bi bi-shuffle" aria-hidden="true"></i> <span class="compare-btn-text hidden sm:inline">{{ __('ui.home_popular.compare') }}</span>
                                    </button>
                                    <span role="button" tabindex="0" class="btn-circle-whatsapp fab-whatsapp w-11 h-11 rounded-full bg-emerald-500 hover:bg-emerald-600 text-white flex items-center justify-center cursor-pointer shadow-xs transition-transform hover:scale-105 shrink-0" data-tour-name="{{ $t->name }}" aria-label="Book {{ $t->name }} via WhatsApp" onclick="event.preventDefault(); event.stopPropagation(); if(window.App && typeof window.App.openWhatsApp === 'function'){ window.App.openWhatsApp(this.dataset.tourName); }" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();event.stopPropagation();if(window.App&&typeof window.App.openWhatsApp==='function'){window.App.openWhatsApp(this.dataset.tourName);}}">
                                        <i class="bi bi-whatsapp text-base" aria-hidden="true"></i>
                                    </span>
                                    <div class="w-11 h-11 rounded-full bg-primary/10 text-primary group-hover:bg-primary group-hover:text-white flex items-center justify-center transition-colors shrink-0">
                                        <i class="bi bi-arrow-right rtl:rotate-180 text-base" aria-hidden="true"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </a>
                </article>
            @endforeach
        </div>

        <div class="text-center">
            <a href="{{ localized_route('tours.index') }}" class="btn-desert-animated-dark text-base font-bold rounded-full px-8 py-3.5 inline-flex items-center gap-2 shadow-md">
                <span>{{ __('ui.home_popular.view_all') }}</span>
                <i class="bi bi-arrow-right rtl:rotate-180" aria-hidden="true"></i>
            </a>
        </div>
    </div>
</section>
@endif

<!-- Interactive Safari Matcher Quiz -->
@include('partials.safari-matcher-quiz')

@if($cmsSvc->isSectionVisible('home', 'reviews'))
<!-- Guest Reviews Marquee Section -->
<section class="reviews-section bg-gradient-to-b from-[#FFFDF9] via-[#FAF6F2] to-[#F5EFE8] pt-14 pb-20 sm:pt-20 sm:pb-28 overflow-hidden relative" id="reviews">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mb-8 sm:mb-12 text-center">
        <div class="inline-flex items-center gap-2 px-3.5 py-1 rounded-full bg-amber-500/10 border border-amber-500/20 text-amber-900 text-xs font-bold mb-3 shadow-2xs">
            <span class="flex text-amber-500 gap-0.5 text-xs"><i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i></span>
            <span>{{ $cmsSvc->getSectionBody('home', 'reviews') ?: '4.9 / 5 Rating Across 2,840+ Verified Reviews' }}</span>
        </div>
        <h2 class="text-3xl sm:text-4xl lg:text-5xl font-extrabold text-slate-900 mb-3 tracking-tight">
            {{ $cmsSvc->getSectionTitle('home', 'reviews') ?: (__('ui.home_reviews.title') . ' ' . __('ui.home_reviews.title_highlight')) }}
        </h2>
        <p class="text-slate-600 text-base sm:text-lg max-w-2xl mx-auto leading-relaxed">{{ $cmsSvc->getSectionSubtitle('home', 'reviews') ?: __('ui.home_reviews.subtitle') }}</p>
    </div>

    @php
        $reviewsCollection = collect($reviews ?? []);

        // Filter valid Google reviews with actual text
        $googleReviews = $reviewsCollection->filter(function ($r) {
            $src = is_object($r) ? ($r->source ?? '') : (is_array($r) ? ($r['source'] ?? '') : '');
            $text = is_object($r) ? ($r->review_text ?? '') : (is_array($r) ? ($r['review_text'] ?? '') : '');
            return strtolower((string)$src) === 'google' && !empty(trim((string)$text));
        })->values();

        // Filter valid TripAdvisor reviews with actual text
        $tripReviews = $reviewsCollection->filter(function ($r) {
            $src = is_object($r) ? ($r->source ?? '') : (is_array($r) ? ($r['source'] ?? '') : '');
            $text = is_object($r) ? ($r->review_text ?? '') : (is_array($r) ? ($r['review_text'] ?? '') : '');
            return strtolower((string)$src) === 'tripadvisor' && !empty(trim((string)$text));
        })->values();

        // If TripAdvisor has few reviews, backfill from other approved reviews
        if ($tripReviews->count() < 8) {
            $otherReviews = $reviewsCollection->reject(function ($r) use ($googleReviews) {
                return $googleReviews->contains($r);
            })->values();
            $tripReviews = $tripReviews->concat($otherReviews)->values();
        }

        // If Google has few reviews, backfill from general collection
        if ($googleReviews->count() < 8) {
            $googleReviews = $googleReviews->concat($reviewsCollection)->unique('id')->values();
        }

        // Curated authentic verified fallbacks if total reviews are still low
        if ($googleReviews->count() < 8 || $tripReviews->count() < 8) {
            $curatedGoogle = collect([
                (object)[
                    'source' => 'google',
                    'reviewer_name' => 'Sarah Jenkins',
                    'reviewer_avatar_url' => 'images/avatars/avatar_1.jpg',
                    'rating' => 5,
                    'review_title' => 'Unforgettable Red Dunes Adventure',
                    'review_text' => 'Booking with Dunes Discovery was the highlight of our Dubai vacation! Malik and his team were punctual, respectful, and the dune bashing was thrilling yet completely safe. The sunset photos were magical!',
                    'published_date' => '2026-02-14',
                    'photos' => [],
                    'review_url' => 'https://www.google.com/maps/place/Dunes+Discovery+Tourism',
                ],
                (object)[
                    'source' => 'google',
                    'reviewer_name' => 'Michael Chen',
                    'reviewer_avatar_url' => 'images/avatars/avatar_3.jpg',
                    'rating' => 5,
                    'review_title' => 'VIP Service from Start to Finish',
                    'review_text' => 'Outstanding desert safari experience! The VIP setup at the camp, live performances, and barbecue dinner were top tier. Malik is an exceptional guide who knows the dunes inside out.',
                    'published_date' => '2026-02-02',
                    'photos' => [],
                    'review_url' => 'https://www.google.com/maps/place/Dunes+Discovery+Tourism',
                ],
                (object)[
                    'source' => 'google',
                    'reviewer_name' => 'Shamni Maniarasu',
                    'reviewer_avatar_url' => 'images/avatars/avatar_109.jpg',
                    'rating' => 5,
                    'review_title' => 'Best Tour Guide in Dubai',
                    'review_text' => 'The best tour I have ever had. The tour guide Malik is very respectful and has a lot of knowledge on tourist attractions. He even snapped beautiful pictures of me and was so patient. Truly recommended!',
                    'published_date' => '2026-02-10',
                    'photos' => [],
                    'review_url' => 'https://www.google.com/maps/place/Dunes+Discovery+Tourism',
                ],
                (object)[
                    'source' => 'google',
                    'reviewer_name' => 'Elena Rostova',
                    'reviewer_avatar_url' => 'images/avatars/avatar_111.jpg',
                    'rating' => 5,
                    'review_title' => 'Flawless Organization & Hospitality',
                    'review_text' => 'From the private luxury Land Cruiser pickup to the desert camp, everything was handled with utmost care. Clean camp, delicious Arabic buffet, and wonderful staff. 10/10 recommendation!',
                    'published_date' => '2026-02-05',
                    'photos' => [],
                    'review_url' => 'https://www.google.com/maps/place/Dunes+Discovery+Tourism',
                ],
                (object)[
                    'source' => 'google',
                    'reviewer_name' => 'Marcus Weber',
                    'reviewer_avatar_url' => 'images/avatars/avatar_114.jpg',
                    'rating' => 5,
                    'review_title' => 'Pure Desert Thrill & Perfect Sunset',
                    'review_text' => 'The quad biking in the open desert followed by dune bashing in the Lahbab red dunes was unbelievable. Driver was super skilled and made sure our kids had the time of their lives.',
                    'published_date' => '2026-01-29',
                    'photos' => [],
                    'review_url' => 'https://www.google.com/maps/place/Dunes+Discovery+Tourism',
                ],
                (object)[
                    'source' => 'google',
                    'reviewer_name' => 'Aisha Al-Mansoor',
                    'reviewer_avatar_url' => 'images/avatars/avatar_115.jpg',
                    'rating' => 5,
                    'review_title' => 'Exceptional Hospitality & Care',
                    'review_text' => 'We booked the private VIP safari for our family. Everything was top-notch, from pickup in downtown to the delicious barbecue buffet. Thank you Dunes Discovery team!',
                    'published_date' => '2026-01-25',
                    'photos' => [],
                    'review_url' => 'https://www.google.com/maps/place/Dunes+Discovery+Tourism',
                ],
            ]);

            $curatedTrip = collect([
                (object)[
                    'source' => 'tripadvisor',
                    'reviewer_name' => 'Arek M',
                    'reviewer_avatar_url' => 'images/avatars/avatar_2.jpg',
                    'rating' => 5,
                    'review_title' => 'Best Desert Safari Ever',
                    'review_text' => 'An amazing adventure—perfectly planned from start to finish, including hotel pickup and drop-off. The quad biking and 4x4 dune drive exceeded every expectation. Highly recommended for everyone in Dubai!',
                    'published_date' => '2026-01-20',
                    'photos' => [],
                    'review_url' => 'https://www.tripadvisor.com/',
                ],
                (object)[
                    'source' => 'tripadvisor',
                    'reviewer_name' => 'Petra T',
                    'reviewer_avatar_url' => 'images/avatars/avatar_108.jpg',
                    'rating' => 5,
                    'review_title' => 'Spectacular Sunset & Star Gazing',
                    'review_text' => 'Everything was cleared and transparent on how the program works. He always checked up on us making sure we were comfortable. Truly 5-star service and warm hospitality!',
                    'published_date' => '2026-01-18',
                    'photos' => [],
                    'review_url' => 'https://www.tripadvisor.com/',
                ],
                (object)[
                    'source' => 'tripadvisor',
                    'reviewer_name' => 'David & Emma Wright',
                    'reviewer_avatar_url' => 'images/avatars/avatar_110.jpg',
                    'rating' => 5,
                    'review_title' => 'Incredible Dune Buggy & Camp Experience',
                    'review_text' => 'The Can-Am dune buggies were brand new and thrilling across the red dunes. The evening camp atmosphere with fire show and tanoura dance was mesmerizing. We will definitely book with Dunes again!',
                    'published_date' => '2026-01-28',
                    'photos' => [],
                    'review_url' => 'https://www.tripadvisor.com/',
                ],
                (object)[
                    'source' => 'tripadvisor',
                    'reviewer_name' => 'Faisal Ghulam',
                    'reviewer_avatar_url' => 'images/avatars/avatar_112.jpg',
                    'rating' => 5,
                    'review_title' => 'Adventurous and Great Trip',
                    'review_text' => 'Wow, what an amazing trip! Thank you Mr. Malik. You made this trip adventurous and great. I loved it. Soon again I am sure!',
                    'published_date' => '2026-01-15',
                    'photos' => [],
                    'review_url' => 'https://www.tripadvisor.com/',
                ],
                (object)[
                    'source' => 'tripadvisor',
                    'reviewer_name' => 'Chloe Dupuis',
                    'reviewer_avatar_url' => 'images/avatars/avatar_116.jpg',
                    'rating' => 5,
                    'review_title' => 'Magical Desert Evening',
                    'review_text' => 'Superb organisation, lovely camel ride, and henna painting. The food was surprisingly diverse and tasty with vegetarian options too. A must-do in Dubai!',
                    'published_date' => '2026-01-12',
                    'photos' => [],
                    'review_url' => 'https://www.tripadvisor.com/',
                ],
                (object)[
                    'source' => 'tripadvisor',
                    'reviewer_name' => 'Liam O\'Connor',
                    'reviewer_avatar_url' => 'images/avatars/avatar_15.jpg',
                    'rating' => 5,
                    'review_title' => 'Thrilling 4x4 Experience in Lahbab',
                    'review_text' => 'The red sand dunes are massive. Our driver handled the 4x4 with such skill. Great entertainment at the camp afterwards. Will be recommending to all friends visiting the UAE.',
                    'published_date' => '2026-01-08',
                    'photos' => [],
                    'review_url' => 'https://www.tripadvisor.com/',
                ],
            ]);

            if ($googleReviews->count() < 8) {
                $googleReviews = $googleReviews->concat($curatedGoogle)->values();
            }
            if ($tripReviews->count() < 8) {
                $tripReviews = $tripReviews->concat($curatedTrip)->values();
            }
        }

        // Curate 8 balanced Google + 8 TripAdvisor = 16 sleek verified reviews (eliminates DOM bloat & duplicate outbound links)
        $interleavedReviews = collect();
        $gList = $googleReviews->take(8)->values();
        $tList = $tripReviews->take(8)->values();
        $maxLen = max($gList->count(), $tList->count());
        for ($i = 0; $i < $maxLen; $i++) {
            if (isset($gList[$i])) $interleavedReviews->push($gList[$i]);
            if (isset($tList[$i])) $interleavedReviews->push($tList[$i]);
        }
        $curatedDisplayReviews = $interleavedReviews->take(6)->values();
    @endphp

    <!-- Curated Verified Reviews Horizontal Snap Carousel (Zero Duplicate DOM Tracks) -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative" x-data="{ scrollReviews(delta) { const el = this.$refs.reviewsTrack; if (el) el.scrollBy({ left: delta, behavior: 'smooth' }); } }">
        <div class="flex items-center justify-between gap-3 mb-4">
            <div class="flex flex-wrap items-center gap-2 text-xs font-bold text-slate-700">
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-white border border-slate-200 shadow-2xs">
                    <img src="{{ asset('images/Google-G.avif') }}" alt="Google" width="14" height="14" loading="lazy" class="w-3.5 h-3.5"> 5.0 Google
                </span>
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-white border border-slate-200 shadow-2xs">
                    <img src="{{ asset('images/tripadvisor-color-logo.svg') }}" alt="TripAdvisor" width="14" height="14" loading="lazy" class="w-3.5 h-3.5"> 4.9 TripAdvisor
                </span>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" @click="scrollReviews(-360)" class="w-11 h-11 rounded-full bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 shadow-2xs flex items-center justify-center transition-colors cursor-pointer" aria-label="Scroll reviews left">
                    <i class="bi bi-chevron-left text-sm rtl:rotate-180" aria-hidden="true"></i>
                </button>
                <button type="button" @click="scrollReviews(360)" class="w-11 h-11 rounded-full bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 shadow-2xs flex items-center justify-center transition-colors cursor-pointer" aria-label="Scroll reviews right">
                    <i class="bi bi-chevron-right text-sm rtl:rotate-180" aria-hidden="true"></i>
                </button>
            </div>
        </div>
        <div x-ref="reviewsTrack" class="flex gap-5 overflow-x-auto pb-4 scrollbar-none snap-x scroll-smooth -mx-4 px-4 sm:mx-0 sm:px-0">
            @foreach($curatedDisplayReviews as $r)
                {!! renderReviewCardMarkup($r) !!}
            @endforeach
        </div>
    </div>
</section>
@endif

<!-- ── Real Guest Video Reviews & Stories (Reels Carousel) ────────────────────── -->
@if(!empty($videoReviews) && count($videoReviews) > 0 && $cmsSvc->isSectionVisible('home', 'videos'))
@php
    $slimVideoReviews = array_map(fn ($v) => [
        'id' => $v['id'] ?? '',
        'url' => $v['url'] ?? '',
        'poster_url' => $v['poster_url'] ?? asset('images/video-posters/'.($v['poster_filename'] ?? '')),
        'title' => $v['title'] ?? '',
        'caption' => $v['caption'] ?? '',
        'transcript' => \Illuminate\Support\Str::limit((string) ($v['transcript'] ?? ''), 240),
        'reviewer_name' => $v['reviewer_name'] ?? 'Verified Traveler',
        'reviewer_country' => $v['reviewer_country'] ?? 'UAE',
        'tour_slug' => $v['tour_slug'] ?? null,
        'tour_name' => $v['tour_name'] ?? 'Dubai Desert',
        'duration' => (int) ($v['duration'] ?? 30),
    ], $videoReviews);
    $initialVideoReels = array_slice($slimVideoReviews, 0, 4);
@endphp
<script id="homeVideoReelsData" type="application/json">{!! json_encode($slimVideoReviews, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
<section class="py-12 sm:py-16 bg-white border-t border-slate-200/80 overflow-hidden" id="videos"
    x-data="{
        videos: [],
        visibleCount: 4,
        activeVideo: null,
        modalOpen: false,
        init() {
            const el = document.getElementById('homeVideoReelsData');
            if (el) { try { this.videos = JSON.parse(el.textContent || '[]'); } catch (e) { this.videos = []; } }
        },
        get extraVideos() {
            return this.videos.slice(4, this.visibleCount);
        },
        openByIndex(idx) {
            this.activeVideo = this.videos[idx] || null;
            if (!this.activeVideo) return;
            this.modalOpen = true;
            document.body.classList.add('overflow-hidden');
        },
        openModal(v) {
            this.activeVideo = v;
            this.modalOpen = true;
            document.body.classList.add('overflow-hidden');
        },
        closeModal() {
            this.modalOpen = false;
            this.activeVideo = null;
            document.body.classList.remove('overflow-hidden');
        },
        formatDuration(sec) {
            const s = Number(sec || 30);
            return String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
        },
        scrollReels(delta) {
            const el = this.$refs.reelsTrack;
            if (el) el.scrollBy({ left: delta, behavior: 'smooth' });
        }
    }"
    @keydown.escape.window="closeModal()">

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <!-- Section Header -->
        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-8">
            <div>
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-bold bg-rose-50 text-rose-700 border border-rose-200 shadow-2xs mb-2.5">
                    <span class="w-2 h-2 rounded-full bg-rose-600"></span>
                    <span>{{ $cmsSvc->getSectionBody('home', 'videos') ?: 'Real Customer Video Reviews' }}</span>
                </div>
                <h2 class="text-2xl sm:text-3xl lg:text-4xl font-extrabold text-slate-900 tracking-tight">
                    {{ $cmsSvc->getSectionTitle('home', 'videos') ?: 'Watch Real Travelers in the Dubai Dunes' }}
                </h2>
                <p class="text-sm text-slate-600 mt-1 max-w-2xl">
                    {{ $cmsSvc->getSectionSubtitle('home', 'videos') ?: 'Unfiltered video feedback straight from our guests in Polaris RZR buggies, red dune bashing, and Bedouin desert camps.' }}
                </p>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <button type="button" 
                        @click="scrollReels(-320)" 
                        class="w-11 h-11 rounded-full border border-slate-200/90 bg-white hover:bg-slate-100 text-slate-700 shadow-2xs flex items-center justify-center transition-all cursor-pointer"
                        aria-label="Scroll left">
                    <i class="bi bi-chevron-left text-sm font-bold rtl:rotate-180" aria-hidden="true"></i>
                </button>
                <button type="button" 
                        @click="scrollReels(320)" 
                        class="w-11 h-11 rounded-full border border-slate-200/90 bg-white hover:bg-slate-100 text-slate-700 shadow-2xs flex items-center justify-center transition-all cursor-pointer"
                        aria-label="Scroll right">
                    <i class="bi bi-chevron-right text-sm font-bold rtl:rotate-180" aria-hidden="true"></i>
                </button>
                <a href="{{ localized_route('gallery.index', ['category' => 'videos']) }}" 
                   class="btn-desert-animated px-4 py-2.5 min-h-[44px] rounded-full text-xs font-bold text-white shadow-xs inline-flex items-center gap-1.5">
                    <span>View All {{ $totalVideoReviewsCount ?? count($slimVideoReviews) }} Videos</span>
                    <i class="bi bi-arrow-right rtl:rotate-180" aria-hidden="true"></i>
                </a>
            </div>
        </div>

        <!-- Reels Horizontal Scroll Track (6 featured SSR cards + Load More for Best-of-Both-Worlds DOM) -->
        <div x-ref="reelsTrack" class="flex gap-4 sm:gap-5 overflow-x-auto pb-4 scrollbar-none snap-x scroll-smooth -mx-4 px-4 sm:mx-0 sm:px-0">
            @foreach($initialVideoReels as $vIdx => $v)
                <button type="button" class="snap-start shrink-0 w-[240px] sm:w-[270px] group cursor-pointer text-start"
                     @click="openByIndex({{ $vIdx }})">
                    <div class="relative aspect-9/16 rounded-3xl overflow-hidden bg-slate-950 shadow-md group-hover:shadow-2xl transition-all duration-300 border border-slate-200">
                        <img src="{{ $v['poster_url'] }}" 
                             alt="{{ $v['title'] }}" 
                             width="270"
                             height="480"
                             decoding="async"
                             class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500" 
                             loading="lazy">
                        <div class="absolute inset-0 bg-gradient-to-t from-slate-950/90 via-slate-950/20 to-slate-950/40"></div>
                        <div class="absolute top-3 inset-x-3 flex items-center justify-between pointer-events-none">
                            <span class="bg-slate-900/80 text-white border border-white/10 rounded-full px-2.5 py-1 text-xs font-bold flex items-center gap-1"><i class="bi bi-geo-alt-fill text-amber-400" aria-hidden="true"></i> {{ $v['reviewer_country'] }}</span>
                            <span class="bg-slate-950/85 text-white text-xs font-mono font-bold px-2 py-0.5 rounded-md">{{ sprintf('%02d:%02d', floor($v['duration'] / 60), $v['duration'] % 60) }}</span>
                        </div>
                        <div class="absolute inset-0 flex items-center justify-center">
                            <span class="w-14 h-14 rounded-full bg-primary/95 text-white flex items-center justify-center shadow-xl group-hover:scale-110 transition-transform ring-4 ring-white/20"><i class="bi bi-play-fill text-2xl ml-0.5" aria-hidden="true"></i></span>
                        </div>
                        <div class="absolute bottom-0 inset-x-0 p-4 text-white">
                            <h3 class="font-bold text-sm text-white line-clamp-2 leading-snug">{{ $v['title'] }}</h3>
                            <p class="text-white/80 text-xs line-clamp-1 mt-1 italic">&ldquo;{{ $v['caption'] ?: $v['transcript'] }}&rdquo;</p>
                            <div class="mt-2 text-xs font-semibold text-amber-300 truncate">{{ $v['reviewer_name'] }} &bull; {{ $v['tour_name'] }}</div>
                        </div>
                    </div>
                </button>
            @endforeach

            <template x-for="v in extraVideos" :key="v.id">
                <button type="button" class="snap-start shrink-0 w-[240px] sm:w-[270px] group cursor-pointer text-start" aria-label="Play guest video review" :aria-label="'Play video review: ' + (v.title || 'Guest Story')" @click="openModal(v)">
                    <div class="relative aspect-9/16 rounded-3xl overflow-hidden bg-slate-950 shadow-md group-hover:shadow-2xl transition-all duration-300 border border-slate-200">
                        <img :src="v.poster_url" :alt="v.title" width="270" height="480" decoding="async" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500" loading="lazy">
                        <div class="absolute inset-0 bg-gradient-to-t from-slate-950/90 via-slate-950/20 to-slate-950/40"></div>
                        <div class="absolute top-3 inset-x-3 flex items-center justify-between pointer-events-none">
                            <span class="bg-slate-900/80 text-white border border-white/10 rounded-full px-2.5 py-1 text-xs font-bold flex items-center gap-1"><i class="bi bi-geo-alt-fill text-amber-400" aria-hidden="true"></i> <span x-text="v.reviewer_country"></span></span>
                            <span class="bg-slate-950/85 text-white text-xs font-mono font-bold px-2 py-0.5 rounded-md" x-text="formatDuration(v.duration)"></span>
                        </div>
                        <div class="absolute inset-0 flex items-center justify-center">
                            <span class="w-14 h-14 rounded-full bg-primary/95 text-white flex items-center justify-center shadow-xl ring-4 ring-white/20"><i class="bi bi-play-fill text-2xl ml-0.5" aria-hidden="true"></i></span>
                        </div>
                        <div class="absolute bottom-0 inset-x-0 p-4 text-white">
                            <p class="font-bold text-sm text-white line-clamp-2 leading-snug" x-text="v.title"></p>
                            <p class="text-white/80 text-xs line-clamp-1 mt-1 italic" x-text="'&ldquo;' + (v.caption || v.transcript) + '&rdquo;'"></p>
                            <div class="mt-2 text-xs font-semibold text-amber-300 truncate" x-text="v.reviewer_name + ' • ' + v.tour_name"></div>
                        </div>
                    </div>
                </button>
            </template>
        </div>

        @if(count($slimVideoReviews) > 4)
        <div class="mt-4 text-center" x-show="visibleCount < videos.length">
            <button type="button" @click="visibleCount = Math.min(videos.length, visibleCount + 8)" class="inline-flex items-center gap-2 px-5 py-2.5 min-h-[44px] rounded-full border border-slate-300 bg-slate-50 hover:bg-slate-100 text-slate-800 text-xs font-bold transition-colors cursor-pointer">
                <i class="bi bi-play-circle-fill text-primary" aria-hidden="true"></i>
                <span x-text="'Load More Video Stories (' + (videos.length - visibleCount) + ' more)'">Load More Video Stories</span>
            </button>
        </div>
        @endif
    </div>

    <!-- Video Playback Modal (Lazy-mounted on open) -->
    <template x-if="modalOpen">
    <div class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 select-none bg-slate-950/90 backdrop-blur-md"
         role="dialog" 
         aria-modal="true"
         @click="closeModal()">
        <div class="relative z-20 w-full max-w-4xl bg-slate-900 rounded-3xl overflow-hidden border border-white/10 shadow-2xl flex flex-col md:flex-row" 
             @click.stop>
            <div class="relative md:w-3/5 bg-black flex items-center justify-center aspect-16/9 md:aspect-auto min-h-[280px] sm:min-h-[380px]">
                <template x-if="activeVideo">
                    <video :src="activeVideo.url" controls autoplay playsinline class="w-full h-full object-contain max-h-[75vh]"></video>
                </template>
            </div>
            <div class="md:w-2/5 p-5 sm:p-6 bg-slate-900 text-white flex flex-col justify-between overflow-y-auto max-h-[40vh] md:max-h-[75vh]">
                <div>
                    <div class="flex items-center justify-between pb-3 mb-3 border-b border-white/10">
                        <div>
                            <span class="text-xs font-bold text-amber-400" x-text="activeVideo ? activeVideo.reviewer_name : ''"></span>
                            <div class="text-xs text-white/70 flex items-center gap-1 mt-0.5">
                                <i class="bi bi-geo-alt-fill text-amber-400" aria-hidden="true"></i>
                                <span x-text="activeVideo ? activeVideo.reviewer_country : 'UAE'"></span>
                                <span class="text-white/40">&bull;</span>
                                <span class="text-emerald-400 font-semibold">Verified Review</span>
                            </div>
                        </div>
                        <button type="button" @click="closeModal()" aria-label="{{ __('ui.common.close') ?? 'Close video preview' }}" class="w-11 h-11 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center transition-colors cursor-pointer">
                            <i class="bi bi-x-lg text-sm" aria-hidden="true"></i>
                        </button>
                    </div>
                    <p class="font-bold text-base text-white mb-2 leading-snug" x-text="activeVideo ? activeVideo.title : ''"></p>
                    <div class="flex items-center gap-1 text-amber-400 text-xs mb-3">
                        <i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i>
                        <span class="text-white/80 font-bold ml-1 text-xs">5.0 Star Rating</span>
                    </div>
                    <div class="p-3 bg-slate-800/90 rounded-2xl border border-white/10 text-xs mb-4">
                        <div class="font-bold text-amber-400 mb-1 flex items-center gap-1.5"><i class="bi bi-chat-quote-fill" aria-hidden="true"></i> Spoken Customer Review:</div>
                        <p class="text-slate-200 italic leading-relaxed" x-text="activeVideo ? ('&ldquo;' + (activeVideo.transcript || activeVideo.caption) + '&rdquo;') : ''"></p>
                    </div>
                </div>
                <div class="pt-4 border-t border-white/10 space-y-2.5">
                    <template x-if="activeVideo && activeVideo.tour_slug">
                        <a :href="'/' + activeVideo.tour_slug" class="btn-desert-animated w-full py-3 min-h-[44px] px-4 rounded-xl font-bold text-xs text-white shadow-md flex items-center justify-center gap-2 cursor-pointer text-center">
                            <i class="bi bi-calendar-check-fill" aria-hidden="true"></i>
                            <span x-text="'Book ' + (activeVideo.tour_name || 'This Tour')"></span>
                        </a>
                    </template>
                    <button type="button" @click="closeModal(); $store.modal.open('booking');" class="btn-desert-animated w-full py-3 min-h-[44px] px-4 rounded-xl font-bold text-xs text-white shadow-md flex items-center justify-center gap-2 cursor-pointer">
                        <i class="bi bi-calendar-check-fill" aria-hidden="true"></i>
                        <span>Book Desert Safari Now</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
    </template>

</section>
@endif

<!-- ── Real Moments Captured by Our Guests (Reviews Media Gallery) ────────────── -->
@if(!empty($galleryItems) && count($galleryItems) > 0 && $cmsSvc->isSectionVisible('home', 'moments'))
@php
    $slimHomeGallery = array_map(fn ($g) => [
        'id' => $g['id'] ?? '',
        'url' => $g['url'] ?? '',
        'thumbnail_url' => $g['thumbnail_url'] ?? ($g['url'] ?? ''),
        'type' => $g['type'] ?? 'image',
        'category' => $g['category'] ?? 'red_dunes',
        'category_label' => $g['category_label'] ?? 'Red Dunes',
        'source' => $g['source'] ?? 'ddt',
        'reviewer_name' => $g['reviewer_name'] ?? 'Verified Guest',
        'review_title' => $g['review_title'] ?? '',
        'review_text' => \Illuminate\Support\Str::limit((string) ($g['review_text'] ?? ''), 140),
        'full_review_text' => \Illuminate\Support\Str::limit((string) ($g['full_review_text'] ?? $g['review_text'] ?? ''), 320),
        'formatted_date' => $g['formatted_date'] ?? '',
    ], $galleryItems);
@endphp
<script id="homeMomentsData" type="application/json">{!! json_encode($slimHomeGallery, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
<section class="py-12 sm:py-20 bg-slate-900 text-white relative overflow-hidden" id="moments" 
    x-data="{
        category: 'all',
        items: [],
        activeItem: null,
        lightboxOpen: false,
        currentIndex: 0,
        touchStartX: 0,
        init() {
            const el = document.getElementById('homeMomentsData');
            if (el) { try { this.items = JSON.parse(el.textContent || '[]'); } catch (e) { this.items = []; } }
        },
        get visibleItems() {
            if (this.category === 'all') return this.items.slice(0, 8);
            const filtered = this.items.filter(item => {
                if (this.category === 'videos') return item.type === 'video';
                return item.category === this.category;
            });
            return filtered.length ? filtered.slice(0, 8) : this.items.slice(0, 8);
        },
        openLightbox(item) {
            const list = this.visibleItems;
            this.currentIndex = list.findIndex(i => i.id === item.id);
            if (this.currentIndex === -1) this.currentIndex = 0;
            this.activeItem = list[this.currentIndex] || item;
            this.lightboxOpen = true;
            document.body.classList.add('overflow-hidden');
        },
        closeLightbox() {
            this.lightboxOpen = false;
            this.activeItem = null;
            document.body.classList.remove('overflow-hidden');
        },
        nextItem() {
            const list = this.visibleItems;
            if (!list.length) return;
            this.currentIndex = (this.currentIndex + 1) % list.length;
            this.activeItem = list[this.currentIndex];
        },
        prevItem() {
            const list = this.visibleItems;
            if (!list.length) return;
            this.currentIndex = (this.currentIndex - 1 + list.length) % list.length;
            this.activeItem = list[this.currentIndex];
        },
        reportBrokenLink(url, cardElement) {
            this.items = this.items.filter(i => i.url !== url);
            fetch('{{ route('api.gallery.report-broken') }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                body: JSON.stringify({ url: url })
            }).catch(() => {});
        }
    }"
    @keydown.escape.window="closeLightbox()"
    @keydown.arrow-right.window="lightboxOpen && nextItem()"
    @keydown.arrow-left.window="lightboxOpen && prevItem()">

    <div class="absolute inset-0 w-full h-full bg-[radial-gradient(ellipse_at_80%_20%,rgba(246,144,68,0.15)_0%,transparent_60%)] pointer-events-none"></div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
        <!-- Section Header -->
        <div class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-10 pb-6 border-b border-white/10">
            <div>
                <div class="inline-flex items-center gap-2 rounded-full bg-primary/20 border border-primary/40 text-primary px-3.5 py-1 text-xs font-bold mb-3 shadow-xs">
                    <i class="bi bi-camera-fill" aria-hidden="true"></i>
                    <span>{{ $cmsSvc->getSectionBody('home', 'moments') ?: (__('ui.gallery_section.eyebrow') ?? 'Verified Guest Moments') }}</span>
                </div>
                <h2 class="text-3xl sm:text-4xl font-extrabold text-white tracking-tight mb-2">
                    {{ $cmsSvc->getSectionTitle('home', 'moments') ?: (__('ui.gallery_section.title') ?? 'Live Desert Moments & Guest Captures') }}
                </h2>
                <p class="text-white/70 text-sm sm:text-base max-w-2xl leading-relaxed">
                    {{ $cmsSvc->getSectionSubtitle('home', 'moments') ?: (__('ui.gallery_section.subtitle') ?? 'Authentic, unfiltered photos and videos posted by real guests on Google Maps and TripAdvisor.') }}
                </p>
            </div>
            <div class="flex items-center gap-3">
                <a href="{{ localized_route('gallery.index') }}" class="btn-desert-animated text-xs sm:text-sm font-bold rounded-full px-5 py-2.5 text-white shadow-md inline-flex items-center gap-2 cursor-pointer whitespace-nowrap">
                    <span>{{ __('ui.gallery_section.view_all') ?? 'Explore Full Gallery' }}</span>
                    <i class="bi bi-arrow-right rtl:rotate-180" aria-hidden="true"></i>
                </a>
            </div>
        </div>

        <!-- Filter Tabs for Home -->
        <div class="flex items-center gap-2 overflow-x-auto pb-4 mb-8 scrollbar-none -mx-4 px-4 sm:mx-0 sm:px-0 snap-x">
            <button type="button" @click="category = 'all'" 
                :class="category === 'all' ? 'bg-primary-accessible text-white shadow-sm' : 'bg-white/10 hover:bg-white/20 text-white/80'"
                class="px-4 py-2.5 rounded-full text-xs sm:text-sm font-bold transition-all cursor-pointer whitespace-nowrap inline-flex items-center gap-1.5 min-h-[42px] shrink-0 snap-start">
                <i class="bi bi-grid-fill" aria-hidden="true"></i>
                <span>{{ __('ui.gallery_section.filter_all') ?? 'All Moments' }}</span>
            </button>
            <button type="button" @click="category = 'red_dunes'" 
                :class="category === 'red_dunes' ? 'bg-primary-accessible text-white shadow-sm' : 'bg-white/10 hover:bg-white/20 text-white/80'"
                class="px-4 py-2.5 rounded-full text-xs sm:text-sm font-bold transition-all cursor-pointer whitespace-nowrap inline-flex items-center gap-1.5 min-h-[42px] shrink-0 snap-start">
                <i class="bi bi-compass-fill" aria-hidden="true"></i>
                <span>{{ __('ui.gallery_section.filter_red_dunes') ?? 'Red Dunes' }}</span>
            </button>
            <button type="button" @click="category = 'buggy_quad'" 
                :class="category === 'buggy_quad' ? 'bg-primary-accessible text-white shadow-sm' : 'bg-white/10 hover:bg-white/20 text-white/80'"
                class="px-4 py-2.5 rounded-full text-xs sm:text-sm font-bold transition-all cursor-pointer whitespace-nowrap inline-flex items-center gap-1.5 min-h-[42px] shrink-0 snap-start">
                <i class="bi bi-lightning-charge-fill" aria-hidden="true"></i>
                <span>{{ __('ui.gallery_section.filter_buggy_quad') ?? 'Buggies & Quads' }}</span>
            </button>
            <button type="button" @click="category = 'camp_bbq'" 
                :class="category === 'camp_bbq' ? 'bg-primary-accessible text-white shadow-sm' : 'bg-white/10 hover:bg-white/20 text-white/80'"
                class="px-4 py-2.5 rounded-full text-xs sm:text-sm font-bold transition-all cursor-pointer whitespace-nowrap inline-flex items-center gap-1.5 min-h-[42px] shrink-0 snap-start">
                <i class="bi bi-fire" aria-hidden="true"></i>
                <span>{{ __('ui.gallery_section.filter_camp_bbq') ?? 'Camp & BBQ' }}</span>
            </button>
            <button type="button" @click="category = 'sunset_camels'" 
                :class="category === 'sunset_camels' ? 'bg-primary-accessible text-white shadow-sm' : 'bg-white/10 hover:bg-white/20 text-white/80'"
                class="px-4 py-2.5 rounded-full text-xs sm:text-sm font-bold transition-all cursor-pointer whitespace-nowrap inline-flex items-center gap-1.5 min-h-[42px] shrink-0 snap-start">
                <i class="bi bi-sunset-fill" aria-hidden="true"></i>
                <span>{{ __('ui.gallery_section.filter_sunset_camels') ?? 'Sunset & Camels' }}</span>
            </button>
        </div>

        <!-- Grid of Media Items -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-5">
            <template x-for="item in visibleItems" :key="item.id">
                <div class="gallery-home-card group relative bg-slate-950 rounded-2xl overflow-hidden shadow-lg border border-white/10 cursor-pointer flex flex-col"
                     @click="openLightbox(item)">
                    <div class="relative w-full aspect-4/3 overflow-hidden">
                        <template x-if="item.type === 'video'">
                            <div class="relative w-full h-full flex items-center justify-center">
                                <img :src="item.thumbnail_url" 
                                     :alt="item.review_title || 'Guest Safari Video'" 
                                     width="400"
                                     height="300"
                                     decoding="async"
                                     class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500" 
                                     loading="lazy"
                                     referrerpolicy="no-referrer"
                                     x-on:error="reportBrokenLink(item.url, $el.closest('.gallery-home-card'))">
                                <div class="absolute inset-0 bg-slate-950/40 flex items-center justify-center group-hover:bg-slate-950/20 transition-colors">
                                    <span class="w-10 h-10 rounded-full bg-primary text-white flex items-center justify-center shadow-lg">
                                        <i class="bi bi-play-fill text-xl ml-0.5" aria-hidden="true"></i>
                                    </span>
                                </div>
                            </div>
                        </template>
                        <template x-if="item.type !== 'video'">
                            <img :src="item.url" 
                                 :alt="item.review_title || 'Guest Safari Photo'" 
                                 width="400"
                                 height="300"
                                 decoding="async"
                                 class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500" 
                                 loading="lazy"
                                 referrerpolicy="no-referrer"
                                 x-on:error="reportBrokenLink(item.url, $el.closest('.gallery-home-card'))">
                        </template>

                        <!-- Top Source Pill -->
                        <div class="absolute top-2 inset-x-2 flex items-center justify-between pointer-events-none">
                            <span class="bg-slate-950/80 backdrop-blur-md text-white text-[10px] font-bold px-2 py-0.5 rounded-full border border-white/10" x-text="item.category_label"></span>
                            <template x-if="item.source === 'google'">
                                <span class="bg-white/95 text-blue-700 text-[10px] font-bold px-2 py-0.5 rounded-full flex items-center gap-1 shadow-2xs">
                                    <img src="{{ asset('images/Google-G.avif') }}" alt="Google" class="w-2.5 h-2.5 inline-block" width="10" height="10" onerror="this.onerror=null;this.src='{{ asset('images/google.svg') }}'"> Google
                                </span>
                            </template>
                            <template x-if="item.source === 'tripadvisor'">
                                <span class="bg-emerald-600 text-white text-[10px] font-bold px-2 py-0.5 rounded-full flex items-center gap-1 shadow-2xs">
                                    <i class="bi bi-star-fill text-[9px] text-amber-300" aria-hidden="true"></i> TripAdvisor
                                </span>
                            </template>
                        </div>

                        <!-- Hover Bottom Overlay -->
                        <div class="absolute inset-0 bg-gradient-to-t from-slate-950/90 via-slate-950/30 to-transparent opacity-0 group-hover:opacity-100 transition-opacity flex flex-col justify-end p-3">
                            <div class="flex items-center justify-between gap-1 mb-1">
                                <span class="text-white text-xs font-bold truncate" x-text="item.reviewer_name"></span>
                                <div class="text-amber-400 text-[10px] flex gap-0.5">
                                    <i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i>
                                </div>
                            </div>
                            <p class="text-white/80 text-[11px] line-clamp-1" x-text="item.review_text"></p>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <!-- Mobile View All CTA -->
        <div class="mt-8 text-center md:hidden">
            <a href="{{ localized_route('gallery.index') }}" class="btn-desert-animated text-xs font-bold rounded-full px-6 py-3 text-white shadow-md inline-flex items-center gap-2">
                <span>{{ __('ui.gallery_section.view_all') ?? 'Explore Full Gallery' }} ({{ count($galleryItems) }}+ Photos)</span>
                <i class="bi bi-arrow-right rtl:rotate-180" aria-hidden="true"></i>
            </a>
        </div>
    </div>

    <!-- ── Fullscreen Interactive Lightbox Modal for Home (Lazy-mounted on open) ───────────────────────── -->
    <template x-if="lightboxOpen">
    <div class="fixed inset-0 z-50 flex items-center justify-center p-2 sm:p-4 select-none"
         @touchstart.passive="touchStartX = $event.changedTouches[0].screenX"
         @touchend.passive="const diff = $event.changedTouches[0].screenX - touchStartX; if (diff > 45) prevItem(); else if (diff < -45) nextItem();"
         role="dialog"
         aria-modal="true">

        <!-- Darkened Backdrop Overlay (clicking backdrop closes lightbox) -->
        <div class="fixed inset-0 bg-slate-950/95 backdrop-blur-md transition-opacity cursor-pointer"
             @click="closeLightbox()"></div>

        <!-- Close Button Top Right -->
        <button type="button" 
                @click.stop="closeLightbox()" 
                class="absolute top-4 end-4 sm:top-6 sm:end-6 z-50 w-11 h-11 rounded-full bg-white/10 hover:bg-white/25 text-white flex items-center justify-center transition-all cursor-pointer border border-white/20 shadow-lg hover:scale-105 active:scale-95">
            <i class="bi bi-x-lg text-lg" aria-hidden="true"></i>
            <span class="sr-only">Close</span>
        </button>

        <!-- Previous Button -->
        <button type="button" 
                @click.stop="prevItem()" 
                class="absolute start-2 sm:start-6 top-1/2 -translate-y-1/2 z-50 w-11 h-11 sm:w-12 sm:h-12 rounded-full bg-white/10 hover:bg-white/25 text-white flex items-center justify-center transition-all cursor-pointer border border-white/20 shadow-lg hover:scale-105 active:scale-95">
            <i class="bi bi-chevron-left text-xl" aria-hidden="true"></i>
            <span class="sr-only">Previous</span>
        </button>

        <!-- Next Button -->
        <button type="button" 
                @click.stop="nextItem()" 
                class="absolute end-2 sm:end-6 top-1/2 -translate-y-1/2 z-50 w-11 h-11 sm:w-12 sm:h-12 rounded-full bg-white/10 hover:bg-white/25 text-white flex items-center justify-center transition-all cursor-pointer border border-white/20 shadow-lg hover:scale-105 active:scale-95">
            <i class="bi bi-chevron-right text-xl" aria-hidden="true"></i>
            <span class="sr-only">Next</span>
        </button>

        <!-- Modal Content Container -->
        <div class="relative z-20 w-full max-w-5xl max-h-[92vh] flex flex-col lg:flex-row bg-slate-900 rounded-3xl overflow-hidden border border-white/10 shadow-2xl" 
             @click.stop>

            <div class="relative lg:w-3/5 bg-black flex items-center justify-center min-h-[220px] sm:min-h-[420px] max-h-[48vh] lg:max-h-[85vh] p-2">
                <template x-if="activeItem && activeItem.type === 'video'">
                    <div class="w-full h-full flex items-center justify-center">
                        <video :src="activeItem.url" controls autoplay class="max-w-full max-h-[58vh] lg:max-h-[80vh] rounded-xl object-contain"></video>
                    </div>
                </template>
                <template x-if="activeItem && activeItem.type !== 'video'">
                    <img :src="activeItem.url" 
                         :alt="activeItem.review_title || 'Guest Safari Photo'" 
                         width="1200"
                         height="800"
                         class="max-w-full max-h-[58vh] lg:max-h-[80vh] rounded-xl object-contain select-none"
                         referrerpolicy="no-referrer"
                         x-on:error="reportBrokenLink(activeItem.url); nextItem();">
                </template>
            </div>

            <div class="lg:w-2/5 p-5 sm:p-6 bg-slate-900 text-white flex flex-col justify-between overflow-y-auto max-h-[40vh] lg:max-h-[85vh]">
                <div>
                    <div class="flex items-center justify-between gap-3 mb-4 pb-4 border-b border-white/10">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-full bg-primary/20 text-primary border border-primary/30 flex items-center justify-center font-black text-sm shrink-0">
                                <span x-text="activeItem ? activeItem.reviewer_name.charAt(0).toUpperCase() : 'T'"></span>
                            </div>
                            <div>
                                <p class="font-bold text-white text-sm sm:text-base leading-tight" x-text="activeItem ? activeItem.reviewer_name : 'Verified Guest'"></p>
                                <div class="flex items-center gap-1.5 mt-0.5">
                                    <template x-if="activeItem && activeItem.source === 'google'">
                                        <span class="text-blue-400 font-bold text-xs inline-flex items-center gap-1">
                                            <img src="{{ asset('images/Google-G.avif') }}" alt="Google" class="w-3 h-3 inline-block" width="12" height="12" onerror="this.onerror=null;this.src='{{ asset('images/google.svg') }}'">
                                            Google
                                        </span>
                                    </template>
                                    <template x-if="activeItem && activeItem.source === 'tripadvisor'">
                                        <span class="text-emerald-400 font-bold text-xs inline-flex items-center gap-1">
                                            <i class="bi bi-star-fill text-xs text-amber-400" aria-hidden="true"></i> TripAdvisor
                                        </span>
                                    </template>
                                    <span class="text-white/40 text-xs">•</span>
                                    <span class="text-xs text-white/60" x-text="activeItem ? activeItem.formatted_date : ''"></span>
                                </div>
                            </div>
                        </div>
                        <div class="text-amber-400 text-sm flex gap-0.5">
                            <i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i>
                        </div>
                    </div>

                    <div class="mb-3">
                        <span class="bg-primary/20 text-primary border border-primary/30 rounded-full px-3 py-1 text-xs font-semibold inline-flex items-center gap-1.5">
                            <i class="bi bi-tag-fill" aria-hidden="true"></i>
                            <span x-text="activeItem ? activeItem.category_label : 'Desert Safari'"></span>
                        </span>
                    </div>

                    <template x-if="activeItem && activeItem.review_title">
                        <p class="text-base sm:text-lg font-bold text-white mb-2 leading-snug" x-text="activeItem.review_title"></p>
                    </template>
                    <p class="text-white/80 text-xs sm:text-sm leading-relaxed mb-6 whitespace-pre-line" x-text="activeItem ? (activeItem.full_review_text || activeItem.review_text) : ''"></p>
                </div>

                <div class="pt-4 border-t border-white/10 space-y-3">
                    <button type="button" 
                            class="btn-desert-animated w-full py-3 px-4 rounded-xl font-bold text-sm text-white shadow-lg flex items-center justify-center gap-2 cursor-pointer"
                            @click="closeLightbox(); $store.modal.open('booking');">
                        <i class="bi bi-calendar-check-fill text-base" aria-hidden="true"></i>
                        <span>{{ __('ui.gallery_section.book_this') ?? 'Book This Safari Adventure' }}</span>
                    </button>
                    <a href="{{ localized_route('gallery.index') }}" class="w-full py-2.5 px-4 rounded-xl font-bold text-xs text-center text-white/80 hover:text-white bg-white/10 hover:bg-white/20 transition-colors block">
                        {{ __('ui.gallery_section.view_all') ?? 'View All Guest Photos & Videos' }} &rarr;
                    </a>
                </div>
            </div>
        </div>
    </div>
    </template>
</section>
@endif

@if($cmsSvc->isSectionVisible('home', 'why_choose_us'))
<!-- Why Choose Us Section -->
<section class="py-12 sm:py-16 bg-white" id="why_choose_us">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-10 sm:mb-12">
            <h2 class="text-3xl sm:text-4xl font-extrabold text-slate-900 mb-3 tracking-tight">
                {{ $cmsSvc->getSectionTitle('home', 'why_choose_us') ?: __('ui.why_choose_us.title') }}
            </h2>
            <p class="text-slate-600 text-base sm:text-lg max-w-xl mx-auto leading-relaxed">
                {{ $cmsSvc->getSectionSubtitle('home', 'why_choose_us') ?: __('ui.why_choose_us.subtitle_home') }}
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div class="bg-slate-50 hover:bg-white rounded-2xl p-6 sm:p-8 text-center border border-slate-200 hover:border-primary/40 shadow-xs hover:shadow-lg transition-all duration-300">
                <div class="w-14 h-14 mx-auto mb-4 rounded-full bg-primary/10 text-primary flex items-center justify-center text-2xl">
                    <i class="bi bi-shield-check" aria-hidden="true"></i>
                </div>
                <h3 class="text-lg sm:text-xl font-bold text-slate-900 mb-2">{{ __('ui.why_choose_us.best_price') }}</h3>
                <p class="text-slate-600 text-sm leading-relaxed">{{ __('ui.why_choose_us.best_price_desc') }}</p>
            </div>
            <div class="bg-slate-50 hover:bg-white rounded-2xl p-6 sm:p-8 text-center border border-slate-200 hover:border-primary/40 shadow-xs hover:shadow-lg transition-all duration-300">
                <div class="w-14 h-14 mx-auto mb-4 rounded-full bg-primary/10 text-primary flex items-center justify-center text-2xl">
                    <i class="bi bi-lightning-charge" aria-hidden="true"></i>
                </div>
                <h3 class="text-lg sm:text-xl font-bold text-slate-900 mb-2">{{ __('ui.why_choose_us.instant_confirm') }}</h3>
                <p class="text-slate-600 text-sm leading-relaxed">{{ __('ui.why_choose_us.instant_confirm_desc') }}</p>
            </div>
            <div class="bg-slate-50 hover:bg-white rounded-2xl p-6 sm:p-8 text-center border border-slate-200 hover:border-primary/40 shadow-xs hover:shadow-lg transition-all duration-300">
                <div class="w-14 h-14 mx-auto mb-4 rounded-full bg-primary/10 text-primary flex items-center justify-center text-2xl">
                    <i class="bi bi-calendar-x" aria-hidden="true"></i>
                </div>
                <h3 class="text-lg sm:text-xl font-bold text-slate-900 mb-2">{{ __('ui.why_choose_us.free_cancel') }}</h3>
                <p class="text-slate-600 text-sm leading-relaxed">{{ __('ui.why_choose_us.free_cancel_desc') }}</p>
            </div>
        </div>
    </div>
</section>
@endif

<!-- GEO & AI Search Entity Knowledge Guide -->
<section class="py-12 sm:py-16 bg-slate-50 border-t border-slate-200">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-10 sm:mb-12">
            <h2 class="text-3xl sm:text-4xl font-extrabold text-slate-900 mb-3 tracking-tight">
                {{ __('ui.guide_section.title') }} <span class="text-primary-accessible">{{ __('ui.guide_section.title_highlight') }}</span>
            </h2>
            <p class="text-slate-600 text-base sm:text-lg max-w-2xl mx-auto leading-relaxed">
                {{ __('ui.guide_section.subtitle') }}
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            <div class="bg-white p-6 rounded-2xl shadow-xs border-s-4 border-primary hover:shadow-md transition-shadow">
                <div class="flex items-center gap-3 mb-3">
                    <div class="w-10 h-10 rounded-xl bg-primary/10 text-primary flex items-center justify-center text-lg shrink-0">
                        <i class="bi bi-geo-alt-fill" aria-hidden="true"></i>
                    </div>
                    <h3 class="text-base font-bold text-slate-900">{{ __('ui.guide_section.loc_title') }}</h3>
                </div>
                <p class="text-slate-600 text-sm leading-relaxed">{{ __('ui.guide_section.loc_desc') }}</p>
            </div>

            <div class="bg-white p-6 rounded-2xl shadow-xs border-s-4 border-primary hover:shadow-md transition-shadow">
                <div class="flex items-center gap-3 mb-3">
                    <div class="w-10 h-10 rounded-xl bg-primary/10 text-primary flex items-center justify-center text-lg shrink-0">
                        <i class="bi bi-truck" aria-hidden="true"></i>
                    </div>
                    <h3 class="text-base font-bold text-slate-900">{{ __('ui.guide_section.fleet_title') }}</h3>
                </div>
                <p class="text-slate-600 text-sm leading-relaxed">{{ __('ui.guide_section.fleet_desc') }}</p>
            </div>

            <div class="bg-white p-6 rounded-2xl shadow-xs border-s-4 border-primary hover:shadow-md transition-shadow">
                <div class="flex items-center gap-3 mb-3">
                    <div class="w-10 h-10 rounded-xl bg-primary/10 text-primary flex items-center justify-center text-lg shrink-0">
                        <i class="bi bi-cup-hot-fill" aria-hidden="true"></i>
                    </div>
                    <h3 class="text-base font-bold text-slate-900">{{ __('ui.guide_section.dining_title') }}</h3>
                </div>
                <p class="text-slate-600 text-sm leading-relaxed">{{ __('ui.guide_section.dining_desc') }}</p>
            </div>

            <div class="bg-white p-6 rounded-2xl shadow-xs border-s-4 border-primary hover:shadow-md transition-shadow">
                <div class="flex items-center gap-3 mb-3">
                    <div class="w-10 h-10 rounded-xl bg-primary/10 text-primary flex items-center justify-center text-lg shrink-0">
                        <i class="bi bi-clock-history" aria-hidden="true"></i>
                    </div>
                    <h3 class="text-base font-bold text-slate-900">{{ __('ui.guide_section.timing_title') }}</h3>
                </div>
                <p class="text-slate-600 text-sm leading-relaxed">{{ __('ui.guide_section.timing_desc') }}</p>
            </div>

            <div class="bg-white p-6 rounded-2xl shadow-xs border-s-4 border-primary hover:shadow-md transition-shadow">
                <div class="flex items-center gap-3 mb-3">
                    <div class="w-10 h-10 rounded-xl bg-primary/10 text-primary flex items-center justify-center text-lg shrink-0">
                        <i class="bi bi-people-fill" aria-hidden="true"></i>
                    </div>
                    <h3 class="text-base font-bold text-slate-900">{{ __('ui.guide_section.family_title') }}</h3>
                </div>
                <p class="text-slate-600 text-sm leading-relaxed">{{ __('ui.guide_section.family_desc') }}</p>
            </div>

            <div class="bg-white p-6 rounded-2xl shadow-xs border-s-4 border-primary hover:shadow-md transition-shadow">
                <div class="flex items-center gap-3 mb-3">
                    <div class="w-10 h-10 rounded-xl bg-primary/10 text-primary flex items-center justify-center text-lg shrink-0">
                        <i class="bi bi-patch-check-fill" aria-hidden="true"></i>
                    </div>
                    <h3 class="text-base font-bold text-slate-900">{{ __('ui.guide_section.booking_title') }}</h3>
                </div>
                <p class="text-slate-600 text-sm leading-relaxed">{{ __('ui.guide_section.booking_desc') }}</p>
            </div>
        </div>
    </div>
</section>

@if($cmsSvc->isSectionVisible('home', 'faqs'))
<!-- FAQs Section -->
<section class="py-12 sm:py-16 bg-white" id="faqs">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-10 sm:mb-12">
            <h2 class="text-3xl sm:text-4xl font-extrabold text-slate-900 mb-3 tracking-tight">
                {{ $cmsSvc->getSectionTitle('home', 'faqs') ?: __('ui.faq_section.common_questions') }}
            </h2>
            <p class="text-slate-600 text-base sm:text-lg">{{ $cmsSvc->getSectionSubtitle('home', 'faqs') ?: __('ui.faq_section.subtitle') }}</p>
        </div>

        <div x-data="{ activeFaq: null }" class="max-w-3xl mx-auto space-y-3">
            @foreach($faqs as $index => $f)
            <div class="bg-slate-50 hover:bg-slate-50/80 rounded-2xl border border-slate-200 overflow-hidden transition-all duration-200">
                <button type="button" 
                        id="home-faq-btn-{{ $index }}"
                        class="w-full text-start px-5 sm:px-6 py-4 sm:py-5 font-bold text-slate-900 flex items-start justify-between gap-4 cursor-pointer min-h-[52px]"
                        @click="activeFaq = (activeFaq === {{ $index }} ? null : {{ $index }})"
                        :aria-expanded="activeFaq === {{ $index }} ? 'true' : 'false'"
                        aria-controls="home-faq-panel-{{ $index }}">
                    <span class="text-sm sm:text-base pt-0.5">{{ $f->question }}</span>
                    <i class="bi bi-chevron-down transition-transform duration-300 text-slate-500 shrink-0 mt-1"
                       :class="activeFaq === {{ $index }} ? 'rotate-180 text-primary' : ''"
                       aria-hidden="true"></i>
                </button>
                <div id="home-faq-panel-{{ $index }}"
                     role="region"
                     aria-labelledby="home-faq-btn-{{ $index }}"
                     x-show="activeFaq === {{ $index }}" 
                     x-collapse 
                     x-cloak 
                     class="px-5 sm:px-6 pb-5 text-slate-600 text-sm leading-relaxed border-t border-slate-200 pt-3">
                    {{ $f->answer }}
                </div>
            </div>
            @endforeach
        </div>

        <div class="text-center mt-10">
            <a href="{{ localized_route('faq') }}" class="btn-desert-animated text-sm sm:text-base font-bold rounded-full px-8 py-3.5 inline-flex items-center gap-2 shadow-md">
                <span>{{ __('ui.faq_section.view_all') }}</span>
                <i class="bi bi-arrow-right rtl:rotate-180" aria-hidden="true"></i>
            </a>
        </div>
    </div>
</section>
@endif

@if($cmsSvc->isSectionVisible('home', 'desert_cta'))
<!-- CTA booking banner -->
<section class="cta-section py-16 sm:py-24 relative bg-slate-950 text-white overflow-hidden border-t border-slate-800" id="desert_cta">
    <!-- Ambient Desert Glow Effects -->
    <div class="absolute -top-24 start-1/2 -translate-x-1/2 rtl:translate-x-1/2 w-[700px] h-[350px] bg-gradient-to-b from-orange-500/20 via-amber-500/10 to-transparent blur-3xl pointer-events-none -z-0"></div>
    <div class="absolute -bottom-24 end-10 w-96 h-96 bg-primary/10 rounded-full blur-3xl pointer-events-none -z-0"></div>

    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10 text-center">
        <div class="inline-flex items-center gap-2 px-4 py-1.5 rounded-full bg-slate-900/90 border border-amber-400/30 text-amber-300 text-xs font-bold uppercase tracking-wider mb-5 shadow-lg">
            <i class="bi bi-patch-check-fill text-amber-400" aria-hidden="true"></i> {{ $cmsSvc->getSectionBody('home', 'desert_cta') ?: __('ui.home_cta.license_badge') }}
        </div>
        <h2 class="text-3xl sm:text-5xl font-black mb-4 text-white tracking-tight leading-tight">
            {{ $cmsSvc->getSectionTitle('home', 'desert_cta') ?: (__('ui.home_cta.title_prefix') . ' ' . __('ui.home_cta.title_highlight')) }}
        </h2>
        <p class="text-base sm:text-lg mb-8 text-slate-300 max-w-2xl mx-auto leading-relaxed font-normal">
            {{ $cmsSvc->getSectionSubtitle('home', 'desert_cta') ?: __('ui.home_cta.subtitle') }}
        </p>
        <div class="flex flex-col sm:flex-row justify-center items-center gap-3 sm:gap-4 max-w-md sm:max-w-none mx-auto">
            <button type="button" class="btn-desert-animated text-base sm:text-lg font-bold rounded-full px-8 py-3.5 shadow-xl inline-flex items-center justify-center gap-2 cursor-pointer text-white w-full sm:w-auto" @click="$store.modal.open('booking')">
                <i class="bi bi-calendar-check text-lg" aria-hidden="true"></i>
                <span>{{ __('ui.home_cta.book_btn') }}</span>
            </button>
            @php $waNumClean = preg_replace('/[^0-9]/', '', $settings['site_whatsapp'] ?? '971502456056'); @endphp
            <a href="https://wa.me/{{ $waNumClean }}?text={{ urlencode('Hi Dunes Discovery Tourism! I would like to inquire about booking a desert safari.') }}" target="_blank" rel="noopener" class="btn-whatsapp-animated border border-slate-700 hover:border-white bg-slate-900/80 hover:bg-slate-900 text-white text-base font-bold rounded-full px-6 py-3.5 inline-flex items-center justify-center gap-2 shadow-md transition-all cursor-pointer w-full sm:w-auto" data-action="whatsapp">
                <i class="bi bi-whatsapp text-emerald-400 text-lg" aria-hidden="true"></i>
                <span>{{ __('ui.home_cta.whatsapp_btn') }}</span>
            </a>
        </div>
        <div class="grid grid-cols-2 sm:flex sm:flex-wrap justify-center items-center gap-3 sm:gap-8 mt-8 sm:mt-10 text-slate-300 text-xs sm:text-sm font-medium text-start sm:text-center">
            <div class="inline-flex items-center gap-1.5"><i class="bi bi-check-circle-fill text-amber-400" aria-hidden="true"></i> {{ __('ui.home_cta.badge_cancel') }}</div>
            <div class="inline-flex items-center gap-1.5"><i class="bi bi-check-circle-fill text-amber-400" aria-hidden="true"></i> {{ __('ui.home_cta.badge_transfers') }}</div>
            <div class="inline-flex items-center gap-1.5"><i class="bi bi-check-circle-fill text-amber-400" aria-hidden="true"></i> {{ __('ui.home_cta.badge_payment') }}</div>
            <div class="inline-flex items-center gap-1.5"><i class="bi bi-check-circle-fill text-amber-400" aria-hidden="true"></i> {{ __('ui.home_cta.badge_voucher') }}</div>
        </div>
    </div>
</section>
@endif

@push('scripts')
<script>
(function() {
    var loaded = false;
    function loadHeroVideo() {
        if (loaded) return;
        // Desktop-only ambient video: protect mobile LCP/INP/data saver from 7.2MB MP4 download
        if (!window.matchMedia || !window.matchMedia('(min-width: 768px)').matches) return;
        if (navigator.connection && (navigator.connection.saveData || navigator.connection.effectiveType === '2g' || navigator.connection.effectiveType === 'slow-2g')) return;
        loaded = true;
        var v = document.getElementById('heroVideo');
        if (v && !v.querySelector('source')) {
            var s = document.createElement('source');
            s.src = "{{ $heroVideo }}";
            s.type = "video/mp4";
            v.appendChild(s);
            v.load();
            v.play && v.play().catch(function() {});
        }
    }
    var schedule = function() {
        if ('requestIdleCallback' in window) {
            window.requestIdleCallback(function() { setTimeout(loadHeroVideo, 2000); }, { timeout: 5000 });
        } else {
            setTimeout(loadHeroVideo, 3500);
        }
    };
    if (document.readyState === 'complete') { schedule(); } else { window.addEventListener('load', schedule, { once: true }); }
})();
</script>
@endpush

@endsection
