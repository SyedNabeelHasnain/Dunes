<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Services\SettingsService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class SettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $path = database_path('seeders/data/settings.json');
        if (! File::exists($path)) {
            return;
        }

        $settings = json_decode(File::get($path), true);
        foreach ($settings as $s) {
            if (SettingsService::isSecretKey($s['setting_key'])) {
                continue;
            }

            Setting::firstOrCreate(
                ['setting_key' => $s['setting_key']],
                ['setting_value' => $s['setting_value']]
            );
        }
    }
}
