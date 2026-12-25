<?php

namespace App\Services;

use App\Support\SchemaCache;
use Illuminate\Support\Facades\DB;

class CustomSafariPricingService
{
    /**
     * Resolve live database-backed pricing & catalog structure for the Custom Safari Builder
     * (shared across the modal, standalone /custom-safari page, JSON-LD schema, and server checkout).
     *
     * @return array{
     *     bases: array<string, array{key: string, tour_id: int, tier_slug: string, price: float, old_price: float|null, name_key: string, desc_key: string, badge_key: string, default_name: string}>,
     *     transfers: array<string, array{key: string, price: float, type: string, name_key: string, desc_key: string, default_name: string}>,
     *     sports: array<string, array{key: string, price: float, type: string, name_key: string, desc_key: string, default_name: string}>,
     *     addons: array<string, array{key: string, price: float, type: string, name_key: string, desc_key: string, default_name: string}>,
     *     low_price: float,
     *     high_price: float
     * }
     */
    public function getCatalog(): array
    {
        $tierPrices = $this->loadLiveBaseTierPrices();
        $settings = app(SettingsService::class);

        $private4x4Upgrade = $this->positiveFloat($settings->get('customizer_private_4x4_upgrade_price'), 350.0);
        $vipSuvUpgrade = $this->positiveFloat($settings->get('customizer_vip_suv_upgrade_price'), 750.0);

        $quad250Price = $this->positiveFloat($settings->get('customizer_quad_250_price'), 120.0);
        $quad400Price = $this->positiveFloat($settings->get('customizer_quad_400_price'), 220.0);
        $buggy1000Price = $this->positiveFloat($settings->get('customizer_buggy_1000_price'), 550.0);

        $vipTablePrice = $this->positiveFloat($settings->get('customizer_addon_vip_table_price'), 60.0);
        $shishaPrice = $this->positiveFloat($settings->get('customizer_addon_shisha_price'), 50.0);
        $falconPrice = $this->positiveFloat($settings->get('customizer_addon_falcon_price'), 40.0);
        $cakePrice = $this->positiveFloat($settings->get('customizer_addon_cake_price'), 80.0);

        $bases = [
            'evening_classic' => [
                'key' => 'evening_classic',
                'tour_id' => 1,
                'tier_slug' => 'evening-safari-classic',
                'price' => $tierPrices['evening_classic']['price'],
                'old_price' => $tierPrices['evening_classic']['old_price'],
                'name_key' => 'ui.customizer.base_std_evening_title',
                'desc_key' => 'ui.customizer.base_std_evening_desc',
                'badge_key' => 'ui.customizer.badge_popular',
                'default_name' => 'Standard Evening Red Dunes',
            ],
            'evening_premium' => [
                'key' => 'evening_premium',
                'tour_id' => 1,
                'tier_slug' => 'evening-safari-premium',
                'price' => $tierPrices['evening_premium']['price'],
                'old_price' => $tierPrices['evening_premium']['old_price'],
                'name_key' => 'ui.customizer.base_vip_evening_title',
                'desc_key' => 'ui.customizer.base_vip_evening_desc',
                'badge_key' => 'ui.customizer.badge_vip',
                'default_name' => 'Premium VIP Evening Safari',
            ],
            'morning' => [
                'key' => 'morning',
                'tour_id' => 2,
                'tier_slug' => 'morning-safari-shared-4x4',
                'price' => $tierPrices['morning']['price'],
                'old_price' => $tierPrices['morning']['old_price'],
                'name_key' => 'ui.customizer.base_morning_title',
                'desc_key' => 'ui.customizer.base_morning_desc',
                'badge_key' => 'ui.customizer.badge_cooler',
                'default_name' => 'Morning Desert Safari',
            ],
            'overnight' => [
                'key' => 'overnight',
                'tour_id' => 3,
                'tier_slug' => 'overnight-desert-safari-premium-2-adults',
                'price' => $tierPrices['overnight']['price'],
                'old_price' => $tierPrices['overnight']['old_price'],
                'name_key' => 'ui.customizer.base_overnight_title',
                'desc_key' => 'ui.customizer.base_overnight_desc',
                'badge_key' => 'ui.customizer.badge_glamping',
                'default_name' => 'Overnight Stargazing Safari',
            ],
        ];

        $transfers = [
            'shared_4x4' => [
                'key' => 'shared_4x4',
                'price' => 0.0,
                'type' => 'flat',
                'name_key' => 'ui.customizer.vehicle_shared_title',
                'desc_key' => 'ui.customizer.vehicle_shared_desc',
                'default_name' => 'Shared 4x4 Land Cruiser',
            ],
            'private_4x4' => [
                'key' => 'private_4x4',
                'price' => $private4x4Upgrade,
                'type' => 'flat',
                'name_key' => 'ui.customizer.vehicle_private_title',
                'desc_key' => 'ui.customizer.vehicle_private_desc',
                'default_name' => 'Private 7-Seater 4x4',
            ],
            'vip_suv' => [
                'key' => 'vip_suv',
                'price' => $vipSuvUpgrade,
                'type' => 'flat',
                'name_key' => 'ui.customizer.vehicle_vip_suv_title',
                'desc_key' => 'ui.customizer.vehicle_private_desc',
                'default_name' => 'VIP Luxury SUV',
            ],
        ];

        $sports = [
            'none' => [
                'key' => 'none',
                'price' => 0.0,
                'type' => 'per_person',
                'name_key' => 'ui.customizer.sports_none_title',
                'desc_key' => '',
                'default_name' => 'Scenic Only',
            ],
            'quad_250' => [
                'key' => 'quad_250',
                'price' => $quad250Price,
                'type' => 'per_person',
                'name_key' => 'ui.customizer.addon_quad250_title',
                'desc_key' => 'ui.customizer.addon_quad250_desc',
                'default_name' => '250cc Quad Biking',
            ],
            'quad_400' => [
                'key' => 'quad_400',
                'price' => $quad400Price,
                'type' => 'per_person',
                'name_key' => 'ui.customizer.addon_quad400_title',
                'desc_key' => 'ui.customizer.addon_quad400_desc',
                'default_name' => '400cc Quad Biking',
            ],
            'buggy_1000' => [
                'key' => 'buggy_1000',
                'price' => $buggy1000Price,
                'type' => 'per_2_seater',
                'name_key' => 'ui.customizer.addon_buggy_title',
                'desc_key' => 'ui.customizer.addon_buggy_desc',
                'default_name' => '1000cc Can-Am Buggy',
            ],
        ];

        $addons = [
            'vip_table' => [
                'key' => 'vip_table',
                'price' => $vipTablePrice,
                'type' => 'per_person',
                'name_key' => 'ui.customizer.addon_vip_service_title',
                'desc_key' => 'ui.customizer.addon_vip_service_desc',
                'default_name' => 'VIP Table Service',
            ],
            'shisha' => [
                'key' => 'shisha',
                'price' => $shishaPrice,
                'type' => 'flat',
                'name_key' => 'ui.customizer.addon_shisha_title',
                'desc_key' => '',
                'default_name' => 'Private Table Shisha',
            ],
            'falcon' => [
                'key' => 'falcon',
                'price' => $falconPrice,
                'type' => 'per_person',
                'name_key' => 'ui.customizer.addon_falcon_title',
                'desc_key' => '',
                'default_name' => 'Royal Falcon Photography',
            ],
            'cake' => [
                'key' => 'cake',
                'price' => $cakePrice,
                'type' => 'flat',
                'name_key' => 'ui.customizer.addon_cake_title',
                'desc_key' => '',
                'default_name' => 'Celebration Cake Setup',
            ],
        ];

        $basePricesOnly = array_map(static fn (array $b): float => $b['price'], $bases);
        $lowPrice = min($basePricesOnly);
        $highPrice = max($basePricesOnly) * 2 + $vipSuvUpgrade + $buggy1000Price;

        return [
            'bases' => $bases,
            'transfers' => $transfers,
            'sports' => $sports,
            'addons' => $addons,
            'low_price' => $lowPrice,
            'high_price' => $highPrice,
        ];
    }

