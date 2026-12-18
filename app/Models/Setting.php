<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use HasFactory;

    protected $fillable = ['setting_key', 'setting_value', 'description'];

    protected static function booted(): void
    {
        static::saving(function (Setting $setting): void {
            $current = $setting->attributes['setting_value'] ?? null;
            if (! empty($setting->setting_key) && $current !== null) {
                $setting->attributes['setting_value'] = \App\Services\SettingsService::encryptForStorage(
                    (string) $setting->setting_key,
                    (string) $current
                );
            }
        });

        static::saved(function (Setting $setting): void {
            $key = (string) ($setting->setting_key ?? '');
            if (
                ! \App\Services\GoogleTagManagerService::$syncingFromTags
                && in_array($key, ['google_ads_id', 'google_ga4_id', 'google_gtm_id'], true)
            ) {
                try {
                    app(\App\Services\GoogleTagManagerService::class)->syncTagsFromLegacySettings([
                        $key => (string) ($setting->setting_value ?? ''),
                    ]);
                } catch (\Throwable) {
                    // Non-blocking during migrations/isolated CLI runs
                }
            }
        });
    }

    public function getSettingValueAttribute($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $str = (string) $value;
        if (str_starts_with($str, 'enc::')) {
            return \App\Services\SettingsService::decryptFromStorage(
                (string) ($this->attributes['setting_key'] ?? ''),
                $str
            );
        }

        return $str;
    }

    public static function getVal(string $key, ?string $default = null): ?string
    {
        $val = static::where('setting_key', $key)->value('setting_value');

        if ($val === null) {
            return $default;
        }

        return \App\Services\SettingsService::decryptFromStorage($key, (string) $val);
    }

    public static function setVal(string $key, ?string $value, ?string $description = null): static
    {
        $attributes = ['setting_value' => $value !== null ? (string) $value : ''];
        if ($description !== null) {
            $attributes['description'] = $description;
        }

        $record = static::updateOrCreate(
            ['setting_key' => $key],
            $attributes
        );

        try {
            \Illuminate\Support\Facades\Cache::forget('site_settings_cache');
            app(\App\Services\SettingsService::class)->clearCache();
        } catch (\Throwable) {
            // Non-blocking in isolated CLI/unit contexts
        }

        return $record;
    }
}
