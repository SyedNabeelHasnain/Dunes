<?php

namespace App\Services\WhatsApp;

use App\Jobs\SendWhatsappCloudMessageJob;
use App\Models\Booking;
use App\Models\WhatsappAutomationRule;
use App\Models\WhatsappBusinessAccount;
use App\Models\WhatsappCloudTemplate;
use App\Models\WhatsappConversation;
use App\Models\WhatsappInquiry;
use App\Models\WhatsappMessage;
use App\Services\NotificationManagementService;
use App\Services\SettingsService;
use App\Services\SyntheticTesting\SyntheticVisitorSession;
use App\Support\SchemaCache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Universal WhatsApp Business Cloud API Auto-Responder, Webhook Processor & Lifecycle Automation Engine.
 *
 * Zero company-specific hardcoding — all brand names, URLs, accounts, templates, business hours,
 * keyword rules, and event mappings are read dynamically from CMS CRUD tables & SettingsService.
 */
class WhatsappAutomationService
{
    private const OPT_OUT_KEYWORDS = ['stop', 'unsubscribe', 'opt out', 'optout', 'cancel alerts', 'توقف', 'إلغاء'];

    private const OPT_IN_KEYWORDS = ['start', 'subscribe', 'resume', 'ابدأ'];

    public function __construct(
        protected WhatsappCloudApiService $api,
        protected SettingsService $settings,
    ) {}

    /**
     * Process a verified Meta WhatsApp Cloud API Webhook `POST` payload (inbound messages & delivery statuses).
     *
     * @param  array<string, mixed>  $payload
     * @return array{messages_processed: int, statuses_updated: int, auto_replies_sent: int}
     */
    public function processInboundWebhookPayload(WhatsappBusinessAccount $account, array $payload): array
    {
        $messagesProcessed = 0;
        $statusesUpdated = 0;
        $autoRepliesSent = 0;

        $entries = is_array($payload['entry'] ?? null) ? $payload['entry'] : [];
        foreach ($entries as $entry) {
            $changes = is_array($entry['changes'] ?? null) ? $entry['changes'] : [];
            foreach ($changes as $change) {
                if (($change['field'] ?? '') !== 'messages') {
                    continue;
                }

                $value = is_array($change['value'] ?? null) ? $change['value'] : [];

                // 1. Process Delivery Status Callbacks (sent -> delivered -> read / failed)
                $statuses = is_array($value['statuses'] ?? null) ? $value['statuses'] : [];
                foreach ($statuses as $st) {
                    if ($this->applyDeliveryStatus($st)) {
                        $statusesUpdated++;
                    }
                }

                // 2. Build Contact Profile Lookup Map (`wa_id` => profile name)
                $contactNames = [];
                foreach (is_array($value['contacts'] ?? null) ? $value['contacts'] : [] as $contact) {
                    $cWaId = trim((string) ($contact['wa_id'] ?? ''));
                    $cName = trim((string) ($contact['profile']['name'] ?? ''));
                    if ($cWaId !== '' && $cName !== '') {
                        $contactNames[$cWaId] = $cName;
                    }
                }

                // 3. Process Incoming Customer Messages
                $incomingMessages = is_array($value['messages'] ?? null) ? $value['messages'] : [];
                foreach ($incomingMessages as $msg) {
                    if (! is_array($msg)) {
                        continue;
                    }

                    $res = $this->handleSingleInboundMessage($account, $msg, $contactNames);
                    if ($res['recorded']) {
                        $messagesProcessed++;
                    }
                    if ($res['auto_replied']) {
                        $autoRepliesSent++;
                    }
                }
            }
        }

        $account->update(['last_webhook_received_at' => now()]);

        return [
            'messages_processed' => $messagesProcessed,
            'statuses_updated' => $statusesUpdated,
            'auto_replies_sent' => $autoRepliesSent,
        ];
    }

    /**
     * Trigger outbound automations when a visitor submits the Website WhatsApp Inquiry Modal.
     */
    public function triggerForWebsiteWhatsappLead(WhatsappInquiry $inquiry): int
    {
        if (! $this->tablesReady() || SyntheticVisitorSession::shouldSuppressExternalSideEffects()) {
            return 0;
        }

        $context = $this->buildContextFromInquiry($inquiry);
        $dispatched = 0;

        $dispatched += $this->dispatchRulesForEvent('website_whatsapp_lead', $context, [
            'customer_phone' => $inquiry->phone,
            'customer_name' => $inquiry->name,
            'whatsapp_inquiry_id' => (int) $inquiry->id,
            'related_type' => 'whatsapp_inquiry',
            'related_id' => (int) $inquiry->id,
            'prefer_queue' => true,
        ]);

        $dispatched += $this->dispatchRulesForEvent('admin_alert_new_lead', $context, [
            'customer_phone' => $inquiry->phone,
            'customer_name' => $inquiry->name,
            'whatsapp_inquiry_id' => (int) $inquiry->id,
            'related_type' => 'admin_alert',
            'related_id' => (int) $inquiry->id,
            'prefer_queue' => true,
        ]);

        return $dispatched;
    }

    /**
     * Trigger outbound automations when a Booking is confirmed (Guest Confirmation + optional PDF Voucher & Admin Alert).
     */
    public function triggerForBookingConfirmed(Booking $booking): int
    {
        if (! $this->tablesReady() || SyntheticVisitorSession::shouldSuppressExternalSideEffects()) {
            return 0;
        }

        $context = $this->buildContextFromBooking($booking);
        $dispatched = 0;

        $dispatched += $this->dispatchRulesForEvent('booking_confirmed', $context, [
            'customer_phone' => $booking->phone,
            'customer_name' => $booking->name,
            'booking_id' => (int) $booking->id,
            'related_type' => 'booking',
            'related_id' => (int) $booking->id,
            'ignore_opt_out' => true,
            'prefer_queue' => true,
        ]);

        $dispatched += $this->dispatchRulesForEvent('admin_alert_new_booking', $context, [
            'customer_phone' => $booking->phone,
            'customer_name' => $booking->name,
            'booking_id' => (int) $booking->id,
            'related_type' => 'admin_alert',
            'related_id' => (int) $booking->id,
            'prefer_queue' => true,
        ]);

        return $dispatched;
    }

