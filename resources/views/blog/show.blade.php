@extends('layouts.app')

@php
    $featImgPath = $post->featured_image_url;
    $featExt = strtolower(pathinfo((string) parse_url((string) $featImgPath, PHP_URL_PATH), PATHINFO_EXTENSION));
    $featMime = match ($featExt) {
        'jpg', 'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        default => 'image/avif',
    };
@endphp

@push('preloads')
    <link rel="preload" as="image" href="{{ $featImgPath }}" type="{{ $featMime }}" fetchpriority="high">
@endpush

@section('content')
@php
    $publishedAt = $post->published_at ?? $post->created_at;
    $modifiedAt = $post->updated_at ?? $post->created_at;
    $authorName = $post->author_name ?: 'Dunes Discovery';
    $authorTitle = $post->author_title ?? 'Dubai Tourism Expert';
    $authorBio = $post->author_bio ?? '';
    
    $featImgPath = $post->featured_image_url;
    $currentLocale = $currentLocale ?? app()->getLocale() ?? 'en';
    $canonical = $canonical ?? localized_route('blog.show', $post->slug);
    $ogImageUrl = isset($ogImage) ? resolve_og_image($ogImage) : $post->og_image_url;
    
    $pageTitle = $pageTitle ?? ($post->meta_title ?: $post->title . ' | Dunes Discovery');
    $pageDesc = $pageDesc ?? ($post->meta_desc ?: ($post->excerpt ?: Str::limit(strip_tags($post->content), 155)));
    $pageKeys = $pageKeys ?? ($post->meta_keywords ?: 'dubai, desert safari, travel');
    
    $siteLogoUrl = !empty($settings['site_logo'])
        ? (str_starts_with($settings['site_logo'], 'http') ? $settings['site_logo'] : url(ltrim($settings['site_logo'], '/')))
        : asset('images/logo.png');

    // Breadcrumb Schema (strictly indexable canonical levels; omit noindex ?category= filter)
    $breadcrumbItems = [
        ['@type' => 'ListItem', 'position' => 1, 'name' => __('ui.nav.home') ?? 'Home', 'item' => localized_route('home')],
        ['@type' => 'ListItem', 'position' => 2, 'name' => __('ui.nav.blog') ?? 'Blog', 'item' => localized_route('blog.index')],
        ['@type' => 'ListItem', 'position' => 3, 'name' => $post->title, 'item' => $canonical],
    ];

    $schemaImgUrl = $ogImageUrl;
    if (str_ends_with(strtolower((string) $schemaImgUrl), '.avif')) {
        $webpCand = preg_replace('/\.avif$/i', '.webp', (string) $schemaImgUrl);
        $webpRel = ltrim((string) parse_url((string) $webpCand, PHP_URL_PATH), '/');
        if ($webpRel !== '' && file_exists(public_path($webpRel))) {
            $schemaImgUrl = $webpCand;
        }
    }

    // Unified Blog Graph (no duplicate @id nodes, single JSON-LD script)
    $blogGraph = [
        [
            '@type' => $post->schema_type ?? 'BlogPosting',
            '@id' => $canonical . '#article',
            'headline' => $post->title,
            'description' => $pageDesc,
            'image' => [$schemaImgUrl],
            'author' => [
                '@type' => 'Person',
                'name' => $authorName,
                'jobTitle' => $authorTitle,
                'url' => localized_route('about'),
                'worksFor' => ['@id' => url('/') . '#organization'],
            ],
            'publisher' => [
                '@id' => url('/') . '#organization',
            ],
            'datePublished' => $publishedAt ? $publishedAt->toIso8601String() : now()->toIso8601String(),
            'dateModified' => $modifiedAt ? $modifiedAt->toIso8601String() : now()->toIso8601String(),
            'mainEntityOfPage' => ['@id' => $canonical . '#webpage'],
            'url' => $canonical,
            'wordCount' => str_word_count(strip_tags($post->content ?? '')),
            'timeRequired' => 'PT' . (int)($post->read_time ?: 5) . 'M',
            'inLanguage' => $currentLocale,
            'keywords' => $pageKeys,
            'articleSection' => $post->category ? $post->category->name : 'Travel',
        ],
        [
            '@type' => 'BreadcrumbList',
            '@id' => $canonical . '#breadcrumb',
            'itemListElement' => $breadcrumbItems,
        ],
    ];

    if ($post->faqs->count() > 0) {
        $faqEntities = [];
        foreach ($post->faqs as $faq) {
            $faqEntities[] = [
                '@type' => 'Question',
                'name' => resolve_pricing_tokens($faq->question),
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => resolve_pricing_tokens($faq->answer),
                ],
            ];
        }
        $blogGraph[] = [
            '@type' => 'FAQPage',
            '@id' => $canonical . '#faq',
            'inLanguage' => $currentLocale,
            'mainEntity' => $faqEntities,
        ];
    }

    $blogSchemaPayload = [
        '@context' => 'https://schema.org',
        '@graph' => $blogGraph,
    ];
