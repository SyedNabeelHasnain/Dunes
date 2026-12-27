<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Tour;
use App\Models\TourAvailabilityRule;
use App\Models\TourPricingRule;
use App\Support\SchemaCache;
use Carbon\Carbon;

class TourAvailabilityAndYieldService
{
    private const ACTIVE_BOOKING_STATUSES = ['confirmed', 'completed', 'pending'];

    /**
     * Validate whether a tour can accept the requested guests on a given YYYY-MM-DD date.
     *
     * @return array{
     *     available: bool,
     *     remaining_seats: ?int,
     *     effective_capacity: ?int,
     *     reason_code: ?string,
     *     message: ?string
     * }
     */
    public function checkAvailability(
        Tour $tour,
        string $dateYmd,
        int $requestedGuests = 1,
        ?int $excludeBookingId = null
    ): array {
        $requestedGuests = max(1, $requestedGuests);

        try {
            $targetDate = Carbon::parse($dateYmd, 'Asia/Dubai')->startOfDay();
            $normalizedDate = $targetDate->toDateString();
        } catch (\Throwable) {
            return [
                'available' => false,
                'remaining_seats' => 0,
                'effective_capacity' => null,
                'reason_code' => 'invalid_date',
                'message' => 'Please select a valid tour date.',
            ];
        }

        $nowDubai = now('Asia/Dubai');
        $todayDubai = $nowDubai->toDateString();

        // a) Reject dates in the past (Asia/Dubai)
        if ($normalizedDate < $todayDubai) {
            return [
                'available' => false,
                'remaining_seats' => 0,
                'effective_capacity' => null,
                'reason_code' => 'past_date',
                'message' => 'Selected date is in the past. Please choose today or a future date.',
            ];
        }

        // Resolve base guest capacity from tour (null/0 = unlimited)
        $effectiveCapacity = null;
        if (SchemaCache::hasColumn('tours', 'daily_guest_capacity')) {
            $baseCap = (int) ($tour->daily_guest_capacity ?? 0);
            if ($baseCap > 0) {
                $effectiveCapacity = $baseCap;
            }
        }

        // b) Check TourAvailabilityRule blackouts & capacity overrides
        $explicitZeroOverride = false;
        if (SchemaCache::hasTable('tour_availability_rules')) {
            $rules = TourAvailabilityRule::query()
                ->where('tour_id', $tour->id)
                ->whereDate('start_date', '<=', $normalizedDate)
                ->whereDate('end_date', '>=', $normalizedDate)
                ->get();

            $minOverride = null;
            foreach ($rules as $rule) {
                if ((bool) $rule->is_closed) {
                    $reason = trim((string) ($rule->reason ?? ''));

                    return [
                        'available' => false,
                        'remaining_seats' => 0,
                        'effective_capacity' => 0,
                        'reason_code' => 'blackout_closed',
                        'message' => $reason !== '' ? $reason : 'Selected date is closed for bookings.',
                    ];
                }

                if ($rule->capacity_override !== null) {
                    $overrideVal = max(0, (int) $rule->capacity_override);
                    if ($minOverride === null || $overrideVal < $minOverride) {
                        $minOverride = $overrideVal;
                    }
                }
            }

            if ($minOverride !== null) {
                $effectiveCapacity = $minOverride;
                if ($minOverride === 0) {
                    $explicitZeroOverride = true;
                }
            }
        }

        // c) Check Asia/Dubai same-day & lead-time cut-off rules
        $cutoffTime = SchemaCache::hasColumn('tours', 'cutoff_time_dubai')
            ? trim((string) ($tour->cutoff_time_dubai ?? ''))
            : '';
        $cutoffHours = SchemaCache::hasColumn('tours', 'cutoff_hours_before')
            ? max(0, (int) ($tour->cutoff_hours_before ?? 0))
            : 0;

        if ($normalizedDate === $todayDubai && $cutoffTime !== '' && preg_match('/^([01]?\d|2[0-3]):([0-5]\d)/', $cutoffTime, $m)) {
            $normalizedCutoff = sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
            if ($nowDubai->format('H:i') > $normalizedCutoff) {
                return [
                    'available' => false,
                    'remaining_seats' => 0,
                    'effective_capacity' => $effectiveCapacity,
                    'reason_code' => 'same_day_cutoff_passed',
                    'message' => "Same-day booking cut-off ({$normalizedCutoff} Dubai time) has passed for {$normalizedDate}.",
                ];
            }
        }

        if ($cutoffHours > 0) {
            $anchorTime = ($cutoffTime !== '' && preg_match('/^([01]?\d|2[0-3]):([0-5]\d)/', $cutoffTime, $m))
                ? sprintf('%02d:%02d', (int) $m[1], (int) $m[2])
                : '09:00';
            $leadDeadline = Carbon::parse($normalizedDate.' '.$anchorTime, 'Asia/Dubai')->subHours($cutoffHours);
            if ($nowDubai->greaterThan($leadDeadline)) {
                return [
                    'available' => false,
                    'remaining_seats' => 0,
                    'effective_capacity' => $effectiveCapacity,
                    'reason_code' => 'lead_time_cutoff_passed',
                    'message' => "Bookings for {$normalizedDate} require at least {$cutoffHours} hour(s) advance notice.",
                ];
            }
        }

        if ($explicitZeroOverride) {
            return [
                'available' => false,
                'remaining_seats' => 0,
                'effective_capacity' => 0,
                'reason_code' => 'capacity_exceeded',
                'message' => "Only 0 seat(s) remaining on {$normalizedDate}.",
            ];
        }

        $dailyVehicleCap = SchemaCache::hasColumn('tours', 'daily_vehicle_capacity')
            ? max(0, (int) ($tour->daily_vehicle_capacity ?? 0))
            : 0;

        $remainingSeats = null;
        $needsBookingScan = SchemaCache::hasTable('bookings')
            && (($effectiveCapacity !== null && $effectiveCapacity > 0) || $dailyVehicleCap > 0);

        if ($needsBookingScan) {
            $bookingsQuery = Booking::query()
                ->where('tour_id', $tour->id)
                ->whereDate('tour_date', $normalizedDate)
                ->whereIn('status', self::ACTIVE_BOOKING_STATUSES);

            if ($excludeBookingId !== null) {
                $bookingsQuery->where('id', '!=', $excludeBookingId);
            }

            $activeBookings = $bookingsQuery->get(['id', 'adults', 'children']);
            $bookedGuests = 0;
            $bookedVehicles = 0;

            foreach ($activeBookings as $b) {
                $guestsInBooking = max(0, (int) $b->adults) + max(0, (int) $b->children);
                $bookedGuests += $guestsInBooking;
                $bookedVehicles += (int) ceil(max(1, $guestsInBooking) / 6);
            }

            // d) Guest capacity check
            if ($effectiveCapacity !== null && $effectiveCapacity > 0) {
                $remainingSeats = max(0, $effectiveCapacity - $bookedGuests);
                if ($requestedGuests > $remainingSeats) {
                    return [
                        'available' => false,
                        'remaining_seats' => $remainingSeats,
                        'effective_capacity' => $effectiveCapacity,
                        'reason_code' => 'capacity_exceeded',
                        'message' => "Only {$remainingSeats} seat(s) remaining on {$normalizedDate}.",
                    ];
                }
            }

            // e) Daily vehicle fleet capacity check
            if ($dailyVehicleCap > 0) {
                $requestedVehicles = (int) ceil($requestedGuests / 6);
                if (($bookedVehicles + $requestedVehicles) > $dailyVehicleCap) {
                    $remainingVehicles = max(0, $dailyVehicleCap - $bookedVehicles);
                    $vehicleSeatLimit = $remainingVehicles * 6;
                    $finalRemaining = $remainingSeats !== null
                        ? min($remainingSeats, $vehicleSeatLimit)
                        : $vehicleSeatLimit;

                    return [
                        'available' => false,
                        'remaining_seats' => $finalRemaining,
                        'effective_capacity' => $effectiveCapacity,
                        'reason_code' => 'vehicle_capacity_exceeded',
                        'message' => "Daily vehicle capacity reached for {$normalizedDate} ({$remainingVehicles} vehicle(s) remaining).",
                    ];
                }
            }
        }

        return [
            'available' => true,
            'remaining_seats' => $remainingSeats,
            'effective_capacity' => $effectiveCapacity,
            'reason_code' => null,
            'message' => null,
        ];
    }