    /**
     * Trigger direct WhatsApp Cloud API delivery when a Payment Link is created for a Booking.
     *
     * @return array{dispatched: bool, count: int}
     */
    public function triggerForPaymentLink(Booking $booking, string $paymentUrl, float $amount): array
    {
        if (! $this->tablesReady() || SyntheticVisitorSession::shouldSuppressExternalSideEffects()) {
            return ['dispatched' => false, 'count' => 0];
        }

        $context = array_merge($this->buildContextFromBooking($booking), [
            'payment_url' => $paymentUrl,
            'payment_amount' => number_format($amount, 2),
        ]);

        $count = $this->dispatchRulesForEvent('payment_link_created', $context, [
            'customer_phone' => $booking->phone,
            'customer_name' => $booking->name,
            'booking_id' => (int) $booking->id,
            'related_type' => 'booking',
            'related_id' => (int) $booking->id,
            'ignore_opt_out' => true,
            'prefer_queue' => false, // Immediate feedback to admin payment-link action
        ]);

        return ['dispatched' => $count > 0, 'count' => $count];
    }

    /**
     * Trigger Guest & Captain WhatsApp alerts when a Safari Captain & 4x4 Vehicle are assigned in Operations Dispatch.
     */
    public function triggerForDriverAssigned(Booking $booking): int
    {
        if (! $this->tablesReady() || SyntheticVisitorSession::shouldSuppressExternalSideEffects()) {
            return 0;
        }

        $booking->loadMissing(['tour', 'driver.defaultVehicle', 'vehicle']);
        $context = $this->buildContextFromBooking($booking);
        $dispatched = 0;

        $dispatched += $this->dispatchRulesForEvent('driver_assigned_guest', $context, [
            'customer_phone' => $booking->phone,
            'customer_name' => $booking->name,
            'booking_id' => (int) $booking->id,
            'related_type' => 'booking',
            'related_id' => (int) $booking->id,
            'ignore_opt_out' => true,
            'prefer_queue' => true,
        ]);

        $driverPhone = $booking->driver?->phone;
        if ($driverPhone) {
            $dispatched += $this->dispatchRulesForEvent('driver_assigned_captain', $context, [
                'customer_phone' => $booking->phone,
                'driver_phone' => $driverPhone,
                'customer_name' => $booking->driver?->name ?: 'Captain',
                'booking_id' => (int) $booking->id,
                'related_type' => 'driver',
                'related_id' => (int) $booking->id,
                'ignore_opt_out' => true,
                'prefer_queue' => true,
            ]);
        }

        return $dispatched;
    }

    /**
     * Trigger 24h Pre-Tour Pickup & Safety Waiver Reminder via WhatsApp Cloud API.
     */
    public function triggerForPickupReminder(Booking $booking, string $manageUrl, string $waiverUrl): int
    {
        if (! $this->tablesReady() || SyntheticVisitorSession::shouldSuppressExternalSideEffects()) {
            return 0;
        }

        $context = array_merge($this->buildContextFromBooking($booking), [
            'manage_url' => $manageUrl,
            'waiver_url' => $waiverUrl,
        ]);

        return $this->dispatchRulesForEvent('pickup_reminder_24h', $context, [
            'customer_phone' => $booking->phone,
            'customer_name' => $booking->name,
            'booking_id' => (int) $booking->id,
            'related_type' => 'booking',
            'related_id' => (int) $booking->id,
            'ignore_opt_out' => true,
            'prefer_queue' => true,
        ]);
    }

    /**
     * Trigger Abandoned Checkout Recovery via WhatsApp Cloud API (respects STOP opt-outs).
     */
    public function triggerForAbandonedCheckout(Booking $booking): int
    {
        if (! $this->tablesReady() || SyntheticVisitorSession::shouldSuppressExternalSideEffects()) {
            return 0;
        }

        $context = $this->buildContextFromBooking($booking);

        return $this->dispatchRulesForEvent('abandoned_checkout_recovery', $context, [
            'customer_phone' => $booking->phone,
            'customer_name' => $booking->name,
            'booking_id' => (int) $booking->id,
            'related_type' => 'booking',
            'related_id' => (int) $booking->id,
            'ignore_opt_out' => false,
            'prefer_queue' => true,
        ]);
    }

    /**
     * Trigger Post-Tour Review Invitation via WhatsApp Cloud API (respects STOP opt-outs).
     */
    public function triggerForReviewRequest(Booking $booking): int
    {
        if (! $this->tablesReady() || SyntheticVisitorSession::shouldSuppressExternalSideEffects()) {
            return 0;
        }

        $context = $this->buildContextFromBooking($booking);

        return $this->dispatchRulesForEvent('post_tour_review_request', $context, [
            'customer_phone' => $booking->phone,
            'customer_name' => $booking->name,
            'booking_id' => (int) $booking->id,
            'related_type' => 'booking',
            'related_id' => (int) $booking->id,
            'ignore_opt_out' => false,
            'prefer_queue' => true,
        ]);
    }