@endphp

@push('schema')
<script type="application/ld+json">{!! json_encode($blogSchemaPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_PRETTY_PRINT) !!}</script>
@endpush

<article class="blog-article">
    <header class="hero-subpage bg-slate-950 text-white relative overflow-hidden min-h-[420px]" style="padding-top: calc(var(--header-h, 72px) + 2.5rem);">
        @if ($post->featured_image)
        <img src="{{ $featImgPath }}" class="absolute inset-0 w-full h-full object-cover opacity-25" alt="{{ $post->featured_image_alt ?: $post->title }}" width="1600" height="900" fetchpriority="high">
        @endif
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
            <!-- Breadcrumbs -->
            <nav aria-label="{{ __('ui.common.breadcrumb') }}" class="mb-4">
                <ol class="flex items-center gap-2 text-xs sm:text-sm text-white/70 flex-wrap">
                    <li><a href="{{ localized_route('home') }}" class="hover:text-white transition-colors">{{ __('ui.nav.home') }}</a></li>
                    <li><span class="text-white/40">/</span></li>
                    <li><a href="{{ localized_route('blog.index') }}" class="hover:text-white transition-colors">{{ __('ui.nav.blog') }}</a></li>
                    @if ($post->category)
                    <li><span class="text-white/40">/</span></li>
                    <li><a href="{{ localized_route('blog.index', ['category' => $post->category?->slug]) }}" rel="nofollow" class="hover:text-white transition-colors">{{ $post->category?->name }}</a></li>
                    @endif
                    <li><span class="text-white/40">/</span></li>
                    <li class="text-white font-semibold truncate max-w-[200px] sm:max-w-none">{{ Str::limit($post->title, 40) }}</li>
                </ol>
            </nav>

            @if ($post->category)
            <a href="{{ localized_route('blog.index', ['category' => $post->category?->slug]) }}" rel="nofollow" class="bg-primary text-white rounded-full px-3.5 py-1 text-xs font-bold mb-4 inline-block shadow-sm">{{ $post->category?->name }}</a>
            @endif

            <h1 class="text-3xl sm:text-4xl lg:text-5xl font-extrabold text-white tracking-tight leading-tight mb-4 max-w-4xl">{{ $post->title }}</h1>

            @if ($post->subtitle)
            <p class="text-slate-300 text-base sm:text-lg mb-6 max-w-3xl leading-relaxed">{{ $post->subtitle }}</p>
            @endif

            <!-- Author info -->
            <div class="flex items-center gap-6 flex-wrap text-white/80 text-xs sm:text-sm">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-full bg-primary flex items-center justify-center font-black text-white shrink-0">
                        <span>{{ strtoupper(substr($authorName, 0, 1)) }}</span>
                    </div>
                    <div>
                        <div class="text-white font-bold leading-tight">{{ $authorName }}</div>
                        <div class="text-white/60 text-xs">{{ $authorTitle }}</div>
                    </div>
                </div>
                <div class="flex flex-wrap gap-4 items-center">
                    @if ($publishedAt)
                    <span><i class="bi bi-calendar3 me-1 text-primary" aria-hidden="true"></i>Published: <time datetime="{{ $publishedAt->toDateString() }}">{{ $publishedAt->format('F j, Y') }}</time></span>
                    @endif
                    @if ($modifiedAt)
                    <span><i class="bi bi-arrow-clockwise me-1 text-primary" aria-hidden="true"></i>Last Updated: <time datetime="{{ $modifiedAt->toDateString() }}">{{ $modifiedAt->format('F j, Y') }}</time></span>
                    @endif
                    <span><i class="bi bi-clock me-1 text-primary" aria-hidden="true"></i>{{ $post->read_time }} {{ __('ui.blog.read_time') }}</span>
                </div>
            </div>
        </div>
    </header>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-16">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10">
            <!-- Main Content (8 cols) -->
            <div class="lg:col-span-8">
                @if ($post->ai_summary)
                <div class="border-s-4 border-primary bg-primary/5 rounded-2xl p-5 mb-8">
                    <div class="flex items-center gap-2 mb-1.5">
                        <i class="bi bi-robot text-primary" aria-hidden="true"></i>
                        <span class="font-bold text-xs uppercase text-primary tracking-wider">{{ __('ui.blog.quick_summary') ?? 'Quick Summary' }}</span>
                    </div>
                    <p class="text-slate-700 text-sm leading-relaxed mb-0 page-summary">{{ $post->ai_summary }}</p>
                </div>
                @endif

                @if ($post->tags->count() > 0)
                <div class="flex flex-wrap gap-2 mb-6">
                    @foreach ($post->tags as $tag)
                    <a href="{{ localized_route('blog.index', ['search' => $tag->name]) }}" rel="nofollow" class="bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold px-3 py-1 rounded-full transition-colors inline-flex items-center gap-1">
                        <i class="bi bi-tag text-slate-500" aria-hidden="true"></i>{{ $tag->name }}
                    </a>
                    @endforeach
                </div>
                @endif

                <!-- Table of Contents Quick Jump (Mobile Drawer) -->
                <div class="lg:hidden mb-6" id="blogMobileToc" x-data="{ openToc: false, headings: [] }" x-init="
                    $nextTick(() => {
                        const hElements = document.querySelectorAll('.blog-content h2, .blog-content h3');
                        if (hElements.length >= 2) {
                            hElements.forEach((h, idx) => {
                                if (!h.id) {
                                    h.id = 'heading-' + idx;
                                }
                                headings.push({
                                    id: h.id,
                                    text: h.textContent.trim(),
                                    level: h.tagName.toLowerCase()
                                });
                            });
                        }
                    })
                " x-show="headings.length >= 2" x-cloak>
                    <div class="bg-white rounded-2xl shadow-xs border border-slate-200 overflow-hidden">
                        <button type="button" @click="openToc = !openToc" class="w-full px-5 py-3.5 flex items-center justify-between text-start font-bold text-slate-900 text-sm cursor-pointer min-h-[48px]">
                            <span class="inline-flex items-center gap-2">
                                <i class="bi bi-list-nested text-primary" aria-hidden="true"></i>
                                <span>Article Table of Contents</span>
                            </span>
                            <i class="bi bi-chevron-down transition-transform duration-200 text-slate-500" :class="openToc ? 'rotate-180 text-primary' : ''" aria-hidden="true"></i>
                        </button>
                        <div x-show="openToc" x-collapse x-cloak class="px-5 pb-4 pt-1 border-t border-slate-100 flex flex-col gap-1 max-h-60 overflow-y-auto">
                            <template x-for="item in headings" :key="item.id">
                                <a :href="'#' + item.id" 
                                   @click="openToc = false" 
                                   class="py-1.5 px-2.5 text-xs text-slate-700 hover:text-primary hover:bg-slate-50 rounded-lg transition-colors flex items-center gap-1.5"
                                   :class="item.level === 'h3' ? 'ps-6 text-slate-500' : 'font-medium'">
                                    <i class="bi bi-chevron-right text-[10px] text-primary/70 shrink-0" aria-hidden="true"></i>
                                    <span x-text="item.text"></span>
                                </a>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- Post HTML Content with In-Article Conversion Cards -->
                <div class="blog-content prose max-w-none text-slate-800 leading-relaxed">
                    {!! resolve_pricing_tokens($processedContent ?? $post->content) !!}
                </div>

                @if ($post->featured_image_caption)
                <p class="text-slate-500 text-xs text-center mt-3 italic">{{ $post->featured_image_caption }}</p>
                @endif

                <!-- End-of-Article Tour Conversion Showcase -->
                @if (isset($matchedTour) && $matchedTour)
                    @include('partials.in-article-tour-card', [
                        'tour' => $matchedTour,
                        'post' => $post,
                        'variant' => 'end-article',
                        'recommendedTours' => $recommendedTours ?? collect()
                    ])
                @endif

                <!-- FAQs Accordion with Alpine.js -->
                @if ($post->faqs->count() > 0)
                <div class="mt-12 pt-8 border-t border-slate-200" id="faqs" x-data="{ openFaq: 0 }">
                    <h2 class="text-xl sm:text-2xl font-bold text-slate-900 mb-6 flex items-center gap-2">
                        <i class="bi bi-question-circle text-primary" aria-hidden="true"></i>
                        <span>{{ __('ui.tour.faqs') }}</span>
                    </h2>
                    <div class="space-y-3">
                        @foreach ($post->faqs as $fi => $faq)
                        <div class="border border-slate-200 rounded-2xl overflow-hidden bg-white shadow-xs">
                            <button type="button" 
                                    class="w-full text-start px-5 py-4 font-bold text-slate-900 flex items-center justify-between gap-4 cursor-pointer"
                                    @click="openFaq = (openFaq === {{ $fi }} ? null : {{ $fi }})">
                                <span class="text-sm sm:text-base">{{ resolve_pricing_tokens($faq->question) }}</span>
                                <i class="bi bi-chevron-down transition-transform duration-300 text-slate-500 shrink-0"
                                   :class="openFaq === {{ $fi }} ? 'rotate-180 text-primary' : ''" aria-hidden="true"></i>
                            </button>
                            <div x-show="openFaq === {{ $fi }}" x-collapse x-cloak class="px-5 pb-5 text-slate-600 text-sm leading-relaxed border-t border-slate-200 pt-3">
                                {!! nl2br(e(resolve_pricing_tokens($faq->answer))) !!}
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>
                @endif

                @if ($authorBio)
                <div class="mt-10 p-6 rounded-2xl bg-slate-50 border border-slate-200 flex gap-4 items-start">
                    <div class="w-14 h-14 rounded-full bg-primary text-white flex items-center justify-center font-black text-xl shrink-0">
                        {{ mb_strtoupper(mb_substr((string) $authorName, 0, 1, 'UTF-8'), 'UTF-8') }}
                    </div>
                    <div>
                        <div class="font-bold text-slate-900 text-base">{{ $authorName }}</div>
                        <div class="text-slate-500 text-xs mb-2">{{ $authorTitle }}</div>
                        <p class="text-slate-600 text-xs sm:text-sm leading-relaxed mb-0">{{ $authorBio }}</p>
                    </div>
                </div>
                @endif

                <!-- Social Share Widget -->
                <div class="mt-10 pt-6 border-t border-slate-200 flex items-center gap-2 sm:gap-3 flex-wrap text-xs">
                    <span class="font-bold text-slate-500 uppercase tracking-wider text-[11px] me-2">Share:</span>
                    <a href="https://www.facebook.com/sharer/sharer.php?u={{ urlencode($canonical) }}" target="_blank" rel="noopener noreferrer" class="border border-slate-200 hover:border-primary text-slate-700 hover:text-primary rounded-full px-3.5 py-1.5 transition-colors inline-flex items-center gap-1 font-semibold">
                        <i class="bi bi-facebook text-blue-600" aria-hidden="true"></i>Facebook
                    </a>
                    <a href="https://twitter.com/intent/tweet?url={{ urlencode($canonical) }}&text={{ urlencode($post->title) }}" target="_blank" rel="noopener noreferrer" class="border border-slate-200 hover:border-primary text-slate-700 hover:text-primary rounded-full px-3.5 py-1.5 transition-colors inline-flex items-center gap-1 font-semibold">
                        <i class="bi bi-twitter-x" aria-hidden="true"></i>Twitter/X
                    </a>
                    <a href="https://wa.me/?text={{ urlencode($post->title . ' ' . $canonical) }}" target="_blank" rel="noopener noreferrer" class="border border-slate-200 hover:border-primary text-slate-700 hover:text-primary rounded-full px-3.5 py-1.5 transition-colors inline-flex items-center gap-1 font-semibold">
                        <i class="bi bi-whatsapp text-emerald-600" aria-hidden="true"></i>WhatsApp
                    </a>
                    <button type="button" class="border border-slate-200 hover:border-primary text-slate-700 hover:text-primary rounded-full px-3.5 py-1.5 transition-colors inline-flex items-center gap-1 font-semibold cursor-pointer" onclick="navigator.clipboard.writeText('{{ $canonical }}').then(()=> { this.innerHTML = '<i class=\'bi bi-check2\'></i> Copied!'; setTimeout(()=> { this.innerHTML = '<i class=\'bi bi-link-45deg\'></i> Copy Link' }, 2000); })">
                        <i class="bi bi-link-45deg" aria-hidden="true"></i>Copy Link
                    </button>
                </div>
            </div>

            <!-- Sidebar Widgets (4 cols) -->
            <aside class="lg:col-span-4">
                <div class="sticky top-24 space-y-6">
                    <!-- Contextual Tour Booking Sidebar Widget -->
                    @if (isset($matchedTour) && $matchedTour)
                        @include('partials.in-article-tour-card', [
                            'tour' => $matchedTour,
                            'post' => $post,
                            'variant' => 'sidebar'
                        ])
                    @else
                        <div class="rounded-2xl p-6 bg-gradient-to-br from-primary to-orange-600 text-white shadow-lg">
                            <h3 class="font-extrabold text-lg text-white mb-1.5">{{ __('ui.blog_journal.book_now_btn') }}</h3>
                            <p class="text-xs text-white/90 mb-4 leading-relaxed">{{ __('ui.common.from') }} <span data-aed="99" class="font-bold">{{ __('ui.common.aed') }} 99</span> {{ __('ui.common.per_person') }}.</p>
                            <button type="button" data-action="open-booking" class="w-full bg-white hover:bg-slate-50 text-slate-950 font-bold rounded-full py-2.5 text-xs transition-colors cursor-pointer shadow-xs mb-2" @click="$store.modal.open('booking')">
                                <i class="bi bi-calendar-check me-1.5" aria-hidden="true"></i>{{ __('ui.common.book_now') }}
                            </button>
                            <a href="https://wa.me/{{ preg_replace('/[^0-9]/','',$settings['site_whatsapp'] ?? '971502456056') }}?text={{ urlencode('Hi! I read your blog about ' . $post->title . ' and would like to know more.') }}" class="btn-whatsapp w-full border border-white/40 hover:border-white text-white font-bold rounded-full py-2 text-xs transition-colors flex items-center justify-center gap-1.5 cursor-pointer" target="_blank" rel="noopener noreferrer" data-action="whatsapp" data-tour-name="{{ $post->title }}">
                                <i class="bi bi-whatsapp text-emerald-300" aria-hidden="true"></i>{{ __('ui.common.whatsapp_inquire') }}
                            </a>
                        </div>
                    @endif

                    <!-- Categories Sidebar -->
                    @php
                        $cats = \Illuminate\Support\Facades\Cache::remember('blog_sidebar_categories_counts_v2_' . $currentLocale, 3600, function () {
                            $countsByCat = \App\Models\BlogPost::where('status', 'published')
                                ->whereNotNull('category_id')
                                ->selectRaw('category_id, COUNT(*) as cnt')
                                ->groupBy('category_id')
                                ->pluck('cnt', 'category_id')
                                ->all();

                            return \App\Models\BlogCategory::where('status', 'active')
                                ->orderBy('priority', 'asc')
                                ->get()
                                ->map(fn ($c) => [
                                    'id' => (int) $c->id,
                                    'slug' => (string) $c->slug,
                                    'name' => (string) $c->name,
                                    'posts_count' => (int) ($countsByCat[$c->id] ?? 0),
                                ])
                                ->values()
                                ->all();
                        });
                    @endphp
                    @if (count($cats) > 0)
                    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
                        <div class="p-4 border-b border-slate-200">
                            <p class="font-bold text-sm text-slate-900 flex items-center gap-1.5 mb-0">
                                <i class="bi bi-tags text-primary" aria-hidden="true"></i>Categories
                            </p>
                        </div>
                        <div class="divide-y divide-slate-200">
                            @foreach ($cats as $catItem)
                            <a href="{{ localized_route('blog.index', ['category' => $catItem['slug']]) }}" rel="nofollow" class="flex justify-between items-center px-4 py-3 min-h-[44px] text-xs text-slate-700 hover:text-primary hover:bg-slate-50 transition-colors">
                                <span>{{ $catItem['name'] }}</span>
                                <span class="bg-slate-100 text-slate-600 rounded-full px-2 py-0.5 font-semibold text-xs">{{ (int) ($catItem['posts_count'] ?? 0) }}</span>
                            </a>
                            @endforeach
                        </div>
                    </div>
                    @endif

                    <!-- Related posts widget -->
                    @if ($relatedPosts->count() > 0)
                    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
                        <div class="p-4 border-b border-slate-200">
                            <p class="font-bold text-sm text-slate-900 flex items-center gap-1.5 mb-0">
                                <i class="bi bi-newspaper text-primary" aria-hidden="true"></i>{{ __('ui.blog.related_posts') }}
                            </p>
                        </div>
                        <div class="divide-y divide-slate-200">
                            @foreach ($relatedPosts as $rp)
                            @php $rpImg = $rp->featured_image_url; @endphp
                            <a href="{{ localized_route('blog.show', $rp->slug) }}" class="flex gap-3 p-4 hover:bg-slate-50 transition-colors group">
                                <img src="{{ $rpImg }}" class="w-13 h-13 object-cover rounded-xl shrink-0" width="52" height="52" loading="lazy" alt="{{ $rp->title }}">
                                <div>
                                    <div class="font-bold text-slate-900 text-xs line-clamp-2 group-hover:text-primary transition-colors leading-snug">{{ $rp->title }}</div>
                                    <span class="text-slate-500 text-[11px] mt-1 block"><i class="bi bi-clock me-1 text-primary" aria-hidden="true"></i>{{ $rp->read_time }} {{ __('ui.blog.read_time') }}</span>
                                </div>
                            </a>
                            @endforeach
                        </div>
                    </div>
                    @endif
                </div>
            </aside>
        </div>
    </div>
