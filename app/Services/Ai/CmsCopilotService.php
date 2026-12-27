<?php

namespace App\Services\Ai;

use App\Models\AuditRun;
use App\Models\Booking;
use App\Models\Tour;
use App\Models\TourAvailabilityRule;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WhatsappInquiry;
use App\Services\ExecutiveAnomalyAndBriefingService;
use App\Services\FinancialLedgerService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CmsCopilotService
{
    public function __construct(
        protected ExecutiveAnomalyAndBriefingService $briefingService,
        protected LlmGatewayService $llm,
    ) {}

    /**
     * Answer an operational, financial, CRM, inventory, or technical health question
     * grounded strictly on RBAC-authorized live SQL facts.
     *
     * @return array{
     *   authorized: bool,
     *   intent: string,
     *   required_permission?: string,
     *   answer: string,
     *   facts: array<string, mixed>,
     *   recommendations: array<int, string>,
     *   llm_enhanced: bool
     * }
     */
    public function ask(string $question, User $user): array
    {
        $intent = $this->classifyIntent($question);

        // Enforce domain-specific RBAC before running SQL analyzers
        $rbacCheck = $this->verifyPermissionForIntent($intent, $user);
        if (! $rbacCheck['allowed']) {
            return [
                'authorized' => false,
                'intent' => $intent,
                'required_permission' => $rbacCheck['required_permission'],
                'answer' => sprintf(
                    'Access denied: your account role (%s) lacks the `%s` permission required to inspect %s data.',
                    $user->roleLabel(),
                    $rbacCheck['required_permission'],
                    $rbacCheck['domain_label']
                ),
                'facts' => [],
                'recommendations' => [],
                'llm_enhanced' => false,
            ];
        }

        $analysis = match ($intent) {
            'operations' => $this->analyzeOperations(),
            'revenue' => $this->analyzeRevenue(),
            'whatsapp_leads' => $this->analyzeWhatsappLeads(),
            'abandoned_drafts' => $this->analyzeAbandonedDrafts(),
            'inventory' => $this->analyzeInventory(),
            'technical_health' => $this->analyzeTechnicalHealth(),
            default => $this->analyzeExecutiveSummary($user),
        };

        $answer = $analysis['answer'];
        $recommendations = $analysis['recommendations'];
        $llmEnhanced = false;

        // Optional budget-guarded LLM narrative recommendation polish (never runs in unit tests)
        if (! app()->runningUnitTests() && $this->llm->isConfigured()) {
            try {
                $llmRes = $this->llm->generateJson(
                    'You are the Executive Operations Copilot for Dunes Discovery Tourism LLC in Dubai. '
                    .'Use ONLY the exact JSON facts provided. Never invent numbers, bookings, or metrics. '
                    .'Return JSON: {"executive_note": "1-2 concise sentences", "recommendations": ["up to 3 concrete actions"]}',
                    "Question: {$question}\nGrounded SQL Facts: ".json_encode($analysis['facts'], JSON_UNESCAPED_SLASHES),
                    'writer',
                    0.2,
                    450
                );

                $note = trim((string) ($llmRes['data']['executive_note'] ?? ''));
                if ($note !== '') {
                    $answer .= "\n\n**AI Executive Note:** ".$note;
                    $llmEnhanced = true;
                }
                if (! empty($llmRes['data']['recommendations']) && is_array($llmRes['data']['recommendations'])) {
                    $cleanRecs = array_values(array_filter(array_map(
                        static fn ($r): string => trim((string) $r),
                        array_slice($llmRes['data']['recommendations'], 0, 3)
                    )));
                    if ($cleanRecs !== []) {
                        $recommendations = $cleanRecs;
                        $llmEnhanced = true;
                    }
                }
            } catch (\Throwable) {
                // Deterministic SQL answer remains 100% intact if LLM is unreachable or over budget
            }
        }

        return [
            'authorized' => true,
            'intent' => $intent,
            'answer' => $answer,
            'facts' => $analysis['facts'],
            'recommendations' => $recommendations,
            'llm_enhanced' => $llmEnhanced,
        ];
    }

    protected function classifyIntent(string $question): string
    {
        $q = strtolower(trim($question));

        if (preg_match('/\b(whatsapp|sla|unanswered|lead|leads|inquir|response time)\b/', $q)) {
            return 'whatsapp_leads';
        }

        if (preg_match('/\b(draft|drafts|abandoned|incomplete|cart|recover)\b/', $q)) {
            return 'abandoned_drafts';
        }

        if (preg_match('/\b(failed job|failed_jobs|queue|webhook|audit|health|error|cron|technical|cwv|system)\b/', $q)) {
            return 'technical_health';
        }

        if (preg_match('/\b(revenue|margin|profit|p&l|pnl|ledger|vat|sales|commission|earning|financial|month|yesterday)\b/', $q)) {
            return 'revenue';
        }

        if (preg_match('/\b(capacity|inventory|blackout|cutoff|cut-off|vacancy|vacancies|sold out|occupancy|availability)\b/', $q)) {
            return 'inventory';
        }

        if (preg_match('/\b(unassigned|driver|drivers|pickup|pickups|dispatch|manifest|departure|departures|fleet|vehicle|cash to collect|boarding|check-in)\b/', $q)) {
            return 'operations';
        }

        return 'executive_summary';
    }

    /**
     * @return array{allowed: bool, required_permission: string, domain_label: string}
     */
    protected function verifyPermissionForIntent(string $intent, User $user): array
    {
        return match ($intent) {
            'operations', 'revenue', 'inventory' => [
                'allowed' => $user->hasPermission('bookings.view'),
                'required_permission' => 'bookings.view',
                'domain_label' => 'Bookings, Dispatch & Revenue',
            ],
            'whatsapp_leads', 'abandoned_drafts' => [
                'allowed' => $user->hasPermission('crm.view'),
                'required_permission' => 'crm.view',
                'domain_label' => 'CRM Leads & Abandoned Checkout Drafts',
            ],
            'technical_health' => [
                'allowed' => $user->hasAnyPermission(['audit.view', 'system_health.view']),
                'required_permission' => 'system_health.view',
                'domain_label' => 'Technical Health & Audit Telemetry',
            ],
            default => [
                'allowed' => $user->hasAnyPermission(['bookings.view', 'crm.view', 'audit.view', 'system_health.view']),
                'required_permission' => 'bookings.view',
                'domain_label' => 'Executive Operations Briefing',
            ],
        };
    }

    /**
     * @return array{answer: string, facts: array<string, mixed>, recommendations: array<int, string>}
     */
    protected function analyzeOperations(): array
    {
        $nowDubai = Carbon::now('Asia/Dubai');
        $today = $nowDubai->toDateString();
        $tomorrow = $nowDubai->copy()->addDay()->toDateString();

        $todayBookings = $this->briefingService->activeBookingsQuery()
            ->whereDate('tour_date', $today)
            ->orderBy('id')
            ->get();

        $unassigned = $todayBookings->filter(static fn (Booking $b): bool => empty($b->driver_id));
        $totalPax = (int) $todayBookings->sum(static fn (Booking $b): int => (int) $b->adults + (int) $b->children + (int) $b->infants);
        $cashToCollect = (float) $todayBookings->sum(static function (Booking $b): float {
            if (in_array((string) $b->payment_status, ['paid', 'completed'], true)) {
                return 0.0;
            }

            return (float) $b->balance_due > 0 ? (float) $b->balance_due : ($b->payment_method === 'cash' ? (float) $b->total : 0.0);
        });

        $tomorrowCount = (int) $this->briefingService->activeBookingsQuery()
            ->whereDate('tour_date', $tomorrow)
            ->count();

        $unassignedList = $unassigned->take(10)->map(static fn (Booking $b): array => [
            'reference' => $b->reference,
            'guest_name' => $b->name,
            'tour_name' => $b->tour_name,
            'pax' => (int) $b->adults + (int) $b->children,
            'pickup_location' => $b->pickup_location,
            'total_aed' => round((float) $b->total, 2),
        ])->values()->all();

        $facts = [
            'date_dubai' => $today,
            'today_departures_count' => $todayBookings->count(),
            'today_total_pax' => $totalPax,
            'today_unassigned_pickups_count' => $unassigned->count(),
            'today_cash_to_collect_aed' => round($cashToCollect, 2),
            'tomorrow_departures_count' => $tomorrowCount,
            'unassigned_pickups' => $unassignedList,
        ];

        $lines = [
            "### Dispatch & Pickup Manifest ({$today} · Asia/Dubai)",
            "- **Today's Departures:** {$facts['today_departures_count']} booking(s) ({$totalPax} total guests)",
            "- **Unassigned Driver Pickups Today:** **{$facts['today_unassigned_pickups_count']}**",
            '- **Cash to Collect on Pickup Today:** **AED '.number_format($cashToCollect, 2).'**',
            "- **Tomorrow's Scheduled Departures ({$tomorrow}):** {$tomorrowCount}",
        ];

        if ($unassignedList !== []) {
            $lines[] = "\n**Pickups Awaiting Driver Assignment:**";
            foreach ($unassignedList as $row) {
                $lines[] = "- `#{$row['reference']}` — {$row['tour_name']} ({$row['pax']} pax) · {$row['pickup_location']}";
            }
        }

        $recommendations = $unassigned->count() > 0
            ? ["Assign 4x4 drivers immediately for {$unassigned->count()} unassigned pickup(s) in Operations Manifest (/admin/operations)."]
            : ['All departures for today have assigned drivers. Review tomorrow\'s manifest for pre-dispatch allocation.'];

        return [
            'answer' => implode("\n", $lines),
            'facts' => $facts,
            'recommendations' => $recommendations,
        ];
    }

    /**
     * @return array{answer: string, facts: array<string, mixed>, recommendations: array<int, string>}
     */
    protected function analyzeRevenue(): array
    {
        $nowDubai = Carbon::now('Asia/Dubai');
        $today = $nowDubai->toDateString();
        $monthStart = $nowDubai->copy()->startOfMonth()->toDateString();
        $last7Start = $nowDubai->copy()->subDays(6)->toDateString();

        $mtdQuery = $this->briefingService->activeBookingsQuery()
            ->whereDate('tour_date', '>=', $monthStart)
            ->whereDate('tour_date', '<=', $nowDubai->copy()->endOfMonth()->toDateString());
        $mtdBookings = (int) (clone $mtdQuery)->count();
        $mtdGrossAed = round((float) (clone $mtdQuery)->sum('total'), 2);
        $mtdPartnerCommAed = round((float) (clone $mtdQuery)->sum('partner_commission'), 2);

        $last7Query = $this->briefingService->activeBookingsQuery()
            ->where('created_at', '>=', $nowDubai->copy()->subDays(7)->utc());
        $last7Bookings = (int) (clone $last7Query)->count();
        $last7GrossAed = round((float) (clone $last7Query)->sum('total'), 2);

        $ledgerSummary = null;
        if (class_exists(FinancialLedgerService::class)) {
            try {
                $ledgerSummary = app(FinancialLedgerService::class)->computePeriodSummary($monthStart, $today);
            } catch (\Throwable) {
                $ledgerSummary = null;
            }
        }

        $facts = [
            'period_mtd_start' => $monthStart,
            'today_dubai' => $today,
            'mtd_bookings_count' => $mtdBookings,
            'mtd_gross_revenue_aed' => $mtdGrossAed,
            'mtd_partner_commission_aed' => $mtdPartnerCommAed,
            'last_7d_bookings_count' => $last7Bookings,
            'last_7d_gross_revenue_aed' => $last7GrossAed,
            'ledger_summary' => $ledgerSummary,
        ];

        $lines = [
            "### Revenue & Commercial Performance (MTD from {$monthStart})",
            "- **Month-to-Date Confirmed Volume:** {$mtdBookings} booking(s) · **AED ".number_format($mtdGrossAed, 2).'** gross',
            "- **Rolling 7-Day New Bookings:** {$last7Bookings} booking(s) · **AED ".number_format($last7GrossAed, 2).'**',
            '- **B2B Partner Commissions Accrued (MTD):** AED '.number_format($mtdPartnerCommAed, 2),
        ];

        if (is_array($ledgerSummary)) {
            $netProfit = $ledgerSummary['net_profit_aed'] ?? $ledgerSummary['net_profit'] ?? null;
            $marginPct = $ledgerSummary['margin_pct'] ?? $ledgerSummary['net_margin_pct'] ?? null;
            if ($netProfit !== null) {
                $lines[] = '- **Net Operating Profit (MTD to Today):** **AED '.number_format((float) $netProfit, 2).'**'
                    .($marginPct !== null ? ' ('.round((float) $marginPct, 1).'% margin)' : '');
            }
        }

        return [
            'answer' => implode("\n", $lines),
            'facts' => $facts,
            'recommendations' => [
                'Promote direct website & MCP AI checkout links to preserve 0%-OTA-commission net margins.',
                'Review unit cost & seasonal yield rules on top-volume evening safari tiers.',
            ],
        ];
    }

    /**
     * @return array{answer: string, facts: array<string, mixed>, recommendations: array<int, string>}
     */
    protected function analyzeWhatsappLeads(): array
    {
        $breaching = WhatsappInquiry::query()
            ->where('status', 'new')
            ->whereNull('first_responded_at')
            ->where('created_at', '<=', now()->subMinutes(15))
            ->orderBy('created_at', 'asc')
            ->get();

        $leads24h = (int) WhatsappInquiry::query()->where('created_at', '>=', now()->subHours(24))->count();
        $converted24h = (int) WhatsappInquiry::query()
            ->where('created_at', '>=', now()->subHours(24))
            ->whereNotNull('converted_booking_id')
            ->count();

        $oldest = $breaching->take(5)->map(static fn (WhatsappInquiry $lead): array => [
            'id' => $lead->id,
            'ref_code' => $lead->ref_code ?: ('WA-'.$lead->id),
            'name' => $lead->name ?: 'Guest',
            'tour_name' => $lead->tour_name ?: 'Safari Inquiry',
            'minutes_waiting' => $lead->created_at ? (int) $lead->created_at->diffInMinutes(now()) : 0,
        ])->values()->all();

        $facts = [
            'sla_breaches_count' => $breaching->count(),
            'leads_last_24h' => $leads24h,
            'converted_last_24h' => $converted24h,
            'oldest_breaching_leads' => $oldest,
        ];

        $lines = [
            '### WhatsApp Concierge Lead Pipeline & 15-Min SLA',
            "- **Active 15-Min SLA Breaches:** **{$facts['sla_breaches_count']}** unanswered lead(s)",
            "- **Leads Received (Last 24h):** {$leads24h} ({$converted24h} converted to bookings)",
        ];

        foreach ($oldest as $item) {
            $lines[] = "- `{$item['ref_code']}` — {$item['name']} ({$item['tour_name']}) · waiting **{$item['minutes_waiting']} min**";
        }

        return [
            'answer' => implode("\n", $lines),
            'facts' => $facts,
            'recommendations' => $breaching->count() > 0
                ? ['Open WhatsApp Lead Desk (/admin/whatsapp-leads) and send instant quote templates to breaching leads immediately.']
                : ['All incoming WhatsApp leads are within the 15-minute response SLA.'],
        ];
    }

    /**
     * @return array{answer: string, facts: array<string, mixed>, recommendations: array<int, string>}
     */
    protected function analyzeAbandonedDrafts(): array
    {
        $drafts24h = Booking::query()
            ->where('status', 'draft')
            ->where('created_at', '>=', now()->subHours(24))
            ->orderByDesc('total')
            ->get();

        $highValue = $drafts24h->filter(static fn (Booking $b): bool => (float) $b->total >= 400);
        $totalValue = round((float) $drafts24h->sum('total'), 2);

        $topDrafts = $drafts24h->take(5)->map(static fn (Booking $b): array => [
            'id' => $b->id,
            'reference' => $b->reference,
            'guest_name' => $b->name ?: 'Guest',
            'tour_name' => $b->tour_name,
            'tour_date' => $b->tour_date?->format('Y-m-d'),
            'total_aed' => round((float) $b->total, 2),
        ])->values()->all();

        $facts = [
            'drafts_24h_count' => $drafts24h->count(),
            'high_value_drafts_24h_count' => $highValue->count(),
            'recoverable_revenue_24h_aed' => $totalValue,
            'top_drafts' => $topDrafts,
        ];

        $lines = [
            '### Abandoned Checkout Drafts (Last 24 Hours)',
            "- **Total Incomplete Drafts:** {$facts['drafts_24h_count']} worth **AED ".number_format($totalValue, 2).'**',
            "- **High-Value Drafts (AED 400+):** **{$facts['high_value_drafts_24h_count']}**",
        ];

        foreach ($topDrafts as $d) {
            $lines[] = "- `#{$d['reference']}` — {$d['guest_name']} · {$d['tour_name']} (AED ".number_format($d['total_aed'], 2).')';
        }

        return [
            'answer' => implode("\n", $lines),
            'facts' => $facts,
            'recommendations' => $drafts24h->count() > 0
                ? ['Trigger concierge Cash-on-Pickup recovery outreach for high-value drafts in /admin/bookings/drafts.']
                : ['No abandoned checkout drafts recorded in the last 24 hours.'],
        ];
    }

    /**
     * @return array{answer: string, facts: array<string, mixed>, recommendations: array<int, string>}
     */
    protected function analyzeInventory(): array
    {
        $today = Carbon::now('Asia/Dubai')->toDateString();
        $tours = Tour::where('status', 'active')->orderBy('priority')->get(['id', 'slug', 'name', 'daily_guest_capacity', 'cutoff_time_dubai', 'cutoff_hours_before']);

        $bookedByTour = $this->briefingService->activeBookingsQuery()
            ->whereDate('tour_date', $today)
            ->get(['tour_id', 'adults', 'children'])
            ->groupBy('tour_id')
            ->map(static fn ($rows): int => (int) $rows->sum(static fn ($r): int => (int) $r->adults + (int) $r->children));

        $tourRows = [];
        foreach ($tours as $tour) {
            $booked = (int) ($bookedByTour[$tour->id] ?? 0);
            $cap = $tour->daily_guest_capacity;
            $tourRows[] = [
                'tour_id' => $tour->id,
                'name' => $tour->name,
                'booked_today_pax' => $booked,
                'daily_capacity' => $cap,
                'remaining_pax' => $cap !== null ? max(0, (int) $cap - $booked) : null,
                'occupancy_pct' => ($cap !== null && $cap > 0) ? round(($booked / $cap) * 100, 1) : null,
            ];
        }

        $upcomingBlackouts = Schema::hasTable('tour_availability_rules')
            ? (int) TourAvailabilityRule::where('is_closed', true)->whereDate('end_date', '>=', $today)->count()
            : 0;

        $facts = [
            'date_dubai' => $today,
            'active_tours_count' => count($tourRows),
            'upcoming_blackout_rules_count' => $upcomingBlackouts,
            'tours' => $tourRows,
        ];

        $lines = [
            "### Tour Capacity & Inventory Allocation ({$today})",
            "- **Active Syndicated Tours:** {$facts['active_tours_count']}",
            "- **Active / Upcoming Blackout Closures:** {$upcomingBlackouts}",
        ];
        foreach (array_slice($tourRows, 0, 8) as $row) {
            $capLabel = $row['daily_capacity'] !== null
                ? "{$row['booked_today_pax']}/{$row['daily_capacity']} pax ({$row['occupancy_pct']}%)"
                : "{$row['booked_today_pax']} pax booked (open capacity)";
            $lines[] = "- **{$row['name']}:** {$capLabel}";
        }

        return [
            'answer' => implode("\n", $lines),
            'facts' => $facts,
            'recommendations' => ['Enable occupancy surge pricing rules on tours exceeding 75% daily capacity.'],
        ];
    }

    /**
     * @return array{answer: string, facts: array<string, mixed>, recommendations: array<int, string>}
     */
    protected function analyzeTechnicalHealth(): array
    {
        $failedJobs = 0;
        try {
            if (Schema::hasTable('failed_jobs')) {
                $failedJobs = (int) DB::table('failed_jobs')->count();
            }
        } catch (\Throwable) {
            $failedJobs = 0;
        }

        $failedWebhooks24h = Schema::hasTable('webhook_deliveries')
            ? (int) WebhookDelivery::where('status', 'failed')->where('created_at', '>=', now()->subHours(24))->count()
            : 0;

        $latestAuditScore = null;
        if (Schema::hasTable('audit_runs')) {
            $latestRun = AuditRun::orderByDesc('id')->first();
            $latestAuditScore = $latestRun?->overall_score ?? null;
        }

        $facts = [
            'failed_jobs_count' => $failedJobs,
            'failed_webhooks_24h_count' => $failedWebhooks24h,
            'latest_audit_score' => $latestAuditScore,
        ];

        $lines = [
            '### Technical Infrastructure, Webhooks & Audit Health',
            "- **Failed Queue Jobs (`failed_jobs`):** **{$failedJobs}**",
            "- **Failed Outbound Webhook Deliveries (24h):** **{$failedWebhooks24h}**",
            '- **Latest Sitewide Quality Audit Score:** '.($latestAuditScore !== null ? "{$latestAuditScore}/100" : 'No run recorded'),
        ];

        return [
            'answer' => implode("\n", $lines),
            'facts' => $facts,
            'recommendations' => ($failedJobs > 0 || $failedWebhooks24h > 0)
                ? ['Inspect failed queue jobs and replay failed webhook deliveries from /admin/platform/webhooks.']
                : ['Queues and webhook delivery pipelines are operating with zero failures.'],
        ];
    }

    /**
     * @return array{answer: string, facts: array<string, mixed>, recommendations: array<int, string>}
     */
    protected function analyzeExecutiveSummary(User $user): array
    {
        $full = $this->briefingService->generateBriefing();
        $canBookings = $user->hasPermission('bookings.view');
        $canCrm = $user->hasPermission('crm.view');
        $canTech = $user->hasAnyPermission(['audit.view', 'system_health.view']);

        $facts = [
            'date_dubai' => $full['date_dubai'],
            'timezone' => $full['timezone'],
        ];

        $lines = ["### Executive Morning Briefing ({$full['date_dubai']} · Asia/Dubai)"];

        if ($canBookings) {
            $facts['operations'] = $full['operations'];
            $facts['revenue_trend'] = $full['revenue_trend'];
            $lines[] = "- **Today's Departures:** {$full['operations']['today_departures_count']} ({$full['operations']['today_total_pax']} pax) · **{$full['operations']['today_unassigned_pickups_count']}** unassigned pickup(s) · **AED ".number_format($full['operations']['today_cash_to_collect_aed'], 2).'** cash on pickup';
            $lines[] = "- **Yesterday Volume:** {$full['revenue_trend']['yesterday_bookings']} booking(s) (AED ".number_format($full['revenue_trend']['yesterday_revenue_aed'], 2).") vs 7-day avg {$full['revenue_trend']['prior_7d_avg_bookings']}/day";
        }

        if ($canCrm) {
            $facts['crm_signals'] = [
                'whatsapp_sla_breaches_count' => $full['signals']['whatsapp_sla_breaches_count'],
                'high_value_abandoned_drafts_24h' => $full['signals']['high_value_abandoned_drafts_24h'],
            ];
            $lines[] = "- **CRM Pipeline:** **{$full['signals']['whatsapp_sla_breaches_count']}** WhatsApp 15-min SLA breach(es) · **{$full['signals']['high_value_abandoned_drafts_24h']}** high-value abandoned draft(s) (24h)";
        }

        if ($canTech) {
            $facts['technical_signals'] = [
                'failed_jobs_count' => $full['signals']['failed_jobs_count'],
            ];
            $lines[] = "- **Infrastructure Health:** **{$full['signals']['failed_jobs_count']}** failed queue job(s)";
        }

        $allowedDomains = array_filter([
            $canBookings ? 'operations' : null,
            $canBookings ? 'revenue' : null,
            $canCrm ? 'crm' : null,
            $canTech ? 'technical' : null,
        ]);

        $filteredAnomalies = array_values(array_filter(
            $full['anomalies'],
            static fn (array $a): bool => in_array($a['domain'] ?? '', $allowedDomains, true)
        ));
        $facts['anomalies'] = $filteredAnomalies;

        $recommendations = array_map(
            static fn (array $a): string => "{$a['title']} → {$a['action_label']} ({$a['action_url']})",
            array_slice($filteredAnomalies, 0, 3)
        );

        if ($recommendations === []) {
            $recommendations = ['All monitored operational, CRM, and infrastructure indicators are healthy.'];
        }

        return [
            'answer' => implode("\n", $lines),
            'facts' => $facts,
            'recommendations' => $recommendations,
        ];
    }
}
