<?php

namespace App\Models;

use App\Services\SettingsService;
use App\Traits\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class TourGlanceBadge extends Model
{
    use HasTranslations;

    public const CACHE_KEY = 'tour_glance_badges_active_v1';

    /**
     * Static Tailwind class presets so Tailwind CSS v4 scanner always emits every utility.
     *
     * @var array<string, array{name: string, pill_class: string, icon_class: string, dot_class: string}>
     */
    public const COLOR_THEMES = [
        'emerald' => [
            'name' => 'Emerald (Verified)',
            'pill_class' => 'bg-emerald-50 text-emerald-700 border border-emerald-200',
            'icon_class' => 'text-emerald-600',
            'dot_class' => 'bg-emerald-500',
        ],
        'primary' => [
            'name' => 'Desert Orange (Brand)',
            'pill_class' => 'bg-primary/10 text-primary-accessible border border-primary/25',
            'icon_class' => 'text-primary',
            'dot_class' => 'bg-primary',
        ],
        'sky' => [
            'name' => 'Sky Blue (Support)',
            'pill_class' => 'bg-sky-50 text-sky-800 border border-sky-200',
            'icon_class' => 'text-sky-600',
            'dot_class' => 'bg-sky-500',
        ],
        'amber' => [
            'name' => 'Amber Gold (Guarantee)',
            'pill_class' => 'bg-amber-50 text-amber-800 border border-amber-200',
            'icon_class' => 'text-amber-600',
            'dot_class' => 'bg-amber-500',
        ],
        'violet' => [
            'name' => 'Violet (Premium)',
            'pill_class' => 'bg-violet-50 text-violet-800 border border-violet-200',
            'icon_class' => 'text-violet-600',
            'dot_class' => 'bg-violet-500',
        ],
        'slate' => [
            'name' => 'Slate (Neutral)',
            'pill_class' => 'bg-slate-100 text-slate-700 border border-slate-200',
            'icon_class' => 'text-slate-600',
            'dot_class' => 'bg-slate-500',
        ],
    ];

    /**
     * Curated Bootstrap Icons options for CMS picker.
     *
     * @var array<string, string>
     */
    public const ICON_OPTIONS = [
        'bi-patch-check-fill' => 'Verified Check Seal',
        'bi-building-check' => 'Direct Operator Building',
        'bi-whatsapp' => 'WhatsApp Icon',
        'bi-award-fill' => 'Award / Guarantee Ribbon',
        'bi-shield-check' => 'Safety Shield',
        'bi-star-fill' => 'Star Rating',
        'bi-lightning-charge-fill' => 'Instant / Fast Bolt',
        'bi-clock-history' => '24/7 Clock',
        'bi-people-fill' => 'Family / Group',
        'bi-check-circle-fill' => 'Solid Check Circle',
        'bi-geo-alt-fill' => 'Location Pin',
        'bi-compass-fill' => 'Tour Compass',
    ];

    protected $table = 'tour_glance_badges';

    protected $translatable = [
        'label',
    ];

    protected $fillable = [
        'slug',
        'label',
        'icon',
        'color_theme',
        'scope',
        'tour_ids',
        'priority',
        'status',
    ];

    protected $casts = [
        'tour_ids' => 'array',
        'priority' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saved(static function (): void {
            self::flushCache();
        });

        static::deleted(static function (): void {
            self::flushCache();
        });
    }

    public static function flushCache(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable $e) {
            Log::debug('TourGlanceBadge cache flush failed', ['error' => $e->getMessage()]);
        }
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function appliesToTour(?Tour $tour): bool
    {
        if ($this->scope !== 'specific_tours') {
            return true;
        }

        if (! $tour) {
            return false;
        }

        $ids = array_map('intval', is_array($this->tour_ids) ? $this->tour_ids : []);

        return in_array((int) $tour->id, $ids, true);
    }

    public function resolvedLabel(?string $locale = null, ?string $licenseNumber = null): string
    {
        $raw = (string) ($this->getTranslation('label', $locale) ?? '');
        if ($raw === '') {
            return '';
        }

        if (str_contains($raw, '{license}')) {
            $license = $licenseNumber;
            if ($license === null || trim($license) === '') {
                try {
                    $license = app(SettingsService::class)->get('company_license_number', '1430583');
                } catch (\Throwable) {
                    $license = '1430583';
                }
            }
            $license = trim((string) $license) !== '' ? trim((string) $license) : '1430583';
            $raw = str_replace('{license}', $license, $raw);
        }

        return $raw;
    }

    /**
     * @return array{name: string, pill_class: string, icon_class: string, dot_class: string}
     */
    public function themeConfig(): array
    {
        $theme = (string) ($this->color_theme ?: 'primary');

        return self::COLOR_THEMES[$theme] ?? self::COLOR_THEMES['primary'];
    }

    public function safeIcon(): string
    {
        $icon = trim((string) ($this->icon ?: 'bi-patch-check-fill'));

        return preg_match('/^bi-[a-z0-9-]+$/', $icon) ? $icon : 'bi-patch-check-fill';
    }
}
