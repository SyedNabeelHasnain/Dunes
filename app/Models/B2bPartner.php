<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class B2bPartner extends Model
{
    protected $table = 'b2b_partners';

    protected $fillable = [
        'name',
        'company_name',
        'partner_type',
        'code',
        'portal_token',
        'contact_email',
        'contact_phone',
        'commission_type',
        'commission_rate',
        'guest_discount_pct',
        'status',
        'notes',
    ];

    protected $casts = [
        'commission_rate' => 'float',
        'guest_discount_pct' => 'float',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $partner): void {
            if (empty($partner->portal_token)) {
                $partner->portal_token = Str::random(48);
            }
            if (! empty($partner->code)) {
                $partner->code = strtoupper(trim((string) preg_replace('/[^A-Za-z0-9_-]/', '', $partner->code)));
            }
        });
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'partner_id');
    }

    public function calculateCommission(float $bookingNetTotal, int $payingGuests): float
    {
        if ($this->commission_type === 'fixed_per_guest') {
            return round(max(0, $this->commission_rate) * max(1, $payingGuests), 2);
        }

        return round(($bookingNetTotal * max(0, min(100, $this->commission_rate))) / 100, 2);
    }
}
