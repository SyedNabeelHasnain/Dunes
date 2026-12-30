<?php

namespace App\Jobs;

use App\Models\Booking;
use App\Models\WhatsappAutomationRule;
use App\Models\WhatsappBusinessAccount;
use App\Models\WhatsappCloudTemplate;
use App\Services\NotificationManagementService;
use App\Services\SyntheticTesting\SyntheticVisitorSession;
use App\Services\WhatsApp\WhatsappCloudApiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendWhatsappCloudMessageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 40;

    public array $backoff = [15, 60, 180];

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public int $accountId,
        public string $recipientPhone,
        public string $mode,
        public array $payload = [],
        public ?int $ruleId = null,
    ) {}

    public function handle(WhatsappCloudApiService $api): void
    {
        $this->execute($api);
    }

    public function execute(WhatsappCloudApiService $api): bool
    {
        if (SyntheticVisitorSession::shouldSuppressExternalSideEffects()) {
            return false;
        }

        $account = WhatsappBusinessAccount::query()
            ->where('id', $this->accountId)
            ->where('is_active', true)
            ->first();

        if (! $account || ! $account->hasCredentialsConfigured()) {
            return false;
        }

        $meta = [
            'customer_name' => $this->payload['customer_name'] ?? null,
            'whatsapp_inquiry_id' => $this->payload['whatsapp_inquiry_id'] ?? null,
            'booking_id' => $this->payload['booking_id'] ?? null,
            'automation_rule_id' => $this->ruleId,
            'is_automated' => true,
            'related_type' => $this->payload['related_type'] ?? null,
            'related_id' => $this->payload['related_id'] ?? null,
            'ignore_opt_out' => (bool) ($this->payload['ignore_opt_out'] ?? false),
            'enforce_service_window' => (bool) ($this->payload['enforce_service_window'] ?? true),
        ];

        $result = ['success' => false, 'error' => 'Unsupported mode'];

        if ($this->mode === 'template') {
            $headerParam = is_array($this->payload['header_param'] ?? null) ? $this->payload['header_param'] : null;

            // Optional dynamic on-the-fly PDF Ticket Voucher generation & Meta /media upload
            if (! empty($this->payload['attach_booking_voucher_pdf']) && ! empty($this->payload['booking_id'])) {
                $booking = Booking::with(['tour', 'tier', 'addons'])->find((int) $this->payload['booking_id']);
                if ($booking) {
                    $pdfBinary = app(NotificationManagementService::class)->generateVoucherPdfBinary($booking);
                    if (is_string($pdfBinary) && strlen($pdfBinary) > 500) {
                        $pdfFilename = 'Ticket-Voucher-'.$booking->reference.'.pdf';
                        $upload = $api->uploadMediaBinary($account, $pdfBinary, $pdfFilename, 'application/pdf');
                        if ($upload['success'] && ! empty($upload['media_id'])) {
                            $headerParam = [
                                'type' => 'document',
                                'media_id' => $upload['media_id'],
                                'filename' => $pdfFilename,
                            ];
                        }
                    }
                }
            }

            $templateName = (string) ($this->payload['template_name'] ?? '');
            $languageCode = (string) ($this->payload['template_language'] ?? 'en_US');
            if ($templateName === '' && ! empty($this->payload['template_id'])) {
                $tpl = WhatsappCloudTemplate::find((int) $this->payload['template_id']);
                if ($tpl) {
                    $templateName = $tpl->name;
                    $languageCode = $tpl->language;
                }
            }

            if ($templateName !== '') {
                $meta['body_text'] = $this->payload['body_preview'] ?? null;
                $result = $api->sendTemplateMessage(
                    $account,
                    $this->recipientPhone,
                    $templateName,
                    $languageCode,
                    is_array($this->payload['body_parameters'] ?? null) ? $this->payload['body_parameters'] : [],
                    $headerParam,
                    $meta
                );
            }
        } elseif ($this->mode === 'interactive_buttons') {
            $result = $api->sendInteractiveButtonsMessage(
                $account,
                $this->recipientPhone,
                (string) ($this->payload['body_text'] ?? ''),
                is_array($this->payload['buttons'] ?? null) ? $this->payload['buttons'] : [],
                $meta
            );
        } else {
            $result = $api->sendTextMessage(
                $account,
                $this->recipientPhone,
                (string) ($this->payload['body_text'] ?? ''),
                $meta
            );
        }

        if ($result['success'] && $this->ruleId) {
            WhatsappAutomationRule::where('id', $this->ruleId)->update([
                'last_triggered_at' => now(),
            ]);
            WhatsappAutomationRule::where('id', $this->ruleId)->increment('execution_count');
        } elseif (! $result['success']) {
            Log::warning('SendWhatsappCloudMessageJob delivery failed', [
                'account_id' => $this->accountId,
                'rule_id' => $this->ruleId,
                'mode' => $this->mode,
                'error' => $result['error'] ?? 'Unknown error',
            ]);
        }

        return (bool) ($result['success'] ?? false);
    }
}
