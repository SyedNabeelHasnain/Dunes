<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CustomerMatchExport;
use App\Models\CustomerMatchSuppression;
use App\Models\GoogleAdsCustomerMatchConnection;
use App\Models\GoogleAdsCustomerMatchSyncLog;
use App\Services\GoogleAdsCustomerMatchService;
use App\Services\GoogleAdsDataManagerSyncService;
use App\Services\Governance\ConfigAuditService;
use App\Services\SettingsService;
use App\Support\SchemaCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class AdminCustomerMatchController extends Controller
{
    private const SENSITIVE_CONNECTION_INPUTS = [
        'basic_auth_password',
        'oauth_client_secret',
        'oauth_refresh_token',
        'service_account_json',
    ];

    public function __construct(
        protected GoogleAdsCustomerMatchService $customerMatch,
        protected GoogleAdsDataManagerSyncService $syncService,
        protected ConfigAuditService $audit,
        protected SettingsService $settings,
    ) {}

    /**
     * Display the Google Ads Customer Match & Automated Data Source Management Hub.
     */
    public function index(Request $request)
    {
        $audience = $this->customerMatch->buildAudience($this->extractFilters($request));

        $validTabs = ['eligible', 'connections', 'excluded', 'suppressions', 'history'];
        $activeTab = in_array((string) $request->input('tab', 'eligible'), $validTabs, true)
            ? (string) $request->input('tab', 'eligible')
            : 'eligible';

        $actor = Auth::user();
        $canManageConnections = $actor !== null && (
            (method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin())
            || (
                (! method_exists($actor, 'normalizedRole') || $actor->normalizedRole() !== 'viewer')
                && method_exists($actor, 'hasAnyPermission')
                && $actor->hasAnyPermission(['crm.manage', 'bookings.manage'])
            )
        );

        // One-time bootstrap of the primary 239-224-5533 HTTPS Data Source when authorized
        $connections = collect();
        $syncLogs = collect();
        if (SchemaCache::hasTable('google_ads_customer_match_connections')) {
            if ($canManageConnections) {
                $seeded = $this->syncService->ensureDefaultConnectionSeeded($actor?->id);
                if ($seeded !== null) {
                    $seeded->update([
                        'last_synced_count' => (int) ($audience['stats']['eligible_unique_count'] ?? 0),
                        'last_email_count' => (int) ($audience['stats']['with_email_count'] ?? 0),
                        'last_phone_count' => (int) ($audience['stats']['with_phone_count'] ?? 0),
                        'last_both_count' => (int) ($audience['stats']['both_count'] ?? 0),
                    ]);
                }
            }

            $connections = GoogleAdsCustomerMatchConnection::query()
                ->orderByDesc('is_active')
                ->orderBy('id')
                ->get();

            if (SchemaCache::hasTable('google_ads_customer_match_sync_logs')) {
                $syncLogs = GoogleAdsCustomerMatchSyncLog::query()
                    ->with('connection')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->limit(60)
                    ->get();
            }
        }

        // Paginate deduplicated eligible contacts (25/page)
        $perPage = 25;
        $eligiblePage = max(1, (int) $request->input('page', 1));
        $eligibleAll = $audience['contacts'];
        $eligibleContacts = new LengthAwarePaginator(
            array_slice($eligibleAll, ($eligiblePage - 1) * $perPage, $perPage),
            count($eligibleAll),
            $perPage,
            $eligiblePage,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        // Paginate excluded/inadequate diagnostic records (25/page)
        $excludedPage = max(1, (int) $request->input('excluded_page', 1));
        $excludedAll = $audience['excluded'];
        $excludedRecords = new LengthAwarePaginator(
            array_slice($excludedAll, ($excludedPage - 1) * $perPage, $perPage),
            count($excludedAll),
            $perPage,
            $excludedPage,
            ['path' => $request->url(), 'pageName' => 'excluded_page', 'query' => $request->query()]
        );

        $suppressions = SchemaCache::hasTable('customer_match_suppressions')
            ? CustomerMatchSuppression::query()->latest()->limit(200)->get()
            : collect();

        $exportHistory = SchemaCache::hasTable('customer_match_exports')
            ? CustomerMatchExport::query()->orderByDesc('created_at')->limit(50)->get()
            : collect();

        $googleAdsId = trim((string) $this->settings->get('google_ads_id', 'AW-17859624049'));
        $ociDataset = $this->customerMatch->buildOfflineConversionsDataset($audience['filters']);
        $retractionsDataset = $this->customerMatch->buildOfflineRetractionsDataset($audience['filters']);

        return view('admin.marketing.customer-match', [
            'filters' => $audience['filters'],
            'stats' => $audience['stats'],
            'ociStats' => [
                'exported_count' => $ociDataset['exported_count'],
                'total_value_aed' => $ociDataset['total_value_aed'],
                'retractions_count' => $retractionsDataset['exported_count'],
                'conversion_name' => $ociDataset['conversion_name'],
            ],
            'connections' => $connections,
            'syncLogs' => $syncLogs,
            'canManageConnections' => $canManageConnections,
            'googleDataManagerCidrs' => GoogleAdsDataManagerSyncService::GOOGLE_DATA_MANAGER_CIDRS,
            'eligibleContacts' => $eligibleContacts,
            'excludedRecords' => $excludedRecords,
            'suppressions' => $suppressions,
            'exportHistory' => $exportHistory,
            'availableBookingStatuses' => $audience['available_booking_statuses'],
            'availableWhatsappStatuses' => $audience['available_whatsapp_statuses'],
            'availableTours' => $audience['available_tours'],
            'activeTab' => $activeTab,
            'googleAdsId' => $googleAdsId,
        ]);
    }

    /**
     * Create a new Google Ads Account & Customer Match Data Source Connection.
     */
    public function storeConnection(Request $request): RedirectResponse
    {
        $validated = $this->validateConnectionPayload($request);
        $customerIdFormatted = GoogleAdsCustomerMatchConnection::formatAccountId($validated['google_ads_customer_id']);
        $customerIdDigits = GoogleAdsCustomerMatchConnection::normalizeAccountId($validated['google_ads_customer_id']);

        if (strlen($customerIdDigits) !== 10) {
            return back()->withInput($request->except(self::SENSITIVE_CONNECTION_INPUTS))
                ->with('error', 'Google Ads Customer ID must contain exactly 10 digits (e.g. 239-224-5533).');
        }

        $loginDigits = GoogleAdsCustomerMatchConnection::normalizeAccountId($validated['login_customer_id'] ?? null);
        if ($loginDigits !== '' && strlen($loginDigits) !== 10) {
            return back()->withInput($request->except(self::SENSITIVE_CONNECTION_INPUTS))
                ->with('error', 'Manager (MCC) Login Account ID must contain 10 digits when provided.');
        }

        $username = trim((string) ($validated['basic_auth_username'] ?? ''));
        if ($username === '') {
            $username = 'ddt_gads_'.$customerIdDigits;
        }

        $plainPassword = trim((string) ($validated['basic_auth_password'] ?? ''));
        if ($plainPassword === '') {
            $plainPassword = GoogleAdsCustomerMatchConnection::generateBasicAuthPassword();
        }

        $filters = $this->extractConnectionFilters($request);

        $connection = new GoogleAdsCustomerMatchConnection([
            'name' => trim($validated['name']),
            'google_ads_customer_id' => $customerIdFormatted,
            'google_ads_account_name' => trim((string) ($validated['google_ads_account_name'] ?? '')) ?: null,
            'login_customer_id' => $loginDigits !== '' ? GoogleAdsCustomerMatchConnection::formatAccountId($loginDigits) : null,
            'audience_list_name' => trim((string) ($validated['audience_list_name'] ?? '')) ?: null,
            'product_destination_id' => trim((string) ($validated['product_destination_id'] ?? '')) ?: null,
            'sync_mode' => $validated['sync_mode'],
            'feed_slug' => GoogleAdsCustomerMatchConnection::generateFeedSlug($customerIdDigits),
            'basic_auth_username' => $username,
            'restrict_to_google_cidrs' => $request->boolean('restrict_to_google_cidrs'),
            'csv_template' => $validated['csv_template'],
            'csv_format' => $validated['csv_format'],
            'filters_json' => $filters,
            'default_ad_user_data_consent' => $validated['default_ad_user_data_consent'],
            'default_ad_personalization_consent' => $validated['default_ad_personalization_consent'],
            'membership_lifespan_days' => (int) ($validated['membership_lifespan_days'] ?? 540),
            'api_auth_type' => $validated['api_auth_type'],
            'oauth_client_id' => trim((string) ($validated['oauth_client_id'] ?? '')) ?: null,
            'auto_sync_enabled' => $request->has('auto_sync_enabled') ? $request->boolean('auto_sync_enabled') : true,
            'sync_frequency' => $validated['sync_frequency'],
            'auto_push_removals' => $request->has('auto_push_removals') ? $request->boolean('auto_push_removals') : true,
            'is_active' => true,
            'last_sync_status' => 'ready',
            'last_sync_message' => 'Data Source created and ready for Google Ads synchronization.',
            'created_by' => Auth::id(),
        ]);

        $connection->setBasicAuthPassword($plainPassword);
        if (! empty($validated['oauth_client_secret'])) {
            $connection->setOauthClientSecret($validated['oauth_client_secret']);
        }
        if (! empty($validated['oauth_refresh_token'])) {
            $connection->setOauthRefreshToken($validated['oauth_refresh_token']);
        }
        if (! empty($validated['service_account_json'])) {
            $decodedSa = json_decode($validated['service_account_json'], true);
            if (
                ! is_array($decodedSa)
                || empty($decodedSa['client_email'])
                || empty($decodedSa['private_key'])
                || openssl_pkey_get_private((string) $decodedSa['private_key']) === false
            ) {
                return back()->withInput($request->except(self::SENSITIVE_CONNECTION_INPUTS))
                    ->with('error', 'Service Account JSON must be a valid Google Cloud key containing client_email and a valid RSA PEM private_key.');
            }
            $connection->setServiceAccountJson($validated['service_account_json']);
        }

        $connection->save();

        // Pre-warm live audience counts immediately
        $payload = $this->syncService->buildConnectionFeedPayload($connection);
        $connection->update([
            'last_synced_count' => $payload['csv_stats']['exported_count'],
            'last_email_count' => $payload['csv_stats']['email_count'],
            'last_phone_count' => $payload['csv_stats']['phone_count'],
            'last_both_count' => $payload['csv_stats']['both_count'],
            'last_payload_hash' => $payload['sha256'],
        ]);

        $this->audit->log(
            section: 'marketing',
            action: 'customer_match_connection_created',
            settingKey: 'customer_match_connection:'.$connection->id,
            oldValue: null,
            newValue: [
                'name' => $connection->name,
                'google_ads_customer_id' => $connection->google_ads_customer_id,
                'sync_mode' => $connection->sync_mode,
                'csv_template' => $connection->csv_template,
                'csv_format' => $connection->csv_format,
                'eligible_contacts' => $payload['csv_stats']['exported_count'],
            ],
            summary: "Created Google Ads Customer Match Data Source '{$connection->name}' ({$connection->google_ads_customer_id})",
        );

        return redirect()->route('admin.customer-match.index', ['tab' => 'connections'])
            ->with('success', "Created Google Ads Data Source '{$connection->name}' ({$payload['csv_stats']['exported_count']} deduplicated contacts ready).");
    }

    /**
     * Update an existing Google Ads Customer Match Data Source Connection.
     */
    public function updateConnection(Request $request, int $id): RedirectResponse
    {
        $connection = GoogleAdsCustomerMatchConnection::findOrFail($id);
        $validated = $this->validateConnectionPayload($request);

        $customerIdFormatted = GoogleAdsCustomerMatchConnection::formatAccountId($validated['google_ads_customer_id']);
        $customerIdDigits = GoogleAdsCustomerMatchConnection::normalizeAccountId($validated['google_ads_customer_id']);
        if (strlen($customerIdDigits) !== 10) {
            return back()->withInput($request->except(self::SENSITIVE_CONNECTION_INPUTS))
                ->with('error', 'Google Ads Customer ID must contain exactly 10 digits (e.g. 239-224-5533).');
        }

        $loginDigits = GoogleAdsCustomerMatchConnection::normalizeAccountId($validated['login_customer_id'] ?? null);
        if ($loginDigits !== '' && strlen($loginDigits) !== 10) {
            return back()->withInput($request->except(self::SENSITIVE_CONNECTION_INPUTS))
                ->with('error', 'Manager (MCC) Login Account ID must contain 10 digits when provided.');
        }

        $username = trim((string) ($validated['basic_auth_username'] ?? ''));
        if ($username === '') {
            $username = $connection->basic_auth_username ?: ('ddt_gads_'.$customerIdDigits);
        }

        $connection->fill([
            'name' => trim($validated['name']),
            'google_ads_customer_id' => $customerIdFormatted,
            'google_ads_account_name' => trim((string) ($validated['google_ads_account_name'] ?? '')) ?: null,
            'login_customer_id' => $loginDigits !== '' ? GoogleAdsCustomerMatchConnection::formatAccountId($loginDigits) : null,
            'audience_list_name' => trim((string) ($validated['audience_list_name'] ?? '')) ?: null,
            'product_destination_id' => trim((string) ($validated['product_destination_id'] ?? '')) ?: null,
            'sync_mode' => $validated['sync_mode'],
            'basic_auth_username' => $username,
            'restrict_to_google_cidrs' => $request->boolean('restrict_to_google_cidrs'),
            'csv_template' => $validated['csv_template'],
            'csv_format' => $validated['csv_format'],
            'filters_json' => $this->extractConnectionFilters($request),
            'default_ad_user_data_consent' => $validated['default_ad_user_data_consent'],
            'default_ad_personalization_consent' => $validated['default_ad_personalization_consent'],
            'membership_lifespan_days' => (int) ($validated['membership_lifespan_days'] ?? 540),
            'api_auth_type' => $validated['api_auth_type'],
            'oauth_client_id' => trim((string) ($validated['oauth_client_id'] ?? '')) ?: null,
            'auto_sync_enabled' => $request->has('auto_sync_enabled') ? $request->boolean('auto_sync_enabled') : true,
            'sync_frequency' => $validated['sync_frequency'],
            'auto_push_removals' => $request->has('auto_push_removals') ? $request->boolean('auto_push_removals') : true,
        ]);

        if (! empty($validated['basic_auth_password'])) {
            $connection->setBasicAuthPassword(trim($validated['basic_auth_password']));
        }
        if (! empty($validated['oauth_client_secret'])) {
            $connection->setOauthClientSecret($validated['oauth_client_secret']);
        }
        if (! empty($validated['oauth_refresh_token'])) {
            $connection->setOauthRefreshToken($validated['oauth_refresh_token']);
        }
        if (! empty($validated['service_account_json'])) {
            $decodedSa = json_decode($validated['service_account_json'], true);
            if (
                ! is_array($decodedSa)
                || empty($decodedSa['client_email'])
                || empty($decodedSa['private_key'])
                || openssl_pkey_get_private((string) $decodedSa['private_key']) === false
            ) {
                return back()->withInput($request->except(self::SENSITIVE_CONNECTION_INPUTS))
                    ->with('error', 'Service Account JSON must be a valid Google Cloud key containing client_email and a valid RSA PEM private_key.');
            }
            $connection->setServiceAccountJson($validated['service_account_json']);
        }

        $connection->save();

        $payload = $this->syncService->buildConnectionFeedPayload($connection);
        $connection->update([
            'last_synced_count' => $payload['csv_stats']['exported_count'],
            'last_email_count' => $payload['csv_stats']['email_count'],
            'last_phone_count' => $payload['csv_stats']['phone_count'],
            'last_both_count' => $payload['csv_stats']['both_count'],
            'last_payload_hash' => $payload['sha256'],
        ]);

        $this->audit->log(
            section: 'marketing',
            action: 'customer_match_connection_updated',
            settingKey: 'customer_match_connection:'.$connection->id,
            oldValue: null,
            newValue: [
                'name' => $connection->name,
                'google_ads_customer_id' => $connection->google_ads_customer_id,
                'sync_mode' => $connection->sync_mode,
                'csv_template' => $connection->csv_template,
                'csv_format' => $connection->csv_format,
            ],
            summary: "Updated Google Ads Customer Match Data Source '{$connection->name}'",
        );

        return redirect()->route('admin.customer-match.index', ['tab' => 'connections'])
            ->with('success', "Updated Data Source '{$connection->name}' ({$payload['csv_stats']['exported_count']} unique contacts ready).");
    }

    /**
     * Toggle active / paused state on a Data Source Connection.
     */
    public function toggleConnection(int $id): RedirectResponse
    {
        $connection = GoogleAdsCustomerMatchConnection::findOrFail($id);
        $newState = ! $connection->is_active;
        $connection->update([
            'is_active' => $newState,
            'last_sync_status' => $newState ? 'ready' : 'paused',
        ]);

        $this->audit->log(
            section: 'marketing',
            action: 'customer_match_connection_toggled',
            settingKey: 'customer_match_connection:'.$connection->id,
            oldValue: ['is_active' => ! $newState],
            newValue: ['is_active' => $newState],
            summary: ($newState ? 'Resumed' : 'Paused')." Google Ads Data Source '{$connection->name}'",
        );

        return redirect()->route('admin.customer-match.index', ['tab' => 'connections'])
            ->with('success', ($newState ? 'Activated' : 'Paused')." Data Source '{$connection->name}'.");
    }

    /**
     * Rotate the HTTP Basic Auth password for an HTTPS Data Source Connection.
     */
    public function rotateConnectionPassword(int $id): RedirectResponse
    {
        $connection = GoogleAdsCustomerMatchConnection::findOrFail($id);
        $connection->setBasicAuthPassword(GoogleAdsCustomerMatchConnection::generateBasicAuthPassword());
        $connection->save();

        $this->audit->log(
            section: 'marketing',
            action: 'customer_match_password_rotated',
            settingKey: 'customer_match_connection:'.$connection->id,
            oldValue: null,
            newValue: ['rotated_at' => now()->toIso8601String()],
            summary: "Rotated HTTP Basic Auth password for Google Ads Data Source '{$connection->name}'",
        );

        return redirect()->route('admin.customer-match.index', ['tab' => 'connections'])
            ->with('success', "Rotated Basic Auth password for '{$connection->name}'. Remember to update the password in Google Ads Data Manager if already linked.");
    }

    /**
     * Self-test and warm an HTTPS Data Source CSV feed, returning JSON diagnostics & sample rows.
     */
    public function testConnectionFeed(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $connection = GoogleAdsCustomerMatchConnection::findOrFail($id);
        $payload = $this->syncService->warmConnectionSnapshot($connection, Auth::id());

        $sampleCsv = $this->customerMatch->renderCsvString($payload['headers'], $payload['sample_rows']);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'connection_name' => $connection->name,
                'feed_url' => $connection->feedUrl(),
                'csv_template' => $connection->csv_template,
                'csv_format' => $connection->csv_format,
                'headers' => $payload['headers'],
                'exported_count' => $payload['csv_stats']['exported_count'],
                'email_count' => $payload['csv_stats']['email_count'],
                'phone_count' => $payload['csv_stats']['phone_count'],
                'both_count' => $payload['csv_stats']['both_count'],
                'ip_count' => $payload['csv_stats']['ip_count'] ?? 0,
                'duplicates_merged' => $payload['stats']['duplicates_merged'],
                'excluded_count' => $payload['stats']['excluded_count'],
                'byte_length' => $payload['byte_length'],
                'sha256' => $payload['sha256'],
                'sample_csv' => $sampleCsv,
            ]);
        }

        return redirect()->route('admin.customer-match.index', ['tab' => 'connections'])
            ->with('success', "Verified HTTPS CSV Feed for '{$connection->name}': {$payload['csv_stats']['exported_count']} unique deduplicated contacts ready.");
    }

    /**
     * Trigger an immediate or dry-run (`validate_only`) Google Data Manager API v1 Direct Push.
     */
    public function pushConnectionToApi(Request $request, int $id): RedirectResponse
    {
        $connection = GoogleAdsCustomerMatchConnection::findOrFail($id);
        $validateOnly = $request->boolean('validate_only');

        $result = $this->syncService->pushAudienceToGoogle($connection, $validateOnly, Auth::id());

        $this->audit->log(
            section: 'marketing',
            action: $validateOnly ? 'customer_match_api_validated' : 'customer_match_api_pushed',
            settingKey: 'customer_match_connection:'.$connection->id,
            oldValue: null,
            newValue: [
                'success' => $result['success'],
                'validate_only' => $validateOnly,
                'members_pushed' => $result['members_pushed'],
                'request_ids' => $result['request_ids'],
            ],
            summary: $result['message'],
        );

        return redirect()->route('admin.customer-match.index', ['tab' => 'connections'])
            ->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Poll `GET /v1/requestStatus:retrieve` for the connection's latest Google Data Manager API `requestId`.
     */
    public function checkConnectionApiStatus(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'request_id' => ['nullable', 'string', 'max:140'],
        ]);

        $connection = GoogleAdsCustomerMatchConnection::findOrFail($id);
        $result = $this->syncService->retrieveIngestionStatus(
            $connection,
            $validated['request_id'] ?? null,
            Auth::id()
        );

        return redirect()->route('admin.customer-match.index', ['tab' => 'connections'])
            ->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Delete a Google Ads Customer Match Data Source Connection.
     */
    public function destroyConnection(int $id): RedirectResponse
    {
        $connection = GoogleAdsCustomerMatchConnection::findOrFail($id);
        $name = $connection->name;
        $acctId = $connection->google_ads_customer_id;

        if (SchemaCache::hasTable('google_ads_customer_match_sync_logs')) {
            GoogleAdsCustomerMatchSyncLog::query()->where('connection_id', $connection->id)->delete();
        }
        $connection->delete();

        $this->audit->log(
            section: 'marketing',
            action: 'customer_match_connection_deleted',
            settingKey: 'customer_match_connection:'.$id,
            oldValue: ['name' => $name, 'google_ads_customer_id' => $acctId],
            newValue: null,
            summary: "Deleted Google Ads Customer Match Data Source '{$name}' ({$acctId})",
        );

        return redirect()->route('admin.customer-match.index', ['tab' => 'connections'])
            ->with('success', "Deleted Data Source '{$name}'.");
    }

    /**
     * JSON preview of exact Google Ads CSV output (first 15 rows + totals) before downloading.
     */
    public function previewCsv(Request $request): JsonResponse
    {
        $template = (string) $request->input('template', 'email_phone');
        $format = (string) $request->input('format', 'plain');

        $audience = $this->customerMatch->buildAudience($this->extractFilters($request));
        $csvData = $this->customerMatch->buildCsvDataset($audience['contacts'], $template, $format);

        $sampleRows = array_slice($csvData['rows'], 0, 15);
        $sampleCsv = $this->customerMatch->renderCsvString($csvData['headers'], $sampleRows);

        return response()->json([
            'success' => true,
            'template' => in_array($template, GoogleAdsCustomerMatchService::VALID_TEMPLATES, true) ? $template : 'email_phone',
            'format' => in_array($format, GoogleAdsCustomerMatchService::VALID_FORMATS, true) ? $format : 'plain',
            'headers' => $csvData['headers'],
            'exported_count' => $csvData['exported_count'],
            'email_count' => $csvData['email_count'],
            'phone_count' => $csvData['phone_count'],
            'both_count' => $csvData['both_count'],
            'ip_count' => $csvData['ip_count'] ?? 0,
            'duplicates_merged' => $audience['stats']['duplicates_merged'],
            'excluded_count' => $audience['stats']['excluded_count'],
            'sample_csv' => $sampleCsv,
        ]);
    }

    /**
     * Download Google Ads Customer Match CSV (strictly UTF-8 without BOM, exact English headers).
     */
    public function exportCsv(Request $request): Response
    {
        $template = in_array((string) $request->input('template', 'email_phone'), GoogleAdsCustomerMatchService::VALID_TEMPLATES, true)
            ? (string) $request->input('template', 'email_phone')
            : 'email_phone';
        $format = in_array((string) $request->input('format', 'plain'), GoogleAdsCustomerMatchService::VALID_FORMATS, true)
            ? (string) $request->input('format', 'plain')
            : 'plain';

        $audience = $this->customerMatch->buildAudience($this->extractFilters($request));
        $csvData = $this->customerMatch->buildCsvDataset($audience['contacts'], $template, $format);
        $csvContent = $this->customerMatch->renderCsvString($csvData['headers'], $csvData['rows']);

        $timestamp = now('Asia/Dubai')->format('Y-m-d_Hi');
        $filename = "google-ads-customer-match-{$template}-{$format}-{$timestamp}.csv";

        $actor = Auth::user();
        $this->customerMatch->recordExport(
            $actor?->id,
            $actor?->name,
            $format,
            $template,
            $audience['filters'],
            $audience['stats'],
            $csvData,
            $filename
        );

        $this->audit->log(
            section: 'marketing',
            action: 'customer_match_exported',
            settingKey: "customer_match:{$template}:{$format}",
            oldValue: null,
            newValue: [
                'filename' => $filename,
                'exported_count' => $csvData['exported_count'],
                'duplicates_merged' => $audience['stats']['duplicates_merged'],
                'excluded_count' => $audience['stats']['excluded_count'],
                'sources' => $audience['filters']['sources'],
            ],
            summary: "Exported Google Ads Customer Match CSV ({$csvData['exported_count']} unique contacts, {$template}, {$format})",
        );

        return response($csvContent, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    /**
     * Download Google Ads Offline Click Conversions (OCI) CSV (UTF-8 without BOM, Asia/Dubai preamble).
     */
    public function exportOfflineConversions(Request $request): Response
    {
        $filters = $this->extractFilters($request);
        $conversionName = trim((string) $request->input('conversion_name', GoogleAdsCustomerMatchService::DEFAULT_OCI_CONVERSION_NAME))
            ?: GoogleAdsCustomerMatchService::DEFAULT_OCI_CONVERSION_NAME;

        $dataset = $this->customerMatch->buildOfflineConversionsDataset($filters, $conversionName);
        $csvContent = $this->customerMatch->renderOfflineConversionsCsv($dataset);

        $timestamp = now('Asia/Dubai')->format('Y-m-d_Hi');
        $filename = "google-ads-offline-conversions-{$timestamp}.csv";

        $actor = Auth::user();
        $this->customerMatch->recordExport(
            $actor?->id,
            $actor?->name,
            'plain',
            'gclid_oci',
            $filters,
            [
                'raw_records_scanned' => $dataset['raw_records_scanned'],
                'duplicates_merged' => $dataset['duplicates_merged'],
                'excluded_count' => $dataset['excluded_count'],
            ],
            [
                'exported_count' => $dataset['exported_count'],
                'email_count' => 0,
                'phone_count' => 0,
                'both_count' => 0,
            ],
            $filename
        );

        $this->audit->log(
            section: 'marketing',
            action: 'google_ads_oci_exported',
            settingKey: 'customer_match:gclid_oci',
            oldValue: null,
            newValue: [
                'filename' => $filename,
                'conversion_name' => $dataset['conversion_name'],
                'exported_count' => $dataset['exported_count'],
                'total_value_aed' => $dataset['total_value_aed'],
            ],
            summary: "Exported Google Ads Offline Click Conversions CSV ({$dataset['exported_count']} GCLID conversions, AED {$dataset['total_value_aed']})",
        );

        return response($csvContent, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    /**
     * Download Google Ads Conversion Adjustments (Cancellation / No-Show Retractions) CSV.
     */
    public function exportOfflineRetractions(Request $request): Response
    {
        $filters = $this->extractFilters($request);
        $conversionName = trim((string) $request->input('conversion_name', GoogleAdsCustomerMatchService::DEFAULT_OCI_CONVERSION_NAME))
            ?: GoogleAdsCustomerMatchService::DEFAULT_OCI_CONVERSION_NAME;

        $dataset = $this->customerMatch->buildOfflineRetractionsDataset($filters, $conversionName);
        $csvContent = $this->customerMatch->renderOfflineRetractionsCsv($dataset);

        $timestamp = now('Asia/Dubai')->format('Y-m-d_Hi');
        $filename = "google-ads-conversion-retractions-{$timestamp}.csv";

        $actor = Auth::user();
        $this->customerMatch->recordExport(
            $actor?->id,
            $actor?->name,
            'plain',
            'gclid_retraction',
            $filters,
            [
                'raw_records_scanned' => $dataset['raw_records_scanned'],
                'duplicates_merged' => $dataset['duplicates_merged'],
                'excluded_count' => $dataset['excluded_count'],
            ],
            [
                'exported_count' => $dataset['exported_count'],
                'email_count' => 0,
                'phone_count' => 0,
                'both_count' => 0,
            ],
            $filename
        );

        $this->audit->log(
            section: 'marketing',
            action: 'google_ads_retractions_exported',
            settingKey: 'customer_match:gclid_retraction',
            oldValue: null,
            newValue: [
                'filename' => $filename,
                'conversion_name' => $dataset['conversion_name'],
                'exported_count' => $dataset['exported_count'],
            ],
            summary: "Exported Google Ads Conversion Retractions CSV ({$dataset['exported_count']} cancelled/no-show adjustments)",
        );

        return response($csvContent, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    /**
     * Download Meta (Facebook / Instagram) Custom Audience Multi-Key CSV (Plain or SHA-256).
     */
    public function exportMetaAudience(Request $request): Response
    {
        $format = in_array((string) $request->input('format', 'plain'), GoogleAdsCustomerMatchService::VALID_FORMATS, true)
            ? (string) $request->input('format', 'plain')
            : 'plain';

        $audience = $this->customerMatch->buildAudience($this->extractFilters($request));
        $csvData = $this->customerMatch->buildMetaCustomAudienceDataset($audience['contacts'], $format);
        $csvContent = $this->customerMatch->renderCsvString($csvData['headers'], $csvData['rows']);

        $timestamp = now('Asia/Dubai')->format('Y-m-d_Hi');
        $filename = "meta-custom-audience-{$format}-{$timestamp}.csv";

        $actor = Auth::user();
        $this->customerMatch->recordExport(
            $actor?->id,
            $actor?->name,
            $format,
            'meta_multi_key',
            $audience['filters'],
            $audience['stats'],
            $csvData,
            $filename
        );

        $this->audit->log(
            section: 'marketing',
            action: 'meta_custom_audience_exported',
            settingKey: "meta_custom_audience:{$format}",
            oldValue: null,
            newValue: [
                'filename' => $filename,
                'exported_count' => $csvData['exported_count'],
                'duplicates_merged' => $audience['stats']['duplicates_merged'],
                'format' => $format,
            ],
            summary: "Exported Meta Custom Audience CSV ({$csvData['exported_count']} unique contacts, {$format})",
        );

        return response($csvContent, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    /**
     * Suppress (opt-out) one or both identifiers (email and/or phone) from all future Customer Match exports
     * and automatically push removal to active Google Data Manager API v1 connections when configured.
     */
    public function storeSuppression(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['nullable', 'string', 'max:254'],
            'phone' => ['nullable', 'string', 'max:40'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $reason = trim((string) ($validated['reason'] ?? '')) ?: 'Manual opt-out / excluded by admin';
        $added = 0;
        $emailHashes = [];
        $phoneHashes = [];

        if (! empty($validated['email'])) {
            $emailRes = $this->customerMatch->normalizeEmail($validated['email'], false);
            if ($emailRes['valid'] && $emailRes['sha256'] !== null) {
                CustomerMatchSuppression::updateOrCreate(
                    ['identifier_hash' => $emailRes['sha256']],
                    [
                        'identifier_type' => 'email',
                        'identifier_masked' => $this->customerMatch->maskIdentifier('email', (string) $emailRes['canonical']),
                        'reason' => $reason,
                        'created_by' => Auth::id(),
                    ]
                );
                $emailHashes[] = $emailRes['sha256'];
                $added++;
            }
        }

        if (! empty($validated['phone'])) {
            $phoneRes = $this->customerMatch->normalizePhone($validated['phone'], null, false);
            if ($phoneRes['valid'] && $phoneRes['sha256'] !== null) {
                CustomerMatchSuppression::updateOrCreate(
                    ['identifier_hash' => $phoneRes['sha256']],
                    [
                        'identifier_type' => 'phone',
                        'identifier_masked' => $this->customerMatch->maskIdentifier('phone', (string) $phoneRes['e164']),
                        'reason' => $reason,
                        'created_by' => Auth::id(),
                    ]
                );
                $phoneHashes[] = $phoneRes['sha256'];
                $added++;
            }
        }

        if ($added === 0) {
            return back()->with('error', 'Please enter a valid Email address or E.164 Phone number (e.g. +971501234567) to suppress.');
        }

        // Immediately propagate removal to any active Google Data Manager API v1 connection
        $apiRemovedCount = 0;
        if (SchemaCache::hasTable('google_ads_customer_match_connections')) {
            $apiConnections = GoogleAdsCustomerMatchConnection::query()
                ->where('is_active', true)
                ->where('auto_push_removals', true)
                ->get();

            foreach ($apiConnections as $conn) {
                if ($conn->hasApiPushEnabled() && $conn->hasApiCredentialsConfigured()) {
                    $rem = $this->syncService->pushSuppressionRemovalToGoogle($conn, $emailHashes, $phoneHashes, Auth::id());
                    if ($rem['success']) {
                        $apiRemovedCount++;
                    }
                }
            }
        }

        $this->audit->log(
            section: 'marketing',
            action: 'customer_match_suppressed',
            settingKey: 'customer_match_suppressions',
            newValue: [
                'identifiers_suppressed' => $added,
                'api_removals_pushed' => $apiRemovedCount,
                'reason' => $reason,
            ],
            summary: "Added {$added} identifier(s) to Google Ads Customer Match suppression list.",
        );

        $suffix = $apiRemovedCount > 0 ? " Immediate API removal pushed to {$apiRemovedCount} Google Ads destination(s)." : '';

        return back()->with('success', "Suppressed {$added} identifier(s). They will automatically be excluded from all future Customer Match lists.{$suffix}");
    }

    /**
     * Remove an identifier from the Customer Match suppression list.
     */
    public function destroySuppression(int $id): RedirectResponse
    {
        $record = CustomerMatchSuppression::findOrFail($id);
        $masked = $record->identifier_masked;
        $type = $record->identifier_type;
        $record->delete();

        $this->audit->log(
            section: 'marketing',
            action: 'customer_match_suppression_removed',
            settingKey: 'customer_match_suppressions',
            oldValue: ['type' => $type, 'masked' => $masked],
            summary: "Restored {$type} ({$masked}) to Google Ads Customer Match eligibility.",
        );

        return back()->with('success', "Restored {$masked} — contact is eligible for Customer Match exports again.");
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateConnectionPayload(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'google_ads_customer_id' => ['required', 'string', 'max:32'],
            'google_ads_account_name' => ['nullable', 'string', 'max:140'],
            'login_customer_id' => ['nullable', 'string', 'max:32'],
            'audience_list_name' => ['nullable', 'string', 'max:160'],
            'product_destination_id' => ['nullable', 'string', 'max:64'],
            'sync_mode' => ['required', 'string', Rule::in(GoogleAdsDataManagerSyncService::VALID_SYNC_MODES)],
            'basic_auth_username' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9._\-@]+$/'],
            'basic_auth_password' => ['nullable', 'string', 'min:12', 'max:128'],
            'csv_template' => ['required', 'string', Rule::in(GoogleAdsCustomerMatchService::VALID_TEMPLATES)],
            'csv_format' => ['required', 'string', Rule::in(GoogleAdsCustomerMatchService::VALID_FORMATS)],
            'default_ad_user_data_consent' => ['required', 'string', Rule::in(GoogleAdsDataManagerSyncService::VALID_CONSENT_ENUMS)],
            'default_ad_personalization_consent' => ['required', 'string', Rule::in(GoogleAdsDataManagerSyncService::VALID_CONSENT_ENUMS)],
            'membership_lifespan_days' => ['nullable', 'integer', 'min:1', 'max:540'],
            'api_auth_type' => ['required', 'string', Rule::in(GoogleAdsDataManagerSyncService::VALID_API_AUTH_TYPES)],
            'oauth_client_id' => ['nullable', 'string', 'max:255'],
            'oauth_client_secret' => ['nullable', 'string', 'max:500'],
            'oauth_refresh_token' => ['nullable', 'string', 'max:2000'],
            'service_account_json' => ['nullable', 'string', 'max:20000'],
            'sync_frequency' => ['required', 'string', Rule::in(GoogleAdsDataManagerSyncService::VALID_FREQUENCIES)],
        ]);
    }

    /**
     * Extract per-connection audience filter configuration.
     *
     * @return array<string, mixed>
     */
    protected function extractConnectionFilters(Request $request): array
    {
        return $this->customerMatch->normalizeFilters([
            'sources' => $request->input('conn_sources', GoogleAdsCustomerMatchService::DEFAULT_SOURCES),
            'booking_statuses' => $request->input('conn_booking_statuses', []),
            'whatsapp_statuses' => $request->input('conn_whatsapp_statuses', []),
            'identifier_mode' => $request->input('conn_identifier_mode', 'any'),
            'tour_id' => $request->input('conn_tour_id'),
            'exclude_test_and_internal' => $request->has('conn_exclude_test_and_internal')
                ? $request->boolean('conn_exclude_test_and_internal')
                : true,
            'respect_suppressions' => $request->has('conn_respect_suppressions')
                ? $request->boolean('conn_respect_suppressions')
                : true,
            'exclude_eea' => $request->boolean('conn_exclude_eea', false),
            'only_gclid' => $request->boolean('conn_only_gclid', false),
        ]);
    }

    /**
     * Extract request query filters while honoring checkbox semantics on explicit filter submissions.
     *
     * @return array<string, mixed>
     */
    protected function extractFilters(Request $request): array
    {
        $hasSubmitted = $request->boolean('filter_applied');

        return [
            'sources' => $request->input('sources', GoogleAdsCustomerMatchService::DEFAULT_SOURCES),
            'booking_statuses' => $request->input('booking_statuses', []),
            'whatsapp_statuses' => $request->input('whatsapp_statuses', []),
            'identifier_mode' => $request->input('identifier_mode', 'any'),
            'from_date' => $request->input('from_date'),
            'to_date' => $request->input('to_date'),
            'tour_id' => $request->input('tour_id'),
            'search' => $request->input('search', ''),
            'exclude_test_and_internal' => $hasSubmitted
                ? $request->boolean('exclude_test_and_internal')
                : ($request->has('exclude_test_and_internal') ? $request->boolean('exclude_test_and_internal') : true),
            'respect_suppressions' => $hasSubmitted
                ? $request->boolean('respect_suppressions')
                : ($request->has('respect_suppressions') ? $request->boolean('respect_suppressions') : true),
            'exclude_eea' => $request->boolean('exclude_eea'),
            'only_gclid' => $request->boolean('only_gclid'),
        ];
    }
}