</article>

<!-- Mobile Sticky Booking Bar -->
@if (isset($matchedTour) && $matchedTour)
    @include('partials.in-article-tour-card', [
        'tour' => $matchedTour,
        'post' => $post,
        'variant' => 'mobile-sticky'
    ])
@endif

<!-- Related Articles Bottom Section -->
@if ($relatedPosts->count() > 0)
<section class="py-12 sm:py-16 bg-slate-50 border-t border-slate-200">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <h2 class="text-2xl font-extrabold text-slate-900 mb-8">{{ __('ui.blog.related_posts') }}</h2>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            @foreach ($relatedPosts as $rp)
            @php $rpImg = $rp->featured_image_url; @endphp
            <article class="bg-white rounded-2xl overflow-hidden shadow-sm hover:shadow-lg transition-all duration-300 border border-slate-200 flex flex-col h-full group">
                <a href="{{ localized_route('blog.show', $rp->slug) }}" class="block relative aspect-[16/10] overflow-hidden">
                    <img src="{{ $rpImg }}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500" alt="{{ $rp->featured_image_alt ?: $rp->title }}" width="640" height="400" loading="lazy">
                    @if ($rp->category)
                        <span class="absolute top-3 start-3 bg-primary text-white rounded-full px-2.5 py-0.5 text-xs font-bold shadow-sm">{{ $rp->category?->name }}</span>
                    @endif
                </a>
                <div class="p-5 flex flex-col flex-grow">
                    <h3 class="text-sm font-bold text-slate-900 mb-2 line-clamp-2 group-hover:text-primary transition-colors leading-snug">
                        <a href="{{ localized_route('blog.show', $rp->slug) }}">{{ $rp->title }}</a>
                    </h3>
                    @if ($rp->excerpt)
                        <p class="text-slate-500 text-xs line-clamp-2 mb-3 leading-relaxed">{{ $rp->excerpt }}</p>
                    @endif
                    <div class="text-[11px] text-slate-500 mt-auto pt-2 border-t border-slate-200">
                        <i class="bi bi-clock me-1 text-primary" aria-hidden="true"></i>{{ $rp->read_time }} {{ __('ui.blog_journal.min_read') }}
                    </div>
                </div>
            </article>
            @endforeach
        </div>
    </div>