    /**
     * Resolve dynamic yield-adjusted unit price for a tour/tier on a given date.
     *
     * @return array{
     *     unit_price: float,
     *     base_price: float,
     *     adjustment_aed: float,
     *     applied_rules: list<string>
     * }
     */
    public function resolveAdjustedUnitPrice(
        float $basePrice,
        int $tourId,
        ?int $tierId = null,
        ?string $dateYmd = null,
        ?float $occupancyPct = null
    ): array {
        // CRITICAL BACKWARD COMPATIBILITY
        if ($dateYmd === null || trim($dateYmd) === '' || ! SchemaCache::hasTable('tour_pricing_rules')) {
            return [
                'unit_price' => $basePrice,
                'base_price' => $basePrice,
                'adjustment_aed' => 0.0,
                'applied_rules' => [],
            ];
        }

        try {
            $targetDate = Carbon::parse($dateYmd, 'Asia/Dubai')->startOfDay();
            $normalizedDate = $targetDate->toDateString();
        } catch (\Throwable) {
            return [
                'unit_price' => $basePrice,
                'base_price' => $basePrice,
                'adjustment_aed' => 0.0,
                'applied_rules' => [],
            ];
        }

        $rules = TourPricingRule::query()
            ->where('is_active', true)
            ->where(function ($q) use ($tourId): void {
                $q->whereNull('tour_id')->orWhere('tour_id', $tourId);
            })
            ->where(function ($q) use ($tierId): void {
                $q->whereNull('tier_id');
                if ($tierId !== null && $tierId > 0) {
                    $q->orWhere('tier_id', $tierId);
                }
            })
            ->orderByDesc('priority')
            ->orderBy('id')
            ->get();

        if ($rules->isEmpty()) {
            return [
                'unit_price' => $basePrice,
                'base_price' => $basePrice,
                'adjustment_aed' => 0.0,
                'applied_rules' => [],
            ];
        }

        $isoDow = (int) $targetDate->dayOfWeekIso; // 1 (Mon) .. 7 (Sun)
        $daysAhead = (int) now('Asia/Dubai')->startOfDay()->diffInDays($targetDate, false);
        $computedOccupancy = $occupancyPct;

        $totalDelta = 0.0;
        $appliedRules = [];

        foreach ($rules as $rule) {
            $matched = false;

            switch ((string) $rule->rule_type) {
                case 'seasonal':
                    if ($rule->start_date !== null && $rule->end_date !== null) {
                        $startStr = $rule->start_date->toDateString();
                        $endStr = $rule->end_date->toDateString();
                        $matched = ($startStr <= $normalizedDate && $endStr >= $normalizedDate);
                    }
                    break;

                case 'day_of_week':
                    $rawDays = is_array($rule->days_of_week) ? $rule->days_of_week : [];
                    $normalizedDays = array_map(static function ($day): int {
                        $d = (int) $day;

                        return $d === 0 ? 7 : $d;
                    }, $rawDays);

                    if (! empty($normalizedDays) && in_array($isoDow, $normalizedDays, true)) {
                        $withinWindow = true;
                        if ($rule->start_date !== null && $rule->start_date->toDateString() > $normalizedDate) {
                            $withinWindow = false;
                        }
                        if ($rule->end_date !== null && $rule->end_date->toDateString() < $normalizedDate) {
                            $withinWindow = false;
                        }
                        $matched = $withinWindow;
                    }
                    break;

                case 'early_bird':
                    if ($rule->min_days_ahead !== null && $daysAhead >= (int) $rule->min_days_ahead) {
                        $matched = true;
                    }
                    break;

                case 'occupancy_surge':
                    if ($rule->min_occupancy_pct !== null) {
                        if ($computedOccupancy === null) {
                            $computedOccupancy = $this->computeOccupancyPercent($tourId, $normalizedDate);
                        }
                        if ($computedOccupancy >= (int) $rule->min_occupancy_pct) {
                            $matched = true;
                        }
                    }
                    break;
            }

            if (! $matched) {
                continue;
            }

            $delta = ($rule->adjustment_type === 'fixed_aed')
                ? (float) $rule->adjustment_value
                : round($basePrice * (((float) $rule->adjustment_value) / 100), 2);

            $totalDelta += $delta;
            $appliedRules[] = (string) $rule->name;
        }

        if (empty($appliedRules)) {
            return [
                'unit_price' => $basePrice,
                'base_price' => $basePrice,
                'adjustment_aed' => 0.0,
                'applied_rules' => [],
            ];
        }

        $adjusted = max(1.0, round($basePrice + $totalDelta, 2));

        return [
            'unit_price' => $adjusted,
            'base_price' => round($basePrice, 2),
            'adjustment_aed' => round($adjusted - $basePrice, 2),
            'applied_rules' => $appliedRules,
        ];
    }

