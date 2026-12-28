<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoogleAdsCustomerMatchSyncLog extends Model
{
    public $timestamps = false;

    protected $table = 'google_ads_customer_match_sync_logs';

    protected $fillable = [
        'connection_id',
        'direction',
        'status',
        'http_status',
        'records_total',
        'email_count',
        'phone_count',
        'both_count',
        'duplicates_merged',
        'excluded_count',
        'batches_sent',
        'google_request_id',
        'payload_sha256',
        'client_ip',
        'matched_google_cidr',
        'user_agent',
        'duration_ms',
        'message',
        'diagnostics_json',
        'triggered_by',
        'created_at',
    ];

    protected $casts = [
        'connection_id' => 'integer',
        'http_status' => 'integer',
        'records_total' => 'integer',
        'email_count' => 'integer',
        'phone_count' => 'integer',
        'both_count' => 'integer',
        'duplicates_merged' => 'integer',
        'excluded_count' => 'integer',
        'batches_sent' => 'integer',
        'matched_google_cidr' => 'boolean',
        'duration_ms' => 'integer',
        'diagnostics_json' => 'array',
        'triggered_by' => 'integer',
        'created_at' => 'datetime',
    ];

    public function connection(): BelongsTo
    {
        return $this->belongsTo(GoogleAdsCustomerMatchConnection::class, 'connection_id');
    }
}
