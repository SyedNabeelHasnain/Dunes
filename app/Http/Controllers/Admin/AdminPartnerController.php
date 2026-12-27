<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\B2bPartner;
use App\Models\Booking;
use App\Services\Governance\ConfigAuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminPartnerController extends Controller
{
    public const PARTNER_TYPES = [
        'hotel_concierge' => 'Hotel Concierge',
        'travel_agent' => 'Travel Agent',
        'holiday_home' => 'Holiday Home / Airbnb',
        'affiliate' => 'Affiliate / Creator',
    ];

    public const COMMISSION_TYPES = [
        'percent' => 'Percentage of Net Booking (%)',
        'fixed_per_guest' => 'Fixed AED per Paying Guest',
    ];

    public function __construct(
        protected ConfigAuditService $audit,
    ) {}

    /**
     * List B2B partners with booking counts, revenue, commission, and settlement KPIs.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));
        $partnerType = trim((string) $request->input('partner_type', ''));
        $status = trim((string) $request->input('status', ''));

        $query = B2bPartner::query();

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('company_name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('contact_email', 'like', "%{$search}%")
                    ->orWhere('contact_phone', 'like', "%{$search}%");
            });
        }

        if ($partnerType !== '' && array_key_exists($partnerType, self::PARTNER_TYPES)) {
            $query->where('partner_type', $partnerType);
        }

        if (in_array($status, ['active', 'suspended'], true)) {
            $query->where('status', $status);
        }

        $partners = $query->orderByDesc('id')->get();

        // Single aggregated booking metrics query across all partners (avoids N+1 queries)
        $bookingStats = Booking::query()
            ->whereNotNull('partner_id')
            ->selectRaw("
                partner_id,
                COUNT(CASE WHEN status IN ('confirmed', 'completed', 'pending') THEN 1 END) AS bookings_count,
                COUNT(CASE WHEN status IN ('confirmed', 'completed') THEN 1 END) AS confirmed_bookings_count,
                COALESCE(SUM(CASE WHEN status IN ('confirmed', 'completed') THEN total ELSE 0 END), 0) AS gross_revenue,
                COALESCE(SUM(CASE WHEN status IN ('confirmed', 'completed') THEN partner_commission ELSE 0 END), 0) AS total_commission,
                COALESCE(SUM(CASE WHEN status IN ('confirmed', 'completed') AND partner_settled_at IS NULL THEN partner_commission ELSE 0 END), 0) AS unpaid_commission,
                COALESCE(SUM(CASE WHEN status IN ('confirmed', 'completed') AND partner_settled_at IS NOT NULL THEN partner_commission ELSE 0 END), 0) AS settled_commission,
                COUNT(CASE WHEN status IN ('confirmed', 'completed') AND partner_settled_at IS NULL THEN 1 END) AS unsettled_bookings_count
            ")
            ->groupBy('partner_id')
            ->get()
            ->keyBy('partner_id');

        foreach ($partners as $partner) {
            $stat = $bookingStats->get($partner->id);
            $partner->bookings_count = (int) ($stat->bookings_count ?? 0);
            $partner->confirmed_bookings_count = (int) ($stat->confirmed_bookings_count ?? 0);
            $partner->gross_revenue = round((float) ($stat->gross_revenue ?? 0), 2);
            $partner->total_commission = round((float) ($stat->total_commission ?? 0), 2);
            $partner->unpaid_commission = round((float) ($stat->unpaid_commission ?? 0), 2);
            $partner->settled_commission = round((float) ($stat->settled_commission ?? 0), 2);
            $partner->unsettled_bookings_count = (int) ($stat->unsettled_bookings_count ?? 0);
            $partner->referral_url = url('/?partner='.$partner->code);
            $partner->portal_url = Route::has('partner.portal.show')
                ? route('partner.portal.show', $partner->portal_token)
                : url('/partner/'.$partner->portal_token);
        }

        // Global summary KPIs across all B2B partners
        $kpis = [
            'total_partners' => B2bPartner::count(),
            'active_partners' => B2bPartner::where('status', 'active')->count(),
            'total_bookings' => (int) $bookingStats->sum('bookings_count'),
            'confirmed_bookings' => (int) $bookingStats->sum('confirmed_bookings_count'),
            'gross_revenue' => round((float) $bookingStats->sum('gross_revenue'), 2),
            'total_commission' => round((float) $bookingStats->sum('total_commission'), 2),
            'unpaid_commission' => round((float) $bookingStats->sum('unpaid_commission'), 2),
            'settled_commission' => round((float) $bookingStats->sum('settled_commission'), 2),
        ];

        $partnerTypes = self::PARTNER_TYPES;
        $commissionTypes = self::COMMISSION_TYPES;

        return view('admin.partners.index', compact(
            'partners',
            'kpis',
            'partnerTypes',
            'commissionTypes',
            'search',
            'partnerType',
            'status',
        ));
    }

    /**
     * Create a new B2B partner with unique uppercase code and tokenized portal access.
     */
    public function store(Request $request): RedirectResponse
    {
        $normalizedCode = strtoupper(trim((string) preg_replace('/[^A-Za-z0-9_-]/', '', (string) $request->input('code', ''))));
        $request->merge(['code' => $normalizedCode]);

        $commissionType = (string) $request->input('commission_type', 'percent');
        $maxRate = $commissionType === 'percent' ? 100 : 10000;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'company_name' => ['nullable', 'string', 'max:190'],
            'partner_type' => ['required', Rule::in(array_keys(self::PARTNER_TYPES))],
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9_-]+$/', 'unique:b2b_partners,code'],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'contact_phone' => ['nullable', 'string', 'max:50'],
            'commission_type' => ['required', Rule::in(array_keys(self::COMMISSION_TYPES))],
            'commission_rate' => ['required', 'numeric', 'min:0', "max:{$maxRate}"],
            'guest_discount_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $partner = B2bPartner::create([
            'name' => trim($validated['name']),
            'company_name' => isset($validated['company_name']) && trim($validated['company_name']) !== '' ? trim($validated['company_name']) : null,
            'partner_type' => $validated['partner_type'],
            'code' => $validated['code'],
            'contact_email' => isset($validated['contact_email']) && trim($validated['contact_email']) !== '' ? strtolower(trim($validated['contact_email'])) : null,
            'contact_phone' => isset($validated['contact_phone']) && trim($validated['contact_phone']) !== '' ? trim($validated['contact_phone']) : null,
            'commission_type' => $validated['commission_type'],
            'commission_rate' => round((float) $validated['commission_rate'], 2),
            'guest_discount_pct' => round((float) ($validated['guest_discount_pct'] ?? 0), 2),
            'status' => 'active',
            'notes' => isset($validated['notes']) && trim($validated['notes']) !== '' ? trim($validated['notes']) : null,
        ]);

        $this->audit->log(
            section: 'b2b_partners',
            action: 'created',
            settingKey: "partner:{$partner->code}",
            oldValue: null,
            newValue: $partner->toArray(),
            entityType: B2bPartner::class,
            entityId: $partner->id,
            summary: "Created B2B partner {$partner->name} ({$partner->code}) with {$partner->commission_rate} ({$partner->commission_type}) commission",
            actor: $request->user(),
        );

        return redirect()
            ->route('admin.partners.index')
            ->with('success', "B2B partner \"{$partner->name}\" ({$partner->code}) created with active concierge portal token.");
    }

    /**
     * Update an existing B2B partner profile and commission configuration.
     */
    public function update(Request $request, int $id): RedirectResponse
    {
        $partner = B2bPartner::findOrFail($id);

        $normalizedCode = strtoupper(trim((string) preg_replace('/[^A-Za-z0-9_-]/', '', (string) $request->input('code', ''))));
        $request->merge(['code' => $normalizedCode]);

        $commissionType = (string) $request->input('commission_type', $partner->commission_type);
        $maxRate = $commissionType === 'percent' ? 100 : 10000;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'company_name' => ['nullable', 'string', 'max:190'],
            'partner_type' => ['required', Rule::in(array_keys(self::PARTNER_TYPES))],
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('b2b_partners', 'code')->ignore($partner->id)],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'contact_phone' => ['nullable', 'string', 'max:50'],
            'commission_type' => ['required', Rule::in(array_keys(self::COMMISSION_TYPES))],
            'commission_rate' => ['required', 'numeric', 'min:0', "max:{$maxRate}"],
            'guest_discount_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $oldSnapshot = $partner->toArray();

        $partner->update([
            'name' => trim($validated['name']),
            'company_name' => isset($validated['company_name']) && trim($validated['company_name']) !== '' ? trim($validated['company_name']) : null,
            'partner_type' => $validated['partner_type'],
            'code' => $validated['code'],
            'contact_email' => isset($validated['contact_email']) && trim($validated['contact_email']) !== '' ? strtolower(trim($validated['contact_email'])) : null,
            'contact_phone' => isset($validated['contact_phone']) && trim($validated['contact_phone']) !== '' ? trim($validated['contact_phone']) : null,
            'commission_type' => $validated['commission_type'],
            'commission_rate' => round((float) $validated['commission_rate'], 2),
            'guest_discount_pct' => round((float) ($validated['guest_discount_pct'] ?? 0), 2),
            'notes' => isset($validated['notes']) && trim($validated['notes']) !== '' ? trim($validated['notes']) : null,
        ]);

        $this->audit->log(
            section: 'b2b_partners',
            action: 'updated',
            settingKey: "partner:{$partner->code}",
            oldValue: $oldSnapshot,
            newValue: $partner->fresh()->toArray(),
            entityType: B2bPartner::class,
            entityId: $partner->id,
            summary: "Updated B2B partner {$partner->name} ({$partner->code})",
            actor: $request->user(),
        );

        return back()->with('success', "Updated B2B partner \"{$partner->name}\" ({$partner->code}).");
    }

    /**
     * Toggle partner status between active and suspended.
     */
    public function toggle(Request $request, int $id): RedirectResponse
    {
        $partner = B2bPartner::findOrFail($id);
        $oldStatus = (string) $partner->status;
        $newStatus = $oldStatus === 'active' ? 'suspended' : 'active';

        $partner->update(['status' => $newStatus]);

        $this->audit->log(
            section: 'b2b_partners',
            action: 'status_toggled',
            settingKey: "partner:{$partner->code}",
            oldValue: ['status' => $oldStatus],
            newValue: ['status' => $newStatus],
            entityType: B2bPartner::class,
            entityId: $partner->id,
            summary: "Changed B2B partner {$partner->name} ({$partner->code}) status from {$oldStatus} to {$newStatus}",
            actor: $request->user(),
        );

        return back()->with('success', "Partner \"{$partner->name}\" is now {$newStatus}.");
    }

    /**
     * Stamp partner_settled_at = now() on all unsettled confirmed/completed bookings for this partner.
     */
    public function settle(Request $request, int $id): RedirectResponse
    {
        $partner = B2bPartner::findOrFail($id);

        $settledAt = now();
        $result = DB::transaction(function () use ($partner, $settledAt): array {
            $query = Booking::query()
                ->where('partner_id', $partner->id)
                ->whereIn('status', ['confirmed', 'completed'])
                ->whereNull('partner_settled_at');

            $unsettledAmount = round((float) (clone $query)->sum('partner_commission'), 2);
            $updatedCount = $query->update(['partner_settled_at' => $settledAt]);

            return [
                'count' => $updatedCount,
                'amount' => $unsettledAmount,
            ];
        });

        if ($result['count'] === 0) {
            return back()->with('info', "No unsettled confirmed or completed bookings found for \"{$partner->name}\".");
        }

        $this->audit->log(
            section: 'b2b_partners',
            action: 'commissions_settled',
            settingKey: "partner:{$partner->code}",
            oldValue: [
                'unsettled_bookings' => $result['count'],
                'unsettled_commission_aed' => $result['amount'],
            ],
            newValue: [
                'settled_at' => $settledAt->toIso8601String(),
                'settled_bookings' => $result['count'],
                'settled_commission_aed' => $result['amount'],
            ],
            entityType: B2bPartner::class,
            entityId: $partner->id,
            summary: 'Settled AED '.number_format($result['amount'], 2)." across {$result['count']} booking(s) for B2B partner {$partner->name} ({$partner->code})",
            actor: $request->user(),
        );

        return back()->with(
            'success',
            'Settled AED '.number_format($result['amount'], 2)." across {$result['count']} booking(s) for \"{$partner->name}\"."
        );
    }
}
