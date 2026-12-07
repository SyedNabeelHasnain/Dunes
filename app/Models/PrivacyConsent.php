<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrivacyConsent extends Model
{
    public const MARKETING_RECEIPT_COOKIE = '__Host-ddt_marketing_receipt_v1';

    public const COOKIE_LIFETIME_MINUTES = 60 * 24 * 180;

    protected $table = 'privacy_consents';

    protected $fillable = [
        'consent_id',
        'marketing_receipt_hash',
        'session_id',
        'ip_hash',
        'locale',
        'necessary',
        'analytics',
        'marketing',
        'functional',
        'consent_version',
        'action',
        'page_url',
        'user_agent',
        'consented_at',
    ];

    protected $hidden = ['marketing_receipt_hash'];

    protected $casts = [
        'necessary' => 'boolean',
        'analytics' => 'boolean',
        'marketing' => 'boolean',
        'functional' => 'boolean',
        'consented_at' => 'datetime',
    ];

    public static function policyVersion(): string
    {
        return trim((string) Setting::getVal('privacy_consent_version', '1.0')) ?: '1.0';
    }

    public static function latestReceiptDecision(?string $receipt): ?self
    {
        if ($receipt === null || ! preg_match('/\A[a-f0-9]{64}\z/', $receipt)) {
            return null;
        }

        return static::query()->where('marketing_receipt_hash', hash('sha256', $receipt))->latest('id')->first();
    }

    public function permitsMarketing(): bool
    {
        return $this->marketing_receipt_hash !== null
            && $this->marketing
            && in_array($this->action, ['accept_all', 'custom'], true)
            && $this->consented_at?->gte(now()->subMinutes(self::COOKIE_LIFETIME_MINUTES))
            && $this->consent_version === self::policyVersion();
    }

    public static function isCurrentMarketingDecision(int $recordId): bool
    {
        $decision = static::find($recordId);
        if (! $decision?->permitsMarketing()) {
            return false;
        }

        // A later choice supersedes the original consent used to authorize the event.
        return ! static::where('marketing_receipt_hash', $decision->marketing_receipt_hash)
            ->where('id', '>', $recordId)
            ->exists();
    }
}
