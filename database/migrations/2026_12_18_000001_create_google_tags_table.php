<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('google_tags')) {
            Schema::create('google_tags', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('tag_id', 40)->unique();
                $table->string('tag_type', 20)->default('ads')->index(); // ads | ga4 | google_tag | gtm
                $table->string('loader_endpoint', 20)->default('gtag'); // gtag | gtm
                $table->string('injection_mode', 20)->default('head_async'); // head_async | deferred_idle
                $table->boolean('enhanced_conversions')->default(true);
                $table->boolean('send_page_view')->default(true);
                $table->boolean('is_primary')->default(false)->index();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedSmallInteger('sort_order')->default(10);
                $table->string('notes', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        // Non-destructive backfill from existing live CMS settings (only inserts missing tag_ids)
        if (! Schema::hasTable('settings')) {
            return;
        }

        $settings = DB::table('settings')
            ->whereIn('setting_key', [
                'google_ads_id',
                'google_ga4_id',
                'google_gtm_id',
                'google_enhanced_conversions_enabled',
            ])
            ->pluck('setting_value', 'setting_key');

        $now = now();
        $enhanced = ((string) ($settings['google_enhanced_conversions_enabled'] ?? '1')) !== '0';

        $rawAdsId = trim((string) ($settings['google_ads_id'] ?? ''));
        $adsId = function_exists('normalize_google_ads_id') ? normalize_google_ads_id($rawAdsId) : strtoupper($rawAdsId);
        $hasPrimaryAlready = DB::table('google_tags')->where('is_primary', true)->exists();
        $seededAds = false;

        if ($adsId !== '' && preg_match('/^AW-\d{6,15}$/i', $adsId)) {
            $adsId = strtoupper($adsId);
            if (! DB::table('google_tags')->where('tag_id', $adsId)->exists()) {
                DB::table('google_tags')->insert([
                    'name' => 'Google Ads Primary Tag',
                    'tag_id' => $adsId,
                    'tag_type' => 'ads',
                    'loader_endpoint' => 'gtag',
                    'injection_mode' => 'head_async',
                    'enhanced_conversions' => $enhanced,
                    'send_page_view' => false,
                    'is_primary' => ! $hasPrimaryAlready,
                    'is_active' => true,
                    'sort_order' => 1,
                    'notes' => 'Auto-migrated from CMS Google Ads Conversion ID setting.',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $hasPrimaryAlready = true;
                $seededAds = true;
            }
        }

        $ga4Id = strtoupper(trim((string) ($settings['google_ga4_id'] ?? '')));
        if ($ga4Id !== '' && preg_match('/^G-[A-Z0-9]{6,16}$/', $ga4Id)) {
            if (! DB::table('google_tags')->where('tag_id', $ga4Id)->exists()) {
                DB::table('google_tags')->insert([
                    'name' => 'Google Analytics 4 Web Stream',
                    'tag_id' => $ga4Id,
                    'tag_type' => 'ga4',
                    'loader_endpoint' => 'gtag',
                    'injection_mode' => 'head_async',
                    'enhanced_conversions' => false,
                    'send_page_view' => true,
                    'is_primary' => ! $hasPrimaryAlready && ! $seededAds,
                    'is_active' => true,
                    'sort_order' => 2,
                    'notes' => 'Auto-migrated from CMS GA4 Measurement ID setting.',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $hasPrimaryAlready = true;
            }
        }

        $gtmId = strtoupper(trim((string) ($settings['google_gtm_id'] ?? '')));
        if ($gtmId !== '' && preg_match('/^GTM-[A-Z0-9]{5,14}$/', $gtmId)) {
            if (! DB::table('google_tags')->where('tag_id', $gtmId)->exists()) {
                DB::table('google_tags')->insert([
                    'name' => 'Google Tag Manager Container',
                    'tag_id' => $gtmId,
                    'tag_type' => 'gtm',
                    'loader_endpoint' => 'gtm',
                    'injection_mode' => 'deferred_idle',
                    'enhanced_conversions' => false,
                    'send_page_view' => false,
                    'is_primary' => false,
                    'is_active' => true,
                    'sort_order' => 3,
                    'notes' => 'Auto-migrated from CMS Google Tag Manager ID setting.',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        try {
            Cache::forget('google_tags_registry_v1');
            Cache::forget('site_settings_cache');
        } catch (\Throwable) {
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('google_tags');
    }
};