</section>
@endif

<!-- Bottom CTA -->
<section class="py-12 sm:py-16 bg-gradient-to-r from-slate-900 via-slate-850 to-slate-900 text-white border-t border-primary/30">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
        <h2 class="text-2xl sm:text-3xl font-extrabold text-white mb-2">{{ __('ui.blog_journal.ready_adventure') }}</h2>
        <p class="text-slate-300 text-sm sm:text-base mb-6">{{ __('ui.blog_journal.satisfied_guests') }}</p>
        <div class="flex gap-3 justify-center flex-wrap">
            <button type="button" data-action="open-booking" 
                    class="btn-desert-animated rounded-full px-8 py-3.5 font-bold text-white text-sm shadow-lg cursor-pointer" 
                    data-tour="{{ $matchedTour->id ?? '' }}"
                    @click="$store.modal.open('booking'{{ isset($matchedTour) && $matchedTour ? ', { tourId: ' . $matchedTour->id . ' }' : '' }})">
                {{ __('ui.blog_journal.book_tour_name', ['name' => (isset($matchedTour) && $matchedTour ? $matchedTour->name : __('ui.home_categories.evening_title'))]) }}
            </button>
            <a href="{{ localized_route('tours.index') }}" class="border border-white/40 hover:border-white text-white rounded-full px-8 py-3.5 font-bold text-sm transition-colors">{{ __('ui.blog_journal.browse_all_tours') }}</a>
        </div>
    </div>
