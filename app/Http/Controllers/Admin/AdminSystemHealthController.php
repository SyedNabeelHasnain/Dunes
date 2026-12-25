<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\RumVitalsController;
use App\Models\Contact;
use App\Models\RequestLog;
use App\Models\SyntheticTestRun;
use App\Models\WebVitalsMetric;
use App\Services\Governance\ConfigAuditService;
use App\Services\Mail\SmtpDiagnosticService;
use App\Services\Security\ContactSpamGuardService;
use App\Support\SchemaCache;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class AdminSystemHealthController extends Controller
{
    public function index(): View
    {
        $vitalsSummary = [];
        $hasVitalsTable = false;
        try {
            $hasVitalsTable = SchemaCache::hasTable('web_vitals_metrics');
        } catch (\Throwable $e) {
            Log::debug('AdminSystemHealthController web_vitals_metrics table probe failed', ['error' => $e->getMessage()]);
        }

        $budgets = RumVitalsController::resolveBudgets();
        $hasSourceCol = $hasVitalsTable && SchemaCache::hasColumn('web_vitals_metrics', 'source');

        foreach ($budgets as $metric => $bounds) {
            $count = 0;
            $p75 = null;
            if ($hasVitalsTable) {
                try {
                    // O(1) memory SQL OFFSET percentile calculation instead of loading all rows into PHP
                    $baseQuery = WebVitalsMetric::where('metric_name', $metric)
                        ->where('recorded_at', '>=', now()->subDays(14));
                    if ($hasSourceCol) {
                        $baseQuery->where(function ($q) {
                            $q->where('source', 'field')->orWhereNull('source');
                        });
                    }
                    $count = (int) (clone $baseQuery)->count();
                    if ($count > 0) {
                        $idx = (int) floor(0.75 * ($count - 1));
                        $val = (clone $baseQuery)
                            ->orderBy('metric_value', 'asc')
                            ->skip($idx)
                            ->limit(1)
                            ->value('metric_value');
                        if ($val !== null) {
                            $p75 = round((float) $val, $metric === 'CLS' ? 3 : 1);
                        }
                    }
                } catch (\Throwable) {
                    $count = 0;
                    $p75 = null;
                }
            }

            $status = 'no_data';
            if ($p75 !== null) {
                $status = $p75 <= $bounds['good'] ? 'good' : ($p75 <= $bounds['poor'] ? 'needs-improvement' : 'poor');
            }

            $vitalsSummary[$metric] = [
                'p75' => $p75,
                'samples' => $count,
                'good_budget' => $bounds['good'],
                'poor_threshold' => $bounds['poor'],
                'status' => $status,
            ];
        }

        $poorPages = collect();
        if ($hasVitalsTable) {
            try {
                $poorPages = WebVitalsMetric::where('rating', 'poor')
                    ->where('recorded_at', '>=', now()->subDays(14))
                    ->select('page_path', 'metric_name', DB::raw('COUNT(*) as poor_samples'), DB::raw('AVG(metric_value) as avg_value'))
                    ->groupBy('page_path', 'metric_name')
                    ->orderByDesc('poor_samples')
                    ->limit(15)
                    ->get();
            } catch (\Throwable) {
                $poorPages = collect();
            }
        }

        $pendingJobs = 0;
        $heldEmailJobs = 0;
        $failedJobsCount = 0;
        $recentFailedJobs = collect();

        try {
            if (SchemaCache::hasTable('jobs')) {
                $jobCounts = DB::table('jobs')
                    ->selectRaw('queue, COUNT(*) AS job_count')
                    ->groupBy('queue')
                    ->pluck('job_count', 'queue');
                $heldEmailJobs = (int) $jobCounts->pull('hold-stale-email', 0);
                $pendingJobs = (int) $jobCounts->sum();
            }
            if (SchemaCache::hasTable('failed_jobs')) {
                $failedJobsCount = DB::table('failed_jobs')->count();
                $recentFailedJobs = DB::table('failed_jobs')->orderByDesc('failed_at')->limit(10)->get();
            }
        } catch (\Throwable $e) {
            Log::warning('AdminSystemHealthController queue tables check failed', ['error' => $e->getMessage()]);
        }

        $lastHeartbeat = null;
        $cronActive = false;
        try {
            $lastHeartbeat = Cache::get('scheduler_last_heartbeat');
            if ($lastHeartbeat) {
                $cronActive = Carbon::parse((string) $lastHeartbeat)->diffInMinutes(now()) <= 5;
            }
        } catch (\Throwable) {
            $cronActive = false;
        }

        $error404Count = 0;
        try {
            if (class_exists(RequestLog::class) && SchemaCache::hasTable('request_logs')) {
                $error404Count = RequestLog::where('entity_type', 'error_404')
                    ->where('request_timestamp', '>=', now()->subDays(7))
                    ->count();
            }
        } catch (\Throwable $e) {
            Log::debug('AdminSystemHealthController 404 request_logs probe failed', ['error' => $e->getMessage()]);
        }

        $logPath = storage_path('logs/laravel.log');
        $logSizeMb = 0;
        $recentLogErrors = [];
        try {
            if (is_file($logPath) && is_readable($logPath)) {
                $size = @filesize($logPath) ?: 0;
                $logSizeMb = round($size / 1048576, 2);
                $recentLogErrors = $this->readRecentLogErrors($logPath, $size);
            }
        } catch (\Throwable $e) {
            Log::debug('AdminSystemHealthController laravel.log probe failed', ['error' => $e->getMessage()]);
        }

        $diskFreeGb = null;
        try {
            if (function_exists('disk_free_space')) {
                $free = @disk_free_space(base_path());
                if (is_numeric($free) && $free > 0) {
                    $diskFreeGb = round(((float) $free) / 1073741824, 2);
                }
            }
        } catch (\Throwable $e) {
            Log::debug('AdminSystemHealthController disk_free_space probe failed', ['error' => $e->getMessage()]);
        }

        $smtpHealth = [
            'status' => 'unknown',
            'context' => null,
            'checked_at' => null,
            'diagnosis' => null,
        ];
        $spamTelemetry = ['blocked_24h' => 0, 'blocked_7d' => 0, 'auto_ip_blocked_7d' => 0, 'quarantined_7d' => 0];
        $quarantinedInquiries = 0;

        try {
            $smtpHealth = app(SmtpDiagnosticService::class)->getHealthStatus();
            $spamTelemetry = app(ContactSpamGuardService::class)->getTelemetrySummary();
            if (SchemaCache::hasTable('contacts') && SchemaCache::hasColumn('contacts', 'is_spam')) {
                $quarantinedInquiries = Contact::quarantined()->count();
            }
        } catch (\Throwable $e) {
            Log::debug('AdminSystemHealthController SMTP/spam telemetry probe failed', ['error' => $e->getMessage()]);
        }

        $dbLatencyMs = null;
        try {
            $t0 = microtime(true);
            DB::select('SELECT 1');
            $dbLatencyMs = round((microtime(true) - $t0) * 1000, 2);
        } catch (\Throwable $e) {
            Log::warning('AdminSystemHealthController database ping failed', ['error' => $e->getMessage()]);
        }

        $opcacheEnabled = function_exists('opcache_get_status') && is_array(@opcache_get_status(false));
        $memoryUsageMb = round(memory_get_usage(true) / 1048576, 1);

        $system = [
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'env' => app()->environment(),
            'debug_enabled' => (bool) config('app.debug'),
            'cache_driver' => config('cache.default'),
            'queue_driver' => config('queue.default'),
            'session_driver' => config('session.driver'),
            'session_encrypted' => (bool) config('session.encrypt'),
            'db_latency_ms' => $dbLatencyMs,
            'php_memory_limit' => (string) ini_get('memory_limit'),
            'php_memory_usage_mb' => $memoryUsageMb,
            'opcache_enabled' => $opcacheEnabled,
            'pending_jobs' => $pendingJobs,
            'held_email_jobs' => $heldEmailJobs,
            'failed_jobs' => $failedJobsCount,
            'cron_active' => $cronActive,
            'last_heartbeat' => $lastHeartbeat,
            'errors_404_7d' => $error404Count,
            'log_size_mb' => $logSizeMb,
            'disk_free_gb' => $diskFreeGb,
            'quarantined_inquiries' => $quarantinedInquiries,
        ];

        $latestSyntheticRun = null;
        try {
            if (SchemaCache::hasTable('synthetic_test_runs')) {
                $latestSyntheticRun = SyntheticTestRun::latest('id')->first();
            }
        } catch (\Throwable $e) {
            Log::debug('AdminSystemHealthController synthetic_test_runs probe failed', ['error' => $e->getMessage()]);
        }

        return view('admin.health.index', compact('vitalsSummary', 'poorPages', 'recentFailedJobs', 'recentLogErrors', 'system', 'smtpHealth', 'spamTelemetry', 'latestSyntheticRun'));
    }

    public function retryFailedJobs(ConfigAuditService $audit): RedirectResponse
    {
        try {
            Artisan::call('queue:retry', ['id' => ['all']]);
            $audit->log(
                section: 'infrastructure',
                action: 'updated',
                settingKey: 'failed_jobs_retry',
                summary: 'Retried all failed queue jobs from System Health Dashboard',
            );

            return redirect()->route('admin.health.index')->with('success', 'Queued all failed jobs for retry.');
        } catch (\Throwable $e) {
            return redirect()->route('admin.health.index')->withErrors(['queue' => $e->getMessage()]);
        }
    }

    /**
     * Read only the tail 64 KB of laravel.log in constant O(1) memory so multi-megabyte log files never OOM.
     *
     * @return list<string>
     */
    private function readRecentLogErrors(string $logPath, int $fileSize): array
    {
        if ($fileSize <= 0) {
            return [];
        }

        $handle = @fopen($logPath, 'rb');
        if (! $handle) {
            return [];
        }

        try {
            $maxBytes = 65536;
            $offset = max(0, $fileSize - $maxBytes);
            if ($offset > 0) {
                fseek($handle, $offset);
            }
            $chunk = stream_get_contents($handle) ?: '';
        } finally {
            fclose($handle);
        }

        if ($chunk === '') {
            return [];
        }

        $lines = preg_split('/\r\n|\r|\n/', $chunk) ?: [];
        $errors = [];
        foreach (array_reverse($lines) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (str_contains($line, '.ERROR:') || str_contains($line, '.CRITICAL:')) {
                $errors[] = function_exists('mb_strcut') ? mb_strcut($line, 0, 260, 'UTF-8') : substr($line, 0, 260);
                if (count($errors) >= 10) {
                    break;
                }
            }
        }

        return $errors;
    }
}
