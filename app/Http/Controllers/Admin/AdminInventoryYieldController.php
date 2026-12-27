<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Tier;
use App\Models\Tour;
use App\Models\TourAvailabilityRule;
use App\Models\TourPricingRule;
use App\Services\Governance\ConfigAuditService;
use App\Services\TourAvailabilityAndYieldService;
use App\Support\SchemaCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminInventoryYieldController extends Controller
{
    public function __construct(
        protected TourAvailabilityAndYieldService $availabilityYield,
        protected ConfigAuditService $audit,
    ) {}

    /**
     * Inventory capacity, blackout rules, cut-off controls, and dynamic yield pricing dashboard.
     */
    public function index(Request $request)
    {
        $hasAvailabilityTable = SchemaCache::hasTable('tour_availability_rules');
        $hasPricingTable = SchemaCache::hasTable('tour_pricing_rules');
        $hasCapacityCols = SchemaCache::hasColumn('tours', 'daily_guest_capacity');

        $tours = Tour::query()
            ->with(['tiers' => static function ($q): void {
                $q->where('tiers.status', 'active')->orderBy('tiers.priority', 'asc');
            }])
            ->orderBy('priority', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $tiers = Tier::query()
            ->where('status', 'active')
            ->orderBy('priority', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $availabilityRules = $hasAvailabilityTable
            ? TourAvailabilityRule::query()
                ->with('tour:id,name,slug')
                ->orderByDesc('start_date')
                ->orderByDesc('id')
                ->limit(150)
                ->get()
            : collect();

        $pricingRules = $hasPricingTable
            ? TourPricingRule::query()
                ->with(['tour:id,name,slug', 'tier:id,name,display_name'])
                ->orderByDesc('is_active')
                ->orderByDesc('priority')
                ->orderBy('id', 'asc')
                ->limit(150)
                ->get()
            : collect();

        // Build 7-day live operational availability matrix (Asia/Dubai)
        $todayDubai = now('Asia/Dubai')->startOfDay();
        $horizonDates = [];
        for ($offset = 0; $offset < 7; $offset++) {
            $d = $todayDubai->copy()->addDays($offset);
            $horizonDates[] = [
                'ymd' => $d->toDateString(),
                'label' => $d->format('D'),
                'short' => $d->format('M j'),
            ];
        }

        $bookingsByTourDate = [];
        if (SchemaCache::hasTable('bookings')) {
            $startYmd = $horizonDates[0]['ymd'];
            $endYmd = $horizonDates[count($horizonDates) - 1]['ymd'];
            $upcomingBookings = Booking::query()
                ->whereDate('tour_date', '>=', $startYmd)
                ->whereDate('tour_date', '<=', $endYmd)
                ->whereIn('status', ['confirmed', 'completed', 'pending'])
                ->get(['tour_id', 'tour_date', 'adults', 'children']);

            foreach ($upcomingBookings as $b) {
                $dKey = $b->tour_date ? $b->tour_date->toDateString() : '';
                $tKey = (int) $b->tour_id;
                if ($dKey !== '' && $tKey > 0) {
                    $bookingsByTourDate[$tKey][$dKey] = ($bookingsByTourDate[$tKey][$dKey] ?? 0)
                        + max(0, (int) $b->adults) + max(0, (int) $b->children);
                }
            }
        }

        $matrix = [];
        $activeTours = $tours->where('status', 'active');
        foreach ($activeTours as $tour) {
            $days = [];
            foreach ($horizonDates as $dayMeta) {
                $ymd = $dayMeta['ymd'];
                $avail = $this->availabilityYield->checkAvailability($tour, $ymd, 1);
                $booked = (int) ($bookingsByTourDate[$tour->id][$ymd] ?? 0);
                $effCap = $avail['effective_capacity'];
                $occPct = ($effCap !== null && $effCap > 0) ? round(($booked / $effCap) * 100, 1) : null;

                $days[$ymd] = [
                    'available' => $avail['available'],
                    'reason_code' => $avail['reason_code'],
                    'message' => $avail['message'],
                    'booked' => $booked,
                    'remaining' => $avail['remaining_seats'],
                    'capacity' => $effCap,
                    'occupancy_pct' => $occPct,
                ];
            }
            $matrix[$tour->id] = $days;
        }

        $activeBlackoutsCount = $availabilityRules->filter(function ($r) use ($todayDubai): bool {
            return (bool) $r->is_closed && $r->end_date && $r->end_date->toDateString() >= $todayDubai->toDateString();
        })->count();

        $activePricingRulesCount = $pricingRules->where('is_active', true)->count();
        $cappedToursCount = $tours->filter(static fn ($t): bool => (int) ($t->daily_guest_capacity ?? 0) > 0 || (int) ($t->daily_vehicle_capacity ?? 0) > 0)->count();
        $waiverToursCount = $tours->filter(static fn ($t): bool => (bool) ($t->requires_waiver ?? false))->count();

        $activeTab = in_array((string) $request->input('tab', 'capacities'), ['capacities', 'blackouts', 'pricing', 'matrix'], true)
            ? (string) $request->input('tab', 'capacities')
            : 'capacities';

        return view('admin.inventory.index', [
            'tours' => $tours,
            'activeTours' => $activeTours,
            'tiers' => $tiers,
            'availabilityRules' => $availabilityRules,
            'pricingRules' => $pricingRules,
            'horizonDates' => $horizonDates,
            'matrix' => $matrix,
            'activeTab' => $activeTab,
            'schemaReady' => $hasAvailabilityTable && $hasPricingTable && $hasCapacityCols,
            'stats' => [
                'total_tours' => $tours->count(),
                'capped_tours' => $cappedToursCount,
                'waiver_tours' => $waiverToursCount,
                'active_blackouts' => $activeBlackoutsCount,
                'active_pricing_rules' => $activePricingRulesCount,
            ],
        ]);
    }

    /**
     * Update daily capacity, vehicle fleet cap, Asia/Dubai cut-off times, and waiver toggle on a Tour.
     */
    public function updateTourSettings(Request $request, Tour $tour): RedirectResponse
    {
        if (! SchemaCache::hasColumn('tours', 'daily_guest_capacity')) {
            return redirect()->route('admin.inventory.index')
                ->with('error', 'Inventory capacity columns are not migrated yet. Please run php artisan migrate.');
        }

        $validated = $request->validate([
            'daily_guest_capacity' => 'nullable|integer|min:0|max:5000',
            'daily_vehicle_capacity' => 'nullable|integer|min:0|max:500',
            'cutoff_time_dubai' => ['nullable', 'string', 'max:8', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'cutoff_hours_before' => 'nullable|integer|min:0|max:720',
            'requires_waiver' => 'nullable|boolean',
        ]);

        $oldValues = [
            'daily_guest_capacity' => $tour->daily_guest_capacity,
            'daily_vehicle_capacity' => $tour->daily_vehicle_capacity,
            'cutoff_time_dubai' => $tour->cutoff_time_dubai,
            'cutoff_hours_before' => $tour->cutoff_hours_before,
            'requires_waiver' => (bool) $tour->requires_waiver,
        ];

        $guestCap = isset($validated['daily_guest_capacity']) && (int) $validated['daily_guest_capacity'] > 0
            ? (int) $validated['daily_guest_capacity']
            : null;
        $vehicleCap = isset($validated['daily_vehicle_capacity']) && (int) $validated['daily_vehicle_capacity'] > 0
            ? (int) $validated['daily_vehicle_capacity']
            : null;
        $cutoffTime = isset($validated['cutoff_time_dubai']) && trim((string) $validated['cutoff_time_dubai']) !== ''
            ? trim((string) $validated['cutoff_time_dubai'])
            : null;
        $cutoffHours = max(0, (int) ($validated['cutoff_hours_before'] ?? 0));
        $requiresWaiver = $request->boolean('requires_waiver');

        $newValues = [
            'daily_guest_capacity' => $guestCap,
            'daily_vehicle_capacity' => $vehicleCap,
            'cutoff_time_dubai' => $cutoffTime,
            'cutoff_hours_before' => $cutoffHours,
            'requires_waiver' => $requiresWaiver,
        ];

        $tour->update($newValues);

        $this->audit->log(
            section: 'inventory',
            action: 'tour_settings_updated',
            settingKey: 'tour_inventory:'.$tour->id,
            oldValue: $oldValues,
            newValue: $newValues,
            entityType: 'tour',
            entityId: (int) $tour->id,
            summary: "Updated inventory capacity & cut-off rules for {$tour->name}",
        );

        return redirect()->route('admin.inventory.index', ['tab' => 'capacities'])
            ->with('success', "Inventory & cut-off rules updated for {$tour->name}.");
    }

    /**
     * Create a blackout date range or date-specific capacity override rule.
     */
    public function storeAvailabilityRule(Request $request): RedirectResponse
    {
        if (! SchemaCache::hasTable('tour_availability_rules')) {
            return redirect()->route('admin.inventory.index', ['tab' => 'blackouts'])
                ->with('error', 'tour_availability_rules table does not exist yet.');
        }

        $validated = $request->validate([
            'tour_id' => 'required|integer|exists:tours,id',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'is_closed' => 'nullable|boolean',
            'capacity_override' => 'nullable|integer|min:0|max:5000',
            'reason' => 'nullable|string|max:255',
        ]);

        $isClosed = $request->boolean('is_closed');
        $capOverride = ($isClosed || ! $request->filled('capacity_override'))
            ? null
            : (int) $validated['capacity_override'];

        if (! $isClosed && $capOverride === null) {
            return redirect()->route('admin.inventory.index', ['tab' => 'blackouts'])
                ->with('error', 'Specify either Close Bookings (Blackout) or a numeric Capacity Override.')
                ->withInput();
        }

        $rule = TourAvailabilityRule::create([
            'tour_id' => (int) $validated['tour_id'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'is_closed' => $isClosed,
            'capacity_override' => $capOverride,
            'reason' => isset($validated['reason']) && trim((string) $validated['reason']) !== '' ? trim((string) $validated['reason']) : null,
            'created_by' => Auth::id(),
        ]);

        $this->audit->log(
            section: 'inventory',
            action: 'availability_rule_created',
            settingKey: 'availability_rule:'.$rule->id,
            oldValue: null,
            newValue: $rule->only(['tour_id', 'start_date', 'end_date', 'is_closed', 'capacity_override', 'reason']),
            entityType: 'tour_availability_rule',
            entityId: (int) $rule->id,
            summary: ($isClosed ? 'Created blackout' : 'Created capacity override')." for tour #{$rule->tour_id} ({$validated['start_date']} to {$validated['end_date']})",
        );

        return redirect()->route('admin.inventory.index', ['tab' => 'blackouts'])
            ->with('success', 'Availability rule saved successfully.');
    }

    /**
     * Delete a blackout or capacity override rule.
     */
    public function destroyAvailabilityRule(int $id): RedirectResponse
    {
        if (! SchemaCache::hasTable('tour_availability_rules')) {
            return redirect()->route('admin.inventory.index', ['tab' => 'blackouts'])
                ->with('error', 'tour_availability_rules table does not exist yet.');
        }

        $rule = TourAvailabilityRule::findOrFail($id);
        $snapshot = $rule->only(['id', 'tour_id', 'start_date', 'end_date', 'is_closed', 'capacity_override', 'reason']);
        $rule->delete();

        $this->audit->log(
            section: 'inventory',
            action: 'availability_rule_deleted',
            settingKey: 'availability_rule:'.$id,
            oldValue: $snapshot,
            newValue: null,
            entityType: 'tour_availability_rule',
            entityId: $id,
            summary: "Deleted availability rule #{$id} for tour #{$snapshot['tour_id']}",
        );

        return redirect()->route('admin.inventory.index', ['tab' => 'blackouts'])
            ->with('success', 'Availability rule removed.');
    }

    /**
     * Create a dynamic seasonal, day-of-week, early-bird, or occupancy-surge pricing rule.
     */
    public function storePricingRule(Request $request): RedirectResponse
    {
        if (! SchemaCache::hasTable('tour_pricing_rules')) {
            return redirect()->route('admin.inventory.index', ['tab' => 'pricing'])
                ->with('error', 'tour_pricing_rules table does not exist yet.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:160',
            'tour_id' => 'nullable|integer|exists:tours,id',
            'tier_id' => 'nullable|integer|exists:tiers,id',
            'rule_type' => 'required|string|in:seasonal,day_of_week,early_bird,occupancy_surge',
            'start_date' => 'nullable|date|required_if:rule_type,seasonal',
            'end_date' => 'nullable|date|after_or_equal:start_date|required_if:rule_type,seasonal',
            'days_of_week' => 'nullable|array|required_if:rule_type,day_of_week',
            'days_of_week.*' => 'integer|min:0|max:7',
            'min_days_ahead' => 'nullable|integer|min:1|max:365|required_if:rule_type,early_bird',
            'min_occupancy_pct' => 'nullable|integer|min:1|max:100|required_if:rule_type,occupancy_surge',
            'adjustment_type' => 'required|string|in:percent,fixed_aed',
            'adjustment_value' => 'required|numeric|min:-9500|max:50000',
            'priority' => 'nullable|integer|min:-1000|max:1000',
            'is_active' => 'nullable|boolean',
        ]);

        if ($validated['adjustment_type'] === 'percent' && ((float) $validated['adjustment_value'] < -90 || (float) $validated['adjustment_value'] > 500)) {
            return redirect()->route('admin.inventory.index', ['tab' => 'pricing'])
                ->with('error', 'Percentage adjustments must be between -90% and +500%.')
                ->withInput();
        }

        $ruleType = (string) $validated['rule_type'];
        $daysOfWeek = null;
        if ($ruleType === 'day_of_week' && ! empty($validated['days_of_week'])) {
            $daysOfWeek = array_values(array_unique(array_map(static function ($d): int {
                $i = (int) $d;

                return $i === 0 ? 7 : $i;
            }, $validated['days_of_week'])));
            sort($daysOfWeek);
        }

        $rule = TourPricingRule::create([
            'name' => trim((string) $validated['name']),
            'tour_id' => $request->filled('tour_id') ? (int) $validated['tour_id'] : null,
            'tier_id' => $request->filled('tier_id') ? (int) $validated['tier_id'] : null,
            'rule_type' => $ruleType,
            'start_date' => in_array($ruleType, ['seasonal', 'day_of_week'], true) && $request->filled('start_date') ? $validated['start_date'] : null,
            'end_date' => in_array($ruleType, ['seasonal', 'day_of_week'], true) && $request->filled('end_date') ? $validated['end_date'] : null,
            'days_of_week' => $daysOfWeek,
            'min_days_ahead' => $ruleType === 'early_bird' ? (int) $validated['min_days_ahead'] : null,
            'min_occupancy_pct' => $ruleType === 'occupancy_surge' ? (int) $validated['min_occupancy_pct'] : null,
            'adjustment_type' => (string) $validated['adjustment_type'],
            'adjustment_value' => round((float) $validated['adjustment_value'], 2),
            'priority' => (int) ($validated['priority'] ?? 0),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        $this->audit->log(
            section: 'inventory',
            action: 'pricing_rule_created',
            settingKey: 'pricing_rule:'.$rule->id,
            oldValue: null,
            newValue: $rule->only(['name', 'tour_id', 'tier_id', 'rule_type', 'adjustment_type', 'adjustment_value', 'priority', 'is_active']),
            entityType: 'tour_pricing_rule',
            entityId: (int) $rule->id,
            summary: "Created yield pricing rule '{$rule->name}' ({$rule->rule_type}, {$rule->adjustment_value} {$rule->adjustment_type})",
        );

        return redirect()->route('admin.inventory.index', ['tab' => 'pricing'])
            ->with('success', "Dynamic pricing rule '{$rule->name}' created.");
    }

    /**
     * Toggle active status on a dynamic pricing rule.
     */
    public function togglePricingRule(int $id): RedirectResponse
    {
        if (! SchemaCache::hasTable('tour_pricing_rules')) {
            return redirect()->route('admin.inventory.index', ['tab' => 'pricing'])
                ->with('error', 'tour_pricing_rules table does not exist yet.');
        }

        $rule = TourPricingRule::findOrFail($id);
        $oldState = (bool) $rule->is_active;
        $rule->is_active = ! $oldState;
        $rule->save();

        $this->audit->log(
            section: 'inventory',
            action: 'pricing_rule_toggled',
            settingKey: 'pricing_rule:'.$rule->id,
            oldValue: ['is_active' => $oldState],
            newValue: ['is_active' => (bool) $rule->is_active],
            entityType: 'tour_pricing_rule',
            entityId: (int) $rule->id,
            summary: ($rule->is_active ? 'Enabled' : 'Paused')." yield pricing rule '{$rule->name}'",
        );

        return redirect()->route('admin.inventory.index', ['tab' => 'pricing'])
            ->with('success', "Pricing rule '{$rule->name}' is now ".($rule->is_active ? 'Active' : 'Paused').'.');
    }

    /**
     * Permanently delete a dynamic pricing rule.
     */
    public function destroyPricingRule(int $id): RedirectResponse
    {
        if (! SchemaCache::hasTable('tour_pricing_rules')) {
            return redirect()->route('admin.inventory.index', ['tab' => 'pricing'])
                ->with('error', 'tour_pricing_rules table does not exist yet.');
        }

        $rule = TourPricingRule::findOrFail($id);
        $snapshot = $rule->only(['id', 'name', 'tour_id', 'tier_id', 'rule_type', 'adjustment_type', 'adjustment_value']);
        $rule->delete();

        $this->audit->log(
            section: 'inventory',
            action: 'pricing_rule_deleted',
            settingKey: 'pricing_rule:'.$id,
            oldValue: $snapshot,
            newValue: null,
            entityType: 'tour_pricing_rule',
            entityId: $id,
            summary: "Deleted yield pricing rule '{$snapshot['name']}'",
        );

        return redirect()->route('admin.inventory.index', ['tab' => 'pricing'])
            ->with('success', "Pricing rule '{$snapshot['name']}' deleted.");
    }
}
