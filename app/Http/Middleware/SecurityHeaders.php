<?php

namespace App\Http\Middleware;

use App\Services\SettingsService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $scriptSrc = [
            "'self'",
            "'unsafe-inline'",
            "'unsafe-eval'",
            'https://code.jquery.com',
            'https://cdn.datatables.net',
            'https://cdn.jsdelivr.net',
            'https://cdnjs.cloudflare.com',
            'https://www.googletagmanager.com',
            'https://*.googletagmanager.com',
            'https://tagmanager.google.com',
            'https://tagassistant.google.com',
            'https://www.google-analytics.com',
            'https://*.doubleclick.net',
            'https://www.googleadservices.com',
            'https://pagead2.googlesyndication.com',
            'https://*.googlesyndication.com',
            'https://connect.facebook.net',
            'https://*.facebook.net',
            'https://www.clarity.ms',
            'https://scripts.clarity.ms',
            'https://challenges.cloudflare.com',
            'https://static.cloudflareinsights.com',
            'https://www.google.com',
            'https://www.gstatic.com',
            'https://www.recaptcha.net',
            'https://maps.googleapis.com',
            'https://maps.gstatic.com',
        ];
        $connectSrc = [
            "'self'",
            'https://www.google.com',
            'https://google.com',
            'https://www.google.ae',
            'https://www.gstatic.com',
            'https://www.recaptcha.net',
            'https://www.google-analytics.com',
            'https://*.google-analytics.com',
            'https://analytics.google.com',
            'https://*.analytics.google.com',
            'https://*.doubleclick.net',
            'https://www.googleadservices.com',
            'https://pagead2.googlesyndication.com',
            'https://*.googlesyndication.com',
            'https://www.googletagmanager.com',
            'https://*.googletagmanager.com',
            'https://tagmanager.google.com',
            'https://tagassistant.google.com',
            'https://connect.facebook.net',
            'https://*.facebook.net',
            'https://graph.facebook.com',
            'https://www.facebook.com',
            'https://*.facebook.com',
            'https://www.clarity.ms',
            'https://*.clarity.ms',
            'https://c.bing.com',
            'https://cloudflareinsights.com',
            'https://photon.komoot.io',
            'https://nominatim.openstreetmap.org',
            'https://api64.ipify.org',
            'https://freeipapi.com',
            'https://free.freeipapi.com',
            'https://*.freeipapi.com',
            'https://ipwho.is',
            'https://api-v2.ziina.com',
            'https://pay.ziina.com',
            'https://maps.googleapis.com',
        ];
        $referrerPolicy = 'strict-origin-when-cross-origin';
        $permissionsPolicy = $request->is('driver/*')
            ? 'camera=(self), microphone=(), geolocation=(self)'
            : 'camera=(), microphone=(), geolocation=(self)';
        $hstsEnabled = true;
        $cspExtra = '';

        try {
            if (class_exists(SettingsService::class)) {
                $rawSettings = app(SettingsService::class)->all();
                $settings = $rawSettings instanceof Collection ? $rawSettings->all() : (is_array($rawSettings) ? $rawSettings : []);
                if (! empty($settings['security_referrer_policy'])) {
                    $referrerPolicy = preg_replace('/[\r\n]+/', '', trim((string) $settings['security_referrer_policy']));
                }
                if (! empty($settings['security_permissions_policy']) && ! $request->is('driver/*')) {
                    $permissionsPolicy = preg_replace('/[\r\n]+/', '', trim((string) $settings['security_permissions_policy']));
                }
                if (array_key_exists('security_hsts_enabled', $settings) && $settings['security_hsts_enabled'] !== '') {
                    $hstsEnabled = (string) $settings['security_hsts_enabled'] !== '0';
                }
                if (! empty($settings['gtm_server_url'])) {
                    $sgtmOrigin = trim((string) $settings['gtm_server_url']);
                    $parsed = parse_url($sgtmOrigin);
                    if (! empty($parsed['scheme']) && ! empty($parsed['host']) && strtolower($parsed['scheme']) === 'https') {
                        $origin = 'https://'.$parsed['host'].(! empty($parsed['port']) ? ':'.$parsed['port'] : '');
                        $scriptSrc[] = $origin;
                        $connectSrc[] = $origin;
                    }
                }
                if (! empty($settings['security_csp_extra'])) {
                    $cspExtra = preg_replace('/[\r\n]+/', ' ', trim((string) $settings['security_csp_extra']));
                }
            }
        } catch (\Throwable) {
            // Keep fail-safe baseline headers when DB is unavailable during early bootstrap or isolated unit tests.
        }

        $cspPolicy = implode('; ', [
            "default-src 'self'",
            'script-src '.implode(' ', array_unique($scriptSrc)),
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://fonts.bunny.net https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://cdn.datatables.net https://www.googletagmanager.com https://tagmanager.google.com https://tagassistant.google.com",
            "img-src 'self' data: blob: https:",
            "font-src 'self' data: https://fonts.gstatic.com https://fonts.bunny.net https://cdn.jsdelivr.net https://cdnjs.cloudflare.com",
            'connect-src '.implode(' ', array_unique($connectSrc)),
            "frame-src 'self' https://www.google.com https://maps.google.com https://www.recaptcha.net https://*.doubleclick.net https://pagead2.googlesyndication.com https://www.facebook.com https://challenges.cloudflare.com https://www.googletagmanager.com https://*.googletagmanager.com https://tagmanager.google.com https://tagassistant.google.com https://pay.ziina.com https://www.youtube.com https://www.youtube-nocookie.com",
            "media-src 'self' blob: https:",
            "worker-src 'self' blob:",
            "object-src 'none'",
            "base-uri 'self'",
            "frame-ancestors 'self'",
            "form-action 'self' https://pay.ziina.com https://api-v2.ziina.com https://wa.me https://api.whatsapp.com https://www.facebook.com",
            'upgrade-insecure-requests',
        ]).';';
        if ($cspExtra !== '') {
            $cspPolicy .= ' '.$cspExtra;
        }

        if ($response && isset($response->headers)) {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
            $response->headers->set('X-Content-Type-Options', 'nosniff');
            $response->headers->set('Referrer-Policy', $referrerPolicy);
            $response->headers->set('Permissions-Policy', $permissionsPolicy);
            if ($hstsEnabled) {
                $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
            }
            $response->headers->set('X-XSS-Protection', '0');
            // Isolate authenticated admin/portal panels with COOP while keeping public storefront
            // window.opener intact so Google Tag Assistant & Ads Troubleshoot connect reliably.
            $isRestrictedPanel = $request->is('admin', 'admin/*', 'login', 'login/*', 'register', 'profile', 'profile/*', 'driver', 'driver/*');
            $response->headers->set('Cross-Origin-Opener-Policy', $isRestrictedPanel ? 'same-origin-allow-popups' : 'unsafe-none');
            $response->headers->set('Cross-Origin-Resource-Policy', 'same-site');
            $response->headers->set('Content-Security-Policy', $cspPolicy);
        }

        return $response;
    }
}