    /**
     * Seed universal, company-agnostic starter automation rules (inactive until enabled by admin).
     */
    public function seedStarterAutomationRules(?int $accountId = null): int
    {
        if (! SchemaCache::hasTable('whatsapp_automation_rules')) {
            return 0;
        }

        $starters = [
            [
                'slug' => 'inbound-welcome-greeting',
                'name' => 'First-Contact Welcome Auto-Responder',
                'direction' => 'inbound',
                'trigger_event' => 'inbound_welcome',
                'priority' => 20,
                'response_mode' => 'interactive_buttons',
                'message_body' => "Welcome to {company_name}! Thank you for messaging us on WhatsApp.\n\nOur reservations team has received your inquiry and will reply shortly. Tap a quick option below or tell us your preferred date and number of guests:",
                'quick_reply_buttons_json' => [
                    ['id' => 'quick_prices', 'title' => 'Prices & Packages'],
                    ['id' => 'quick_book', 'title' => 'Book a Tour'],
                    ['id' => 'quick_agent', 'title' => 'Speak to Agent'],
                ],
                'recipient_scope' => 'customer',
                'cooldown_minutes' => 120,
                'is_active' => true,
            ],
            [
                'slug' => 'inbound-after-hours-reply',
                'name' => 'After-Hours Concierge Auto-Reply',
                'direction' => 'inbound',
                'trigger_event' => 'inbound_after_hours',
                'priority' => 15,
                'response_mode' => 'text',
                'message_body' => "Thank you for contacting {company_name}! Our live desk is currently outside working hours, but your message is logged with priority.\n\nYou can also browse live availability and book instantly anytime at {company_website}. Our team will follow up first thing in the morning.",
                'recipient_scope' => 'customer',
                'cooldown_minutes' => 180,
                'is_active' => true,
            ],
            [
                'slug' => 'inbound-keyword-pricing',
                'name' => 'Keyword Auto-Reply: Prices & Packages',
                'direction' => 'inbound',
                'trigger_event' => 'inbound_keyword',
                'priority' => 10,
                'match_keywords' => 'price, prices, cost, rate, package, packages, how much, السعر, اسعار, بكم',
                'match_type' => 'contains',
                'response_mode' => 'text',
                'message_body' => "Hello {guest_name}! You can view all live package rates and instant booking options for {company_name} here:\n{company_website}\n\nReply with your preferred date, pickup location, and number of guests and our advisor will send a tailored quote right away.",
                'recipient_scope' => 'customer',
                'cooldown_minutes' => 30,
                'is_active' => true,
            ],
            [
                'slug' => 'outbound-website-lead-ack',
                'name' => 'Website WhatsApp Form — Instant Guest Acknowledgement',
                'direction' => 'outbound',
                'trigger_event' => 'website_whatsapp_lead',
                'priority' => 50,
                'response_mode' => 'template',
                'template_variable_map_json' => ['1' => '{guest_name}', '2' => '{tour_name}', '3' => '{reference}'],
                'message_body' => 'Hello {guest_name}, thank you for inquiring about {tour_name} with {company_name} (Ref: #{reference}). Reply here anytime and our concierge will assist you immediately.',
                'recipient_scope' => 'customer',
                'cooldown_minutes' => 15,
                'is_active' => false,
            ],
            [
                'slug' => 'outbound-booking-confirmation-voucher',
                'name' => 'Confirmed Booking + Live PDF Ticket Voucher',
                'direction' => 'outbound',
                'trigger_event' => 'booking_confirmed',
                'priority' => 50,
                'response_mode' => 'template',
                'attach_booking_voucher_pdf' => true,
                'template_variable_map_json' => ['1' => '{guest_name}', '2' => '{tour_name}', '3' => '{tour_date}', '4' => '{reference}'],
                'message_body' => 'Your booking #{reference} for {tour_name} on {tour_date} with {company_name} is confirmed! Manage booking: {manage_url}',
                'recipient_scope' => 'customer',
                'cooldown_minutes' => 5,
                'is_active' => false,
            ],
            [
                'slug' => 'outbound-payment-link',
                'name' => 'Direct Payment Link Dispatch',
                'direction' => 'outbound',
                'trigger_event' => 'payment_link_created',
                'priority' => 50,
                'response_mode' => 'template',
                'template_variable_map_json' => ['1' => '{guest_name}', '2' => '{reference}', '3' => '{payment_amount}', '4' => '{payment_url}'],
                'message_body' => 'Hello {guest_name}, please complete your payment of AED {payment_amount} for booking #{reference}: {payment_url}',
                'recipient_scope' => 'customer',
                'cooldown_minutes' => 1,
                'is_active' => false,
            ],
            [
                'slug' => 'outbound-driver-assigned-guest',
                'name' => 'Captain & Vehicle Assigned (Guest Notification)',
                'direction' => 'outbound',
                'trigger_event' => 'driver_assigned_guest',
                'priority' => 50,
                'response_mode' => 'template',
                'template_variable_map_json' => ['1' => '{guest_name}', '2' => '{driver_name}', '3' => '{vehicle_plate}', '4' => '{pickup_time}'],
                'message_body' => 'Hello {guest_name}, Captain {driver_name} ({vehicle_plate}) is assigned for your booking #{reference}. Pickup window: {pickup_time}.',
                'recipient_scope' => 'customer',
                'cooldown_minutes' => 5,
                'is_active' => false,
            ],
            [
                'slug' => 'outbound-pickup-reminder-24h',
                'name' => '24h Pre-Tour Pickup & Safety Waiver Reminder',
                'direction' => 'outbound',
                'trigger_event' => 'pickup_reminder_24h',
                'priority' => 50,
                'response_mode' => 'template',
                'template_variable_map_json' => ['1' => '{guest_name}', '2' => '{tour_name}', '3' => '{pickup_time}', '4' => '{waiver_url}'],
                'message_body' => 'Reminder for {guest_name}: {tour_name} pickup window {pickup_time} ({pickup_location}). Sign digital waiver: {waiver_url}',
                'recipient_scope' => 'customer',
                'cooldown_minutes' => 60,
                'is_active' => false,
            ],
            [
                'slug' => 'outbound-abandoned-recovery',
                'name' => 'Abandoned Checkout Recovery Invite',
                'direction' => 'outbound',
                'trigger_event' => 'abandoned_checkout_recovery',
                'priority' => 60,
                'response_mode' => 'template',
                'template_variable_map_json' => ['1' => '{guest_name}', '2' => '{tour_name}', '3' => '{company_website}'],
                'message_body' => 'Hi {guest_name}, we saved your interest in {tour_name} at {company_name}. Reply if you have any questions or need help completing your reservation!',
                'recipient_scope' => 'customer',
                'cooldown_minutes' => 1440,
                'is_active' => false,
            ],
            [
                'slug' => 'outbound-post-tour-review',
                'name' => 'Post-Tour Review Request',
                'direction' => 'outbound',
                'trigger_event' => 'post_tour_review_request',
                'priority' => 60,
                'response_mode' => 'template',
                'template_variable_map_json' => ['1' => '{guest_name}', '2' => '{tour_name}', '3' => '{review_url}'],
                'message_body' => 'Thank you for joining {tour_name} with {company_name}, {guest_name}! We would love your feedback: {review_url}',
                'recipient_scope' => 'customer',
                'cooldown_minutes' => 1440,
                'is_active' => false,
            ],
            [
                'slug' => 'outbound-admin-new-booking',
                'name' => 'Admin Team Alert — New Confirmed Booking',
                'direction' => 'outbound',
                'trigger_event' => 'admin_alert_new_booking',
                'priority' => 50,
                'response_mode' => 'template',
                'template_variable_map_json' => ['1' => '{reference}', '2' => '{guest_name}', '3' => '{tour_name}', '4' => '{total_aed}'],
                'message_body' => 'New Booking #{reference}: {guest_name} ({guest_phone}) booked {tour_name} for {tour_date} — AED {total_aed}.',
                'recipient_scope' => 'admin_team',
                'cooldown_minutes' => 0,
                'is_active' => false,
            ],
            [
                'slug' => 'outbound-admin-new-lead',
                'name' => 'Admin Team Alert — New WhatsApp Lead',
                'direction' => 'outbound',
                'trigger_event' => 'admin_alert_new_lead',
                'priority' => 50,
                'response_mode' => 'template',
                'template_variable_map_json' => ['1' => '{guest_name}', '2' => '{guest_phone}', '3' => '{tour_name}', '4' => '{reference}'],
                'message_body' => 'New WhatsApp Lead #{reference}: {guest_name} ({guest_phone}) inquired about {tour_name}.',
                'recipient_scope' => 'admin_team',
                'cooldown_minutes' => 0,
                'is_active' => false,
            ],
        ];

        $created = 0;
        foreach ($starters as $def) {
            if (WhatsappAutomationRule::where('slug', $def['slug'])->exists()) {
                continue;
            }
            WhatsappAutomationRule::create(array_merge([
                'account_id' => $accountId,
            ], $def));
            $created++;
        }

        return $created;
    }

