@php
    $cardImages = $tour->getImageList();
    $cardVideoCount = count($tour->getVideoList());
    $aspect = $aspectClass ?? 'aspect-[16/10]';
    $catName = $categoryName ?? ($tour->category ? $tour->category->name : null);
    $bestseller = $isBestseller ?? $tour->is_bestseller;
    $featured = $isFeatured ?? $tour->is_featured;
    $totalCount = count($cardImages);
@endphp

<div class="relative overflow-hidden {{ $aspect }} w-full select-none"
     @if($totalCount >= 2)
     x-data="{
         activeIdx: 0,
         count: {{ min($totalCount, 6) }},
         extraSlides: @js(array_values(array_slice($cardImages, 1, 5))),
         hasInteracted: false,
         startX: 0,
         prev(e) { if (e) { e.preventDefault(); e.stopPropagation(); } this.hasInteracted = true; this.activeIdx = (this.activeIdx - 1 + this.count) % this.count; },
         next(e) { if (e) { e.preventDefault(); e.stopPropagation(); } this.hasInteracted = true; this.activeIdx = (this.activeIdx + 1) % this.count; },
         go(idx, e) { if (e) { e.preventDefault(); e.stopPropagation(); } this.hasInteracted = true; this.activeIdx = idx; },
         touchStart(e) { this.hasInteracted = true; this.startX = e.changedTouches[0].screenX; },
         touchEnd(e) {
             const rawDiff = e.changedTouches[0].screenX - this.startX;
             const diff = document.documentElement.dir === 'rtl' ? -rawDiff : rawDiff;
             if (diff > 40) { this.prev(e); }
             else if (diff < -40) { this.next(e); }
         }
     }"
     @mouseenter.once="hasInteracted = true"
     @touchstart.passive="touchStart($event)"
     @touchend.passive="touchEnd($event)"
     @endif>

    <!-- Images / Slides (Primary hero image in SSR; secondary slides lazy-mounted on interaction to minimize DOM nodes) -->
    <div class="w-full h-full relative">
        @if($totalCount > 0)
            <img src="{{ $cardImages[0] }}"
                 width="400" height="250"
                 alt="{{ $tour->name }} Dubai Desert Safari photo 1"
                 loading="lazy"
                 decoding="async"
                 class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-opacity duration-300 ease-out"
                 @if($totalCount >= 2)
                 :style="activeIdx === 0 ? 'opacity: 1; z-index: 10; pointer-events: auto;' : 'opacity: 0; z-index: 1; pointer-events: none;'"
                 @endif
                 style="opacity: 1; z-index: 10; pointer-events: auto;">
        @endif
        @if($totalCount >= 2)
            <template x-if="hasInteracted">
                <div class="contents">
                    <template x-for="(imgUrl, offset) in extraSlides" :key="offset">
                        <img :src="imgUrl"
                             width="400" height="250"
                             :alt="@js($tour->name . ' Dubai Desert Safari photo ') + (offset + 2)"
                             loading="lazy"
                             decoding="async"
                             class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-opacity duration-300 ease-out"
                             :style="activeIdx === (offset + 1) ? 'opacity: 1; z-index: 10; pointer-events: auto;' : 'opacity: 0; z-index: 1; pointer-events: none;'"
                             style="opacity: 0; z-index: 1; pointer-events: none;">
                    </template>
                </div>
            </template>
        @endif
    </div>

    <!-- Top Badges -->
    <div class="absolute top-3 inset-x-3 flex items-center justify-between z-20 pointer-events-none">
        <div>
            @if($bestseller)
                <span class="bg-primary-accessible text-white text-xs font-bold px-3 py-1 rounded-full shadow-md inline-flex items-center gap-1">
                    <i class="bi bi-fire text-amber-200" aria-hidden="true"></i>{{ __('ui.home_popular.bestseller') }}
                </span>
            @elseif($featured)
                <span class="bg-emerald-600 text-white text-xs font-bold px-3 py-1 rounded-full shadow-md inline-flex items-center gap-1">
                    <i class="bi bi-award" aria-hidden="true"></i>{{ __('ui.common.featured') }}
                </span>
            @endif
        </div>
        @if($catName)
            <span class="glass-dark text-white text-xs font-semibold px-2.5 py-1 rounded-full inline-flex items-center gap-1 shadow-2xs">
                <i class="bi bi-tag-fill text-primary" aria-hidden="true"></i>{{ $catName }}
            </span>
        @endif
    </div>

    <!-- Bottom Vignette -->
    <div class="absolute bottom-0 inset-x-0 h-16 bg-gradient-to-t from-black/70 via-black/25 to-transparent z-10 pointer-events-none"></div>

    @if($totalCount >= 2)
        <!-- Slider Navigation Arrows (Previous / Next, >= 44x44px touch targets) -->
        <button type="button"
                @click.prevent.stop="prev($event)"
                aria-label="Previous image"
                class="absolute start-2 top-1/2 -translate-y-1/2 z-20 w-11 h-11 sm:w-9 sm:h-9 rounded-full bg-slate-950/70 hover:bg-primary text-white flex items-center justify-center opacity-90 sm:opacity-0 group-hover:opacity-100 transition-all duration-200 shadow-md backdrop-blur-xs cursor-pointer focus:outline-hidden hover:scale-105 active:scale-95">
            <i class="bi bi-chevron-left text-sm rtl:rotate-180" aria-hidden="true"></i>
        </button>
        <button type="button"
                @click.prevent.stop="next($event)"
                aria-label="Next image"
                class="absolute end-2 top-1/2 -translate-y-1/2 z-20 w-11 h-11 sm:w-9 sm:h-9 rounded-full bg-slate-950/70 hover:bg-primary text-white flex items-center justify-center opacity-90 sm:opacity-0 group-hover:opacity-100 transition-all duration-200 shadow-md backdrop-blur-xs cursor-pointer focus:outline-hidden hover:scale-105 active:scale-95">
            <i class="bi bi-chevron-right text-sm rtl:rotate-180" aria-hidden="true"></i>
        </button>

        <!-- Bottom Controls: Compact Counter Badge (Avoids tiny sub-44px dot spam) -->
        <div class="absolute bottom-2.5 inset-x-3 z-20 flex items-center justify-between pointer-events-none">
            <span class="bg-black/65 backdrop-blur-xs text-white text-xs font-bold px-2.5 py-0.5 rounded-full inline-flex items-center gap-1 shadow-2xs">
                <i class="bi bi-camera-fill text-amber-400" aria-hidden="true"></i>
                <span x-text="(activeIdx + 1) + '/{{ min($totalCount, 6) }}'">1/{{ min($totalCount, 6) }}</span>
            </span>
            @if($cardVideoCount > 0)
                <span class="bg-black/70 backdrop-blur-xs text-white text-xs font-bold px-2.5 py-0.5 rounded-full inline-flex items-center gap-1 shadow-2xs">
                    <i class="bi bi-play-circle-fill text-amber-400" aria-hidden="true"></i>
                    <span>{{ $cardVideoCount }} {{ \Illuminate\Support\Str::plural('Video', $cardVideoCount) }}</span>
                </span>
            @endif
        </div>
    @endif
</div>
