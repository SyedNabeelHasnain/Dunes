<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AbExperiment extends Model
{
    protected $table = 'ab_experiments';

    protected $fillable = [
        'name',
        'key',
        'status',
        'target_path',
        'variants',
        'traffic_allocation',
        'primary_goal_slug',
        'bot_safe_control',
        'started_at',
        'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'variants' => 'array',
            'traffic_allocation' => 'integer',
            'bot_safe_control' => 'boolean',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }
}
