<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class GoogleTag extends Model
{
    public const TYPE_ADS = 'ads';
    public const TYPE_GA4 = 'ga4';
    public const TYPE_GOOGLE_TAG = 'google_tag';
    public const TYPE_GTM = 'gtm';

    public const LOADER_GTAG = 'gtag';
    public const LOADER_GTM = 'gtm';

    public const INJECTION_HEAD_ASYNC = 'head_async';
    public const INJECTION_DEFERRED_IDLE = 'deferred_idle';

    protected $fillable = [
        'name',
        'tag_id',
        'tag_type',
        'loader_endpoint',
        'injection_mode',
        'enhanced_conversions',
        'send_page_view',
        'is_primary',
        'is_active',
        'sort_order',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'enhanced_conversions' => 'boolean',
        'send_page_view' => 'boolean',
        'is_primary' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * Normalize a raw Google Tag ID (AW-, G-, GT-, GTM-, or bare numeric Ads ID).
     */
    public static function normalizeTagId(?string $raw, ?string $expectedType = null): string
    {
        $clean = strtoupper(trim((string) ($raw ?? '')));
        if ($clean === '') {
            return '';
        }

        // Strip trailing conversion label if someone pasted AW-17859624049/AbCd...
        if (preg_match('/^(AW-\d{6,15})\/.+$/', $clean, $m)) {
            return $m[1];
        }

        if (preg_match('/^AW[-\s]*(\d[\d\-\s]{4,18}\d)$/', $clean, $m)) {
            return 'AW-'.preg_replace('/\D/', '', $m[1]);
        }

        if ($expectedType === self::TYPE_ADS && preg_match('/^\d[\d\-\s]{4,18}\d$/', $clean)) {
            return 'AW-'.preg_replace('/\D/', '', $clean);
        }

        if (preg_match('/^(G|GT|GTM)-([A-Z0-9]{5,16})$/', $clean, $m)) {
            return $m[1].'-'.$m[2];
        }

        return $clean;
    }

    /**
     * Infer tag type from canonical prefix.
     */
    public static function inferTagType(string $tagId): string
    {
        $upper = strtoupper(trim($tagId));
        if (str_starts_with($upper, 'AW-')) {
            return self::TYPE_ADS;
        }
        if (str_starts_with($upper, 'G-')) {
            return self::TYPE_GA4;
        }
        if (str_starts_with($upper, 'GT-')) {
            return self::TYPE_GOOGLE_TAG;
        }
        if (str_starts_with($upper, 'GTM-')) {
            return self::TYPE_GTM;
        }

        return self::TYPE_GOOGLE_TAG;
    }

    /**
     * Validate canonical Google Tag ID format.
     */
    public static function isValidTagId(string $tagId): bool
    {
        return preg_match('/^(AW-\d{6,15}|G-[A-Z0-9]{6,16}|GT-[A-Z0-9]{6,16}|GTM-[A-Z0-9]{5,14})$/', strtoupper(trim($tagId))) === 1;
    }

    /**
     * Build the exact external script URL for this tag.
     */
    public function scriptUrl(string $serverBase = 'https://www.googletagmanager.com'): string
    {
        $base = rtrim($serverBase, '/');
        $path = ($this->tag_type === self::TYPE_GTM || $this->loader_endpoint === self::LOADER_GTM)
            ? '/gtm.js?id='
            : '/gtag/js?id=';

        return $base.$path.$this->tag_id;
    }

    public function typeLabel(): string
    {
        return match ($this->tag_type) {
            self::TYPE_ADS => 'Google Ads (AW)',
            self::TYPE_GA4 => 'Google Analytics 4 (G)',
            self::TYPE_GOOGLE_TAG => 'Google Tag (GT)',
            self::TYPE_GTM => 'Tag Manager (GTM)',
            default => strtoupper((string) $this->tag_type),
        };
    }
}
