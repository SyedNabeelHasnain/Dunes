<?php

namespace App\Http\Controllers;

use App\Models\PrivacyConsent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Cookie;

class PrivacyConsentController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        abort_unless($request->isJson(), 415);
        $origin = $request->headers->get('Origin');
        abort_if($origin !== null && $origin !== $request->getSchemeAndHttpHost(), 403);

        $validated = $request->validate([
            'action' => ['required', Rule::in(['accept_all', 'reject_all', 'custom', 'withdraw'])],
            'analytics' => ['required', 'boolean'],
            'marketing' => ['required', 'boolean'],
            'functional' => ['required', 'boolean'],
            'page_url' => ['nullable', 'string', 'max:500'],
        ]);

        $consentVersion = PrivacyConsent::policyVersion();

        $analytics = $validated['action'] === 'reject_all' || $validated['action'] === 'withdraw' ? false : (bool) $validated['analytics'];
        $marketing = $validated['action'] === 'reject_all' || $validated['action'] === 'withdraw' ? false : (bool) $validated['marketing'];
        $functional = $validated['action'] === 'reject_all' || $validated['action'] === 'withdraw' ? false : (bool) $validated['functional'];

        if ($validated['action'] === 'accept_all') {
            $analytics = true;
            $marketing = true;
            $functional = true;
        }

        $submittedReceipt = $request->cookie(PrivacyConsent::MARKETING_RECEIPT_COOKIE);
        $previous = PrivacyConsent::latestReceiptDecision(is_string($submittedReceipt) ? $submittedReceipt : null);
        $consentId = $previous?->consent_id ?? (string) Str::uuid();
        $receipt = $previous ? $submittedReceipt : ($marketing ? bin2hex(random_bytes(32)) : null);

        $ipHash = hash_hmac('sha256', (string) ($request->ip() ?? '0.0.0.0'), (string) config('app.key'));

        PrivacyConsent::create([
            'consent_id' => $consentId,
            'marketing_receipt_hash' => $receipt !== null ? hash('sha256', $receipt) : null,
            'session_id' => $request->hasSession() ? $request->session()->getId() : null,
            'ip_hash' => $ipHash,
            'locale' => app()->getLocale() ?: 'en',
            'necessary' => true,
            'analytics' => $analytics,
            'marketing' => $marketing,
            'functional' => $functional,
            'consent_version' => $consentVersion,
            'action' => $validated['action'],
            'page_url' => Str::limit((string) ($validated['page_url'] ?? $request->headers->get('Referer') ?? ''), 500, '') ?: null,
            'user_agent' => Str::limit((string) $request->userAgent(), 490),
            'consented_at' => now(),
        ]);

        $cookiePayload = [
            'id' => $consentId,
            'version' => $consentVersion,
            'v' => $consentVersion,
            'necessary' => true,
            'analytics' => $analytics,
            'marketing' => $marketing,
            'functional' => $functional,
            'updated_at' => now()->toIso8601String(),
        ];

        $cookie = cookie(
            name: 'ddt_consent_v1',
            value: json_encode($cookiePayload),
            minutes: PrivacyConsent::COOKIE_LIFETIME_MINUTES,
            path: '/',
            domain: null,
            secure: $request->isSecure(),
            httpOnly: false,
            raw: false,
            sameSite: 'Lax',
        );

        $response = response()->json([
            'success' => true,
            'consent' => $cookiePayload,
        ], headers: ['Cache-Control' => 'no-store, private'])->withCookie($cookie);

        if ($receipt !== null) {
            $response->withCookie(Cookie::create(
                name: PrivacyConsent::MARKETING_RECEIPT_COOKIE,
                value: $receipt,
                expire: now()->addMinutes(PrivacyConsent::COOKIE_LIFETIME_MINUTES),
                path: '/',
                domain: null,
                secure: true,
                httpOnly: true,
                sameSite: Cookie::SAMESITE_STRICT,
            ));
        }

        return $response;
    }
}
