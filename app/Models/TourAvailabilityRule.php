<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TourAvailabilityRule extends Model
{
    protected $table = 'tour_availability_rules';

    protected $fillable = [
        'tour_id',
        'start_date',
        'end_date',
        'is_closed',
        'capacity_override',
        'reason',
        'created_by',
    ];

    protected $casts = [
        'tour_id' => 'integer',
        'start_date' => 'date',
        'end_date' => 'date',
        'is_closed' => 'boolean',
        'capacity_override' => 'integer',
        'created_by' => 'integer',
    ];

    public function tour(): BelongsTo
    {
        return $this->belongsTo(Tour::class);
    }
}
