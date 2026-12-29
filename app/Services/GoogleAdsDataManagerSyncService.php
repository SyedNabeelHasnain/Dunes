<?php

namespace App\Services;

use App\Models\GoogleAdsCustomerMatchConnection;
use App\Models\GoogleAdsCustomerMatchSyncLog;
use App\Models\Setting;
use App\Services\Security\SafeUrlValidator;
use App\Support\SchemaCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Google Ads Customer Match Automated Data Source & Sync Engine.
 *
 * Supports:
 *  1. Google Ads Data Manager Native `HTTPS` Scheduled Pull Data Sources
 *     (RFC 7617 HTTP Basic Auth, UTF-8 without BOM `.csv`, 27 official Google Data Manager IPv4 CIDRs,
 *      Smart-Hash plain or pre-hashed SHA-256 schemas, real-time transitive deduplication).
 *  2. Google Data Manager API v1 Direct Push (`datamanager.googleapis.com/v1/audienceMembers:ingest`,
 *     `audienceMembers:remove`, and `requestStatus:retrieve`) via OAuth 2.0 Refresh Token or
 *     Google Cloud Service Account RS256 JWT assertion (scope `https://www.googleapis.com/auth/datamanager`).
 */
class GoogleAdsDataManagerSyncService
{
    public const DATA_MANAGER_SCOPE = 'https://www.googleapis.com/auth/datamanager';

    public const OAUTH_TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';

    public const INGEST_ENDPOINT = 'https://datamanager.googleapis.com/v1/audienceMembers:ingest';

    public const REMOVE_ENDPOINT = 'https://datamanager.googleapis.com/v1/audienceMembers:remove';

    public const STATUS_ENDPOINT = 'https://datamanager.googleapis.com/v1/requestStatus:retrieve';

    public const MAX_MEMBERS_PER_INGEST_BATCH = 10000;

    public const MAX_IDENTIFIERS_PER_MEMBER = 10;

    public const VALID_SYNC_MODES = ['https_pull', 'api_push', 'hybrid'];

    public const VALID_API_AUTH_TYPES = ['none', 'oauth_refresh', 'service_account'];

    public const VALID_FREQUENCIES = ['hourly', 'every_6_hours', 'daily', 'weekly', 'manual'];

    public const VALID_CONSENT_ENUMS = [
        'CONSENT_GRANTED',
        'CONSENT_DENIED',
        'CONSENT_STATUS_UNSPECIFIED',
    ];

    public const DEFAULT_HTTPS_CSV_TEMPLATE = 'data_manager_9col_ip';

    /**
     * All 27 official IPv4 CIDR ranges used by Google Ads Data Manager ("Use HTTPS as a data source").
     *
     * @var list<string>
     */
    public const GOOGLE_DATA_MANAGER_CIDRS = [
        '34.53.2.0/24',
        '35.243.33.0/24',
        '35.243.34.0/24',
        '34.13.69.0/24',
        '35.192.242.0/24',
        '35.192.243.0/24',
        '34.23.130.0/24',
        '34.26.145.0/24',
        '34.26.146.0/24',
        '34.186.157.0/24',
        '34.186.156.0/24',
        '34.186.158.0/24',
        '34.22.33.0/24',
        '34.22.32.0/24',
        '34.22.34.0/24',
        '34.186.12.0/24',
        '34.186.11.0/24',
        '34.186.28.0/24',
        '34.186.76.0/24',
        '34.186.73.0/24',
        '34.186.77.0/24',
        '34.127.175.0/24',
        '34.127.174.0/24',
        '34.152.116.0/24',
        '34.127.156.0/24',
        '34.127.158.0/24',
        '34.127.157.0/24',
    ];

    public function __construct(
        protected GoogleAdsCustomerMatchService $customerMatch,
    ) {}

    /**
     * Check whether an IPv4 address belongs to one of Google Ads Data Manager's 27 official CIDR ranges.
     */
    public static function isGoogleDataManagerIp(?string $ip): bool
    {
        $clean = trim((string) $ip);
        if ($clean === '' || ! filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return false;
        }

        $ipLong = ip2long($clean);
        if ($ipLong === false) {
            return false;
        }

        foreach (self::GOOGLE_DATA_MANAGER_CIDRS as $cidr) {
            [$subnet, $bits] = explode('/', $cidr, 2);
            $subnetLong = ip2long($subnet);
            $maskBits = (int) $bits;
            if ($subnetLong === false || $maskBits < 0 || $maskBits > 32) {
                continue;
            }
            $mask = $maskBits === 0 ? 0 : (-1 << (32 - $maskBits));
            if (($ipLong & $mask) === ($subnetLong & $mask)) {
                return true;
            }
        }

        return false;
    }

