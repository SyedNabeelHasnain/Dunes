<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class TrackingEventLog extends Model
{
    public $timestamps = false;

    protected $table = 'tracking_event_logs';

    protected $fillable = [
        'platform',
        'event_name',
        'event_id',
        'status',
        'http_status',
        'emq_signals',
        'is_test',
        'response_summary',
        'created_at',
    ];

    protected $casts = [
        'emq_signals' => 'array',
        'is_test' => 'boolean',
        'http_status' => 'integer',
        'created_at' => 'datetime',
    ];

    /**
     * Record a server-side tracking dispatch (never stores raw PII) and auto-prune old logs.
     *
     * @param  array<int, string>  $emqSignals
     */
    public static function record(
        string $platform,
        string $eventName,
        ?string $eventId,
        string $status,
        ?int $httpStatus = null,
        array $emqSignals = [],
        bool $isTest = false,
        ?string $responseSummary = null
    ): void {
        try {
            if (! Schema::hasTable('tracking_event_logs')) {
                return;
            }

            static::create([
                'platform' => Str::limit($platform, 32, ''),
                'event_name' => Str::limit($eventName, 64, ''),
                'event_id' => $eventId !== null ? Str::limit($eventId, 120, '') : null,
                'status' => Str::limit($status, 32, ''),
                'http_status' => $httpStatus,
                'emq_signals' => array_values(array_unique($emqSignals)),
                'is_test' => $isTest,
                'response_summary' => $responseSummary !== null ? Str::limit($responseSummary, 500, '...') : null,
                'created_at' => now(),
            ]);

            // Lightweight rolling retention: keep latest 500 rows cleanly without requiring a heavy cron
            $count = static::count();
            if ($count > 600) {
                $cutoffId = static::orderByDesc('id')->skip(500)->value('id');
                if ($cutoffId) {
                    static::where('id', '<=', $cutoffId)->delete();
                }
            }
        } catch (\Throwable $e) {
            Log::debug('TrackingEventLog::record failed', ['platform' => $platform, 'event' => $eventName, 'error' => $e->getMessage()]);
        }
    }
}
