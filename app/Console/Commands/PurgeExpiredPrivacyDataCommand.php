<?php

namespace App\Console\Commands;

use App\Models\EmailOtp;
use App\Models\PrivacyConsent;
use App\Models\Setting;
use App\Models\SpamEvent;
use App\Models\WebVitalsMetric;
use App\Services\Governance\ConfigAuditService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PurgeExpiredPrivacyDataCommand extends Command
{
    protected $signature = 'privacy:purge-expired {--dry-run : Report how many expired records would be pruned without deleting}';

    protected $description = 'Enforce CMS privacy_log_retention_days policy by pruning expired consent logs, RUM telemetry, expired OTPs, tracking/search/audit logs, and aged spam logs.';

    public function handle(ConfigAuditService $audit): int
    {
        $configuredDays = (int) Setting::getVal('privacy_log_retention_days', '365');
        $retentionDays = max(30, min(1825, $configuredDays ?: 365));
        $consentCutoff = now()->subDays($retentionDays);
        $vitalsCutoff = now()->subDays(90);
        $otpCutoff = now()->subHours(24);
        $spamCutoff = now()->subDays(90);
        $requestLogsCutoff = now()->subDays(90);
        $unblockCutoff = now()->subDays(180);
        $campaignLogsCutoff = now()->subDays(365);
        $trackingLogsCutoff = now()->subDays(90);
        $searchLogsCutoff = now()->subDays(90);
        $auditRunsCutoff = now()->subDays(90);
        $dryRun = (bool) $this->option('dry-run');

        $consentsDeleted = 0;
        $vitalsDeleted = 0;
        $otpsDeleted = 0;
        $spamDeleted = 0;
        $requestLogsDeleted = 0;
        $unblockDeleted = 0;
        $campaignLogsDeleted = 0;
        $trackingLogsDeleted = 0;
        $searchLogsDeleted = 0;
        $auditRunsDeleted = 0;
        $auditIssuesDeleted = 0;
        $auditIssueEventsDeleted = 0;

        if (Schema::hasTable('privacy_consents')) {
            if ($dryRun) {
                $consentsDeleted = PrivacyConsent::where('consented_at', '<', $consentCutoff)->count();
            } else {
                do {
                    $batch = PrivacyConsent::where('consented_at', '<', $consentCutoff)->limit(2000)->delete();
                    $consentsDeleted += $batch;
                } while ($batch > 0);
            }
        }

        if (Schema::hasTable('web_vitals_metrics')) {
            if ($dryRun) {
                $vitalsDeleted = WebVitalsMetric::where('recorded_at', '<', $vitalsCutoff)->count();
            } else {
                do {
                    $batch = WebVitalsMetric::where('recorded_at', '<', $vitalsCutoff)->limit(2000)->delete();
                    $vitalsDeleted += $batch;
                } while ($batch > 0);
            }
        }

        if (Schema::hasTable('email_otps')) {
            if ($dryRun) {
                $otpsDeleted = EmailOtp::where('expires_at', '<', $otpCutoff)->count();
            } else {
                do {
                    $batch = EmailOtp::where('expires_at', '<', $otpCutoff)->limit(2000)->delete();
                    $otpsDeleted += $batch;
                } while ($batch > 0);
            }
        }

        if (Schema::hasTable('spam_events')) {
            if ($dryRun) {
                $spamDeleted = SpamEvent::where('created_at', '<', $spamCutoff)->count();
            } else {
                do {
                    $batch = SpamEvent::where('created_at', '<', $spamCutoff)->limit(2000)->delete();
                    $spamDeleted += $batch;
                } while ($batch > 0);
            }
        }

        if (Schema::hasTable('request_logs')) {
            if ($dryRun) {
                $requestLogsDeleted = DB::table('request_logs')->where('request_timestamp', '<', $requestLogsCutoff)->count();
            } else {
                do {
                    $batch = DB::table('request_logs')->where('request_timestamp', '<', $requestLogsCutoff)->limit(2000)->delete();
                    $requestLogsDeleted += $batch;
                } while ($batch > 0);
            }
        }

        if (Schema::hasTable('unblock_requests')) {
            if ($dryRun) {
                $unblockDeleted = DB::table('unblock_requests')->where('created_at', '<', $unblockCutoff)->count();
            } else {
                do {
                    $batch = DB::table('unblock_requests')->where('created_at', '<', $unblockCutoff)->limit(2000)->delete();
                    $unblockDeleted += $batch;
                } while ($batch > 0);
            }
        }

        if (Schema::hasTable('email_campaign_logs')) {
            if ($dryRun) {
                $campaignLogsDeleted = DB::table('email_campaign_logs')->where('created_at', '<', $campaignLogsCutoff)->count();
            } else {
                do {
                    $batch = DB::table('email_campaign_logs')->where('created_at', '<', $campaignLogsCutoff)->limit(2000)->delete();
                    $campaignLogsDeleted += $batch;
                } while ($batch > 0);
            }
        }

        if (Schema::hasTable('tracking_event_logs')) {
            if ($dryRun) {
                $trackingLogsDeleted = DB::table('tracking_event_logs')->where('created_at', '<', $trackingLogsCutoff)->count();
            } else {
                do {
                    $batch = DB::table('tracking_event_logs')->where('created_at', '<', $trackingLogsCutoff)->limit(2000)->delete();
                    $trackingLogsDeleted += $batch;
                } while ($batch > 0);
            }
        }

        if (Schema::hasTable('search_logs')) {
            if ($dryRun) {
                $searchLogsDeleted = DB::table('search_logs')->where('searched_at', '<', $searchLogsCutoff)->count();
            } else {
                do {
                    $batch = DB::table('search_logs')->where('searched_at', '<', $searchLogsCutoff)->limit(2000)->delete();
                    $searchLogsDeleted += $batch;
                } while ($batch > 0);
            }
        }

        // Prune aged audit_runs (>90d) while preserving running scans and the 10 most recent completed runs.
        // Note: audit_issue_events has no FK cascade on audit_runs, so delete child rows explicitly first.
        if (Schema::hasTable('audit_runs')) {
            $protectedRunIds = DB::table('audit_runs')
                ->where('status', '!=', 'running')
                ->orderByDesc('id')
                ->limit(10)
                ->pluck('id')
                ->all();

            $expiredRunsQuery = DB::table('audit_runs')
                ->where('status', '!=', 'running')
                ->where('created_at', '<', $auditRunsCutoff);

            if (! empty($protectedRunIds)) {
                $expiredRunsQuery->whereNotIn('id', $protectedRunIds);
            }

            if ($dryRun) {
                $expiredIds = (clone $expiredRunsQuery)->pluck('id')->all();
                $auditRunsDeleted = count($expiredIds);
                if (Schema::hasTable('audit_issues') && ! empty($expiredIds)) {
                    $auditIssuesDeleted = DB::table('audit_issues')->whereIn('audit_run_id', $expiredIds)->count();
                }
                if (Schema::hasTable('audit_issue_events')) {
                    $auditIssueEventsDeleted = DB::table('audit_issue_events')
                        ->where(function ($q) use ($expiredIds, $auditRunsCutoff) {
                            $q->where('created_at', '<', $auditRunsCutoff);
                            if (! empty($expiredIds)) {
                                $q->orWhereIn('audit_run_id', $expiredIds);
                            }
                        })
                        ->count();
                }
            } else {
                do {
                    $batchIds = (clone $expiredRunsQuery)->limit(200)->pluck('id')->all();
                    if (empty($batchIds)) {
                        break;
                    }

                    if (Schema::hasTable('audit_issue_events')) {
                        do {
                            $evBatch = DB::table('audit_issue_events')->whereIn('audit_run_id', $batchIds)->limit(2000)->delete();
                            $auditIssueEventsDeleted += $evBatch;
                        } while ($evBatch > 0);
                    }

                    if (Schema::hasTable('audit_issues')) {
                        do {
                            $issBatch = DB::table('audit_issues')->whereIn('audit_run_id', $batchIds)->limit(2000)->delete();
                            $auditIssuesDeleted += $issBatch;
                        } while ($issBatch > 0);
                    }

                    $auditRunsDeleted += DB::table('audit_runs')->whereIn('id', $batchIds)->delete();
                } while (true);

                if (Schema::hasTable('audit_issue_events')) {
                    do {
                        $orphanEvBatch = DB::table('audit_issue_events')
                            ->where('created_at', '<', $auditRunsCutoff)
                            ->when(! empty($protectedRunIds), fn ($q) => $q->where(function ($sq) use ($protectedRunIds) {
                                $sq->whereNull('audit_run_id')->orWhereNotIn('audit_run_id', $protectedRunIds);
                            }))
                            ->limit(2000)
                            ->delete();
                        $auditIssueEventsDeleted += $orphanEvBatch;
                    } while ($orphanEvBatch > 0);
                }
            }
        }

        $totalDeleted = $consentsDeleted + $vitalsDeleted + $otpsDeleted + $spamDeleted
            + $requestLogsDeleted + $unblockDeleted + $campaignLogsDeleted
            + $trackingLogsDeleted + $searchLogsDeleted + $auditRunsDeleted + $auditIssueEventsDeleted;

        if (! $dryRun && $totalDeleted > 0) {
            $audit->log(
                section: 'privacy',
                action: 'retention_purge',
                settingKey: 'privacy_log_retention_days',
                oldValue: ['retention_days' => $retentionDays],
                newValue: [
                    'consents_deleted' => $consentsDeleted,
                    'vitals_deleted' => $vitalsDeleted,
                    'otps_deleted' => $otpsDeleted,
                    'spam_events_deleted' => $spamDeleted,
                    'request_logs_deleted' => $requestLogsDeleted,
                    'unblock_requests_deleted' => $unblockDeleted,
                    'email_campaign_logs_deleted' => $campaignLogsDeleted,
                    'tracking_event_logs_deleted' => $trackingLogsDeleted,
                    'search_logs_deleted' => $searchLogsDeleted,
                    'audit_runs_deleted' => $auditRunsDeleted,
                    'audit_issues_deleted' => $auditIssuesDeleted,
                    'audit_issue_events_deleted' => $auditIssueEventsDeleted,
                ],
                summary: "Purged {$consentsDeleted} expired consent logs (>{$retentionDays}d), {$vitalsDeleted} RUM samples, {$otpsDeleted} OTPs, {$spamDeleted} spam events, {$requestLogsDeleted} request logs, {$trackingLogsDeleted} tracking logs, {$searchLogsDeleted} search logs, and {$auditRunsDeleted} aged audit runs",
            );
        }

        $prefix = $dryRun ? '[DRY RUN] Would purge' : 'Purged';
        $this->info("{$prefix} {$consentsDeleted} consent records older than {$retentionDays} days, {$vitalsDeleted} RUM vitals older than 90 days, {$otpsDeleted} expired OTPs, {$spamDeleted} spam events, {$requestLogsDeleted} request logs, {$trackingLogsDeleted} tracking logs, {$searchLogsDeleted} search logs, and {$auditRunsDeleted} audit runs.");

        return self::SUCCESS;
    }
}
