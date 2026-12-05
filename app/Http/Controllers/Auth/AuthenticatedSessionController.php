<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\Security\TotpService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    private const TWO_FACTOR_SESSION_KEY = 'auth.two_factor_challenge';

    /**
     * Display the login view.
     */
    public function create(Request $request): View
    {
        $request->session()->forget(self::TWO_FACTOR_SESSION_KEY);

        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->session()->forget(self::TWO_FACTOR_SESSION_KEY);
        ['user' => $user, 'usedRecoveryPassword' => $usedRecoveryPassword] = $request->authenticate();
        $remember = $request->boolean('remember');

        if ($user->hasTwoFactorEnabled()) {
            $request->session()->regenerate(true);
            $request->session()->put(self::TWO_FACTOR_SESSION_KEY, [
                'user_id' => $user->id,
                'credential_version' => $this->credentialVersion($user, $usedRecoveryPassword),
                'remember' => $remember,
                'used_recovery_password' => $usedRecoveryPassword,
                'expires_at' => now()->addMinutes(5)->timestamp,
            ]);

            return redirect()->route('login.two-factor');
        }

        if ($usedRecoveryPassword) {
            $user->restoreAdminPassword((string) LoginRequest::configuredRecoveryPassword());
        }

        return $this->completeSignIn($request, $user, $remember);
    }

    public function showTwoFactor(Request $request): Response|RedirectResponse
    {
        if ($this->pendingChallenge($request) === null) {
            return redirect()->route('login');
        }

        return response()->view('auth.two-factor')
            ->header('Cache-Control', 'private, no-store');
    }

    public function verifyTwoFactor(Request $request, TotpService $totp): RedirectResponse
    {
        $challenge = $this->pendingChallenge($request);
        if ($challenge === null) {
            return redirect()->route('login');
        }

        $rateLimitKey = 'staff-two-factor:'.$challenge['user_id'];
        if (RateLimiter::tooManyAttempts($rateLimitKey, 5)) {
            return back()->withErrors([
                'code' => __('Too many attempts. Try again in :seconds seconds.', [
                    'seconds' => RateLimiter::availableIn($rateLimitKey),
                ]),
            ]);
        }

        $code = $request->input('code');
        $user = is_string($code) && preg_match('/\A(?:[0-9]{6}|[A-Za-z0-9]{4}(?:-[A-Za-z0-9]{4}){2})\z/', $code)
            ? DB::transaction(function () use ($challenge, $code, $totp): ?User {
                $user = User::query()->lockForUpdate()->find($challenge['user_id']);

                if (! $user || ! $user->is_active || ! $user->hasTwoFactorEnabled()
                    || ! hash_equals($challenge['credential_version'], $this->credentialVersion($user, $challenge['used_recovery_password']))
                    || ! $this->consumeTwoFactorCode($user, $code, $totp)) {
                    return null;
                }

                if ($challenge['used_recovery_password']) {
                    $user->restoreAdminPassword((string) LoginRequest::configuredRecoveryPassword());
                }

                return $user;
            })
            : null;

        if (! $user) {
            RateLimiter::hit($rateLimitKey);

            return back()->withErrors(['code' => __('Enter a current authenticator code or an unused recovery code.')]);
        }

        RateLimiter::clear($rateLimitKey);
        $request->session()->forget(self::TWO_FACTOR_SESSION_KEY);

        return $this->completeSignIn($request, $user, $challenge['remember']);
    }

    /**
     * @return array{user_id: int, credential_version: string, remember: bool, used_recovery_password: bool, expires_at: int}|null
     */
    private function pendingChallenge(Request $request): ?array
    {
        $challenge = $request->session()->get(self::TWO_FACTOR_SESSION_KEY);
        if ($challenge === null || $challenge['expires_at'] <= now()->timestamp) {
            $request->session()->forget(self::TWO_FACTOR_SESSION_KEY);

            return null;
        }

        return $challenge;
    }

    private function credentialVersion(User $user, bool $usedRecoveryPassword): string
    {
        $passwordFingerprint = $usedRecoveryPassword ? LoginRequest::configuredRecoveryPassword() : null;

        return hash_hmac(
            'sha256',
            $user->getAuthPassword()."\n".$user->two_factor_secret."\n".$passwordFingerprint,
            (string) config('app.key'),
        );
    }

    private function consumeTwoFactorCode(User $user, #[\SensitiveParameter] string $code, TotpService $totp): bool
    {
        try {
            if (strlen($code) === 6) {
                $secret = Crypt::decryptString($user->two_factor_secret);
                $step = $totp->matchingTimeStep($secret, $code, timestamp: now()->timestamp);
                if ($step === null || ($user->two_factor_last_used_step !== null && $step <= $user->two_factor_last_used_step)) {
                    return false;
                }

                return $user->forceFill(['two_factor_last_used_step' => $step])->save();
            }

            $encryptedCodes = $user->two_factor_recovery_codes;
            $hashes = $encryptedCodes ? json_decode(Crypt::decryptString($encryptedCodes), true) : [];
            $remaining = is_array($hashes) ? $totp->consumeRecoveryCode($hashes, $code) : null;
            if ($remaining === null) {
                return false;
            }

            return $user->forceFill([
                'two_factor_recovery_codes' => Crypt::encryptString(json_encode($remaining, JSON_THROW_ON_ERROR)),
            ])->save();
        } catch (DecryptException $exception) {
            report($exception);

            return false;
        }
    }

    private function completeSignIn(Request $request, User $user, bool $remember): RedirectResponse
    {
        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
