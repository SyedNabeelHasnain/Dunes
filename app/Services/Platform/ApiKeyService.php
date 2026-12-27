<?php

namespace App\Services\Platform;

use App\Models\ApiKey;
use Carbon\Carbon;
use Illuminate\Support\Str;

class ApiKeyService
{
    public const AVAILABLE_SCOPES = [
        'octo:read',
        'octo:write',
        'mcp:read',
        'webhooks:manage',
        '*',
    ];

    /**
     * Issue a new scoped API key. Plaintext key is returned ONCE and never persisted.
     *
     * @param  array<int, string>  $scopes
     * @return array{model: ApiKey, plain_text_key: string}
     */
    public function issueKey(
        string $name,
        array $scopes = ['octo:read'],
        ?int $partnerId = null,
        ?int $createdBy = null,
        ?string $expiresAt = null,
        int $rateLimit = 60
    ): array {
        $plainKey = 'ddt_live_'.Str::random(40);
        $keyPrefix = substr($plainKey, 0, 14);
        $keyHash = hash('sha256', $plainKey);

        $cleanScopes = array_values(array_unique(array_filter(
            array_map(static fn ($s): string => trim((string) $s), $scopes),
            static fn (string $s): bool => $s !== ''
        )));

        if ($cleanScopes === []) {
            $cleanScopes = ['octo:read'];
        }

        $parsedExpiry = null;
        if ($expiresAt !== null && trim($expiresAt) !== '') {
            $parsedExpiry = Carbon::parse($expiresAt);
        }

        $clampedRateLimit = max(1, min(10000, $rateLimit));

        $apiKey = ApiKey::create([
            'name' => trim($name),
            'key_prefix' => $keyPrefix,
            'key_hash' => $keyHash,
            'scopes' => $cleanScopes,
            'rate_limit_per_minute' => $clampedRateLimit,
            'partner_id' => $partnerId,
            'expires_at' => $parsedExpiry,
            'is_active' => true,
            'created_by' => $createdBy,
        ]);

        return [
            'model' => $apiKey,
            'plain_text_key' => $plainKey,
        ];
    }

    /**
     * Authenticate an Authorization: Bearer <token> header and verify required scope.
     */
    public function authenticateBearer(?string $authorizationHeader, string $requiredScope): ?ApiKey
    {
        if ($authorizationHeader === null) {
            return null;
        }

        $trimmed = trim($authorizationHeader);
        if ($trimmed === '' || ! preg_match('/^Bearer\s+(\S+)$/i', $trimmed, $matches)) {
            return null;
        }

        $plainToken = trim($matches[1]);
        if ($plainToken === '' || strlen($plainToken) > 256) {
            return null;
        }

        $keyHash = hash('sha256', $plainToken);

        /** @var ApiKey|null $apiKey */
        $apiKey = ApiKey::where('key_hash', $keyHash)->first();
        if (! $apiKey) {
            return null;
        }

        if (! $apiKey->is_active) {
            return null;
        }

        if ($apiKey->expires_at !== null && $apiKey->expires_at->isPast()) {
            return null;
        }

        if (! $apiKey->hasScope($requiredScope)) {
            return null;
        }

        $apiKey->forceFill(['last_used_at' => now()])->saveQuietly();

        return $apiKey;
    }

    /**
     * Revoke an active API key immediately.
     */
    public function revokeKey(ApiKey $apiKey): ApiKey
    {
        $apiKey->update(['is_active' => false]);

        return $apiKey;
    }
}
