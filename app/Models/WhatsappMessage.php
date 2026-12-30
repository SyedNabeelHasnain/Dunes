<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappMessage extends Model
{
    protected $table = 'whatsapp_messages';

    protected $fillable = [
        'account_id',
        'conversation_id',
        'meta_message_id',
        'direction',
        'message_type',
        'template_name',
        'template_language',
        'body_text',
        'media_id',
        'media_url',
        'media_filename',
        'payload_json',
        'status',
        'error_code',
        'error_message',
        'automation_rule_id',
        'sent_by',
        'is_automated',
        'related_type',
        'related_id',
        'sent_at',
        'delivered_at',
        'read_at',
        'failed_at',
    ];

    protected $casts = [
        'account_id' => 'integer',
        'conversation_id' => 'integer',
        'payload_json' => 'array',
        'automation_rule_id' => 'integer',
        'sent_by' => 'integer',
        'is_automated' => 'boolean',
        'related_id' => 'integer',
        'sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'read_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(WhatsappBusinessAccount::class, 'account_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(WhatsappConversation::class, 'conversation_id');
    }

    public function automationRule(): BelongsTo
    {
        return $this->belongsTo(WhatsappAutomationRule::class, 'automation_rule_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
