<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WebhookEndpoint extends Model
{
    protected $table = 'webhook_endpoints';

    protected $fillable = [
        'name',
        'target_url',
        'signing_secret',
        'events',
        'is_active',
        'failure_count',
        'last_triggered_at',
        'created_by',
    ];

    protected $hidden = [
        'signing_secret',
    ];

    protected $casts = [
        'events' => 'array',
        'is_active' => 'boolean',
        'failure_count' => 'integer',
        'last_triggered_at' => 'datetime',
        'created_by' => 'integer',
    ];

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class, 'webhook_endpoint_id');
    }

    public function subscribesTo(string $eventName): bool
    {
        if (! $this->is_active) {
            return false;
        }
        $events = is_array($this->events) ? $this->events : [];

        return in_array('*', $events, true) || in_array($eventName, $events, true);
    }
}
