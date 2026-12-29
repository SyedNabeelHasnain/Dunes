<?php

use App\Services\GoogleAdsDataManagerSyncService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('google_ads_customer_match_connections')) {
            return;
        }

        // Upgrade existing HTTPS / Hybrid connections from 6-column schema to the 9-column
        // Data Manager schema (including IP Address + First/Last IP Timestamps) while keeping
        // feed_slug and HTTP Basic Auth credentials 100% unchanged.
        DB::table('google_ads_customer_match_connections')
            ->whereIn('sync_mode', ['https_pull', 'hybrid'])
            ->where('csv_template', 'full_6col')
            ->update([
                'csv_template' => GoogleAdsDataManagerSyncService::DEFAULT_HTTPS_CSV_TEMPLATE,
                'last_payload_hash' => null,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('google_ads_customer_match_connections')) {
            return;
        }

        DB::table('google_ads_customer_match_connections')
            ->whereIn('sync_mode', ['https_pull', 'hybrid'])
            ->where('csv_template', GoogleAdsDataManagerSyncService::DEFAULT_HTTPS_CSV_TEMPLATE)
            ->update([
                'csv_template' => 'full_6col',
                'last_payload_hash' => null,
                'updated_at' => now(),
            ]);
    }
};
