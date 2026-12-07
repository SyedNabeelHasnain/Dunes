<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class BookingPayment extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'booking_id', 'payment_intent_id', 'amount', 'currency', 'status',
        'payment_url', 'notes', 'customer_name', 'customer_email',
        'customer_phone', 'description',
    ];

    protected $casts = [
        'amount' => 'float',
    ];

    protected $hidden = ['marketing_consent_record_id'];

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }
}
