<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class LiteSpeedCacheMiddleware
{
    /**
     * Public routes that must NEVER be served from LiteSpeed shared guest cache.
     *
     * @var array<int, string>
     */
    private const EXCLUDED_PATTERNS = [
        'admin*',
        'login',
        'login/*',
        'register',
        'logout',
        'profile*',
        'password*',
        'confirm-password',
        'forgot-password',
        'reset-password*',
        'verify-email*',
        'contact',
        '*/contact',
        'checkout*',
        '*/checkout*',
        'booking*',
        '*/booking*',
        'thankyou',
        '*/thankyou',
        'payment-cancel',
        '*/payment-cancel',
        'review*',
        '*/review*',
        'unsubscribe*',
        'email/*',
        'driver*',
        'feeds/google-ads*',
        'security*',
        'api*',
        'ajax.php',
        'search*',
        '*/search*',
        'wiki/search',
        '*/wiki/search',
        'up',
        'cron-status',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Automatically purge LiteSpeed public page cache on any successful Admin CMS write
        if (
            $request->is('admin*')
            && ! $request->isMethod('GET')
            && ! $request->isMethod('HEAD')
            && $response->getStatusCode() < 400
        ) {
            $response->headers->set('X-LiteSpeed-Cache-Control', 'no-cache');
            $response->headers->set('X-LiteSpeed-Purge', '*');

            return $response;
        }

        if (! $this->isCacheableGuestResponse($request, $response)) {
            $response->headers->set('X-LiteSpeed-Cache-Control', 'no-cache');

            return $response;
        }

        // Remove ephemeral anonymous session/CSRF Set-Cookie headers so Hostinger LiteSpeed stores a shared HIT
        $sessionCookie = (string) config('session.cookie', 'laravel_session');
        $ephemeralCookies = [$sessionCookie, 'laravel_session', 'laravel-session', 'XSRF-TOKEN'];

        $preserved = [];
        foreach ($response->headers->getCookies() as $cookie) {
            if (! in_array($cookie->getName(), $ephemeralCookies, true)) {
                $preserved[] = $cookie;
            }
        }

        // If an intentional attribution/consent cookie (e.g. dunes_backlink_ref) is being set on this response, bypass shared cache
        if (! empty($preserved)) {
            $response->headers->set('X-LiteSpeed-Cache-Control', 'no-cache');

            return $response;
        }

        $response->headers->remove('Set-Cookie');
        $response->headers->set('X-LiteSpeed-Cache-Control', 'public, max-age=300');
        $response->headers->set('X-LiteSpeed-Tag', 'public_page');

        return $response;
    }

    private function isCacheableGuestResponse(Request $request, Response $response): bool
    {
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return false;
        }

        if ($response->getStatusCode() !== 200 || $request->ajax()) {
            return false;
        }

        if (! empty($request->query())) {
            return false;
        }

        if (Auth::check()) {
            return false;
        }

        // Skip shared cache if a remember-me cookie indicates an authenticated admin session
        foreach ($request->cookies->keys() as $cookieName) {
            if (str_starts_with((string) $cookieName, 'remember_web_')) {
                return false;
            }
        }

        foreach (self::EXCLUDED_PATTERNS as $pattern) {
            if ($request->is($pattern)) {
                return false;
            }
        }

        $contentType = strtolower((string) $response->headers->get('Content-Type', 'text/html'));
        if (
            ! str_contains($contentType, 'text/html')
            && ! str_contains($contentType, 'xml')
            && ! str_contains($contentType, 'text/plain')
        ) {
            return false;
        }

        return true;
    }
}
