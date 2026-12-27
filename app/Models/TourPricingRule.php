<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TourPricingRule extends Model
{
    protected $table = 'tour_pricing_rules';

    protected $fillable = [
        'tour_id',
        'tier_id',
        'name',
        'rule_type',
        'start_date',
        'end_date',
        'days_of_week',
        'min_days_ahead',
        'min_occupancy_pct',
        'adjustment_type',
        'adjustment_value',
        'priority',
        'is_active',
    ];

    protected $casts = [
        'tour_id' => 'integer',
        'tier_id' => 'integer',
        'start_date' => 'date',
        'end_date' => 'date',
        'days_of_week' => 'array',
        'min_days_ahead' => 'integer',
        'min_occupancy_pct' => 'integer',
        'adjustment_value' => 'float',
        'priority' => 'integer',
        'is_active' => 'boolean',
    ];

    public function tour(): BelongsTo
    {
        return $this->belongsTo(Tour::class);
    }

    public function tier(): BelongsTo
    {
        return $this->belongsTo(Tier::class);
    }
}
