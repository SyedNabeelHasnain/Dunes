<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class VisitorSessionRecording extends Model
{
    use HasFactory;

    protected $table = 'visitor_session_recordings';

    protected $fillable = [
        'session_id',
        'client_ip',
        'country',
        'city',
        'device_type',
        'browser_name',
        'os_name',
        'landing_page',
        'exit_page',
        'traffic_channel',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'referrer_url',
        'gclid',
        'fbclid',
        'duration_seconds',
        'events_count',
        'max_scroll_percent',
        'clicks_count',
        'pages_count',
        'storage_path',
        'file_size_bytes',
        'is_starred',
        'has_inquiry',
        'status',
        'started_at',
        'last_event_at',
    ];

    protected $casts = [
        'duration_seconds' => 'integer',
        'events_count' => 'integer',
        'max_scroll_percent' => 'integer',
        'clicks_count' => 'integer',
        'pages_count' => 'integer',
        'file_size_bytes' => 'integer',
        'is_starred' => 'boolean',
        'has_inquiry' => 'boolean',
        'started_at' => 'datetime',
        'last_event_at' => 'datetime',
    ];

    /**
     * Get human formatted duration (e.g. 2m 14s or 45s).
     */
    public function getFormattedDurationAttribute(): string
    {
        $sec = (int) $this->duration_seconds;
        if ($sec < 60) {
            return "{$sec}s";
        }
        $m = floor($sec / 60);
        $s = $sec % 60;

        return "{$m}m {$s}s";
    }

    /**
     * Get human formatted file size (KB / MB).
     */
    public function getFormattedFileSizeAttribute(): string
    {
        $bytes = (int) $this->file_size_bytes;
        if ($bytes <= 0) {
            return '0 KB';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1) . ' KB';
        }

        return round($bytes / 1048576, 2) . ' MB';
    }

    /**
     * Get device icon class for UI.
     */
    public function getDeviceIconAttribute(): string
    {
        return match (strtolower($this->device_type ?? '')) {
            'mobile' => 'bi-phone',
            'tablet' => 'bi-tablet',
            default => 'bi-laptop',
        };
    }

    /**
     * Get clean landing page path without query params.
     */
    public function getCleanLandingPageAttribute(): string
    {
        if (empty($this->landing_page)) {
            return '/';
        }
        $p = parse_url($this->landing_page, PHP_URL_PATH);

        return ! empty($p) ? $p : '/';
    }

    /**
     * Get clean exit page path without query params.
     */
    public function getCleanExitPageAttribute(): string
    {
        if (empty($this->exit_page)) {
            return '';
        }
        $p = parse_url($this->exit_page, PHP_URL_PATH);

        return ! empty($p) ? $p : '';
    }

    /**
     * Normalized traffic source label for UI badges & display.
     */
    public function getNormalizedChannelAttribute(): string
    {
        return ! empty($this->traffic_channel) ? $this->traffic_channel : 'Direct';
    }

    /**
     * Concise secondary detail for the Traffic Source column.
     */
    public function getSourceDetailAttribute(): string
    {
        if (! empty($this->utm_campaign) && $this->utm_campaign !== 'Not Available') {
            $camp = mb_strlen($this->utm_campaign) > 28
                ? mb_substr($this->utm_campaign, 0, 27) . '…'
                : $this->utm_campaign;

            return 'Campaign: ' . $camp;
        }

        if (! empty($this->gclid)) {
            return 'Google Click ID (GCLID)';
        }

        if (! empty($this->fbclid)) {
            return 'Meta Click ID (FBCLID)';
        }

        if (! empty($this->referrer_url) && ! in_array($this->referrer_url, ['Not Available', 'Direct / None'], true)) {
            $host = parse_url($this->referrer_url, PHP_URL_HOST);
            if (! empty($host)) {
                return preg_replace('/^www\./i', '', $host);
            }
        }

        if (! empty($this->utm_source) && ! in_array($this->utm_source, ['Direct', 'Not Available'], true)) {
            return 'utm_source: ' . $this->utm_source;
        }

        return 'Direct / Typed URL';
    }

    /**
     * Engagement classification metadata for the Engagement column.
     *
     * @return array{label: string, badge_class: string, bar_class: string}
     */
    public function getEngagementMetaAttribute(): array
    {
        $scroll = (int) ($this->max_scroll_percent ?? 0);
        $clicks = (int) ($this->clicks_count ?? 0);
        $duration = (int) ($this->duration_seconds ?? 0);

        if ($this->has_inquiry || ($scroll >= 70 && $clicks >= 3) || $clicks >= 8) {
            return [
                'label' => 'High Intent',
                'badge_class' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                'bar_class' => 'bg-emerald-500',
            ];
        }

        if ($scroll >= 40 || $clicks >= 2 || $duration >= 60) {
            return [
                'label' => 'Engaged',
                'badge_class' => 'bg-amber-50 text-amber-800 border-amber-200',
                'bar_class' => 'bg-amber-500',
            ];
        }

        if ($duration < 15 && $clicks === 0 && $scroll < 25) {
            return [
                'label' => 'Quick Bounce',
                'badge_class' => 'bg-rose-50 text-rose-700 border-rose-200',
                'bar_class' => 'bg-rose-400',
            ];
        }

        return [
            'label' => 'Browsing',
            'badge_class' => 'bg-slate-100 text-slate-600 border-slate-200',
            'bar_class' => 'bg-slate-400',
        ];
    }
}
