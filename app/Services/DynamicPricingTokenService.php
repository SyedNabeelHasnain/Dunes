<?php

namespace App\Services;

use App\Models\Tour;
use App\Support\SchemaCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Centralized Single-Source-of-Truth Dynamic Pricing Token Resolver.
 *
 * Resolves live database pricing tokens embedded in Tour metadata, FAQs,
 * CMS settings, descriptions, ad landing pages, location hubs, Schema.org
 * JSON-LD, llms.txt, and syndication feeds so updating any tier or addon
 * price in CMS instantly propagates sitewide without stale copy.
 *
 * Supported tokens (case-insensitive, optional `|Fallback` suffix):
 *  - {{min_price}} / {{min_price:tour-slug}} / {{tour_min_price}}
 *  - {{min_price_num}} / {{min_price_num:tour-slug}} / {{tour_min_price_num}}
 *  - {{min_price_per_guest}} / {{min_price_per_guest:tour-slug}}
 *  - {{min_price_per_guest_num}} / {{min_price_per_guest_num:tour-slug}}
 *  - {{site_min_price}} / {{site_min_price_num}}
 *  - {{site_max_price}} / {{site_max_price_num}}
 *  - {{price_range}}
 *  - {{tier_price:tier-slug}} / {{tier_price:tour-slug@tier-slug}}
 *  - {{tier_price_num:tier-slug}} / {{tier_price_num:tour-slug@tier-slug}}
 *  - {{tier_old_price:tier-slug}} / {{tier_old_price_num:tier-slug}}
 *  - {{tier_guests:tier-slug}} / {{tier_guests:tour-slug@tier-slug}}
 *  - {{tier_name:tier-slug}} / {{tier_name:tour-slug@tier-slug}}
 *  - {{addon_price:addon-slug}} / {{addon_price:tour-slug@addon-slug}}
 *  - {{addon_price_num:addon-slug}} / {{addon_price_num:tour-slug@addon-slug}}
 *  - {{year}}
 */
class DynamicPricingTokenService
{
    public const CACHE_KEY = 'ddt_live_pricing_tokens_v1';

    public const CACHE_TTL_SECONDS = 600;

    /**
     * Whitelisted token names to ensure non-pricing braces (e.g. JS/Vue templates) are never altered.
     *
     * @var array<int, string>
     */
    private const SUPPORTED_TOKENS = [
        'min_price',
        'min_price_num',
        'tour_min_price',
        'tour_min_price_num',
        'min_price_per_guest',
        'min_price_per_guest_num',
        'site_min_price',
        'site_min_price_num',
        'site_max_price',
        'site_max_price_num',
        'price_range',
        'tier_price',
        'tier_price_num',
        'tier_old_price',
        'tier_old_price_num',
        'tier_guests',
        'tier_name',
        'addon_price',
        'addon_price_num',
        'year',
    ];

    /**
     * In-request memory snapshot to keep repeated resolves per request at zero SQL queries.
     *
     * @var array<string, mixed>|null
     */
    private static ?array $memorySnapshot = null;

    /**
     * Resolve all dynamic pricing tokens in a string.
     */
    public function resolve(?string $text, ?Tour $tour = null, ?string $locale = null): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        if (! str_contains($text, '{{')) {
            return $text;
        }

        $snapshot = $this->getSnapshot();
        $resolvedLocale = $locale ?: (app()->getLocale() ?: 'en');
        $tourSlug = $tour?->slug ? strtolower(trim((string) $tour->slug)) : null;