    /**
     * Calculate strictly server-authoritative Custom Safari Builder pricing.
     * Supports both explicit SKU keys (locale-independent) and legacy English string fallbacks.
     *
     * @return array{is_overnight: bool, base_key: string, base_price: float, transfer_price: float, sports_price: float, addons_total: float, subtotal: float}
     */
    public function calculateServerQuote(int $tourId, array $customQuoteData, int $adults, int $children): array
    {
        $catalog = $this->getCatalog();
        $bases = $catalog['bases'];
        $transfers = $catalog['transfers'];
        $sportsCatalog = $catalog['sports'];
        $addonsCatalog = $catalog['addons'];

        $baseKey = strtolower(trim((string) ($customQuoteData['base_key'] ?? '')));
        $baseName = (string) ($customQuoteData['base_name'] ?? '');

        if (! isset($bases[$baseKey])) {
            if ($tourId === 3 || stripos($baseName, 'Overnight') !== false) {
                $baseKey = 'overnight';
            } elseif ($tourId === 2 || stripos($baseName, 'Morning') !== false) {
                $baseKey = 'morning';
            } elseif (stripos($baseName, 'VIP') !== false || stripos($baseName, 'Premium') !== false) {
                $baseKey = 'evening_premium';
            } else {
                $baseKey = 'evening_classic';
            }
        }

        $isOvernight = ($baseKey === 'overnight' || $tourId === 3);
        $basePrice = (float) $bases[$baseKey]['price'];
        $childMultiplier = 0.70;
        $baseSubtotal = ($basePrice * $adults) + round($basePrice * $childMultiplier * $children, 2);

        // Transfer vehicle pricing
        $transferKey = strtolower(trim((string) ($customQuoteData['transfer_key'] ?? '')));
        $transferName = (string) ($customQuoteData['transfer_name'] ?? '');
        if (! isset($transfers[$transferKey])) {
            if (stripos($transferName, 'Range Rover') !== false || stripos($transferName, 'VIP Luxury') !== false || stripos($transferName, 'VIP SUV') !== false) {
                $transferKey = 'vip_suv';
            } elseif (stripos($transferName, 'Private') !== false || stripos($transferName, '7-Seater') !== false) {
                $transferKey = 'private_4x4';
            } else {
                $transferKey = 'shared_4x4';
            }
        }
        $transferPrice = (float) $transfers[$transferKey]['price'];

        // Motorsports pricing
        $sportsKey = strtolower(trim((string) ($customQuoteData['sports_key'] ?? '')));
        $sportsName = (string) ($customQuoteData['sports_name'] ?? '');
        if (! isset($sportsCatalog[$sportsKey])) {
            if (stripos($sportsName, '30-Min') !== false || stripos($sportsName, '250cc') !== false) {
                $sportsKey = 'quad_250';
            } elseif (stripos($sportsName, '60-Min') !== false || stripos($sportsName, '400cc') !== false) {
                $sportsKey = 'quad_400';
            } elseif (stripos($sportsName, 'Buggy') !== false || stripos($sportsName, '1000cc') !== false) {
                $sportsKey = 'buggy_1000';
            } else {
                $sportsKey = 'none';
            }
        }

        $selectedSport = $sportsCatalog[$sportsKey];
        if ($selectedSport['price'] <= 0) {
            $sportsPrice = 0.0;
        } elseif ($selectedSport['type'] === 'per_2_seater') {
            $sportsPrice = $selectedSport['price'] * max(1, (int) ceil($adults / 2));
        } elseif ($selectedSport['type'] === 'flat') {
            $sportsPrice = $selectedSport['price'];
        } else {
            $sportsPrice = $selectedSport['price'] * $adults;
        }

        // Camp add-ons pricing
        $customAddonsTotal = 0.0;
        $totalGuests = max(1, $adults + $children);
        if (! empty($customQuoteData['addons']) && is_array($customQuoteData['addons'])) {
            $seenAddonKeys = [];
            foreach ($customQuoteData['addons'] as $ca) {
                if (! is_array($ca)) {
                    continue;
                }
                $caId = strtolower(trim((string) ($ca['key'] ?? $ca['id'] ?? '')));
                $caName = trim((string) ($ca['name'] ?? ''));
                $dedupKey = null;

                if ($caId !== '' && isset($addonsCatalog[$caId])) {
                    $dedupKey = $caId;
                } elseif (stripos($caName, 'VIP Table') !== false || stripos($caName, 'VIP Majlis') !== false || stripos($caName, 'Butler') !== false) {
                    $dedupKey = 'vip_table';
                } elseif (stripos($caName, 'Shisha') !== false) {
                    $dedupKey = 'shisha';
                } elseif (stripos($caName, 'Falcon') !== false) {
                    $dedupKey = 'falcon';
                } elseif (stripos($caName, 'Cake') !== false || stripos($caName, 'Celebration') !== false) {
                    $dedupKey = 'cake';
                }

                if ($dedupKey === null || isset($seenAddonKeys[$dedupKey])) {
                    continue;
                }
                $seenAddonKeys[$dedupKey] = true;

                $spec = $addonsCatalog[$dedupKey];
                $customAddonsTotal += ($spec['type'] === 'flat')
                    ? $spec['price']
                    : ($spec['price'] * $totalGuests);
            }
        }

        $subtotal = round($baseSubtotal + $transferPrice + $sportsPrice + $customAddonsTotal, 2);

        return [
            'is_overnight' => $isOvernight,
            'base_key' => $baseKey,
            'base_price' => $basePrice,
            'transfer_price' => $transferPrice,
            'sports_price' => $sportsPrice,
            'addons_total' => $customAddonsTotal,
            'subtotal' => $subtotal,
        ];
    }

