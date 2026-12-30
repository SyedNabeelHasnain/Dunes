<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsappBusinessAccount;
use App\Models\WhatsappCloudTemplate;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Services\Security\SafeUrlValidator;
use App\Services\SettingsService;
use App\Services\SyntheticTesting\SyntheticVisitorSession;
use Illuminate\Support\Facades\Log;

/**
 * Meta WhatsApp Business Platform (Cloud API) Graph v25.0 Client.
 *
 * Handles:
 *  - Account health & quality rating verification (`GET /{phone_number_id}`)
 *  - Template sync & submission (`GET/POST/DELETE /{waba_id}/message_templates`)
 *  - Media upload (`POST /{phone_number_id}/media`) for live PDF Ticket Vouchers
 *  - Direct messaging (`text`, `interactive` reply buttons, `document`, `template`)
 *  - Read receipts (`status: read`), 24h window enforcement, opt-out enforcement, and audit logging.
 */
class WhatsappCloudApiService
{
    public const GRAPH_BASE_URL = 'https://graph.facebook.com';

    public function __construct(
        protected SettingsService $settings,
    ) {}

    /**
     * Resolve the default active WhatsApp Cloud API account (or a specific active account by ID).
     */
    public function resolveAccount(?int $accountId = null): ?WhatsappBusinessAccount
    {
        if ($accountId !== null && $accountId > 0) {
            $specific = WhatsappBusinessAccount::query()
                ->where('id', $accountId)
                ->where('is_active', true)
                ->first();

            return $specific && $specific->hasCredentialsConfigured() ? $specific : null;
        }

        $default = WhatsappBusinessAccount::query()
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();

        return $default && $default->hasCredentialsConfigured() ? $default : null;
    }

    /**
     * Normalize any raw phone number into Meta Cloud API digits-only `wa_id` (e.g. `971504829134`).
     */
    public function normalizeRecipientWaId(?string $rawPhone): ?string
    {
        $clean = trim((string) $rawPhone);
        if ($clean === '' || in_array(strtolower($clean), ['n/a', 'na', 'null', 'none'], true)) {
            return null;
        }

        $defaultCountry = preg_replace('/\D+/', '', (string) $this->settings->get('whatsapp_default_country', '971')) ?: '971';

        if (function_exists('normalize_e164_phone')) {
            $e164 = normalize_e164_phone($clean, $defaultCountry);
            if (is_string($e164) && $e164 !== '') {
                $digits = preg_replace('/\D+/', '', $e164) ?? '';
                if (strlen($digits) >= 8 && strlen($digits) <= 15) {
                    return $digits;
                }
            }
        }

        $digits = preg_replace('/\D+/', '', $clean) ?? '';
        if (str_starts_with($digits, '00') && strlen($digits) >= 10) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0') && strlen($digits) >= 8 && strlen($digits) <= 11) {
            $digits = $defaultCountry.ltrim($digits, '0');
        }

        if (strlen($digits) < 8 || strlen($digits) > 15) {
            return null;
        }

