<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Governance\ConfigAuditService;
use App\Services\Security\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;

class AdminMfaController extends Controller
{
    public function __construct(
        protected TotpService $totp,
        protected ConfigAuditService $audit,
    ) {}

    public function show(Request $request): View
    {
        $user = $request->user();
        $enabled = $user->hasTwoFactorEnabled();
        $pendingSecret = $request->session()->get('mfa_pending_secret');

        if (! $enabled && empty($pendingSecret)) {
            $pendingSecret = $this->totp->generateSecret();
            $request->session()->put('mfa_pending_secret', $pendingSecret);
        }

        $otpAuthUri = ! $enabled && $pendingSecret
            ? $this->totp->buildOtpAuthUri('Dunes Discovery CMS', (string) $user->email, (string) $pendingSecret)
            : null;

        return view('admin.security.mfa', [
            'user' => $user,
            'enabled' => $enabled,
            'pendingSecret' => $pendingSecret,
            'otpAuthUri' => $otpAuthUri,
            'recoveryCodes' => $request->session()->get('mfa_fresh_recovery_codes', []),
        ]);
    }

    public function enable(Request $request): RedirectResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'min:6', 'max:10'],
        ]);

        $user = $request->user();
        if ($user->hasTwoFactorEnabled()) {
            return redirect()->route('admin.security.mfa.show');
        }

        $secret = (string) $request->session()->get('mfa_pending_secret', '');

        if ($secret === '' || ! $this->totp->verifyCode($secret, (string) $request->input('code'))) {
            return back()->withErrors(['code' => 'Invalid 6-digit authenticator code. Please verify device clock and try again.']);
        }

        $codes = $this->totp->generateRecoveryCodes(8);
        $user->forceFill([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_recovery_codes' => Crypt::encryptString(json_encode($codes['hashed'])),
            'two_factor_confirmed_at' => now(),
            'two_factor_last_used_step' => null,
            'remember_token' => null,
        ])->save();

        $request->session()->forget('mfa_pending_secret');
        $request->session()->flash('mfa_fresh_recovery_codes', $codes['plain']);

        $this->audit->log(
            section: 'security',
            action: 'mfa_enabled',
            settingKey: "user:{$user->id}:mfa",
            oldValue: 'disabled',
            newValue: 'enabled',
            entityType: $user::class,
            entityId: $user->id,
            summary: "Enabled RFC 6238 TOTP MFA for {$user->email}",
            actor: $user,
        );

        return redirect()->route('admin.security.mfa.show')
            ->with('success', 'Two-Factor Authentication (TOTP MFA) enabled. Save your one-time recovery codes securely.');
    }

    public function disable(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
        ]);

        $user = $request->user();
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_used_step' => null,
        ])->save();

        $this->audit->log(
            section: 'security',
            action: 'mfa_disabled',
            settingKey: "user:{$user->id}:mfa",
            oldValue: 'enabled',
            newValue: 'disabled',
            entityType: $user::class,
            entityId: $user->id,
            summary: "Disabled TOTP MFA for {$user->email}",
            actor: $user,
        );

        return redirect()->route('admin.security.mfa.show')
            ->with('success', 'Two-Factor Authentication disabled for your account.');
    }
}
