@extends('layouts.app')

@php
    $tourImages = $tour->getImageList();
    $heroAvifUrl = $tourImages[0] ?? resolve_tour_image($tour->hero_image);
    $heroExt = strtolower(pathinfo((string) parse_url((string) $heroAvifUrl, PHP_URL_PATH), PATHINFO_EXTENSION));
    $heroMime = match ($heroExt) {
        'jpg', 'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        default => 'image/avif',
    };
@endphp

@push('preloads')
    <link rel="preload" as="image" href="{{ $heroAvifUrl }}" type="{{ $heroMime }}" fetchpriority="high">
@endpush



@section('content')
@php
    $phoneVal = $settings['site_phone'] ?? '+971 50 245 6056';
    $emailVal = $settings['site_email'] ?? 'info@dunesdiscoverytourism.com';
    $notAllowed = $tour->contentItems->where('type', 'not_allowed')->sortBy('priority');
    $minPrice = $tour->tiers->min('pivot.price') ?? 0;
    
    // Google Things to Do & Landing Page Option Resolution
    $requestedTier = request('tier');
    $activeTier = null;
    if ($requestedTier && $tour->tiers) {
        $activeTier = $tour->tiers->first(function ($t) use ($requestedTier) {
            return (string) $t->slug === (string) $requestedTier
                || (string) $t->id === (string) $requestedTier
                || \Illuminate\Support\Str::slug($t->name) === (string) $requestedTier;
        });
    }
    $activePrice = $activeTier ? ($activeTier->pivot?->price ?? $minPrice) : $minPrice;
    $activeOldPrice = $activeTier ? ($activeTier->pivot?->old_price ?? 0) : null;
    $defaultTierId = $activeTier ? $activeTier->id : ($tour->tiers->where('pivot.price', $minPrice)->first()?->id ?? ($tour->tiers->first()?->id ?? null));

    // Prepare Tabs Array
    $tabs = [];
    if($highlights->count()) $tabs['highlights'] = __('ui.tour_tabs.highlights');
    if($tour->itineraries->count()) $tabs['itinerary'] = __('ui.tour_tabs.itinerary');
    if($inclusions->count() || $exclusions->count()) $tabs['inex'] = __('ui.tour_tabs.inex');
    if($notAllowed->count()) $tabs['info'] = __('ui.tour_tabs.info');
    if($faqs->count()) $tabs['faqs'] = __('ui.tour_tabs.faqs');
    $tourImages = $tour->getImageList();
    $heroAvifUrl = $tourImages[0] ?? resolve_tour_image($tour->hero_image);
@endphp

@push('styles')
<style>
@keyframes heroKenBurns {
    0% { transform: scale(1.0); }
    50% { transform: scale(1.07); }
    100% { transform: scale(1.03); }
}
.hero-slide-zoom {
    animation: heroKenBurns 14s cubic-bezier(0.25, 1, 0.5, 1) infinite alternate;
    will-change: transform;
}
</style>
@endpush



