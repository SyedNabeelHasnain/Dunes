<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Contact;
use App\Models\Subscriber;
use App\Models\Tier;
use App\Models\Tour;
use App\Models\VisitorSessionRecording;
use App\Models\WhatsappInquiry;
use App\Models\WhatsappMessageTemplate;
use App\Support\SchemaCache;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class CrmCustomer360Service
{
    public const LIFECYCLE_STAGES = [
        'VIP Repeat',
        'Confirmed Guest',
        'Pending / Active Lead',
        'Abandoned Checkout',
        'Subscriber',
    ];

    public function __construct(
        protected GoogleAdsCustomerMatchService $customerMatch,
        protected BookingPricingService $pricingService,
    ) {}

    /**
     * Compute deterministic 20-char SHA-256 cluster key from canonical email & E.164 phone.
     */
    public function computeClusterKey(?string $email, ?string $phone): string
    {
        $e = ($email ?? '') ?: '';
        $p = ($phone ?? '') ?: '';

        return substr(hash('sha256', $e.'|'.$p), 0, 20);
    }

    /**
     * Build the unified Customer 360° Directory across all 5 first-party sources,
     * enriched with deterministic cluster_key, VIP Repeat badge, lifecycle stage, and executive KPIs.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *   customers: list<array<string, mixed>>,
     *   kpis: array<string, mixed>,
     *   filters: array<string, mixed>,
     *   audience_stats: array<string, mixed>
     * }
     */
    public function listCustomers(array $filters = []): array
    {
        $audienceFilters = array_merge($filters, [
            'sources' => $filters['sources'] ?? GoogleAdsCustomerMatchService::VALID_SOURCES,
        ]);

        // Filter search & lifecycle_stage after enrichment so stage/VIP filtering and KPI totals remain accurate
        $requestedStage = trim((string) ($filters['lifecycle_stage'] ?? ''));
        $onlyVip = ! empty($filters['only_vip']);
        $audience = $this->customerMatch->buildAudience($audienceFilters);

        $enrichedAll = [];
        $vipCount = 0;
        $confirmedGuestsCount = 0;
        $activeLeadsCount = 0;
        $abandonedCount = 0;
        $subscribersCount = 0;
        $totalLtv = 0.0;
        $payingCustomers = 0;
        $gclidCount = 0;

        foreach ($audience['contacts'] as $c) {
            $email = $c['email'] ?? null;
            $phone = $c['phone'] ?? null;
            $clusterKey = $this->computeClusterKey($email, $phone);

            $sources = is_array($c['sources'] ?? null) ? $c['sources'] : [];
            $statuses = is_array($c['statuses'] ?? null) ? $c['statuses'] : [];
            $references = is_array($c['references'] ?? null) ? $c['references'] : [];
            $mergedCount = (int) ($c['merged_count'] ?? 1);
            $totalValue = round((float) ($c['total_booking_value'] ?? 0.0), 2);

            // Count non-draft booking references inside the cluster
            $bookingRefCount = 0;
            foreach ($references as $ref) {
                $upperRef = strtoupper((string) $ref);
                if (! str_starts_with($upperRef, 'WA-')
                    && ! str_starts_with($upperRef, 'INQ-')
                    && ! str_starts_with($upperRef, 'SUB-')
                    && ! str_starts_with($upperRef, 'DFT')
                    && ! str_starts_with($upperRef, 'DRAFT-')) {
                    $bookingRefCount++;
                }
            }

            $hasBookingSource = in_array('booking', $sources, true);
            $hasConfirmedBooking = $hasBookingSource
                && (in_array('confirmed', $statuses, true) || in_array('completed', $statuses, true));

            $isVip = ($mergedCount >= 2 && ($hasBookingSource || $bookingRefCount >= 1))
                || $bookingRefCount >= 2
                || $totalValue >= 1000.0;

            if ($isVip) {
                $lifecycleStage = 'VIP Repeat';
                $vipCount++;
            } elseif ($hasConfirmedBooking) {
                $lifecycleStage = 'Confirmed Guest';
                $confirmedGuestsCount++;
            } elseif ($hasBookingSource || in_array('whatsapp_lead', $sources, true) || in_array('contact_inquiry', $sources, true)) {
                $lifecycleStage = 'Pending / Active Lead';
                $activeLeadsCount++;
            } elseif (in_array('incomplete_booking', $sources, true)) {
                $lifecycleStage = 'Abandoned Checkout';
                $abandonedCount++;
            } else {
                $lifecycleStage = 'Subscriber';
                $subscribersCount++;
            }

            if ($totalValue > 0) {
                $totalLtv += $totalValue;
                $payingCustomers++;
            }
            if (! empty($c['has_gclid'])) {
                $gclidCount++;
            }

            $fullName = trim(((string) ($c['first_name'] ?? '')).' '.((string) ($c['last_name'] ?? '')));
            $displayName = $fullName !== '' ? $fullName : ($email ?: ($phone ?: 'Guest'));
            $waDigits = $phone ? (preg_replace('/\D+/', '', $phone) ?? '') : '';

            $enriched = array_merge($c, [
                'cluster_key' => $clusterKey,
                'display_name' => $displayName,
                'booking_count' => $bookingRefCount,
                'is_vip' => $isVip,
                'vip_badge' => $isVip ? 'VIP Repeat' : null,
                'lifecycle_stage' => $lifecycleStage,
                'wa_digits' => $waDigits,
                'wa_url' => $waDigits !== '' ? 'https://wa.me/'.$waDigits : null,
            ]);

            $enrichedAll[] = $enriched;
        }

        $filtered = array_values(array_filter($enrichedAll, static function (array $item) use ($requestedStage, $onlyVip): bool {
            if ($onlyVip && empty($item['is_vip'])) {
                return false;
            }
            if ($requestedStage !== '' && strcasecmp((string) $item['lifecycle_stage'], $requestedStage) !== 0) {
                return false;
            }

            return true;
        }));

        return [
            'customers' => $filtered,
            'kpis' => [
                'total_customers' => count($enrichedAll),
                'filtered_count' => count($filtered),
                'vip_repeat_count' => $vipCount,
                'confirmed_guests_count' => $confirmedGuestsCount,
                'active_leads_count' => $activeLeadsCount,
                'abandoned_checkouts_count' => $abandonedCount,
                'subscribers_count' => $subscribersCount,
                'total_ltv_aed' => round($totalLtv, 2),
                'avg_ltv_aed' => $payingCustomers > 0 ? round($totalLtv / $payingCustomers, 2) : 0.0,
                'gclid_attributed_count' => $gclidCount,
                'duplicates_merged' => (int) ($audience['stats']['duplicates_merged'] ?? 0),
            ],
            'filters' => array_merge($audience['filters'], [
                'lifecycle_stage' => $requestedStage,
                'only_vip' => $onlyVip,
            ]),
            'audience_stats' => $audience['stats'],
        ];
    }

    /**
     * Load a single unified customer's complete chronological 360° timeline across Bookings (including drafts),
     * WhatsApp Inquiries, Contacts, Subscribers, VisitorSessionRecordings, and pre-rendered WhatsApp template links.
     *
     * @return ?array{
     *   customer: array<string, mixed>,
     *   bookings: Collection<int, Booking>,
     *   whatsapp_leads: Collection<int, WhatsappInquiry>,
     *   contacts: Collection<int, Contact>,
     *   subscribers: Collection<int, Subscriber>,
     *   recordings: Collection<int, VisitorSessionRecording>,
     *   session_recordings: Collection<int, VisitorSessionRecording>,
     *   timeline: list<array<string, mixed>>,
     *   whatsapp_templates: list<array<string, mixed>>
     * }
     */
    public function getCustomerTimeline(string $clusterKey): ?array
    {
        $cleanKey = strtolower(trim($clusterKey));
        if ($cleanKey === '') {
            return null;
        }

        $directory = $this->listCustomers();
        $customer = collect($directory['customers'])->firstWhere('cluster_key', $cleanKey);

        if ($customer === null) {
            $fallbackDir = $this->listCustomers([
                'exclude_test_and_internal' => false,
                'respect_suppressions' => false,
            ]);
            $customer = collect($fallbackDir['customers'])->firstWhere('cluster_key', $cleanKey);
        }

        if ($customer === null) {
            return null;
        }

        $targetEmail = $customer['email'] ?? null;
        $targetPhone = $customer['phone'] ?? null;
        $phoneDigits = $targetPhone ? (preg_replace('/\D+/', '', $targetPhone) ?? '') : '';
        $phoneTail = strlen($phoneDigits) >= 8 ? substr($phoneDigits, -8) : $phoneDigits;

        $matchesIdentity = function (?string $rawEmail, ?string $rawPhone, ?string $countryHint = null) use ($targetEmail, $targetPhone): bool {
            if ($targetEmail !== null && trim((string) $rawEmail) !== '') {
                $eRes = $this->customerMatch->normalizeEmail($rawEmail, false);
                if ($eRes['valid'] && $eRes['canonical'] === $targetEmail) {
                    return true;
                }
            }
            if ($targetPhone !== null && trim((string) $rawPhone) !== '') {
                $pRes = $this->customerMatch->normalizePhone($rawPhone, $countryHint, false);
                if ($pRes['valid'] && $pRes['e164'] === $targetPhone) {
                    return true;
                }
            }

            return false;
        };

        // 1. Bookings & Incomplete Checkout Drafts
        $bookings = collect();
        if (SchemaCache::hasTable('bookings')) {
            $bQuery = Booking::with(['tour', 'tier', 'driver', 'vehicle', 'partner'])
                ->where(function ($q) use ($targetEmail, $phoneTail): void {
                    if ($targetEmail !== null) {
                        if (str_ends_with($targetEmail, '@gmail.com')) {
                            $q->orWhereRaw('LOWER(email) LIKE ?', ['%@gmail.com'])
                                ->orWhereRaw('LOWER(email) LIKE ?', ['%@googlemail.com']);
                        } else {
                            $q->orWhereRaw('LOWER(TRIM(email)) = ?', [$targetEmail]);
                        }
                    }
                    if ($phoneTail !== '') {
                        $q->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', '') LIKE ?", ['%'.$phoneTail.'%']);
                    }
                })
                ->orderByDesc('created_at')
                ->get();

            $bookings = $bQuery->filter(fn (Booking $b): bool => $matchesIdentity($b->email, $b->phone, $b->ip_location))->values();
        }

        // 2. WhatsApp Inquiries
        $whatsappLeads = collect();
        if (SchemaCache::hasTable('whatsapp_inquiries')) {
            $hasWaEmail = SchemaCache::hasColumn('whatsapp_inquiries', 'email');
            $wQuery = WhatsappInquiry::query()
                ->where(function ($q) use ($targetEmail, $phoneTail, $hasWaEmail): void {
                    if ($targetEmail !== null && $hasWaEmail) {
                        if (str_ends_with($targetEmail, '@gmail.com')) {
                            $q->orWhereRaw('LOWER(email) LIKE ?', ['%@gmail.com'])
                                ->orWhereRaw('LOWER(email) LIKE ?', ['%@googlemail.com']);
                        } else {
                            $q->orWhereRaw('LOWER(TRIM(email)) = ?', [$targetEmail]);
                        }
                    }
                    if ($phoneTail !== '') {
                        $q->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', '') LIKE ?", ['%'.$phoneTail.'%']);
                    }
                })
                ->orderByDesc('created_at')
                ->get();

            $whatsappLeads = $wQuery->filter(fn (WhatsappInquiry $w): bool => $matchesIdentity($w->email, $w->phone, $w->country))->values();
        }

        // 3. Clean Contact Inquiries
        $contacts = collect();
        if (SchemaCache::hasTable('contacts')) {
            $cQuery = Contact::query()
                ->clean()
                ->where(function ($q) use ($targetEmail, $phoneTail): void {
                    if ($targetEmail !== null) {
                        if (str_ends_with($targetEmail, '@gmail.com')) {
                            $q->orWhereRaw('LOWER(email) LIKE ?', ['%@gmail.com'])
                                ->orWhereRaw('LOWER(email) LIKE ?', ['%@googlemail.com']);
                        } else {
                            $q->orWhereRaw('LOWER(TRIM(email)) = ?', [$targetEmail]);
                        }
                    }
                    if ($phoneTail !== '') {
                        $q->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', '') LIKE ?", ['%'.$phoneTail.'%']);
                    }
                })
                ->orderByDesc('created_at')
                ->get();

            $contacts = $cQuery->filter(fn (Contact $c): bool => $matchesIdentity($c->email, $c->phone))->values();
        }

        // 4. Subscribers
        $subscribers = collect();
        if (SchemaCache::hasTable('subscribers')) {
            $sQuery = Subscriber::query()
                ->where(function ($q) use ($targetEmail, $phoneTail): void {
                    if ($targetEmail !== null) {
                        if (str_ends_with($targetEmail, '@gmail.com')) {
                            $q->orWhereRaw('LOWER(email) LIKE ?', ['%@gmail.com'])
                                ->orWhereRaw('LOWER(email) LIKE ?', ['%@googlemail.com']);
                        } else {
                            $q->orWhereRaw('LOWER(TRIM(email)) = ?', [$targetEmail]);
                        }
                    }
                    if ($phoneTail !== '') {
                        $q->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', '') LIKE ?", ['%'.$phoneTail.'%']);
                    }
                })
                ->orderByDesc('created_at')
                ->get();

            $subscribers = $sQuery->filter(fn (Subscriber $s): bool => $matchesIdentity($s->email, $s->phone, $s->country))->values();
        }

        // 5. Visitor Session Recordings (matched by gclid or request_log_id / request_logs.session_id)
        $recordings = collect();
        if (SchemaCache::hasTable('visitor_session_recordings')) {
            $gclids = array_values(array_unique(array_filter(array_merge(
                $bookings->pluck('gclid')->all(),
                $whatsappLeads->pluck('gclid')->all(),
                $contacts->pluck('gclid')->all(),
            ), static fn ($v): bool => is_string($v) && trim($v) !== '')));

            $requestLogIds = array_values(array_unique(array_filter(array_merge(
                $bookings->pluck('request_log_id')->all(),
                $whatsappLeads->pluck('request_log_id')->all(),
                $contacts->pluck('request_log_id')->all(),
            ), static fn ($v): bool => is_numeric($v) && (int) $v > 0)));

            $sessionIdsFromLogs = [];
            if (! empty($requestLogIds) && SchemaCache::hasTable('request_logs') && SchemaCache::hasColumn('request_logs', 'session_id')) {
                $sessionIdsFromLogs = DB::table('request_logs')
                    ->whereIn('id', $requestLogIds)
                    ->whereNotNull('session_id')
                    ->where('session_id', '!=', '')
                    ->pluck('session_id')
                    ->all();
            }

            $hasRecGclid = SchemaCache::hasColumn('visitor_session_recordings', 'gclid');
            $hasRecReqLogId = SchemaCache::hasColumn('visitor_session_recordings', 'request_log_id');
            $hasRecSessionId = SchemaCache::hasColumn('visitor_session_recordings', 'session_id');

            $canMatchRecording = ($hasRecGclid && ! empty($gclids))
                || ($hasRecReqLogId && ! empty($requestLogIds))
                || ($hasRecSessionId && ! empty($sessionIdsFromLogs));

            if ($canMatchRecording) {
                $recordings = VisitorSessionRecording::query()
                    ->where(function ($q) use ($hasRecGclid, $gclids, $hasRecReqLogId, $requestLogIds, $hasRecSessionId, $sessionIdsFromLogs): void {
                        if ($hasRecGclid && ! empty($gclids)) {
                            $q->orWhereIn('gclid', $gclids);
                        }
                        if ($hasRecReqLogId && ! empty($requestLogIds)) {
                            $q->orWhereIn('request_log_id', $requestLogIds);
                        }
                        if ($hasRecSessionId && ! empty($sessionIdsFromLogs)) {
                            $q->orWhereIn('session_id', $sessionIdsFromLogs);
                        }
                    })
                    ->orderByDesc('created_at')
                    ->limit(30)
                    ->get();
            }
        }

        // 6. Build Unified Chronological Timeline
        $timeline = [];

        foreach ($bookings as $b) {
            $isDraft = strtolower((string) $b->status) === 'draft';
            $timeline[] = [
                'type' => $isDraft ? 'incomplete_booking' : 'booking',
                'model_id' => (int) $b->id,
                'reference' => (string) $b->reference,
                'status' => strtolower((string) $b->status),
                'title' => ($isDraft ? 'Incomplete Checkout Draft: ' : 'Booking: ').($b->tour_name ?: 'Desert Safari'),
                'subtitle' => trim(implode(' · ', array_filter([
                    $b->tier_name,
                    $b->tour_date ? 'Tour Date: '.$b->tour_date->format('M d, Y') : null,
                    ((int) $b->adults + (int) $b->children).' Guests',
                    $b->pickup_location ? 'Pickup: '.$b->pickup_location : null,
                ]))),
                'amount_aed' => (float) $b->total,
                'payment_status' => (string) ($b->payment_status ?? 'unpaid'),
                'gclid' => $b->gclid ?: null,
                'traffic_channel' => $b->traffic_channel ?: null,
                'timestamp' => $b->created_at?->toIso8601String() ?? '',
                'formatted_time' => $b->created_at?->timezone('Asia/Dubai')->format('M d, Y · h:i A') ?? '—',
                'admin_url' => Route::has('admin.bookings.show') && ! $isDraft
                    ? route('admin.bookings.show', $b->id)
                    : (Route::has('admin.bookings.drafts') ? route('admin.bookings.drafts', ['search' => $b->reference]) : null),
            ];
        }

        foreach ($whatsappLeads as $w) {
            $timeline[] = [
                'type' => 'whatsapp_lead',
                'model_id' => (int) $w->id,
                'reference' => (string) ($w->ref_code ?: 'WA-'.$w->id),
                'status' => strtolower((string) ($w->status ?: 'new')),
                'title' => 'WhatsApp Lead: '.($w->tour_name ?: 'General Safari Inquiry'),
                'subtitle' => trim(implode(' · ', array_filter([
                    $w->message_text ? Str::limit($w->message_text, 110) : null,
                    $w->first_responded_at ? 'Responded '.$w->first_responded_at->timezone('Asia/Dubai')->format('M d H:i') : 'Awaiting Response',
                ]))),
                'amount_aed' => null,
                'payment_status' => null,
                'gclid' => $w->gclid ?: null,
                'traffic_channel' => $w->traffic_channel ?: 'WhatsApp',
                'timestamp' => $w->created_at?->toIso8601String() ?? '',
                'formatted_time' => $w->created_at?->timezone('Asia/Dubai')->format('M d, Y · h:i A') ?? '—',
                'admin_url' => null,
            ];
        }

        foreach ($contacts as $c) {
            $timeline[] = [
                'type' => 'contact_inquiry',
                'model_id' => (int) $c->id,
                'reference' => 'INQ-'.$c->id,
                'status' => strtolower((string) ($c->status ?: 'new')),
                'title' => 'Website Contact Form: '.($c->subject ?: 'Customer Inquiry'),
                'subtitle' => Str::limit((string) $c->message, 130),
                'amount_aed' => null,
                'payment_status' => null,
                'gclid' => $c->gclid ?: null,
                'traffic_channel' => $c->traffic_channel ?: null,
                'timestamp' => $c->created_at?->toIso8601String() ?? '',
                'formatted_time' => $c->created_at?->timezone('Asia/Dubai')->format('M d, Y · h:i A') ?? '—',
                'admin_url' => Route::has('admin.inquiries.show') ? route('admin.inquiries.show', $c->id) : null,
            ];
        }

        foreach ($subscribers as $s) {
            $timeline[] = [
                'type' => 'subscriber',
                'model_id' => (int) $s->id,
                'reference' => 'SUB-'.$s->id,
                'status' => strtolower((string) ($s->status ?: 'subscribed')),
                'title' => 'Newsletter Subscription ('.($s->source ?: 'Website').')',
                'subtitle' => 'Email: '.$s->email,
                'amount_aed' => null,
                'payment_status' => null,
                'gclid' => null,
                'traffic_channel' => $s->source ?: null,
                'timestamp' => $s->created_at?->toIso8601String() ?? '',
                'formatted_time' => $s->created_at?->timezone('Asia/Dubai')->format('M d, Y · h:i A') ?? '—',
                'admin_url' => null,
            ];
        }

        foreach ($recordings as $r) {
            $ts = $r->started_at ?: $r->created_at;
            $timeline[] = [
                'type' => 'session_recording',
                'model_id' => (int) $r->id,
                'reference' => 'REC-'.$r->id,
                'status' => strtolower((string) ($r->status ?: 'recorded')),
                'title' => 'Visitor Session Replay ('.$r->formatted_duration.' · '.((int) $r->pages_count).' pages)',
                'subtitle' => 'Landing: '.$r->clean_landing_page.' · Scroll: '.((int) $r->max_scroll_percent).'% · Clicks: '.((int) $r->clicks_count),
                'amount_aed' => null,
                'payment_status' => null,
                'gclid' => $r->gclid ?: null,
                'traffic_channel' => $r->normalized_channel,
                'timestamp' => $ts?->toIso8601String() ?? '',
                'formatted_time' => $ts?->timezone('Asia/Dubai')->format('M d, Y · h:i A') ?? '—',
                'admin_url' => Route::has('admin.analytics.recordings.index')
                    ? route('admin.analytics.recordings.index', ['search' => $r->session_id])
                    : null,
            ];
        }

        usort($timeline, static fn (array $a, array $b): int => strcmp((string) $b['timestamp'], (string) $a['timestamp']));

        // 7. Pre-rendered Smart WhatsApp Closing & Dispatch Templates
        $latestNonDraftBooking = $bookings->first(fn (Booking $b) => strtolower((string) $b->status) !== 'draft');
        $latestAnyBooking = $latestNonDraftBooking ?: $bookings->first();
        $latestWa = $whatsappLeads->first();

        $templateContext = $this->buildTemplateContext(
            guestName: (string) $customer['display_name'],
            booking: $latestAnyBooking,
            lead: $latestWa
        );

        $renderedTemplates = $this->renderTemplatesForPhone((string) ($customer['wa_digits'] ?? ''), $templateContext);

        return [
            'customer' => $customer,
            'bookings' => $bookings,
            'whatsapp_leads' => $whatsappLeads,
            'contacts' => $contacts,
            'subscribers' => $subscribers,
            'recordings' => $recordings,
            'session_recordings' => $recordings,
            'timeline' => $timeline,
            'whatsapp_templates' => $renderedTemplates,
        ];
    }

    /**
     * Query WhatsApp sales leads, detect SLA breaches, compute sales desk velocity KPIs,
     * and build 1-click `wa.me` deep links for every lead across active Smart WhatsApp Templates.
     *
     * @return array{
     *   sla_minutes: int,
     *   stats: array<string, mixed>,
     *   leads: list<array<string, mixed>>,
     *   templates: Collection<int, WhatsappMessageTemplate>
     * }
     */
    public function getSalesPipelineAndSlas(int $slaMinutes = 15): array
    {
        $slaMinutes = max(1, $slaMinutes);
        $slaCutoff = now()->subMinutes($slaMinutes);

        $templates = SchemaCache::hasTable('whatsapp_message_templates')
            ? WhatsappMessageTemplate::query()->where('is_active', true)->orderBy('id')->get()
            : collect();

        if (! SchemaCache::hasTable('whatsapp_inquiries')) {
            return [
                'sla_minutes' => $slaMinutes,
                'stats' => [
                    'total_leads' => 0,
                    'converted_count' => 0,
                    'pending_count' => 0,
                    'sla_breached_count' => 0,
                    'responded_count' => 0,
                    'avg_response_minutes' => 0.0,
                    'conversion_rate_pct' => 0.0,
                ],
                'leads' => [],
                'templates' => $templates,
            ];
        }

        $allLeads = WhatsappInquiry::query()
            ->orderByDesc('created_at')
            ->limit(250)
            ->get();

        $totalLeads = $allLeads->count();
        $convertedCount = 0;
        $pendingCount = 0;
        $slaBreachedCount = 0;
        $respondedCount = 0;
        $responseMinutesSum = 0.0;
        $responseSamples = 0;

        $enrichedLeads = [];

        foreach ($allLeads as $lead) {
            $rawStatus = strtolower(trim((string) ($lead->status ?? '')));
            $isConverted = ($rawStatus === 'converted' || $lead->converted_booking_id !== null);
            $isSlaBreached = ($rawStatus === 'new' || $rawStatus === '')
                && $lead->first_responded_at === null
                && $lead->converted_booking_id === null
                && $lead->created_at !== null
                && $lead->created_at->lte($slaCutoff);

            if ($isConverted) {
                $convertedCount++;
            } elseif ($rawStatus !== 'closed') {
                $pendingCount++;
            }

            if ($isSlaBreached) {
                $slaBreachedCount++;
            }

            $responseMins = null;
            if ($lead->first_responded_at !== null) {
                $respondedCount++;
                if ($lead->created_at !== null) {
                    $responseMins = round(max(0, $lead->created_at->diffInSeconds($lead->first_responded_at, false)) / 60, 1);
                    $responseMinutesSum += $responseMins;
                    $responseSamples++;
                }
            }

            $phoneRes = $this->customerMatch->normalizePhone($lead->phone, $lead->country, false);
            $e164 = $phoneRes['valid'] ? (string) $phoneRes['e164'] : trim((string) $lead->phone);
            $digits = preg_replace('/\D+/', '', $e164) ?? '';

            $guestName = trim((string) ($lead->name ?? ''));
            if ($guestName === '' || strcasecmp($guestName, 'N/A') === 0) {
                $guestName = 'Valued Guest';
            }

            $context = $this->buildTemplateContext(
                guestName: $guestName,
                booking: null,
                lead: $lead
            );

            $templateLinks = [];
            foreach ($templates as $tpl) {
                $rendered = $tpl->renderMessage($context);
                $templateLinks[] = [
                    'id' => (int) $tpl->id,
                    'slug' => (string) $tpl->slug,
                    'name' => (string) $tpl->name,
                    'category' => (string) $tpl->category,
                    'rendered_text' => $rendered,
                    'wa_url' => $digits !== '' ? 'https://wa.me/'.$digits.'?text='.rawurlencode($rendered) : null,
                ];
            }

            $defaultWaUrl = $templateLinks[0]['wa_url'] ?? ($digits !== '' ? 'https://wa.me/'.$digits : null);
            $ageMinutes = $lead->created_at ? (int) max(0, round($lead->created_at->diffInMinutes(now()))) : 0;

            $enrichedLeads[] = [
                'model' => $lead,
                'id' => (int) $lead->id,
                'ref_code' => (string) ($lead->ref_code ?: 'WA-'.$lead->id),
                'name' => (string) ($lead->name ?: 'Prospective Guest'),
                'phone' => (string) ($lead->phone ?: 'N/A'),
                'phone_e164' => $phoneRes['valid'] ? $phoneRes['e164'] : null,
                'email' => $lead->email,
                'tour_name' => (string) ($lead->tour_name ?: 'Desert Safari Inquiry'),
                'message_text' => $lead->message_text,
                'status' => $rawStatus !== '' ? $rawStatus : 'new',
                'is_converted' => $isConverted,
                'is_sla_breached' => $isSlaBreached,
                'age_minutes' => $ageMinutes,
                'response_minutes' => $responseMins,
                'gclid' => $lead->gclid,
                'fbclid' => $lead->fbclid,
                'utm_source' => $lead->utm_source,
                'utm_campaign' => $lead->utm_campaign,
                'traffic_channel' => $lead->traffic_channel,
                'assigned_to' => $lead->assigned_to,
                'converted_booking_id' => $lead->converted_booking_id,
                'first_responded_at' => $lead->first_responded_at,
                'follow_up_at' => $lead->follow_up_at,
                'internal_notes' => $lead->internal_notes,
                'created_at' => $lead->created_at,
                'wa_digits' => $digits,
                'default_wa_url' => $defaultWaUrl,
                'template_links' => $templateLinks,
            ];
        }

        return [
            'sla_minutes' => $slaMinutes,
            'stats' => [
                'total_leads' => $totalLeads,
                'converted_count' => $convertedCount,
                'pending_count' => $pendingCount,
                'sla_breached_count' => $slaBreachedCount,
                'responded_count' => $respondedCount,
                'avg_response_minutes' => $responseSamples > 0 ? round($responseMinutesSum / $responseSamples, 1) : 0.0,
                'conversion_rate_pct' => $totalLeads > 0 ? round(($convertedCount / $totalLeads) * 100, 1) : 0.0,
            ],
            'leads' => $enrichedLeads,
            'templates' => $templates,
        ];
    }

    /**
     * Atomically convert a WhatsApp lead into a real Booking while preserving full GCLID/FBCLID/UTM attribution
     * so offline sales feed directly into Google Ads OCI & Customer Match ROAS attribution.
     *
     * @param  array<string, mixed>  $payload
     */
    public function convertWhatsappLeadToBooking(
        WhatsappInquiry $lead,
        array $payload = [],
        ?int $actorId = null
    ): Booking {
        return DB::transaction(function () use ($lead, $payload, $actorId): Booking {
            $reference = $this->generateUniqueBookingReference();

            $adults = max(1, (int) ($payload['adults'] ?? 1));
            $children = max(0, (int) ($payload['children'] ?? 0));
            $infants = max(0, (int) ($payload['infants'] ?? 0));

            $rawTourDate = $payload['tour_date'] ?? ($payload['date'] ?? null);
            try {
                $tourDate = $rawTourDate
                    ? Carbon::parse((string) $rawTourDate, 'Asia/Dubai')->toDateString()
                    : now('Asia/Dubai')->addDay()->toDateString();
            } catch (\Throwable) {
                $tourDate = now('Asia/Dubai')->addDay()->toDateString();
            }

            // Resolve optional Tour & Tier
            $tour = null;
            if (! empty($payload['tour_id']) && SchemaCache::hasTable('tours')) {
                $tour = Tour::find((int) $payload['tour_id']);
            }
            if ($tour === null && ! empty($lead->tour_name) && SchemaCache::hasTable('tours')) {
                $tour = Tour::query()
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim((string) $lead->tour_name), 'UTF-8')])
                    ->first();
            }

            $tier = null;
            if (! empty($payload['tier_id']) && SchemaCache::hasTable('tiers')) {
                $tier = Tier::find((int) $payload['tier_id']);
            } elseif ($tour !== null && SchemaCache::hasTable('tiers')) {
                $tier = $tour->tiers()->orderBy('tiers.priority')->first();
            }

            // Calculate authoritative tour/tier pricing or honor explicit total
            $quotedSubtotal = 0.0;
            $addonsTotal = 0.0;
            if ($tour !== null && $tier !== null) {
                $quote = $this->pricingService->calculateStandardQuote($tour, $tier, $adults, $children, []);
                if (! empty($quote['found'])) {
                    $quotedSubtotal = (float) $quote['subtotal'];
                    $addonsTotal = (float) $quote['addons_total'];
                }
            }

            $hasExplicitTotal = isset($payload['total']) && $payload['total'] !== '' && is_numeric($payload['total']);
            if ($hasExplicitTotal) {
                $total = max(0.0, round((float) $payload['total'], 2));
                $subtotal = $quotedSubtotal > 0 ? round($quotedSubtotal, 2) : $total;
                $originalTotal = round($subtotal + $addonsTotal, 2);
                $discountAmount = $total < $originalTotal ? round($originalTotal - $total, 2) : 0.0;
            } elseif ($quotedSubtotal > 0) {
                $subtotal = round($quotedSubtotal, 2);
                $originalTotal = round($subtotal + $addonsTotal, 2);
                $discountAmount = 0.0;
                $total = $originalTotal;
            } else {
                $fallbackUnit = $tour !== null ? max(1.0, (float) ($tour->starting_price ?? 150.0)) : 150.0;
                $subtotal = round($fallbackUnit * $adults, 2);
                $originalTotal = $subtotal;
                $discountAmount = 0.0;
                $total = $subtotal;
            }

            // Normalize E.164 Phone & Email
            $rawPhone = trim((string) ($payload['phone'] ?? $lead->phone ?? ''));
            $phoneRes = $this->customerMatch->normalizePhone($rawPhone, $lead->country, false);
            $normalizedPhone = $phoneRes['valid']
                ? (string) $phoneRes['e164']
                : ($rawPhone !== '' ? $rawPhone : 'N/A');

            $rawEmail = trim((string) ($payload['email'] ?? $lead->email ?? ''));
            $emailRes = $this->customerMatch->normalizeEmail($rawEmail, false);
            $normalizedEmail = $emailRes['valid']
                ? (string) $emailRes['normalized']
                : ($rawEmail !== '' && filter_var($rawEmail, FILTER_VALIDATE_EMAIL)
                    ? strtolower($rawEmail)
                    : 'abandoned@guest.local');

            $guestName = trim((string) ($payload['name'] ?? $lead->name ?? ''));
            if ($guestName === '' || strcasecmp($guestName, 'N/A') === 0) {
                $guestName = 'WhatsApp Guest';
            }

            $tourName = $tour?->name
                ?: (trim((string) ($payload['tour_name'] ?? $lead->tour_name ?? '')) ?: 'Evening Desert Safari Dubai');
            $tierName = $tier ? (string) ($tier->display_name ?: $tier->name) : ($payload['tier_name'] ?? null);

            $status = strtolower(trim((string) ($payload['status'] ?? 'confirmed')));
            if (! in_array($status, ['pending', 'confirmed', 'completed'], true)) {
                $status = 'confirmed';
            }

            $paymentMethod = trim((string) ($payload['payment_method'] ?? 'cash')) ?: 'cash';
            $paymentStatus = strtolower(trim((string) ($payload['payment_status'] ?? 'unpaid')));
            if (! in_array($paymentStatus, ['unpaid', 'partial', 'paid'], true)) {
                $paymentStatus = 'unpaid';
            }

            $paymentAmount = $paymentStatus === 'paid'
                ? $total
                : (isset($payload['payment_amount']) && is_numeric($payload['payment_amount'])
                    ? min($total, max(0.0, round((float) $payload['payment_amount'], 2)))
                    : 0.0);
            $balanceDue = max(0.0, round($total - $paymentAmount, 2));

            $ipLocation = trim(implode(', ', array_filter([
                trim((string) ($lead->city ?? '')),
                trim((string) ($lead->country ?? '')),
            ])));

            $booking = Booking::create([
                'reference' => $reference,
                'tour_id' => $tour?->id,
                'tier_id' => $tier?->id,
                'tour_name' => (string) $tourName,
                'tier_name' => $tierName,
                'tour_date' => $tourDate,
                'adults' => $adults,
                'children' => $children,
                'infants' => $infants,
                'name' => $guestName,
                'email' => $normalizedEmail,
                'phone' => $normalizedPhone,
                'pickup_location' => trim((string) ($payload['pickup_location'] ?? '')) ?: null,
                'pickup_status' => 'scheduled',
                'special_requests' => trim((string) ($payload['special_requests'] ?? $lead->message_text ?? '')) ?: null,
                'discount_amount' => $discountAmount,
                'original_total' => $originalTotal,
                'subtotal' => $subtotal,
                'addons_total' => $addonsTotal,
                'total' => $total,
                'currency' => 'AED',
                'status' => $status,
                'payment_method' => $paymentMethod,
                'payment_status' => $paymentStatus,
                'payment_amount' => $paymentAmount,
                'balance_due' => $balanceDue,
                'request_log_id' => $lead->request_log_id,
                'ip_address' => $lead->client_ip,
                'ip_location' => $ipLocation !== '' ? $ipLocation : null,
                'device_type' => $lead->device_type,
                'browser' => $lead->browser_name,
                'platform' => $lead->os_name,
                'referrer' => $lead->referrer_url ?: $lead->initial_referrer,
                'traffic_channel' => $lead->traffic_channel ?: 'WhatsApp',
                'gclid' => $lead->gclid,
                'fbclid' => $lead->fbclid,
                'landing_page' => $lead->landing_page ?: $lead->page_url,
                'utm_source' => $lead->utm_source,
                'utm_medium' => $lead->utm_medium,
                'utm_campaign' => $lead->utm_campaign,
                'boarding_token' => Str::random(32),
            ]);

            $leadUpdate = [
                'status' => 'converted',
                'is_read' => true,
                'read_at' => $lead->read_at ?: now(),
                'first_responded_at' => $lead->first_responded_at ?: now(),
                'converted_booking_id' => $booking->id,
            ];
            if ($actorId !== null && empty($lead->assigned_to)) {
                $leadUpdate['assigned_to'] = $actorId;
            }

            $lead->update($leadUpdate);

            return $booking;
        });
    }

    /**
     * Generate a unique `DDT` + `ymd` (Asia/Dubai) + 4 random uppercase alphanumeric booking reference.
     */
    public function generateUniqueBookingReference(): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $datePrefix = 'DDT'.now('Asia/Dubai')->format('ymd');

        do {
            $suffix = '';
            for ($i = 0; $i < 4; $i++) {
                $suffix .= $alphabet[random_int(0, 35)];
            }
            $reference = $datePrefix.$suffix;
        } while (SchemaCache::hasTable('bookings') && Booking::withTrashed()->where('reference', $reference)->exists());

        return $reference;
    }

    /**
     * Build placeholder context dictionary for `WhatsappMessageTemplate::renderMessage()`.
     *
     * @return array<string, string>
     */
    protected function buildTemplateContext(string $guestName, ?Booking $booking, ?WhatsappInquiry $lead): array
    {
        $tourName = $booking?->tour_name ?: ($lead?->tour_name ?: 'Desert Safari Dubai');
        $tourDate = $booking?->tour_date
            ? $booking->tour_date->format('M d, Y')
            : now('Asia/Dubai')->addDay()->format('M d, Y');
        $totalAed = $booking !== null && (float) $booking->total > 0
            ? number_format((float) $booking->total, 2, '.', '')
            : '150.00';
        $reference = $booking?->reference ?: ($lead?->ref_code ?: 'DDT');

        $manageUrl = $booking !== null && Route::has('booking.manage.show')
            ? route('booking.manage.show', [
                'reference' => $booking->reference,
                'token' => $booking->generateSelfServiceToken('manage'),
            ])
            : ($booking !== null && Route::has('booking.voucher')
                ? route('booking.voucher', ['reference' => $booking->reference])
                : url('/tours'));

        $waiverUrl = ($booking !== null && Route::has('booking.waiver.show'))
            ? route('booking.waiver.show', [
                'reference' => $booking->reference,
                'token' => $booking->generateSelfServiceToken('waiver'),
            ])
            : $manageUrl;

        $paymentUrl = $booking !== null
            ? ($booking->ziina_redirect_url ?: (Route::has('booking.recover')
                ? route('booking.recover', ['reference' => $booking->reference])
                : $manageUrl))
            : url('/tours');

        return [
            'guest_name' => $guestName,
            'tour_name' => (string) $tourName,
            'tour_date' => $tourDate,
            'total_aed' => $totalAed,
            'reference' => (string) $reference,
            'pickup_time' => (string) ($booking?->pickup_time ?: '3:00 PM'),
            'driver_name' => (string) ($booking?->assigned_driver_name ?: 'Assigned Safari Captain'),
            'vehicle_plate' => (string) ($booking?->assigned_vehicle_plate ?: '4x4 Land Cruiser'),
            'manage_url' => $manageUrl,
            'waiver_url' => $waiverUrl,
            'payment_url' => $paymentUrl,
        ];
    }

    /**
     * Render all active `WhatsappMessageTemplate` rows with pre-built `wa.me` deep links.
     *
     * @param  array<string, string>  $context
     * @return list<array{id: int, slug: string, name: string, category: string, rendered_text: string, wa_url: ?string}>
     */
    protected function renderTemplatesForPhone(string $digits, array $context): array
    {
        if (! SchemaCache::hasTable('whatsapp_message_templates')) {
            return [];
        }

        $templates = WhatsappMessageTemplate::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        $cleanDigits = preg_replace('/\D+/', '', $digits) ?? '';
        $out = [];

        foreach ($templates as $tpl) {
            $rendered = $tpl->renderMessage($context);
            $out[] = [
                'id' => (int) $tpl->id,
                'slug' => (string) $tpl->slug,
                'name' => (string) $tpl->name,
                'category' => (string) $tpl->category,
                'rendered_text' => $rendered,
                'wa_url' => $cleanDigits !== '' ? 'https://wa.me/'.$cleanDigits.'?text='.rawurlencode($rendered) : null,
            ];
        }

        return $out;
    }
}
