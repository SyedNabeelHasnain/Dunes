<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Review;
use App\Models\WhatsappInquiry;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ExecutiveAnomalyAndBriefingService
{
    public const TIMEZONE = 'Asia/Dubai';

    /**
     * Compile live operational & anomaly snapshot in Asia/Dubai time.
     *
     * @return array<string, mixed>
     */
    public function generateBriefing(): array
    {
        $nowDubai = Carbon::now(self::TIMEZONE);
        $today = $nowDubai->toDateString();
        $tomorrow = $nowDubai->copy()->addDay()->toDateString();
        $yesterday = $nowDubai->copy()->subDay()->toDateString();

        // 1. Today & Tomorrow Operational Departures
        $todayBookings = $this->activeBookingsQuery()
            ->whereDate('tour_date', $today)
            ->get();

        $todayDeparturesCount = $todayBookings->count();
        $todayTotalPax = (int) $todayBookings->sum(
            static fn (Booking $b): int => max(0, (int) $b->adults) + max(0, (int) $b->children) + max(0, (int) $b->infants)
        );
        $todayUnassignedCount = $todayBookings->filter(
            static fn (Booking $b): bool => empty($b->driver_id)
        )->count();
        $todayCashToCollect = (float) $todayBookings->sum(static function (Booking $b): float {
            if (in_array((string) $b->payment_status, ['paid', 'completed'], true)) {
                return 0.0;
            }
            if ((float) $b->balance_due > 0) {
                return (float) $b->balance_due;
            }
            if ($b->payment_method === 'cash') {
                return max(0.0, (float) $b->total - (float) $b->payment_amount);
            }

            return 0.0;
        });

        $tomorrowBookings = $this->activeBookingsQuery()
            ->whereDate('tour_date', $tomorrow)
            ->get(['id', 'adults', 'children', 'infants', 'driver_id']);

        $tomorrowDeparturesCount = $tomorrowBookings->count();
        $tomorrowTotalPax = (int) $tomorrowBookings->sum(
            static fn (Booking $b): int => max(0, (int) $b->adults) + max(0, (int) $b->children) + max(0, (int) $b->infants)
        );
        $tomorrowUnassignedCount = $tomorrowBookings->filter(
            static fn (Booking $b): bool => empty($b->driver_id)
        )->count();

        // 2. Yesterday vs Prior 7-Day Daily Average Booking & Revenue Trend
        $yesterdayStartUtc = $nowDubai->copy()->subDay()->startOfDay()->utc();
        $yesterdayEndUtc = $nowDubai->copy()->subDay()->endOfDay()->utc();

        $prior7StartUtc = $nowDubai->copy()->subDays(8)->startOfDay()->utc();
        $prior7EndUtc = $nowDubai->copy()->subDays(2)->endOfDay()->utc();

        $yesterdayQuery = $this->activeBookingsQuery()
            ->whereBetween('created_at', [$yesterdayStartUtc, $yesterdayEndUtc]);
        $yesterdayBookings = (int) (clone $yesterdayQuery)->count();
        $yesterdayRevenue = (float) (clone $yesterdayQuery)->sum('total');

        $prior7Query = $this->activeBookingsQuery()
            ->whereBetween('created_at', [$prior7StartUtc, $prior7EndUtc]);
        $prior7TotalBookings = (int) (clone $prior7Query)->count();
        $prior7TotalRevenue = (float) (clone $prior7Query)->sum('total');

        $prior7AvgBookings = round($prior7TotalBookings / 7, 2);
        $prior7AvgRevenue = round($prior7TotalRevenue / 7, 2);

        $bookingsDropPct = $prior7AvgBookings > 0
            ? round((($prior7AvgBookings - $yesterdayBookings) / $prior7AvgBookings) * 100, 1)
            : 0.0;
        $revenueDropPct = $prior7AvgRevenue > 0
            ? round((($prior7AvgRevenue - $yesterdayRevenue) / $prior7AvgRevenue) * 100, 1)
            : 0.0;

        $isBookingDropAnomaly = $prior7AvgBookings >= 2.0 && $bookingsDropPct > 40.0;

        // 3. WhatsApp SLA Breaches, Abandoned Drafts, Failed Jobs & Low Rating Reviews
        $whatsappSlaBreachesCount = 0;
        if (Schema::hasTable('whatsapp_inquiries')) {
            $whatsappSlaBreachesCount = (int) WhatsappInquiry::query()
                ->where('status', 'new')
                ->whereNull('first_responded_at')
                ->where('created_at', '<=', now()->subMinutes(15))
                ->count();
        }

        $drafts24hQuery = Booking::query()
            ->where('status', 'draft')
            ->where('created_at', '>=', now()->subHours(24));

        $allDrafts24hCount = (int) (clone $drafts24hQuery)->count();
        $allDrafts24hValue = (float) (clone $drafts24hQuery)->sum('total');
        $highValueDraftsCount = (int) (clone $drafts24hQuery)->where('total', '>=', 400)->count();

        $failedJobsCount = 0;
        try {
            if (Schema::hasTable('failed_jobs')) {
                $failedJobsCount = (int) DB::table('failed_jobs')->count();
            }
        } catch (\Throwable) {
            $failedJobsCount = 0;
        }

        $lowReviews48hCount = 0;
        if (Schema::hasTable('reviews')) {
            $lowReviews48hCount = (int) Review::query()
                ->where('rating', '<', 4)
                ->where('created_at', '>=', now()->subHours(48))
                ->count();
        }

        // 4. Severity-Ranked Anomalies List
        $anomalies = [];

        if ($todayUnassignedCount > 0) {
            $anomalies[] = [
                'code' => 'unassigned_pickups_today',
                'severity' => 'critical',
                'domain' => 'operations',
                'title' => "{$todayUnassignedCount} Today's Safari Pickup(s) Unassigned to a Driver",
                'description' => "There are {$todayUnassignedCount} confirmed departure(s) today ({$today}) awaiting 4x4 driver & vehicle assignment.",
                'metric_value' => $todayUnassignedCount,
                'action_label' => 'Assign Drivers Now',
                'action_url' => url('/admin/operations?date='.urlencode($today)),
            ];
        }

        if ($whatsappSlaBreachesCount > 0) {
            $anomalies[] = [
                'code' => 'whatsapp_sla_breach',
                'severity' => $whatsappSlaBreachesCount >= 3 ? 'critical' : 'warning',
                'domain' => 'crm',
                'title' => "{$whatsappSlaBreachesCount} WhatsApp Lead(s) Breaching 15-Minute Response SLA",
                'description' => "{$whatsappSlaBreachesCount} new WhatsApp inquiry lead(s) have waited over 15 minutes with no first response recorded.",
                'metric_value' => $whatsappSlaBreachesCount,
                'action_label' => 'Respond in WhatsApp Desk',
                'action_url' => url('/admin/whatsapp-leads?status=new'),
            ];
        }

        if ($isBookingDropAnomaly) {
            $anomalies[] = [
                'code' => 'booking_volume_drop',
                'severity' => 'critical',
                'domain' => 'revenue',
                'title' => "Booking Volume Dropped {$bookingsDropPct}% Yesterday vs 7-Day Average",
                'description' => "Yesterday recorded {$yesterdayBookings} booking(s) (AED ".number_format($yesterdayRevenue, 2).") vs prior 7-day average of {$prior7AvgBookings}/day.",
                'metric_value' => $bookingsDropPct,
                'action_label' => 'Inspect Analytics & Funnel',
                'action_url' => url('/admin/reports'),
            ];
        }

        if ($failedJobsCount > 0) {
            $anomalies[] = [
                'code' => 'failed_queue_jobs',
                'severity' => $failedJobsCount >= 5 ? 'critical' : 'warning',
                'domain' => 'technical',
                'title' => "{$failedJobsCount} Failed Background Queue Job(s) Detected",
                'description' => "Background worker queue contains {$failedJobsCount} failed job(s) that may impact async notifications or media optimization.",
                'metric_value' => $failedJobsCount,
                'action_label' => 'Inspect System Health',
                'action_url' => url('/admin/audit'),
            ];
        }

        if ($lowReviews48hCount > 0) {
            $anomalies[] = [
                'code' => 'low_rating_reviews',
                'severity' => 'warning',
                'domain' => 'operations',
                'title' => "{$lowReviews48hCount} Sub-4-Star Guest Review(s) in Last 48 Hours",
                'description' => "{$lowReviews48hCount} recent review(s) scored below 4.0 stars and require guest-relations follow-up.",
                'metric_value' => $lowReviews48hCount,
                'action_label' => 'Review Guest Feedback',
                'action_url' => url('/admin/reviews'),
            ];
        }

        if ($highValueDraftsCount > 0) {
            $anomalies[] = [
                'code' => 'high_value_abandoned_drafts',
                'severity' => 'info',
                'domain' => 'crm',
                'title' => "{$highValueDraftsCount} High-Value Abandoned Checkout Draft(s) (AED 400+) in Last 24h",
                'description' => "Concierge outreach can recover {$highValueDraftsCount} high-intent safari booking draft(s) worth AED ".number_format($allDrafts24hValue, 2)." across {$allDrafts24hCount} total draft(s).",
                'metric_value' => $highValueDraftsCount,
                'action_label' => 'Recover Checkout Drafts',
                'action_url' => url('/admin/bookings/drafts'),
            ];
        }

        if ($tomorrowUnassignedCount > 0) {
            $anomalies[] = [
                'code' => 'unassigned_pickups_tomorrow',
                'severity' => 'info',
                'domain' => 'operations',
                'title' => "{$tomorrowUnassignedCount} Tomorrow's Departure(s) Pending Pre-Dispatch Assignment",
                'description' => "{$tomorrowDeparturesCount} departure(s) ({$tomorrowTotalPax} pax) scheduled for {$tomorrow}; {$tomorrowUnassignedCount} still need a driver.",
                'metric_value' => $tomorrowUnassignedCount,
                'action_label' => 'Pre-Assign Tomorrow Manifest',
                'action_url' => url('/admin/operations?date='.urlencode($tomorrow)),
            ];
        }

        $severityRank = ['critical' => 0, 'warning' => 1, 'info' => 2];
        usort($anomalies, static fn (array $a, array $b): int => ($severityRank[$a['severity']] ?? 9) <=> ($severityRank[$b['severity']] ?? 9));

        $criticalCount = count(array_filter($anomalies, static fn (array $a): bool => $a['severity'] === 'critical'));
        $headline = sprintf(
            'Dubai Ops (%s): %d departures today (%d pax, AED %s cash on pickup) · %d active alerts (%d critical)',
            $today,
            $todayDeparturesCount,
            $todayTotalPax,
            number_format($todayCashToCollect, 0),
            count($anomalies),
            $criticalCount
        );

        return [
            'generated_at' => $nowDubai->toIso8601String(),
            'timezone' => self::TIMEZONE,
            'date_dubai' => $today,
            'headline' => $headline,
            'operations' => [
                'today_date' => $today,
                'today_departures_count' => $todayDeparturesCount,
                'today_total_pax' => $todayTotalPax,
                'today_unassigned_pickups_count' => $todayUnassignedCount,
                'today_cash_to_collect_aed' => round($todayCashToCollect, 2),
                'tomorrow_date' => $tomorrow,
                'tomorrow_departures_count' => $tomorrowDeparturesCount,
                'tomorrow_total_pax' => $tomorrowTotalPax,
                'tomorrow_unassigned_pickups_count' => $tomorrowUnassignedCount,
            ],
            'revenue_trend' => [
                'yesterday_date' => $yesterday,
                'yesterday_bookings' => $yesterdayBookings,
                'yesterday_revenue_aed' => round($yesterdayRevenue, 2),
                'prior_7d_avg_bookings' => $prior7AvgBookings,
                'prior_7d_avg_revenue_aed' => $prior7AvgRevenue,
                'bookings_drop_pct' => $bookingsDropPct,
                'revenue_drop_pct' => $revenueDropPct,
                'is_anomaly' => $isBookingDropAnomaly,
            ],
            'signals' => [
                'whatsapp_sla_breaches_count' => $whatsappSlaBreachesCount,
                'high_value_abandoned_drafts_24h' => $highValueDraftsCount,
                'abandoned_drafts_24h_count' => $allDrafts24hCount,
                'abandoned_drafts_24h_value_aed' => round($allDrafts24hValue, 2),
                'failed_jobs_count' => $failedJobsCount,
                'low_reviews_48h_count' => $lowReviews48hCount,
            ],
            'anomalies' => $anomalies,
        ];
    }

    /**
     * Base query for genuine operational/revenue bookings (excludes drafts, converted drafts, cancelled, and abandoned unpaid card intents).
     */
    public function activeBookingsQuery(): Builder
    {
        return Booking::query()->where(static function (Builder $q): void {
            $q->whereIn('status', ['confirmed', 'completed'])
                ->orWhere(static function (Builder $sub): void {
                    $sub->where('status', 'pending')
                        ->where(static function (Builder $pay): void {
                            $pay->where('payment_method', 'cash')
                                ->orWhereIn('payment_status', ['paid', 'completed']);
                        });
                });
        });
    }
}
