<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tracking_event_logs')) {
            Schema::create('tracking_event_logs', function (Blueprint $table) {
                $table->id();
                $table->string('platform', 32)->index(); // meta_capi, ga4_mp
                $table->string('event_name', 64)->index();
                $table->string('event_id', 120)->nullable()->index();
                $table->string('status', 32)->index(); // dispatched, failed, skipped_consent, test_ok, test_failed
                $table->unsignedSmallInteger('http_status')->nullable();
                $table->json('emq_signals')->nullable();
                $table->boolean('is_test')->default(false)->index();
                $table->string('response_summary', 500)->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }

        // Seed non-destructive enterprise tracking defaults only if keys are absent
        if (Schema::hasTable('settings')) {
            $defaults = [
                'google_consent_mode' => 'advanced',
                'google_tracking_mode' => 'direct_gtag',
                'google_enhanced_conversions_enabled' => '1',
                'meta_pixel_consent_mode' => 'consent_aware',
                'meta_advanced_matching_enabled' => '1',
                'meta_graph_version' => 'v24.0',
            ];

            $now = now();
            foreach ($defaults as $key => $val) {
                if (! DB::table('settings')->where('setting_key', $key)->exists()) {
                    DB::table('settings')->insert([
                        'setting_key' => $key,
                        'setting_value' => $val,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tracking_event_logs');
    }
};