    /**
     * Handle a single incoming customer message from Meta's Webhook payload.
     *
     * @param  array<string, mixed>  $msg
     * @param  array<string, string>  $contactNames
     * @return array{recorded: bool, auto_replied: bool}
     */
    protected function handleSingleInboundMessage(
        WhatsappBusinessAccount $account,
        array $msg,
        array $contactNames
    ): array {
        $wamid = trim((string) ($msg['id'] ?? ''));
        if ($wamid !== '' && WhatsappMessage::where('meta_message_id', $wamid)->exists()) {
            // Strict idempotency against Meta webhook retries
            return ['recorded' => false, 'auto_replied' => false];
        }

        $fromWaId = preg_replace('/\D+/', '', (string) ($msg['from'] ?? '')) ?? '';
        if ($fromWaId === '') {
            return ['recorded' => false, 'auto_replied' => false];
        }

        $msgType = strtolower(trim((string) ($msg['type'] ?? 'text'))) ?: 'text';
        $bodyText = $this->extractInboundBodyText($msg, $msgType);
        $customerName = $contactNames[$fromWaId] ?? null;

        $existingConv = WhatsappConversation::where('account_id', $account->id)
            ->where('wa_id', $fromWaId)
            ->first();
        $isFirstInbound = ($existingConv === null || $existingConv->last_inbound_at === null || $existingConv->last_inbound_at->lt(now()->subHours(24)));

        $conversation = $this->api->findOrCreateConversation($account, $fromWaId, $customerName);

        // Link to existing WhatsApp Inquiry or auto-create one so ZERO inbound leads are ever missed!
        $linkedInquiryId = $conversation->whatsapp_inquiry_id;
        $createdNewInquiry = null;
        if (! $linkedInquiryId && SchemaCache::hasTable('whatsapp_inquiries')) {
            $tailDigits = substr($fromWaId, -9);
            $matchedInquiry = WhatsappInquiry::query()
                ->where('phone', 'like', '%'.$tailDigits)
                ->latest('id')
                ->first();

            if ($matchedInquiry) {
                $linkedInquiryId = (int) $matchedInquiry->id;
            } else {
                $refCode = 'WAPI-'.strtoupper(Str::random(5));
                $createdNewInquiry = WhatsappInquiry::create([
                    'ref_code' => $refCode,
                    'name' => $customerName ?: ('WhatsApp +'.$fromWaId),
                    'phone' => '+'.$fromWaId,
                    'tour_name' => 'Direct WhatsApp Cloud Inquiry',
                    'page_url' => ! empty($msg['referral']['source_url']) ? mb_substr((string) $msg['referral']['source_url'], 0, 250) : url('/'),
                    'message_text' => mb_substr($bodyText ?: "[{$msgType} message]", 0, 990),
                    'prospect_source' => ! empty($msg['referral']) ? 'Meta Click-to-WhatsApp Ad' : 'WhatsApp Cloud API Inbound',
                    'traffic_channel' => ! empty($msg['referral']) ? 'Meta Ads' : 'WhatsApp Direct',
                    'status' => 'new',
                    'is_read' => false,
                ]);
                $linkedInquiryId = (int) $createdNewInquiry->id;

                try {
                    app(NotificationManagementService::class)->notifyWhatsappLead($createdNewInquiry);
                } catch (\Throwable $e) {
                    Log::warning('Admin email for inbound WhatsApp Cloud lead failed', ['error' => $e->getMessage()]);
                }
            }
        }

        // Link to guest's latest Booking if phone matches
        $linkedBookingId = $conversation->booking_id;
        if (! $linkedBookingId && SchemaCache::hasTable('bookings')) {
            $tailDigits = substr($fromWaId, -9);
            $matchedBooking = Booking::query()
                ->where('phone', 'like', '%'.$tailDigits)
                ->latest('id')
                ->first();
            if ($matchedBooking) {
                $linkedBookingId = (int) $matchedBooking->id;
            }
        }

        $now = now();
        $convUpdates = [
            'customer_name' => $customerName ?: $conversation->customer_name,
            'whatsapp_inquiry_id' => $linkedInquiryId,
            'booking_id' => $linkedBookingId,
            'status' => $conversation->status === 'resolved' || $conversation->status === 'archived' ? 'open' : $conversation->status,
            'unread_count' => ((int) $conversation->unread_count) + 1,
            'last_message_preview' => mb_substr($bodyText !== '' ? $bodyText : "[{$msgType}]", 0, 240),
            'last_message_direction' => 'inbound',
            'last_message_at' => $now,
            'last_inbound_at' => $now,
            'service_window_expires_at' => $now->copy()->addHours(24),
        ];

        // Capture Meta Click-to-WhatsApp Ad 72-hour Free Entry Point referral metadata!
        if (! empty($msg['referral']) && is_array($msg['referral'])) {
            $convUpdates['free_entry_expires_at'] = $now->copy()->addHours(72);
            $convUpdates['ad_referral_json'] = $msg['referral'];
        }

        // Handle explicit STOP / START opt-out compliance keywords
        $normBody = mb_strtolower(trim($bodyText), 'UTF-8');
        $optAction = null;
        if ($normBody !== '' && in_array($normBody, self::OPT_OUT_KEYWORDS, true)) {
            $convUpdates['opted_out'] = true;
            $convUpdates['opted_out_at'] = $now;
            $optAction = 'opt_out';
        } elseif ($normBody !== '' && in_array($normBody, self::OPT_IN_KEYWORDS, true) && $conversation->opted_out) {
            $convUpdates['opted_out'] = false;
            $convUpdates['opted_out_at'] = null;
            $optAction = 'opt_in';
        }

        $conversation->update($convUpdates);
        $conversation->refresh();

        $mediaId = null;
        $mediaFilename = null;
        foreach (['image', 'document', 'video', 'audio', 'sticker'] as $mKey) {
            if (is_array($msg[$mKey] ?? null)) {
                $mediaId = isset($msg[$mKey]['id']) ? (string) $msg[$mKey]['id'] : null;
                $mediaFilename = isset($msg[$mKey]['filename']) ? (string) $msg[$mKey]['filename'] : null;
                break;
            }
        }

        WhatsappMessage::create([
            'account_id' => $account->id,
            'conversation_id' => $conversation->id,
            'meta_message_id' => $wamid !== '' ? $wamid : null,
            'direction' => 'inbound',
            'message_type' => $msgType,
            'body_text' => $bodyText !== '' ? $bodyText : "[{$msgType}]",
            'media_id' => $mediaId,
            'media_filename' => $mediaFilename,
            'payload_json' => $msg,
            'status' => 'received',
            'related_type' => $linkedInquiryId ? 'whatsapp_inquiry' : null,
            'related_id' => $linkedInquiryId,
        ]);

        $account->increment('total_messages_received');

        if ($account->auto_mark_read && $wamid !== '') {
            $this->api->markMessageAsRead($account, $wamid);
        }

        // Notify admin team via WhatsApp if a brand-new direct inbound lead arrived
        if ($createdNewInquiry !== null) {
            $this->dispatchRulesForEvent('admin_alert_new_lead', $this->buildContextFromInquiry($createdNewInquiry), [
                'customer_phone' => $createdNewInquiry->phone,
                'customer_name' => $createdNewInquiry->name,
                'whatsapp_inquiry_id' => (int) $createdNewInquiry->id,
                'related_type' => 'admin_alert',
                'related_id' => (int) $createdNewInquiry->id,
                'prefer_queue' => true,
            ]);
        }

        // Immediate compliance confirmation for STOP / START
        if ($optAction === 'opt_out') {
            $companyName = $account->company_label ?: ($this->settings->get('site_name', 'Our Team') ?: 'Our Team');
            $this->api->sendTextMessage(
                $account,
                $conversation->customer_phone,
                "You have been unsubscribed from automated messages from {$companyName}. Reply START anytime to opt back in.",
                ['is_automated' => true, 'ignore_opt_out' => true, 'enforce_service_window' => true]
            );

            return ['recorded' => true, 'auto_replied' => true];
        }

        if ($optAction === 'opt_in') {
            $companyName = $account->company_label ?: ($this->settings->get('site_name', 'Our Team') ?: 'Our Team');
            $this->api->sendTextMessage(
                $account,
                $conversation->customer_phone,
                "Welcome back! You have been re-subscribed to updates from {$companyName}. How can we assist you today?",
                ['is_automated' => true, 'enforce_service_window' => true]
            );

            return ['recorded' => true, 'auto_replied' => true];
        }

        // Evaluate configured Auto-Responder rules (only when not opted out)
        $autoReplied = false;
        if (! $conversation->opted_out) {
            $autoReplied = $this->evaluateInboundAutoResponder($account, $conversation, $bodyText, $isFirstInbound);
        }

        return ['recorded' => true, 'auto_replied' => $autoReplied];
    }

