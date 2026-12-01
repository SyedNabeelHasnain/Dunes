<?php

namespace App\Services;

use App\Models\RequestLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class VisitorTrackerService
{
    /**
     * Resolve detailed client IP via multi-header reverse-proxy extraction with client-echo fallback.
     */
    public function resolveClientIp(array $submitData = []): array
    {
        $isPublicIp = function (?string $candidate): bool {
            if (empty($candidate)) {
                return false;
            }

            return (bool) filter_var(
                $candidate,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            );
        };

        $rawIp = null;
        $source = 'server_remote_addr';

        // 1. Comprehensive list of reverse-proxy, CDN, and server headers
        $serverCandidates = [
            request()->header('cf-connecting-ip'),
            request()->server('HTTP_CF_CONNECTING_IP'),
            request()->header('true-client-ip'),
            request()->server('HTTP_TRUE_CLIENT_IP'),
            request()->header('x-real-ip'),
            request()->server('HTTP_X_REAL_IP'),
            request()->header('x-forwarded-for'),
            request()->server('HTTP_X_FORWARDED_FOR'),
            request()->header('x-client-ip'),
            request()->server('HTTP_X_CLIENT_IP'),
            request()->header('client-ip'),
            request()->server('HTTP_CLIENT_IP'),
            request()->header('forwarded'),
            request()->server('HTTP_FORWARDED'),
            request()->ip(),
            request()->server('REMOTE_ADDR'),
        ];

        // 2. Scan server headers for the first genuine public IP
        foreach ($serverCandidates as $candidate) {
            if (! empty($candidate)) {
                $parts = explode(',', (string) $candidate);
                foreach ($parts as $p) {
                    $p = trim($p);
                    if ($isPublicIp($p)) {
                        $rawIp = $p;
                        $source = 'server_cdn_proxy_header';
                        break 2;
                    }
                }
            }
        }

        // 3. Fallback: If server headers only see internal/proxy IP (e.g. 10.x, 127.x, 192.168.x), check client-side echo
        if (! $rawIp) {
            $clientEcho = $submitData['client_ip'] ?? request()->input('client_ip');
            if (! empty($clientEcho)) {
                $clientEcho = trim((string) $clientEcho);
                if ($isPublicIp($clientEcho)) {
                    $rawIp = $clientEcho;
                    $source = 'client_echo';
                }
            }
        }

        // 4. Fallback to any valid IP (including private/local) if no public IP could be found
        if (! $rawIp) {
            foreach ($serverCandidates as $candidate) {
                if (! empty($candidate)) {
                    $parts = explode(',', (string) $candidate);
                    foreach ($parts as $p) {
                        $p = trim($p);
                        if (filter_var($p, FILTER_VALIDATE_IP)) {
                            $rawIp = $p;
                            $source = 'server_private_or_local';
                            break 2;
                        }
                    }
                }
            }
        }

        $ip = $rawIp ?: (request()->ip() ?: '0.0.0.0');
        $version = 'Not Available';
        if ($ip !== '0.0.0.0') {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $version = 'IPv4';
            } elseif (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                $version = 'IPv6';
            }
        }

        $salt = app(SettingsService::class)->get('tracking_ip_salt', 'dunes-discovery-tracking-salt');
        $hash = ($ip !== '0.0.0.0') ? hash('sha256', $salt.$ip) : 'Not Available';

        return [
            'client_ip' => $ip,
            'ip_version' => $version,
            'ip_hash' => $hash,
            'ip_source' => $source,
            'is_public' => $isPublicIp($ip),
        ];
    }

    /**
     * Lookup IP details from resilient 3-tier free, keyless open-source APIs (with 24h caching & client fallback).
     */
    public function ipLookup(string $ip, array $fallbackGeo = [], bool $allowExternalHttp = true): ?array
    {
        $hasFallback = ! empty($fallbackGeo['country']) || ! empty($fallbackGeo['city']);

        if (empty($ip) || in_array(strtolower($ip), ['127.0.0.1', '::1', '0.0.0.0', 'localhost', 'not available'])) {
            return $hasFallback ? [
                'country' => $fallbackGeo['country'] ?? null,
                'regionName' => $fallbackGeo['region'] ?? null,
                'city' => $fallbackGeo['city'] ?? null,
                'lat' => $fallbackGeo['lat'] ?? null,
                'lon' => $fallbackGeo['lon'] ?? null,
                'timezone' => $fallbackGeo['timezone'] ?? null,
                'isp' => $fallbackGeo['isp'] ?? null,
                'org' => $fallbackGeo['org'] ?? ($fallbackGeo['isp'] ?? null),
                'as' => null,
                'hosting' => false,
                'proxy' => false,
            ] : null;
        }

        // Skip external GeoIP HTTP lookups for automated crawlers/bots
        $uaLower = strtolower((string) (request()->userAgent() ?: ''));
        foreach (['bot', 'crawler', 'spider', 'slurp', 'curl', 'wget', 'lighthouse', 'pagespeed'] as $botToken) {
            if ($uaLower !== '' && str_contains($uaLower, $botToken)) {
                return null;
            }
        }

        if (! $allowExternalHttp) {
            $cached = Cache::get("geoip_{$ip}");

            return is_array($cached) ? $cached : null;
        }

        // Cache the lookup results for 24 hours to prevent API rate limiting
        $result = Cache::remember("geoip_{$ip}", 86400, function () use ($ip) {
            // Tier 1: ipwho.is (Fast HTTPS, no plaintext IP leakage)
            try {
                $response = Http::connectTimeout(1.5)->timeout(1.5)->get("https://ipwho.is/{$ip}");
                if ($response->successful()) {
                    $data = $response->json();
                    if (($data['success'] ?? false) === true) {
                        return [
                            'country' => $data['country'] ?? null,
                            'regionName' => $data['region'] ?? null,
                            'city' => $data['city'] ?? null,
                            'lat' => $data['latitude'] ?? null,
                            'lon' => $data['longitude'] ?? null,
                            'timezone' => $data['timezone']['id'] ?? null,
                            'isp' => $data['connection']['isp'] ?? null,
                            'org' => $data['connection']['org'] ?? null,
                            'as' => ! empty($data['connection']['asn']) ? ('AS'.$data['connection']['asn'].' '.($data['connection']['org'] ?? '')) : null,
                            'hosting' => false,
                            'proxy' => false,
                        ];
                    }
                }
            } catch (\Throwable $e) {
                Log::debug("ipwho.is Lookup failed for IP {$ip}: ".$e->getMessage());
            }

            // Tier 2: freeipapi.com (Reliable HTTPS fallback)
            try {
                $response = Http::connectTimeout(1.5)->timeout(1.5)->get("https://freeipapi.com/api/json/{$ip}");
                if ($response->successful()) {
                    $data = $response->json();
                    if (! empty($data['countryName'])) {
                        return [
                            'country' => $data['countryName'] ?? null,
                            'regionName' => $data['regionName'] ?? null,
                            'city' => $data['cityName'] ?? null,
                            'lat' => $data['latitude'] ?? null,
                            'lon' => $data['longitude'] ?? null,
                            'timezone' => $data['timeZones'][0] ?? null,
                            'isp' => $data['asnOrganization'] ?? null,
                            'org' => $data['asnOrganization'] ?? null,
                            'as' => ! empty($data['asn']) ? ('AS'.$data['asn']) : null,
                            'hosting' => false,
                            'proxy' => $data['isProxy'] ?? false,
                        ];
                    }
                }
            } catch (\Throwable $e) {
                Log::debug("freeipapi Lookup failed for IP {$ip}: ".$e->getMessage());
            }

            return [
                'country' => null,
                'regionName' => null,
                'city' => null,
                'lat' => null,
                'lon' => null,
                'timezone' => null,
                'isp' => null,
                'org' => null,
                'as' => null,
                'hosting' => false,
                'proxy' => false,
            ];
        });

        if (empty($result['country']) && $hasFallback) {
            return [
                'country' => $fallbackGeo['country'] ?? null,
                'regionName' => $fallbackGeo['region'] ?? null,
                'city' => $fallbackGeo['city'] ?? null,
                'lat' => $fallbackGeo['lat'] ?? null,
                'lon' => $fallbackGeo['lon'] ?? null,
                'timezone' => $fallbackGeo['timezone'] ?? null,
                'isp' => $fallbackGeo['isp'] ?? null,
                'org' => $fallbackGeo['org'] ?? ($fallbackGeo['isp'] ?? null),
                'as' => null,
                'hosting' => false,
                'proxy' => false,
            ];
        }

        return $result;
    }

    /**
     * Parse User Agent into readable components.
     */
    public function parseUserAgent(?string $ua = null): array
    {
        $ua = $ua ?: (request()->userAgent() ?: '');

        $device = 'Desktop';
        if (preg_match('/Mobile|Android|iPhone|iPad/i', $ua)) {
            $device = preg_match('/iPad|Tablet/i', $ua) ? 'Tablet' : 'Mobile';
        }

        $browser = 'Unknown';
        $browserVersion = 'Not Available';
        if (preg_match('/Edg\/([\d\.]+)/i', $ua, $m)) {
            $browser = 'Edge';
            $browserVersion = $m[1];
        } elseif (preg_match('/Chrome\/([\d\.]+)/i', $ua, $m)) {
            $browser = 'Chrome';
            $browserVersion = $m[1];
        } elseif (preg_match('/Firefox\/([\d\.]+)/i', $ua, $m)) {
            $browser = 'Firefox';
            $browserVersion = $m[1];
        } elseif (preg_match('/Version\/([\d\.]+).*Safari/i', $ua, $m)) {
            $browser = 'Safari';
            $browserVersion = $m[1];
        }

        $platform = 'Unknown';
        $osVersion = 'Not Available';
        if (preg_match('/Windows NT ([\d\.]+)/i', $ua, $m)) {
            $platform = 'Windows';
            $osVersion = $m[1];
        } elseif (preg_match('/Mac OS X ([\d_]+)/i', $ua, $m)) {
            $platform = 'macOS';
            $osVersion = str_replace('_', '.', $m[1]);
        } elseif (preg_match('/Android ([\d\.]+)/i', $ua, $m)) {
            $platform = 'Android';
            $osVersion = $m[1];
        } elseif (preg_match('/iPhone OS ([\d_]+)/i', $ua, $m) || preg_match('/iPad; CPU OS ([\d_]+)/i', $ua, $m)) {
            $platform = 'iOS';
            $osVersion = str_replace('_', '.', $m[1]);
        } elseif (preg_match('/Linux/i', $ua)) {
            $platform = 'Linux';
        }

        return [
            'device_type' => $device,
            'browser_name' => $browser,
            'browser_version' => $browserVersion,
            'os_name' => $platform,
            'os_version' => $osVersion,
            'user_agent' => $ua,
        ];
    }

    /**
     * Check if user agent represents a search bot.
     */
    public function classifyBot(array $uaData): string
    {
        $ua = strtolower($uaData['user_agent'] ?? '');
        if (empty($ua)) {
            return 'Unknown';
        }

        $botPatterns = ['bot', 'crawler', 'spider', 'slurp', 'curl', 'wget', 'httpclient', 'libwww'];
        foreach ($botPatterns as $pat) {
            if (str_contains($ua, $pat)) {
                return 'Likely Bot';
            }
        }

        return 'Likely Human';
    }

    /**
     * Build the request context mapping.
     */
    public function collectRequestContext(string $formName = 'navigation', array $submitData = []): array
    {
        $requestTs = now()->toDateTimeString();
        $method = request()->method() ?: 'GET';
        $uri = request()->path() ?: '/';
        $query = request()->getQueryString() ?: '';
        $host = request()->getHost() ?: 'localhost';
        $proto = request()->server('SERVER_PROTOCOL') ?: 'HTTP/1.1';
        $https = request()->secure() ? 'Yes' : 'No';

        $acceptLang = request()->header('Accept-Language') ?: 'Not Available';
        $acceptEnc = request()->header('Accept-Encoding') ?: 'Not Available';
        $referrer = request()->header('referer') ?: 'Not Available';

        // Geolocation IP details with multi-source fallback
        $ipInfo = $this->resolveClientIp($submitData);
        $fallbackGeo = [
            'country' => $submitData['client_country'] ?? request()->input('client_country'),
            'city' => $submitData['client_city'] ?? request()->input('client_city'),
            'region' => $submitData['client_region'] ?? request()->input('client_region'),
            'isp' => $submitData['client_isp'] ?? request()->input('client_isp'),
            'timezone' => $submitData['client_timezone'] ?? request()->input('client_timezone'),
        ];
        $allowExternalHttp = empty($submitData['skip_geoip_http']);
        $ipMeta = $this->ipLookup($ipInfo['client_ip'], $fallbackGeo, $allowExternalHttp);

        $gpsLat = $submitData['gps_lat'] ?? 'Not Available';
        $gpsLng = $submitData['gps_lng'] ?? 'Not Available';
        $gpsAccuracy = $submitData['gps_accuracy'] ?? 'Not Available';
        $gpsTimestamp = $submitData['gps_timestamp'] ?? 'Not Available';
        $gpsSource = (! empty($submitData['gps_consent']) && $submitData['gps_consent'] === 'Yes') ? 'GPS (User Consented)' : 'Not Available';

        $loc = [
            'country' => $ipMeta['country'] ?? ($fallbackGeo['country'] ?: 'Not Available'),
            'region' => $ipMeta['regionName'] ?? ($ipMeta['region'] ?? ($fallbackGeo['region'] ?: 'Not Available')),
            'city' => $ipMeta['city'] ?? ($fallbackGeo['city'] ?: 'Not Available'),
            'latitude' => $gpsLat !== 'Not Available' ? (string) $gpsLat : (! empty($ipMeta['lat']) ? (string) $ipMeta['lat'] : 'Not Available'),
            'longitude' => $gpsLng !== 'Not Available' ? (string) $gpsLng : (! empty($ipMeta['lon']) ? (string) $ipMeta['lon'] : 'Not Available'),
            'timezone' => $ipMeta['timezone'] ?? ($fallbackGeo['timezone'] ?: 'Not Available'),
            'isp' => $ipMeta['isp'] ?? ($fallbackGeo['isp'] ?: 'Not Available'),
            'organization' => $ipMeta['org'] ?? ($fallbackGeo['isp'] ?: 'Not Available'),
            'asn' => $ipMeta['as'] ?? 'Not Available',
            'hosting_flag' => isset($ipMeta['hosting']) ? ($ipMeta['hosting'] ? 'Yes' : 'No') : 'Not Available',
            'proxy_flag' => isset($ipMeta['proxy']) ? ($ipMeta['proxy'] ? 'Yes' : 'No') : 'Not Available',
            'gps_consent_flag' => $submitData['gps_consent'] ?? 'Not Available',
            'gps_latitude' => $gpsLat,
            'gps_longitude' => $gpsLng,
            'gps_accuracy' => $gpsAccuracy,
            'gps_timestamp' => $gpsTimestamp,
            'gps_source' => $gpsSource,
            'gps_altitude' => $submitData['gps_altitude'] ?? 'Not Available',
            'gps_heading' => $submitData['gps_heading'] ?? 'Not Available',
            'gps_speed' => $submitData['gps_speed'] ?? 'Not Available',
        ];

        if ($loc['latitude'] !== 'Not Available' && $loc['longitude'] !== 'Not Available') {
            $loc['google_maps_link'] = 'https://www.google.com/maps?q='.$loc['latitude'].','.$loc['longitude'];
        } else {
            $loc['google_maps_link'] = 'Not Available';
        }

        $uaData = $this->parseUserAgent();
        $bot = $this->classifyBot($uaData);

        // Persistent attribution cookie lookup
        $cookieAttr = [];
        if (request()->hasCookie('dunes_attribution')) {
            $raw = request()->cookie('dunes_attribution');
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($decoded)) {
                $cookieAttr = $decoded;
            }
        }

        // UTM tracking parameters
        $utmSource = $submitData['utm_source'] ?? request()->input('utm_source') ?? ($cookieAttr['utm_source'] ?? null);
        $utmMedium = $submitData['utm_medium'] ?? request()->input('utm_medium') ?? ($cookieAttr['utm_medium'] ?? null);
        $utmCampaign = $submitData['utm_campaign'] ?? request()->input('utm_campaign') ?? ($cookieAttr['utm_campaign'] ?? null);
        $utmTerm = $submitData['utm_term'] ?? request()->input('utm_term') ?? ($cookieAttr['utm_term'] ?? null);
        $utmContent = $submitData['utm_content'] ?? request()->input('utm_content') ?? ($cookieAttr['utm_content'] ?? null);

        // GCLID Google Ads tracking
        $gclid = request()->input('gclid') ?? session('google_ads_gclid') ?? ($cookieAttr['gclid'] ?? null);
        if (! empty($gclid)) {
            session(['google_ads_gclid' => $gclid]);
            if (empty($utmSource)) {
                $utmSource = 'Google Ads';
            }
            if (empty($utmMedium)) {
                $utmMedium = 'CPC';
            }

            $campaignId = request()->input('gad_campaignid');
            if (! $campaignId && is_numeric($utmCampaign)) {
                $campaignId = $utmCampaign;
            }
            if ((string) $campaignId === '23467597613') {
                $utmCampaign = 'Desert Safari Dubai - 15 Jan 2026';
            } elseif ($campaignId && empty($utmCampaign)) {
                $utmCampaign = 'Campaign '.$campaignId;
            }
        }

        // FBCLID Meta Ads tracking
        $fbclid = request()->input('fbclid') ?? session('meta_ads_fbclid') ?? ($cookieAttr['fbclid'] ?? null);
        if (! empty($fbclid)) {
            session(['meta_ads_fbclid' => $fbclid]);
            if (empty($utmSource)) {
                $utmSource = 'Meta Ads';
            }
            if (empty($utmMedium)) {
                $utmMedium = 'CPC';
            }
        }

        // Referrer parsing fallbacks
        if (empty($utmSource) && $referrer !== 'Not Available' && ! empty($referrer)) {
            $refHost = parse_url($referrer, PHP_URL_HOST);
            $currentHost = request()->getHost();
            $cleanRef = preg_replace('/^www\./', '', $refHost ?: '');
            $cleanCurr = preg_replace('/^www\./', '', $currentHost ?: '');

            if ($refHost && ! str_contains($cleanRef, $cleanCurr)) {
                if (str_contains($refHost, 'syndicatedsearch.goog')) {
                    $utmSource = 'Google Ads';
                    $utmMedium = 'CPC';
                } elseif (str_contains($refHost, 'google.')) {
                    $utmSource = 'Google Organic';
                    $utmMedium = 'Organic';
                } elseif (str_contains($refHost, 'facebook.com') || str_contains($refHost, 'fb.com')) {
                    $utmSource = 'Facebook';
                    $utmMedium = 'Social';
                } elseif (str_contains($refHost, 'instagram.com')) {
                    $utmSource = 'Instagram';
                    $utmMedium = 'Social';
                } elseif (str_contains($refHost, 'bing.com')) {
                    $utmSource = 'Bing Organic';
                    $utmMedium = 'Organic';
                } else {
                    $utmSource = $refHost;
                    $utmMedium = 'Referral';
                }
            }
        }

        if (empty($utmSource)) {
            $utmSource = 'Direct';
            $utmMedium = 'None';
        }

        // Authoritative Traffic Channel Classification
        $trafficChannel = $submitData['traffic_channel'] ?? request()->input('traffic_channel') ?? ($cookieAttr['traffic_channel'] ?? null);
        if (empty($trafficChannel)) {
            $trafficChannel = self::determineChannel($utmSource, $utmMedium, $gclid, $fbclid, $referrer);
        }

        // Session tracking
        if (! session()->has('tracking_session_start')) {
            session([
                'tracking_session_start' => microtime(true),
                'tracking_pages' => 0,
                'tracking_landing' => request()->getRequestUri() ?: '/',
            ]);
        }

        $rawPages = session('tracking_pages', 0);
        $pagesCount = (is_array($rawPages) ? count($rawPages) : (int) $rawPages) + 1;
        session(['tracking_pages' => $pagesCount]);

        $now = microtime(true);
        $durationSec = (int) max(0, $now - (float) session('tracking_session_start'));

        $formLoadTs = null;
        $formDuration = 0;
        if (session()->has("form_load.{$formName}")) {
            $load = (float) session("form_load.{$formName}");
            $formDuration = (int) max(0, $now - $load);
            $formLoadTs = date('Y-m-d H:i:s', (int) $load);
        }

        $isRepeat = session()->has('tracking_seen') ? 'Yes' : 'No';
        session(['tracking_seen' => true]);

        return array_merge([
            'form_name' => $formName,
            'request_timestamp' => $requestTs,
            'request_method' => $method,
            'request_uri' => $uri,
            'query_string' => $query,
            'host' => $host,
            'server_protocol' => $proto,
            'https_flag' => $https,
            'client_ip' => $ipInfo['client_ip'],
            'ip_version' => $ipInfo['ip_version'],
            'ip_hash' => $ipInfo['ip_hash'],
            'bot_indicator' => $bot,
            'accept_language' => $acceptLang,
            'accept_encoding' => $acceptEnc,
            'referrer_url' => $referrer,
            'traffic_channel' => $trafficChannel,
            'gclid' => $gclid ?: null,
            'fbclid' => $fbclid ?: null,
            'initial_referrer' => $referrer !== 'Not Available' ? $referrer : null,
            'utm_source' => $utmSource ?: 'Direct',
            'utm_medium' => $utmMedium ?: 'Not Available',
            'utm_campaign' => $utmCampaign ?: 'Not Available',
            'utm_term' => $utmTerm ?: 'Not Available',
            'utm_content' => $utmContent ?: 'Not Available',
            'landing_page' => session('tracking_landing', '/'),
            'session_id' => session()->getId() ?: 'Not Available',
            'session_start_time' => date('Y-m-d H:i:s', (int) session('tracking_session_start')),
            'session_end_time' => date('Y-m-d H:i:s', (int) $now),
            'session_duration_seconds' => $durationSec,
            'pages_viewed_count' => $pagesCount,
            'form_load_timestamp' => $formLoadTs,
            'form_submit_timestamp' => date('Y-m-d H:i:s', (int) $now),
            'form_completion_seconds' => $formDuration,
            'repeat_visit_flag' => $isRepeat,
        ], $loc, $uaData);
    }

    /**
     * Check if a request log should be skipped (e.g. search engines, bots).
     */
    public function shouldSkip(array $ctx, string $entityType = 'other'): bool
    {
        // Explicit human inquiries (WhatsApp clicks, contact messages, bookings) should NEVER be dropped
        if (in_array($entityType, ['whatsapp', 'contact', 'booking', 'inquiry'])) {
            return false;
        }

        $ip = strtolower($ctx['client_ip'] ?? '');
        $ua = strtolower($ctx['user_agent'] ?? '');

        if (empty($ip) || in_array($ip, ['not available', '0.0.0.0', '127.0.0.1', '::1', 'localhost'])) {
            return true;
        }

        // Check if IP is in the active ignored list
        if (app(\App\Services\IpSecurityService::class)->isIpIgnoredFromAnalytics($ip)) {
            return true;
        }

        if (($ctx['bot_indicator'] ?? '') === 'Likely Bot') {
            return true;
        }

        $bots = ['googlebot', 'adsbot-google', 'bingbot', 'duckduckbot', 'baiduspider', 'yandexbot', 'ahrefsbot', 'semrushbot', 'mj12bot', 'petalbot', 'applebot', 'gptbot', 'claudebot', 'perplexitybot', 'facebookexternalhit', 'twitterbot', 'slackbot', 'telegrambot', 'curl', 'wget', 'python-requests', 'httpclient', 'libwww'];
        foreach ($bots as $b) {
            if (str_contains($ua, $b)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine standardized traffic channel from attribution parameters.
     */
    public static function determineChannel(?string $source, ?string $medium = null, ?string $gclid = null, ?string $fbclid = null, ?string $referrer = null): string
    {
        $src = strtolower(trim((string) $source));
        $med = strtolower(trim((string) $medium));
        $ref = strtolower(trim((string) $referrer));

        // 1. Google Ads
        if (! empty($gclid) || str_contains($src, 'google ads') || (str_contains($src, 'google') && in_array($med, ['cpc', 'ppc', 'paid', 'ad', 'ads', 'search', 'paidsearch'])) || str_contains($ref, 'syndicatedsearch.goog')) {
            return 'Google Ads';
        }

        // 2. Meta Ads (Facebook / Instagram Paid)
        if (! empty($fbclid) || (in_array($src, ['facebook', 'instagram', 'meta', 'fb', 'ig']) && in_array($med, ['cpc', 'ppc', 'paid', 'ad', 'ads', 'sponsored']))) {
            return 'Meta Ads';
        }

        // 3. TikTok Ads
        if (str_contains($src, 'tiktok') && in_array($med, ['cpc', 'ppc', 'paid', 'ad', 'ads'])) {
            return 'TikTok Ads';
        }

        // 4. Bing Ads
        if (str_contains($src, 'bing') && in_array($med, ['cpc', 'ppc', 'paid', 'ad', 'ads'])) {
            return 'Bing Ads';
        }

        // 5. Social Organic
        if (in_array($med, ['social', 'organic_social']) || in_array($src, ['facebook', 'instagram', 'tiktok', 'youtube', 'linkedin', 'twitter', 'pinterest', 'threads', 'x']) || str_contains($ref, 'instagram.com') || str_contains($ref, 'facebook.com') || str_contains($ref, 'fb.com') || str_contains($ref, 'tiktok.com') || str_contains($ref, 'youtube.com') || str_contains($ref, 't.co') || str_contains($ref, 'linkedin.com')) {
            return 'Social';
        }

        // 6. Organic Search
        if ($med === 'organic' || str_contains($src, 'organic') || str_contains($ref, 'google.') || str_contains($ref, 'bing.com') || str_contains($ref, 'yandex.') || str_contains($ref, 'yahoo.com') || str_contains($ref, 'duckduckgo.com') || str_contains($ref, 'ecosia.org') || str_contains($ref, 'baidu.com')) {
            return 'Organic Search';
        }

        // 7. Email Marketing
        if (in_array($med, ['email', 'newsletter']) || str_contains($src, 'newsletter') || str_contains($src, 'mail')) {
            return 'Email';
        }

        // 8. Referral
        if ($med === 'referral' || (! empty($ref) && $ref !== 'not available' && ! str_contains($ref, 'dunesdiscoverytourism.com') && ! str_contains($ref, '127.0.0.1') && ! str_contains($ref, 'localhost'))) {
            return 'Referral';
        }

        // 9. Direct / Fallback
        return 'Direct';
    }

    /**
     * Create request log and return its ID.
     */
    public function logRequest(string $entityType, ?int $entityId, string $formName, array $ctx): ?int
    {
        if ($this->shouldSkip($ctx, $entityType)) {
            return null;
        }

        try {
            $log = RequestLog::create(array_merge([
                'entity_type' => $entityType,
                'entity_id' => $entityId,
            ], $ctx));

            return $log->id;
        } catch (\Exception $e) {
            Log::error('Failed to write request log context: '.$e->getMessage(), [
                'ctx' => $ctx,
            ]);

            return null;
        }
    }
}
