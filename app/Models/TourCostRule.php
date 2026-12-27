<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TourCostRule extends Model
{
    protected $table = 'tour_cost_rules';

    protected $fillable = [
        'tour_id',
        'tier_id',
        'adult_unit_cost',
        'child_unit_cost',
        'vehicle_dispatch_cost',
        'gateway_fee_pct',
        'gateway_fixed_aed',
        'notes',
    ];

    protected $casts = [
        'tour_id' => 'integer',
        'tier_id' => 'integer',
        'adult_unit_cost' => 'float',
        'child_unit_cost' => 'float',
        'vehicle_dispatch_cost' => 'float',
        'gateway_fee_pct' => 'float',
        'gateway_fixed_aed' => 'float',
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
