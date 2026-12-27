<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Setting;
use App\Models\TaxInvoice;
use App\Models\Tier;
use App\Models\Tour;
use App\Models\TourCostRule;
use App\Services\FinancialLedgerService;
use App\Services\Governance\ConfigAuditService;
use App\Services\SettingsService;
use App\Services\TaxInvoiceService;
use App\Support\SchemaCache;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminFinanceController extends Controller
{
    public function __construct(
        protected FinancialLedgerService $ledger,
        protected TaxInvoiceService $taxInvoice,
        protected SettingsService $settings,
        protected ConfigAuditService $audit,
    ) {}

    /**
     * Financial P&L Ledger, UAE 5% VAT Summary, Unit Cost Rules & Sequential Tax Invoices.
     */
    public function index(Request $request)
    {
        [$fromDate, $toDate, $tourId, $dateField] = $this->resolveFilters($request);

        $summary = $this->ledger->computePeriodSummary($fromDate, $toDate, $tourId, $dateField);

        $tours = Tour::query()->orderBy('priority', 'asc')->orderBy('id', 'asc')->get(['id', 'name', 'slug', 'status']);
        $tiers = Tier::query()->orderBy('priority', 'asc')->orderBy('id', 'asc')->get(['id', 'name', 'display_name', 'status']);

        $hasCostTable = SchemaCache::hasTable('tour_cost_rules');
        $hasInvoiceTable = SchemaCache::hasTable('tax_invoices');

        $costRules = $hasCostTable
            ? TourCostRule::query()
                ->with(['tour:id,name,slug', 'tier:id,name,display_name'])
                ->orderBy('tour_id')
                ->orderBy('tier_id')
                ->get()
            : collect();

        $recentInvoices = $hasInvoiceTable
            ? TaxInvoice::query()
                ->with('booking:id,reference,tour_name,tour_date,status,payment_status')
                ->orderByDesc('id')
                ->limit(40)
                ->get()
            : collect();

        $companyTrn = trim((string) $this->settings->get('company_trn_number', '100000000000003'));
        $companyLegalName = trim((string) $this->settings->get('company_legal_name', 'DUNES DISCOVERY TOURISM LLC'));

        $activeTab = in_array((string) $request->input('tab', 'overview'), ['overview', 'ledger', 'cost_rules', 'invoices'], true)
            ? (string) $request->input('tab', 'overview')
            : 'overview';

        return view('admin.finance.index', [
            'summary' => $summary,
            'filters' => [
                'from_date' => $fromDate,
                'to_date' => $toDate,
                'tour_id' => $tourId,
                'date_field' => $dateField,
            ],
            'tours' => $tours,
            'tiers' => $tiers,
            'costRules' => $costRules,
            'recentInvoices' => $recentInvoices,
            'companyTrn' => $companyTrn,
            'companyLegalName' => $companyLegalName,
            'activeTab' => $activeTab,
            'schemaReady' => $hasCostTable && $hasInvoiceTable,
        ]);
    }

    /**
     * Save UAE FTA Tax Registration Number (TRN) & Registered Company Legal Name.
     */
    public function updateTrn(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_trn_number' => 'required|string|max:40',
            'company_legal_name' => 'required|string|max:190',
        ]);

        $newTrn = trim((string) $validated['company_trn_number']);
        $newLegalName = trim((string) $validated['company_legal_name']);

        $oldValues = [
            'company_trn_number' => (string) $this->settings->get('company_trn_number', ''),
            'company_legal_name' => (string) $this->settings->get('company_legal_name', ''),
        ];

        Setting::setVal('company_trn_number', $newTrn, 'UAE FTA Tax Registration Number (TRN) for VAT Invoices');
        Setting::setVal('company_legal_name', $newLegalName, 'Official legal entity name displayed on UAE Tax Invoices');

        $this->audit->log(
            section: 'finance',
            action: 'trn_settings_updated',
            settingKey: 'company_trn_number',
            oldValue: $oldValues,
            newValue: [
                'company_trn_number' => $newTrn,
                'company_legal_name' => $newLegalName,
            ],
            summary: "Updated UAE VAT entity profile (TRN: {$newTrn})",
        );

        return redirect()->route('admin.finance.index', ['tab' => 'invoices'])
            ->with('success', 'UAE VAT TRN & legal entity details updated.');
    }

    /**
     * Create or update a Tour (+ optional Tier) COGS & Gateway Fee Cost Rule.
     */
    public function storeCostRule(Request $request): RedirectResponse
    {
        if (! SchemaCache::hasTable('tour_cost_rules')) {
            return redirect()->route('admin.finance.index', ['tab' => 'cost_rules'])
                ->with('error', 'tour_cost_rules table does not exist yet.');
        }

        $validated = $request->validate([
            'tour_id' => 'required|integer|exists:tours,id',
            'tier_id' => 'nullable|integer|exists:tiers,id',
            'adult_unit_cost' => 'required|numeric|min:0|max:100000',
            'child_unit_cost' => 'required|numeric|min:0|max:100000',
            'vehicle_dispatch_cost' => 'required|numeric|min:0|max:100000',
            'gateway_fee_pct' => 'required|numeric|min:0|max:30',
            'gateway_fixed_aed' => 'required|numeric|min:0|max:500',
            'notes' => 'nullable|string|max:255',
        ]);

        $tourId = (int) $validated['tour_id'];
        $tierId = $request->filled('tier_id') ? (int) $validated['tier_id'] : null;

        $existing = TourCostRule::where('tour_id', $tourId)
            ->when($tierId === null, static fn ($q) => $q->whereNull('tier_id'), static fn ($q) => $q->where('tier_id', $tierId))
            ->first();

        $oldSnapshot = $existing?->only([
            'adult_unit_cost', 'child_unit_cost', 'vehicle_dispatch_cost',
            'gateway_fee_pct', 'gateway_fixed_aed', 'notes',
        ]);

        $payload = [
            'adult_unit_cost' => round((float) $validated['adult_unit_cost'], 2),
            'child_unit_cost' => round((float) $validated['child_unit_cost'], 2),
            'vehicle_dispatch_cost' => round((float) $validated['vehicle_dispatch_cost'], 2),
            'gateway_fee_pct' => round((float) $validated['gateway_fee_pct'], 2),
            'gateway_fixed_aed' => round((float) $validated['gateway_fixed_aed'], 2),
            'notes' => isset($validated['notes']) && trim((string) $validated['notes']) !== '' ? trim((string) $validated['notes']) : null,
        ];

        if ($existing) {
            $existing->update($payload);
            $rule = $existing;
            $action = 'cost_rule_updated';
        } else {
            $rule = TourCostRule::create(array_merge([
                'tour_id' => $tourId,
                'tier_id' => $tierId,
            ], $payload));
            $action = 'cost_rule_created';
        }

        $this->audit->log(
            section: 'finance',
            action: $action,
            settingKey: 'tour_cost_rule:'.$rule->id,
            oldValue: $oldSnapshot,
            newValue: $rule->only(['tour_id', 'tier_id', 'adult_unit_cost', 'child_unit_cost', 'vehicle_dispatch_cost', 'gateway_fee_pct', 'gateway_fixed_aed', 'notes']),
            entityType: 'tour_cost_rule',
            entityId: (int) $rule->id,
            summary: ($action === 'cost_rule_updated' ? 'Updated' : 'Created')." unit cost rule for tour #{$tourId}".($tierId ? " (tier #{$tierId})" : ' (all tiers)'),
        );

        return redirect()->route('admin.finance.index', ['tab' => 'cost_rules'])
            ->with('success', 'Unit cost rule saved and applied to P&L calculations.');
    }

    /**
     * Delete a Tour Cost Rule.
     */
    public function destroyCostRule(int $id): RedirectResponse
    {
        if (! SchemaCache::hasTable('tour_cost_rules')) {
            return redirect()->route('admin.finance.index', ['tab' => 'cost_rules'])
                ->with('error', 'tour_cost_rules table does not exist yet.');
        }

        $rule = TourCostRule::findOrFail($id);
        $snapshot = $rule->only(['id', 'tour_id', 'tier_id', 'adult_unit_cost', 'child_unit_cost', 'vehicle_dispatch_cost', 'gateway_fee_pct', 'gateway_fixed_aed']);
        $rule->delete();

        $this->audit->log(
            section: 'finance',
            action: 'cost_rule_deleted',
            settingKey: 'tour_cost_rule:'.$id,
            oldValue: $snapshot,
            newValue: null,
            entityType: 'tour_cost_rule',
            entityId: $id,
            summary: "Deleted unit cost rule #{$id} for tour #{$snapshot['tour_id']}",
        );

        return redirect()->route('admin.finance.index', ['tab' => 'cost_rules'])
            ->with('success', 'Unit cost rule removed.');
    }

    /**
     * Generate/retrieve sequential UAE 5% VAT Tax Invoice PDF for a Booking.
     */
    public function downloadTaxInvoice(Booking $booking): Response
    {
        if (! SchemaCache::hasTable('tax_invoices')) {
            abort(503, 'Tax invoices table is not migrated yet.');
        }

        $response = $this->taxInvoice->renderPdfResponse($booking);

        $this->audit->log(
            section: 'finance',
            action: 'tax_invoice_downloaded',
            settingKey: 'booking:'.$booking->reference,
            oldValue: null,
            newValue: ['booking_id' => $booking->id, 'reference' => $booking->reference],
            entityType: 'booking',
            entityId: (int) $booking->id,
            summary: "Issued/downloaded UAE Tax Invoice PDF for booking #{$booking->reference}",
        );

        return $response;
    }

    /**
     * Export booking-level P&L & UAE VAT ledger CSV for the selected period.
     */
    public function exportCsv(Request $request): Response
    {
        [$fromDate, $toDate, $tourId, $dateField] = $this->resolveFilters($request);
        $summary = $this->ledger->computePeriodSummary($fromDate, $toDate, $tourId, $dateField);

        $headers = [
            'Reference',
            'Tour Date',
            'Booked Date',
            'Status',
            'Guest Name',
            'Tour',
            'Tier',
            'Adults',
            'Children',
            'Vehicles',
            'Traffic Channel',
            'Payment Method',
            'Payment Status',
            'Tax Invoice #',
            'Gross Revenue (AED)',
            'Net Ex-VAT (AED)',
            'VAT 5% (AED)',
            'Online Collected (AED)',
            'Cash Collected (AED)',
            'Balance Due (AED)',
            'Supplier & Camp COGS (AED)',
            'Gateway Fee Est. (AED)',
            'Partner Commission (AED)',
            'True Net Profit (AED)',
            'Net Margin (%)',
        ];

        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $headers);

        foreach ($summary['rows'] as $row) {
            fputcsv($handle, [
                $this->sanitizeCsvCell((string) $row['reference']),
                (string) ($row['tour_date'] ?? ''),
                (string) ($row['created_at'] ?? ''),
                (string) $row['status'],
                $this->sanitizeCsvCell((string) $row['customer_name']),
                $this->sanitizeCsvCell((string) $row['tour_name']),
                $this->sanitizeCsvCell((string) $row['tier_name']),
                (int) $row['adults'],
                (int) $row['children'],
                (int) $row['vehicles'],
                $this->sanitizeCsvCell((string) $row['traffic_channel']),
                (string) $row['payment_method'],
                (string) $row['payment_status'],
                (string) ($row['invoice_number'] ?? ''),
                number_format((float) $row['gross_revenue'], 2, '.', ''),
                number_format((float) $row['net_ex_vat_revenue'], 2, '.', ''),
                number_format((float) $row['vat_collected_5pct'], 2, '.', ''),
                number_format((float) $row['ziina_online_collected'], 2, '.', ''),
                number_format((float) $row['cash_on_pickup_collected'], 2, '.', ''),
                number_format((float) $row['outstanding_balance_due'], 2, '.', ''),
                number_format((float) $row['supplier_and_camp_cogs'], 2, '.', ''),
                number_format((float) $row['gateway_fees_estimated'], 2, '.', ''),
                number_format((float) $row['partner_commissions_total'], 2, '.', ''),
                number_format((float) $row['true_net_profit'], 2, '.', ''),
                number_format((float) $row['net_margin_pct'], 2, '.', ''),
            ]);
        }

        // Totals footer row
        fputcsv($handle, [
            'TOTAL',
            "{$fromDate} to {$toDate}",
            '',
            $summary['bookings_count'].' bookings',
            '',
            '',
            '',
            '',
            $summary['guests_count'].' guests',
            '',
            '',
            '',
            '',
            '',
            number_format((float) $summary['gross_revenue'], 2, '.', ''),
            number_format((float) $summary['net_ex_vat_revenue'], 2, '.', ''),
            number_format((float) $summary['vat_collected_5pct'], 2, '.', ''),
            number_format((float) $summary['ziina_online_collected'], 2, '.', ''),
            number_format((float) $summary['cash_on_pickup_collected'], 2, '.', ''),
            number_format((float) $summary['outstanding_balance_due'], 2, '.', ''),
            number_format((float) $summary['supplier_and_camp_cogs'], 2, '.', ''),
            number_format((float) $summary['gateway_fees_estimated'], 2, '.', ''),
            number_format((float) $summary['partner_commissions_total'], 2, '.', ''),
            number_format((float) $summary['true_net_profit'], 2, '.', ''),
            number_format((float) $summary['net_margin_pct'], 2, '.', ''),
        ]);

        rewind($handle);
        $csvContent = (string) stream_get_contents($handle);
        fclose($handle);

        $filename = "dunes-financial-ledger-{$fromDate}-to-{$toDate}.csv";

        $this->audit->log(
            section: 'finance',
            action: 'financial_ledger_exported',
            settingKey: "ledger:{$fromDate}:{$toDate}",
            oldValue: null,
            newValue: [
                'filename' => $filename,
                'bookings_count' => $summary['bookings_count'],
                'gross_revenue' => $summary['gross_revenue'],
                'true_net_profit' => $summary['true_net_profit'],
            ],
            summary: "Exported P&L Financial Ledger CSV ({$fromDate} to {$toDate}, {$summary['bookings_count']} bookings)",
        );

        return response($csvContent, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * @return array{0: string, 1: string, 2: ?int, 3: string}
     */
    protected function resolveFilters(Request $request): array
    {
        $nowDubai = now('Asia/Dubai');
        $defaultFrom = $nowDubai->copy()->startOfMonth()->toDateString();
        $defaultTo = $nowDubai->copy()->endOfMonth()->toDateString();

        $fromDate = $this->parseDateOrDefault($request->input('from_date'), $defaultFrom);
        $toDate = $this->parseDateOrDefault($request->input('to_date'), $defaultTo);
        if ($fromDate > $toDate) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }

        $tourId = $request->filled('tour_id') ? max(0, (int) $request->input('tour_id')) : null;
        if ($tourId === 0) {
            $tourId = null;
        }

        $dateField = in_array((string) $request->input('date_field', 'tour_date'), ['tour_date', 'created_at'], true)
            ? (string) $request->input('date_field', 'tour_date')
            : 'tour_date';

        return [$fromDate, $toDate, $tourId, $dateField];
    }

    protected function parseDateOrDefault(mixed $raw, string $default): string
    {
        if (! is_string($raw) || trim($raw) === '') {
            return $default;
        }

        try {
            return Carbon::parse($raw, 'Asia/Dubai')->toDateString();
        } catch (\Throwable) {
            return $default;
        }
    }

    protected function sanitizeCsvCell(string $value): string
    {
        $trimmed = ltrim($value);
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
