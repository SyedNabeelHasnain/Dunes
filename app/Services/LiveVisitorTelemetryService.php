<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Contact;
use App\Models\RequestLog;
use App\Models\Tour;
use App\Models\WhatsappInquiry;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class LiveVisitorTelemetryService
{
    protected IpSecurityService $ipSecurity;

    public function __construct(IpSecurityService $ipSecurity)
    {
        $this->ipSecurity = $ipSecurity;
    }

    /**
     * Retrieve active visitors from the last N minutes enriched with friction and lead flags.
     */
    public function getActiveVisitors(int $minutes = 5): array
    {
        $window = now()->subMinutes($minutes)->toDateTimeString();
        $ignoredIps = $this->ipSecurity->getIgnoredIpsList();

        $baseQuery = RequestLog::where('request_timestamp', '>=', $window)
            ->where('bot_indicator', 'Likely Human');

        if (! empty($ignoredIps)) {
            $baseQuery->whereNotIn('client_ip', $ignoredIps);
        }

        $count = (clone $baseQuery)->distinct('session_id')->count('session_id');

        $rawVisitors = (clone $baseQuery)
            ->select(
                'session_id', 'client_ip', 'user_agent', 'country', 'city',
                'request_uri', 'request_timestamp', 'device_type', 'browser_name',
                'os_name', 'entity_type', 'utm_source', 'utm_medium', 'utm_campaign', 'referrer_url'
            )
            ->orderBy('request_timestamp', 'desc')
            ->get();

        // Group by session_id (or client_ip fallback)
        $grouped = $rawVisitors->groupBy(function ($v) {
            return ! empty($v->session_id) && $v->session_id !== 'Not Available'
                ? $v->session_id
                : $v->client_ip;
        });

        // Batch resolve existing drafts and inquiries in this time window (skip full-table scan when empty)
        $sessionIds = $rawVisitors->pluck('session_id')->filter()->unique()->values()->toArray();
        $clientIps = $rawVisitors->pluck('client_ip')->filter()->unique()->values()->toArray();

        $drafts = collect();
        if (! empty($sessionIds) || ! empty($clientIps)) {
            $drafts = Booking::where('status', 'draft')
                ->where(function ($q) use ($sessionIds, $clientIps) {
                    if (! empty($sessionIds)) {
                        $q->whereIn('draft_token', $sessionIds);
                    }
                    if (! empty($clientIps)) {
                        if (! empty($sessionIds)) {
                            $q->orWhereIn('ip_address', $clientIps);
                        } else {
                            $q->whereIn('ip_address', $clientIps);
                        }
                    }
                })
                ->latest()
                ->get()
                ->keyBy(function ($b) {
                    return $b->draft_token ?: $b->ip_address;
                });
        }

        $visitors = [];
        foreach ($grouped as $key => $group) {
            $latest = $group->first();
            $pagesCount = $group->count();
            $earliest = $group->last();
            $durationSec = (int) round(max(0, Carbon::parse($earliest->request_timestamp)->diffInSeconds(Carbon::parse($latest->request_timestamp))));

            // Check for drafts
            $draft = $drafts->get($latest->session_id) ?: $drafts->get($latest->client_ip);

            // Check for errors (404, etc.)
            $hasError = $group->contains(function ($r) {
                return $r->entity_type === 'error_404'
                    || str_contains((string) $r->request_uri, '404')
                    || str_contains((string) $r->entity_type, 'error');
            });

            // Check for WhatsApp clicks
            $hasWhatsApp = $group->contains(function ($r) {
                return $r->entity_type === 'whatsapp' || $r->entity_type === 'whatsapp_click';
            });

            // Calculate human-friendly last active time (Carbon 3 returns floats; floor to integer)
            $diffSeconds = (int) floor(max(0, Carbon::parse($latest->request_timestamp)->diffInSeconds(now())));
            $diffMinutes = (int) floor($diffSeconds / 60);
            $lastActiveHuman = $diffSeconds < 45 ? 'Just now' : ($diffMinutes < 1 ? "{$diffSeconds}s ago" : "{$diffMinutes}m ago");

            $visitors[] = [
                'session_id' => $latest->session_id ?: $latest->client_ip,
                'client_ip' => $latest->client_ip,
                'user_agent' => $latest->user_agent,
                'country' => $latest->country ?: 'Unknown',
                'city' => $latest->city ?: 'Unknown',
                'request_uri' => $latest->request_uri,
                'request_timestamp' => $latest->request_timestamp ? Carbon::parse($latest->request_timestamp)->toIso8601String() : now()->toIso8601String(),
                'last_active_human' => $lastActiveHuman,
                'device_type' => $latest->device_type ?: 'Unknown',
                'browser_name' => $latest->browser_name ?: 'Unknown',
                'os_name' => $latest->os_name ?: 'Unknown',
                'pages_count' => $pagesCount,
                'duration_seconds' => $durationSec,
                'has_draft' => (bool) $draft,
                'draft_ref' => $draft?->reference,
                'draft_total' => $draft ? (float) $draft->total : 0.0,
                'draft_tour' => $draft?->tour_name,
                'has_error' => $hasError,
                'has_whatsapp' => $hasWhatsApp,
                'channel' => VisitorTrackerService::determineChannel($latest->utm_source, $latest->utm_medium, null, null, $latest->referrer_url),
            ];
        }

        return [
            'count' => $count,
            'visitors' => array_values($visitors),
        ];
    }

    /**
     * Compile a comprehensive, step-by-step visitor journey with live screen viewport, friction diagnostics, and lead details.
     */
    public function getVisitorJourney(string $sessionId = '', ?string $clientIp = null): array
    {
        $sessionId = trim((string) $sessionId);
        $clientIp = trim((string) $clientIp);

        if (in_array(strtolower($sessionId), ['not available', 'undefined', 'null', ''])) {
            $sessionId = '';
        }
        if (in_array(strtolower($clientIp), ['undefined', 'null', ''])) {
            $clientIp = '';
        }

        if (empty($sessionId) && empty($clientIp)) {
            return ['success' => false, 'message' => 'Valid session identifier or IP address required.'];
        }

        // Prefer exact session_id match (bounded to last 30 days & 500 events) to avoid NAT IP cross-contamination
        $since = now()->subDays(30);
        $logs = collect();
        if (! empty($sessionId)) {
            $logs = RequestLog::where('session_id', $sessionId)
                ->where('request_timestamp', '>=', $since)
                ->orderBy('request_timestamp', 'asc')
                ->limit(500)
                ->get();
        }
        if ($logs->isEmpty()) {
            $fallbackIp = $clientIp ?: $sessionId;
            if (! empty($fallbackIp)) {
                $logs = RequestLog::where('client_ip', $fallbackIp)
                    ->where('request_timestamp', '>=', $since)
                    ->orderBy('request_timestamp', 'asc')
                    ->limit(500)
                    ->get();
            }
        }

        $effectiveIp = $clientIp ?: (! empty($sessionId) && filter_var($sessionId, FILTER_VALIDATE_IP) ? $sessionId : ($logs->last()?->client_ip ?? '127.0.0.1'));

        // If logs are empty (e.g. edge proxy, just arrived, or flushed), return an honest unenriched session record (never fabricate geo/ISP)
        if ($logs->isEmpty()) {
            $visitor = [
                'session_id' => $sessionId ?: $effectiveIp,
                'client_ip' => $effectiveIp,
                'country' => 'Unknown',
                'city' => 'Unknown',
                'region' => '',
                'isp' => 'Unknown',
                'asn' => '',
                'device_type' => 'Unknown',
                'browser_name' => 'Unknown',
                'browser_version' => '',
                'os_name' => 'Unknown',
                'landing_page' => '/',
                'current_page' => '/',
                'referrer_url' => 'Direct',
                'channel' => 'Direct',
                'utm_source' => null,
                'utm_medium' => null,
                'utm_campaign' => null,
                'first_seen' => now()->format('h:i:s A (M d)'),
                'last_active' => now()->format('h:i:s A (M d)'),
                'is_active_now' => true,
                'total_steps' => 0,
                'total_duration_sec' => 0,
                'is_ignored_ip' => $this->ipSecurity->isIpIgnoredFromAnalytics($effectiveIp),
                'is_blocked_ip' => $this->ipSecurity->isIpBlocked($effectiveIp),
            ];

            $currentScreen = $this->resolveCurrentScreenData('/', 'pageview');
            $currentScreen['dwell_seconds'] = 0;
            $currentScreen['dwell_formatted'] = '0s';

            $step = [
                'step_number' => 1,
                'type' => 'pageview',
                'entity_type' => 'live_connected',
                'title' => 'Active Session (No Recorded Steps Yet)',
                'uri' => '/',
                'url' => url('/'),
                'method' => 'GET',
                'timestamp' => now()->format('h:i:s A'),
                'relative_time' => 'Just now',
                'dwell_seconds' => 0,
                'dwell_formatted' => '0s',
                'is_current' => true,
            ];

            return [
                'success' => true,
                'visitor' => $visitor,
                'current_screen' => $currentScreen,
                'lead' => null,
                'friction_alerts' => [],
                'journey_steps' => [$step],
            ];
        }

        $latestLog = $logs->last();
        $firstLog = $logs->first();
        $ip = $latestLog->client_ip ?: $effectiveIp;

        // 1. Visitor Profile (strictly recorded telemetry; never fabricate UAE/Etisalat/AS5384 defaults)
        $visitor = [
            'session_id' => $sessionId ?: ($latestLog->session_id ?: $ip),
            'client_ip' => $ip,
            'country' => $latestLog->country ?: 'Unknown',
            'city' => $latestLog->city ?: 'Unknown',
            'region' => $latestLog->region ?: '',
            'isp' => $latestLog->isp ?: 'Unknown',
            'asn' => $latestLog->asn ?: '',
            'device_type' => $latestLog->device_type ?: 'Unknown',
            'browser_name' => $latestLog->browser_name ?: 'Unknown',
            'browser_version' => $latestLog->browser_version ?: '',
            'os_name' => $latestLog->os_name ?: 'Unknown',
            'landing_page' => $firstLog->request_uri ?: '/',
            'current_page' => $latestLog->request_uri ?: '/',
            'referrer_url' => $firstLog->referrer_url ?: 'Direct',
            'channel' => VisitorTrackerService::determineChannel($firstLog->utm_source, $firstLog->utm_medium, null, null, $firstLog->referrer_url),
            'utm_source' => $firstLog->utm_source,
            'utm_medium' => $firstLog->utm_medium,
            'utm_campaign' => $firstLog->utm_campaign,
            'first_seen' => Carbon::parse($firstLog->request_timestamp)->format('h:i:s A (M d)'),
            'last_active' => Carbon::parse($latestLog->request_timestamp)->format('h:i:s A (M d)'),
            'is_active_now' => Carbon::parse($latestLog->request_timestamp)->diffInMinutes(now()) <= 3,
            'total_steps' => $logs->count(),
            'total_duration_sec' => (int) round(max(0, Carbon::parse($firstLog->request_timestamp)->diffInSeconds(Carbon::parse($latestLog->request_timestamp)))),
            'is_ignored_ip' => $this->ipSecurity->isIpIgnoredFromAnalytics($ip),
            'is_blocked_ip' => $this->ipSecurity->isIpBlocked($ip),
        ];

        // 2. Resolve Customer Lead (Draft checkout, Inquiry, or WhatsApp)
        $lead = null;
        $draft = null;
        try {
            $draft = Booking::where('status', 'draft')
                ->where(function ($q) use ($sessionId, $ip) {
                    if (! empty($sessionId)) {
                        $q->where('draft_token', $sessionId);
                    }
                    if (! empty($ip)) {
                        if (! empty($sessionId)) {
                            $q->orWhere('ip_address', $ip);
                        } else {
                            $q->where('ip_address', $ip);
                        }
                    }
                })
                ->latest()
                ->first();

            if ($draft && (! empty($draft->email) || ! empty($draft->phone) || ! empty($draft->name))) {
                $lead = [
                    'type' => 'draft_checkout',
                    'reference' => $draft->reference,
                    'name' => $draft->name ?: 'Guest Traveler',
                    'email' => $draft->email,
                    'phone' => $draft->phone,
                    'tour_name' => $draft->tour_name,
                    'tier_name' => $draft->tier_name,
                    'tour_date' => $draft->tour_date ? Carbon::parse($draft->tour_date)->format('M d, Y') : 'Not Chosen',
                    'guests' => "{$draft->adults} Adults".($draft->children ? ", {$draft->children} Children" : ''),
                    'subtotal' => (float) $draft->subtotal,
                    'total' => (float) $draft->total,
                    'url' => route('admin.bookings.drafts', ['search' => $draft->reference]),
                ];
            } else {
                // Check WhatsApp inquiries (table has client_ip)
                $wa = null;
                if (! empty($ip)) {
                    $wa = WhatsappInquiry::where('client_ip', $ip)->latest()->first();
                }
                if ($wa) {
                    $lead = [
                        'type' => 'whatsapp_inquiry',
                        'reference' => $wa->ref_code ?: ('WA-#'.$wa->id),
                        'name' => $wa->name ?: 'WhatsApp Guest',
                        'email' => $wa->email,
                        'phone' => $wa->phone,
                        'tour_name' => $wa->tour_name,
                        'tier_name' => 'Direct Message',
                        'tour_date' => null,
                        'guests' => null,
                        'subtotal' => 0.0,
                        'total' => 0.0,
                        'url' => route('admin.whatsapp.index', ['search' => $wa->phone ?: $wa->name]),
                    ];
                } else {
                    // Check Contact Inquiries (table has ip_address)
                    $contact = null;
                    if (! empty($ip)) {
                        $contact = Contact::clean()->where('ip_address', $ip)->latest()->first();
                    }
                    if ($contact) {
                        $lead = [
                            'type' => 'contact_inquiry',
                            'reference' => 'INQ-#'.$contact->id,
                            'name' => $contact->name,
                            'email' => $contact->email,
                            'phone' => $contact->phone,
                            'tour_name' => $contact->subject,
                            'tier_name' => 'Web Form',
                            'tour_date' => null,
                            'guests' => null,
                            'subtotal' => 0.0,
                            'total' => 0.0,
                            'url' => route('admin.inquiries.index', ['search' => $contact->email ?: $contact->name]),
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('LiveVisitorTelemetryService lead resolution error: '.$e->getMessage());
        }

        // 3. Resolve Current Live Screen Data
        $currentScreen = $this->resolveCurrentScreenData($latestLog->request_uri, $latestLog->entity_type, $draft);
        $currentStepDwellSec = (int) round(max(1, Carbon::parse($latestLog->request_timestamp)->diffInSeconds(now())));
        $currentScreen['dwell_seconds'] = $currentStepDwellSec;
        $currentScreen['dwell_formatted'] = $this->formatDwellTime($currentStepDwellSec);

        // 4. Friction & Obstacle Diagnostics
        $frictionAlerts = [];

        // Obstacle 1: Incomplete Draft Abandonment
        if ($draft && $draft->status === 'draft') {
            $frictionAlerts[] = [
                'type' => 'draft_abandoned',
                'severity' => 'amber',
                'icon' => 'bi-cart-x-fill',
                'title' => 'Incomplete Checkout Draft Abandoned',
                'message' => "Guest began booking for {$draft->tour_name} (AED ".number_format($draft->total, 2).') but stopped before payment completion.',
                'action_label' => 'Inspect Draft in CMS',
                'action_url' => route('admin.bookings.drafts', ['search' => $draft->reference]),
            ];
        }

        // Obstacle 2: 404 Page Not Found Encountered
        $errorLogs = $logs->filter(function ($l) {
            return $l->entity_type === 'error_404' || str_contains((string) $l->request_uri, '404');
        });
        if ($errorLogs->isNotEmpty()) {
            foreach ($errorLogs as $err) {
                $frictionAlerts[] = [
                    'type' => '404_not_found',
                    'severity' => 'rose',
                    'icon' => 'bi-exclamation-triangle-fill',
                    'title' => 'Encountered 404 Broken Link / Missing Page',
                    'message' => "Visitor attempted to access '{$err->request_uri}' which returned a 404 Not Found error.",
                    'action_label' => 'Check Broken URL',
                    'action_url' => url($err->request_uri),
                ];
            }
        }

        // Obstacle 3: Promo Code Failure
        $promoFailures = $logs->filter(function ($l) {
            return $l->entity_type === 'promo_failure';
        });
        if ($promoFailures->isNotEmpty()) {
            foreach ($promoFailures as $pf) {
                parse_str($pf->query_string ?? '', $params);
                $code = $params['code'] ?? 'Unknown';
                $reason = $params['reason'] ?? 'Invalid code or minimum spend condition not met.';
                $frictionAlerts[] = [
                    'type' => 'promo_failure',
                    'severity' => 'orange',
                    'icon' => 'bi-tag-fill',
                    'title' => "Promo Code Rejection: '{$code}'",
                    'message' => "Visitor attempted discount coupon code '{$code}', but validation failed: {$reason}",
                    'action_label' => 'View Coupons in CMS',
                    'action_url' => route('admin.coupons.index'),
                ];
            }
        }

        // Obstacle 4: High Inactivity / Long Dwell
        if ($visitor['is_active_now'] && $visitor['total_duration_sec'] > 300 && $logs->count() <= 2) {
            $frictionAlerts[] = [
                'type' => 'high_dwell_idle',
                'severity' => 'indigo',
                'icon' => 'bi-hourglass-split',
                'title' => 'High Page Dwell / Inactive on Current Screen',
                'message' => "Visitor has been on '{$visitor['current_page']}' for over 5 minutes with minimal navigation. May need guidance.",
                'action_label' => 'Inspect Page',
                'action_url' => url($visitor['current_page']),
            ];
        }

        // Obstacle 5: WhatsApp Concierge Intent
        $waClicks = $logs->filter(function ($l) {
            return $l->entity_type === 'whatsapp' || $l->entity_type === 'whatsapp_click';
        });
        if ($waClicks->isNotEmpty()) {
            $frictionAlerts[] = [
                'type' => 'whatsapp_intent',
                'severity' => 'emerald',
                'icon' => 'bi-whatsapp',
                'title' => 'Requested 24/7 WhatsApp Concierge Help',
                'message' => "Guest clicked the WhatsApp chat concierge from '{$waClicks->first()->request_uri}'.",
                'action_label' => 'Open WhatsApp Leads Hub',
                'action_url' => route('admin.whatsapp.index'),
            ];
        }

        // 5. Chronological Clickstream / Timeline Steps
        $steps = [];
        $logCount = $logs->count();

        for ($i = 0; $i < $logCount; $i++) {
            $current = $logs[$i];
            $next = ($i < $logCount - 1) ? $logs[$i + 1] : null;

            $stepDwellSec = $next
                ? (int) round(max(1, Carbon::parse($current->request_timestamp)->diffInSeconds(Carbon::parse($next->request_timestamp))))
                : (int) round(max(1, Carbon::parse($current->request_timestamp)->diffInSeconds(now())));

            $pageTitle = $this->resolveFriendlyPageTitle($current->request_uri, $current->entity_type);

            $stepType = match ($current->entity_type) {
                'draft' => 'draft',
                'booking' => 'booking',
                'whatsapp', 'whatsapp_click' => 'whatsapp',
                'error_404' => 'error',
                'promo_failure' => 'warning',
                default => 'pageview',
            };

            $steps[] = [
                'step_number' => $i + 1,
                'type' => $stepType,
                'entity_type' => $current->entity_type,
                'title' => $pageTitle,
                'uri' => $current->request_uri,
                'url' => url($current->request_uri),
                'method' => $current->request_method ?: 'GET',
                'timestamp' => Carbon::parse($current->request_timestamp)->format('h:i:s A'),
                'relative_time' => Carbon::parse($current->request_timestamp)->diffForHumans(),
                'dwell_seconds' => $stepDwellSec,
                'dwell_formatted' => $this->formatDwellTime($stepDwellSec),
                'is_current' => ($i === $logCount - 1),
            ];
        }

        return [
            'success' => true,
            'visitor' => $visitor,
            'current_screen' => $currentScreen,
            'lead' => $lead,
            'friction_alerts' => $frictionAlerts,
            'journey_steps' => array_reverse($steps),
        ];
    }

    /**
     * Resolve rich screen metadata, tour package info, and real-time live activity summary.
     */
    public function resolveCurrentScreenData(string $uri, ?string $entityType = null, ?Booking $draft = null): array
    {
        $uri = trim($uri);
        $clean = trim($uri, '/');
        $fullUrl = url($uri ?: '/');
        $pageTitle = $this->resolveFriendlyPageTitle($uri, $entityType);

        $screenType = 'page';
        $tourData = null;
        $bookingData = null;
        $liveAction = "Visitor is actively viewing {$pageTitle}";

        // 1. Check if viewing a Tour page
        $tourSlug = null;
        if (str_starts_with($clean, 'tours/')) {
            $parts = explode('/', str_replace('tours/', '', $clean));
            $tourSlug = $parts[0] ?? null;
        } elseif (! empty($clean) && ! in_array($clean, [
            'about', 'contact', 'faq', 'faqs', 'gallery', 'blog', 'blogs', 'rate-card',
            'pricing', 'wiki', 'tours', 'thankyou', 'login', 'security', 'terms-condition',
            'privacy-policy', 'cookie-policy', 'press-kit', 'dubai-desert-sunset-times',
        ])) {
            $tourSlug = explode('/', $clean)[0] ?? null;
        }

        if ($tourSlug) {
            $tour = Tour::where('slug', $tourSlug)->first();
            if ($tour) {
                $screenType = 'tour_detail';
                $startingPrice = 150.0;
                try {
                    if (method_exists($tour, 'tiers') && $tour->tiers()->exists()) {
                        $minPrice = $tour->tiers()->min('tour_tiers.price');
                        if ($minPrice) {
                            $startingPrice = (float) $minPrice;
                        }
                    }
                } catch (\Throwable $e) {
                    Log::debug('LiveVisitorTelemetryService tour starting price lookup failed', ['tour_id' => $tour->id ?? null, 'error' => $e->getMessage()]);
                }

                $tourData = [
                    'id' => $tour->id,
                    'name' => $tour->name,
                    'slug' => $tour->slug,
                    'hero_image' => $tour->hero_image ? resolve_tour_image($tour->hero_image) : null,
                    'thumb_image' => $tour->thumb_image ? resolve_tour_image($tour->thumb_image) : null,
                    'duration' => $tour->duration ?: '6-7 Hours',
                    'rating' => (float) ($tour->rating ?: 4.9),
                    'review_count' => (int) ($tour->review_count ?: 120),
                    'starting_price' => $startingPrice,
                    'edit_url' => url('/admin/tours/'.$tour->id.'/edit'),
                    'live_url' => url('/'.ltrim($tour->slug, '/')),
                ];
                $liveAction = "Comparing package tiers & checking inclusions for {$tour->name}";
            }
        }

        // 2. Check if in Booking / Checkout Funnel
        if (str_starts_with($clean, 'checkout') || str_starts_with($clean, 'booking') || $entityType === 'draft') {
            $screenType = 'checkout';
            if ($draft) {
                $bookingData = [
                    'reference' => $draft->reference,
                    'tour_name' => $draft->tour_name,
                    'tier_name' => $draft->tier_name,
                    'tour_date' => $draft->tour_date ? Carbon::parse($draft->tour_date)->format('M d, Y') : 'Date Pending',
                    'adults' => $draft->adults,
                    'children' => $draft->children,
                    'total' => (float) $draft->total,
                    'status' => $draft->status,
                    'customer_name' => $draft->name,
                ];
                $liveAction = "In Active Booking Funnel for {$draft->tour_name} (AED ".number_format($draft->total, 2).') — Entering traveler details';
            } else {
                $liveAction = 'In Checkout Process — Selecting dates and customizing tour package';
            }
        } elseif (empty($clean)) {
            $screenType = 'home';
            $liveAction = 'Exploring Dunes Discovery Tourism Homepage & Top Desert Experiences';
        } elseif ($clean === 'tours') {
            $screenType = 'catalog';
            $liveAction = 'Browsing All Desert Safari Tours & Adventure Packages';
        } elseif ($clean === 'contact') {
            $screenType = 'contact';
            $liveAction = 'On Contact Desk — Reviewing Office Address & Inquiry Form';
        } elseif ($clean === 'gallery') {
            $screenType = 'gallery';
            $liveAction = 'Viewing Desert Safari High-Res Photo & Video Gallery';
        } elseif ($clean === 'faq') {
            $screenType = 'faq';
            $liveAction = 'Reading Trip FAQs & Safety Guidelines';
        } elseif ($clean === 'rate-card') {
            $screenType = 'rate_card';
            $liveAction = 'Inspecting Official Rate Card & Pricing Structure';
        } elseif ($entityType === 'error_404') {
            $screenType = 'error_404';
            $liveAction = 'Encountered 404 Broken Page — Looking for assistance or redirected link';
        }

        return [
            'type' => $screenType,
            'title' => $pageTitle,
            'uri' => $uri ?: '/',
            'full_url' => $fullUrl,
            'live_action' => $liveAction,
            'tour' => $tourData,
            'booking' => $bookingData,
        ];
    }

    /**
     * Resolve a human-friendly label for any requested URI.
     */
    protected function resolveFriendlyPageTitle(string $uri, ?string $entityType = null): string
    {
        $clean = trim($uri, '/');

        if ($entityType === 'error_404') {
            return "404 Not Found ({$uri})";
        }
        if ($entityType === 'promo_failure') {
            return 'Promo Code Validation Attempt';
        }
        if ($entityType === 'draft') {
            return 'Checkout Draft Auto-Save';
        }
        if ($entityType === 'whatsapp' || $entityType === 'whatsapp_click') {
            return 'Clicked 24/7 WhatsApp Concierge';
        }

        if (empty($clean)) {
            return 'Home Page (Dubai Desert Safari)';
        }

        if ($clean === 'tours') {
            return 'All Desert Safari Tours & Packages';
        }

        if (str_starts_with($clean, 'tours/')) {
            $slug = str_replace('tours/', '', $clean);

            return ucwords(str_replace('-', ' ', $slug));
        }

        if (str_starts_with($clean, 'booking/') || str_starts_with($clean, 'checkout/')) {
            return 'Checkout & Payment Screen';
        }

        if ($clean === 'contact') {
            return 'Contact Us & Location Inquiry';
        }

        if ($clean === 'gallery') {
            return 'Visual Photo & Video Gallery';
        }

        if ($clean === 'rate-card') {
            return 'Official Rate Card & Pricing';
        }

        if ($clean === 'blog' || str_starts_with($clean, 'blog/')) {
            return 'Desert Safari Travel Guide';
        }

        return ucwords(str_replace(['-', '_', '/'], ' ', $clean));
    }

    /**
     * Human readable duration format.
     */
    protected function formatDwellTime(int $seconds): string
    {
        if ($seconds < 60) {
            return "{$seconds}s";
        }
        $mins = floor($seconds / 60);
        $secs = $seconds % 60;

        return "{$mins}m {$secs}s";
    }
}
