<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiKey extends Model
{
    protected $table = 'api_keys';

    protected $fillable = [
        'name',
        'key_prefix',
        'key_hash',
        'scopes',
        'rate_limit_per_minute',
        'partner_id',
        'last_used_at',
        'expires_at',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'scopes' => 'array',
        'rate_limit_per_minute' => 'integer',
        'partner_id' => 'integer',
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
        'is_active' => 'boolean',
        'created_by' => 'integer',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(B2bPartner::class, 'partner_id');
    }

    public function hasScope(string $scope): bool
    {
        if (! $this->is_active) {
            return false;
        }
        if ($this->expires_at !== null && $this->expires_at->isPast()) {
            return false;
        }

        $scopes = is_array($this->scopes) ? $this->scopes : [];

        return in_array('*', $scopes, true) || in_array($scope, $scopes, true);
    }
}