        return (string) preg_replace_callback(
            '/\{\{\s*([a-z0-9_]+)(?:\s*:\s*([^|}]+?))?(?:\s*\|\s*([^}]+?))?\s*\}\}/i',
            function (array $matches) use ($snapshot, $tour, $tourSlug, $resolvedLocale): string {
                $token = strtolower(trim((string) ($matches[1] ?? '')));
                if (! in_array($token, self::SUPPORTED_TOKENS, true)) {
                    return $matches[0];
                }

                $target = isset($matches[2]) ? strtolower(trim((string) $matches[2])) : null;
                if ($target === '') {
                    $target = null;
                }
                $fallback = isset($matches[3]) ? trim((string) $matches[3]) : null;
                if ($fallback === '') {
                    $fallback = null;
                }

                $value = $this->resolveSingleToken($token, $target, $snapshot, $tour, $tourSlug, $resolvedLocale);

                if ($value !== null && $value !== '') {
                    return $value;
                }

                if ($fallback !== null) {
                    return $fallback;
                }

                // Graceful safety net: never leak raw {{...}} pricing syntax to public HTML/JSON
                return '';
            },
            $text
        );
    }

    /**
     * Resolve a single named token directly without curly-brace syntax (safe inside Blade {{ ... }} echoes).
     */
    public function resolveToken(
        string $token,
        ?string $target = null,
        ?string $fallback = null,
        ?Tour $tour = null,
        ?string $locale = null
    ): string {
        $normalized = strtolower(trim($token));
        if (! in_array($normalized, self::SUPPORTED_TOKENS, true)) {
            return (string) ($fallback ?? '');
        }

        $snapshot = $this->getSnapshot();
        $resolvedLocale = $locale ?: (app()->getLocale() ?: 'en');
        $tourSlug = $tour?->slug ? strtolower(trim((string) $tour->slug)) : null;
        $cleanTarget = ($target !== null && trim($target) !== '') ? strtolower(trim($target)) : null;

        $value = $this->resolveSingleToken($normalized, $cleanTarget, $snapshot, $tour, $tourSlug, $resolvedLocale);

        if ($value !== null && $value !== '') {
            return $value;
        }

        return (string) ($fallback ?? '');
    }

    /**
     * Recursively resolve all string values inside an associative/indexed array.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public function resolveArray(array $data, ?Tour $tour = null, ?string $locale = null): array
    {
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $data[$key] = $this->resolve($value, $tour, $locale);
            } elseif (is_array($value)) {
                $data[$key] = $this->resolveArray($value, $tour, $locale);
            }
        }

        return $data;
    }

    /**
     * Flush both in-memory and shared caches (call whenever tour/tier/addon prices change).
     */
    public static function flushCache(): void
    {
        self::$memorySnapshot = null;

        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable $e) {
            Log::debug('DynamicPricingTokenService cache flush failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Build reference tokens with live preview values for CMS admin editors.
     *
     * @return array<int, array{token: string, label: string, preview: string}>
     */
    public function availableTokensForAdmin(?Tour $tour = null, ?string $locale = null): array
    {
        $snapshot = $this->getSnapshot();
        $resolvedLocale = $locale ?: 'en';
        $items = [];

        if ($tour && $tour->slug) {
            $slug = strtolower((string) $tour->slug);
            $items[] = [
                'token' => '{{min_price}}',
                'label' => 'This Tour Lowest Price',
                'preview' => $this->resolve('{{min_price}}', $tour, $resolvedLocale) ?: 'AED 0',
            ];

            $tourData = $snapshot['tours_by_slug'][$slug] ?? null;
            if (is_array($tourData) && ! empty($tourData['tiers'])) {
                foreach ($tourData['tiers'] as $tierSlug => $tierInfo) {
                    $tierLabel = $this->extractLocalizedName($tierInfo['name'] ?? $tierSlug, $resolvedLocale);
                    $isSharedSlug = in_array($tierSlug, ['classic', 'premium', 'morning-desert-safari-private'], true);
                    $tokenSyntax = $isSharedSlug
                        ? "{{tier_price:{$slug}@{$tierSlug}}}"
                        : "{{tier_price:{$tierSlug}}}";

                    $items[] = [
                        'token' => $tokenSyntax,
                        'label' => $tierLabel,
                        'preview' => self::formatAed((float) ($tierInfo['price'] ?? 0)),
                    ];
                }
            }

            if (is_array($tourData) && ! empty($tourData['addons'])) {
                foreach (array_slice($tourData['addons'], 0, 4, true) as $addonSlug => $addonPrice) {
                    $items[] = [
                        'token' => "{{addon_price:{$addonSlug}}}",
                        'label' => 'Addon: '.ucwords(str_replace('-', ' ', $addonSlug)),
                        'preview' => self::formatAed((float) $addonPrice),
                    ];
                }
            }
        } else {
            $items[] = [
                'token' => '{{site_min_price}}',
                'label' => 'Lowest Site Price',
                'preview' => $this->resolve('{{site_min_price}}', null, $resolvedLocale),
            ];
            $items[] = [
                'token' => '{{price_range}}',
                'label' => 'Full Site Price Range',
                'preview' => $this->resolve('{{price_range}}', null, $resolvedLocale),
            ];

            foreach ($snapshot['tours_by_slug'] ?? [] as $tSlug => $tInfo) {
                $tName = $this->extractLocalizedName($tInfo['name'] ?? $tSlug, $resolvedLocale);
                $items[] = [
                    'token' => "{{min_price:{$tSlug}}}",
                    'label' => $tName.' (Min)',
                    'preview' => self::formatAed((float) ($tInfo['min_price'] ?? 0)),
                ];
            }

            $keyTiers = [
                'evening-safari-classic' => 'Evening Classic',
                'evening-safari-premium' => 'Evening Premium',
                'evening-safari-private-4x4' => 'Evening Private 4x4',
                'morning-safari-shared-4x4' => 'Morning Shared 4x4',
                'morning-safari-private-4x4' => 'Morning Private 4x4',
                'dubai-city-tour-half-day' => 'Dubai Half-Day Shared',
                'dubai-city-tour-half-day-private' => 'Dubai Half-Day Private',
                'dubai-city-tour-full-day-private' => 'Dubai Full-Day Private',
                'abu-dhabi-city-tour' => 'Abu Dhabi Shared',
                'abu-dhabi-city-tour-private' => 'Abu Dhabi Private',
                'wooden-cruise-without-transfer' => 'Wooden Cruise (No Transfer)',
                'wooden-cruise-with-transfer' => 'Wooden Cruise (With Transfer)',
                'catamaran-cruise-without-transfer' => 'Yacht Dinner (No Transfer)',
                'catamaran-cruise-with-transfer' => 'Yacht Dinner (With Transfer)',
            ];

            foreach ($keyTiers as $tierSlug => $label) {
                if (isset($snapshot['tiers_by_slug'][$tierSlug])) {
                    $items[] = [
                        'token' => "{{tier_price:{$tierSlug}}}",
                        'label' => $label,
                        'preview' => self::formatAed((float) $snapshot['tiers_by_slug'][$tierSlug]['price']),
                    ];
                }
            }
        }

        $items[] = [
            'token' => '{{year}}',
            'label' => 'Current Year',
            'preview' => date('Y'),
        ];

        return $items;
    }

    /**
     * Format numeric price as AED string (e.g. "AED 79", "AED 1,299", "AED 79.50").
     */
    public static function formatAed(float $price): string
    {
        return 'AED '.self::formatNumber($price);
    }

    /**
     * Format numeric price cleanly without trailing .00 on whole numbers.
     */
    public static function formatNumber(float $price): string
    {
        if (abs($price - round($price)) < 0.005) {
            return number_format(round($price), 0);
        }

        return number_format($price, 2);
    }

    /**
     * Resolve a single validated token against the live DB snapshot.
     *
     * @param  array<string, mixed>  $snapshot
     */
    private function resolveSingleToken(
        string $token,
        ?string $target,
        array $snapshot,
        ?Tour $tour,
        ?string $tourSlug,
        string $locale
    ): ?string {
        if ($token === 'year') {
            return date('Y');
        }

        if ($token === 'site_min_price' || $token === 'site_min_price_num') {
            $min = (float) ($snapshot['site_min_price'] ?? 0);
            if ($min <= 0) {
                return null;
            }

            return $token === 'site_min_price_num' ? self::formatNumber($min) : self::formatAed($min);
        }

        if ($token === 'site_max_price' || $token === 'site_max_price_num') {
            $max = (float) ($snapshot['site_max_price'] ?? 0);
            if ($max <= 0) {
                return null;
            }

            return $token === 'site_max_price_num' ? self::formatNumber($max) : self::formatAed($max);
        }

        if ($token === 'price_range') {
            $min = (float) ($snapshot['site_min_price'] ?? 0);
            $max = (float) ($snapshot['site_max_price'] ?? 0);
            if ($min <= 0 || $max <= 0) {
                return null;
            }

            return self::formatAed($min).' - '.self::formatAed($max);
        }

        if (in_array($token, ['min_price', 'min_price_num', 'tour_min_price', 'tour_min_price_num'], true)) {
            $resolvedSlug = $target ?: $tourSlug;
            $price = null;

            if ($resolvedSlug !== null && isset($snapshot['tours_by_slug'][$resolvedSlug]['min_price'])) {
                $price = (float) $snapshot['tours_by_slug'][$resolvedSlug]['min_price'];
            } elseif ($tour !== null && $resolvedSlug === $tourSlug) {
                $liveMin = $this->computeTourMinFromLoadedRelation($tour);
                if ($liveMin > 0) {
                    $price = $liveMin;
                }
            }

            if ($price === null || $price <= 0) {
                $siteMin = (float) ($snapshot['site_min_price'] ?? 0);
                if ($target === null && $siteMin > 0) {
                    $price = $siteMin;
                } else {
                    return null;
                }
            }

            return str_ends_with($token, '_num') ? self::formatNumber($price) : self::formatAed($price);
        }

        if (in_array($token, ['min_price_per_guest', 'min_price_per_guest_num'], true)) {
            $resolvedSlug = $target ?: $tourSlug;
            if ($resolvedSlug === null || ! isset($snapshot['tours_by_slug'][$resolvedSlug])) {
                return null;
            }

            $tourInfo = $snapshot['tours_by_slug'][$resolvedSlug];
            $perGuest = (float) ($tourInfo['min_price_per_guest'] ?? 0);
            if ($perGuest <= 0) {
                return null;
            }

            return str_ends_with($token, '_num') ? self::formatNumber($perGuest) : self::formatAed($perGuest);
        }

        if (in_array($token, ['tier_price', 'tier_price_num', 'tier_old_price', 'tier_old_price_num', 'tier_guests', 'tier_name'], true)) {
            if ($target === null) {
                return null;
            }

            $tierInfo = $this->findTierInfo($target, $tourSlug, $snapshot);
            if ($tierInfo === null) {
                return null;
            }

            if ($token === 'tier_guests') {
                return (string) max(1, (int) ($tierInfo['guests'] ?? 1));
            }

            if ($token === 'tier_name') {
                return $this->extractLocalizedName($tierInfo['name'] ?? $target, $locale);
            }

            if ($token === 'tier_old_price' || $token === 'tier_old_price_num') {
                $oldPrice = (float) ($tierInfo['old_price'] ?? 0);
                if ($oldPrice <= 0) {
                    $oldPrice = (float) ($tierInfo['price'] ?? 0);
                }
                if ($oldPrice <= 0) {
                    return null;
                }

                return str_ends_with($token, '_num') ? self::formatNumber($oldPrice) : self::formatAed($oldPrice);
            }

            $price = (float) ($tierInfo['price'] ?? 0);
            if ($price <= 0) {
                return null;
            }

            return str_ends_with($token, '_num') ? self::formatNumber($price) : self::formatAed($price);
        }

        if ($token === 'addon_price' || $token === 'addon_price_num') {
            if ($target === null) {
                return null;
            }

            $price = $this->findAddonPrice($target, $tourSlug, $snapshot);
            if ($price === null || $price <= 0) {
                return null;
            }

            return str_ends_with($token, '_num') ? self::formatNumber($price) : self::formatAed($price);
        }

        return null;
    }

    /**
     * Find tier metadata by `tour-slug@tier-slug` or `tier-slug` (preferring current tour context).
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>|null
     */
    private function findTierInfo(string $target, ?string $contextTourSlug, array $snapshot): ?array
    {
        if (str_contains($target, '@')) {
            [$explicitTourSlug, $explicitTierSlug] = array_pad(explode('@', $target, 2), 2, '');
            $explicitTourSlug = trim($explicitTourSlug);
            $explicitTierSlug = trim($explicitTierSlug);

            if ($explicitTourSlug !== '' && $explicitTierSlug !== '') {
                return $snapshot['tours_by_slug'][$explicitTourSlug]['tiers'][$explicitTierSlug] ?? null;
            }

            return null;
        }

        if ($contextTourSlug !== null && isset($snapshot['tours_by_slug'][$contextTourSlug]['tiers'][$target])) {
            return $snapshot['tours_by_slug'][$contextTourSlug]['tiers'][$target];
        }

        return $snapshot['tiers_by_slug'][$target] ?? null;
    }

    /**
     * Find addon price by `tour-slug@addon-slug` or `addon-slug` (preferring current tour pivot override).
     *
     * @param  array<string, mixed>  $snapshot
     */
    private function findAddonPrice(string $target, ?string $contextTourSlug, array $snapshot): ?float
    {
        if (str_contains($target, '@')) {
            [$explicitTourSlug, $explicitAddonSlug] = array_pad(explode('@', $target, 2), 2, '');
            $explicitTourSlug = trim($explicitTourSlug);
            $explicitAddonSlug = trim($explicitAddonSlug);

            if (isset($snapshot['tours_by_slug'][$explicitTourSlug]['addons'][$explicitAddonSlug])) {
                return (float) $snapshot['tours_by_slug'][$explicitTourSlug]['addons'][$explicitAddonSlug];
            }

            return isset($snapshot['addons_by_slug'][$explicitAddonSlug])
                ? (float) $snapshot['addons_by_slug'][$explicitAddonSlug]
                : null;
        }

        if ($contextTourSlug !== null && isset($snapshot['tours_by_slug'][$contextTourSlug]['addons'][$target])) {
            return (float) $snapshot['tours_by_slug'][$contextTourSlug]['addons'][$target];
        }

        return isset($snapshot['addons_by_slug'][$target])
            ? (float) $snapshot['addons_by_slug'][$target]
            : null;
    }

    /**
     * Return cached snapshot of all live tour, tier, and addon prices.
     *
     * @return array<string, mixed>
     */
    public function getSnapshot(): array
    {
        if (self::$memorySnapshot !== null) {
            return self::$memorySnapshot;
        }

        try {
            $snapshot = Cache::remember(self::CACHE_KEY, self::CACHE_TTL_SECONDS, fn (): array => $this->buildSnapshot());
            if (is_array($snapshot)) {
                self::$memorySnapshot = $snapshot;

                return $snapshot;
            }
        } catch (\Throwable $e) {
            Log::debug('DynamicPricingTokenService snapshot cache read failed', ['error' => $e->getMessage()]);
        }

        $built = $this->buildSnapshot();
        self::$memorySnapshot = $built;

        return $built;
    }

    /**
     * Query live active tours, tiers, and addons into a compact lookup map.
     *
     * @return array<string, mixed>
     */
    private function buildSnapshot(): array
    {
        $empty = [
            'tours_by_slug' => [],
            'tiers_by_slug' => [],
            'addons_by_slug' => [],
            'site_min_price' => 0.0,
            'site_max_price' => 0.0,
        ];

        try {
            if (! SchemaCache::hasTable('tours') || ! SchemaCache::hasTable('tiers') || ! SchemaCache::hasTable('tour_tiers')) {
                return $empty;
            }

            $tours = DB::table('tours')
                ->where('status', 'active')
                ->orderBy('priority', 'asc')
                ->orderBy('id', 'asc')
                ->get(['id', 'slug', 'name']);

            $toursBySlug = [];
            $slugByTourId = [];
            foreach ($tours as $t) {
                $slug = strtolower(trim((string) $t->slug));
                if ($slug === '') {
                    continue;
                }
                $slugByTourId[(int) $t->id] = $slug;
                $toursBySlug[$slug] = [
                    'id' => (int) $t->id,
                    'name' => $this->decodeLocalizedField($t->name),
                    'min_price' => null,
                    'min_price_per_guest' => null,
                    'max_price' => null,
                    'tiers' => [],
                    'addons' => [],
                ];
            }

            $hasPivotGuestCount = SchemaCache::hasColumn('tour_tiers', 'guest_count');
            $hasTierGuestCount = SchemaCache::hasColumn('tiers', 'guest_count');

            $select = [
                'tour_tiers.tour_id',
                'tour_tiers.price',
                'tour_tiers.old_price',
                'tour_tiers.price_type',
                'tiers.slug as tier_slug',
                'tiers.name as tier_name',
                'tiers.display_name as tier_display_name',
                'tiers.priority as tier_priority',
            ];
            if ($hasPivotGuestCount) {
                $select[] = 'tour_tiers.guest_count as pivot_guest_count';
            }
            if ($hasTierGuestCount) {
                $select[] = 'tiers.guest_count as tier_guest_count';
            }

            $tierRows = DB::table('tour_tiers')
                ->join('tiers', 'tiers.id', '=', 'tour_tiers.tier_id')
                ->join('tours', 'tours.id', '=', 'tour_tiers.tour_id')
                ->where('tours.status', 'active')
                ->where('tiers.status', 'active')
                ->where('tour_tiers.price', '>', 0)
                ->orderBy('tours.priority', 'asc')
                ->orderBy('tiers.priority', 'asc')
                ->orderBy('tour_tiers.id', 'asc')
                ->get($select);

            $tiersBySlug = [];
            $siteMin = null;
            $siteMax = null;

            foreach ($tierRows as $row) {
                $tId = (int) $row->tour_id;
                $tSlug = $slugByTourId[$tId] ?? null;
                $tierSlug = strtolower(trim((string) $row->tier_slug));
                $price = (float) $row->price;

                if ($tSlug === null || $tierSlug === '' || $price <= 0) {
                    continue;
                }

                $oldPrice = is_numeric($row->old_price) && (float) $row->old_price > 0
                    ? (float) $row->old_price
                    : null;
                $priceType = strtolower(trim((string) ($row->price_type ?: 'per person')));
                $guests = (int) (($row->pivot_guest_count ?? 0) ?: ($row->tier_guest_count ?? 0));
                if ($guests <= 0) {
                    if (in_array($priceType, ['per vehicle', 'per_vehicle', 'per car', 'private'], true)) {
                        $guests = 6;
                    } elseif ($priceType === 'per tent') {
                        $guests = 2;
                    } else {
                        $guests = 1;
                    }
                }

                $entry = [
                    'price' => $price,
                    'old_price' => $oldPrice,
                    'price_type' => $priceType,
                    'guests' => $guests,
                    'name' => $this->decodeLocalizedField($row->tier_name),
                    'display_name' => $this->decodeLocalizedField($row->tier_display_name),
                ];

                $toursBySlug[$tSlug]['tiers'][$tierSlug] = $entry;

                if (! isset($tiersBySlug[$tierSlug])) {
                    $tiersBySlug[$tierSlug] = $entry;
                }

                if ($toursBySlug[$tSlug]['min_price'] === null || $price < $toursBySlug[$tSlug]['min_price']) {
                    $toursBySlug[$tSlug]['min_price'] = $price;
                    $toursBySlug[$tSlug]['min_price_per_guest'] = $guests > 1 ? round($price / $guests, 2) : $price;
                }
                if ($toursBySlug[$tSlug]['max_price'] === null || $price > $toursBySlug[$tSlug]['max_price']) {
                    $toursBySlug[$tSlug]['max_price'] = $price;
                }

                if ($siteMin === null || $price < $siteMin) {
                    $siteMin = $price;
                }
                if ($siteMax === null || $price > $siteMax) {
                    $siteMax = $price;
                }
            }

            $addonsBySlug = [];
            if (SchemaCache::hasTable('addons')) {
                $addonRows = DB::table('addons')
                    ->where('status', 'active')
                    ->get(['id', 'slug', 'default_price']);

                $slugByAddonId = [];
                foreach ($addonRows as $a) {
                    $aSlug = strtolower(trim((string) $a->slug));
                    $aPrice = (float) ($a->default_price ?? 0);
                    if ($aSlug !== '') {
                        $slugByAddonId[(int) $a->id] = $aSlug;
                        if ($aPrice > 0) {
                            $addonsBySlug[$aSlug] = $aPrice;
                        }
                    }
                }

                if (SchemaCache::hasTable('tour_addons')) {
                    $tourAddonRows = DB::table('tour_addons')->get(['tour_id', 'addon_id', 'price']);
                    foreach ($tourAddonRows as $ta) {
                        $tSlug = $slugByTourId[(int) $ta->tour_id] ?? null;
                        $aSlug = $slugByAddonId[(int) $ta->addon_id] ?? null;
                        $taPrice = (float) ($ta->price ?? 0);
                        if ($tSlug !== null && $aSlug !== null && $taPrice > 0) {
                            $toursBySlug[$tSlug]['addons'][$aSlug] = $taPrice;
                        }
                    }
                }
            }

            return [
                'tours_by_slug' => $toursBySlug,
                'tiers_by_slug' => $tiersBySlug,
                'addons_by_slug' => $addonsBySlug,
                'site_min_price' => (float) ($siteMin ?? 0.0),
                'site_max_price' => (float) ($siteMax ?? 0.0),
            ];
        } catch (\Throwable) {
            return $empty;
        }
    }

    private function computeTourMinFromLoadedRelation(Tour $tour): float
    {
        if (! $tour->relationLoaded('tiers') || $tour->tiers->isEmpty()) {
            return 0.0;
        }

        $min = $tour->tiers
            ->filter(fn ($t) => ($t->status ?? 'active') === 'active' && is_numeric($t->pivot?->price) && (float) $t->pivot->price > 0)
            ->min(fn ($t) => (float) $t->pivot->price);

        return (float) ($min ?? 0.0);
    }

    /**
     * @return array<string, string>|string
     */
    private function decodeLocalizedField(mixed $raw): array|string
    {
        if (is_array($raw)) {
            return $raw;
        }
        $str = (string) ($raw ?? '');
        if ($str !== '' && str_starts_with(trim($str), '{')) {
            $decoded = json_decode($str, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return $str;
    }

    private function extractLocalizedName(mixed $value, string $locale): string
    {
        if (is_array($value)) {
            if (! empty($value[$locale])) {
                return (string) $value[$locale];
            }
            if (! empty($value['en'])) {
                return (string) $value['en'];
            }
            $first = reset($value);

            return is_string($first) ? $first : '';
        }

        return (string) $value;
    }
}