    /**
     * Query live active prices from tour_tiers + tiers for Tours 1, 2, and 3,
     * falling back gracefully if tables are unavailable during isolated unit tests.
     *
     * @return array<string, array{price: float, old_price: float|null}>
     */
    protected function loadLiveBaseTierPrices(): array
    {
        $defaults = [
            'evening_classic' => ['price' => 79.0, 'old_price' => 99.0],
            'evening_premium' => ['price' => 99.0, 'old_price' => 130.0],
            'morning' => ['price' => 140.0, 'old_price' => 199.0],
            'overnight' => ['price' => 399.0, 'old_price' => 500.0],
        ];

        try {
            if (! SchemaCache::hasTable('tour_tiers') || ! SchemaCache::hasTable('tiers')) {
                return $defaults;
            }

            $select = ['tour_tiers.tour_id', 'tour_tiers.price', 'tour_tiers.old_price', 'tour_tiers.price_type', 'tiers.slug'];
            $hasPivotGuestCount = SchemaCache::hasColumn('tour_tiers', 'guest_count');
            $hasTierGuestCount = SchemaCache::hasColumn('tiers', 'guest_count');
            if ($hasPivotGuestCount) {
                $select[] = 'tour_tiers.guest_count as pivot_guest_count';
            }
            if ($hasTierGuestCount) {
                $select[] = 'tiers.guest_count as tier_guest_count';
            }

            $rows = DB::table('tour_tiers')
                ->join('tiers', 'tiers.id', '=', 'tour_tiers.tier_id')
                ->whereIn('tour_tiers.tour_id', [1, 2, 3])
                ->where('tiers.status', 'active')
                ->get($select);

            foreach ($rows as $row) {
                $slug = strtolower((string) $row->slug);
                $price = (float) $row->price;
                if ($price <= 0) {
                    continue;
                }
                $oldPrice = isset($row->old_price) && (float) $row->old_price > $price ? (float) $row->old_price : null;

                if ($slug === 'evening-safari-classic') {
                    $defaults['evening_classic'] = ['price' => $price, 'old_price' => $oldPrice];
                } elseif ($slug === 'evening-safari-premium') {
                    $defaults['evening_premium'] = ['price' => $price, 'old_price' => $oldPrice];
                } elseif ($slug === 'morning-safari-shared-4x4') {
                    $defaults['morning'] = ['price' => $price, 'old_price' => $oldPrice];
                } elseif ($slug === 'overnight-desert-safari-premium-2-adults') {
                    $cap = max(1, (int) (($row->pivot_guest_count ?? 0) ?: (($row->tier_guest_count ?? 0) ?: 2)));
                    $defaults['overnight'] = [
                        'price' => round($price / $cap, 2),
                        'old_price' => $oldPrice !== null ? round($oldPrice / $cap, 2) : null,
                    ];
                }
            }
        } catch (\Throwable) {
            return $defaults;
        }

        return $defaults;
    }

    protected function positiveFloat(mixed $value, float $fallback): float
    {
        if (is_numeric($value) && (float) $value >= 0) {
            return (float) $value;
        }

        return $fallback;
    }
}