    /**
     * Evaluate and execute the highest-priority matching Inbound Auto-Responder rule with cooldown protection.
     */
    protected function evaluateInboundAutoResponder(
        WhatsappBusinessAccount $account,
        WhatsappConversation $conversation,
        string $incomingText,
        bool $isFirstInbound
    ): bool {
        $rules = WhatsappAutomationRule::query()
            ->where('direction', 'inbound')
            ->where('is_active', true)
            ->where(function ($q) use ($account): void {
                $q->whereNull('account_id')->orWhere('account_id', $account->id);
            })
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        if ($rules->isEmpty()) {
            return false;
        }

        $matchedRule = null;

        // 1. Keyword match has highest precedence (explicit customer intent or quick-reply button tap)
        foreach ($rules->where('trigger_event', 'inbound_keyword') as $rule) {
            if ($rule->matchesInboundText($incomingText)) {
                $matchedRule = $rule;
                break;
            }
        }

        // 2. After-hours rule when currently outside the account's configured business hours
        if ($matchedRule === null && ! $account->isWithinBusinessHours()) {
            $matchedRule = $rules->firstWhere('trigger_event', 'inbound_after_hours');
        }

        // 3. First-contact welcome rule
        if ($matchedRule === null && $isFirstInbound) {
            $matchedRule = $rules->firstWhere('trigger_event', 'inbound_welcome');
        }

        // 4. General fallback auto-reply rule
        if ($matchedRule === null) {
            $matchedRule = $rules->firstWhere('trigger_event', 'inbound_fallback');
        }

        if ($matchedRule === null) {
            return false;
        }

        // Cooldown guard prevents auto-reply spam loops when a customer sends 3 rapid messages in a row
        $cooldownMins = (int) $matchedRule->cooldown_minutes;
        if (
            $cooldownMins > 0
            && $conversation->last_auto_reply_at !== null
            && $conversation->last_auto_reply_at->gt(now()->subMinutes($cooldownMins))
            && (
                $matchedRule->trigger_event !== 'inbound_keyword'
                || (int) $conversation->last_auto_reply_rule_id === (int) $matchedRule->id
            )
        ) {
            return false;
        }

        $context = array_merge($this->buildBaseCompanyContext($account), [
            'guest_name' => $conversation->customer_name ?: 'Valued Guest',
            'guest_phone' => $conversation->customer_phone,
            'incoming_message' => $incomingText,
        ]);

        $sent = $this->executeRuleForRecipient($account, $matchedRule, $conversation->customer_phone, $context, [
            'customer_name' => $conversation->customer_name,
            'whatsapp_inquiry_id' => $conversation->whatsapp_inquiry_id,
            'booking_id' => $conversation->booking_id,
            'related_type' => $conversation->whatsapp_inquiry_id ? 'whatsapp_inquiry' : null,
            'related_id' => $conversation->whatsapp_inquiry_id,
            'prefer_queue' => false, // Inbound auto-responder replies immediately in real time!
        ]);

        if ($sent) {
            $conversation->update([
                'last_auto_reply_at' => now(),
                'last_auto_reply_rule_id' => $matchedRule->id,
            ]);
        }

        return $sent;
    }

