<?php

namespace App\Services;

use App\Models\Tier;
use App\Models\Tour;
use Illuminate\Support\Facades\DB;

class BookingPricingService
{
    /**
     * Calculate standard tour tier + add-ons pricing from authoritative database tables.
     *
     * @param  array<int>  $addonIds
     * @return array{
     *     found: bool,
     *     subtotal: float,
     *     addons_total: float,
     *     selected_addons: array<int, array{id: int, name: string, quantity: int, price: float}>,
     *     applied_pricing_rules: list<string>
     * }
     */
    public function calculateStandardQuote(
        Tour $tour,
        Tier $tier,
        int $adults,
        int $children,
        array $addonIds = [],
        ?string $tourDate = null
    ): array {
        $pricing = DB::table('tour_tiers')
            ->where('tour_id', $tour->id)
            ->where('tier_id', $tier->id)
            ->first();

        if (! $pricing) {
            return [
                'found' => false,
                'subtotal' => 0.0,
                'addons_total' => 0.0,
                'selected_addons' => [],
                'applied_pricing_rules' => [],
            ];
        }

        $rawBasePrice = (float) $pricing->price;
        $price = $rawBasePrice;
        $appliedPricingRules = [];

        if ($tourDate !== null && trim($tourDate) !== '') {
            $yield = app(TourAvailabilityAndYieldService::class)->resolveAdjustedUnitPrice(
                $rawBasePrice,
                (int) $tour->id,
                (int) $tier->id,
                $tourDate
            );
            $price = (float) $yield['unit_price'];
            $appliedPricingRules = $yield['applied_rules'];
        }

        $priceType = Tier::normalizePriceType($pricing->price_type ?? 'per person', $tour);

        if (isset($pricing->child_price) && (float) $pricing->child_price > 0) {
            $childPrice = ($tourDate !== null && trim($tourDate) !== '' && $rawBasePrice > 0 && $price !== $rawBasePrice)
                ? max(1.0, round((float) $pricing->child_price * ($price / $rawBasePrice), 2))
                : (float) $pricing->child_price;
        } else {
            $childPrice = round($price * 0.70, 2);
        }

        if (Tier::isUnitPriceType($priceType, $tour)) {
            $capacity = Tier::resolveUnitCapacity($pricing, $tier, $priceType);
            $vehicles = (int) ceil(($adults + $children) / max(1, $capacity));
            $subtotal = $vehicles * $price;
        } else {
            $subtotal = ($price * $adults) + ($childPrice * $children);
        }

        $addonsTotal = 0.0;
        $selectedAddons = [];
        $cleanAddonIds = array_values(array_unique(array_filter(array_map('intval', $addonIds), static fn (int $id): bool => $id > 0)));
        $payingGuests = max(1, $adults + $children);

        if (! empty($cleanAddonIds)) {
            $addonsData = DB::table('addons')
                ->join('tour_addons', 'addons.id', '=', 'tour_addons.addon_id')
                ->where('tour_addons.tour_id', $tour->id)
                ->where('addons.status', 'active')
                ->whereIn('addons.id', $cleanAddonIds)
                ->select('addons.id', 'addons.name', 'addons.price_type', 'tour_addons.price')
                ->get();

            foreach ($addonsData as $addon) {
                $addonPriceType = strtolower(trim((string) ($addon->price_type ?? 'per_person')));
                $addonQty = in_array($addonPriceType, ['per_group', 'flat', 'per_vehicle'], true) ? 1 : $payingGuests;
                $unitPrice = (float) $addon->price;

                $selectedAddons[] = [
                    'id' => (int) $addon->id,
                    'name' => (string) $addon->name,
                    'quantity' => $addonQty,
                    'price' => $unitPrice,
                ];
                $addonsTotal += round($unitPrice * $addonQty, 2);
            }
        }

        return [
            'found' => true,
            'subtotal' => round($subtotal, 2),
            'addons_total' => round($addonsTotal, 2),
            'selected_addons' => $selectedAddons,
            'applied_pricing_rules' => $appliedPricingRules,
        ];
    }
}
