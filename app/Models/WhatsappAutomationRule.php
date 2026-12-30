<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappAutomationRule extends Model
{
    public const INBOUND_TRIGGERS = [
        'inbound_welcome',
        'inbound_keyword',
        'inbound_after_hours',
        'inbound_fallback',
    ];

    public const OUTBOUND_TRIGGERS = [
        'website_whatsapp_lead',
        'booking_confirmed',
        'payment_link_created',
        'driver_assigned_guest',
        'driver_assigned_captain',
        'pickup_reminder_24h',
        'abandoned_checkout_recovery',
        'post_tour_review_request',
        'admin_alert_new_booking',
        'admin_alert_new_lead',
    ];

    public const ALL_TRIGGERS = [
        'inbound_welcome' => 'Inbound: First-Contact Welcome Auto-Reply',
        'inbound_keyword' => 'Inbound: Keyword-Matched Auto-Responder',
        'inbound_after_hours' => 'Inbound: After-Hours Auto-Responder',
        'inbound_fallback' => 'Inbound: General Fallback Auto-Reply',
        'website_whatsapp_lead' => 'Outbound: Website WhatsApp Inquiry Acknowledgement',
        'booking_confirmed' => 'Outbound: Booking Confirmation (+ PDF Ticket Voucher)',
        'payment_link_created' => 'Outbound: Payment Link Dispatched to Guest',
        'driver_assigned_guest' => 'Outbound: Captain & Vehicle Assigned (Guest Alert)',
        'driver_assigned_captain' => 'Outbound: Dispatch Run Alert (Safari Captain)',
        'pickup_reminder_24h' => 'Outbound: 24h Pre-Tour Pickup & Safety Waiver Reminder',
        'abandoned_checkout_recovery' => 'Outbound: Abandoned Checkout Recovery Invite',
        'post_tour_review_request' => 'Outbound: Post-Tour Review Invitation',
        'admin_alert_new_booking' => 'Outbound: Admin Team Alert — New Confirmed Booking',
        'admin_alert_new_lead' => 'Outbound: Admin Team Alert — New WhatsApp Lead',
    ];

    public const VALID_RESPONSE_MODES = ['text', 'interactive_buttons', 'template'];

    public const VALID_RECIPIENT_SCOPES = ['customer', 'driver', 'admin_team', 'custom_phones'];

    protected $table = 'whatsapp_automation_rules';

    protected $fillable = [
        'account_id',
        'name',
        'slug',
        'direction',
        'trigger_event',
        'priority',
        'match_keywords',
        'match_type',
        'response_mode',
        'template_id',
        'template_variable_map_json',
        'attach_booking_voucher_pdf',
        'message_body',
        'quick_reply_buttons_json',
        'recipient_scope',
        'custom_recipient_phones',
        'cooldown_minutes',
        'is_active',
        'execution_count',
        'last_triggered_at',
    ];

    protected $casts = [
        'account_id' => 'integer',
        'priority' => 'integer',
        'template_id' => 'integer',
        'template_variable_map_json' => 'array',
        'attach_booking_voucher_pdf' => 'boolean',
        'quick_reply_buttons_json' => 'array',
        'cooldown_minutes' => 'integer',
        'is_active' => 'boolean',
        'execution_count' => 'integer',
        'last_triggered_at' => 'datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(WhatsappBusinessAccount::class, 'account_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(WhatsappCloudTemplate::class, 'template_id');
    }

    /**
     * Evaluate whether incoming text matches this keyword rule (supports English & Arabic Unicode).
     */
    public function matchesInboundText(string $incomingText): bool
    {
        $raw = trim((string) ($this->match_keywords ?? ''));
        if ($raw === '') {
            return false;
        }

        $haystack = mb_strtolower(trim($incomingText), 'UTF-8');
        if ($haystack === '') {
            return false;
        }

        $keywords = array_filter(array_map(
            static fn (string $k): string => mb_strtolower(trim($k), 'UTF-8'),
            preg_split('/[,\n;|]+/', $raw) ?: []
        ));

        foreach ($keywords as $kw) {
            if ($this->match_type === 'exact' && $haystack === $kw) {
                return true;
            }
            if ($this->match_type === 'starts_with' && str_starts_with($haystack, $kw)) {
                return true;
            }
            if (($this->match_type === 'contains' || ! in_array($this->match_type, ['exact', 'starts_with'], true)) && str_contains($haystack, $kw)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Render dynamic placeholders (`{guest_name}`, `{tour_name}`, etc.) safely.
     *
     * @param  array<string, scalar|null>  $context
     */
    public static function renderPlaceholders(string $text, array $context): string
    {
        $rendered = $text;
        foreach ($context as $key => $value) {
            $rendered = str_replace('{'.$key.'}', trim((string) ($value ?? '')), $rendered);
        }

        return trim((string) preg_replace('/\{[a-z0-9_]+\}/i', '', $rendered));
    }

    /**
     * Parse custom comma-separated recipient phones into E.164 list.
     *
     * @return list<string>
     */
    public function parsedCustomRecipientPhones(): array
    {
        $raw = trim((string) ($this->custom_recipient_phones ?? ''));
        if ($raw === '') {
            return [];
        }

        $out = [];
        foreach (preg_split('/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $item) {
            $digits = preg_replace('/\D+/', '', $item) ?? '';
            if (strlen($digits) >= 8 && strlen($digits) <= 15) {
                $out[] = '+'.$digits;
            }
        }

        return array_values(array_unique($out));
    }
}