    /**
     * Dispatch all active outbound rules configured for a CMS lifecycle trigger event.
     *
     * @param  array<string, scalar|null>  $context
     * @param  array<string, mixed>  $options
     */
    protected function dispatchRulesForEvent(string $triggerEvent, array $context, array $options): int
    {
        $rules = WhatsappAutomationRule::query()
            ->with(['account', 'template'])
            ->where('direction', 'outbound')
            ->where('trigger_event', $triggerEvent)
            ->where('is_active', true)
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        $dispatched = 0;

        foreach ($rules as $rule) {
            $account = $rule->account_id
                ? $this->api->resolveAccount((int) $rule->account_id)
                : $this->api->resolveAccount(null);

            if (! $account) {
                continue;
            }

            $enrichedContext = array_merge($this->buildBaseCompanyContext($account), $context);
            $recipients = $this->resolveRuleRecipients($rule, $account, $options);

            foreach ($recipients as $phone) {
                if ($this->executeRuleForRecipient($account, $rule, $phone, $enrichedContext, $options)) {
                    $dispatched++;
                }
            }
        }

        return $dispatched;
    }

    /**
     * Execute (synchronously or via queue) a single automation rule for one recipient phone.
     *
     * @param  array<string, scalar|null>  $context
     * @param  array<string, mixed>  $options
     */
    protected function executeRuleForRecipient(
        WhatsappBusinessAccount $account,
        WhatsappAutomationRule $rule,
        string $recipientPhone,
        array $context,
        array $options
    ): bool {
        $waId = $this->api->normalizeRecipientWaId($recipientPhone);
        if ($waId === null) {
            return false;
        }

        $preferQueue = (bool) ($options['prefer_queue'] ?? true);
        $mode = (string) ($rule->response_mode ?: 'text');

        // For outbound business-initiated rules, if mode is 'template', require an approved or linked template
        $jobPayload = [
            'customer_name' => $options['customer_name'] ?? ($context['guest_name'] ?? null),
            'whatsapp_inquiry_id' => $options['whatsapp_inquiry_id'] ?? null,
            'booking_id' => $options['booking_id'] ?? null,
            'related_type' => $options['related_type'] ?? null,
            'related_id' => $options['related_id'] ?? null,
            'ignore_opt_out' => (bool) ($options['ignore_opt_out'] ?? false),
            'enforce_service_window' => $rule->direction === 'inbound' || $mode !== 'template',
        ];

        if ($mode === 'template') {
            $tpl = $rule->template ?: ($rule->template_id ? WhatsappCloudTemplate::find($rule->template_id) : null);
            if (! $tpl) {
                // If no Meta template is mapped yet, check if recipient happens to have an open 24h window and message_body fallback exists
                $conv = WhatsappConversation::where('account_id', $account->id)->where('wa_id', $waId)->first();
                if ($conv && $conv->hasOpenServiceWindow() && trim((string) $rule->message_body) !== '') {
                    $mode = 'text';
                    $jobPayload['body_text'] = WhatsappAutomationRule::renderPlaceholders((string) $rule->message_body, $context);
                } else {
                    return false;
                }
            } else {
                $bodyParams = $this->resolveTemplateBodyParameters($tpl, $rule, $context);
                $jobPayload['template_id'] = $tpl->id;
                $jobPayload['template_name'] = $tpl->name;
                $jobPayload['template_language'] = $tpl->language;
                $jobPayload['body_parameters'] = $bodyParams;
                $jobPayload['body_preview'] = $tpl->renderPreview(
                    array_combine(range(1, max(1, count($bodyParams))), $bodyParams ?: ['']) ?: []
                );
                $jobPayload['attach_booking_voucher_pdf'] = (bool) $rule->attach_booking_voucher_pdf && $tpl->header_format === 'DOCUMENT';
            }
        }

        if ($mode === 'interactive_buttons') {
            $jobPayload['body_text'] = WhatsappAutomationRule::renderPlaceholders((string) ($rule->message_body ?? ''), $context);
            $jobPayload['buttons'] = is_array($rule->quick_reply_buttons_json) ? $rule->quick_reply_buttons_json : [];
            if (trim((string) $jobPayload['body_text']) === '') {
                return false;
            }
        } elseif ($mode === 'text') {
            $jobPayload['body_text'] = WhatsappAutomationRule::renderPlaceholders((string) ($rule->message_body ?? ''), $context);
            if (trim((string) $jobPayload['body_text']) === '') {
                return false;
            }
        }

        if ($preferQueue) {
            SendWhatsappCloudMessageJob::dispatch($account->id, '+'.$waId, $mode, $jobPayload, $rule->id);

            return true;
        }

        $job = new SendWhatsappCloudMessageJob($account->id, '+'.$waId, $mode, $jobPayload, $rule->id);

        return $job->execute($this->api);
    }

