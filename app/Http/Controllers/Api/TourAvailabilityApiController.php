<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tier;
use App\Models\Tour;
use App\Services\TourAvailabilityAndYieldService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class TourAvailabilityApiController extends Controller
{
    public function __construct(
        protected TourAvailabilityAndYieldService $availabilityYield,
    ) {}

    /**
     * Live availability, remaining seats, cut-off status, and dynamic yield tier prices for a tour date.
     */
    public function show(Request $request, int $tourId): JsonResponse
    {
        $defaultDate = now('Asia/Dubai')->addDay()->toDateString();

        $validator = Validator::make([
            'date' => $request->input('date', $defaultDate),
            'guests' => $request->input('guests', 2),
        ], [
            'date' => 'required|date',
            'guests' => 'required|integer|min:1|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $tour = Tour::with(['tiers' => static function ($q): void {
            $q->where('tiers.status', 'active')->orderBy('tiers.priority', 'asc');
        }])->where('status', 'active')->find($tourId);

        if (! $tour) {
            return response()->json([
                'success' => false,
                'message' => 'Tour not found.',
            ], 404);
        }

        $dateYmd = Carbon::parse((string) $request->input('date', $defaultDate), 'Asia/Dubai')->toDateString();
        $guests = (int) $request->input('guests', 2);

        $availability = $this->availabilityYield->checkAvailability($tour, $dateYmd, $guests);
        $occupancyPct = $this->availabilityYield->computeOccupancyPercent((int) $tour->id, $dateYmd);

        $tierPrices = [];
        foreach ($tour->tiers as $tier) {
            $rawBase = (float) ($tier->pivot?->price ?? 0);
            if ($rawBase <= 0) {
                continue;
            }

            $yield = $this->availabilityYield->resolveAdjustedUnitPrice(
                $rawBase,
                (int) $tour->id,
                (int) $tier->id,
                $dateYmd,
                $occupancyPct
            );

            $adjustedUnit = (float) $yield['unit_price'];
            $explicitChild = (float) ($tier->pivot?->child_price ?? 0);
            if ($explicitChild > 0) {
                $childPrice = ($adjustedUnit !== $rawBase)
                    ? max(1.0, round($explicitChild * ($adjustedUnit / $rawBase), 2))
                    : round($explicitChild, 2);
            } else {
                $childPrice = round($adjustedUnit * 0.70, 2);
            }

            $tierPrices[] = [
                'tier_id' => (int) $tier->id,
                'slug' => (string) $tier->slug,
                'name' => (string) ($tier->display_name ?: $tier->name),
                'price_type' => Tier::normalizePriceType($tier->pivot?->price_type ?? 'per person', $tour),
                'base_price' => $yield['base_price'],
                'unit_price' => $adjustedUnit,
                'child_price' => $childPrice,
                'adjustment_aed' => $yield['adjustment_aed'],
                'applied_rules' => $yield['applied_rules'],
            ];
        }

        return response()->json([
            'success' => true,
            'tour_id' => (int) $tour->id,
            'tour_slug' => (string) $tour->slug,
            'date' => $dateYmd,
            'guests' => $guests,
            'available' => $availability['available'],
            'remaining_seats' => $availability['remaining_seats'],
            'effective_capacity' => $availability['effective_capacity'],
            'reason_code' => $availability['reason_code'],
            'message' => $availability['message'],
            'occupancy_pct' => $occupancyPct,
            'requires_waiver' => (bool) ($tour->requires_waiver ?? false),
            'cutoff_time_dubai' => $tour->cutoff_time_dubai,
            'cutoff_hours_before' => (int) ($tour->cutoff_hours_before ?? 0),
            'currency' => 'AED',
            'tiers' => $tierPrices,
        ]);
    }
}
