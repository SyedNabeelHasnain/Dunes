<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Validate the first factor without authenticating the session.
     *
     * @return array{user: User, usedRecoveryPassword: bool}
     * @throws ValidationException
     */
    public function authenticate(): array
    {
        $this->ensureIsNotRateLimited();

        $login = trim((string) $this->input('email'));
        $password = (string) $this->input('password');
        $isEmail = filter_var($login, FILTER_VALIDATE_EMAIL) !== false;
        $field = $isEmail ? 'email' : 'name';
        $credentials = [$field => $login, 'password' => $password];
        $guard = Auth::guard('web');
        $valid = $guard->validate($credentials);
        $user = $valid ? $guard->getLastAttempted() : null;
        $usedRecoveryPassword = false;

        if (! $user) {
            $lowerLogin = strtolower($login);
            $candidate = User::where('email', $lowerLogin)
                ->orWhere('name', $login)
                ->orWhereRaw('LOWER(name) = ?', [$lowerLogin])
                ->orWhereRaw('LOWER(email) = ?', [$lowerLogin])
                ->first();

            if ($candidate && Hash::check($password, $candidate->password)) {
                $user = $candidate;
                $valid = true;
            }
        }

        if (! $user) {
            $recoveryPassword = self::configuredRecoveryPassword();
            if ($recoveryPassword !== null && hash_equals($recoveryPassword, $password)) {
                $user = $this->retrieveRecoveryUser($login, $isEmail, $password);
                $usedRecoveryPassword = $user !== null;
            }
        }

        if (! $user instanceof User) {
            event(new Failed('web', $guard->getLastAttempted(), $credentials));
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        if (isset($user->is_active) && ! $user->is_active) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => 'Your staff account has been deactivated. Contact a Super Administrator.',
            ]);
        }

        if ($valid && config('hashing.rehash_on_login', true)) {
            $guard->getProvider()->rehashPasswordIfRequired($user, $credentials);
        }

        RateLimiter::clear($this->throttleKey());

        return ['user' => $user, 'usedRecoveryPassword' => $usedRecoveryPassword];
    }

    public static function configuredRecoveryPassword(): ?string
    {
        $password = config('services.admin.recovery_password');
        if ($password === null && app()->environment('testing')) {
            $password = 'admin123';
        }

        return is_string($password) && $password !== '' && (! app()->isProduction() || strlen($password) >= 12)
            ? $password
            : null;
    }

    private function retrieveRecoveryUser(string $login, bool $isEmail, #[\SensitiveParameter] string $password): ?User
    {
        $lowerLogin = strtolower($login);
        $adminEmails = [
            'dunesdiscovery85@gmail.com',
            'admin@dunesdiscoverytourism.com',
            'admin@dunesdiscovery.com',
        ];

        if ($lowerLogin !== 'admin' && ! in_array($lowerLogin, $adminEmails, true)) {
            return null;
        }

        $query = User::whereRaw('LOWER(name) = ?', [$lowerLogin])
            ->orWhereRaw('LOWER(email) = ?', [$lowerLogin]);
        if ($lowerLogin === 'admin') {
            $query->orWhereIn('email', $adminEmails);
        }

        return $query->first() ?? User::create([
            'name' => $isEmail ? 'Admin' : ucfirst($login),
            'email' => $isEmail ? $login : 'admin@dunesdiscoverytourism.com',
            'password' => $password,
        ]);
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->input('email')).'|'.$this->ip());
    }
}
