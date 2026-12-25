<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\Tour;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class FrontendLayoutDataService
{
    protected ?int $activeRequestId = null;

    /**
     * @var array<string, mixed>
     */
    protected array $requestMemo = [];

    /**
     * Memoize computed data per HTTP request object so multiple views rendered in one
     * request share a single computation, while multiple $this->get(...) calls inside
     * a single PHPUnit test method automatically reset cleanly on each new Request.
     */
    protected function memo(string $key, callable $callback): mixed
    {
        $currentRequestId = app()->bound('request') ? spl_object_id(app('request')) : null;
        if ($currentRequestId === null) {
            return $callback();
        }

        if ($this->activeRequestId !== $currentRequestId) {
            $this->activeRequestId = $currentRequestId;
            $this->requestMemo = [];
        }

        $memoKey = $key.':'.app()->getLocale();
        if (! array_key_exists($memoKey, $this->requestMemo)) {
            $this->requestMemo[$memoKey] = $callback();
        }

        return $this->requestMemo[$memoKey];
    }

    /**
     * Cache across requests in production while bypassing cross-request cache persistence
     * inside PHPUnit unit/feature tests so direct DB/model mutations are never stale.
     */
    protected function rememberCache(string $cacheKey, int $ttlSeconds, callable $callback): mixed
    {
        if (app()->runningUnitTests()) {
            return $callback();
        }

        try {
            return Cache::remember($cacheKey, $ttlSeconds, $callback);
        } catch (\Throwable) {
            return $callback();
        }
    }

    public function flushMemo(): void
    {
        $this->activeRequestId = null;
        $this->requestMemo = [];
    }

    public function getPublicSettings(): array|\ArrayAccess
    {
        return $this->memo('public_settings', static function () {
            try {
                return app(SettingsService::class)->publicAll();
            } catch (\Throwable) {
                return [];
            }
        });
    }

    /**
     * Active tours ordered by priority with precomputed minimum tier price and resolved thumbnail.
     *
     * @return Collection<int, Tour>
     */
    public function getAllTours(): Collection
    {
        return $this->memo('all_tours', function (): Collection {
            try {
                $cachedToursRaw = $this->rememberCache('site_tours_header_cache', 3600, static function (): array {
                    return Tour::where('status', 'active')
                        ->with(['tiers'])
                        ->orderBy('priority', 'asc')
                        ->get()
                        ->map(static function (Tour $t): array {
                            $attrs = $t->getAttributes();
                            $minPrice = $t->tiers
                                ? $t->tiers->pluck('pivot.price')->filter(static fn ($p) => (float) $p > 0)->min()
                                : 99;
                            $attrs['_computed_min_price'] = $minPrice ? (float) $minPrice : 99.0;
                            $attrs['_computed_thumb'] = resolve_tour_image($t->thumb_image ?: $t->hero_image);

                            return $attrs;
                        })
                        ->all();
                });

                if (is_array($cachedToursRaw)) {
                    return collect($cachedToursRaw)
                        ->filter(static fn ($attrs) => is_array($attrs))
                        ->map(static function (array $attrs): Tour {
                            $computedMinPrice = $attrs['_computed_min_price'] ?? null;
                            $computedThumb = $attrs['_computed_thumb'] ?? null;
                            unset($attrs['_computed_min_price'], $attrs['_computed_thumb']);

                            $model = (new Tour)->newFromBuilder($attrs);
                            if ($computedMinPrice !== null) {
                                $model->setAttribute('computed_min_price', (float) $computedMinPrice);
                            }
                            if ($computedThumb !== null) {
                                $model->setAttribute('computed_thumb', (string) $computedThumb);
                            }

                            return $model;
                        })
                        ->values();
                }

                Cache::forget('site_tours_header_cache');

                return Tour::where('status', 'active')->with(['tiers'])->orderBy('priority', 'asc')->get();
            } catch (\Throwable) {
                try {
                    Cache::forget('site_tours_header_cache');
                } catch (\Throwable) {
                }

                try {
                    return Tour::where('status', 'active')->with(['tiers'])->orderBy('priority', 'asc')->get();
                } catch (\Throwable) {
                    return collect();
                }
            }
        });
    }

    /**
     * Active tours for the global booking modal <select>.
     *
     * @return Collection<int, Tour>
     */
    public function getModalTours(): Collection
    {
        return $this->getAllTours();
    }

    /**
     * CMS navigation items for a given menu location.
     */
    public function getMenuItems(string $location): Collection
    {
        return $this->memo("menu:{$location}", static function () use ($location): Collection {
            try {
                return app(CmsContentService::class)->getMenuItems($location);
            } catch (\Throwable) {
                return collect();
            }
        });
    }

    /**
     * @return array{footerSafaris: Collection, footerTours: Collection, footerPolicies: Collection}
     */
    public function getFooterMenus(): array
    {
        return [
            'footerSafaris' => $this->getMenuItems('footer_desert_safaris'),
            'footerTours' => $this->getMenuItems('footer_tours_cruises'),
            'footerPolicies' => $this->getMenuItems('footer_trust_policies'),
        ];
    }

    /**
     * Programmatic hotel pickup district landing hubs.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getPickupLocations(): array
    {
        return $this->memo('pickup_locations', static function (): array {
            return LocationLandingService::getLocations();
        });
    }

    /**
     * Localized comparison drawer dataset cached per locale under site_compare_tours_v1_{locale}.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getCompareToursData(): array
    {
        $locale = app()->getLocale() ?: 'en';

        return $this->memo('compare_tours_data', function () use ($locale): array {
            return $this->rememberCache("site_compare_tours_v1_{$locale}", 3600, function (): array {
                $sourceTours = $this->getAllTours();
                $glanceService = app(TourGlanceService::class);

                return $sourceTours->map(static function (Tour $t) use ($glanceService): array {
                    $computedMinPrice = $t->getAttribute('computed_min_price');
                    if ($computedMinPrice !== null && (float) $computedMinPrice > 0) {
                        $minPrice = (float) $computedMinPrice;
                    } else {
                        $minPrice = ($t->relationLoaded('tiers') && $t->tiers)
                            ? $t->tiers->pluck('pivot.price')->filter(static fn ($p) => (float) $p > 0)->min()
                            : ($t->tiers ? $t->tiers->pluck('pivot.price')->filter(static fn ($p) => (float) $p > 0)->min() : 99);
                        $minPrice = $minPrice ? (float) $minPrice : 99.0;
                    }

                    $cmp = $glanceService->forComparison($t);
                    $thumb = $t->getAttribute('computed_thumb') ?: resolve_tour_image($t->thumb_image ?: $t->hero_image);

                    return [
                        'id' => (string) $t->id,
                        'name' => $t->name,
                        'slug' => $t->slug,
                        'thumb' => $thumb,
                        'duration' => $cmp['duration'],
                        'rating' => (float) ($t->rating ?: 4.9),
                        'min_price' => $minPrice,
                        'is_bestseller' => (bool) $t->is_bestseller,
                        'vehicle' => $cmp['vehicle'],
                        'dune_bashing' => $cmp['dune_bashing'],
                        'dining' => $cmp['dining'],
                        'shows' => $cmp['shows'],
                        'inclusions' => $cmp['inclusions'],
                    ];
                })->values()->all();
            });
        });
    }

    /**
     * Coupon status map for headline promotional codes.
     *
     * @return array<string, string>
     */
    public function getPromoCouponStatuses(): array
    {
        return $this->memo('promo_coupon_statuses', function (): array {
            try {
                $statuses = $this->rememberCache('site_promo_coupon_status_v1', 300, static function (): array {
                    return Coupon::whereIn('code', ['DUNESWELCOME', 'FIRST25', 'MATCH5', 'SAVE5'])
                        ->pluck('status', 'code')
                        ->all();
                });

                return is_array($statuses) ? $statuses : [];
            } catch (\Throwable) {
                return [];
            }
        });
    }

    public function isCouponCodeActive(string $code): bool
    {
        $clean = trim($code);
        if ($clean === '') {
            return true;
        }

        return $this->memo('coupon_code_active:'.strtoupper($clean), function () use ($clean): bool {
            try {
                $statuses = $this->getPromoCouponStatuses();
                $upper = strtoupper($clean);
                $status = array_key_exists($upper, $statuses)
                    ? $statuses[$upper]
                    : Coupon::where('code', $clean)->value('status');

                return $status === null || $status === 'active';
            } catch (\Throwable) {
                return true;
            }
        });
    }

    /**
     * Resolve top promo banner state from settings + coupon status.
     *
     * @return array{topBannerActive: bool, promoCouponActive: bool, topBannerCode: string, topBannerBadge: string, topBannerText: string}
     */
    public function resolveTopBannerState(array|\ArrayAccess $settings): array
    {
        return $this->memo('top_banner_state', function () use ($settings): array {
            $get = static fn (string $k, mixed $d = null): mixed => isset($settings[$k]) ? $settings[$k] : $d;

            $bannerEnabled = $get('promo_top_banner_enabled');
            $bannerActive = $get('top_promo_banner_active');

            $topBannerActive = true;
            if ($bannerEnabled === '0' || $bannerActive === '0') {
                $topBannerActive = false;
            } elseif ($bannerEnabled !== '1' && $bannerActive !== '1') {
                $topBannerActive = false;
            }

            $fallbackCode = $get('top_promo_banner_code', 'DUNESWELCOME');
            $topBannerCode = trim((string) ($get('promo_top_banner_code', $fallbackCode) ?: 'DUNESWELCOME'));
            $promoCouponActive = $topBannerCode !== '' ? $this->isCouponCodeActive($topBannerCode) : true;

            if ($topBannerActive && ! $promoCouponActive) {
                $topBannerActive = false;
            }

            $topBannerBadge = (string) ($get('promo_top_banner_badge') ?? 'Limited Time Offer');
            $rawBannerText = (string) ($get(
                'promo_top_banner_text',
                $get('top_promo_banner_text', 'Special Online Exclusive: Get 25% OFF on all Desert Safari Tours! • 100% Free 24h Cancellation')
            ));
            $topBannerText = trim((string) preg_replace(
                '/[\x{1F300}-\x{1F64F}\x{1F680}-\x{1F6FF}\x{1F900}-\x{1F9FF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}]/u',
                '',
                $rawBannerText
            ));

            return [
                'topBannerActive' => $topBannerActive,
                'promoCouponActive' => $promoCouponActive,
                'topBannerCode' => $topBannerCode,
                'topBannerBadge' => $topBannerBadge,
                'topBannerText' => $topBannerText,
            ];
        });
    }

    /**
     * Resolve first-time visitor welcome offer modal state from settings + coupon status.
     *
     * @return array{
     *     popupActive: bool,
     *     promoCouponActive: bool,
     *     popupDiscount: float,
     *     popupTimerMins: int,
     *     popupDelaySec: int,
     *     popupScrollTrigger: bool,
     *     popupExitTrigger: bool,
     *     popupHeadline: string,
     *     popupSubheadline: string
     * }
     */
    public function resolveWelcomeOfferState(array|\ArrayAccess $settings): array
    {
        return $this->memo('welcome_offer_state', function () use ($settings): array {
            $get = static fn (string $k, mixed $d = null): mixed => isset($settings[$k]) ? $settings[$k] : $d;

            $modalEnabled = $get('promo_welcome_modal_enabled');
            $modalActive = $get('welcome_popup_active');

            $popupActive = true;
            if ($modalEnabled === '0' || $modalActive === '0') {
                $popupActive = false;
            } elseif ($modalEnabled !== '1' && $modalActive !== '1') {
                $popupActive = false;
            }

            $statuses = $this->getPromoCouponStatuses();
            $hasActive = (($statuses['DUNESWELCOME'] ?? null) === 'active') || (($statuses['FIRST25'] ?? null) === 'active');
            $hasInactive = (($statuses['DUNESWELCOME'] ?? null) === 'inactive') || (($statuses['FIRST25'] ?? null) === 'inactive');
            $promoCouponActive = ! ($hasInactive && ! $hasActive);

            if ($popupActive && ! $promoCouponActive) {
                $popupActive = false;
            }

            return [
                'popupActive' => $popupActive,
                'promoCouponActive' => $promoCouponActive,
                'popupDiscount' => (float) ($get('promo_welcome_modal_discount', $get('welcome_popup_discount', '25')) ?: 25),
                'popupTimerMins' => (int) ($get('promo_welcome_modal_timer_minutes', $get('welcome_popup_timer_mins', '15')) ?: 15),
                'popupDelaySec' => (int) ($get('promo_welcome_modal_delay_seconds', $get('welcome_popup_delay_sec', '5')) ?: 5),
                'popupScrollTrigger' => ((string) ($get('welcome_popup_scroll_trigger') ?? '1')) === '1',
                'popupExitTrigger' => ((string) ($get('welcome_popup_exit_trigger') ?? '1')) === '1',
                'popupHeadline' => (string) ($get('promo_welcome_modal_headline', $get('welcome_popup_headline', 'Unlock Exclusive 25% OFF')) ?: 'Unlock Exclusive 25% OFF'),
                'popupSubheadline' => (string) ($get('promo_welcome_modal_subheadline', $get('welcome_popup_subheadline', 'Book your unforgettable Dubai Desert Safari today with our premier welcome discount.')) ?: 'Book your unforgettable Dubai Desert Safari today with our premier welcome discount.'),
            ];
        });
    }

    /**
     * Live Custom Safari Pricing Catalog shared across modal & /build-your-own-safari page.
     *
     * @return array<string, mixed>
     */
    public function getCustomSafariCatalog(): array
    {
        return $this->memo('custom_safari_catalog', static function (): array {
            return app(CustomSafariPricingService::class)->getCatalog();
        });
    }

    /**
     * Warm the localized search modal catalog cache (`site_search_modal_catalog_v4_{locale}`)
     * from already-loaded active tours without emitting duplicate inline JSON into HTML.
     *
     * @return array<int, array<string, mixed>>
     */
    public function warmSearchModalCatalog(): array
    {
        $locale = app()->getLocale() ?: 'en';

        return $this->memo('search_modal_catalog_v4', function () use ($locale): array {
            $cacheKey = "site_search_modal_catalog_v4_{$locale}";
            try {
                return Cache::remember($cacheKey, 3600, function (): array {
                    return $this->getAllTours()->map(static function (Tour $t): array {
                        $minPrice = (float) ($t->getAttribute('computed_min_price') ?? 99.0);
                        $thumb = (string) ($t->getAttribute('computed_thumb') ?: resolve_tour_image($t->thumb_image ?: $t->hero_image));

                        return [
                            'id' => (int) $t->id,
                            'name' => (string) $t->name,
                            'slug' => (string) $t->slug,
                            'url' => localized_route('tours.show', $t->slug),
                            'image' => $thumb,
                            'duration' => (string) ($t->duration ?: '6 Hours'),
                            'rating' => (float) ($t->rating ?: 4.9),
                            'reviews_count' => (int) ($t->reviews_count ?: 120),
                            'price' => $minPrice,
                            'is_bestseller' => (bool) $t->is_bestseller,
                        ];
                    })->values()->all();
                });
            } catch (\Throwable) {
                return [];
            }
        });
    }
}
