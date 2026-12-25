<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CustomerMatchExport;
use App\Models\CustomerMatchSuppression;
use App\Services\GoogleAdsCustomerMatchService;
use App\Services\Governance\ConfigAuditService;
use App\Services\SettingsService;
use App\Support\SchemaCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AdminCustomerMatchController extends Controller
{
    public function __construct(
        protected GoogleAdsCustomerMatchService $customerMatch,
        protected ConfigAuditService $audit,
        protected SettingsService $settings,
    ) {}

    /**
     * Display the Google Ads Customer Match Management Hub.
     */
    public function index(Request $request)
    {
        $audience = $this->customerMatch->buildAudience($this->extractFilters($request));

        $activeTab = in_array((string) $request->input('tab', 'eligible'), ['eligible', 'excluded', 'suppressions', 'history'], true)
            ? (string) $request->input('tab', 'eligible')
            : 'eligible';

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

        return view('admin.marketing.customer-match', [
            'filters' => $audience['filters'],
            'stats' => $audience['stats'],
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
     * Suppress (opt-out) one or both identifiers (email and/or phone) from all future Customer Match exports.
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
                $added++;
            }
        }

        if ($added === 0) {
            return back()->with('error', 'Please enter a valid Email address or E.164 Phone number (e.g. +971501234567) to suppress.');
        }

        $this->audit->log(
            section: 'marketing',
            action: 'customer_match_suppressed',
            settingKey: 'customer_match_suppressions',
            newValue: ['identifiers_suppressed' => $added, 'reason' => $reason],
            summary: "Added {$added} identifier(s) to Google Ads Customer Match suppression list.",
        );

        return back()->with('success', "Suppressed {$added} identifier(s). They will automatically be excluded from all future Customer Match lists.");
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
