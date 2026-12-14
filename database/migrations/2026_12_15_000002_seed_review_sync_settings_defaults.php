<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $defaults = [
            'reviews_google_sync_enabled' => '1',
            'reviews_tripadvisor_sync_enabled' => '1',
            'reviews_show_provider_on_home' => '1',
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

    public function down(): void
    {
        // Keep user-configured sync toggles intact on rollback
    }
};
