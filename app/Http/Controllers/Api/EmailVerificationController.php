<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\OtpMail;
use App\Models\EmailOtp;
use App\Models\VerifiedEmail;
use App\Services\EmailMarketingService;
use App\Services\Mail\SmtpDiagnosticService;
use App\Services\Security\ContactSpamGuardService;
use App\Services\SettingsService;
use App\Services\SyntheticTesting\SyntheticVisitorSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

class EmailVerificationController extends Controller
{
    /**
     * Check if email is already verified.
     */
    public function status(Request $request): JsonResponse
    {
        $email = trim(strtolower($request->input('email', '')));
        if (empty($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['success' => false, 'message' => 'Invalid email address'], 400);
        }

        $verified = VerifiedEmail::isVerified($email);

        return response()->json(['success' => true, 'verified' => $verified]);
    }

    /**
     * Send OTP to visitor's email.
     */
    public function sendOtp(Request $request): JsonResponse
    {
        $email = trim(strtolower($request->input('email', '')));
        if (empty($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['success' => false, 'message' => 'Invalid email address'], 400);
        }

        // If already verified in DB/session, never send another OTP
        if (VerifiedEmail::isVerified($email)) {
            return response()->json([
                'success' => true,
                'already_verified' => true,
                'verified' => true,
                'message' => 'Email address is already verified.',
            ]);
        }

        // Anti-OTP-Bombing & Disposable/MX Domain Guard
        $otpGuard = app(ContactSpamGuardService::class)->guardOtpRequest($request, $email);
        if (! $otpGuard['allowed']) {
            return response()->json([
                'success' => false,
                'message' => $otpGuard['message'] ?: 'Unable to dispatch verification code at this time.',
            ], (int) ($otpGuard['http_status'] ?? 422));
        }

        // Global rate limiting per email (max 5 OTPs per 10 minutes)
        $emailRateKey = 'send_otp:'.md5($email);
        if (! SyntheticVisitorSession::isSimulating() && RateLimiter::tooManyAttempts($emailRateKey, 5)) {
            $seconds = RateLimiter::availableIn($emailRateKey);

            return response()->json([
                'success' => false,
                'message' => "Too many OTP requests. Please wait {$seconds}s before requesting another.",
            ], 429);
        }

        // Cooldown check (60 seconds) backed by Cache (works across stateless API & session requests)
        $rateKey = 'otp_sent_'.md5($email);
        $lastSent = (int) (Cache::get($rateKey) ?: ($request->hasSession() ? session($rateKey, 0) : 0));
        if (! SyntheticVisitorSession::isSimulating() && $lastSent > 0) {
            $elapsed = time() - $lastSent;
            if ($elapsed < 60) {
                $wait = 60 - $elapsed;

                return response()->json([
                    'success' => false,
                    'message' => "Please wait {$wait}s before requesting another OTP",
                ]);
            }
        }

        if (! SyntheticVisitorSession::isSimulating()) {
            RateLimiter::hit($emailRateKey, 600);
        }

        // Generate 6-digit OTP
        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        Cache::put($rateKey, time(), 60);
        if ($request->hasSession()) {
            session([
                $rateKey => time(),
                'otp_email' => $email,
                'otp_code' => $otp,
                'otp_expiry' => time() + 300, // 5 minutes
            ]);
        }

        // Invalidate any prior unused OTPs for this email before issuing the new hashed code
        try {
            EmailOtp::where('email', $email)->delete();
            EmailOtp::create([
                'email' => $email,
                'otp' => hash('sha256', $otp),
                'expires_at' => now()->addMinutes(5),
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to write email OTP audit log: '.$e->getMessage());
        }

        // Send the OTP email using live runtime SMTP / Failover config
        try {
            if (! app()->environment('testing') && ! SyntheticVisitorSession::shouldSuppressExternalSideEffects()) {
                app(EmailMarketingService::class)->applySmtpConfig();
            }
            $fromEmail = app(SettingsService::class)->getFromEmail();
            Mail::to($email)->send((new OtpMail($otp))->from($fromEmail, 'Dunes Discovery Tourism'));
            app(SmtpDiagnosticService::class)->recordSuccess('email_otp');

            return response()->json(['success' => true, 'message' => 'OTP sent successfully to '.$email]);

        } catch (\Throwable $e) {
            Log::error("Failed to dispatch OTP email to {$email}: ".$e->getMessage());
            app(SmtpDiagnosticService::class)->recordFailure('email_otp', $e, $email);

            return response()->json([
                'success' => false,
                'message' => 'Failed to send verification code. Please check your email address or contact us on WhatsApp.',
            ]);
        }
    }

    /**
     * Verify the user's OTP.
     */
    public function verifyOtp(Request $request): JsonResponse
    {
        $email = trim(strtolower($request->input('email', '')));
        $otp = preg_replace('/[^0-9]/', '', (string) $request->input('otp', ''));

        if (empty($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['success' => false, 'message' => 'Invalid email address'], 400);
        }

        if (VerifiedEmail::isVerified($email)) {
            return response()->json(['success' => true, 'verified' => true, 'message' => 'Email verified successfully']);
        }

        if (strlen($otp) !== 6) {
            return response()->json(['success' => false, 'message' => 'OTP must be exactly 6 digits'], 400);
        }

        $attemptKey = 'verify_otp_attempts:'.md5($email);
        if (RateLimiter::tooManyAttempts($attemptKey, 5)) {
            $seconds = RateLimiter::availableIn($attemptKey);

            return response()->json([
                'success' => false,
                'message' => "Too many incorrect attempts. Please wait {$seconds}s before trying again.",
            ], 429);
        }

        $sessionEmail = session('otp_email');
        $sessionCode = session('otp_code');
        $sessionExpiry = session('otp_expiry');

        $isValid = false;

        // 1. Session check
        if ($sessionEmail === $email
            && hash_equals((string) $sessionCode, $otp)
            && time() < (int) $sessionExpiry
        ) {
            $isValid = true;
            session()->forget(['otp_email', 'otp_code', 'otp_expiry']);
        }

        // 2. Database audit log fallback check
        if (! $isValid) {
            $hashedOtp = hash('sha256', $otp);
            $dbOtp = EmailOtp::where('email', $email)
                ->where('otp', $hashedOtp)
                ->where('expires_at', '>', now())
                ->first();

            if ($dbOtp) {
                $isValid = true;
                try {
                    $dbOtp->delete();
                } catch (\Throwable $e) {
                    Log::warning('EmailVerificationController failed to delete consumed OTP record', ['otp_id' => $dbOtp->id ?? null, 'error' => $e->getMessage()]);
                }
            }
        }

        if ($isValid) {
            RateLimiter::clear($attemptKey);
            VerifiedEmail::markVerified($email);

            return response()->json(['success' => true, 'verified' => true, 'message' => 'Email verified successfully']);
        }

        RateLimiter::hit($attemptKey, 300);

        return response()->json([
            'success' => false,
            'message' => 'Invalid or expired OTP. Please request a new one.',
        ]);
    }
}