    /**
     * Compute current occupancy percentage (0..100+) for a tour on a specific YYYY-MM-DD date.
     */
    public function computeOccupancyPercent(int $tourId, string $dateYmd, ?int $excludeBookingId = null): float
    {
        if (! SchemaCache::hasTable('bookings')) {
            return 0.0;
        }

        $effectiveCapacity = null;

        if (SchemaCache::hasTable('tour_availability_rules')) {
            $override = TourAvailabilityRule::query()
                ->where('tour_id', $tourId)
                ->whereDate('start_date', '<=', $dateYmd)
                ->whereDate('end_date', '>=', $dateYmd)
                ->whereNotNull('capacity_override')
                ->min('capacity_override');

            if ($override !== null) {
                $effectiveCapacity = (int) $override;
            }
        }

        if ($effectiveCapacity === null && SchemaCache::hasColumn('tours', 'daily_guest_capacity')) {
            $tourCap = (int) (Tour::where('id', $tourId)->value('daily_guest_capacity') ?? 0);
            if ($tourCap > 0) {
                $effectiveCapacity = $tourCap;
            }
        }

        if ($effectiveCapacity === null || $effectiveCapacity <= 0) {
            return 0.0;
        }

        $query = Booking::query()
            ->where('tour_id', $tourId)
            ->whereDate('tour_date', $dateYmd)
            ->whereIn('status', self::ACTIVE_BOOKING_STATUSES);

        if ($excludeBookingId !== null) {
            $query->where('id', '!=', $excludeBookingId);
        }

        $bookedGuests = (int) $query->get(['adults', 'children'])
            ->sum(static fn ($b): int => max(0, (int) $b->adults) + max(0, (int) $b->children));

        return round(($bookedGuests / $effectiveCapacity) * 100, 2);
    }
}
