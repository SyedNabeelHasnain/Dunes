<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class GoogleAdsCustomerMatchConnection extends Model
{
    protected $table = 'google_ads_customer_match_connections';

    protected $fillable = [
        'name',
        'google_ads_customer_id',
        'google_ads_account_name',
        'login_customer_id',
        'audience_list_name',
        'product_destination_id',
        'sync_mode',
        'feed_slug',
        'basic_auth_username',
        'basic_auth_password_encrypted',
        'restrict_to_google_cidrs',
        'csv_template',
        'csv_format',
        'filters_json',
        'default_ad_user_data_consent',
        'default_ad_personalization_consent',
        'membership_lifespan_days',
        'api_auth_type',
        'oauth_client_id',
        'oauth_client_secret_encrypted',
        'oauth_refresh_token_encrypted',
        'service_account_json_encrypted',
        'auto_sync_enabled',
        'sync_frequency',
        'auto_push_removals',
        'is_active',
        'last_pulled_at',
        'last_pulled_ip',
        'last_pulled_from_google_cidr',
        'last_pushed_at',
        'last_request_id',
        'last_sync_status',
        'last_sync_message',
        'last_synced_count',
        'last_email_count',
        'last_phone_count',
        'last_both_count',
        'last_payload_hash',
        'total_pull_count',
        'total_push_count',
        'created_by',
    ];

    protected $hidden = [
        'basic_auth_password_encrypted',
        'oauth_client_secret_encrypted',
        'oauth_refresh_token_encrypted',
        'service_account_json_encrypted',
    ];

    protected $casts = [
        'restrict_to_google_cidrs' => 'boolean',
        'filters_json' => 'array',
        'membership_lifespan_days' => 'integer',
        'auto_sync_enabled' => 'boolean',
        'auto_push_removals' => 'boolean',
        'is_active' => 'boolean',
        'last_pulled_at' => 'datetime',
        'last_pulled_from_google_cidr' => 'boolean',
        'last_pushed_at' => 'datetime',
        'last_synced_count' => 'integer',
        'last_email_count' => 'integer',
        'last_phone_count' => 'integer',
        'last_both_count' => 'integer',
        'total_pull_count' => 'integer',
        'total_push_count' => 'integer',
        'created_by' => 'integer',
    ];

    public function syncLogs(): HasMany
    {
        return $this->hasMany(GoogleAdsCustomerMatchSyncLog::class, 'connection_id')->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * Normalize a Google Ads Customer ID (e.g. "239-224-5533") to 10 bare digits ("2392245533").
     */
    public static function normalizeAccountId(?string $raw): string
    {
        return preg_replace('/\D+/', '', (string) $raw) ?? '';
    }

    /**
     * Format a 10-digit Google Ads Customer ID cleanly as XXX-XXX-XXXX.
     */
    public static function formatAccountId(?string $raw): string
    {
        $digits = self::normalizeAccountId($raw);
        if (strlen($digits) === 10) {
            return substr($digits, 0, 3).'-'.substr($digits, 3, 3).'-'.substr($digits, 6, 4);
        }

        return trim((string) $raw);
    }

    public function normalizedCustomerId(): string
    {
        return self::normalizeAccountId($this->google_ads_customer_id);
    }

    public function formattedCustomerId(): string
    {
        return self::formatAccountId($this->google_ads_customer_id);
    }

    public function normalizedLoginCustomerId(): string
    {
        return self::normalizeAccountId($this->login_customer_id);
    }

    public static function generateFeedSlug(?string $customerId = null): string
    {
        $digits = self::normalizeAccountId($customerId) ?: 'ads';

        return 'ddt-cm-'.$digits.'-'.strtolower(Str::random(20));
    }

    public static function generateBasicAuthPassword(): string
    {
        return Str::random(36);
    }

    public function feedUrl(): string
    {
        $url = route('feeds.google-ads.customer-match', ['feedSlug' => $this->feed_slug]);

        if (app()->environment('production') && str_starts_with($url, 'http://')) {
            return 'https://'.substr($url, 7);
        }

        return $url;
    }

    public function setBasicAuthPassword(#[\SensitiveParameter] string $plainPassword): void
    {
        $this->basic_auth_password_encrypted = Crypt::encryptString($plainPassword);
    }

    public function getBasicAuthPassword(): ?string
    {
        return $this->decryptValue($this->basic_auth_password_encrypted);
    }

    public function setOauthClientSecret(#[\SensitiveParameter] ?string $secret): void
    {
        $this->oauth_client_secret_encrypted = ($secret !== null && trim($secret) !== '')
            ? Crypt::encryptString(trim($secret))
            : null;
    }

    public function getOauthClientSecret(): ?string
    {
        return $this->decryptValue($this->oauth_client_secret_encrypted);
    }

    public function setOauthRefreshToken(#[\SensitiveParameter] ?string $token): void
    {
        $this->oauth_refresh_token_encrypted = ($token !== null && trim($token) !== '')
            ? Crypt::encryptString(trim($token))
            : null;
    }

    public function getOauthRefreshToken(): ?string
    {
        return $this->decryptValue($this->oauth_refresh_token_encrypted);
    }

    public function setServiceAccountJson(#[\SensitiveParameter] ?string $json): void
    {
        $this->service_account_json_encrypted = ($json !== null && trim($json) !== '')
            ? Crypt::encryptString(trim($json))
            : null;
    }

    public function getServiceAccountJson(): ?string
    {
        return $this->decryptValue($this->service_account_json_encrypted);
    }

    public function hasHttpsPullEnabled(): bool
    {
        return in_array($this->sync_mode, ['https_pull', 'hybrid'], true);
    }

    public function hasApiPushEnabled(): bool
    {
        return in_array($this->sync_mode, ['api_push', 'hybrid'], true);
    }

    public function hasApiCredentialsConfigured(): bool
    {
        if (trim((string) $this->product_destination_id) === '' || $this->normalizedCustomerId() === '') {
            return false;
        }

        if ($this->api_auth_type === 'oauth_refresh') {
            return trim((string) $this->oauth_client_id) !== ''
                && $this->getOauthClientSecret() !== null
                && $this->getOauthRefreshToken() !== null;
        }

        if ($this->api_auth_type === 'service_account') {
            $raw = $this->getServiceAccountJson();
            if ($raw === null) {
                return false;
            }
            $decoded = json_decode($raw, true);

            return is_array($decoded)
                && ! empty($decoded['client_email'])
                && ! empty($decoded['private_key']);
        }

        return false;
    }

    protected function decryptValue(?string $cipherText): ?string
    {
        if ($cipherText === null || trim($cipherText) === '') {
            return null;
        }

        try {
            return Crypt::decryptString($cipherText);
        } catch (\Throwable) {
            return null;
        }
    }
}
