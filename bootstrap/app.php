<?php

use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TrackVisitor;
use App\Models\PrivacyConsent;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: [
            __DIR__.'/../routes/optimization.php',
            __DIR__.'/../routes/web.php',
        ],
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->encryptCookies(except: [
            'ddt_consent_v1',
            PrivacyConsent::MARKETING_RECEIPT_COOKIE,
        ]);
        $middleware->alias([
            'permission' => \App\Http\Middleware\RequirePermission::class,
        ]);
        $middleware->validateCsrfTokens(except: [
            'api/*',
            'ajax.php',
        ]);
        $middleware->web(prepend: [
            \App\Http\Middleware\LiteSpeedCacheMiddleware::class,
        ]);
        $middleware->web(append: [
            \App\Http\Middleware\IpFirewallMiddleware::class,
            TrackVisitor::class,
            \App\Http\Middleware\TrackBacklinkReferralMiddleware::class,
            \App\Http\Middleware\DynamicRedirectMiddleware::class,
            SecurityHeaders::class,
            \App\Http\Middleware\RobotsHeaderMiddleware::class,
            SetLocale::class,
        ]);
        $middleware->api(prepend: [
            \App\Http\Middleware\IpFirewallMiddleware::class,
        ]);
        $middleware->api(append: [
            SecurityHeaders::class,
            \App\Http\Middleware\RobotsHeaderMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->is('ajax.php') || $request->is('security/unblock-request') || $request->ajax() || $request->wantsJson(),
        );

        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() === 404) {
                if (! $request->is('admin*', 'api*', 'assets/*', 'build/*', 'storage/*', 'images/*', 'uploads/*') && ! app()->runningUnitTests()) {
                    app()->terminating(function () {
                        try {
                            $tracker = app(\App\Services\VisitorTrackerService::class);
                            $ctx = $tracker->collectRequestContext('404_not_found', ['skip_geoip_http' => true]);
                            $tracker->logRequest('error_404', 0, '404_not_found', $ctx);
                        } catch (\Throwable $trackEx) {
                        }
                    });
                }
            }

            $isAuthOrAdminPath = $request->is('admin*', 'login', 'login/*', 'profile*', 'password*', 'confirm-password', 'forgot-password', 'reset-password*');

            if ($e->getStatusCode() === 419) {
                if ($request->is('api/*') || $request->is('ajax.php') || $request->ajax() || $request->expectsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Security token expired. Please refresh the page.',
                    ], 419);
                }

                if ($isAuthOrAdminPath) {
                    return redirect()->route('login')
                        ->with('status', 'Your session expired for security reasons. Please enter your credentials to sign in.')
                        ->withInput($request->except('password', 'current_password', 'password_confirmation', 'code', '_token'));
                }

                return redirect()->back()
                    ->with('error', 'Your session expired. Please refresh the page and try again.')
                    ->withInput($request->except('password', '_token'));
            }

            if ($e->getStatusCode() === 429) {
                if ($request->is('api/*') || $request->is('ajax.php') || $request->ajax() || $request->expectsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Too many requests. Please wait a moment and try again.',
                    ], 429);
                }

                if ($isAuthOrAdminPath) {
                    return redirect()->route('login')
                        ->with('status', 'Too many requests were detected from your network. Please wait a moment and try again.')
                        ->withInput($request->except('password', 'current_password', 'password_confirmation', 'code', '_token'));
                }

                return redirect()->back()
                    ->with('error', 'Too many requests were detected. Please wait a moment and try again.')
                    ->withInput($request->except('password', '_token'));
            }
        });

        $exceptions->render(function (DecryptException $e, Request $request) {
            if ($request->is('api/*') || $request->is('ajax.php') || $request->ajax() || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Session expired. Please refresh the page.',
                ], 419);
            }

            $sessionCookie = (string) config('session.cookie', 'laravel_session');
            $recallerCookie = \Illuminate\Support\Facades\Auth::guard('web')->getRecallerName();

            return redirect($request->fullUrl())
                ->withCookie(cookie()->forget($sessionCookie))
                ->withCookie(cookie()->forget('laravel_session'))
                ->withCookie(cookie()->forget('laravel-session'))
                ->withCookie(cookie()->forget('XSRF-TOKEN'))
                ->withCookie(cookie()->forget($recallerCookie));
        });
    })->create();
