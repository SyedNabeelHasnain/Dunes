<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\TaxInvoice;
use App\Models\TourCostRule;
use App\Support\SchemaCache;

class FinancialLedgerService
{
    /**
     * Compute true net-profit P&L, UAE 5% VAT liability, payment collection split,
     * supplier/camp COGS, gateway fees, and partner commissions over a period.
     *
     * @return array{
     *     from_date: string,
     *     to_date: string,
     *     tour_id: ?int,
     *     date_field: string,
     *     bookings_count: int,
     *     guests_count: int,
     *     cost_rule_coverage_pct: float,
     *     gross_revenue: float,
     *     net_ex_vat_revenue: float,
     *     vat_collected_5pct: float,
     *     ziina_online_collected: float,
     *     cash_on_pickup_collected: float,
     *     outstanding_balance_due: float,
     *     supplier_and_camp_cogs: float,
     *     gateway_fees_estimated: float,
     *     partner_commissions_total: float,
     *     true_net_profit: float,
     *     net_margin_pct: float,
     *     by_tour: list<array<string, mixed>>,
     *     by_channel: list<array<string, mixed>>,
     *     rows: list<array<string, mixed>>
     * }
     */
    public function computePeriodSummary(
        string $fromDate,
        string $toDate,
        ?int $tourId = null,
        string $dateField = 'tour_date'
    ): array {
        $column = in_array($dateField, ['tour_date', 'created_at'], true) ? $dateField : 'tour_date';

        $query = Booking::query()
            ->with(['tour:id,name,slug', 'tier:id,name,display_name'])
            ->whereIn('status', ['confirmed', 'completed'])
            ->whereDate($column, '>=', $fromDate)
            ->whereDate($column, '<=', $toDate)
            ->orderByDesc($column)
            ->orderByDesc('id');

        if ($tourId !== null && $tourId > 0) {
            $query->where('tour_id', $tourId);
        }

        $bookings = $query->get();

        // Index cost rules: specific (tour_id:tier_id) + fallback (tour_id:*)
        $specificRules = [];
        $fallbackRules = [];
        if (SchemaCache::hasTable('tour_cost_rules')) {
            foreach (TourCostRule::query()->orderByDesc('id')->get() as $rule) {
                if ($rule->tier_id !== null) {
                    $key = $rule->tour_id.':'.$rule->tier_id;
                    if (! isset($specificRules[$key])) {
                        $specificRules[$key] = $rule;
                    }
                } else {
                    $key = (string) $rule->tour_id;
                    if (! isset($fallbackRules[$key])) {
                        $fallbackRules[$key] = $rule;
                    }
                }
            }
        }

        // Index existing tax invoice numbers for quick reference in ledger rows
        $invoiceNumbersByBooking = [];
        if (SchemaCache::hasTable('tax_invoices') && $bookings->isNotEmpty()) {
            $invoiceNumbersByBooking = TaxInvoice::query()
                ->whereIn('booking_id', $bookings->pluck('id')->all())
                ->pluck('invoice_number', 'booking_id')
                ->all();
        }

        $hasPartnerCommissionCol = SchemaCache::hasColumn('bookings', 'partner_commission');

        $grossRevenue = 0.0;
        $netExVatRevenue = 0.0;
        $vatCollected = 0.0;
        $ziinaOnlineCollected = 0.0;
        $cashOnPickupCollected = 0.0;
        $outstandingBalanceDue = 0.0;
        $supplierCogsTotal = 0.0;
        $gatewayFeesTotal = 0.0;
        $partnerCommissionsTotal = 0.0;
        $totalGuests = 0;
        $matchedCostRuleCount = 0;

        $tourBuckets = [];
        $channelBuckets = [];
        $rows = [];

        foreach ($bookings as $booking) {
            $gross = round(max(0.0, (float) $booking->total), 2);
            $netExVat = round($gross / 1.05, 2);
            $vat5 = round($gross - $netExVat, 2);

            $paymentMethod = strtolower(trim((string) ($booking->payment_method ?? 'cash')));
            $paymentStatus = strtolower(trim((string) ($booking->payment_status ?? 'unpaid')));

            $paidAmount = ($paymentStatus === 'paid')
                ? $gross
                : round(min($gross, max(0.0, (float) ($booking->payment_amount ?? 0.0))), 2);

            $balanceDue = max(0.0, round($gross - $paidAmount, 2));

            $isCash = ($paymentMethod === 'cash');
            $onlineCollected = $isCash ? 0.0 : $paidAmount;
            $cashCollected = $isCash ? $paidAmount : 0.0;

            $adults = max(0, (int) ($booking->adults ?? 0));
            $children = max(0, (int) ($booking->children ?? 0));
            $guests = $adults + $children;
            $vehicles = (int) ceil(max(1, $guests) / 6);

            $specificKey = ((int) $booking->tour_id).':'.((int) ($booking->tier_id ?? 0));
            $fallbackKey = (string) ((int) $booking->tour_id);
            $costRule = $specificRules[$specificKey] ?? ($fallbackRules[$fallbackKey] ?? null);

            $cogs = 0.0;
            $gatewayFee = 0.0;

            if ($costRule !== null) {
                $matchedCostRuleCount++;
                $cogs = round(
                    ($adults * (float) $costRule->adult_unit_cost)
                    + ($children * (float) $costRule->child_unit_cost)
                    + ($vehicles * (float) $costRule->vehicle_dispatch_cost),
                    2
                );

                if (! $isCash && $paidAmount > 0) {
                    $gatewayFee = round(
                        ($paidAmount * (((float) $costRule->gateway_fee_pct) / 100))
                        + (float) $costRule->gateway_fixed_aed,
                        2
                    );
                }
            }

            $partnerCommission = $hasPartnerCommissionCol
                ? round(max(0.0, (float) ($booking->partner_commission ?? 0.0)), 2)
                : 0.0;

            $rowProfit = round($netExVat - $cogs - $gatewayFee - $partnerCommission, 2);
            $rowMarginPct = $netExVat > 0 ? round(($rowProfit / $netExVat) * 100, 2) : 0.0;

            $grossRevenue += $gross;
            $netExVatRevenue += $netExVat;
            $vatCollected += $vat5;
            $ziinaOnlineCollected += $onlineCollected;
            $cashOnPickupCollected += $cashCollected;
            $outstandingBalanceDue += $balanceDue;
            $supplierCogsTotal += $cogs;
            $gatewayFeesTotal += $gatewayFee;
            $partnerCommissionsTotal += $partnerCommission;
            $totalGuests += $guests;

            $tId = (int) ($booking->tour_id ?? 0);
            $tName = (string) ($booking->tour_name ?: ($booking->tour?->name ?? 'Unassigned Tour'));
            if (! isset($tourBuckets[$tId])) {
                $tourBuckets[$tId] = [
                    'tour_id' => $tId,
                    'tour_name' => $tName,
                    'bookings_count' => 0,
                    'guests_count' => 0,
                    'gross_revenue' => 0.0,
                    'net_ex_vat_revenue' => 0.0,
                    'vat_collected_5pct' => 0.0,
                    'supplier_and_camp_cogs' => 0.0,
                    'gateway_fees_estimated' => 0.0,
                    'partner_commissions_total' => 0.0,
                    'true_net_profit' => 0.0,
                    'net_margin_pct' => 0.0,
                ];
            }
            $tourBuckets[$tId]['bookings_count']++;
            $tourBuckets[$tId]['guests_count'] += $guests;
            $tourBuckets[$tId]['gross_revenue'] += $gross;
            $tourBuckets[$tId]['net_ex_vat_revenue'] += $netExVat;
            $tourBuckets[$tId]['vat_collected_5pct'] += $vat5;
            $tourBuckets[$tId]['supplier_and_camp_cogs'] += $cogs;
            $tourBuckets[$tId]['gateway_fees_estimated'] += $gatewayFee;
            $tourBuckets[$tId]['partner_commissions_total'] += $partnerCommission;
            $tourBuckets[$tId]['true_net_profit'] += $rowProfit;

            $channelName = trim((string) ($booking->traffic_channel ?? ''));
            if ($channelName === '') {
                $channelName = 'Direct / Unknown';
            }
            if (! isset($channelBuckets[$channelName])) {
                $channelBuckets[$channelName] = [
                    'channel' => $channelName,
                    'bookings_count' => 0,
                    'guests_count' => 0,
                    'gross_revenue' => 0.0,
                    'net_ex_vat_revenue' => 0.0,
                    'vat_collected_5pct' => 0.0,
                    'supplier_and_camp_cogs' => 0.0,
                    'gateway_fees_estimated' => 0.0,
                    'partner_commissions_total' => 0.0,
                    'true_net_profit' => 0.0,
                    'net_margin_pct' => 0.0,
                ];
            }
            $channelBuckets[$channelName]['bookings_count']++;
            $channelBuckets[$channelName]['guests_count'] += $guests;
            $channelBuckets[$channelName]['gross_revenue'] += $gross;
            $channelBuckets[$channelName]['net_ex_vat_revenue'] += $netExVat;
            $channelBuckets[$channelName]['vat_collected_5pct'] += $vat5;
            $channelBuckets[$channelName]['supplier_and_camp_cogs'] += $cogs;
            $channelBuckets[$channelName]['gateway_fees_estimated'] += $gatewayFee;
            $channelBuckets[$channelName]['partner_commissions_total'] += $partnerCommission;
            $channelBuckets[$channelName]['true_net_profit'] += $rowProfit;

            $rows[] = [
                'booking_id' => (int) $booking->id,
                'reference' => (string) $booking->reference,
                'tour_date' => $booking->tour_date ? $booking->tour_date->toDateString() : null,
                'created_at' => $booking->created_at ? $booking->created_at->toDateString() : null,
                'status' => (string) $booking->status,
                'customer_name' => (string) ($booking->name ?? ''),
                'tour_id' => $tId,
                'tour_name' => $tName,
                'tier_name' => (string) ($booking->tier_name ?: ($booking->tier?->display_name ?: ($booking->tier?->name ?? ''))),
                'adults' => $adults,
                'children' => $children,
                'vehicles' => $vehicles,
                'traffic_channel' => $channelName,
                'payment_method' => $paymentMethod,
                'payment_status' => $paymentStatus,
                'invoice_number' => $invoiceNumbersByBooking[$booking->id] ?? null,
                'has_cost_rule' => $costRule !== null,
                'gross_revenue' => $gross,
                'net_ex_vat_revenue' => $netExVat,
                'vat_collected_5pct' => $vat5,
                'ziina_online_collected' => $onlineCollected,
                'cash_on_pickup_collected' => $cashCollected,
                'outstanding_balance_due' => $balanceDue,
                'supplier_and_camp_cogs' => $cogs,
                'gateway_fees_estimated' => $gatewayFee,
                'partner_commissions_total' => $partnerCommission,
                'true_net_profit' => $rowProfit,
                'net_margin_pct' => $rowMarginPct,
            ];
        }

        $byTour = [];
        foreach ($tourBuckets as $tb) {
            $tb['gross_revenue'] = round($tb['gross_revenue'], 2);
            $tb['net_ex_vat_revenue'] = round($tb['net_ex_vat_revenue'], 2);
            $tb['vat_collected_5pct'] = round($tb['vat_collected_5pct'], 2);
            $tb['supplier_and_camp_cogs'] = round($tb['supplier_and_camp_cogs'], 2);
            $tb['gateway_fees_estimated'] = round($tb['gateway_fees_estimated'], 2);
            $tb['partner_commissions_total'] = round($tb['partner_commissions_total'], 2);
            $tb['true_net_profit'] = round($tb['true_net_profit'], 2);
            $tb['net_margin_pct'] = $tb['net_ex_vat_revenue'] > 0
                ? round(($tb['true_net_profit'] / $tb['net_ex_vat_revenue']) * 100, 2)
                : 0.0;
            $byTour[] = $tb;
        }
        usort($byTour, static fn (array $a, array $b): int => $b['gross_revenue'] <=> $a['gross_revenue']);

        $byChannel = [];
        foreach ($channelBuckets as $cb) {
            $cb['gross_revenue'] = round($cb['gross_revenue'], 2);
            $cb['net_ex_vat_revenue'] = round($cb['net_ex_vat_revenue'], 2);
            $cb['vat_collected_5pct'] = round($cb['vat_collected_5pct'], 2);
            $cb['supplier_and_camp_cogs'] = round($cb['supplier_and_camp_cogs'], 2);
            $cb['gateway_fees_estimated'] = round($cb['gateway_fees_estimated'], 2);
            $cb['partner_commissions_total'] = round($cb['partner_commissions_total'], 2);
            $cb['true_net_profit'] = round($cb['true_net_profit'], 2);
            $cb['net_margin_pct'] = $cb['net_ex_vat_revenue'] > 0
                ? round(($cb['true_net_profit'] / $cb['net_ex_vat_revenue']) * 100, 2)
                : 0.0;
            $byChannel[] = $cb;
        }
        usort($byChannel, static fn (array $a, array $b): int => $b['gross_revenue'] <=> $a['gross_revenue']);

        $grossRevenue = round($grossRevenue, 2);
        $netExVatRevenue = round($netExVatRevenue, 2);
        $vatCollected = round($vatCollected, 2);
        $ziinaOnlineCollected = round($ziinaOnlineCollected, 2);
        $cashOnPickupCollected = round($cashOnPickupCollected, 2);
        $outstandingBalanceDue = round($outstandingBalanceDue, 2);
        $supplierCogsTotal = round($supplierCogsTotal, 2);
        $gatewayFeesTotal = round($gatewayFeesTotal, 2);
        $partnerCommissionsTotal = round($partnerCommissionsTotal, 2);

        $trueNetProfit = round(
            $netExVatRevenue - $supplierCogsTotal - $gatewayFeesTotal - $partnerCommissionsTotal,
            2
        );
        $netMarginPct = $netExVatRevenue > 0
            ? round(($trueNetProfit / $netExVatRevenue) * 100, 2)
            : 0.0;

        $bookingsCount = $bookings->count();
        $coveragePct = $bookingsCount > 0
            ? round(($matchedCostRuleCount / $bookingsCount) * 100, 1)
            : 0.0;

        return [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'tour_id' => $tourId,
            'date_field' => $column,
            'bookings_count' => $bookingsCount,
            'guests_count' => $totalGuests,
            'cost_rule_coverage_pct' => $coveragePct,
            'gross_revenue' => $grossRevenue,
            'net_ex_vat_revenue' => $netExVatRevenue,
            'vat_collected_5pct' => $vatCollected,
            'ziina_online_collected' => $ziinaOnlineCollected,
            'cash_on_pickup_collected' => $cashOnPickupCollected,
            'outstanding_balance_due' => $outstandingBalanceDue,
            'supplier_and_camp_cogs' => $supplierCogsTotal,
            'gateway_fees_estimated' => $gatewayFeesTotal,
            'partner_commissions_total' => $partnerCommissionsTotal,
            'true_net_profit' => $trueNetProfit,
            'net_margin_pct' => $netMarginPct,
            'by_tour' => $byTour,
            'by_channel' => $byChannel,
            'rows' => $rows,
        ];
    }
}
