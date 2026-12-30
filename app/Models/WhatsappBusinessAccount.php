<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class WhatsappBusinessAccount extends Model
{
    public const SUPPORTED_GRAPH_VERSIONS = ['v25.0', 'v24.0', 'v23.0', 'v22.0'];

    public const DEFAULT_GRAPH_VERSION = 'v25.0';

    protected $table = 'whatsapp_business_accounts';

    protected $fillable = [
        'name',
        'company_label',
        'slug',
        'meta_app_id',
        'meta_app_secret_encrypted',
        'waba_id',
        'phone_number_id',
        'display_phone_number',
        'verified_name',
        'quality_rating',
        'messaging_limit_tier',
        'access_token_encrypted',
        'webhook_verify_token_encrypted',
        'graph_api_version',
        'timezone',
        'business_hours_json',
        'admin_alert_phones',
        'is_default',
        'is_active',
        'is_sandbox',
        'auto_mark_read',
        'last_health_status',
        'last_health_message',
        'last_health_checked_at',
        'last_webhook_received_at',
        'total_messages_sent',
        'total_messages_received',
        'created_by',
    ];

    protected $hidden = [
        'meta_app_secret_encrypted',
        'access_token_encrypted',
        'webhook_verify_token_encrypted',
    ];

    protected $casts = [
        'business_hours_json' => 'array',
        'is_default' => 'boolean',
        'is_active' => 'boolean',
        'is_sandbox' => 'boolean',
        'auto_mark_read' => 'boolean',
        'last_health_checked_at' => 'datetime',
        'last_webhook_received_at' => 'datetime',
        'total_messages_sent' => 'integer',
        'total_messages_received' => 'integer',
        'created_by' => 'integer',
    ];

    public function templates(): HasMany
    {
        return $this->hasMany(WhatsappCloudTemplate::class, 'account_id');
    }

    public function automationRules(): HasMany
    {
        return $this->hasMany(WhatsappAutomationRule::class, 'account_id');
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(WhatsappConversation::class, 'account_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(WhatsappMessage::class, 'account_id');
    }

    public static function generateSlug(string $seed = 'waba'): string
    {
        $prefix = Str::slug(mb_substr($seed, 0, 24)) ?: 'waba';

        return $prefix.'-'.strtolower(Str::random(10));
    }

    public static function generateWebhookVerifyToken(): string
    {
        return 'wa_verify_'.Str::random(32);
    }

    public function webhookUrl(): string
    {
        $url = url('/api/v1/webhooks/meta/whatsapp/'.$this->slug);
        if (app()->environment('production') && str_starts_with($url, 'http://')) {
            return 'https://'.substr($url, 7);
        }

        return $url;
    }

    public function resolvedGraphVersion(): string
    {
        $v = trim((string) $this->graph_api_version);

        return preg_match('/^v\d+\.\d+$/', $v) ? $v : self::DEFAULT_GRAPH_VERSION;
    }

    public function setAccessToken(#[\SensitiveParameter] ?string $token): void
    {
        $clean = trim((string) ($token ?? ''));
        $this->access_token_encrypted = $clean !== '' ? Crypt::encryptString($clean) : null;
    }

    public function getAccessToken(): ?string
    {
        return $this->decryptSecret($this->access_token_encrypted);
    }

    public function setMetaAppSecret(#[\SensitiveParameter] ?string $secret): void
    {
        $clean = trim((string) ($secret ?? ''));
        $this->meta_app_secret_encrypted = $clean !== '' ? Crypt::encryptString($clean) : null;
    }

    public function getMetaAppSecret(): ?string
    {
        return $this->decryptSecret($this->meta_app_secret_encrypted);
    }

    public function setWebhookVerifyToken(#[\SensitiveParameter] ?string $verifyToken): void
    {
        $clean = trim((string) ($verifyToken ?? ''));
        $this->webhook_verify_token_encrypted = $clean !== '' ? Crypt::encryptString($clean) : null;
    }

    public function getWebhookVerifyToken(): ?string
    {
        return $this->decryptSecret($this->webhook_verify_token_encrypted);
    }

    public function hasCredentialsConfigured(): bool
    {
        return trim((string) $this->waba_id) !== ''
            && trim((string) $this->phone_number_id) !== ''
            && $this->getAccessToken() !== null;
    }

    /**
     * Parse configured comma-separated staff WhatsApp alert numbers into E.164 format.
     *
     * @return list<string>
     */
    public function parsedAdminAlertPhones(): array
    {
        $raw = trim((string) ($this->admin_alert_phones ?? ''));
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

    /**
     * Evaluate whether the given instant (or now) falls inside this account's configured business hours.
     */
    public function isWithinBusinessHours(?Carbon $at = null): bool
    {
        $cfg = is_array($this->business_hours_json) ? $this->business_hours_json : [];
        if (empty($cfg['enabled'])) {
            return true;
        }

        $tz = trim((string) ($this->timezone ?: 'Asia/Dubai'));
        try {
            $local = ($at ? $at->copy() : Carbon::now())->timezone($tz);
        } catch (\Throwable) {
            $local = ($at ? $at->copy() : Carbon::now())->timezone('Asia/Dubai');
        }

        $days = array_map('intval', is_array($cfg['days'] ?? null) ? $cfg['days'] : [0, 1, 2, 3, 4, 5, 6]);
        if (! in_array((int) $local->dayOfWeek, $days, true)) {
            return false;
        }

        $start = trim((string) ($cfg['start'] ?? '08:00'));
        $end = trim((string) ($cfg['end'] ?? '22:00'));
        $currentHm = $local->format('H:i');

        if ($start <= $end) {
            return $currentHm >= $start && $currentHm <= $end;
        }

        // Overnight schedule (e.g. 18:00 -> 02:00)
        return $currentHm >= $start || $currentHm <= $end;
    }

    private function decryptSecret(?string $encrypted): ?string
    {
        if (! is_string($encrypted) || trim($encrypted) === '') {
            return null;
        }

        try {
            $val = Crypt::decryptString($encrypted);

            return $val !== '' ? $val : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
