<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConversionGoal extends Model
{
    protected $table = 'conversion_goals';

    protected $fillable = [
        'name',
        'slug',
        'event_name',
        'target_route',
        'value_aed',
        'is_primary',
        'is_active',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'value_aed' => 'decimal:2',
            'is_primary' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
