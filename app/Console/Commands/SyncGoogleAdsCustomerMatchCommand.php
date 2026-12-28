<?php

namespace App\Console\Commands;

use App\Models\GoogleAdsCustomerMatchConnection;
use App\Models\GoogleAdsCustomerMatchSyncLog;
use App\Services\GoogleAdsDataManagerSyncService;
use App\Support\SchemaCache;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncGoogleAdsCustomerMatchCommand extends Command
{
    protected $signature = 'google-ads:sync-customer-match
                            {--connection= : Sync a single connection ID}
                            {--scheduled : Only run connections due per their configured schedule}
                            {--validate-only : Run Google Data Manager API v1 dry-run validation}';

    protected $description = 'Refresh Google Ads Customer Match HTTPS feed snapshots and push due Google Data Manager API v1 connections';

    public function handle(GoogleAdsDataManagerSyncService $syncService): int
    {
        if (! SchemaCache::hasTable('google_ads_customer_match_connections')) {
            $this->info('Customer Match connections table not migrated yet; skipping.');

            return self::SUCCESS;
        }

        $query = GoogleAdsCustomerMatchConnection::query()->where('is_active', true);
        if ($this->option('connection')) {
            $query->where('id', (int) $this->option('connection'));
        }

        $connections = $query->get();
        if ($connections->isEmpty()) {
            $this->info('No active Google Ads Customer Match connections found.');

            return self::SUCCESS;
        }

        $isScheduled = (bool) $this->option('scheduled');
        $validateOnly = (bool) $this->option('validate-only');
        $failures = 0;

        foreach ($connections as $connection) {
            try {
                $willPushApi = $connection->hasApiPushEnabled()
                    && $connection->hasApiCredentialsConfigured()
                    && (! $isScheduled || $syncService->isDueForScheduledSync($connection));

                // Refresh HTTPS Pull telemetry counters ahead of Google Ads Data Manager scheduled pulls
                // (Skip redundant build when an immediate API push on a hybrid connection will update counters right below)
                if ($connection->hasHttpsPullEnabled() && ! $willPushApi) {
                    $payload = $syncService->buildConnectionFeedPayload($connection);
                    $connection->update([
                        'last_synced_count' => $payload['csv_stats']['exported_count'],
                        'last_email_count' => $payload['csv_stats']['email_count'],
                        'last_phone_count' => $payload['csv_stats']['phone_count'],
                        'last_both_count' => $payload['csv_stats']['both_count'],
                        'last_payload_hash' => $payload['sha256'],
                    ]);
                    $this->line(sprintf(
                        '[%s] Refreshed HTTPS feed snapshot (%d unique contacts).',
                        $connection->name,
                        $payload['csv_stats']['exported_count']
                    ));
                }

                // Execute Direct Google Data Manager API v1 push when configured and due
                if ($willPushApi) {
                    $result = $syncService->pushAudienceToGoogle($connection, $validateOnly);
                    if ($result['success']) {
                        $this->info(sprintf('[%s] %s', $connection->name, $result['message']));
                    } else {
                        $failures++;
                        $this->error(sprintf('[%s] API Push failed: %s', $connection->name, $result['message']));
                    }
                }
            } catch (\Throwable $e) {
                $failures++;
                Log::warning('SyncGoogleAdsCustomerMatchCommand connection sync failed', [
                    'connection_id' => $connection->id,
                    'error' => $e->getMessage(),
                ]);
                $this->error(sprintf('[%s] Unexpected error: %s', $connection->name, $e->getMessage()));
            }
        }

        // Prune sync logs older than 90 days to prevent unbounded log table growth
        if ($isScheduled && SchemaCache::hasTable('google_ads_customer_match_sync_logs')) {
            GoogleAdsCustomerMatchSyncLog::query()
                ->where('created_at', '<', now()->subDays(90))
                ->delete();
        }

        return $failures > 0 ? self::FAILURE : self::SUCCESS;
    }
}