</section>
@endsection

@push('styles')
<style>
.blog-content { font-size: 1.05rem; line-height: 1.85; color: #334155; }
.blog-content h2 { font-weight: 800; margin-top: 2rem; margin-bottom: 1rem; font-size: 1.5rem; color: #0f172a; scroll-margin-top: 6rem; }
.blog-content h3 { font-weight: 700; margin-top: 1.75rem; margin-bottom: .75rem; font-size: 1.25rem; color: #0f172a; scroll-margin-top: 6rem; }
.blog-content h4 { font-weight: 700; margin-top: 1.5rem; margin-bottom: .5rem; color: #0f172a; scroll-margin-top: 6rem; }
.blog-content p  { margin-bottom: 1.25rem; }
.blog-content ul, .blog-content ol { padding-inline-start: 1.5rem; margin-bottom: 1.25rem; }
.blog-content li { margin-bottom: .4rem; }
.blog-content blockquote { border-inline-start: 4px solid #F69044; padding: .75rem 1.25rem; margin: 1.5rem 0; background: #fff8f0; border-radius: 0 12px 12px 0; color: #475569; font-style: italic; }
.blog-content img { max-width: 100%; border-radius: 16px; height: auto; margin: 1.5rem 0; }
.blog-content a { color: #F69044; text-decoration: none; font-weight: 600; }
.blog-content a:hover { text-decoration: underline; }
.blog-content table { display: block; width: 100% !important; max-width: 100%; overflow-x: auto !important; -webkit-overflow-scrolling: touch; border-collapse: collapse !important; margin: 1.5rem 0 !important; font-size: .95rem !important; box-shadow: 0 4px 12px rgba(0,0,0,0.06) !important; border-radius: 12px !important; }
.blog-content table th, .blog-content table td { padding: .75rem 1rem !important; border: 1px solid #e2e8f0 !important; text-align: start !important; }
.blog-content table th, .blog-content table thead th, .blog-content table .table-dark th, .blog-content table tr th { background-color: #0f172a !important; color: #ffffff !important; font-weight: 700 !important; }
.blog-content table td { background-color: #ffffff !important; color: #1e293b !important; }
.blog-content table tr:nth-child(even) td { background-color: #f8fafc !important; }
</style>
@endpush