    /**
     * Resolve positional Meta template `{{1}}`, `{{2}}`, ... values using the rule's configured variable map.
     *
     * @param  array<string, scalar|null>  $context
     * @return list<string>
     */
    protected function resolveTemplateBodyParameters(
        WhatsappCloudTemplate $template,
        WhatsappAutomationRule $rule,
        array $context
    ): array {
        $indices = $template->bodyVariableIndices();
        if ($indices === []) {
            return [];
        }

        $varMap = is_array($rule->template_variable_map_json) ? $rule->template_variable_map_json : [];
        $params = [];

        foreach ($indices as $idx) {
            $expr = (string) ($varMap[(string) $idx] ?? $varMap[$idx] ?? '');
            $rendered = $expr !== ''
                ? WhatsappAutomationRule::renderPlaceholders($expr, $context)
                : '';
            $params[] = $rendered !== '' ? $rendered : '-';
        }

        return $params;
    }

    /**
     * @param  array<string, mixed>  $options
     * @return list<string>
     */
    protected function resolveRuleRecipients(
        WhatsappAutomationRule $rule,
        WhatsappBusinessAccount $account,
        array $options
    ): array {
        return match ($rule->recipient_scope) {
            'driver' => ! empty($options['driver_phone']) ? [(string) $options['driver_phone']] : [],
            'admin_team' => array_values(array_unique(array_merge(
                $account->parsedAdminAlertPhones(),
                $rule->parsedCustomRecipientPhones()
            ))),
            'custom_phones' => $rule->parsedCustomRecipientPhones(),
            default => ! empty($options['customer_phone']) ? [(string) $options['customer_phone']] : [],
        };
    }

    /**
     * Apply Meta webhook delivery status receipt (`sent`, `delivered`, `read`, `failed`) monotonically.
     *
     * @param  array<string, mixed>  $st
     */
    protected function applyDeliveryStatus(array $st): bool
    {
        $wamid = trim((string) ($st['id'] ?? ''));
        $status = strtolower(trim((string) ($st['status'] ?? '')));
        if ($wamid === '' || ! in_array($status, ['sent', 'delivered', 'read', 'failed'], true)) {
            return false;
        }

        $message = WhatsappMessage::where('meta_message_id', $wamid)->first();
        if (! $message) {
            return false;
        }

        $rank = ['queued' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 4];
        $currentRank = $rank[$message->status] ?? 0;
        $newRank = $rank[$status] ?? 0;

        $updates = [];
        if ($newRank >= $currentRank) {
            $updates['status'] = $status;
        }

        if ($status === 'sent' && $message->sent_at === null) {
            $updates['sent_at'] = now();
        } elseif ($status === 'delivered' && $message->delivered_at === null) {
            $updates['delivered_at'] = now();
        } elseif ($status === 'read' && $message->read_at === null) {
            $updates['read_at'] = now();
            if ($message->delivered_at === null) {
                $updates['delivered_at'] = now();
            }
        } elseif ($status === 'failed') {
            $updates['failed_at'] = now();
            $err = is_array($st['errors'] ?? null) && ! empty($st['errors'][0]) ? $st['errors'][0] : [];
            if (! empty($err['code'])) {
                $updates['error_code'] = mb_substr((string) $err['code'], 0, 32);
            }
            $errDesc = trim((string) ($err['error_data']['details'] ?? $err['message'] ?? $err['title'] ?? ''));
            if ($errDesc !== '') {
                $updates['error_message'] = mb_substr($errDesc, 0, 490);
            }
        }

        if ($updates !== []) {
            $message->update($updates);
        }

        return true;
    }

