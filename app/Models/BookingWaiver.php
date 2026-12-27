<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingWaiver extends Model
{
    protected $table = 'booking_waivers';

    protected $fillable = [
        'booking_id',
        'participant_name',
        'is_minor',
        'guardian_name',
        'emergency_phone',
        'medical_fitness_confirmed',
        'liability_accepted',
        'signature_name',
        'signature_svg',
        'waiver_hash',
        'ip_address',
        'user_agent',
        'signed_at',
    ];

    protected $casts = [
        'booking_id' => 'integer',
        'is_minor' => 'boolean',
        'medical_fitness_confirmed' => 'boolean',
        'liability_accepted' => 'boolean',
        'signed_at' => 'datetime',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
