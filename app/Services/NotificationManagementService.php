<?php

namespace App\Services;

use App\Mail\BookingAdminNotification;
use App\Mail\BookingNotification;
use App\Mail\ContactAcknowledgement;
use App\Mail\ContactNotification;
use App\Mail\ReviewAdminNotification;
use App\Mail\WhatsappLeadNotification;
use App\Models\Booking;
use App\Models\Contact;
use App\Models\Review;
use App\Models\Tour;
use App\Models\WhatsappInquiry;
use App\Services\Mail\SmtpDiagnosticService;
use App\Services\Security\ContactSpamGuardService;
use App\Services\Security\SafeUrlValidator;
use App\Services\SyntheticTesting\SyntheticVisitorSession;
use App\Services\WhatsApp\WhatsappAutomationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class NotificationManagementService
{
    protected SettingsService $settings;

    protected EmailMarketingService $emailMarketing;

    public function __construct(SettingsService $settings, EmailMarketingService $emailMarketing)
    {
        $this->settings = $settings;
        $this->emailMarketing = $emailMarketing;
    }

    /**
     * Apply runtime SMTP configurations from CMS settings.
     */
    protected function prepareMailEnvironment(): void
    {
        if (SyntheticVisitorSession::shouldSuppressExternalSideEffects()) {
            return;
        }

        if (! app()->environment('testing')) {
            try {
                $this->emailMarketing->applySmtpConfig();
            } catch (\Throwable $e) {
                Log::warning('Failed applying dynamic SMTP settings: '.$e->getMessage());
            }
        }
    }

    /**
     * Resolve sender identity from notification settings with site fallback.
     */
    public function getSenderIdentity(): array
    {
        $name = $this->settings->get('notification_from_name')
            ?: ($this->settings->get('smtp_from_name')
            ?: ($this->settings->get('site_name', 'Dunes Discovery Tourism')));

        $email = $this->settings->get('notification_from_email')
            ?: ($this->settings->get('smtp_from_address')
            ?: $this->settings->getFromEmail());

        $replyTo = $this->settings->get('notification_reply_to')
            ?: ($this->settings->get('smtp_reply_to') ?: $email);

        return [
            'name' => $name,
            'email' => $email,
            'reply_to' => $replyTo,
        ];
    }

    /**
     * Parse multiple recipient emails for a given alert event.
     */
    public function resolveEventRecipients(string $settingKey, ?string $legacyFallback = null): array
    {
        $dedicated = $this->settings->get($settingKey, '');
        if (! empty($dedicated)) {
            $parsed = array_filter(array_map('trim', explode(',', $dedicated)));
            if (! empty($parsed)) {
                return array_values(array_unique($parsed));
            }
        }

        if ($legacyFallback && ! empty($legacyFallback)) {
            return [$legacyFallback];
        }

        return [$this->settings->getAdminEmail()];
    }

    /**
     * Generate official A4 PDF Ticket Voucher directly in-memory and cache on disk.
     */
    public function generateVoucherPdfBinary(Booking $booking): ?string
    {
        try {
            if (! $booking->relationLoaded('addons') || ! $booking->relationLoaded('tier') || ! $booking->relationLoaded('tour')) {
                $booking->loadMissing(['addons', 'tier', 'tour']);
            }

            // Ensure font and voucher cache directories exist with full permissions
            $fontsDir = storage_path('fonts');
            if (! is_dir($fontsDir)) {
                @mkdir($fontsDir, 0775, true);
            }

            $vouchersDir = storage_path('app/vouchers');
            if (! is_dir($vouchersDir)) {
                @mkdir($vouchersDir, 0775, true);
            }

            $verificationUrl = route('booking.voucher', ['reference' => $booking->reference]);
            $qrSvg = null;
            $qrCodeUrl = null;

            try {
                $qrSvg = app(QrCodeService::class)->generateSvg($verificationUrl, 140, 1);
                $qrCodeUrl = 'data:image/svg+xml;base64,'.base64_encode($qrSvg);
            } catch (\Throwable $qrEx) {
                Log::warning("QR generation skipped for in-memory voucher PDF #{$booking->reference}: ".$qrEx->getMessage());
            }

            $pdf = Pdf::loadView('booking.ticket-pdf', compact('booking', 'qrCodeUrl', 'qrSvg'))
                ->setPaper('a4', 'portrait')
                ->setOptions([
                    'font_dir' => $fontsDir,
                    'font_cache' => $fontsDir,
                    'temp_dir' => sys_get_temp_dir(),
                    'chroot' => base_path(),
                    'isRemoteEnabled' => false,
                    'isHtml5ParserEnabled' => true,
                    'dpi' => 120,
                    'defaultFont' => 'sans-serif',
                ], true);

            $output = $pdf->output();

            if (empty($output) || strlen($output) < 500) {
                throw new \RuntimeException("DomPDF produced empty or corrupted binary for #{$booking->reference}");
            }

            // Never pollute disk cache with synthetic demo/test booking vouchers
            $isSyntheticDemo = ((int) ($booking->id ?? 0) === 0)
                || str_starts_with((string) $booking->reference, 'DT-TEST-')
                || str_starts_with((string) $booking->reference, 'DT-ADMIN-')
                || str_starts_with((string) $booking->reference, 'DT-VERIFY-');

            if (! $isSyntheticDemo) {
                @file_put_contents($vouchersDir.'/'.$booking->reference.'.pdf', $output);
            }

            return $output;
        } catch (\Throwable $e) {
            Log::error("In-memory Voucher PDF generation failed for booking #{$booking->reference}: ".$e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            return null;
        }
    }

    /**
     * 1. Dispatch Successful Booking Confirmation Notifications (Customer & Admin with PDF Attachment).
     */
    public function notifyBookingConfirmed(Booking $booking, string $type = 'booking_confirmed'): array
    {
        $this->prepareMailEnvironment();
        $sender = $this->getSenderIdentity();
        $diagnostics = app(SmtpDiagnosticService::class);
        $suppressDiagnostics = SyntheticVisitorSession::shouldSuppressExternalSideEffects();
        $result = [
            'customer_sent' => false,
            'admin_sent' => false,
            'pdf_attached' => false,
        ];

        // 1. In-memory PDF Voucher Generation
        $pdfBinary = null;
        $pdfFileName = 'Dunes-Discovery-Ticket-Voucher-'.$booking->reference.'.pdf';

        $customerPdfEnabled = $this->settings->get('notification_booking_customer_attach_pdf', '1') === '1';
        $adminPdfEnabled = $this->settings->get('notification_booking_admin_attach_pdf', '1') === '1';

        if (($customerPdfEnabled || $adminPdfEnabled) && $type !== 'booking_cancelled') {
            $pdfBinary = $this->generateVoucherPdfBinary($booking);
            if ($pdfBinary) {
                $result['pdf_attached'] = true;
            }
        }

        // 2. Dispatch Customer Confirmation Email
        $customerEnabled = $this->settings->get('notification_booking_customer_enabled', '1') === '1';
        if ($customerEnabled && ! empty($booking->email) && ! str_ends_with($booking->email, '@guest.local')) {
            try {
                $customerMail = (new BookingNotification($type, $booking))
                    ->from($sender['email'], $sender['name'])
                    ->replyTo($sender['reply_to'], $sender['name']);

                if ($customerPdfEnabled && $pdfBinary) {
                    $customerMail->withPdfAttachment($pdfBinary, $pdfFileName);
                }

                Mail::to($booking->email)->send($customerMail);
                if (! $suppressDiagnostics) {
                    $diagnostics->recordSuccess('booking_customer_confirmation');
                }
                $result['customer_sent'] = true;
            } catch (\Throwable $e) {
                Log::error("Failed sending customer booking email for {$booking->reference}: ".$e->getMessage());
                if (! $suppressDiagnostics) {
                    $diagnostics->recordFailure('booking_customer_confirmation', $e, $booking->email);
                }
            }
        }

        // 3. Dispatch Admin Booking Alert
        $adminEnabled = $this->settings->get('notification_booking_admin_enabled', '1') === '1';
        if ($adminEnabled) {
            try {
                $recipients = $this->resolveEventRecipients('notification_booking_recipients');
                $primaryRecipient = array_shift($recipients) ?: $this->settings->getAdminEmail();

                $adminMail = (new BookingAdminNotification($booking))
                    ->from($sender['email'], $sender['name'])
                    ->replyTo($booking->email ?: $sender['reply_to'], $booking->name ?: 'Guest');

                if ($adminPdfEnabled && $pdfBinary) {
                    $adminMail->withPdfAttachment($pdfBinary, $pdfFileName);
                }

                $ccList = array_merge($recipients, $this->settings->getCcEmails());
                if (! empty($ccList)) {
                    $adminMail->cc(array_values(array_unique($ccList)));
                }

                $bccList = $this->settings->getBccEmails();
                if (! empty($bccList)) {
                    $adminMail->bcc(array_values(array_unique($bccList)));
                }

                Mail::to($primaryRecipient)->send($adminMail);
                if (! $suppressDiagnostics) {
                    $diagnostics->recordSuccess('booking_admin_alert');
                }
                $result['admin_sent'] = true;
            } catch (\Throwable $e) {
                Log::error("Failed sending admin booking alert for {$booking->reference}: ".$e->getMessage());
                if (! $suppressDiagnostics) {
                    $diagnostics->recordFailure('booking_admin_alert', $e, $primaryRecipient ?? null);
                }
            }
        }

        // 4. Outgoing Webhook Trigger
        $this->dispatchWebhook('booking.created', [
            'reference' => $booking->reference,
            'tour_name' => $booking->tour_name,
            'guest_name' => $booking->name,
            'guest_phone' => $booking->phone,
            'guest_email' => $booking->email,
            'total' => (float) $booking->total,
            'status' => $booking->status,
            'payment_status' => $booking->payment_status,
            'traffic_channel' => $booking->traffic_channel ?: 'Direct',
            'created_at' => now()->toIso8601String(),
        ]);

        // 5. Meta WhatsApp Business Cloud API Confirmation + PDF Ticket Voucher & Staff Alert (if active)
        if ($type !== 'booking_cancelled') {
            try {
                app(WhatsappAutomationService::class)->triggerForBookingConfirmed($booking);
            } catch (\Throwable $e) {
                Log::warning("WhatsApp Cloud API booking confirmation skipped for #{$booking->reference}: ".$e->getMessage());
            }
        }

        return $result;
    }

    /**
     * 2. Dispatch WhatsApp Lead Notification to Admin Team.
     */
    public function notifyWhatsappLead(WhatsappInquiry $inquiry): bool
    {
        $enabled = $this->settings->get('notification_whatsapp_admin_enabled', '1') === '1';
        if (! $enabled) {
            return false;
        }

        $this->prepareMailEnvironment();
        $sender = $this->getSenderIdentity();
        $diagnostics = app(SmtpDiagnosticService::class);
        $suppressDiagnostics = SyntheticVisitorSession::shouldSuppressExternalSideEffects();

        try {
            $recipients = $this->resolveEventRecipients('notification_whatsapp_recipients', $this->settings->get('site_email'));
            $primaryRecipient = array_shift($recipients) ?: $this->settings->getAdminEmail();

            $location = implode(', ', array_filter([$inquiry->city, $inquiry->country])) ?: 'Unknown Location';

            $mail = (new WhatsappLeadNotification(
                name: $inquiry->name ?: 'Prospective Guest',
                phone: $inquiry->phone ?: 'N/A',
                tourName: $inquiry->tour_name ?: 'General Inquiry',
                pageUrl: $inquiry->page_url ?: url('/'),
                messageText: $inquiry->message_text ?: 'Customer initiated WhatsApp conversation.',
                trafficChannel: $inquiry->traffic_channel ?: 'Direct',
                location: $location,
                deviceType: $inquiry->device_type ?: 'Mobile',
                refCode: $inquiry->ref_code ?? ('WA-'.$inquiry->id),
                inquiryId: (int) $inquiry->id
            ))
                ->from($sender['email'], $sender['name'])
                ->replyTo($sender['reply_to'], $sender['name']);

            $ccList = array_merge($recipients, $this->settings->getCcEmails());
            if (! empty($ccList)) {
                $mail->cc(array_values(array_unique($ccList)));
            }

            $bccList = $this->settings->getBccEmails();
            if (! empty($bccList)) {
                $mail->bcc(array_values(array_unique($bccList)));
            }

            Mail::to($primaryRecipient)->send($mail);
            if (! $suppressDiagnostics) {
                $diagnostics->recordSuccess('whatsapp_admin_alert');
            }

            // Outgoing Webhook Trigger
            $this->dispatchWebhook('whatsapp.lead', [
                'id' => $inquiry->id,
                'name' => $inquiry->name,
                'phone' => $inquiry->phone,
                'tour_name' => $inquiry->tour_name,
                'traffic_channel' => $inquiry->traffic_channel,
                'location' => $location,
                'message' => $inquiry->message_text,
                'created_at' => now()->toIso8601String(),
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::error("Failed to send WhatsApp lead email for lead #{$inquiry->id}: ".$e->getMessage());
            if (! $suppressDiagnostics) {
                $diagnostics->recordFailure('whatsapp_admin_alert', $e, $primaryRecipient ?? null);
            }

            return false;
        }
    }

    /**
     * 3. Dispatch Contact Form Inquiry Notifications (Admin Alert & Customer Acknowledgement).
     *    Hardened against SMTP backscatter reflection: never emails spam/quarantined rows,
     *    sanitizes greeting name, and defaults customer auto-ack to verified emails only.
     */
    public function notifyContactInquiry(Contact $contact): array
    {
        $result = [
            'admin_sent' => false,
            'customer_sent' => false,
        ];

        // Absolute safeguard: never transmit any email or webhook for flagged/quarantined spam
        if ((bool) $contact->is_spam || $contact->status === 'spam' || (int) ($contact->spam_score ?? 0) >= 35) {
            return $result;
        }

        $this->prepareMailEnvironment();
        $sender = $this->getSenderIdentity();
        $diagnostics = app(SmtpDiagnosticService::class);
        $suppressDiagnostics = SyntheticVisitorSession::shouldSuppressExternalSideEffects();

        // 1. Admin Alert
        $adminEnabled = $this->settings->get('notification_contact_admin_enabled', '1') === '1';
        if ($adminEnabled) {
            try {
                $recipients = $this->resolveEventRecipients('notification_contact_recipients');
                $primaryRecipient = array_shift($recipients) ?: $this->settings->getAdminEmail();

                $adminMail = (new ContactNotification(
                    $contact->name,
                    $contact->email,
                    $contact->phone,
                    $contact->subject ?: 'Contact Inquiry',
                    $contact->message
                ))
                    ->from($sender['email'], $sender['name'])
                    ->replyTo($contact->email, ContactSpamGuardService::sanitizeGreetingName($contact->name));

                $ccList = array_merge($recipients, $this->settings->getCcEmails());
                if (! empty($ccList)) {
                    $adminMail->cc(array_values(array_unique($ccList)));
                }

                $bccList = $this->settings->getBccEmails();
                if (! empty($bccList)) {
                    $adminMail->bcc(array_values(array_unique($bccList)));
                }

                Mail::to($primaryRecipient)->send($adminMail);
                if (! $suppressDiagnostics) {
                    $diagnostics->recordSuccess('contact_admin_notification');
                }
                $result['admin_sent'] = true;
            } catch (\Throwable $e) {
                Log::error("Failed sending admin contact notification for inquiry #{$contact->id}: ".$e->getMessage());
                if (! $suppressDiagnostics) {
                    $diagnostics->recordFailure('contact_admin_notification', $e, $primaryRecipient ?? null);
                }
            }
        }

        // 2. Customer Auto-Acknowledgement (Zero-Reflection + Verified-Only Default Policy)
        $customerEnabled = $this->settings->get('notification_contact_customer_enabled', '1') === '1';
        $ackMode = (string) $this->settings->get('notification_contact_customer_mode', 'verified_only');
        $eligibleForCustomerAck = $customerEnabled
            && $ackMode !== 'disabled'
            && ! empty($contact->email)
            && filter_var($contact->email, FILTER_VALIDATE_EMAIL)
            && ($ackMode === 'clean_all' || (bool) $contact->is_verified === true);

        if ($eligibleForCustomerAck) {
            try {
                $safeName = ContactSpamGuardService::sanitizeGreetingName($contact->name);
                $ackMail = (new ContactAcknowledgement($safeName))
                    ->from($sender['email'], $sender['name'])
                    ->replyTo($sender['reply_to'], $sender['name']);

                Mail::to($contact->email)->send($ackMail);
                if (! $suppressDiagnostics) {
                    $diagnostics->recordSuccess('contact_customer_ack');
                }
                $result['customer_sent'] = true;
            } catch (\Throwable $e) {
                Log::error("Failed sending customer contact acknowledgement to {$contact->email}: ".$e->getMessage());
                if (! $suppressDiagnostics) {
                    $diagnostics->recordFailure('contact_customer_ack', $e, $contact->email);
                }
            }
        }

        // 3. Outgoing Webhook Trigger
        $this->dispatchWebhook('contact.submitted', [
            'id' => $contact->id,
            'name' => $contact->name,
            'email' => $contact->email,
            'phone' => $contact->phone,
            'subject' => $contact->subject,
            'message' => $contact->message,
            'traffic_channel' => $contact->traffic_channel ?: 'Direct',
            'created_at' => now()->toIso8601String(),
        ]);

        return $result;
    }

    /**
     * 4. Dispatch Customer Review & Guest Feedback Alerts to Admin Quality Control Team.
     */
    public function notifyCustomerReview(Review $review, ?Booking $booking = null, string $type = 'review'): bool
    {
        $enabled = $this->settings->get('notification_review_admin_enabled', '1') === '1';
        if (! $enabled) {
            return false;
        }

        $this->prepareMailEnvironment();
        $sender = $this->getSenderIdentity();

        try {
            $recipients = $this->resolveEventRecipients('notification_review_recipients');
            $primaryRecipient = array_shift($recipients) ?: $this->settings->getAdminEmail();

            $mail = (new ReviewAdminNotification($review, $booking, $type))
                ->from($sender['email'], $sender['name'])
                ->replyTo($booking?->email ?: $sender['reply_to'], $review->reviewer_name);

            $ccList = array_merge($recipients, $this->settings->getCcEmails());
            if (! empty($ccList)) {
                $mail->cc(array_values(array_unique($ccList)));
            }

            $bccList = $this->settings->getBccEmails();
            if (! empty($bccList)) {
                $mail->bcc(array_values(array_unique($bccList)));
            }

            Mail::to($primaryRecipient)->send($mail);

            // Outgoing Webhook Trigger
            $this->dispatchWebhook('review.submitted', [
                'id' => $review->id,
                'reviewer_name' => $review->reviewer_name,
                'rating' => $review->rating,
                'title' => $review->review_title,
                'text' => $review->review_text,
                'status' => $review->status,
                'booking_reference' => $booking?->reference,
                'created_at' => now()->toIso8601String(),
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::error("Failed to send review alert for review #{$review->id}: ".$e->getMessage());

            return false;
        }
    }

    /**
     * 5. Dispatch External Webhook notification (Slack, Discord, Zapier, Make, CRM).
     */
    public function dispatchWebhook(string $event, array $payload): void
    {
        if (SyntheticVisitorSession::shouldSuppressExternalSideEffects()) {
            return;
        }

        $enabled = $this->settings->get('notification_webhook_enabled', '0') === '1';
        $url = trim((string) $this->settings->get('notification_webhook_url', ''));

        if (! $enabled || empty($url)) {
            return;
        }

        try {
            $secret = trim((string) $this->settings->get('notification_webhook_secret', ''));
            $body = [
                'event' => $event,
                'site' => 'Dunes Discovery Tourism LLC',
                'license' => '1430583',
                'timestamp' => now()->toIso8601String(),
                'data' => $payload,
            ];
            $jsonBody = json_encode($body);

            $headers = [
                'Content-Type' => 'application/json',
                'User-Agent' => 'DunesDiscoveryTourism-Webhook/1.0',
            ];

            if (! empty($secret)) {
                $headers['X-Dunes-Signature'] = hash_hmac('sha256', $jsonBody, $secret);
            }

            SafeUrlValidator::assertSafeUrl($url);

            SafeUrlValidator::httpClient(5, 3)
                ->withHeaders($headers)
                ->withBody((string) $jsonBody, 'application/json')
                ->post($url);
        } catch (\Throwable $e) {
            Log::warning("Failed to dispatch outgoing notification webhook ({$event}): ".$e->getMessage());
        }
    }

    /**
     * 6. Live Test Notification Dispatcher for Admin Verification.
     * Enforces direct, synchronous live SMTP transmission with zero queueing or fake log fallback.
     */
    public function sendTestNotification(string $event, string $recipientEmail): array
    {
        $this->prepareMailEnvironment();
        $sender = $this->getSenderIdentity();

        // Target real delivery transport directly (honoring configured SMTP failover chain, never falling back to log)
        $targetMailer = config('mail.default', 'smtp');
        if (empty($targetMailer) || $targetMailer === 'log') {
            $targetMailer = 'smtp';
        }

        try {
            switch ($event) {
                case 'booking_customer':
                    $firstTour = Tour::where('status', 'active')->first() ?: Tour::first();
                    $tier = $firstTour?->tiers()->first();
                    $ref = 'DT-TEST-'.strtoupper(substr(uniqid(), -5));

                    $testBooking = new Booking([
                        'id' => 0,
                        'reference' => $ref,
                        'tour_id' => $firstTour?->id,
                        'tier_id' => $tier?->id,
                        'tour_name' => $firstTour?->name ?? 'Premium Evening Desert Safari Dubai (VIP Test)',
                        'tier_name' => $tier?->name ?? 'Private 4x4 Land Cruiser',
                        'tour_date' => now()->addDays(2)->format('Y-m-d'),
                        'pickup_time' => '3:00 PM - 3:30 PM',
                        'pickup_location' => 'Burj Al Arab Hotel Lobby, Dubai',
                        'name' => 'Honorable VIP Traveler',
                        'email' => $recipientEmail,
                        'phone' => '+971 50 123 4567',
                        'adults' => 2,
                        'children' => 1,
                        'infants' => 0,
                        'subtotal' => 750.00,
                        'total' => 750.00,
                        'payment_status' => 'paid',
                        'payment_method' => 'card',
                        'status' => 'confirmed',
                        'special_requests' => 'Vegetarian dinner requested. VIP seating near stage.',
                    ]);
                    $testBooking->setRelation('addons', collect());
                    if ($firstTour) {
                        $testBooking->setRelation('tour', $firstTour);
                    }
                    if ($tier) {
                        $testBooking->setRelation('tier', $tier);
                    }

                    $pdfBinary = $this->generateVoucherPdfBinary($testBooking);
                    if (empty($pdfBinary)) {
                        return [
                            'success' => false,
                            'message' => 'Voucher PDF generation failed on server. Please verify PHP DomPDF extension and storage/fonts permissions.',
                            'pdf_attached' => false,
                        ];
                    }

                    $pdfFileName = 'Dunes-Discovery-Ticket-Voucher-'.$testBooking->reference.'.pdf';
                    $mail = (new BookingNotification('booking_confirmed', $testBooking))
                        ->from($sender['email'], $sender['name'])
                        ->replyTo($sender['reply_to'], $sender['name'])
                        ->withPdfAttachment($pdfBinary, $pdfFileName);

                    Mail::mailer($targetMailer)->to($recipientEmail)->send($mail);

                    return [
                        'success' => true,
                        'message' => "Live test customer confirmation email with PDF voucher successfully delivered via SMTP ({$targetMailer}) to {$recipientEmail}!",
                        'pdf_attached' => true,
                    ];

                case 'booking_admin':
                    $firstTour = Tour::where('status', 'active')->first() ?: Tour::first();
                    $tier = $firstTour?->tiers()->first();
                    $ref = 'DT-ADMIN-'.strtoupper(substr(uniqid(), -5));

                    $testBooking = new Booking([
                        'id' => 0,
                        'reference' => $ref,
                        'tour_id' => $firstTour?->id,
                        'tier_id' => $tier?->id,
                        'tour_name' => $firstTour?->name ?? 'Overnight Desert Safari & Bedouin Camp (Test)',
                        'tier_name' => $tier?->name ?? 'Private Luxury Chalet Tent',
                        'tour_date' => now()->addDays(3)->format('Y-m-d'),
                        'pickup_time' => '2:30 PM - 3:00 PM',
                        'pickup_location' => 'Atlantis The Royal, Palm Jumeirah',
                        'name' => 'Alexander Wright',
                        'email' => 'alexander.wright@uk-travel.co.uk',
                        'phone' => '+44 7911 123456',
                        'adults' => 4,
                        'children' => 0,
                        'infants' => 0,
                        'subtotal' => 1800.00,
                        'total' => 1800.00,
                        'payment_status' => 'paid',
                        'payment_method' => 'card',
                        'status' => 'confirmed',
                        'special_requests' => 'Corporate VIP Guest - Premium Falconry Experience',
                    ]);
                    $testBooking->setRelation('addons', collect());
                    if ($firstTour) {
                        $testBooking->setRelation('tour', $firstTour);
                    }
                    if ($tier) {
                        $testBooking->setRelation('tier', $tier);
                    }

                    $pdfBinary = $this->generateVoucherPdfBinary($testBooking);
                    if (empty($pdfBinary)) {
                        return [
                            'success' => false,
                            'message' => 'Voucher PDF generation failed on server. Please verify PHP DomPDF extension and storage/fonts permissions.',
                            'pdf_attached' => false,
                        ];
                    }

                    $pdfFileName = 'Dunes-Discovery-Ticket-Voucher-'.$testBooking->reference.'.pdf';
                    $mail = (new BookingAdminNotification($testBooking))
                        ->from($sender['email'], $sender['name'])
                        ->replyTo($sender['reply_to'], $sender['name'])
                        ->withPdfAttachment($pdfBinary, $pdfFileName);

                    Mail::mailer($targetMailer)->to($recipientEmail)->send($mail);

                    return [
                        'success' => true,
                        'message' => "Live test admin booking alert email with PDF voucher successfully delivered via SMTP ({$targetMailer}) to {$recipientEmail}!",
                        'pdf_attached' => true,
                    ];

                case 'whatsapp_lead':
                    $mail = (new WhatsappLeadNotification(
                        name: 'Elena Rostova (Test Lead)',
                        phone: '+7 916 123 4567',
                        tourName: 'Red Dunes Dune Buggy & VIP Safari',
                        pageUrl: url('/safari-dubai'),
                        messageText: 'Hello Dunes Discovery, checking availability for 4 passengers tomorrow.',
                        trafficChannel: 'Google Ads',
                        location: 'Dubai Marina, UAE',
                        deviceType: 'iPhone / Safari',
                        refCode: 'WA-TEST',
                        inquiryId: 777
                    ))->from($sender['email'], $sender['name'])
                        ->replyTo($sender['reply_to'], $sender['name']);

                    Mail::mailer($targetMailer)->to($recipientEmail)->send($mail);

                    return [
                        'success' => true,
                        'message' => "Live test WhatsApp Lead notification email successfully delivered via SMTP ({$targetMailer}) to {$recipientEmail}!",
                    ];

                case 'contact_inquiry':
                    $mail = (new ContactNotification(
                        'Marcus Aurelius (Corporate Group)',
                        'marcus@rome-holdings.com',
                        '+39 06 12345678',
                        'Corporate Team Building Desert Safari (50 Guests)',
                        'We would like a full buyout of the VIP desert camp on November 15th with private entertainment.'
                    ))->from($sender['email'], $sender['name'])
                        ->replyTo($sender['reply_to'], $sender['name']);

                    Mail::mailer($targetMailer)->to($recipientEmail)->send($mail);

                    return [
                        'success' => true,
                        'message' => "Live test Contact Inquiry notification email successfully delivered via SMTP ({$targetMailer}) to {$recipientEmail}!",
                    ];

                case 'customer_review':
                    $dummyReview = new Review([
                        'reviewer_name' => 'Sophie Laurent',
                        'rating' => 5.0,
                        'review_title' => 'The absolute highlight of our Dubai holiday!',
                        'review_text' => 'From the prompt hotel pickup in a pristine Land Cruiser to the thrilling dune bashing and delicious BBQ, everything was 5 stars!',
                        'status' => 'pending',
                    ]);
                    $dummyReview->id = 888;

                    $mail = (new ReviewAdminNotification($dummyReview, null))
                        ->from($sender['email'], $sender['name'])
                        ->replyTo($sender['reply_to'], $sender['name']);

                    Mail::mailer($targetMailer)->to($recipientEmail)->send($mail);

                    return [
                        'success' => true,
                        'message' => "Live test Customer Review notification email successfully delivered via SMTP ({$targetMailer}) to {$recipientEmail}!",
                    ];

                default:
                    return ['success' => false, 'message' => "Unrecognized test event type: {$event}"];
            }
        } catch (\Throwable $e) {
            Log::error("Test notification dispatch failed ({$event}): ".$e->getMessage());

            return [
                'success' => false,
                'message' => 'Live SMTP Delivery Failed: '.$e->getMessage(),
            ];
        }
    }
}