    /**
     * Extract human-readable text across all Meta inbound message types (text, interactive button/list reply, media caption, location).
     *
     * @param  array<string, mixed>  $msg
     */
    protected function extractInboundBodyText(array $msg, string $msgType): string
    {
        if ($msgType === 'text') {
            return trim((string) ($msg['text']['body'] ?? ''));
        }
        if ($msgType === 'button') {
            return trim((string) ($msg['button']['text'] ?? $msg['button']['payload'] ?? ''));
        }
        if ($msgType === 'interactive') {
            $iType = (string) ($msg['interactive']['type'] ?? '');
            if ($iType === 'button_reply') {
                return trim((string) ($msg['interactive']['button_reply']['title'] ?? $msg['interactive']['button_reply']['id'] ?? ''));
            }
            if ($iType === 'list_reply') {
                return trim((string) ($msg['interactive']['list_reply']['title'] ?? $msg['interactive']['list_reply']['id'] ?? ''));
            }
        }
        foreach (['image', 'document', 'video'] as $mediaKey) {
            if ($msgType === $mediaKey) {
                $caption = trim((string) ($msg[$mediaKey]['caption'] ?? ''));
                $fname = trim((string) ($msg[$mediaKey]['filename'] ?? ''));

                return $caption !== '' ? $caption : ($fname !== '' ? "[{$mediaKey}: {$fname}]" : "[{$mediaKey}]");
            }
        }
        if ($msgType === 'location' && is_array($msg['location'] ?? null)) {
            $lat = $msg['location']['latitude'] ?? '';
            $lng = $msg['location']['longitude'] ?? '';
            $name = trim((string) ($msg['location']['name'] ?? $msg['location']['address'] ?? ''));

            return trim("Location: {$name} ({$lat}, {$lng})");
        }

        return '';
    }

    /**
     * @return array<string, string>
     */
    protected function buildBaseCompanyContext(?WhatsappBusinessAccount $account = null): array
    {
        $companyName = ($account && trim((string) $account->company_label) !== '')
            ? trim((string) $account->company_label)
            : (trim((string) $this->settings->get('site_name', config('app.name', 'Our Company'))) ?: 'Our Company');

        return [
            'company_name' => $companyName,
            'company_phone' => trim((string) $this->settings->get('site_phone', '')),
            'company_website' => rtrim((string) config('app.url', url('/')), '/'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function buildContextFromInquiry(WhatsappInquiry $inquiry): array
    {
        return array_merge($this->buildBaseCompanyContext(), [
            'guest_name' => trim((string) ($inquiry->name ?: 'Valued Guest')),
            'guest_phone' => trim((string) ($inquiry->phone ?: '')),
            'guest_email' => trim((string) ($inquiry->email ?: '')),
            'tour_name' => trim((string) ($inquiry->tour_name ?: 'Tour Inquiry')),
            'reference' => trim((string) ($inquiry->ref_code ?: 'WA-'.$inquiry->id)),
            'incoming_message' => trim((string) ($inquiry->message_text ?: '')),
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function buildContextFromBooking(Booking $booking): array
    {
        $booking->loadMissing(['tour', 'driver.defaultVehicle', 'vehicle']);
        $manageToken = $booking->generateSelfServiceToken('manage');
        $waiverToken = $booking->generateSelfServiceToken('waiver');

        $manageUrl = Route::has('booking.manage.show')
            ? route('booking.manage.show', ['reference' => $booking->reference, 'token' => $manageToken])
            : url('/manage-booking/'.rawurlencode((string) $booking->reference).'/'.$manageToken);

        $waiverUrl = Route::has('booking.waiver.show')
            ? route('booking.waiver.show', ['reference' => $booking->reference, 'token' => $waiverToken])
            : url('/booking/'.rawurlencode((string) $booking->reference).'/waiver/'.$waiverToken);

        $reviewUrl = url('/review/'.rawurlencode((string) $booking->reference));
        $voucherUrl = Route::has('booking.voucher')
            ? route('booking.voucher', ['reference' => $booking->reference])
            : url('/booking/voucher/'.rawurlencode((string) $booking->reference));

        return array_merge($this->buildBaseCompanyContext(), [
            'guest_name' => trim((string) ($booking->name ?: 'Valued Guest')),
            'guest_phone' => trim((string) ($booking->phone ?: '')),
            'guest_email' => trim((string) ($booking->email ?: '')),
            'reference' => trim((string) ($booking->reference ?: 'BK-'.$booking->id)),
            'tour_name' => trim((string) ($booking->tour_name ?: $booking->tour?->name ?: 'Tour Booking')),
            'tour_date' => $booking->tour_date ? $booking->tour_date->format('D, M j, Y') : 'Confirmed Date',
            'pickup_time' => trim((string) ($booking->pickup_time ?: 'Scheduled Pickup Window')),
            'pickup_location' => trim((string) ($booking->pickup_location ?: 'Hotel / Residence')),
            'guests_count' => (string) max(1, (int) $booking->adults + (int) $booking->children),
            'total_aed' => number_format((float) ($booking->total ?? 0), 2),
            'balance_due_aed' => number_format((float) ($booking->balance_due ?? 0), 2),
            'driver_name' => trim((string) ($booking->driver?->name ?: $booking->assigned_driver_name ?: 'Assigned Captain')),
            'driver_phone' => trim((string) ($booking->driver?->phone ?: '')),
            'vehicle_plate' => trim((string) ($booking->vehicle?->short_plate ?: $booking->driver?->defaultVehicle?->short_plate ?: $booking->assigned_vehicle_plate ?: '')),
            'manage_url' => $manageUrl,
            'waiver_url' => $waiverUrl,
            'review_url' => $reviewUrl,
            'voucher_url' => $voucherUrl,
            'payment_url' => trim((string) ($booking->ziina_redirect_url ?: $manageUrl)),
        ]);
    }

    protected function tablesReady(): bool
    {
        return SchemaCache::hasTable('whatsapp_business_accounts')
            && SchemaCache::hasTable('whatsapp_automation_rules')
            && SchemaCache::hasTable('whatsapp_conversations')
            && SchemaCache::hasTable('whatsapp_messages');
    }
}