        return $digits;
    }

    /**
     * Verify Meta Cloud API credentials and fetch live Phone Number profile, quality rating & tier.
     *
     * @return array{success: bool, http_status: ?int, message: string, data: array<string, mixed>}
     */
    public function verifyAccountHealth(WhatsappBusinessAccount $account): array
    {
        $token = $account->getAccessToken();
        if ($token === null || trim((string) $account->phone_number_id) === '') {
            $msg = 'Phone Number ID and Permanent System User Access Token are required.';
            $account->update([
                'last_health_status' => 'error',
                'last_health_message' => $msg,
                'last_health_checked_at' => now(),
            ]);

            return ['success' => false, 'http_status' => null, 'message' => $msg, 'data' => []];
        }

        $version = $account->resolvedGraphVersion();
        $endpoint = self::GRAPH_BASE_URL."/{$version}/{$account->phone_number_id}";

        try {
            $response = SafeUrlValidator::httpClient(15, 5)
                ->withToken($token)
                ->acceptJson()
                ->get($endpoint, [
                    'fields' => 'id,display_phone_number,verified_name,quality_rating,messaging_limit_tier,code_verification_status',
                ]);

            $json = $response->json() ?? [];
            $status = $response->status();

            if ($response->successful() && ! empty($json['id'])) {
                $verifiedName = (string) ($json['verified_name'] ?? $account->verified_name ?? '');
                $displayPhone = (string) ($json['display_phone_number'] ?? $account->display_phone_number ?? '');
                $quality = strtoupper((string) ($json['quality_rating'] ?? 'UNKNOWN'));
                $tier = (string) ($json['messaging_limit_tier'] ?? '');

                $msg = trim("Connected ({$version}): {$verifiedName} ({$displayPhone}) · Quality: {$quality}".($tier !== '' ? " · Tier: {$tier}" : ''));

                $account->update([
                    'display_phone_number' => $displayPhone !== '' ? $displayPhone : $account->display_phone_number,
                    'verified_name' => $verifiedName !== '' ? $verifiedName : $account->verified_name,
                    'quality_rating' => $quality,
                    'messaging_limit_tier' => $tier !== '' ? $tier : $account->messaging_limit_tier,
                    'last_health_status' => 'healthy',
                    'last_health_message' => mb_substr($msg, 0, 490),
                    'last_health_checked_at' => now(),
                ]);

                return [
                    'success' => true,
                    'http_status' => $status,
                    'message' => $msg,
                    'data' => $json,
                ];
            }

            $errMsg = $this->extractMetaError($json, $status);
            $account->update([
                'last_health_status' => ($status === 401 || $status === 403) ? 'auth_failed' : 'error',
                'last_health_message' => mb_substr($errMsg, 0, 490),
                'last_health_checked_at' => now(),
            ]);

            return ['success' => false, 'http_status' => $status, 'message' => $errMsg, 'data' => $json];
        } catch (\Throwable $e) {
            $safeErr = mb_substr($this->redactError($e->getMessage()), 0, 490);
            $account->update([
                'last_health_status' => 'error',
                'last_health_message' => $safeErr,
                'last_health_checked_at' => now(),
            ]);

            return ['success' => false, 'http_status' => null, 'message' => $safeErr, 'data' => []];
        }
    }

    /**
     * Synchronize all WhatsApp Message Templates from Meta Graph API (`GET /{waba_id}/message_templates`).
     *
     * @return array{success: bool, synced: int, approved: int, message: string}
     */
    public function syncTemplates(WhatsappBusinessAccount $account): array
    {
        $token = $account->getAccessToken();
        if ($token === null || trim((string) $account->waba_id) === '') {
            return ['success' => false, 'synced' => 0, 'approved' => 0, 'message' => 'WABA ID and Access Token are required to sync templates.'];
        }

        $version = $account->resolvedGraphVersion();
        $nextUrl = self::GRAPH_BASE_URL."/{$version}/{$account->waba_id}/message_templates?fields=id,name,status,category,language,components,rejected_reason&limit=100";

        $synced = 0;
        $approved = 0;
        $pages = 0;

        try {
            while ($nextUrl !== null && $pages < 5) {
                $pages++;
                $response = SafeUrlValidator::httpClient(20, 6)
                    ->withToken($token)
                    ->acceptJson()
                    ->get($nextUrl);

                $json = $response->json() ?? [];
                if (! $response->successful()) {
                    return [
                        'success' => false,
                        'synced' => $synced,
                        'approved' => $approved,
                        'message' => $this->extractMetaError($json, $response->status()),
                    ];
                }

                $items = is_array($json['data'] ?? null) ? $json['data'] : [];
                foreach ($items as $tpl) {
                    if (! is_array($tpl) || empty($tpl['name'])) {
                        continue;
                    }

                    $components = is_array($tpl['components'] ?? null) ? $tpl['components'] : [];
                    $parsed = $this->parseMetaComponents($components);
                    $tplStatus = strtoupper((string) ($tpl['status'] ?? 'PENDING'));
                    $tplLang = trim((string) ($tpl['language'] ?? 'en_US')) ?: 'en_US';

                    WhatsappCloudTemplate::updateOrCreate(
                        [
                            'account_id' => $account->id,
                            'name' => trim((string) $tpl['name']),
                            'language' => $tplLang,
                        ],
                        [
                            'meta_template_id' => ! empty($tpl['id']) ? (string) $tpl['id'] : null,
                            'category' => strtoupper((string) ($tpl['category'] ?? 'UTILITY')),
                            'status' => $tplStatus,
                            'header_format' => $parsed['header_format'],
                            'header_text' => $parsed['header_text'],
                            'body_text' => $parsed['body_text'] !== '' ? $parsed['body_text'] : '(Empty template body)',
                            'footer_text' => $parsed['footer_text'],
                            'buttons_json' => $parsed['buttons'],
                            'components_json' => $components,
                            'rejected_reason' => ! empty($tpl['rejected_reason']) && $tpl['rejected_reason'] !== 'NONE'
                                ? mb_substr((string) $tpl['rejected_reason'], 0, 250)
                                : null,
                            'last_synced_at' => now(),
                        ]
                    );

                    $synced++;
                    if ($tplStatus === 'APPROVED') {
                        $approved++;
                    }
                }

                $candidateNext = is_array($json['paging'] ?? null) ? ($json['paging']['next'] ?? null) : null;
                $nextUrl = (is_string($candidateNext) && str_starts_with($candidateNext, self::GRAPH_BASE_URL.'/'))
                    ? $candidateNext
                    : null;
            }

            return [
                'success' => true,
                'synced' => $synced,
                'approved' => $approved,
                'message' => "Synced {$synced} template(s) from Meta WABA {$account->waba_id} ({$approved} APPROVED).",
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'synced' => $synced,
                'approved' => $approved,
                'message' => 'Template sync error: '.$this->redactError($e->getMessage()),
            ];
        }
    }

    /**
     * Submit a CMS-created template directly to Meta Graph API (`POST /{waba_id}/message_templates`) for approval.
     *
     * @return array{success: bool, message: string, meta_template_id: ?string, status: string}
     */
    public function submitTemplateToMeta(WhatsappBusinessAccount $account, WhatsappCloudTemplate $template): array
    {
        $token = $account->getAccessToken();
        if ($token === null || trim((string) $account->waba_id) === '') {
            return [
                'success' => false,
                'message' => 'WABA ID and Permanent System User Access Token are required.',
                'meta_template_id' => null,
                'status' => $template->status,
            ];
        }

        $components = [];
        $headerFmt = strtoupper((string) ($template->header_format ?: 'NONE'));
        if ($headerFmt === 'TEXT' && trim((string) $template->header_text) !== '') {
            $components[] = [
                'type' => 'HEADER',
                'format' => 'TEXT',
                'text' => trim((string) $template->header_text),
            ];
        } elseif (in_array($headerFmt, ['DOCUMENT', 'IMAGE', 'VIDEO'], true)) {
            $headerComp = [
                'type' => 'HEADER',
                'format' => $headerFmt,
            ];
            $examples = is_array($template->variable_examples_json) ? $template->variable_examples_json : [];
            if (! empty($examples['header_handle'])) {
                $headerComp['example'] = ['header_handle' => [(string) $examples['header_handle']]];
            }
            $components[] = $headerComp;
        }

        $bodyComp = [
            'type' => 'BODY',
            'text' => (string) $template->body_text,
        ];
        $indices = $template->bodyVariableIndices();
        if ($indices !== []) {
            $examples = is_array($template->variable_examples_json) ? $template->variable_examples_json : [];
            $exampleRow = [];
            foreach ($indices as $idx) {
                $exampleRow[] = trim((string) ($examples[(string) $idx] ?? $examples[$idx] ?? 'Sample Value '.$idx));
            }
            $bodyComp['example'] = ['body_text' => [$exampleRow]];
        }
        $components[] = $bodyComp;

        if (trim((string) $template->footer_text) !== '') {
            $components[] = [
                'type' => 'FOOTER',
                'text' => trim((string) $template->footer_text),
            ];
        }

        if (is_array($template->buttons_json) && $template->buttons_json !== []) {
            $components[] = [
                'type' => 'BUTTONS',
                'buttons' => $template->buttons_json,
            ];
        }

        $payload = [
            'name' => strtolower(trim((string) $template->name)),
            'language' => trim((string) $template->language) ?: 'en_US',
            'category' => strtoupper(trim((string) $template->category)) ?: 'UTILITY',
            'components' => $components,
        ];

        $version = $account->resolvedGraphVersion();
        $endpoint = self::GRAPH_BASE_URL."/{$version}/{$account->waba_id}/message_templates";

        try {
            $response = SafeUrlValidator::httpClient(20, 6)
                ->withToken($token)
                ->acceptJson()
                ->asJson()
                ->post($endpoint, $payload);

            $json = $response->json() ?? [];
            if ($response->successful() && ! empty($json['id'])) {
                $metaId = (string) $json['id'];
                $newStatus = strtoupper((string) ($json['status'] ?? 'PENDING'));
                $template->update([
                    'meta_template_id' => $metaId,
                    'status' => $newStatus,
                    'components_json' => $components,
                    'rejected_reason' => null,
                    'last_synced_at' => now(),
                ]);

                return [
                    'success' => true,
                    'message' => "Submitted template '{$template->name}' to Meta (ID: {$metaId}, Status: {$newStatus}).",
                    'meta_template_id' => $metaId,
                    'status' => $newStatus,
                ];
            }

            $err = $this->extractMetaError($json, $response->status());

            return [
                'success' => false,
                'message' => $err,
                'meta_template_id' => null,
                'status' => $template->status,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => $this->redactError($e->getMessage()),
                'meta_template_id' => null,
                'status' => $template->status,
            ];
        }
    }

    /**
     * Upload raw media binary (e.g., A4 PDF Ticket Voucher) to Meta Cloud API `/media` and return its Media ID.
     *
     * @return array{success: bool, media_id: ?string, message: string}
     */
    public function uploadMediaBinary(
        WhatsappBusinessAccount $account,
        string $binary,
        string $filename,
        string $mimeType = 'application/pdf'
    ): array {
        if (SyntheticVisitorSession::shouldSuppressExternalSideEffects()) {
            return ['success' => false, 'media_id' => null, 'message' => 'Suppressed during synthetic visitor simulation.'];
        }

        $token = $account->getAccessToken();
        if ($token === null || trim((string) $account->phone_number_id) === '') {
            return ['success' => false, 'media_id' => null, 'message' => 'Account credentials incomplete.'];
        }

        $version = $account->resolvedGraphVersion();
        $endpoint = self::GRAPH_BASE_URL."/{$version}/{$account->phone_number_id}/media";

        try {
            $response = SafeUrlValidator::httpClient(30, 8)
                ->withToken($token)
                ->acceptJson()
                ->attach('file', $binary, $filename, ['Content-Type' => $mimeType])
                ->post($endpoint, [
                    'messaging_product' => 'whatsapp',
                    'type' => $mimeType,
                ]);

            $json = $response->json() ?? [];
            if ($response->successful() && ! empty($json['id'])) {
                return [
                    'success' => true,
                    'media_id' => (string) $json['id'],
                    'message' => 'Media uploaded successfully.',
                ];
            }

            return [
                'success' => false,
                'media_id' => null,
                'message' => $this->extractMetaError($json, $response->status()),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'media_id' => null,
                'message' => $this->redactError($e->getMessage()),
            ];
        }
    }

    /**
     * Send Meta read receipt (`status: read`) for an inbound message `wamid`.
     */
    public function markMessageAsRead(WhatsappBusinessAccount $account, string $metaMessageId): bool
    {
        if (SyntheticVisitorSession::shouldSuppressExternalSideEffects() || trim($metaMessageId) === '') {
            return false;
        }

        $token = $account->getAccessToken();
        if ($token === null || trim((string) $account->phone_number_id) === '') {
            return false;
        }

        $version = $account->resolvedGraphVersion();
        $endpoint = self::GRAPH_BASE_URL."/{$version}/{$account->phone_number_id}/messages";

        try {
            $response = SafeUrlValidator::httpClient(10, 4)
                ->withToken($token)
                ->acceptJson()
                ->asJson()
                ->post($endpoint, [
                    'messaging_product' => 'whatsapp',
                    'status' => 'read',
                    'message_id' => $metaMessageId,
                ]);

            return $response->successful();
        } catch (\Throwable $e) {
            Log::debug('WhatsApp markMessageAsRead skipped', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Send a free-form text message (valid inside Meta's 24-hour Customer Service Window).
     *
     * @param  array<string, mixed>  $meta
     * @return array{success: bool, message_record: ?WhatsappMessage, meta_message_id: ?string, error: ?string}
     */
    public function sendTextMessage(
        WhatsappBusinessAccount $account,
        string $recipientPhone,
        string $bodyText,
        array $meta = []
    ): array {
        $text = trim($bodyText);
        if ($text === '') {
            return ['success' => false, 'message_record' => null, 'meta_message_id' => null, 'error' => 'Message body cannot be empty.'];
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'type' => 'text',
            'text' => [
                'preview_url' => (bool) ($meta['preview_url'] ?? true),
                'body' => mb_substr($text, 0, 4096),
            ],
        ];

        return $this->dispatchOutbound($account, $recipientPhone, 'text', $payload, array_merge($meta, [
            'body_text' => $text,
            'requires_service_window' => (bool) ($meta['enforce_service_window'] ?? true),
        ]));
    }

    /**
     * Send an Interactive Quick-Reply Buttons message (up to 3 buttons, valid inside 24h window).
     *
     * @param  list<array{id: string, title: string}>  $buttons
     * @param  array<string, mixed>  $meta
     * @return array{success: bool, message_record: ?WhatsappMessage, meta_message_id: ?string, error: ?string}
     */
    public function sendInteractiveButtonsMessage(
        WhatsappBusinessAccount $account,
        string $recipientPhone,
        string $bodyText,
        array $buttons,
        array $meta = []
    ): array {
        $cleanButtons = [];
        foreach (array_slice($buttons, 0, 3) as $idx => $btn) {
            $title = mb_substr(trim((string) ($btn['title'] ?? '')), 0, 20);
            if ($title === '') {
                continue;
            }
            $id = mb_substr(trim((string) ($btn['id'] ?? 'btn_'.($idx + 1))), 0, 256);
            $cleanButtons[] = [
                'type' => 'reply',
                'reply' => [
                    'id' => $id,
                    'title' => $title,
                ],
            ];
        }

        if ($cleanButtons === []) {
            return $this->sendTextMessage($account, $recipientPhone, $bodyText, $meta);
        }

        $interactive = [
            'type' => 'button',
            'body' => ['text' => mb_substr(trim($bodyText), 0, 1024)],
            'action' => ['buttons' => $cleanButtons],
        ];
        if (! empty($meta['footer_text'])) {
            $interactive['footer'] = ['text' => mb_substr(trim((string) $meta['footer_text']), 0, 60)];
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'type' => 'interactive',
            'interactive' => $interactive,
        ];

        return $this->dispatchOutbound($account, $recipientPhone, 'interactive', $payload, array_merge($meta, [
            'body_text' => trim($bodyText),
            'requires_service_window' => (bool) ($meta['enforce_service_window'] ?? true),
        ]));
    }

    /**
     * Send a Document message (e.g. PDF Ticket Voucher) using a Meta Media ID or HTTPS link (inside 24h window).
     *
     * @param  array<string, mixed>  $meta
     * @return array{success: bool, message_record: ?WhatsappMessage, meta_message_id: ?string, error: ?string}
     */
    public function sendDocumentMessage(
        WhatsappBusinessAccount $account,
        string $recipientPhone,
        ?string $mediaId,
        ?string $mediaLink,
        string $filename,
        ?string $caption = null,
        array $meta = []
    ): array {
        $doc = ['filename' => mb_substr($filename, 0, 190)];
        if ($mediaId !== null && trim($mediaId) !== '') {
            $doc['id'] = trim($mediaId);
        } elseif ($mediaLink !== null && trim($mediaLink) !== '') {
            $doc['link'] = trim($mediaLink);
        } else {
            return ['success' => false, 'message_record' => null, 'meta_message_id' => null, 'error' => 'Either media_id or media_link is required for document delivery.'];
        }

        if ($caption !== null && trim($caption) !== '') {
            $doc['caption'] = mb_substr(trim($caption), 0, 1024);
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'type' => 'document',
            'document' => $doc,
        ];

        return $this->dispatchOutbound($account, $recipientPhone, 'document', $payload, array_merge($meta, [
            'body_text' => $caption ?: "Document: {$filename}",
            'media_id' => $mediaId,
            'media_url' => $mediaLink,
            'media_filename' => $filename,
            'requires_service_window' => (bool) ($meta['enforce_service_window'] ?? true),
        ]));
    }

    /**
     * Send a Meta-approved Template Message (works at ANY time, even outside the 24-hour service window!).
     *
     * @param  list<string>  $bodyParameters
     * @param  array{type: string, media_id?: ?string, link?: ?string, filename?: ?string, text?: ?string}|null  $headerParam
     * @param  array<string, mixed>  $meta
     * @return array{success: bool, message_record: ?WhatsappMessage, meta_message_id: ?string, error: ?string}
     */
    public function sendTemplateMessage(
        WhatsappBusinessAccount $account,
        string $recipientPhone,
        string $templateName,
        string $languageCode = 'en_US',
        array $bodyParameters = [],
        ?array $headerParam = null,
        array $meta = []
    ): array {
        $components = [];

        if (is_array($headerParam) && ! empty($headerParam['type'])) {
            $hType = strtolower((string) $headerParam['type']);
            if ($hType === 'document') {
                $docObj = [];
                if (! empty($headerParam['media_id'])) {
                    $docObj['id'] = (string) $headerParam['media_id'];
                } elseif (! empty($headerParam['link'])) {
                    $docObj['link'] = (string) $headerParam['link'];
                }
                if (! empty($headerParam['filename'])) {
                    $docObj['filename'] = mb_substr((string) $headerParam['filename'], 0, 190);
                }
                if ($docObj !== []) {
                    $components[] = [
                        'type' => 'header',
                        'parameters' => [['type' => 'document', 'document' => $docObj]],
                    ];
                }
            } elseif ($hType === 'image' && (! empty($headerParam['media_id']) || ! empty($headerParam['link']))) {
                $imgObj = ! empty($headerParam['media_id'])
                    ? ['id' => (string) $headerParam['media_id']]
                    : ['link' => (string) $headerParam['link']];
                $components[] = [
                    'type' => 'header',
                    'parameters' => [['type' => 'image', 'image' => $imgObj]],
                ];
            } elseif ($hType === 'text' && ! empty($headerParam['text'])) {
                $components[] = [
                    'type' => 'header',
                    'parameters' => [['type' => 'text', 'text' => (string) $headerParam['text']]],
                ];
            }
        }

        if ($bodyParameters !== []) {
            $params = [];
            foreach ($bodyParameters as $val) {
                // Meta rejects empty/newline-heavy template body parameters; sanitize cleanly
                $cleanVal = trim((string) preg_replace('/[\r\n\t]+/', ' ', (string) $val));
                $params[] = [
                    'type' => 'text',
                    'text' => $cleanVal !== '' ? mb_substr($cleanVal, 0, 1024) : '-',
                ];
            }
            $components[] = [
                'type' => 'body',
                'parameters' => $params,
            ];
        }

        $templateBlock = [
            'name' => trim($templateName),
            'language' => ['code' => trim($languageCode) ?: 'en_US'],
        ];
        if ($components !== []) {
            $templateBlock['components'] = $components;
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'type' => 'template',
            'template' => $templateBlock,
        ];

        $previewText = (string) ($meta['body_text'] ?? "Template: {$templateName}".($bodyParameters !== [] ? ' ('.implode(' | ', $bodyParameters).')' : ''));

        return $this->dispatchOutbound($account, $recipientPhone, 'template', $payload, array_merge($meta, [
            'template_name' => $templateName,
            'template_language' => $languageCode,
            'body_text' => $previewText,
            'media_id' => $headerParam['media_id'] ?? null,
            'media_url' => $headerParam['link'] ?? null,
            'media_filename' => $headerParam['filename'] ?? null,
            'requires_service_window' => false,
        ]));
    }

    /**
     * Find or create a persistent `WhatsappConversation` thread for `(account, wa_id)`.
     */
    public function findOrCreateConversation(
        WhatsappBusinessAccount $account,
        string $waId,
        ?string $customerName = null,
        ?int $whatsappInquiryId = null,
        ?int $bookingId = null
    ): WhatsappConversation {
        $conversation = WhatsappConversation::firstOrCreate(
            [
                'account_id' => $account->id,
                'wa_id' => $waId,
            ],
            [
                'customer_phone' => '+'.$waId,
                'customer_name' => $customerName ? mb_substr(trim($customerName), 0, 160) : null,
                'whatsapp_inquiry_id' => $whatsappInquiryId,
                'booking_id' => $bookingId,
                'status' => 'open',
            ]
        );

        $updates = [];
        if ($customerName && trim($customerName) !== '' && empty($conversation->customer_name)) {
            $updates['customer_name'] = mb_substr(trim($customerName), 0, 160);
        }
        if ($whatsappInquiryId && ! $conversation->whatsapp_inquiry_id) {
            $updates['whatsapp_inquiry_id'] = $whatsappInquiryId;
        }
        if ($bookingId && ! $conversation->booking_id) {
            $updates['booking_id'] = $bookingId;
        }
        if ($updates !== []) {
            $conversation->update($updates);
        }

        return $conversation;
    }

    /**
     * Core outbound HTTP executor with opt-out guard, 24h service window guard, synthetic suppression, and audit logging.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $meta
     * @return array{success: bool, message_record: ?WhatsappMessage, meta_message_id: ?string, error: ?string}
     */
    protected function dispatchOutbound(
        WhatsappBusinessAccount $account,
        string $recipientPhone,
        string $messageType,
        array $payload,
        array $meta = []
    ): array {
        if (SyntheticVisitorSession::shouldSuppressExternalSideEffects()) {
            return [
                'success' => false,
                'message_record' => null,
                'meta_message_id' => null,
                'error' => 'External WhatsApp Cloud API call suppressed during synthetic QA run.',
            ];
        }

        if (! $account->is_active || ! $account->hasCredentialsConfigured()) {
            return [
                'success' => false,
                'message_record' => null,
                'meta_message_id' => null,
                'error' => 'WhatsApp Business Cloud API account is inactive or missing credentials.',
            ];
        }

        $waId = $this->normalizeRecipientWaId($recipientPhone);
        if ($waId === null) {
            return [
                'success' => false,
                'message_record' => null,
                'meta_message_id' => null,
                'error' => 'Recipient phone number is missing or not a valid E.164 international number.',
            ];
        }

        $conversation = $this->findOrCreateConversation(
            $account,
            $waId,
            isset($meta['customer_name']) ? (string) $meta['customer_name'] : null,
            isset($meta['whatsapp_inquiry_id']) ? (int) $meta['whatsapp_inquiry_id'] : null,
            isset($meta['booking_id']) ? (int) $meta['booking_id'] : null
        );

        // Respect customer opt-out (unless explicitly overridden for critical transactional voucher / opt-out confirmation)
        if ($conversation->opted_out && empty($meta['ignore_opt_out'])) {
            return [
                'success' => false,
                'message_record' => null,
                'meta_message_id' => null,
                'error' => 'Recipient has opted out of automated WhatsApp messages (STOP received).',
            ];
        }

        // Enforce Meta's 24-hour Customer Service Window for non-template free-form messages
        if (! empty($meta['requires_service_window']) && ! $conversation->hasOpenServiceWindow()) {
            return [
                'success' => false,
                'message_record' => null,
                'meta_message_id' => null,
                'error' => 'Meta 24-hour Customer Service Window is closed for this contact. Send an APPROVED Meta Template instead.',
            ];
        }

        $payload['to'] = $waId;

        $msgRecord = WhatsappMessage::create([
            'account_id' => $account->id,
            'conversation_id' => $conversation->id,
            'direction' => 'outbound',
            'message_type' => $messageType,
            'template_name' => $meta['template_name'] ?? null,
            'template_language' => $meta['template_language'] ?? null,
            'body_text' => isset($meta['body_text']) ? mb_substr((string) $meta['body_text'], 0, 4096) : null,
            'media_id' => $meta['media_id'] ?? null,
            'media_url' => $meta['media_url'] ?? null,
            'media_filename' => $meta['media_filename'] ?? null,
            'payload_json' => $payload,
            'status' => 'queued',
            'automation_rule_id' => $meta['automation_rule_id'] ?? null,
            'sent_by' => $meta['sent_by'] ?? $meta['sent_by_user_id'] ?? null,
            'is_automated' => (bool) ($meta['is_automated'] ?? false),
            'related_type' => $meta['related_type'] ?? null,
            'related_id' => isset($meta['related_id']) ? (int) $meta['related_id'] : null,
        ]);

        $version = $account->resolvedGraphVersion();
        $endpoint = self::GRAPH_BASE_URL."/{$version}/{$account->phone_number_id}/messages";
        $token = $account->getAccessToken();

        try {
            $response = SafeUrlValidator::httpClient(20, 6)
                ->withToken((string) $token)
                ->acceptJson()
                ->asJson()
                ->post($endpoint, $payload);

            $json = $response->json() ?? [];
            if ($response->successful()) {
                $wamid = is_array($json['messages'] ?? null) && ! empty($json['messages'][0]['id'])
                    ? (string) $json['messages'][0]['id']
                    : null;

                $msgRecord->update([
                    'meta_message_id' => $wamid,
                    'status' => 'sent',
                    'sent_at' => now(),
                ]);

                $preview = mb_substr(trim((string) ($msgRecord->body_text ?: "[{$messageType}]")), 0, 240);
                $conversation->update([
                    'last_message_preview' => $preview,
                    'last_message_direction' => 'outbound',
                    'last_message_at' => now(),
                ]);

                $account->increment('total_messages_sent');

                return [
                    'success' => true,
                    'message_record' => $msgRecord->fresh(),
                    'meta_message_id' => $wamid,
                    'error' => null,
                ];
            }

            $errCode = is_array($json['error'] ?? null) ? (string) ($json['error']['code'] ?? $response->status()) : (string) $response->status();
            $errMsg = $this->extractMetaError($json, $response->status());

            $msgRecord->update([
                'status' => 'failed',
                'error_code' => mb_substr($errCode, 0, 32),
                'error_message' => mb_substr($errMsg, 0, 490),
                'failed_at' => now(),
            ]);

            return [
                'success' => false,
                'message_record' => $msgRecord->fresh(),
                'meta_message_id' => null,
                'error' => $errMsg,
            ];
        } catch (\Throwable $e) {
            $safeErr = mb_substr($this->redactError($e->getMessage()), 0, 490);
            $msgRecord->update([
                'status' => 'failed',
                'error_code' => 'NETWORK_ERR',
                'error_message' => $safeErr,
                'failed_at' => now(),
            ]);

            return [
                'success' => false,
                'message_record' => $msgRecord->fresh(),
                'meta_message_id' => null,
                'error' => $safeErr,
            ];
        }
    }

    /**
     * Parse Meta `components` array into header, body, footer, and buttons attributes.
     *
     * @param  list<array<string, mixed>>  $components
     * @return array{header_format: string, header_text: ?string, body_text: string, footer_text: ?string, buttons: list<array<string, mixed>>}
     */
    protected function parseMetaComponents(array $components): array
    {
        $headerFormat = 'NONE';
        $headerText = null;
        $bodyText = '';
        $footerText = null;
        $buttons = [];

        foreach ($components as $comp) {
            if (! is_array($comp)) {
                continue;
            }
            $type = strtoupper((string) ($comp['type'] ?? ''));
            if ($type === 'HEADER') {
                $headerFormat = strtoupper((string) ($comp['format'] ?? 'TEXT'));
                if (isset($comp['text'])) {
                    $headerText = mb_substr((string) $comp['text'], 0, 255);
                }
            } elseif ($type === 'BODY' && isset($comp['text'])) {
                $bodyText = (string) $comp['text'];
            } elseif ($type === 'FOOTER' && isset($comp['text'])) {
                $footerText = mb_substr((string) $comp['text'], 0, 160);
            } elseif ($type === 'BUTTONS' && is_array($comp['buttons'] ?? null)) {
                $buttons = $comp['buttons'];
            }
        }

        return [
            'header_format' => $headerFormat,
            'header_text' => $headerText,
            'body_text' => $bodyText,
            'footer_text' => $footerText,
            'buttons' => $buttons,
        ];
    }

    /**
     * @param  array<string, mixed>  $json
     */
    protected function extractMetaError(array $json, int $httpStatus): string
    {
        if (is_array($json['error'] ?? null)) {
            $code = $json['error']['code'] ?? null;
            $subcode = $json['error']['error_subcode'] ?? null;
            $msg = (string) ($json['error']['error_user_msg'] ?? $json['error']['message'] ?? "HTTP {$httpStatus}");
            $prefix = $code !== null ? "Meta Error {$code}".($subcode ? "/{$subcode}" : '').': ' : '';

            return $this->redactError($prefix.$msg);
        }

        return "Meta Graph API returned HTTP {$httpStatus}.";
    }

    protected function redactError(string $raw): string
    {
        return (string) preg_replace('/EAA[A-Za-z0-9_\-]{12,}/', '[REDACTED_TOKEN]', $raw);
    }
}
