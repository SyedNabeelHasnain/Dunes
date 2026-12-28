<?php

namespace App\Http\Controllers;

use App\Models\GoogleAdsCustomerMatchConnection;
use App\Services\GoogleAdsDataManagerSyncService;
use App\Support\SchemaCache;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticated HTTPS Data Source Endpoint for Google Ads Data Manager ("Connect a new product -> HTTPS").
 *
 * Serves real-time transitively deduplicated, strictly normalized UTF-8 (no BOM) Customer Match CSV
 * over TLS + RFC 7617 HTTP Basic Authentication.
 */
class CustomerMatchFeedController extends Controller
{
    public function __construct(
        protected GoogleAdsDataManagerSyncService $syncService,
    ) {}

    public function serve(Request $request, string $feedSlug): Response
    {
        if (! SchemaCache::hasTable('google_ads_customer_match_connections')) {
            return response('Customer Match Data Source unavailable.', 404, $this->securityHeaders());
        }

        $connection = GoogleAdsCustomerMatchConnection::query()
            ->where('feed_slug', $feedSlug)
            ->first();

        if (! $connection) {
            return response('Data Source not found.', 404, $this->securityHeaders());
        }

        $started = microtime(true);
        $clientIp = (string) ($request->ip() ?: '0.0.0.0');
        $userAgent = mb_substr((string) ($request->userAgent() ?: ''), 0, 250);
        $matchedGoogleCidr = GoogleAdsDataManagerSyncService::isGoogleDataManagerIp($clientIp);

        if (! $connection->is_active || ! $connection->hasHttpsPullEnabled()) {
            $this->syncService->recordSyncLog($connection, [
                'direction' => 'https_pull',
                'status' => 'inactive',
                'http_status' => 403,
                'client_ip' => $clientIp,
                'matched_google_cidr' => $matchedGoogleCidr,
                'user_agent' => $userAgent,
                'duration_ms' => (int) max(1, round((microtime(true) - $started) * 1000)),
                'message' => 'Rejected HTTPS pull: Data Source connection is paused or HTTPS Pull mode is disabled.',
            ]);

            return response('Data Source paused.', 403, $this->securityHeaders());
        }

        // Optional strict Google Ads Data Manager 27-CIDR IP restriction
        if ($connection->restrict_to_google_cidrs && ! $matchedGoogleCidr) {
            $this->syncService->recordSyncLog($connection, [
                'direction' => 'https_pull',
                'status' => 'forbidden_ip',
                'http_status' => 403,
                'client_ip' => $clientIp,
                'matched_google_cidr' => false,
                'user_agent' => $userAgent,
                'duration_ms' => (int) max(1, round((microtime(true) - $started) * 1000)),
                'message' => "Rejected HTTPS pull from {$clientIp}: IP outside Google Data Manager's 27 allowlisted CIDRs.",
            ]);

            return response('Forbidden: IP outside Google Ads Data Manager CIDR allowlist.', 403, $this->securityHeaders());
        }

        // Enforce RFC 7617 HTTP Basic Authentication
        $creds = $this->syncService->extractBasicAuthCredentials($request);
        if (! $this->syncService->verifyBasicAuth($connection, $creds['username'], $creds['password'])) {
            $this->syncService->recordSyncLog($connection, [
                'direction' => 'https_pull',
                'status' => 'unauthorized',
                'http_status' => 401,
                'client_ip' => $clientIp,
                'matched_google_cidr' => $matchedGoogleCidr,
                'user_agent' => $userAgent,
                'duration_ms' => (int) max(1, round((microtime(true) - $started) * 1000)),
                'message' => $creds['username'] === null
                    ? "Issued HTTP 401 Basic Auth challenge to {$clientIp}."
                    : "Rejected invalid Basic Auth credentials from {$clientIp}.",
            ]);

            return response('Authentication required.', 401, array_merge(
                $this->securityHeaders(),
                ['WWW-Authenticate' => 'Basic realm="Dunes Google Ads Data Manager", charset="UTF-8"']
            ));
        }

        $payload = $this->syncService->buildConnectionFeedPayload($connection);
        $durationMs = (int) max(1, round((microtime(true) - $started) * 1000));
        $isHead = $request->isMethod('HEAD');

        if (! $isHead) {
            $connection->update([
                'last_pulled_at' => now(),
                'last_pulled_ip' => $clientIp,
                'last_pulled_from_google_cidr' => $matchedGoogleCidr,
                'last_sync_status' => 'healthy',
                'last_sync_message' => sprintf(
                    'Google Ads HTTPS pull served %d unique deduplicated contacts (%s).',
                    $payload['csv_stats']['exported_count'],
                    $matchedGoogleCidr ? 'verified Google Data Manager CIDR' : 'IP '.$clientIp
                ),
                'last_synced_count' => $payload['csv_stats']['exported_count'],
                'last_email_count' => $payload['csv_stats']['email_count'],
                'last_phone_count' => $payload['csv_stats']['phone_count'],
                'last_both_count' => $payload['csv_stats']['both_count'],
                'last_payload_hash' => $payload['sha256'],
                'total_pull_count' => ((int) $connection->total_pull_count) + 1,
            ]);

            $this->syncService->recordSyncLog($connection, [
                'direction' => 'https_pull',
                'status' => 'success',
                'http_status' => 200,
                'records_total' => $payload['csv_stats']['exported_count'],
                'email_count' => $payload['csv_stats']['email_count'],
                'phone_count' => $payload['csv_stats']['phone_count'],
                'both_count' => $payload['csv_stats']['both_count'],
                'duplicates_merged' => (int) ($payload['stats']['duplicates_merged'] ?? 0),
                'excluded_count' => (int) ($payload['stats']['excluded_count'] ?? 0),
                'payload_sha256' => $payload['sha256'],
                'client_ip' => $clientIp,
                'matched_google_cidr' => $matchedGoogleCidr,
                'user_agent' => $userAgent,
                'duration_ms' => $durationMs,
                'message' => sprintf(
                    'Served %d unique Customer Match rows (%d dual, %d email, %d phone) via HTTPS CSV.',
                    $payload['csv_stats']['exported_count'],
                    $payload['csv_stats']['both_count'],
                    $payload['csv_stats']['email_count'],
                    $payload['csv_stats']['phone_count']
                ),
            ]);
        }

        $headers = array_merge($this->securityHeaders(), [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'inline; filename="'.$connection->feed_slug.'.csv"',
            'Content-Length' => (string) $payload['byte_length'],
            'X-Dunes-Records-Count' => (string) $payload['csv_stats']['exported_count'],
            'X-Dunes-Payload-Sha256' => $payload['sha256'],
        ]);

        return response($isHead ? '' : $payload['csv'], 200, $headers);
    }

    /**
     * @return array<string, string>
     */
    protected function securityHeaders(): array
    {
        return [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0, private',
            'Pragma' => 'no-cache',
            'Expires' => 'Thu, 01 Jan 1970 00:00:00 GMT',
            'X-LiteSpeed-Cache-Control' => 'no-cache, private',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        ];
    }
}
