<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxInvoice extends Model
{
    protected $table = 'tax_invoices';

    protected $fillable = [
        'invoice_number',
        'booking_id',
        'trn_number',
        'customer_name',
        'customer_email',
        'customer_phone',
        'currency',
        'vat_rate',
        'vat_inclusive',
        'net_taxable_amount',
        'vat_amount',
        'gross_total',
        'paid_amount',
        'balance_due',
        'issued_at',
    ];

    protected $casts = [
        'booking_id' => 'integer',
        'vat_rate' => 'float',
        'vat_inclusive' => 'boolean',
        'net_taxable_amount' => 'float',
        'vat_amount' => 'float',
        'gross_total' => 'float',
        'paid_amount' => 'float',
        'balance_due' => 'float',
        'issued_at' => 'datetime',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
