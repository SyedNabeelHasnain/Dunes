<?php

namespace App\Http\Middleware;

use App\Models\RequestLog;
use App\Models\Setting;
use App\Services\Http\InternalHttpProbeService;
use App\Services\IpSecurityService;
use App\Services\SyntheticTesting\SyntheticVisitorSession;
use App\Services\VisitorTrackerService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class TrackVisitor
{
    protected $tracker;

    public function __construct(VisitorTrackerService $tracker)
    {
        $this->tracker = $tracker;
    }

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Capture B2B partner referral parameter (?partner=CODE) whenever a session is available
        if ($request->isMethod('GET') && $request->filled('partner') && $request->hasSession()) {
            $cleanPartner = strtoupper(trim((string) preg_replace('/[^A-Za-z0-9_-]/', '', (string) $request->query('partner'))));
            if ($cleanPartner !== '') {
                $request->session()->put('b2b_partner_code', mb_substr($cleanPartner, 0, 32));
            }
        }

        // Persist lightweight session attribution only when campaign parameters or an existing session exist
        $hasCampaignParams = $request->filled('gclid')
            || $request->filled('fbclid')
            || $request->filled('utm_source')
            || $request->filled('utm_campaign')
            || $request->filled('partner');
        $hasExistingSessionCookie = $request->cookies->has((string) config('session.cookie', 'laravel_session'));

        if (
            ! app()->runningUnitTests()
            && ! InternalHttpProbeService::isProbing()
            && $request->isMethod('GET')
            && ! $request->ajax()
            && ! $request->is('admin*', 'api*', 'feeds/*', 'login', 'login/*', 'assets/*', 'build/*', 'storage/*', 'images/*', 'uploads/*')
            && ($hasCampaignParams || $hasExistingSessionCookie)
            && $request->hasSession()
        ) {
            try {
                $session = $request->session();
                if (! $session->has('tracking_session_start')) {
                    $session->put('tracking_session_start', time());
                    $session->put('tracking_landing', $request->fullUrl());
                }
                if ($request->filled('gclid')) {
                    $session->put('google_ads_gclid', mb_substr((string) $request->query('gclid'), 0, 150));
                }
                if ($request->filled('fbclid')) {
                    $session->put('meta_ads_fbclid', mb_substr((string) $request->query('fbclid'), 0, 150));
                }
                $pages = $session->get('tracking_page_history', []);
                if (! is_array($pages)) {
                    $pages = [];
                }
                $currentUri = $request->getRequestUri();
                if (empty($pages) || end($pages) !== $currentUri) {
                    $pages[] = mb_substr($currentUri, 0, 250);
                    if (count($pages) > 25) {
                        $pages = array_slice($pages, -25);
                    }
                    $session->put('tracking_page_history', $pages);
                }
            } catch (\Throwable $e) {
                Log::debug('TrackVisitor session attribution capture failed', ['error' => $e->getMessage()]);
            }
        }

        return $next($request);
    }

    /**
     * Handle tasks after the response has been sent to the browser.
     */
    public function terminate(Request $request, Response $response): void
    {
        if (app()->runningUnitTests() || InternalHttpProbeService::isProbing() || SyntheticVisitorSession::isSimulating()) {
            return;
        }

        // Respect IP exclusion rules (e.g. administrator/internal testing IPs)
        if ($request->attributes->get('is_analytics_ignored') === true) {
            return;
        }

        // Only process GET responses under 400 (exclude AJAX, API, admin, driver, and static media)
        if ($request->isMethod('GET')
            && $response->getStatusCode() < 400
            && ! $request->ajax()
            && ! $request->is('admin*', 'api*', 'feeds/*', 'security/*', 'login', 'login/*', 'register', 'logout', 'up', 'driver/*', 'driver-sw.js', 'manage-booking*', 'partner/*', 'preview/*', 'booking/*/waiver*', '.well-known/*', 'badges/*', 'uploads/*', 'images/*', 'assets/*', 'build/*', 'storage/*', 'booking/*/ticket-pdf', '*/booking/*/ticket-pdf')
        ) {
            try {
                // Secondary check for ignored IP
                $ipData = $this->tracker->resolveClientIp();
                $clientIp = $ipData['client_ip'] ?: ($request->ip() ?: '');
                if (! empty($clientIp) && app(IpSecurityService::class)->isIpIgnoredFromAnalytics($clientIp)) {
                    return;
                }

                // Record lightweight crawl log for known search & AI crawlers on 200 OK (including sitemaps/robots/llms)
                if ($this->recordKnownCrawlerHit($request, $response->getStatusCode(), $clientIp)) {
                    return;
                }

                // Skip non-HTML machine resources and generic bots from human navigation logs
                if ($request->is('sitemap*', '*/sitemap*', 'feed.xml', '*/feed.xml', 'blog/feed.xml', '*/blog/feed.xml', 'robots.txt', 'llms*')) {
                    return;
                }
                $ua = strtolower((string) $request->userAgent());
                foreach (['bot', 'crawler', 'spider', 'slurp', 'curl', 'wget', 'lighthouse', 'pagespeed', 'headlesschrome', 'inspect', 'uptime', 'pingdom'] as $botPat) {
                    if ($ua !== '' && str_contains($ua, $botPat)) {
                        return;
                    }
                }

                // Respect strict privacy consent gating: avoid external GeoIP calls until analytics consent is granted
                $strictConsent = true;
                $hasAnalyticsConsent = false;
                try {
                    $strictConsent = (Setting::getVal('privacy_strict_consent_gating', '1') ?? '1') !== '0';
                    $rawConsent = $request->cookie('ddt_consent_v1');
                    if (is_string($rawConsent) && $rawConsent !== '') {
                        $decodedConsent = json_decode($rawConsent, true);
                        $hasAnalyticsConsent = is_array($decodedConsent) && ! empty($decodedConsent['analytics']);
                    }
                } catch (\Throwable $e) {
                    Log::debug('TrackVisitor consent cookie parse failed', ['error' => $e->getMessage()]);
                }

                $ctx = $this->tracker->collectRequestContext('navigation', [
                    'skip_geoip_http' => $strictConsent && ! $hasAnalyticsConsent,
                ]);
                $this->tracker->logRequest('page_view', 0, 'navigation', $ctx);

                // Prevent client-side LSCache pageview beacon from double-counting an origin cache miss
                $normPath = '/'.ltrim((string) $request->path(), '/');
                if ($normPath === '//') {
                    $normPath = '/';
                }
                Cache::put('pv_dedupe_'.md5($clientIp.'|'.$normPath), 1, 5);
            } catch (\Throwable $e) {
                Log::debug('TrackVisitor terminate tracking failed', ['error' => $e->getMessage()]);
            }
        }
    }

    /**
     * Persist a lightweight request_logs row for verified search engine & AI crawlers on <400 responses.
     */
    public function recordKnownCrawlerHit(Request $request, int $statusCode, string $clientIp = ''): bool
    {
        $uaRaw = (string) $request->userAgent();
        $ua = strtolower($uaRaw);
        if ($ua === '') {
            return false;
        }

        $knownCrawlers = [
            'googlebot', 'bingbot', 'applebot', 'yandexbot', 'baiduspider', 'duckduckbot',
            'gptbot', 'oai-searchbot', 'chatgpt-user', 'claudebot', 'perplexitybot',
            'google-extended', 'ccbot', 'bytespider', 'amazonbot', 'diffbot', 'anthropic-ai',
        ];

        foreach ($knownCrawlers as $crawlerSig) {
            if (str_contains($ua, $crawlerSig)) {
                RequestLog::create([
                    'entity_type' => 'crawler_crawl',
                    'entity_id' => 0,
                    'action' => 'crawl_200',
                    'client_ip' => $clientIp ?: ($request->ip() ?: '0.0.0.0'),
                    'user_agent' => Str::limit($uaRaw, 490),
                    'request_url' => Str::limit($request->fullUrl(), 490),
                    'http_method' => 'GET',
                    'http_status' => $statusCode,
                    'bot_indicator' => true,
                    'request_timestamp' => now(),
                ]);

                return true;
            }
        }

        return false;
    }
}
