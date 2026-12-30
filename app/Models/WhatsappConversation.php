<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsappConversation extends Model
{
    protected $table = 'whatsapp_conversations';

    protected $fillable = [
        'account_id',
        'wa_id',
        'customer_phone',
        'customer_name',
        'whatsapp_inquiry_id',
        'booking_id',
        'assigned_to',
        'status',
        'unread_count',
        'last_message_preview',
        'last_message_direction',
        'last_message_at',
        'last_inbound_at',
        'service_window_expires_at',
        'free_entry_expires_at',
        'ad_referral_json',
        'opted_out',
        'opted_out_at',
        'last_auto_reply_at',
        'last_auto_reply_rule_id',
    ];

    protected $casts = [
        'account_id' => 'integer',
        'whatsapp_inquiry_id' => 'integer',
        'booking_id' => 'integer',
        'assigned_to' => 'integer',
        'unread_count' => 'integer',
        'last_message_at' => 'datetime',
        'last_inbound_at' => 'datetime',
        'service_window_expires_at' => 'datetime',
        'free_entry_expires_at' => 'datetime',
        'ad_referral_json' => 'array',
        'opted_out' => 'boolean',
        'opted_out_at' => 'datetime',
        'last_auto_reply_at' => 'datetime',
        'last_auto_reply_rule_id' => 'integer',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(WhatsappBusinessAccount::class, 'account_id');
    }

    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(WhatsappInquiry::class, 'whatsapp_inquiry_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(WhatsappMessage::class, 'conversation_id')->orderBy('id');
    }

    /**
     * Whether Meta's 24-hour free-form Customer Service Window is currently open.
     */
    public function hasOpenServiceWindow(): bool
    {
        return $this->service_window_expires_at !== null && $this->service_window_expires_at->isFuture();
    }

    /**
     * Whether Meta's 72-hour Click-to-WhatsApp Ad Free Entry Point Window is active.
     */
    public function hasOpenFreeEntryWindow(): bool
    {
        return $this->free_entry_expires_at !== null && $this->free_entry_expires_at->isFuture();
    }
}