@push('schema')
    @php
        $pricedTiers = $tour->pricedActiveTiers();
        if ($activeTier !== null && $pricedTiers->contains('id', $activeTier->id)) {
            $pricedTiers = $pricedTiers->where('id', $activeTier->id);
        }
        $schemaOffers = $pricedTiers->map(fn ($tier) => [
            '@type' => 'Offer',
            'name' => $tier->display_name ?: $tier->name,
            'url' => $canonical,
            'priceCurrency' => 'AED',
            'price' => number_format((float) $tier->pivot->price, 2, '.', ''),
            'seller' => ['@id' => url('/').'#organization'],
        ])->values();
        $schemaOffer = $schemaOffers->first();
        if ($schemaOffers->count() > 1) {
            $schemaOffer = [
                '@type' => 'AggregateOffer',
                'url' => $canonical,
                'priceCurrency' => 'AED',
                'lowPrice' => number_format((float) $pricedTiers->min('pivot.price'), 2, '.', ''),
                'highPrice' => number_format((float) $pricedTiers->max('pivot.price'), 2, '.', ''),
                'offerCount' => $schemaOffers->count(),
                'offers' => $schemaOffers->all(),
            ];
        }
    @endphp
    <!-- 2026 Connected JSON-LD Schema Graph: TouristTrip, Product, Offer, TravelAgency, Itinerary, FAQPage -->
    <script type="application/ld+json">
    {
      "@@context": "https://schema.org",
      "@graph": [
        {
          "@type": {!! json_encode($schemaOffer ? ['Product', 'TouristTrip'] : 'TouristTrip') !!},
          "name": {!! json_encode($tour->name, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
          "description": {!! json_encode(Str::limit(strip_tags($tour->short_desc ?: $tour->full_desc), 300), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
          @php
            $tourSchemaImg = $heroAvifUrl;
            if (str_ends_with(strtolower((string) $tourSchemaImg), '.avif')) {
                $tourWebpCand = preg_replace('/\.avif$/i', '.webp', (string) $tourSchemaImg);
                $tourWebpRel = ltrim((string) parse_url((string) $tourWebpCand, PHP_URL_PATH), '/');
                if ($tourWebpRel !== '' && file_exists(public_path($tourWebpRel))) {
                    $tourSchemaImg = $tourWebpCand;
                }
            }
          @endphp
          "image": [
            {!! json_encode($tourSchemaImg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}
          ],
          "sku": {!! json_encode('DDT-TOUR-' . $tour->id, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
          "mpn": {!! json_encode('DDT-' . $tour->slug, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
          "brand": {
            "@id": {!! json_encode(url('/') . '#organization', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}
          },
          "provider": {
            "@id": {!! json_encode(url('/') . '#organization', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}
          },
          "touristType": ["Adventure Tourism", "Family Friendly", "Couples", "Solo Travelers"],
          @if(($tourReviewSummary?->review_count ?? 0) > 0)
          "aggregateRating": {
            "@type": "AggregateRating",
            "ratingValue": {!! json_encode(round($tourReviewSummary->rating, 1), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
            "reviewCount": {!! json_encode((int) $tourReviewSummary->review_count, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
            "bestRating": "5",
            "worstRating": "1"
          },
          @endif
          @if(isset($approvedReviews) && $approvedReviews->count() > 0)
          "review": [
            @foreach($approvedReviews as $ridx => $rev)
            {
              "@type": "Review",
              "reviewRating": {
                "@type": "Rating",
                "ratingValue": {!! json_encode((string) $rev->rating, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
                "bestRating": "5"
              },
              "author": {
                "@type": "Person",
                "name": {!! json_encode($rev->reviewer_name ?: 'Verified Traveler', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
              },
              "datePublished": {!! json_encode($rev->published_date ? (\Carbon\Carbon::parse($rev->published_date)->format('Y-m-d')) : ($rev->created_at ? \Carbon\Carbon::parse($rev->created_at)->format('Y-m-d') : date('Y-m-d')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
              "reviewBody": {!! json_encode(Str::limit($rev->review_text, 280), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
            }{{ $loop->last ? '' : ',' }}
            @endforeach
          ],
          @endif
          @if($schemaOffer)
          "offers": {!! json_encode($schemaOffer, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
          @endif
          @if($tour->itineraries->count() > 0)
          "itinerary": {
            "@type": "ItemList",
            "numberOfItems": {{ $tour->itineraries->count() }},
            "itemListElement": [
              @foreach($tour->itineraries->sortBy('priority') as $it)
              {
                "@type": "ListItem",
                "position": {{ $loop->iteration }},
                "item": {
                  "@type": "TouristAttraction",
                  "name": {!! json_encode($it->title, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
                  "description": {!! json_encode($it->description ?: $it->title, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}
                }
              }{{ $loop->last ? '' : ',' }}
              @endforeach
            ]
          },
          @endif
          "@id": {!! json_encode($canonical . '#trip', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}
        },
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
              "name": {!! json_encode(__('ui.nav.tours') ?? 'Tours', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
              "item": {!! json_encode(localized_route('tours.index'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}
            },
            {
              "@type": "ListItem",
              "position": 3,
              "name": {!! json_encode($tour->name, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
              "item": {!! json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}
            }
          ]
        }
        @if(isset($faqs) && $faqs->count() > 0)
        ,
        {
          "@type": "FAQPage",
          "@id": {!! json_encode($canonical . '#faq', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
          "inLanguage": {!! json_encode($currentLocale ?? app()->getLocale() ?? 'en', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
          "mainEntity": [
            @foreach($faqs as $f)
            {
              "@type": "Question",
              "name": {!! json_encode($f->question, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
              "acceptedAnswer": {
                "@type": "Answer",
                "text": {!! json_encode($f->answer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}
              }
            }{{ $loop->last ? '' : ',' }}
            @endforeach
          ]
        }
        @endif
        @if(!empty($tourVideoReviews) && count($tourVideoReviews) > 0)
          @foreach($tourVideoReviews as $tv)
          ,
          {
            "@type": "VideoObject",
            "@id": {!! json_encode($canonical . '#video_' . $tv['id'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
            "name": {!! json_encode($tv['title'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
            "description": {!! json_encode($tv['description'] ?: ($tv['caption'] ?: $tv['title']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
            "thumbnailUrl": [{!! json_encode($tv['poster_url'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}],
            @php
              $tvRawDate = !empty($tv['upload_date_iso']) ? $tv['upload_date_iso'] : (!empty($tv['published_date']) ? $tv['published_date'] : '2026-10-15T08:00:00+04:00');
              try {
                $tvCleanUploadDate = \Carbon\Carbon::parse($tvRawDate, 'Asia/Dubai')->setTimezone('Asia/Dubai');
                if ($tvCleanUploadDate->format('H:i:s') === '00:00:00') {
                  $tvCleanUploadDate = $tvCleanUploadDate->setTime(8, 0, 0);
                }
                $tvFinalUploadDate = $tvCleanUploadDate->format('Y-m-d\TH:i:s+04:00');
              } catch (\Throwable $e) {
                $tvFinalUploadDate = '2026-10-15T08:00:00+04:00';
              }
            @endphp
            "uploadDate": {!! json_encode($tvFinalUploadDate, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
            "duration": {!! json_encode($tv['duration_iso'] ?? 'PT30S', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
            "contentUrl": {!! json_encode($tv['url'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
            @if(!empty($tv['transcript']))
            "transcript": {!! json_encode($tv['transcript'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
            @endif
            "interactionStatistic": {
              "@type": "InteractionCounter",
              "interactionType": {
                "@type": "WatchAction"
              },
              "userInteractionCount": {{ (int) ($tv['likes_count'] ?? 110) }}
            },
            "publisher": {
              "@id": {!! json_encode(url('/') . '#organization', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}
            }
          }
          @endforeach
        @endif
        ,
        {
          "@type": "HowTo",
          "@id": {!! json_encode($canonical . '#howto-prep', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
          "name": {!! json_encode("How to Prepare for " . $tour->name, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
          "description": {!! json_encode("Essential traveler preparation checklist for " . $tour->name . " in Dubai's Lahbab Red Dunes.", JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
          "totalTime": "PT15M",
          "step": [
            {
              "@type": "HowToStep",
              "position": 1,
              "name": "Wear Comfortable Breathable Clothing",
              "text": "Dress in loose-fitting cotton clothing and closed-toe sneakers or sandals suited for walking across soft desert dunes."
            },
            {
              "@type": "HowToStep",
              "position": 2,
              "name": "Pack Desert Sun & Sand Protection",
              "text": "Bring UV-protection sunglasses, sunscreen (SPF 50+), and a light scarf or keffiyeh for sand breeze protection."
            },
            {
              "@type": "HowToStep",
              "position": 3,
              "name": "Keep Mobile Voucher Ready",
              "text": "Have your digital booking voucher and WhatsApp contact ready on your phone for chauffeur pickup coordination."
            },
            {
              "@type": "HowToStep",
              "position": 4,
              "name": "Board Licensed 4x4 Land Cruiser",
              "text": "Meet your licensed DTCM desert safari captain at your hotel lobby and buckle up for red dunes bashing and dinner."
            }
          ]
        }
      ]
    }
    </script>
@endpush

<!-- Ecommerce GTM View Item DataLayer -->
<script>
window.dataLayer = window.dataLayer || [];
window.dataLayer.push({ ecommerce: null });
window.dataLayer.push({
  event: "view_item",
  ecommerce: {
    currency: "AED",
    value: {{ $activePrice }},
    items: [{
      item_id: {!! json_encode((string) $tour->id, JSON_HEX_TAG) !!},
      item_name: @json($tour->name, JSON_HEX_TAG),
      item_category: {!! json_encode($tour->category ? $tour->category->slug : '', JSON_HEX_TAG) !!},
      price: {{ $activePrice }}
    }]
  }
});
</script>

<!-- Meta Pixel ViewContent Event -->
@if(($settings['meta_active'] ?? '0') === '1')
@php $metaPixelId = $settings['meta_pixel_id'] ?? null; @endphp
<script>
if(window.fbq){
    fbq('track', 'ViewContent', {
        content_ids: ['TOUR-{{ $tour->id }}'],
        content_type: 'product',
        value: {{ $activePrice }},
        currency: 'AED'
    });
}
</script>
@endif

@php
    $totalHeroImages = count($tourImages);
@endphp

<section class="relative min-h-[52vh] sm:min-h-[58vh] lg:min-h-[64vh] flex items-end overflow-hidden select-none bg-cover bg-center"
         style="background: url('{{ $heroAvifUrl }}') center/cover no-repeat;"
         @if($totalHeroImages >= 2)
         x-data="{
             heroIdx: 0,
             heroInteracted: false,
             total: {{ $totalHeroImages }},
             startX: 0,
             timer: null,
             prevHero() { this.heroInteracted = true; this.resetTimer(); this.heroIdx = (this.heroIdx - 1 + this.total) % this.total; },
             nextHero() { this.heroInteracted = true; this.resetTimer(); this.heroIdx = (this.heroIdx + 1) % this.total; },
             goHero(i) { this.heroInteracted = true; this.resetTimer(); this.heroIdx = i; },
             resetTimer() {
                 if (this.timer) clearInterval(this.timer);
                 this.timer = setInterval(() => { this.heroInteracted = true; this.heroIdx = (this.heroIdx + 1) % this.total; }, 7000);
             },
             touchStart(e) { this.heroInteracted = true; this.startX = e.changedTouches[0].screenX; },
             touchEnd(e) {
                 const diff = e.changedTouches[0].screenX - this.startX;
                 if (diff > 40) { this.prevHero(); }
                 else if (diff < -40) { this.nextHero(); }
             },
             init() {
                 this.resetTimer();
             }
         }"
         @mouseenter="if(timer) clearInterval(timer)"
         @mouseleave="resetTimer()"
         @touchstart.passive="touchStart($event)"
         @touchend.passive="touchEnd($event)"
         @endif>

    <!-- Background Slider Slides (Primary LCP image eager+high-priority; secondary slides lazy-mounted) -->
    <div class="absolute inset-0 z-1 overflow-hidden pointer-events-none">
        @if($totalHeroImages > 0)
            <img src="{{ $tourImages[0] }}"
                 alt="{{ $tour->name }} Dubai Desert Safari photo 1"
                 width="1920" height="1080"
                 loading="eager"
                 fetchpriority="high"
                 decoding="async"
                 class="absolute inset-0 w-full h-full object-cover transition-opacity duration-1000 ease-in-out will-change-transform"
                 @if($totalHeroImages >= 2)
                 :class="{ 'opacity-100 z-2 hero-slide-zoom': heroIdx === 0, 'opacity-0 z-1 pointer-events-none': heroIdx !== 0 }"
                 :style="heroIdx === 0 ? 'opacity: 1; z-index: 2;' : 'opacity: 0; z-index: 1; pointer-events: none;'"
                 @endif
                 style="opacity: 1; z-index: 2; pointer-events: auto;">
        @endif
        @if($totalHeroImages >= 2)
            <template x-if="heroInteracted || heroIdx > 0">
                <div class="contents">
                    @foreach(array_slice($tourImages, 1) as $offset => $imgUrl)
                        @php $idx = $offset + 1; @endphp
                        <img src="{{ $imgUrl }}"
                             alt="{{ $tour->name }} Dubai Desert Safari photo {{ $idx + 1 }}"
                             width="1920" height="1080"
                             loading="lazy"
                             decoding="async"
                             class="absolute inset-0 w-full h-full object-cover transition-opacity duration-1000 ease-in-out will-change-transform"
                             :class="{ 'opacity-100 z-2 hero-slide-zoom': heroIdx === {{ $idx }}, 'opacity-0 z-1 pointer-events-none': heroIdx !== {{ $idx }} }"
                             :style="heroIdx === {{ $idx }} ? 'opacity: 1; z-index: 2;' : 'opacity: 0; z-index: 1; pointer-events: none;'"
                             style="opacity: 0; z-index: 1; pointer-events: none;">
                    @endforeach
                </div>
            </template>
        @endif
    </div>

    <!-- Gradient Overlay -->
    <div class="absolute inset-0 bg-gradient-to-t from-slate-950 via-slate-950/65 to-black/30 z-3 pointer-events-none"></div>

    @if($totalHeroImages >= 2)
        <!-- Previous / Next Navigation Arrows (>= 44x44px touch targets) -->
        <button type="button"
                @click="prevHero()"
                aria-label="Previous photo"
                class="absolute start-3 sm:start-6 top-1/2 -translate-y-1/2 z-20 w-11 h-11 sm:w-12 sm:h-12 rounded-full glass-dark hover:bg-primary text-white flex items-center justify-center transition-all duration-200 shadow-xl cursor-pointer hover:scale-110 active:scale-95 group focus:outline-hidden">
            <i class="bi bi-chevron-left text-sm sm:text-base group-hover:-translate-x-0.5 transition-transform rtl:rotate-180" aria-hidden="true"></i>
        </button>
        <button type="button"
                @click="nextHero()"
                aria-label="Next photo"
                class="absolute end-3 sm:end-6 top-1/2 -translate-y-1/2 z-20 w-11 h-11 sm:w-12 sm:h-12 rounded-full glass-dark hover:bg-primary text-white flex items-center justify-center transition-all duration-200 shadow-xl cursor-pointer hover:scale-110 active:scale-95 group focus:outline-hidden">
            <i class="bi bi-chevron-right text-sm sm:text-base group-hover:translate-x-0.5 transition-transform rtl:rotate-180" aria-hidden="true"></i>
        </button>

        <!-- Top-Right Photo Count Pill -->
        <div class="absolute top-24 sm:top-28 end-4 sm:end-8 z-20 pointer-events-none">
            <span class="glass-dark text-white text-xs font-bold px-3.5 py-1.5 rounded-full inline-flex items-center gap-1.5 shadow-lg border border-white/20">
                <i class="bi bi-images text-amber-400" aria-hidden="true"></i>
                <span x-text="(heroIdx + 1) + ' / ' + total">1 / {{ $totalHeroImages }}</span>
                <span class="text-white/70 hidden sm:inline">Photos</span>
            </span>
        </div>
    @endif

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10 w-full pb-8 sm:pb-10 pt-28 sm:pt-40 lg:pt-44 text-white">
        <nav aria-label="{{ __('ui.common.breadcrumb') }}" class="mb-4">
            <ol class="flex items-center gap-2 text-xs sm:text-sm text-white/75 flex-wrap">
                <li><a href="{{ localized_route('home') }}" class="hover:text-white transition-colors">{{ __('ui.nav.home') }}</a></li>
                <li><span class="text-white/40">/</span></li>
                <li><a href="{{ localized_route('tours.index') }}" class="hover:text-white transition-colors">{{ __('ui.nav.all_tours') }}</a></li>
                <li><span class="text-white/40">/</span></li>
                <li class="text-white font-semibold truncate max-w-[200px] sm:max-w-none" aria-current="page">{{ $tour->name }}</li>
            </ol>
        </nav>
        <div>
            <div class="flex flex-wrap gap-2 mb-3">
                <span class="glass-dark text-white px-3.5 py-1.5 rounded-full text-xs font-semibold inline-flex items-center gap-1.5 shadow-xs">
                    <i class="bi bi-tag-fill text-primary" aria-hidden="true"></i>{{ $tour->category ? $tour->category->name : 'Tour' }}
                </span>
                @if($tour->is_bestseller)
                <span class="bg-primary text-white px-3.5 py-1.5 rounded-full text-xs font-bold inline-flex items-center gap-1.5 shadow-sm">
                    <i class="bi bi-fire text-amber-300" aria-hidden="true"></i>{{ __('ui.common.bestseller') }}
                </span>
                @endif
                <span class="bg-emerald-600/90 text-white px-3.5 py-1.5 rounded-full text-xs font-semibold inline-flex items-center gap-1.5">
                    <i class="bi bi-shield-check text-emerald-200" aria-hidden="true"></i>{{ __('ui.trust.licensed_operator') }}
                </span>
            </div>
            <h1 class="text-2xl sm:text-4xl lg:text-5xl font-extrabold mb-3 sm:mb-4 text-white tracking-tight leading-tight">{{ $tour->name }}</h1>
            <div class="flex flex-wrap gap-4 sm:gap-6 items-center text-white/90 text-sm">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-full bg-primary flex items-center justify-center text-white text-xs">
                        <i class="bi bi-clock-fill" aria-hidden="true"></i>
                    </div>
                    <span class="font-medium">{{ $tour->duration }}</span>
                </div>
                @if(($tourReviewSummary?->review_count ?? 0) > 0)
                <div class="flex items-center gap-2 sm:border-s sm:border-white/25 sm:ps-6">
                    <i class="bi bi-star-fill text-amber-400" aria-hidden="true"></i>
                    <span class="font-medium">{{ number_format($tourReviewSummary->rating, 1) }} <span class="text-white/70">({{ number_format($tourReviewSummary->review_count) }} {{ __('ui.common.reviews') }})</span></span>
                </div>
                @endif
                <div class="hidden md:flex items-center gap-2 border-s border-white/25 ps-6">
                    <i class="bi bi-geo-alt-fill text-primary" aria-hidden="true"></i>
                    <span class="font-medium">{{ __('ui.trust_strip.hotel_pickup') }}</span>
                </div>
            </div>

            @if($totalHeroImages >= 2)
                <!-- Hero Pagination Dots (Accessible >= 44x44px touch area wrapping visual pill) -->
                <div class="flex items-center flex-wrap gap-1 mt-3 z-20 relative">
                    @foreach($tourImages as $idx => $imgUrl)
                        <button type="button"
                                @click="goHero({{ $idx }})"
                                aria-label="Photo {{ $idx + 1 }}"
                                class="min-w-[44px] min-h-[44px] flex items-center justify-center cursor-pointer">
                            <span class="block h-2 rounded-full transition-all duration-300"
                                  :class="heroIdx === {{ $idx }} ? 'w-8 bg-amber-400 shadow-md' : 'w-2.5 bg-white/50 hover:bg-white/80'"></span>
                        </button>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</section>

<!-- Regulatory E-E-A-T & Trust Bar -->
<section class="bg-slate-50 py-3.5 border-b border-slate-200 shadow-xs">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 sm:gap-6">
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

<!-- Content and Sidebar Section -->
<section class="py-10 sm:py-16 bg-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12">
            <!-- Main Details (Left 8 Cols) -->
            <div class="lg:col-span-8">
                <!-- Tour Media Gallery & Visual Slider (Photos + Videos) -->
                @php
                    $tourShowcaseMedia = $tour->getMediaList();
                    $showcaseVideoCount = count(array_filter($tourShowcaseMedia, static fn (array $m): bool => ($m['type'] ?? '') === 'video'));
                @endphp
                @if(count($tourShowcaseMedia) >= 2 || $showcaseVideoCount > 0)
                <div class="mb-8 bg-white rounded-3xl border border-slate-200/80 shadow-xs p-4 sm:p-6"
                     x-data="{
                         showIdx: 0,
                         totalPics: {{ count($tourShowcaseMedia) }},
                         startX: 0,
                         pauseVideos() {
                             this.$el.querySelectorAll('video.showcase-stage-video').forEach((v) => {
                                 if (!v.paused) {
                                     v.pause();
                                 }
                             });
                         },
                         goPic(i) {
                             if (i === this.showIdx) return;
                             this.pauseVideos();
                             this.showIdx = i;
                         },
                         prevPic() {
                             this.pauseVideos();
                             this.showIdx = (this.showIdx - 1 + this.totalPics) % this.totalPics;
                         },
                         nextPic() {
                             this.pauseVideos();
                             this.showIdx = (this.showIdx + 1) % this.totalPics;
                         },
                         touchStart(e) { this.startX = e.changedTouches[0].screenX; },
                         touchEnd(e) {
                             const diff = e.changedTouches[0].screenX - this.startX;
                             if (diff > 40) { this.prevPic(); }
                             else if (diff < -40) { this.nextPic(); }
                         }
                     }">
                    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                        <div class="flex items-center gap-2">
                            <span class="w-8 h-8 rounded-xl bg-primary/10 text-primary flex items-center justify-center text-sm font-bold">
                                <i class="bi {{ $showcaseVideoCount > 0 ? 'bi-collection-play' : 'bi-camera' }}" aria-hidden="true"></i>
                            </span>
                            <div>
                                <h2 class="text-sm sm:text-base font-extrabold text-slate-900 leading-snug">Tour Visual Showcase</h2>
                                <p class="text-slate-500 text-[11px]">{{ $showcaseVideoCount > 0 ? 'Explore photos & videos from this experience' : 'Explore photos from this desert safari & tour' }}</p>
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            @if($showcaseVideoCount > 0)
                            <span class="text-xs font-bold text-amber-800 bg-amber-50 border border-amber-200 rounded-full px-2.5 py-1 inline-flex items-center gap-1">
                                <i class="bi bi-camera-video-fill text-amber-600" aria-hidden="true"></i>
                                <span>{{ $showcaseVideoCount }} {{ \Illuminate\Support\Str::plural('Video', $showcaseVideoCount) }}</span>
                            </span>
                            @endif
                            <span class="text-xs font-bold text-slate-600 bg-slate-100 rounded-full px-3 py-1 inline-flex items-center gap-1">
                                <i class="bi bi-images text-amber-500" aria-hidden="true"></i>
                                <span x-text="(showIdx + 1) + ' of ' + totalPics">1 of {{ count($tourShowcaseMedia) }}</span>
                            </span>
                        </div>
                    </div>

                    <!-- Main Showcase Frame with Nav Buttons -->
                    <div class="relative rounded-2xl overflow-hidden aspect-[16/10] sm:aspect-[16/9] bg-slate-950 group select-none"
                         @touchstart.passive="touchStart($event)"
                         @touchend.passive="touchEnd($event)">
                        @foreach($tourShowcaseMedia as $idx => $media)
                            @if(($media['type'] ?? 'image') === 'video')
                                <div class="absolute inset-0 w-full h-full bg-black flex items-center justify-center transition-opacity duration-500 ease-in-out"
                                     :class="{ 'opacity-100 z-10': showIdx === {{ $idx }}, 'opacity-0 z-1 pointer-events-none': showIdx !== {{ $idx }} }"
                                     :style="showIdx === {{ $idx }} ? 'opacity: 1; z-index: 10; pointer-events: auto;' : 'opacity: 0; z-index: 1; pointer-events: none;'"
                                     style="opacity: {{ $idx === 0 ? '1' : '0' }}; z-index: {{ $idx === 0 ? '10' : '1' }}; pointer-events: {{ $idx === 0 ? 'auto' : 'none' }};">
                                    <video src="{{ $media['url'] }}#t=0.001"
                                           @if(!empty($media['poster'])) poster="{{ $media['poster'] }}" @endif
                                           controls
                                           playsinline
                                           preload="metadata"
                                           aria-label="{{ $tour->name }} video {{ $idx + 1 }}"
                                           class="showcase-stage-video w-full h-full object-contain bg-black">
                                    </video>
                                </div>
                            @else
                                <img src="{{ $media['url'] }}"
                                     alt="{{ $tour->name }} photograph {{ $idx + 1 }}"
                                     width="1200"
                                     height="675"
                                     decoding="async"
                                     loading="{{ $idx === 0 ? 'eager' : 'lazy' }}"
                                     class="absolute inset-0 w-full h-full object-cover transition-opacity duration-700 ease-in-out will-change-transform"
                                     :class="{ 'opacity-100 z-10 hero-slide-zoom': showIdx === {{ $idx }}, 'opacity-0 z-1 pointer-events-none': showIdx !== {{ $idx }} }"
                                     :style="showIdx === {{ $idx }} ? 'opacity: 1; z-index: 10; pointer-events: auto;' : 'opacity: 0; z-index: 1; pointer-events: none;'"
                                     style="opacity: {{ $idx === 0 ? '1' : '0' }}; z-index: {{ $idx === 0 ? '10' : '1' }}; pointer-events: {{ $idx === 0 ? 'auto' : 'none' }};">
                            @endif
                        @endforeach

                        @if(count($tourShowcaseMedia) >= 2)
                            <!-- Nav Buttons -->
                            <button type="button"
                                    @click="prevPic()"
                                    aria-label="Previous media item"
                                    class="absolute start-3 top-1/2 -translate-y-1/2 z-20 w-11 h-11 rounded-full bg-slate-950/75 hover:bg-primary text-white flex items-center justify-center transition-all duration-200 shadow-md cursor-pointer hover:scale-105 active:scale-95">
                                <i class="bi bi-chevron-left text-xs sm:text-sm rtl:rotate-180" aria-hidden="true"></i>
                            </button>
                            <button type="button"
                                    @click="nextPic()"
                                    aria-label="Next media item"
                                    class="absolute end-3 top-1/2 -translate-y-1/2 z-20 w-11 h-11 rounded-full bg-slate-950/75 hover:bg-primary text-white flex items-center justify-center transition-all duration-200 shadow-md cursor-pointer hover:scale-105 active:scale-95">
                                <i class="bi bi-chevron-right text-xs sm:text-sm rtl:rotate-180" aria-hidden="true"></i>
                            </button>
                        @endif
                    </div>

                    @if(count($tourShowcaseMedia) >= 2)
                        <!-- Thumbnail Strip -->
                        <div class="flex items-center gap-2 mt-3 overflow-x-auto no-scrollbar pb-1">
                            @foreach($tourShowcaseMedia as $idx => $media)
                                <button type="button"
                                        @click="goPic({{ $idx }})"
                                        aria-label="{{ ($media['type'] ?? 'image') === 'video' ? ($tour->name . ' video ' . ($idx + 1)) : ($tour->name . ' photograph ' . ($idx + 1)) }}"
                                        class="relative shrink-0 w-16 h-12 sm:w-20 sm:h-14 rounded-xl overflow-hidden border-2 transition-all duration-200 cursor-pointer bg-slate-900"
                                        :class="showIdx === {{ $idx }} ? 'border-primary ring-2 ring-primary/30 scale-102' : 'border-slate-200 opacity-70 hover:opacity-100'">
                                    @if(($media['type'] ?? 'image') === 'video')
                                        <video src="{{ $media['url'] }}#t=0.001"
                                               @if(!empty($media['poster'])) poster="{{ $media['poster'] }}" @endif
                                               muted
                                               playsinline
                                               preload="metadata"
                                               aria-hidden="true"
                                               class="w-full h-full object-cover pointer-events-none"></video>
                                        <span class="absolute inset-0 flex items-center justify-center bg-slate-950/35 pointer-events-none">
                                            <span class="w-6 h-6 rounded-full bg-primary/95 text-white flex items-center justify-center shadow-sm">
                                                <i class="bi bi-play-fill text-xs translate-x-[0.5px]" aria-hidden="true"></i>
                                            </span>
                                        </span>
                                    @else
                                        <img src="{{ $media['url'] }}" alt="{{ $tour->name }} thumbnail {{ $idx + 1 }}" width="80" height="56" decoding="async" class="w-full h-full object-cover" loading="lazy">
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>
                @endif

                <!-- GEO & AI Search "Tour at a Glance" Quick Facts Card -->
                <div class="bg-primary/5 rounded-2xl p-6 mb-8 border-s-4 border-primary shadow-xs page-summary">
                    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                        <h2 class="text-base sm:text-lg font-bold text-slate-900 flex items-center gap-2">
                            <i class="bi bi-lightning-charge-fill text-primary" aria-hidden="true"></i>{{ __('ui.tour_glance.title') }}
                        </h2>
                        <div class="flex flex-wrap gap-2">
                            <span class="bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-full px-3 py-1 text-xs font-bold inline-flex items-center gap-1">
                                <i class="bi bi-patch-check-fill text-emerald-500" aria-hidden="true"></i>{{ __('ui.tour_glance.dtcm_badge') }}
                            </span>
                            <span class="bg-primary/10 text-primary border border-primary/20 rounded-full px-3 py-1 text-xs font-bold inline-flex items-center gap-1">
                                <i class="bi bi-check-circle-fill" aria-hidden="true"></i>{{ __('ui.tour_glance.no_license_badge') }}
                            </span>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="flex items-start gap-2.5">
                            <i class="bi bi-clock text-primary mt-0.5 text-base shrink-0" aria-hidden="true"></i>
                            <div>
                                <strong class="block text-slate-900 text-xs sm:text-sm">{{ __('ui.tour_glance.duration') }}</strong>
                                <span class="text-slate-600 text-xs sm:text-sm">{{ $tour->duration ?: '6 - 7 Hours' }}</span>
                            </div>
                        </div>
                        <div class="flex items-start gap-2.5">
                            <i class="bi bi-truck text-primary mt-0.5 text-base shrink-0" aria-hidden="true"></i>
                            <div>
                                <strong class="block text-slate-900 text-xs sm:text-sm">{{ __('ui.tour_glance.transfer_vehicle') }}</strong>
                                <span class="text-slate-600 text-xs sm:text-sm">{{ __('ui.tour_glance.vehicle_val') }}</span>
                            </div>
                        </div>
                        <div class="flex items-start gap-2.5">
                            <i class="bi bi-geo-alt text-primary mt-0.5 text-base shrink-0" aria-hidden="true"></i>
                            <div>
                                <strong class="block text-slate-900 text-xs sm:text-sm">{{ __('ui.tour_glance.destination') }}</strong>
                                <span class="text-slate-600 text-xs sm:text-sm">{{ __('ui.tour_glance.destination_val') }}</span>
                            </div>
                        </div>
                        <div class="flex items-start gap-2.5">
                            <i class="bi bi-cup-hot text-primary mt-0.5 text-base shrink-0" aria-hidden="true"></i>
                            <div>
                                <strong class="block text-slate-900 text-xs sm:text-sm">{{ __('ui.tour_glance.dining_beverages') }}</strong>
                                <span class="text-slate-600 text-xs sm:text-sm">{{ __('ui.tour_glance.dining_val') }}</span>
                            </div>
                        </div>
                        <div class="flex items-start gap-2.5">
                            <i class="bi bi-arrow-repeat text-primary mt-0.5 text-base shrink-0" aria-hidden="true"></i>
                            <div>
                                <strong class="block text-slate-900 text-xs sm:text-sm">{{ __('ui.tour_glance.cancellation') }}</strong>
                                <span class="text-slate-600 text-xs sm:text-sm">{{ __('ui.tour_glance.cancellation_val') }}</span>
                            </div>
                        </div>
                        <div class="flex items-start gap-2.5">
                            <i class="bi bi-ticket-perforated text-primary mt-0.5 text-base shrink-0" aria-hidden="true"></i>
                            <div>
                                <strong class="block text-slate-900 text-xs sm:text-sm">{{ __('ui.tour_glance.instant_confirmation') }}</strong>
                                <span class="text-slate-600 text-xs sm:text-sm">{{ __('ui.tour_glance.instant_confirm_val') }}</span>
                            </div>
                        </div>
                        <div class="flex items-start gap-2.5">
                            <i class="bi bi-shield-check text-primary mt-0.5 text-base shrink-0" aria-hidden="true"></i>
                            <div>
                                <strong class="block text-slate-900 text-xs sm:text-sm">{{ __('ui.tour_glance.safety_insurance') }}</strong>
                                <span class="text-slate-600 text-xs sm:text-sm">{{ __('ui.tour_glance.safety_val') }}</span>
                            </div>
                        </div>
                        <div class="flex items-start gap-2.5">
                            <i class="bi bi-chat-dots text-primary mt-0.5 text-base shrink-0" aria-hidden="true"></i>
                            <div>
                                <strong class="block text-slate-900 text-xs sm:text-sm">{{ __('ui.tour_glance.languages') }}</strong>
                                <span class="text-slate-600 text-xs sm:text-sm">{{ $tour->languages ?: __('ui.tour_glance.languages_val') }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- About This Tour -->
                <div class="mb-10">
                    <h2 class="text-2xl font-bold text-slate-900 mb-4 flex items-center gap-3">
                        <span class="w-10 h-10 rounded-xl bg-primary/10 text-primary flex items-center justify-center text-lg"><i class="bi bi-info-circle" aria-hidden="true"></i></span>
                        <span>{{ __('ui.tour_glance.about_tour', ['name' => $tour->name]) }}</span>
                    </h2>
                    <div x-data="{ expanded: false }" class="relative">
                        <div id="tourDescriptionText" :class="expanded ? '' : 'line-clamp-4'" class="text-slate-600 text-base leading-relaxed page-summary">
                            {!! nl2br(e($tour->full_desc)) !!}
                        </div>
                        <button type="button" class="mt-3 text-sm font-bold text-primary hover:text-primary-hover inline-flex items-center gap-1.5 border border-primary/30 rounded-full px-4 py-1.5 cursor-pointer shadow-xs transition-colors" @click="expanded = !expanded" aria-label="{{ __('ui.common.view_details') }}">
                            <span x-text="expanded ? '{{ __('ui.common.view_all') }}' : '{{ __('ui.common.view_details') }}'">{{ __('ui.common.view_details') }}</span>
                            <i class="bi" :class="expanded ? 'bi-chevron-up' : 'bi-chevron-down'" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                <!-- Tabs Navigation & Content -->
                @if(count($tabs))
                <div x-data="{ currentTab: '{{ array_key_first($tabs) }}' }" class="mb-10">
                    <!-- Tab Pills Carousel (horizontal scroll on mobile) -->
                    <div class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-3 mb-6 border-b border-slate-200">
                        @foreach($tabs as $key => $label)
                        <button type="button" 
                                class="px-5 py-2.5 rounded-full text-xs sm:text-sm font-bold whitespace-nowrap transition-all cursor-pointer"
                                :class="currentTab === '{{ $key }}' ? 'bg-primary text-white shadow-sm' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                                @click="currentTab = '{{ $key }}'">
                            {{ $label }}
                        </button>
                        @endforeach
                    </div>

                    <!-- Highlights Tab -->
                    @if(isset($tabs['highlights']))
                    <div x-show="currentTab === 'highlights'" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-1" x-transition:enter-end="opacity-100 translate-y-0">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            @foreach($highlights as $h)
                            <div class="flex gap-3 p-4 rounded-2xl bg-slate-50 border border-slate-200 hover:border-primary/50 shadow-2xs transition-all">
                                <div class="w-8 h-8 rounded-full bg-primary text-white flex items-center justify-center shrink-0 text-sm">
                                    <i class="bi bi-check2 font-bold" aria-hidden="true"></i>
                                </div>
                                <div>
                                    <div class="font-bold text-slate-900 text-sm">{{ $h->title }}</div>
                                    @if($h->description)
                                    <p class="text-slate-500 text-xs mt-1 leading-relaxed">{{ $h->description }}</p>
                                    @endif
                                </div>
                            </div>
                            @endforeach
                        </div>
                    </div>
                    @endif

                    <!-- Itinerary Tab -->
                    @if(isset($tabs['itinerary']))
                    <div x-show="currentTab === 'itinerary'" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-1" x-transition:enter-end="opacity-100 translate-y-0">
                        <div class="relative ps-6 border-s-2 border-primary/30 space-y-6 ms-3">
                            @foreach($tour->itineraries->sortBy('priority') as $it)
                            <div class="relative pb-2">
                                <div class="absolute -start-[33px] top-1.5 w-4 h-4 rounded-full bg-primary border-4 border-white shadow-xs"></div>
                                <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                                    <span class="bg-primary/10 text-primary text-xs font-bold rounded-full px-3 py-0.5">{{ $it->time }}</span>
                                    @if($it->duration)
                                    <span class="text-slate-400 text-xs font-medium"><i class="bi bi-clock me-1 text-primary" aria-hidden="true"></i>{{ $it->duration }}</span>
                                    @endif
                                </div>
                                <h3 class="text-base font-bold text-slate-900 mb-1">{{ $it->title }}</h3>
                                <p class="text-slate-600 text-xs sm:text-sm leading-relaxed">{{ $it->description }}</p>
                            </div>
                            @endforeach
                        </div>
                    </div>
                    @endif

                    <!-- Inclusion & Exclusion Tab -->
                    @if(isset($tabs['inex']))
                    <div x-show="currentTab === 'inex'" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-1" x-transition:enter-end="opacity-100 translate-y-0">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                            @if($inclusions->count())
                            <div class="bg-emerald-50/70 border-s-4 border-emerald-500 p-5 rounded-2xl">
                                <h3 class="text-sm font-bold text-emerald-800 mb-4 flex items-center gap-2">
                                    <i class="bi bi-check-circle-fill text-emerald-600" aria-hidden="true"></i>{{ __('ui.tour.inclusions') }}
                                </h3>
                                <ul class="space-y-2.5 text-xs sm:text-sm text-slate-700">
                                    @foreach($inclusions as $inc)
                                    <li class="flex items-start gap-2">
                                        <i class="bi bi-check-lg text-emerald-600 font-bold mt-0.5 shrink-0" aria-hidden="true"></i>
                                        <span>{{ $inc->title }}</span>
                                    </li>
                                    @endforeach
                                </ul>
                            </div>
                            @endif

                            @if($exclusions->count())
                            <div class="bg-red-50/70 border-s-4 border-red-500 p-5 rounded-2xl">
                                <h3 class="text-sm font-bold text-red-800 mb-4 flex items-center gap-2">
                                    <i class="bi bi-x-circle-fill text-red-600" aria-hidden="true"></i>{{ __('ui.tour.exclusions') }}
                                </h3>
                                <ul class="space-y-2.5 text-xs sm:text-sm text-slate-700">
                                    @foreach($exclusions as $exc)
                                    <li class="flex items-start gap-2">
                                        <i class="bi bi-x-lg text-red-600 font-bold mt-0.5 shrink-0" aria-hidden="true"></i>
                                        <span>{{ $exc->title }}</span>
                                    </li>
                                    @endforeach
                                </ul>
                            </div>
                            @endif
                        </div>
                    </div>
                    @endif

                    <!-- Important Information Tab -->
                    @if(isset($tabs['info']))
                    <div x-show="currentTab === 'info'" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-1" x-transition:enter-end="opacity-100 translate-y-0">
                        <div class="bg-amber-50/70 border-s-4 border-amber-500 p-5 rounded-2xl">
                            <h3 class="text-sm font-bold text-amber-800 mb-3 flex items-center gap-2">
                                <i class="bi bi-exclamation-triangle-fill text-amber-600" aria-hidden="true"></i>{{ __('ui.tour.important_info') }}
                            </h3>
                            <ul class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs sm:text-sm text-slate-700">
                                @foreach($notAllowed as $na)
                                <li class="flex items-start gap-2">
                                    <i class="bi bi-info-circle-fill text-amber-600 shrink-0 mt-0.5" aria-hidden="true"></i>
                                    <span>
                                        <strong>{{ $na->title }}</strong>
                                        @if($na->description) - {{ $na->description }} @endif
                                    </span>
                                </li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                    @endif

                    <!-- FAQs Tab -->
                    @if(isset($tabs['faqs']))
                    <div x-show="currentTab === 'faqs'" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-1" x-transition:enter-end="opacity-100 translate-y-0">
                        <div x-data="{ openFaq: null }" class="space-y-3">
                            @foreach($faqs as $index => $f)
                            <div class="bg-slate-50 rounded-2xl border border-slate-200/80 overflow-hidden">
                                <button type="button" 
                                        id="tour-faq-btn-{{ $index }}"
                                        class="w-full text-start px-5 py-4 font-bold text-slate-900 flex items-center justify-between gap-4 cursor-pointer min-h-[48px]"
                                        @click="openFaq = (openFaq === {{ $index }} ? null : {{ $index }})"
                                        :aria-expanded="openFaq === {{ $index }} ? 'true' : 'false'"
                                        aria-controls="tour-faq-panel-{{ $index }}">
                                    <span class="inline-flex items-center gap-2.5 text-sm sm:text-base">
                                        <i class="bi bi-question-circle-fill text-primary" aria-hidden="true"></i>
                                        <span>{{ $f->question }}</span>
                                    </span>
                                    <i class="bi bi-chevron-down transition-transform duration-300 text-slate-400 shrink-0"
                                       :class="openFaq === {{ $index }} ? 'rotate-180 text-primary' : ''"
                                       aria-hidden="true"></i>
                                </button>
                                <div id="tour-faq-panel-{{ $index }}"
                                     role="region"
                                     aria-labelledby="tour-faq-btn-{{ $index }}"
                                     x-show="openFaq === {{ $index }}" 
                                     x-collapse 
                                     x-cloak 
                                     class="px-5 pb-5 text-slate-600 text-xs sm:text-sm leading-relaxed border-t border-slate-200/60 pt-3">
                                    {{ $f->answer }}
                                </div>
                            </div>
                            @endforeach
                        </div>
                    </div>
                    @endif
                </div>
                @endif

                <!-- Practical Travel Tips & Packing Guide -->
                <div class="bg-white rounded-2xl p-6 mb-8 border border-slate-200/80 shadow-xs">
                    <h2 class="text-base sm:text-lg font-bold text-slate-900 mb-4 flex items-center gap-2">
                        <i class="bi bi-info-square-fill text-primary" aria-hidden="true"></i>{{ __('ui.tour_glance.essential_tips') }}
                    </h2>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="flex items-start gap-2.5">
                            <i class="bi bi-check2-circle text-emerald-600 mt-0.5 text-base shrink-0" aria-hidden="true"></i>
                            <div>
                                <strong class="block text-slate-900 text-xs sm:text-sm">{{ __('ui.tour_glance.recommended_attire') }}</strong>
                                <span class="text-slate-600 text-xs sm:text-sm">{{ __('ui.tour_glance.recommended_attire_val') }}</span>
                            </div>
                        </div>
                        <div class="flex items-start gap-2.5">
                            <i class="bi bi-check2-circle text-emerald-600 mt-0.5 text-base shrink-0" aria-hidden="true"></i>
                            <div>
                                <strong class="block text-slate-900 text-xs sm:text-sm">{{ __('ui.tour_glance.footwear') }}</strong>
                                <span class="text-slate-600 text-xs sm:text-sm">{{ __('ui.tour_glance.footwear_val') }}</span>
                            </div>
                        </div>
                        <div class="flex items-start gap-2.5">
                            <i class="bi bi-check2-circle text-emerald-600 mt-0.5 text-base shrink-0" aria-hidden="true"></i>
                            <div>
                                <strong class="block text-slate-900 text-xs sm:text-sm">{{ __('ui.tour_glance.sun_protection') }}</strong>
                                <span class="text-slate-600 text-xs sm:text-sm">{{ __('ui.tour_glance.sun_protection_val') }}</span>
                            </div>
                        </div>
                        <div class="flex items-start gap-2.5">
                            <i class="bi bi-check2-circle text-emerald-600 mt-0.5 text-base shrink-0" aria-hidden="true"></i>
                            <div>
                                <strong class="block text-slate-900 text-xs sm:text-sm">{{ __('ui.tour_glance.family_seniors') }}</strong>
                                <span class="text-slate-600 text-xs sm:text-sm">{{ __('ui.tour_glance.family_seniors_val') }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Package Comparison Matrix (Feature Breakdown) -->
                @if($tour->tiers->count() > 1)
                <div class="bg-slate-50 rounded-2xl p-6 sm:p-8 mb-8 border border-slate-200/80 shadow-xs">
                    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
                        <div>
                            <h2 class="text-lg sm:text-xl font-bold text-slate-900 flex items-center gap-2 mb-1">
                                <i class="bi bi-ui-checks text-primary" aria-hidden="true"></i>{{ __('ui.tour_glance.pkg_comparison') }}
                            </h2>
                            <p class="text-slate-600 text-xs sm:text-sm">{{ __('ui.tour_glance.pkg_comparison_sub') }}</p>
                        </div>
                        <span class="bg-primary/10 text-primary px-3.5 py-1.5 rounded-full text-xs font-bold inline-flex items-center gap-1">
                            <i class="bi bi-check2-all" aria-hidden="true"></i>{{ __('ui.trust.best_price_guarantee') }}
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
                        @foreach($tour->tiers->sortBy('priority') as $tier)
                        @php
                            $tPrice = $tier->pivot?->price ?? 0;
                            $tOldPrice = $tier->pivot?->old_price ?? 0;
                            $saveAmt = ($tOldPrice > 0 && $tOldPrice > $tPrice) ? ($tOldPrice - $tPrice) : 0;
                            $isSelectedOption = ($activeTier && $tier->id === $activeTier->id);
                        @endphp
                        <div class="bg-white rounded-2xl p-5 border-2 flex flex-col h-full relative transition-all duration-300 hover:shadow-lg {{ $isSelectedOption ? 'border-primary ring-4 ring-primary/20 shadow-lg' : ($tier->is_popular ? 'border-primary shadow-md' : 'border-slate-300 shadow-xs') }}">
                            @if($isSelectedOption)
                            <div class="absolute -top-3 start-1/2 -translate-x-1/2 rtl:translate-x-1/2">
                                <span class="bg-emerald-600 text-white rounded-full px-3 py-0.5 text-[10px] font-extrabold uppercase tracking-wider shadow-sm flex items-center gap-1">
                                    <i class="bi bi-patch-check-fill" aria-hidden="true"></i> Selected Option
                                </span>
                            </div>
                            @elseif($tier->is_popular)
                            <div class="absolute -top-3 start-1/2 -translate-x-1/2 rtl:translate-x-1/2">
                                <span class="bg-primary text-white rounded-full px-3 py-0.5 text-[10px] font-extrabold uppercase tracking-wider shadow-sm">{{ __('ui.common.popular') }}</span>
                            </div>
                            @endif
                            <div class="text-center pt-2 pb-3 mb-3 border-b border-slate-200">
                                <h3 class="text-base font-bold text-slate-900 mb-1.5">{{ $tier->name }}</h3>
                                <div class="flex items-baseline justify-center gap-2">
                                    <span class="text-2xl font-black text-primary" data-aed="{{ $tPrice }}">{{ __('ui.common.aed') }} {{ number_format($tPrice) }}</span>
                                    @if($saveAmt)
                                    <span class="text-xs text-slate-500 line-through" data-aed="{{ $tOldPrice }}">{{ __('ui.common.aed') }} {{ number_format($tOldPrice) }}</span>
                                    @endif
                                </div>
                                @php
                                    $isOvernight = ($tour->id === 3 || str_contains($tour->slug, 'overnight'));
                                    $isBuggy = ($tour->id === 8 || str_contains($tour->slug, 'buggy'));
                                    $isCityTour = str_contains(strtolower((string) $tour->slug), 'city-tour');
                                    $isCruiseTour = str_contains(strtolower((string) $tour->slug), 'cruise');
                                    $tierPriceType = strtolower(trim((string) ($tier->pivot?->price_type ?? ($tier->price_type ?? ''))));
                                    $guestCap = (int) ($tier->pivot?->guest_count ?? ($tier->guest_count ?? 1));
                                    if ($guestCap <= 1 && in_array($tierPriceType, ['per vehicle', 'per_vehicle', 'per car'], true)) {
                                        $guestCap = 6;
                                    } elseif ($guestCap <= 1 && ($isOvernight || $tierPriceType === 'per tent')) {
                                        $guestCap = 2;
                                    }
                                @endphp
                                @if($isOvernight || $tierPriceType === 'per tent')
                                    <span class="text-[11px] text-slate-500 block mt-0.5 font-medium">Per Tent (for {{ $guestCap }} Guests) &bull; AED {{ number_format($tPrice / max(1, $guestCap)) }}/guest</span>
                                @elseif($isBuggy || $tierPriceType === 'per buggy')
                                    <span class="text-[11px] text-slate-500 block mt-0.5 font-medium">Per Buggy ({{ $guestCap }}-Seater Vehicle)</span>
                                @elseif(in_array($tierPriceType, ['per vehicle', 'per_vehicle', 'per car'], true))
                                    <span class="text-[11px] text-slate-500 block mt-0.5 font-medium">Per Vehicle (Land Cruiser &bull; up to {{ $guestCap }} Persons)</span>
                                @elseif(in_array($tierPriceType, ['per package', 'per group', 'per_group'], true))
                                    <span class="text-[11px] text-slate-500 block mt-0.5 font-medium">Per Private Package (up to {{ $guestCap }} Guests)</span>
                                @else
                                    <span class="text-[11px] text-slate-500 block mt-0.5">{{ __('ui.tour_glance.per_person_all_inclusive') }}</span>
                                @endif
                            </div>

                            <ul class="space-y-2 mb-5 flex-grow text-xs text-slate-700">
                                @if($isCruiseTour)
                                <li class="flex items-center gap-2">
                                    <i class="bi bi-check-circle-fill text-emerald-600" aria-hidden="true"></i>
                                    <span>{{ $tour->duration ?: '2 Hours' }} Scenic Dinner Cruise</span>
                                </li>
                                @if(stripos((string) $tier->name, 'without') !== false || str_contains(strtolower((string) $tier->slug), 'without'))
                                <li class="flex items-center gap-2 text-slate-600">
                                    <i class="bi bi-geo-alt-fill text-amber-600" aria-hidden="true"></i>
                                    <span>Direct Boarding (Without Pick &amp; Drop)</span>
                                </li>
                                @else
                                <li class="flex items-center gap-2 font-semibold text-emerald-700">
                                    <i class="bi bi-check-circle-fill text-emerald-600" aria-hidden="true"></i>
                                    <span>Hotel Pick &amp; Drop Included</span>
                                </li>
                                @endif
                                <li class="flex items-center gap-2">
                                    <i class="bi bi-check-circle-fill text-emerald-600" aria-hidden="true"></i>
                                    <span>International Buffet Dinner &amp; Live Entertainment</span>
                                </li>
                                @elseif($isCityTour)
                                <li class="flex items-center gap-2">
                                    <i class="bi bi-check-circle-fill text-emerald-600" aria-hidden="true"></i>
                                    <span>{{ stripos((string) $tier->name, 'half day') !== false ? 'Half-Day Guided Sightseeing' : ($tour->duration ?: 'Full-Day Guided Sightseeing') }}</span>
                                </li>
                                @if(in_array($tierPriceType, ['per vehicle', 'per_vehicle', 'per car'], true) || stripos((string) $tier->name, 'private') !== false)
                                <li class="flex items-center gap-2 font-bold text-amber-700">
                                    <i class="bi bi-check-circle-fill text-amber-600" aria-hidden="true"></i>
                                    <span>Private Land Cruiser (Up to {{ $guestCap }} Persons)</span>
                                </li>
                                @else
                                <li class="flex items-center gap-2">
                                    <i class="bi bi-check-circle-fill text-emerald-600" aria-hidden="true"></i>
                                    <span>Shared Air-Conditioned Hotel Transfers</span>
                                </li>
                                @endif
                                <li class="flex items-center gap-2">
                                    <i class="bi bi-check-circle-fill text-emerald-600" aria-hidden="true"></i>
                                    <span>Iconic Landmarks &amp; Guided Photo Stops</span>
                                </li>
                                @else
                                <li class="flex items-center gap-2">
                                    <i class="bi bi-check-circle-fill text-emerald-600" aria-hidden="true"></i>
                                    <span>{{ $tour->duration }} {{ __('ui.tour_glance.desert_experience') }}</span>
                                </li>
                                <li class="flex items-center gap-2">
                                    <i class="bi bi-check-circle-fill text-emerald-600" aria-hidden="true"></i>
                                    <span>{{ __('ui.tour_glance.luxury_transfers') }}</span>
                                </li>
                                <li class="flex items-center gap-2">
                                    <i class="bi bi-check-circle-fill text-emerald-600" aria-hidden="true"></i>
                                    <span>{{ __('ui.tour_glance.bbq_live_shows') }}</span>
                                </li>
                                @if(stripos($tier->name, 'quad') !== false || stripos($tier->name, 'buggy') !== false)
                                <li class="flex items-center gap-2 font-bold text-primary">
                                    <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                                    <span>{{ __('ui.tour_glance.self_drive_atv') }}</span>
                                </li>
                                @endif
                                @if(stripos($tier->name, 'vip') !== false || stripos($tier->name, 'private') !== false)
                                <li class="flex items-center gap-2 font-bold text-amber-600">
                                    <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                                    <span>{{ __('ui.tour_glance.vip_service') }}</span>
                                </li>
                                @endif
                                @endif
                            </ul>

                            <button type="button" class="w-full rounded-full py-2.5 text-xs sm:text-sm font-bold cursor-pointer transition-colors {{ $tier->is_popular ? 'btn-desert-animated text-white' : 'border border-primary text-primary hover:bg-primary hover:text-white' }}" data-action="open-booking" data-tour="{{ $tour->id }}" data-tier="{{ $tier->id }}" @click.prevent.stop="$store.modal.open('booking', { tourId: {{ $tour->id }}, tierId: {{ $tier->id }} })">
                                {{ __('ui.tour_glance.select_tier', ['tier' => $tier->name]) }}
                            </button>
                        </div>
                        @endforeach
                    </div>
                </div>
                @endif

                <!-- Detailed Side-by-Side Feature Inclusion Matrix -->
                @include('partials.tier-comparison-matrix')

                <!-- Contextual Cross-Tour Internal Links -->
                <div class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-xs mb-8">
                    <h2 class="text-sm font-bold text-slate-900 mb-3 flex items-center gap-2">
                        <i class="bi bi-compass text-primary" aria-hidden="true"></i>{{ __('ui.tour.similar_tours') }}
                    </h2>
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ localized_route('tours.buggy') }}" class="inline-flex items-center gap-1.5 bg-slate-50 hover:bg-white text-slate-700 hover:text-primary border border-slate-200 hover:border-primary rounded-full px-3.5 py-2.5 min-h-[44px] text-xs font-semibold transition-colors">
                            <i class="bi bi-truck text-primary" aria-hidden="true"></i>1000cc Dune Buggy Rental
                        </a>
                        <a href="{{ localized_route('tours.show', 'evening-desert-safari-dubai') }}" class="inline-flex items-center gap-1.5 bg-slate-50 hover:bg-white text-slate-700 hover:text-primary border border-slate-200 hover:border-primary rounded-full px-3.5 py-2.5 min-h-[44px] text-xs font-semibold transition-colors">
                            <i class="bi bi-sunset text-primary" aria-hidden="true"></i>Evening Desert Safari
                        </a>
                        <a href="{{ localized_route('tours.show', 'desert-safari-quad-biking-dubai') }}" class="inline-flex items-center gap-1.5 bg-slate-50 hover:bg-white text-slate-700 hover:text-primary border border-slate-200 hover:border-primary rounded-full px-3.5 py-2.5 min-h-[44px] text-xs font-semibold transition-colors">
                            <i class="bi bi-speedometer2 text-primary" aria-hidden="true"></i>Quad Biking Adventure
                        </a>
                        <a href="{{ localized_route('tours.show', 'dhow-cruise-catamaran-cruise-dinner-dubai') }}" class="inline-flex items-center gap-1.5 bg-slate-50 hover:bg-white text-slate-700 hover:text-primary border border-slate-200 hover:border-primary rounded-full px-3.5 py-2.5 min-h-[44px] text-xs font-semibold transition-colors">
                            <i class="bi bi-water text-primary" aria-hidden="true"></i>Marina Dhow Cruise Dinner
                        </a>
                        <a href="{{ localized_route('tours.show', 'abu-dhabi-city-tour-from-dubai') }}" class="inline-flex items-center gap-1.5 bg-slate-50 hover:bg-white text-slate-700 hover:text-primary border border-slate-200 hover:border-primary rounded-full px-3.5 py-2.5 min-h-[44px] text-xs font-semibold transition-colors">
                            <i class="bi bi-building text-primary" aria-hidden="true"></i>Abu Dhabi City Tour
                        </a>
                    </div>
                </div>
            </div>

            <!-- Sidebar (Right 4 Cols) -->
            <div class="lg:col-span-4">
                <div class="sticky top-24 space-y-6">
                    <!-- Booking Card -->
                    <div class="bg-white rounded-2xl p-6 shadow-xl border border-slate-200">
                        <div class="text-center pb-4 mb-4 border-b border-slate-200">
                            @if($activeTier)
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase bg-emerald-50 text-emerald-700 border border-emerald-200 mb-1.5">
                                <i class="bi bi-patch-check-fill text-emerald-600" aria-hidden="true"></i> Selected: {{ $activeTier->name }}
                            </span>
                            <div class="text-3xl font-black text-primary mt-0.5" data-aed="{{ $activePrice }}">{{ __('ui.common.aed') }} {{ number_format($activePrice) }}</div>
                            @if($activeOldPrice && $activeOldPrice > $activePrice)
                            <div class="text-xs text-slate-400 line-through mt-0.5" data-aed="{{ $activeOldPrice }}">{{ __('ui.common.aed') }} {{ number_format($activeOldPrice) }}</div>
                            @endif
                            <span class="text-[10px] text-slate-500 block mt-1"><i class="bi bi-shield-check text-emerald-600" aria-hidden="true"></i> Best Price Guaranteed • Includes 5% UAE VAT</span>
                            @else
                            <span class="text-[11px] uppercase font-bold text-slate-500 tracking-wider">{{ __('ui.common.starting_from') }}</span>
                            <div class="text-3xl font-black text-primary mt-0.5" data-aed="{{ $minPrice }}">{{ __('ui.common.aed') }} {{ number_format($minPrice) }}</div>
                            <span class="text-[10px] text-slate-500 block mt-1"><i class="bi bi-shield-check text-emerald-600" aria-hidden="true"></i> Includes 5% UAE VAT & Local Fees</span>
                            @endif
                        </div>

                        <!-- Urgency Widget -->
                        <div class="bg-amber-500/10 rounded-2xl p-3.5 mb-5 flex items-center gap-3 border border-amber-500/20">
                            <div class="w-9 h-9 rounded-full bg-amber-400 text-slate-950 flex items-center justify-center shrink-0">
                                <i class="bi bi-fire text-lg" aria-hidden="true"></i>
                            </div>
                            <div>
                                <div class="text-[10px] uppercase font-extrabold tracking-wider text-amber-800">{{ __('ui.tour_sidebar.high_demand') }}</div>
                                <div class="text-xs font-bold text-slate-800">{{ __('ui.tour_sidebar.booked_last_24h', ['count' => 14]) }}</div>
                            </div>
                        </div>

                        <!-- Package Selector -->
                        <div class="mb-5">
                            <p class="text-sm font-bold text-slate-900 mb-3 flex items-center gap-2">
                                <i class="bi bi-box-seam text-primary" aria-hidden="true"></i>{{ __('ui.tour_sidebar.select_package') }}
                            </p>
                            <div class="space-y-2.5">
                                @foreach($tour->tiers->sortBy('priority') as $tier)
                                @php
                                    $tPrice = $tier->pivot?->price ?? 0;
                                    $tOldPrice = $tier->pivot?->old_price ?? 0;
                                    $save = ($tOldPrice > 0 && $tOldPrice > $tPrice) ? ($tOldPrice - $tPrice) : 0;
                                    $isTierActive = ($activeTier && $tier->id === $activeTier->id);
                                @endphp
                                <div class="package-option p-3.5 border rounded-2xl relative cursor-pointer transition-all hover:shadow-xs {{ $isTierActive ? 'border-primary ring-2 ring-primary/20 bg-primary/5 shadow-xs' : ($tier->is_popular ? 'border-primary bg-primary/5' : 'border-slate-200 bg-white hover:border-slate-300') }}" data-action="open-booking" data-tour="{{ $tour->id }}" data-tier="{{ $tier->id }}" @click.stop="$store.modal.open('booking', { tourId: {{ $tour->id }}, tierId: {{ $tier->id }} })">
                                    @if($isTierActive)
                                    <span class="bg-emerald-600 text-white text-[9px] font-black uppercase tracking-wider rounded-full px-2 py-0.5 absolute top-2 end-2 flex items-center gap-1">
                                        <i class="bi bi-check2" aria-hidden="true"></i> Selected Option
                                    </span>
                                    @elseif($tier->is_popular)
                                    <span class="bg-primary text-white text-[9px] font-black uppercase tracking-wider rounded-full px-2 py-0.5 absolute top-2 end-2">{{ __('ui.tour_sidebar.popular_badge') }}</span>
                                    @endif
                                    <div class="flex justify-between items-start">
                                        <div class="pe-2">
                                            <div class="text-xs font-bold text-slate-900">{{ $tier->name }}</div>
                                            @if($tier->description)
                                            <span class="text-[11px] text-slate-500 line-clamp-1 mt-0.5 block">{{ $tier->description }}</span>
                                            @endif
                                        </div>
                                        @php
                                            $sPriceType = strtolower(trim((string) ($tier->pivot?->price_type ?? 'per person')));
                                            $sGuestCap = (int) ($tier->pivot?->guest_count ?? ($tier->guest_count ?? 1));
                                            $sUnitLabel = match (true) {
                                                $sPriceType === 'per tent' => 'Per Tent (' . max(2, $sGuestCap) . ' Guests)',
                                                $sPriceType === 'per buggy' => 'Per Buggy',
                                                in_array($sPriceType, ['per vehicle', 'per_vehicle', 'per car'], true) => 'Per Vehicle (Up to ' . max(1, $sGuestCap ?: 6) . ')',
                                                in_array($sPriceType, ['per group', 'per_group', 'per package'], true) => 'Per Group (Up to ' . max(1, $sGuestCap) . ')',
                                                default => 'Per Person',
                                            };
                                        @endphp
                                        <div class="text-end shrink-0 {{ ($tier->is_popular || $isTierActive) ? 'mt-4' : '' }}">
                                            @if($save)
                                            <span class="text-[10px] text-slate-400 line-through block" data-aed="{{ $tOldPrice }}">{{ __('ui.common.aed') }} {{ number_format($tOldPrice) }}</span>
                                            @endif
                                            <span class="text-sm font-bold text-primary block" data-aed="{{ $tPrice }}">{{ __('ui.common.aed') }} {{ number_format($tPrice) }}</span>
                                            <span class="text-[10px] text-slate-500 font-medium block">{{ $sUnitLabel }}</span>
                                        </div>
                                    </div>
                                </div>
                                @endforeach
                            </div>
                        </div>

                        <!-- Verified Operator Trust Box -->
                        <div class="bg-orange-50/60 border border-orange-200/80 rounded-2xl p-3 mb-5">
                            <div class="flex items-center justify-between gap-2 mb-1">
                                <div class="flex items-center gap-1.5 text-slate-800 font-bold text-xs">
                                    <i class="bi bi-shield-check text-emerald-600" aria-hidden="true"></i>
                                    <span>Instant Confirmation</span>
                                </div>
                                <span class="bg-emerald-600 text-white rounded-full px-2.5 py-0.5 text-[10px] font-bold">100% Guaranteed</span>
                            </div>
                            <div class="flex items-center gap-1.5 text-slate-500 text-[11px]">
                                <i class="bi bi-arrow-repeat text-primary" aria-hidden="true"></i>
                                <span>Free cancellation up to 24h before tour</span>
                            </div>
                        </div>

                        <!-- CTA Actions -->
                        <div class="space-y-2.5">
                            <button class="w-full btn-desert-animated text-base font-bold rounded-full py-3.5 text-white shadow-lg cursor-pointer" @click.prevent.stop="$store.modal.open('booking', { tourId: {{ $tour->id }}{{ $defaultTierId ? ', tierId: ' . $defaultTierId : '' }} })">
                                <i class="bi bi-calendar-check-fill me-2" aria-hidden="true"></i>{{ __('ui.common.book_online_now') }}
                            </button>
                            <button type="button" class="w-full border border-slate-300 hover:border-primary text-slate-700 hover:text-primary text-sm font-bold rounded-full py-2.5 transition-colors btn-toggle-compare cursor-pointer flex items-center justify-center gap-2" data-tour-id="{{ $tour->id }}">
                                <i class="bi bi-shuffle" aria-hidden="true"></i><span class="compare-btn-text">{{ __('ui.common.compare_this_safari') }}</span>
                            </button>
                            <a href="https://wa.me/{{ preg_replace('/[^0-9]/','',$settings['site_whatsapp'] ?? '971502456056') }}?text={{ urlencode('Hi! I want to book ' . $tour->name) }}" class="w-full btn-whatsapp-animated text-sm font-bold rounded-full py-3 text-white flex items-center justify-center gap-2 shadow-sm cursor-pointer" target="_blank" rel="noopener noreferrer" data-action="whatsapp" data-tour-name="{{ $tour->name }}">
                                <i class="bi bi-whatsapp text-lg" aria-hidden="true"></i>{{ __('ui.common.whatsapp_inquire') }}
                            </a>
                        </div>

                        <div class="mt-3 text-center">
                            <a href="{{ localized_route('tours.customizer') }}" class="text-xs text-slate-500 hover:text-primary font-bold inline-flex items-center gap-1 transition-colors">
                                <i class="bi bi-sliders text-amber-500" aria-hidden="true"></i> {{ __('ui.tour_sidebar.custom_safari_prompt') }}
                            </a>
                        </div>

                        <!-- Trust Callouts -->
                        <div class="grid grid-cols-3 gap-2 mt-5 pt-4 text-center border-t border-slate-200">
                            <div class="bg-slate-50 p-2 rounded-xl">
                                <i class="bi bi-lightning-charge-fill text-primary block mb-0.5 text-sm" aria-hidden="true"></i>
                                <span class="block font-bold text-slate-800 text-[10px]">{{ __('ui.tour_sidebar.instant_voucher') }}</span>
                            </div>
                            <div class="bg-slate-50 p-2 rounded-xl">
                                <span class="block mb-0.5 text-emerald-600 font-bold text-xs">24h</span>
                                <span class="block font-bold text-slate-800 text-[10px]">{{ __('ui.tour_sidebar.free_cancel_24h') }}</span>
                            </div>
                            <div class="bg-slate-50 p-2 rounded-xl">
                                <i class="bi bi-shield-check text-cyan-600 block mb-0.5 text-sm" aria-hidden="true"></i>
                                <span class="block font-bold text-slate-800 text-[10px]">{{ __('ui.tour_sidebar.ziina_verified') }}</span>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3 mt-4 text-center">
                            <div class="bg-slate-50 p-3 rounded-2xl border border-slate-200">
                                <i class="bi bi-clock-history text-primary block mb-1 text-lg" aria-hidden="true"></i>
                                <span class="text-slate-500 block text-[9px] uppercase font-bold tracking-wider">{{ __('ui.tour_sidebar.duration_label') }}</span>
                                <span class="font-bold text-xs text-slate-900">{{ $tour->duration }}</span>
                            </div>
                            <div class="bg-slate-50 p-3 rounded-2xl border border-slate-200">
                                <i class="bi bi-translate text-primary block mb-1 text-lg" aria-hidden="true"></i>
                                <span class="text-slate-500 block text-[9px] uppercase font-bold tracking-wider">{{ __('ui.tour_sidebar.languages_label') }}</span>
                                <span class="font-bold text-xs text-slate-900 truncate block">{{ $tour->languages }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Need Help Card (Dynamic CMS + Fallback) -->
                    @php
                        $cms = app(\App\Services\CmsContentService::class);
                        $needHelpTitle = $cms->getSectionTitle('tours_sidebar', 'need_help', __('ui.tour_sidebar.need_help'));
                        $needHelpDesc = $cms->getSectionSubtitle('tours_sidebar', 'need_help', __('ui.tour_sidebar.help_desc'));
                    @endphp
                    <div class="bg-slate-900 text-white rounded-2xl p-6 shadow-xl relative overflow-hidden">
                        <div class="relative z-10">
                            <p class="text-lg font-bold text-white mb-2">{{ $needHelpTitle }}</p>
                            <p class="text-xs text-slate-300 mb-4 leading-relaxed">{{ $needHelpDesc }}</p>
                            <a href="tel:{{ preg_replace('/[^0-9+]/','',$phoneVal) }}" class="flex items-center gap-3 text-white group">
                                <div class="w-10 h-10 rounded-full bg-primary text-white flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                                    <i class="bi bi-telephone-fill" aria-hidden="true"></i>
                                </div>
                                <div>
                                    <span class="block text-xs text-slate-400">{{ __('ui.tour_sidebar.call_us') }}</span>
                                    <span class="font-bold text-sm">{{ $phoneVal }}</span>
                                </div>
                            </a>
                        </div>
                        <div class="absolute inset-0 bg-gradient-to-br from-primary/20 to-transparent pointer-events-none"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ── Verified Guest Video Reviews for This Tour ────────────────────────────── -->
@if(!empty($tourVideoReviews) && count($tourVideoReviews) > 0)
<section class="py-12 sm:py-16 bg-white border-t border-slate-200" id="guest-video-reviews"
    x-data="{
        videos: @js($tourVideoReviews),
        activeVideo: null,
        modalOpen: false,
        openModal(v) {
            this.activeVideo = v;
            this.modalOpen = true;
            document.body.classList.add('overflow-hidden');
        },
        closeModal() {
            this.modalOpen = false;
            this.activeVideo = null;
            document.body.classList.remove('overflow-hidden');
        }
    }"
    @keydown.escape.window="closeModal()">

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-8">
            <div>
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-rose-50 text-rose-700 border border-rose-200 shadow-2xs mb-2">
                    <span class="w-2 h-2 rounded-full bg-rose-600 animate-ping"></span>
                    <span class="w-2 h-2 rounded-full bg-rose-600 -ml-3.5"></span>
                    <span>Verified Guest Experience Videos</span>
                </div>
                <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">
                    Guest Video Reviews: {{ $tour->name }}
                </h2>
                <p class="text-xs sm:text-sm text-slate-500 mt-1 max-w-2xl">
                    Real recorded feedback from travelers who booked and completed this specific tour with Captain Malik and our safari team.
                </p>
            </div>
            <a href="{{ localized_route('gallery.index', ['category' => 'videos']) }}" 
               class="btn-desert-animated rounded-full px-4 py-2 text-xs font-bold text-white shadow-xs inline-flex items-center gap-1.5 shrink-0">
                <i class="bi bi-camera-reels-fill" aria-hidden="true"></i> Watch All Guest Videos &rarr;
            </a>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
            @foreach($tourVideoReviews as $v)
                <div class="group relative bg-slate-900 rounded-2xl overflow-hidden shadow-md hover:shadow-xl transition-all duration-300 border border-slate-200 flex flex-col cursor-pointer"
                     @click="openModal(@js($v))">
                    
                    <div class="relative w-full aspect-16/10 overflow-hidden bg-slate-950">
                        <img src="{{ $v['poster_url'] ?? asset('images/video-posters/'.$v['poster_filename']) }}" 
                             alt="{{ $v['title'] }}" 
                             width="400"
                             height="250"
                             decoding="async"
                             class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500" 
                             loading="lazy">
                        
                        <div class="absolute inset-0 bg-slate-950/30 flex items-center justify-center group-hover:bg-slate-950/15 transition-colors">
                            <span class="w-11 h-11 rounded-full bg-primary/95 text-white flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                                <i class="bi bi-play-fill text-xl ml-0.5" aria-hidden="true"></i>
                            </span>
                        </div>

                        <!-- Duration Badge -->
                        <span class="absolute bottom-2 right-2 bg-slate-950/85 backdrop-blur-xs text-white text-[10px] font-mono font-bold px-2 py-0.5 rounded-md flex items-center gap-1 shadow-xs">
                            <i class="bi bi-clock-fill text-amber-400 text-[9px]" aria-hidden="true"></i>
                            <span>{{ sprintf('%02d:%02d', floor(($v['duration'] ?? 30) / 60), ($v['duration'] ?? 30) % 60) }}</span>
                        </span>

                        <!-- Country Badge -->
                        <span class="absolute top-2 left-2 bg-slate-900/80 backdrop-blur-xs text-white text-[10px] font-bold px-2 py-0.5 rounded-full flex items-center gap-1 border border-white/10">
                            <i class="bi bi-geo-alt-fill text-amber-400 text-[9px]" aria-hidden="true"></i>
                            <span>{{ $v['reviewer_country'] ?? 'UAE' }}</span>
                        </span>
                    </div>

                    <div class="p-3.5 bg-white flex flex-col flex-grow border-t border-slate-100">
                        <div class="flex items-center justify-between gap-1 mb-1.5">
                            <span class="font-bold text-slate-900 text-xs truncate">{{ $v['reviewer_name'] }}</span>
                            <div class="flex items-center text-amber-400 text-[10px]">
                                <i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i>
                            </div>
                        </div>
                        <p class="text-slate-600 text-xs line-clamp-2 italic leading-relaxed">
                            &ldquo;{{ $v['caption'] ?: $v['transcript'] }}&rdquo;
                        </p>
                        <div class="mt-2 text-primary font-bold text-[11px] flex items-center gap-1 group-hover:underline">
                            <i class="bi bi-play-circle text-xs" aria-hidden="true"></i> Watch Full Review
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <!-- Tour Video Modal Player -->
    <div x-show="modalOpen" 
         x-cloak 
         class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 select-none bg-slate-950/90 backdrop-blur-md"
         role="dialog" 
         aria-modal="true"
         @click="closeModal()">
        
        <div class="relative z-20 w-full max-w-4xl bg-slate-900 rounded-3xl overflow-hidden border border-white/10 shadow-2xl flex flex-col md:flex-row" 
             @click.stop>
            
            <div class="relative md:w-3/5 bg-black flex items-center justify-center aspect-16/9 md:aspect-auto min-h-[280px] sm:min-h-[380px]">
                <template x-if="activeVideo">
                    <video :src="activeVideo.url" controls autoplay playsinline crossorigin="anonymous" class="w-full h-full object-contain max-h-[75vh]">
                        <track kind="captions" srclang="en" label="English" :src="activeVideo.captions_url || ('/video-captions/' + encodeURIComponent(activeVideo.id || '') + '.vtt')" default>
                    </video>
                </template>
            </div>

            <div class="md:w-2/5 p-5 sm:p-6 bg-slate-900 text-white flex flex-col justify-between overflow-y-auto max-h-[40vh] md:max-h-[75vh]">
                <div>
                    <div class="flex items-center justify-between pb-3 mb-3 border-b border-white/10">
                        <div>
                            <span class="text-xs font-bold text-amber-400" x-text="activeVideo ? activeVideo.reviewer_name : ''"></span>
                            <div class="text-[11px] text-white/60 flex items-center gap-1 mt-0.5">
                                <i class="bi bi-geo-alt-fill text-amber-400" aria-hidden="true"></i>
                                <span x-text="activeVideo ? activeVideo.reviewer_country : 'UAE'"></span>
                                <span class="text-white/40">•</span>
                                <span class="text-emerald-400 font-semibold">Verified Guest</span>
                            </div>
                        </div>
                        <button type="button" @click="closeModal()" aria-label="{{ __('ui.common.close') ?? 'Close video preview' }}" class="w-8 h-8 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center transition-colors">
                            <i class="bi bi-x-lg text-xs" aria-hidden="true"></i>
                        </button>
                    </div>

                    <p class="font-bold text-base text-white mb-2 leading-snug" x-text="activeVideo ? activeVideo.title : ''"></p>

                    <div class="flex items-center gap-1 text-amber-400 text-xs mb-3">
                        <i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i>
                        <span class="text-white/80 font-bold ml-1 text-xs">5.0 Star Rating</span>
                    </div>

                    <div class="p-3 bg-slate-800/90 rounded-2xl border border-white/10 text-xs mb-4">
                        <div class="font-bold text-amber-400 mb-1 flex items-center gap-1.5">
                            <i class="bi bi-chat-quote-fill" aria-hidden="true"></i> Spoken Customer Review:
                        </div>
                        <p class="text-slate-200 italic leading-relaxed" x-text="activeVideo ? ('&ldquo;' + (activeVideo.transcript || activeVideo.caption) + '&rdquo;') : ''"></p>
                    </div>
                </div>

                <div class="pt-4 border-t border-white/10">
                    <button type="button" @click="closeModal(); $store.modal.open('booking', { tourId: {{ $tour->id }} })" class="btn-desert-animated w-full py-2.5 px-4 rounded-xl font-bold text-xs text-white shadow-md flex items-center justify-center gap-2 cursor-pointer">
                        <i class="bi bi-calendar-check-fill" aria-hidden="true"></i>
                        <span>Book This Tour Now</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

</section>
@endif

<!-- ── Tour Guest Photos & Experience Media Gallery ───────────────────────────── -->
@if(!empty($tourGalleryItems) && count($tourGalleryItems) > 0)
<section class="py-10 sm:py-14 bg-slate-900 text-white relative overflow-hidden" 
    id="tour-gallery"
    x-data="{
        items: @js($tourGalleryItems),
        reportedBroken: {},
        activeItem: null,
        lightboxOpen: false,
        currentIndex: 0,
        touchStartX: 0,
        openLightbox(item) {
            this.currentIndex = this.items.findIndex(i => i.id === item.id);
            if (this.currentIndex === -1) this.currentIndex = 0;
            this.activeItem = this.items[this.currentIndex] || item;
            this.lightboxOpen = true;
            document.body.classList.add('overflow-hidden');
        },
        closeLightbox() {
            this.lightboxOpen = false;
            this.activeItem = null;
            document.body.classList.remove('overflow-hidden');
        },
        nextItem() {
            if (!this.items.length) {
                this.closeLightbox();
                return;
            }
            this.currentIndex = (this.currentIndex + 1) % this.items.length;
            this.activeItem = this.items[this.currentIndex];
        },
        prevItem() {
            if (!this.items.length) {
                this.closeLightbox();
                return;
            }
            this.currentIndex = (this.currentIndex - 1 + this.items.length) % this.items.length;
            this.activeItem = this.items[this.currentIndex];
        },
        reportBrokenLink(url, cardElement) {
            if (!url) return;
            this.items = this.items.filter(i => i.url !== url && i.thumbnail_url !== url);
            if (cardElement) { cardElement.remove(); }
            if (this.lightboxOpen) {
                if (!this.items.length) {
                    this.closeLightbox();
                } else {
                    this.currentIndex = this.currentIndex % this.items.length;
                    this.activeItem = this.items[this.currentIndex];
                }
            }
            if (this.reportedBroken[url]) return;
            this.reportedBroken[url] = true;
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

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-end gap-4 mb-6 pb-4 border-b border-white/10">
            <div>
                <h2 class="text-2xl sm:text-3xl font-extrabold text-white tracking-tight">Photos and Videos from This Safari</h2>
            </div>
            <a href="{{ localized_route('gallery.index') }}" class="btn-desert-animated rounded-full px-4 py-2 text-xs font-bold text-white shadow-xs inline-flex items-center gap-1.5 shrink-0">
                <i class="bi bi-images" aria-hidden="true"></i> View Full Gallery &rarr;
            </a>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 sm:gap-4">
            <template x-for="item in items" :key="item.id">
                <div class="tour-gallery-card group relative bg-slate-950 rounded-2xl overflow-hidden shadow-md border border-white/10 cursor-pointer aspect-4/3"
                     @click="openLightbox(item)">
                    <template x-if="item.type === 'video'">
                        <div class="relative w-full h-full flex items-center justify-center">
                            <img :src="item.thumbnail_url" 
                                 :alt="item.review_title || 'Guest Safari Video'" 
                                 width="400"
                                 height="300"
                                 class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500" 
                                 loading="lazy"
                                 referrerpolicy="no-referrer"
                                 x-on:error="reportBrokenLink(item.url, $el.closest('.tour-gallery-card'))">
                            <div class="absolute inset-0 bg-slate-950/40 flex items-center justify-center group-hover:bg-slate-950/20 transition-colors">
                                <span class="w-9 h-9 rounded-full bg-primary text-white flex items-center justify-center shadow-lg">
                                    <i class="bi bi-play-fill text-lg ml-0.5" aria-hidden="true"></i>
                                </span>
                            </div>
                        </div>
                    </template>
                    <template x-if="item.type !== 'video'">
                        <img :src="item.url" 
                             :alt="item.alt || item.review_title || 'Guest Safari Photo'" 
                             :title="item.title || item.review_title"
                             width="400"
                             height="300"
                             class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500" 
                             loading="lazy"
                             referrerpolicy="no-referrer"
                             x-on:error="reportBrokenLink(item.url, $el.closest('.tour-gallery-card'))">
                    </template>

                    <!-- Top Pill -->
                    <div class="absolute top-2 inset-x-2 flex items-center justify-between pointer-events-none">
                        <template x-if="item.source === 'ddt'">
                            <span class="bg-gradient-to-r from-amber-500 to-orange-500 text-white text-[10px] font-bold px-2 py-0.5 rounded-full flex items-center gap-1 shadow-2xs">
                                <i class="bi bi-camera-fill text-[9px] text-white" aria-hidden="true"></i> DDT Moments
                            </span>
                        </template>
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
                        <template x-if="item.source !== 'google' && item.source !== 'tripadvisor' && item.source !== 'ddt'">
                            <span class="bg-amber-500 text-white text-[10px] font-bold px-2 py-0.5 rounded-full flex items-center gap-1 shadow-2xs">
                                Verified
                            </span>
                        </template>
                        <span class="bg-slate-950/80 text-amber-400 text-[10px] font-bold px-2 py-0.5 rounded-full flex items-center gap-0.5">
                            <i class="bi bi-star-fill text-[9px]" aria-hidden="true"></i> 5.0
                        </span>
                    </div>

                    <!-- Bottom Overlay -->
                    <div class="absolute inset-0 bg-gradient-to-t from-slate-950/90 via-slate-950/20 to-transparent opacity-0 group-hover:opacity-100 transition-opacity flex flex-col justify-end p-2.5">
                        <span class="text-white text-xs font-bold truncate" x-text="item.reviewer_name"></span>
                        <p class="text-white/80 text-[10px] line-clamp-1" x-text="item.review_text"></p>
                    </div>
                </div>
            </template>
        </div>
    </div>

    <!-- Tour Lightbox Modal -->
    <div x-show="lightboxOpen" 
         x-cloak 
         class="fixed inset-0 z-50 flex items-center justify-center p-2 sm:p-4 select-none"
         x-transition:enter="ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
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
                class="absolute top-4 right-4 sm:top-6 sm:right-6 z-50 w-11 h-11 rounded-full bg-white/10 hover:bg-white/25 text-white flex items-center justify-center transition-all cursor-pointer border border-white/20 shadow-lg hover:scale-105 active:scale-95">
            <i class="bi bi-x-lg text-lg" aria-hidden="true"></i>
            <span class="sr-only">Close</span>
        </button>

        <!-- Previous Button -->
        <button type="button" 
                @click.stop="prevItem()" 
                class="absolute left-2 sm:left-6 top-1/2 -translate-y-1/2 z-50 w-11 h-11 sm:w-12 sm:h-12 rounded-full bg-white/10 hover:bg-white/25 text-white flex items-center justify-center transition-all cursor-pointer border border-white/20 shadow-lg hover:scale-105 active:scale-95">
            <i class="bi bi-chevron-left text-xl" aria-hidden="true"></i>
            <span class="sr-only">Previous</span>
        </button>

        <!-- Next Button -->
        <button type="button" 
                @click.stop="nextItem()" 
                class="absolute right-2 sm:right-6 top-1/2 -translate-y-1/2 z-50 w-11 h-11 sm:w-12 sm:h-12 rounded-full bg-white/10 hover:bg-white/25 text-white flex items-center justify-center transition-all cursor-pointer border border-white/20 shadow-lg hover:scale-105 active:scale-95">
            <i class="bi bi-chevron-right text-xl" aria-hidden="true"></i>
            <span class="sr-only">Next</span>
        </button>

        <!-- Modal Content Container -->
        <div class="relative z-20 w-full max-w-5xl max-h-[92vh] flex flex-col lg:flex-row bg-slate-900 rounded-3xl overflow-hidden border border-white/10 shadow-2xl" 
             @click.stop>

            <div class="relative lg:w-3/5 bg-black flex items-center justify-center min-h-[300px] sm:min-h-[420px] max-h-[60vh] lg:max-h-[85vh] p-2">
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
                         x-on:error="reportBrokenLink(activeItem.url)">
                </template>
            </div>

            <div class="lg:w-2/5 p-5 sm:p-6 bg-slate-900 text-white flex flex-col justify-between overflow-y-auto max-h-[40vh] lg:max-h-[85vh]">
                <div>
                    <div class="flex items-center justify-between gap-3 mb-4 pb-4 border-b border-white/10">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-full bg-primary/20 text-primary border border-primary/30 flex items-center justify-center font-black text-sm shrink-0">
                                <span x-text="activeItem && activeItem.reviewer_name ? activeItem.reviewer_name.charAt(0).toUpperCase() : 'T'"></span>
                            </div>
                            <div>
                                <p class="font-bold text-white text-sm sm:text-base leading-tight" x-text="activeItem ? activeItem.reviewer_name : 'Verified Guest'"></p>
                                <div class="flex items-center gap-1.5 mt-0.5">
                                    <template x-if="activeItem && activeItem.source === 'google'">
                                        <span class="text-blue-400 font-bold text-xs inline-flex items-center gap-1">
                                            <img src="{{ asset('images/Google-G.avif') }}" alt="Google" class="w-3 h-3 inline-block" width="12" height="12" onerror="this.onerror=null;this.src='{{ asset('images/google.svg') }}'"> Google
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

                    <template x-if="activeItem && activeItem.review_title">
                        <p class="text-base sm:text-lg font-bold text-white mb-2 leading-snug" x-text="activeItem.review_title"></p>
                    </template>
                    <p class="text-white/80 text-xs sm:text-sm leading-relaxed mb-6 whitespace-pre-line" x-text="activeItem ? (activeItem.full_review_text || activeItem.review_text) : ''"></p>
                </div>

                <div class="pt-4 border-t border-white/10 space-y-3">
                    <button type="button" 
                            class="btn-desert-animated w-full py-3 px-4 rounded-xl font-bold text-sm text-white shadow-lg flex items-center justify-center gap-2 cursor-pointer"
                            @click="closeLightbox(); $store.modal.open('booking', { tourId: {{ $tour->id }} });">
                        <i class="bi bi-calendar-check-fill text-base" aria-hidden="true"></i>
                        <span>Book This Experience Now</span>
                    </button>
                    <a href="{{ localized_route('gallery.index') }}" class="w-full py-2.5 px-4 rounded-xl font-bold text-xs text-center text-white/80 hover:text-white bg-white/10 hover:bg-white/20 transition-colors block">
                        Browse More Guest Photos & Videos &rarr;
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>
@endif

<!-- ── Verified Guest Reviews & Traveler Photos Section ───────────────────────────── -->
<section class="py-12 sm:py-16 bg-slate-50 border-t border-b border-slate-200" id="guest-reviews">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        @php
            $cms = app(\App\Services\CmsContentService::class);
            $reviewsTitle = $cms->getSectionTitle('home', 'reviews', __('ui.reviews_section.title'));
            $reviewsSubtitle = $cms->getSectionSubtitle('home', 'reviews', __('ui.reviews_section.subtitle'));
        @endphp
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-8 pb-4 border-b border-slate-200">
            <div>
                <div class="flex items-center gap-2 mb-1.5">
                    <span class="bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-full px-3 py-0.5 text-xs font-bold inline-flex items-center gap-1">
                        <i class="bi bi-patch-check-fill text-emerald-500" aria-hidden="true"></i> {{ __('ui.reviews_section.verified_feedback') }}
                    </span>
                    <span class="text-slate-400 text-xs">• {{ __('ui.reviews_section.det_license', ['license' => '1430583']) }}</span>
                </div>
                <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900">{{ $reviewsTitle }}</h2>
                <p class="text-slate-600 text-xs sm:text-sm mt-0.5">{{ $reviewsSubtitle }}</p>
            </div>
            <div class="flex flex-wrap gap-2.5">
                <button type="button" class="border border-slate-300 hover:border-primary text-slate-700 hover:text-primary rounded-full px-4 py-2 text-xs font-bold cursor-pointer btn-toggle-compare inline-flex items-center gap-1.5 transition-colors" data-tour-id="{{ $tour->id }}">
                    <i class="bi bi-shuffle" aria-hidden="true"></i> {{ __('ui.reviews_section.compare_safaris') }}
                </button>
                <a href="{{ localized_route('review.rate', ['ref' => 'guest']) }}" class="btn-desert-animated rounded-full px-5 py-2 text-xs font-bold text-white shadow-sm inline-flex items-center gap-1.5">
                    <i class="bi bi-camera-fill" aria-hidden="true"></i> {{ __('ui.reviews_section.submit_review') }}
                </a>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            @forelse($approvedReviews as $rev)
            @php
                $avatar = !empty($rev->reviewer_avatar_url) ? (str_starts_with($rev->reviewer_avatar_url, 'http') ? $rev->reviewer_avatar_url : asset($rev->reviewer_avatar_url)) : asset('images/avatar-default.svg');
                $rating = (float) ($rev->rating ?? 5.0);
                $fullStars = (int) floor($rating);
                $hasHalf = ($rating - $fullStars) >= 0.3 && ($rating - $fullStars) <= 0.7;
            @endphp
            <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs hover:shadow-md transition-shadow flex flex-col h-full">
                <div class="flex justify-between items-start mb-3">
                    <div class="flex items-center gap-3">
                        <img src="{{ $avatar }}" width="44" height="44" loading="lazy" alt="{{ $rev->reviewer_name }}" class="w-11 h-11 rounded-full object-cover shadow-xs shrink-0" referrerpolicy="no-referrer" onerror="this.onerror=null;this.src='{{ asset('images/avatar-default.svg') }}'">
                        <div>
                            <p class="font-bold text-slate-900 text-sm mb-0.5">{{ $rev->reviewer_name }}</p>
                        </div>
                    </div>
                    <div class="text-amber-400 text-xs flex gap-0.5">
                        @for($i = 0; $i < 5; $i++)
                            @if($i < $fullStars)
                                <i class="bi bi-star-fill" aria-hidden="true"></i>
                            @elseif($hasHalf && $i === $fullStars)
                                <i class="bi bi-star-half" aria-hidden="true"></i>
                            @else
                                <i class="bi bi-star text-slate-300" aria-hidden="true"></i>
                            @endif
                        @endfor
                    </div>
                </div>

                @if($rev->review_title)
                <p class="font-bold text-slate-900 text-sm mb-2">"{{ $rev->review_title }}"</p>
                @endif

                <p class="text-slate-600 text-xs sm:text-sm mb-4 flex-grow leading-relaxed">
                    {{ Str::limit($rev->review_text, 180) }}
                </p>

                @if(!empty($rev->photos) && is_array($rev->photos) && count($rev->photos) > 0)
                <!-- Guest Uploaded Photo Strip -->
                <div class="mb-4 pt-3 border-t border-slate-200">
                    <span class="text-slate-500 block mb-2 text-[10px] uppercase font-bold tracking-wider">{{ __('ui.reviews_section.guest_photos') }}</span>
                    <div class="flex gap-2">
                        @foreach(array_slice($rev->photos, 0, 3) as $photo)
                        @php $photoPath = is_array($photo) ? ($photo['url'] ?? '') : (string) $photo; @endphp
                        @continue($photoPath === '')
                        @php $photoUrl = str_starts_with($photoPath, 'http') ? $photoPath : asset($photoPath); @endphp
                        <a href="{{ $photoUrl }}" target="_blank" rel="noopener noreferrer" class="w-14 h-14 rounded-xl overflow-hidden shadow-xs border border-slate-200 shrink-0">
                            <img src="{{ $photoUrl }}" width="56" height="56" loading="lazy" alt="Verified traveler photo from {{ $tour->name }}" class="w-full h-full object-cover">
                        </a>
                        @endforeach
                    </div>
                </div>
                @endif

                <div class="flex justify-between items-center mt-auto pt-3 border-t border-slate-200 text-[11px] text-slate-500">
                    <span><i class="bi bi-calendar3 me-1" aria-hidden="true"></i>{{ $rev->published_date ? \Carbon\Carbon::parse($rev->published_date)->format('M d, Y') : __('ui.reviews_section.recent_guest') }}</span>
                </div>
            </div>
            @empty
            <div class="col-span-3 text-center py-8 text-slate-500">
                <p class="mb-3 text-sm">{{ __('ui.reviews_section.first_review_prompt') }}</p>
                <a href="{{ localized_route('review.rate', ['ref' => 'guest']) }}" class="btn-desert-animated rounded-full px-6 py-2.5 font-bold text-white text-xs inline-flex items-center gap-2 shadow-md">
                    <i class="bi bi-star-fill" aria-hidden="true"></i> {{ __('ui.reviews_section.submit_guest_review') }}
                </a>
            </div>
            @endforelse
        </div>
    </div>
</section>

<!-- You Might Also Like Section -->
@if($relatedTours->count())
<section class="py-12 sm:py-16 pb-28 lg:pb-16 bg-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between items-center mb-8">
            <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 flex items-center gap-3">
                <span class="w-10 h-10 rounded-xl bg-primary/10 text-primary flex items-center justify-center text-lg"><i class="bi bi-compass" aria-hidden="true"></i></span>
                <span>{{ __('ui.reviews_section.you_might_also_like') }}</span>
            </h2>
            <a href="{{ localized_route('tours.index') }}" class="text-sm font-bold text-primary hover:text-primary-hover inline-flex items-center gap-1">
                <span>{{ __('ui.common.view_all_tours') }}</span>
                <i class="bi bi-arrow-right rtl:rotate-180" aria-hidden="true"></i>
            </a>
        </div>

        <div class="flex sm:grid sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6 overflow-x-auto sm:overflow-x-visible no-scrollbar -mx-4 px-4 sm:mx-0 sm:px-0 snap-x pb-2">
            @foreach($relatedTours as $t)
            @php $minPriceRel = $t->tiers->min('pivot.price') ?? 0; @endphp
            <article class="bg-white rounded-2xl overflow-hidden shadow-xs hover:shadow-xl transition-all duration-300 border border-slate-200 hover:border-slate-300 flex flex-col h-full group w-[280px] sm:w-auto shrink-0 snap-start">
                <a href="{{ localized_route('tours.show', $t->slug) }}" class="flex flex-col h-full text-inherit">
                    @include('partials.tour-card-slider', ['tour' => $t, 'categoryName' => $t->category ? $t->category->name : 'Tour'])
                    <div class="p-5 flex flex-col flex-grow">
                        <div class="flex justify-between items-center text-xs mb-2">
                            <div class="text-slate-500 inline-flex items-center gap-1">
                                <i class="bi bi-clock" aria-hidden="true"></i>{{ $t->duration }}
                            </div>
                            <div class="text-amber-500 font-bold inline-flex items-center gap-1">
                                <i class="bi bi-star-fill" aria-hidden="true"></i>{{ $t->rating }}
                            </div>
                        </div>
                        <h3 class="text-base font-bold text-slate-900 mb-3 line-clamp-2 group-hover:text-primary transition-colors leading-snug">{{ $t->name }}</h3>
                        <div class="flex justify-between items-end mt-auto pt-3 border-t border-slate-200">
                            <div>
                                <span class="block text-[10px] uppercase font-bold text-slate-500">{{ __('ui.common.starting_from') }}</span>
                                <span class="text-lg font-black text-primary" data-aed="{{ $minPriceRel }}">{{ __('ui.common.aed') }} {{ number_format($minPriceRel) }}</span>
                            </div>
                            <div class="flex items-center gap-2">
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
    </div>
</section>
@endif

<!-- Mobile Book Bar Sticky bottom (visible on screens below lg) -->
<div x-data x-show="!$store.modal.active && !$store.mobileNav.open" x-cloak class="mobile-sticky-bar fixed bottom-0 inset-x-0 bg-white/95 backdrop-blur-md px-4 py-3 border-t border-slate-200 shadow-2xl lg:hidden flex items-center justify-between z-40 pb-safe" style="padding-bottom: max(0.75rem, env(safe-area-inset-bottom, 0.75rem));">
    <div>
        @if($activeTier)
        <span class="text-emerald-700 block text-xs uppercase font-extrabold tracking-wider truncate max-w-[150px]">{{ $activeTier->name }}</span>
        <div class="text-xl font-black text-primary" data-aed="{{ $activePrice }}">{{ __('ui.common.aed') }} {{ number_format($activePrice) }}</div>
        @else
        <span class="text-slate-600 block text-xs uppercase font-bold tracking-wider">{{ __('ui.common.starting_from') }}</span>
        <div class="text-xl font-black text-primary" data-aed="{{ $minPrice }}">{{ __('ui.common.aed') }} {{ number_format($minPrice) }}</div>
        @endif
    </div>
    <div class="flex items-center gap-2">
        <button type="button" class="border border-slate-300 text-slate-700 text-xs font-bold rounded-full px-3.5 py-2 btn-toggle-compare whitespace-nowrap cursor-pointer inline-flex items-center justify-center gap-1 min-h-[44px] h-11" data-tour-id="{{ $tour->id }}">
            <i class="bi bi-shuffle" aria-hidden="true"></i><span class="compare-btn-text hidden sm:inline">{{ __('ui.common.compare') }}</span>
        </button>
        <button class="btn-desert-animated text-xs sm:text-sm font-bold text-white rounded-full px-5 py-2.5 shadow-md whitespace-nowrap cursor-pointer inline-flex items-center justify-center gap-1.5 min-h-[44px] h-11" data-action="open-booking" data-tour="{{ $tour->id }}" data-tier="{{ $defaultTierId }}" @click.prevent.stop="$store.modal.open('booking', { tourId: {{ $tour->id }}{{ $defaultTierId ? ', tierId: ' . $defaultTierId : '' }} })">
            <i class="bi bi-calendar-check-fill" aria-hidden="true"></i>{{ __('ui.common.book_now') }}
        </button>
    </div>
</div>

@endsection
