<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebhookDelivery extends Model
{
    protected $table = 'webhook_deliveries';

    protected $fillable = [
        'webhook_endpoint_id',
        'event_name',
        'payload_id',
        'payload',
        'response_status',
        'response_body',
        'duration_ms',
        'attempt',
        'status',
        'delivered_at',
    ];

    protected $casts = [
        'webhook_endpoint_id' => 'integer',
        'payload' => 'array',
        'response_status' => 'integer',
        'duration_ms' => 'integer',
        'attempt' => 'integer',
        'delivered_at' => 'datetime',
    ];

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'webhook_endpoint_id');
    }
}