    /**
     * One-time automatic provisioning of the primary Dunes Discovery Tourism LLC (239-224-5533)
     * HTTPS Data Source Connection so the admin has an immediate ready-to-connect feed.
     */
    public function ensureDefaultConnectionSeeded(?int $actorId = null): ?GoogleAdsCustomerMatchConnection
    {
        if (! SchemaCache::hasTable('google_ads_customer_match_connections')) {
            return null;
        }

        try {
            if (GoogleAdsCustomerMatchConnection::query()->exists()) {
                return null;
            }

            if (SchemaCache::hasTable('settings')) {
                $alreadySeeded = Setting::getVal('customer_match_default_2392245533_seeded', '0');
                if ((string) $alreadySeeded === '1') {
                    return null;
                }
            }

            $conn = new GoogleAdsCustomerMatchConnection([
                'name' => 'Primary Customer List — All Bookings, Drafts & WhatsApp Leads',
                'google_ads_customer_id' => '239-224-5533',
                'google_ads_account_name' => 'Dunes Discovery Tourism LLC',
                'audience_list_name' => 'DDT - All Bookings & WhatsApp Leads (Auto-Sync)',
                'sync_mode' => 'https_pull',
                'feed_slug' => GoogleAdsCustomerMatchConnection::generateFeedSlug('239-224-5533'),
                'basic_auth_username' => 'ddt_gads_2392245533',
                'restrict_to_google_cidrs' => false,
                'csv_template' => self::DEFAULT_HTTPS_CSV_TEMPLATE,
                'csv_format' => 'plain',
                'filters_json' => [
                    'sources' => ['booking', 'incomplete_booking', 'whatsapp_lead'],
                    'booking_statuses' => [],
                    'whatsapp_statuses' => [],
                    'identifier_mode' => 'any',
                    'tour_id' => null,
                    'exclude_test_and_internal' => true,
                    'respect_suppressions' => true,
                    'exclude_eea' => false,
                    'only_gclid' => false,
                ],
                'default_ad_user_data_consent' => 'CONSENT_GRANTED',
                'default_ad_personalization_consent' => 'CONSENT_GRANTED',
                'membership_lifespan_days' => 540,
                'api_auth_type' => 'none',
                'auto_sync_enabled' => true,
                'sync_frequency' => 'daily',
                'auto_push_removals' => true,
                'is_active' => true,
                'last_sync_status' => 'ready',
                'last_sync_message' => 'HTTPS Data Source endpoint ready for Google Ads Data Manager connection.',
                'created_by' => $actorId,
            ]);
            $conn->setBasicAuthPassword(GoogleAdsCustomerMatchConnection::generateBasicAuthPassword());
            $conn->save();

            if (SchemaCache::hasTable('settings')) {
                Setting::updateOrCreate(
                    ['setting_key' => 'customer_match_default_2392245533_seeded'],
                    ['setting_value' => '1']
                );
            }

            return $conn;
        } catch (\Throwable $e) {
            Log::warning('GoogleAdsDataManagerSyncService default connection bootstrap skipped', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Extract HTTP Basic Auth credentials reliably across Apache, LiteSpeed, FastCGI, and PHP-FPM.
     *
     * @return array{username: ?string, password: ?string}
     */
    public function extractBasicAuthCredentials(Request $request): array
    {
        $user = $request->getUser();
        $pass = $request->getPassword();
        if ($user !== null && $pass !== null) {
            return ['username' => $user, 'password' => $pass];
        }

        $serverUser = $request->server('PHP_AUTH_USER');
        $serverPass = $request->server('PHP_AUTH_PW');
        if (is_string($serverUser) && is_string($serverPass)) {
            return ['username' => $serverUser, 'password' => $serverPass];
        }

        $authHeaders = [
            $request->header('Authorization'),
            $request->server('HTTP_AUTHORIZATION'),
            $request->server('REDIRECT_HTTP_AUTHORIZATION'),
        ];

        foreach ($authHeaders as $rawHeader) {
            if (! is_string($rawHeader) || trim($rawHeader) === '') {
                continue;
            }
            if (preg_match('/^Basic\s+([A-Za-z0-9+\/=]+)$/i', trim($rawHeader), $m)) {
                $decoded = base64_decode($m[1], true);
                if (is_string($decoded) && str_contains($decoded, ':')) {
                    [$u, $p] = explode(':', $decoded, 2);

                    return ['username' => $u, 'password' => $p];
                }
            }
        }

        return ['username' => null, 'password' => null];
    }

    /**
     * Timing-safe verification of HTTP Basic Auth username and password for a connection.
     */
    public function verifyBasicAuth(
        GoogleAdsCustomerMatchConnection $connection,
        ?string $providedUser,
        #[\SensitiveParameter] ?string $providedPass
    ): bool {
        if ($providedUser === null || $providedPass === null) {
            return false;
        }

        $expectedUser = (string) $connection->basic_auth_username;
        $expectedPass = $connection->getBasicAuthPassword();

        if ($expectedUser === '' || $expectedPass === null || $expectedPass === '') {
            return false;
        }

        $hmacKey = (string) config('app.key', 'dunes-cm-basic-auth-hmac');
        $userOk = hash_equals(hash_hmac('sha256', $expectedUser, $hmacKey), hash_hmac('sha256', $providedUser, $hmacKey));
        $passOk = hash_equals(hash_hmac('sha256', $expectedPass, $hmacKey), hash_hmac('sha256', $providedPass, $hmacKey));

        return $userOk && $passOk;
    }

    /**
     * Build the real-time deduplicated audience & exact UTF-8 (no BOM) CSV payload for a connection.
     *
     * @return array{
     *   csv: string,
     *   sha256: string,
     *   byte_length: int,
     *   headers: list<string>,
     *   sample_rows: list<list<string>>,
     *   contacts: list<array<string, mixed>>,
     *   stats: array<string, mixed>,
     *   csv_stats: array{exported_count: int, email_count: int, phone_count: int, both_count: int, ip_count: int}
     * }
     */
    public function buildConnectionFeedPayload(GoogleAdsCustomerMatchConnection $connection): array
    {
        $filters = is_array($connection->filters_json) ? $connection->filters_json : [];
        $audience = $this->customerMatch->buildAudience($filters);

        $template = in_array($connection->csv_template, GoogleAdsCustomerMatchService::VALID_TEMPLATES, true)
            ? $connection->csv_template
            : self::DEFAULT_HTTPS_CSV_TEMPLATE;
        $format = in_array($connection->csv_format, GoogleAdsCustomerMatchService::VALID_FORMATS, true)
            ? $connection->csv_format
            : 'plain';

        $csvData = $this->customerMatch->buildCsvDataset(
            $audience['contacts'],
            $template,
            $format,
            [
                'ad_user_data' => $connection->default_ad_user_data_consent ?: 'CONSENT_GRANTED',
                'ad_personalization' => $connection->default_ad_personalization_consent ?: 'CONSENT_GRANTED',
            ]
        );

        $csv = $this->customerMatch->renderCsvString($csvData['headers'], $csvData['rows']);
        $sha256 = hash('sha256', $csv);

        return [
            'csv' => $csv,
            'sha256' => $sha256,
            'byte_length' => strlen($csv),
            'headers' => $csvData['headers'],
            'sample_rows' => array_slice($csvData['rows'], 0, 10),
            'contacts' => $audience['contacts'],
            'stats' => $audience['stats'],
            'csv_stats' => [
                'exported_count' => $csvData['exported_count'],
                'email_count' => $csvData['email_count'],
                'phone_count' => $csvData['phone_count'],
                'both_count' => $csvData['both_count'],
                'ip_count' => $csvData['ip_count'] ?? 0,
            ],
        ];
    }

    /**
     * Warm connection telemetry counters & snapshot hash so CMS shows up-to-the-minute counts
     * ahead of Google Ads Data Manager scheduled HTTPS pulls.
     *
     * @return array<string, mixed>
     */
    public function warmConnectionSnapshot(GoogleAdsCustomerMatchConnection $connection, ?int $actorId = null): array
    {
        $started = microtime(true);
        $payload = $this->buildConnectionFeedPayload($connection);
        $durationMs = (int) max(1, round((microtime(true) - $started) * 1000));

        $connection->update([
            'last_synced_count' => $payload['csv_stats']['exported_count'],
            'last_email_count' => $payload['csv_stats']['email_count'],
            'last_phone_count' => $payload['csv_stats']['phone_count'],
            'last_both_count' => $payload['csv_stats']['both_count'],
            'last_payload_hash' => $payload['sha256'],
        ]);

        Cache::put('gads_cm_snapshot_meta_'.$connection->id, [
            'sha256' => $payload['sha256'],
            'exported_count' => $payload['csv_stats']['exported_count'],
            'warmed_at' => now()->toIso8601String(),
        ], 7200);

        $this->recordSyncLog($connection, [
            'direction' => 'https_test',
            'status' => 'success',
            'http_status' => 200,
            'records_total' => $payload['csv_stats']['exported_count'],
            'email_count' => $payload['csv_stats']['email_count'],
            'phone_count' => $payload['csv_stats']['phone_count'],
            'both_count' => $payload['csv_stats']['both_count'],
            'duplicates_merged' => (int) ($payload['stats']['duplicates_merged'] ?? 0),
            'excluded_count' => (int) ($payload['stats']['excluded_count'] ?? 0),
            'payload_sha256' => $payload['sha256'],
            'duration_ms' => $durationMs,
            'message' => "Verified HTTPS CSV feed ({$payload['csv_stats']['exported_count']} unique deduplicated contacts).",
            'triggered_by' => $actorId,
        ]);

        return $payload;
    }

    /**
     * Build verified Google Data Manager API v1 `AudienceMember` objects (up to 10 identifiers per member).
     *
     * Strictly omits partial `AddressInfo` blocks when `postalCode` (`zip`) is missing so UAE/GCC guests
     * without postal codes never trigger Data Manager API v1 fast-fail address rejections.
     *
     * @param  list<array<string, mixed>>  $contacts
     * @return list<array<string, mixed>>
     */
    public function buildDataManagerApiMembers(
        array $contacts,
        GoogleAdsCustomerMatchConnection $connection,
        bool $includeConsent = true
    ): array {
        $adUserData = in_array($connection->default_ad_user_data_consent, self::VALID_CONSENT_ENUMS, true)
            ? $connection->default_ad_user_data_consent
            : 'CONSENT_GRANTED';
        $adPersonalization = in_array($connection->default_ad_personalization_consent, self::VALID_CONSENT_ENUMS, true)
            ? $connection->default_ad_personalization_consent
            : 'CONSENT_GRANTED';

        $members = [];

        foreach ($contacts as $contact) {
            $identifiers = [];

            $emailHashes = ! empty($contact['emails_sha256']) && is_array($contact['emails_sha256'])
                ? $contact['emails_sha256']
                : (! empty($contact['email_sha256']) ? [$contact['email_sha256']] : []);

            foreach ($emailHashes as $eHash) {
                $eHashStr = strtolower(trim((string) $eHash));
                if (preg_match('/\A[a-f0-9]{64}\z/', $eHashStr) && count($identifiers) < self::MAX_IDENTIFIERS_PER_MEMBER) {
                    $identifiers[] = ['emailAddress' => $eHashStr];
                }
            }

            $phoneHashes = ! empty($contact['phones_sha256']) && is_array($contact['phones_sha256'])
                ? $contact['phones_sha256']
                : (! empty($contact['phone_sha256']) ? [$contact['phone_sha256']] : []);

            foreach ($phoneHashes as $pHash) {
                $pHashStr = strtolower(trim((string) $pHash));
                if (preg_match('/\A[a-f0-9]{64}\z/', $pHashStr) && count($identifiers) < self::MAX_IDENTIFIERS_PER_MEMBER) {
                    $identifiers[] = ['phoneNumber' => $pHashStr];
                }
            }

            // Include structured AddressInfo ONLY when ALL 4 mandatory Data Manager API v1 fields exist
            $givenHash = strtolower(trim((string) ($contact['first_name_sha256'] ?? '')));
            $familyHash = strtolower(trim((string) ($contact['last_name_sha256'] ?? '')));
            $regionCode = strtoupper(trim((string) ($contact['country'] ?? '')));
            $postalCode = trim((string) ($contact['zip'] ?? ''));

            if (
                preg_match('/\A[a-f0-9]{64}\z/', $givenHash)
                && preg_match('/\A[a-f0-9]{64}\z/', $familyHash)
                && preg_match('/\A[A-Z]{2}\z/', $regionCode)
                && $postalCode !== ''
                && count($identifiers) < self::MAX_IDENTIFIERS_PER_MEMBER
            ) {
                $identifiers[] = [
                    'address' => [
                        'givenName' => $givenHash,
                        'familyName' => $familyHash,
                        'regionCode' => $regionCode,
                        'postalCode' => $postalCode,
                    ],
                ];
            }

            if ($identifiers === []) {
                continue;
            }

            $ipDataEntries = [];
            if (! $this->customerMatch->isIpMatchingRestrictedCountry($regionCode !== '' ? $regionCode : null)) {
                $candidateWindows = ! empty($contact['ip_windows']) && is_array($contact['ip_windows'])
                    ? $contact['ip_windows']
                    : (! empty($contact['ip_address']) ? [[
                        'ip_address' => $contact['ip_address'],
                        'first_timestamp' => $contact['first_ip_timestamp'] ?? null,
                        'last_timestamp' => $contact['last_ip_timestamp'] ?? null,
                    ]] : []);

                foreach ($candidateWindows as $win) {
                    $cleanIp = $this->customerMatch->normalizePublicIp((string) ($win['ip_address'] ?? ''));
                    if ($cleanIp === null) {
                        continue;
                    }
                    $ipEntry = ['ipAddress' => $cleanIp];
                    $startTs = $this->customerMatch->normalizeInteractionTimestamp($win['first_timestamp'] ?? null);
                    $endTs = $this->customerMatch->normalizeInteractionTimestamp($win['last_timestamp'] ?? null);
                    if ($startTs !== null && $endTs !== null && strcmp($startTs, $endTs) > 0) {
                        [$startTs, $endTs] = [$endTs, $startTs];
                    }
                    if ($startTs !== null) {
                        $ipEntry['observeStartTime'] = $startTs;
                    }
                    if ($endTs !== null) {
                        $ipEntry['observeEndTime'] = $endTs;
                    }
                    $ipDataEntries[] = $ipEntry;
                }
            }

            $member = $ipDataEntries !== []
                ? [
                    'compositeData' => [
                        'userData' => [
                            'userIdentifiers' => $identifiers,
                        ],
                        'ipData' => $ipDataEntries,
                    ],
                ]
                : [
                    'userData' => [
                        'userIdentifiers' => $identifiers,
                    ],
                ];

            if ($includeConsent) {
                $member['consent'] = [
                    'adUserData' => $adUserData,
                    'adPersonalization' => $adPersonalization,
                ];
            }

            $members[] = $member;
        }

        return $members;
    }

    /**
     * Build the verified Google Data Manager API v1 `Destination` object for a connection.
     *
     * @return array<string, mixed>
     */
    public function buildDestinationObject(GoogleAdsCustomerMatchConnection $connection): array
    {
        $operatingId = $connection->normalizedCustomerId();
        $destinationId = trim((string) $connection->product_destination_id);

        if ($operatingId === '' || $destinationId === '') {
            throw new RuntimeException('Google Ads Customer ID and Target Audience / UserList ID (productDestinationId) are required for Direct API Push.');
        }

        $dest = [
            'operatingAccount' => [
                'accountType' => 'GOOGLE_ADS',
                'accountId' => $operatingId,
            ],
            'productDestinationId' => $destinationId,
        ];

        $loginId = $connection->normalizedLoginCustomerId();
        if ($loginId !== '' && $loginId !== $operatingId) {
            $dest['loginAccount'] = [
                'accountType' => 'GOOGLE_ADS',
                'accountId' => $loginId,
            ];
        }

        return $dest;
    }

    /**
     * Push deduplicated Customer Match audience directly to Google Data Manager API v1 (`audienceMembers:ingest`).
     *
     * @return array{
     *   success: bool,
     *   validate_only: bool,
     *   members_pushed: int,
     *   batches_sent: int,
     *   request_ids: list<string>,
     *   warnings: list<mixed>,
     *   message: string
     * }
     */
    public function pushAudienceToGoogle(
        GoogleAdsCustomerMatchConnection $connection,
        bool $validateOnly = false,
        ?int $actorId = null
    ): array {
        $started = microtime(true);
        $direction = $validateOnly ? 'api_validate' : 'api_ingest';

        try {
            if (! $connection->hasApiCredentialsConfigured()) {
                throw new RuntimeException('Direct API Push requires a Target Audience / UserList ID and valid OAuth 2.0 or Service Account credentials.');
            }

            $destination = $this->buildDestinationObject($connection);
            $audience = $this->customerMatch->buildAudience(is_array($connection->filters_json) ? $connection->filters_json : []);
            $members = $this->buildDataManagerApiMembers($audience['contacts'], $connection, true);

            if ($members === []) {
                throw new RuntimeException('Zero eligible Customer Match contacts matched this connection\'s filters.');
            }

            $accessToken = $this->obtainDataManagerAccessToken($connection);

            $adUserData = in_array($connection->default_ad_user_data_consent, self::VALID_CONSENT_ENUMS, true)
                ? $connection->default_ad_user_data_consent
                : 'CONSENT_GRANTED';
            $adPersonalization = in_array($connection->default_ad_personalization_consent, self::VALID_CONSENT_ENUMS, true)
                ? $connection->default_ad_personalization_consent
                : 'CONSENT_GRANTED';

            $chunks = array_chunk($members, self::MAX_MEMBERS_PER_INGEST_BATCH);
            $requestIds = [];
            $warnings = [];
            $lastHttpStatus = 200;

            foreach ($chunks as $batchMembers) {
                $body = [
                    'destinations' => [$destination],
                    'audienceMembers' => $batchMembers,
                    'consent' => [
                        'adUserData' => $adUserData,
                        'adPersonalization' => $adPersonalization,
                    ],
                    'encoding' => 'HEX',
                    'termsOfService' => [
                        'customerMatchTermsOfServiceStatus' => 'ACCEPTED',
                    ],
                    'validateOnly' => $validateOnly,
                ];

                $response = SafeUrlValidator::httpClient(30, 8)
                    ->withToken($accessToken)
                    ->acceptJson()
                    ->asJson()
                    ->post(self::INGEST_ENDPOINT, $body);

                $lastHttpStatus = $response->status();

                if (! $response->successful()) {
                    $errJson = $response->json();
                    $apiMsg = is_array($errJson['error'] ?? null)
                        ? (string) ($errJson['error']['message'] ?? ('HTTP '.$lastHttpStatus))
                        : ('Google Data Manager API returned HTTP '.$lastHttpStatus);

                    throw new RuntimeException($apiMsg, $lastHttpStatus);
                }

                $respData = $response->json() ?? [];
                if (! empty($respData['requestId'])) {
                    $requestIds[] = (string) $respData['requestId'];
                }
                if (! empty($respData['fieldWarnings']) && is_array($respData['fieldWarnings'])) {
                    $warnings = array_merge($warnings, $respData['fieldWarnings']);
                }
            }

            $durationMs = (int) max(1, round((microtime(true) - $started) * 1000));
            $latestReqId = $requestIds !== [] ? mb_substr((string) end($requestIds), 0, 140) : null;
            $payloadHash = hash('sha256', json_encode(array_column($audience['contacts'], 'email_sha256')).'|'.json_encode(array_column($audience['contacts'], 'phone_sha256')));

            $msg = $validateOnly
                ? sprintf('Google Data Manager API dry-run validation succeeded (%d unique members, %d batch(es)).', count($members), count($chunks))
                : sprintf('Synced %d unique Customer Match members to Google Ads %s (Audience %s)%s.',
                    count($members),
                    $connection->formattedCustomerId(),
                    $connection->product_destination_id,
                    $latestReqId ? " · requestId: {$latestReqId}" : ''
                );

            $updates = [
                'last_sync_status' => $warnings === [] ? 'healthy' : 'warning',
                'last_sync_message' => mb_substr($msg, 0, 490),
                'last_synced_count' => count($members),
                'last_email_count' => (int) ($audience['stats']['with_email_count'] ?? 0),
                'last_phone_count' => (int) ($audience['stats']['with_phone_count'] ?? 0),
                'last_both_count' => (int) ($audience['stats']['both_count'] ?? 0),
                'last_payload_hash' => $payloadHash,
            ];
            if (! $validateOnly) {
                $updates['last_pushed_at'] = now();
                $updates['total_push_count'] = ((int) $connection->total_push_count) + 1;
                if ($latestReqId !== null) {
                    $updates['last_request_id'] = $latestReqId;
                }
            }
            $connection->update($updates);

            $this->recordSyncLog($connection, [
                'direction' => $direction,
                'status' => 'success',
                'http_status' => $lastHttpStatus,
                'records_total' => count($members),
                'email_count' => (int) ($audience['stats']['with_email_count'] ?? 0),
                'phone_count' => (int) ($audience['stats']['with_phone_count'] ?? 0),
                'both_count' => (int) ($audience['stats']['both_count'] ?? 0),
                'duplicates_merged' => (int) ($audience['stats']['duplicates_merged'] ?? 0),
                'excluded_count' => (int) ($audience['stats']['excluded_count'] ?? 0),
                'batches_sent' => count($chunks),
                'google_request_id' => $latestReqId,
                'payload_sha256' => $payloadHash,
                'duration_ms' => $durationMs,
                'message' => mb_substr($msg, 0, 490),
                'diagnostics_json' => [
                    'request_ids' => $requestIds,
                    'field_warnings' => $warnings,
                    'validate_only' => $validateOnly,
                ],
                'triggered_by' => $actorId,
            ]);

            return [
                'success' => true,
                'validate_only' => $validateOnly,
                'members_pushed' => count($members),
                'batches_sent' => count($chunks),
                'request_ids' => $requestIds,
                'warnings' => $warnings,
                'message' => $msg,
            ];
        } catch (\Throwable $e) {
            $durationMs = (int) max(1, round((microtime(true) - $started) * 1000));
            $httpCode = ($e->getCode() >= 400 && $e->getCode() < 600) ? (int) $e->getCode() : 500;
            $safeMsg = mb_substr($this->redactSecrets($e->getMessage()), 0, 490);

            $connection->update([
                'last_sync_status' => $httpCode === 401 || $httpCode === 403 ? 'auth_failed' : 'error',
                'last_sync_message' => $safeMsg,
            ]);

            $this->recordSyncLog($connection, [
                'direction' => $direction,
                'status' => 'failed',
                'http_status' => $httpCode,
                'duration_ms' => $durationMs,
                'message' => $safeMsg,
                'triggered_by' => $actorId,
            ]);

            return [
                'success' => false,
                'validate_only' => $validateOnly,
                'members_pushed' => 0,
                'batches_sent' => 0,
                'request_ids' => [],
                'warnings' => [],
                'message' => $safeMsg,
            ];
        }
    }

    /**
     * Propagate opted-out / suppressed SHA-256 identifiers immediately to Google Data Manager API v1 (`audienceMembers:remove`).
     *
     * @param  list<string>  $emailHashes
     * @param  list<string>  $phoneHashes
     * @return array{success: bool, request_id: ?string, message: string}
     */
    public function pushSuppressionRemovalToGoogle(
        GoogleAdsCustomerMatchConnection $connection,
        array $emailHashes,
        array $phoneHashes,
        ?int $actorId = null
    ): array {
        $started = microtime(true);

        try {
            if (! $connection->hasApiCredentialsConfigured()) {
                return ['success' => false, 'request_id' => null, 'message' => 'API credentials not configured.'];
            }

            $identifiers = [];
            foreach ($emailHashes as $eh) {
                $clean = strtolower(trim((string) $eh));
                if (preg_match('/\A[a-f0-9]{64}\z/', $clean) && count($identifiers) < self::MAX_IDENTIFIERS_PER_MEMBER) {
                    $identifiers[] = ['emailAddress' => $clean];
                }
            }
            foreach ($phoneHashes as $ph) {
                $clean = strtolower(trim((string) $ph));
                if (preg_match('/\A[a-f0-9]{64}\z/', $clean) && count($identifiers) < self::MAX_IDENTIFIERS_PER_MEMBER) {
                    $identifiers[] = ['phoneNumber' => $clean];
                }
            }

            if ($identifiers === []) {
                return ['success' => false, 'request_id' => null, 'message' => 'No valid SHA-256 identifiers to remove.'];
            }

            $accessToken = $this->obtainDataManagerAccessToken($connection);
            $destination = $this->buildDestinationObject($connection);

            // Official Data Manager API v1 RemoveAudienceMembersRequest schema (no consent or termsOfService fields on :remove)
            $body = [
                'destinations' => [$destination],
                'audienceMembers' => [
                    [
                        'userData' => [
                            'userIdentifiers' => $identifiers,
                        ],
                    ],
                ],
                'encoding' => 'HEX',
                'validateOnly' => false,
            ];

            $response = SafeUrlValidator::httpClient(20, 6)
                ->withToken($accessToken)
                ->acceptJson()
                ->asJson()
                ->post(self::REMOVE_ENDPOINT, $body);

            if (! $response->successful()) {
                $errJson = $response->json();
                $apiMsg = is_array($errJson['error'] ?? null)
                    ? (string) ($errJson['error']['message'] ?? ('HTTP '.$response->status()))
                    : ('HTTP '.$response->status());
                throw new RuntimeException($apiMsg, $response->status());
            }

            $reqId = mb_substr(trim((string) (($response->json()['requestId'] ?? '') ?: '')), 0, 140);
            $durationMs = (int) max(1, round((microtime(true) - $started) * 1000));
            $msg = 'Removed suppressed contact from Google Ads Audience '.$connection->product_destination_id.($reqId !== '' ? " (requestId: {$reqId})" : '');

            $this->recordSyncLog($connection, [
                'direction' => 'api_remove',
                'status' => 'success',
                'http_status' => $response->status(),
                'records_total' => 1,
                'batches_sent' => 1,
                'google_request_id' => $reqId !== '' ? $reqId : null,
                'duration_ms' => $durationMs,
                'message' => mb_substr($msg, 0, 490),
                'triggered_by' => $actorId,
            ]);

            return ['success' => true, 'request_id' => $reqId !== '' ? $reqId : null, 'message' => $msg];
        } catch (\Throwable $e) {
            $durationMs = (int) max(1, round((microtime(true) - $started) * 1000));
            $safeMsg = mb_substr($this->redactSecrets($e->getMessage()), 0, 490);

            $this->recordSyncLog($connection, [
                'direction' => 'api_remove',
                'status' => 'failed',
                'http_status' => ($e->getCode() >= 400 && $e->getCode() < 600) ? (int) $e->getCode() : 500,
                'duration_ms' => $durationMs,
                'message' => $safeMsg,
                'triggered_by' => $actorId,
            ]);

            return ['success' => false, 'request_id' => null, 'message' => $safeMsg];
        }
    }

    /**
     * Retrieve asynchronous ingestion status from `GET /v1/requestStatus:retrieve?requestId=...`.
     *
     * @return array{success: bool, status_payload: array<string, mixed>, message: string}
     */
    public function retrieveIngestionStatus(
        GoogleAdsCustomerMatchConnection $connection,
        ?string $requestId = null,
        ?int $actorId = null
    ): array {
        $started = microtime(true);
        $targetRequestId = mb_substr(trim((string) ($requestId ?: $connection->last_request_id)), 0, 140);

        if ($targetRequestId === '') {
            return [
                'success' => false,
                'status_payload' => [],
                'message' => 'No Google Data Manager requestId has been recorded on this connection yet.',
            ];
        }

        try {
            $accessToken = $this->obtainDataManagerAccessToken($connection);
            $response = SafeUrlValidator::httpClient(15, 5)
                ->withToken($accessToken)
                ->acceptJson()
                ->get(self::STATUS_ENDPOINT, ['requestId' => $targetRequestId]);

            if (! $response->successful()) {
                $errJson = $response->json();
                $apiMsg = is_array($errJson['error'] ?? null)
                    ? (string) ($errJson['error']['message'] ?? ('HTTP '.$response->status()))
                    : ('HTTP '.$response->status());
                throw new RuntimeException($apiMsg, $response->status());
            }

            $payload = is_array($response->json()) ? $response->json() : [];
            $durationMs = (int) max(1, round((microtime(true) - $started) * 1000));
            $msg = mb_substr("Retrieved Google Data Manager ingestion status for requestId {$targetRequestId}.", 0, 490);

            $this->recordSyncLog($connection, [
                'direction' => 'api_status',
                'status' => 'success',
                'http_status' => $response->status(),
                'google_request_id' => $targetRequestId,
                'duration_ms' => $durationMs,
                'message' => $msg,
                'diagnostics_json' => $payload,
                'triggered_by' => $actorId,
            ]);

            return [
                'success' => true,
                'status_payload' => $payload,
                'message' => $msg,
            ];
        } catch (\Throwable $e) {
            $durationMs = (int) max(1, round((microtime(true) - $started) * 1000));
            $safeMsg = mb_substr($this->redactSecrets($e->getMessage()), 0, 490);

            $this->recordSyncLog($connection, [
                'direction' => 'api_status',
                'status' => 'failed',
                'http_status' => ($e->getCode() >= 400 && $e->getCode() < 600) ? (int) $e->getCode() : 500,
                'google_request_id' => $targetRequestId,
                'duration_ms' => $durationMs,
                'message' => $safeMsg,
                'triggered_by' => $actorId,
            ]);

            return [
                'success' => false,
                'status_payload' => [],
                'message' => $safeMsg,
            ];
        }
    }

    /**
     * Exchange configured OAuth 2.0 Refresh Token or Google Cloud Service Account JSON key
     * for a short-lived `https://www.googleapis.com/auth/datamanager` Bearer token.
     */
    public function obtainDataManagerAccessToken(GoogleAdsCustomerMatchConnection $connection): string
    {
        $credFingerprint = hash('sha256', implode('|', [
            (string) $connection->id,
            (string) $connection->api_auth_type,
            (string) $connection->oauth_client_id,
            (string) $connection->getRawOriginal('oauth_client_secret_encrypted'),
            (string) $connection->getRawOriginal('oauth_refresh_token_encrypted'),
            (string) $connection->getRawOriginal('service_account_json_encrypted'),
        ]));
        $cacheKey = 'gads_dm_oauth_token_'.$connection->id.'_'.substr($credFingerprint, 0, 24);
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        if ($connection->api_auth_type === 'oauth_refresh') {
            $clientId = trim((string) $connection->oauth_client_id);
            $clientSecret = (string) $connection->getOauthClientSecret();
            $refreshToken = (string) $connection->getOauthRefreshToken();

            if ($clientId === '' || $clientSecret === '' || $refreshToken === '') {
                throw new RuntimeException('OAuth 2.0 Client ID, Client Secret, or Refresh Token is missing.');
            }

            $resp = SafeUrlValidator::httpClient(15, 5)
                ->asForm()
                ->acceptJson()
                ->post(self::OAUTH_TOKEN_ENDPOINT, [
                    'grant_type' => 'refresh_token',
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                    'refresh_token' => $refreshToken,
                ]);

            if (! $resp->successful()) {
                $err = (string) (($resp->json()['error_description'] ?? $resp->json()['error'] ?? '') ?: ('HTTP '.$resp->status()));
                throw new RuntimeException('Google OAuth token exchange failed: '.$err, $resp->status());
            }

            $token = trim((string) ($resp->json()['access_token'] ?? ''));
            if ($token === '') {
                throw new RuntimeException('Google OAuth endpoint did not return an access_token.');
            }

            $ttl = max(60, min(3300, ((int) ($resp->json()['expires_in'] ?? 3600)) - 120));
            Cache::put($cacheKey, $token, $ttl);

            return $token;
        }

        if ($connection->api_auth_type === 'service_account') {
            $rawJson = $connection->getServiceAccountJson();
            $sa = $rawJson ? json_decode($rawJson, true) : null;
            if (! is_array($sa) || empty($sa['client_email']) || empty($sa['private_key'])) {
                throw new RuntimeException('Invalid Google Cloud Service Account JSON credentials.');
            }

            $now = time();
            $headerB64 = $this->base64UrlEncode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claimsB64 = $this->base64UrlEncode((string) json_encode([
                'iss' => (string) $sa['client_email'],
                'scope' => self::DATA_MANAGER_SCOPE,
                'aud' => self::OAUTH_TOKEN_ENDPOINT,
                'iat' => $now,
                'exp' => $now + 3600,
            ]));

            $signingInput = $headerB64.'.'.$claimsB64;
            $signature = '';
            $privateKey = openssl_pkey_get_private((string) $sa['private_key']);
            if ($privateKey === false || ! openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('Unable to sign RS256 JWT assertion with Service Account private key.');
            }

            $assertion = $signingInput.'.'.$this->base64UrlEncode($signature);

            $resp = SafeUrlValidator::httpClient(15, 5)
                ->asForm()
                ->acceptJson()
                ->post(self::OAUTH_TOKEN_ENDPOINT, [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $assertion,
                ]);

            if (! $resp->successful()) {
                $err = (string) (($resp->json()['error_description'] ?? $resp->json()['error'] ?? '') ?: ('HTTP '.$resp->status()));
                throw new RuntimeException('Google Service Account token exchange failed: '.$err, $resp->status());
            }

            $token = trim((string) ($resp->json()['access_token'] ?? ''));
            if ($token === '') {
                throw new RuntimeException('Google Service Account token response missing access_token.');
            }

            $ttl = max(60, min(3300, ((int) ($resp->json()['expires_in'] ?? 3600)) - 120));
            Cache::put($cacheKey, $token, $ttl);

            return $token;
        }

        throw new RuntimeException('No API authentication method configured on this connection.');
    }

    /**
     * Determine whether an active connection is due for scheduled cron execution.
     */
    public function isDueForScheduledSync(GoogleAdsCustomerMatchConnection $connection): bool
    {
        if (! $connection->is_active || ! $connection->auto_sync_enabled || $connection->sync_frequency === 'manual') {
            return false;
        }

        $lastAt = $connection->last_pushed_at;
        if ($lastAt === null) {
            return true;
        }

        return match ($connection->sync_frequency) {
            'hourly' => $lastAt->lte(now()->subMinutes(55)),
            'every_6_hours' => $lastAt->lte(now()->subHours(6)->addMinutes(5)),
            'weekly' => $lastAt->lte(now()->subDays(7)->addMinutes(10)),
            default => $lastAt->lte(now()->subHours(23)->subMinutes(45)), // daily
        };
    }

    /**
     * Record a structured sync or HTTPS pull audit entry safely.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function recordSyncLog(?GoogleAdsCustomerMatchConnection $connection, array $attributes): ?GoogleAdsCustomerMatchSyncLog
    {
        if (! SchemaCache::hasTable('google_ads_customer_match_sync_logs')) {
            return null;
        }

        try {
            return GoogleAdsCustomerMatchSyncLog::create(array_merge([
                'connection_id' => $connection?->id,
                'created_at' => now(),
            ], $attributes));
        } catch (\Throwable $e) {
            Log::warning('GoogleAdsDataManagerSyncService failed recording sync log', ['error' => $e->getMessage()]);

            return null;
        }
    }

    protected function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    protected function redactSecrets(string $message): string
    {
        return (string) preg_replace(
            '/(client_secret|refresh_token|access_token|private_key|Bearer\s+)[=:\s]*[^\s&"\']+/i',
            '$1=[REDACTED]',
            $message
        );
    }
}
