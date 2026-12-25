<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Governance\ConfigAuditService;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class GovernanceServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::before(function ($user, string $ability) {
            if (is_object($user) && method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
                return true;
            }

            return null;
        });

        foreach (array_keys(User::availablePermissions()) as $permission) {
            Gate::define($permission, function ($user) use ($permission): bool {
                return is_object($user) && method_exists($user, 'hasPermission') && $user->hasPermission($permission);
            });
        }

        Event::listen(Login::class, function (Login $event): void {
            $user = $event->user;
            if (! $user || ! is_object($user)) {
                return;
            }

            try {
                if (Schema::hasColumn('users', 'last_login_at')) {
                    $user->forceFill(['last_login_at' => now()])->saveQuietly();
                }

                app(ConfigAuditService::class)->log(
                    section: 'auth',
                    action: 'login',
                    settingKey: 'cms_session',
                    oldValue: null,
                    newValue: ['email' => $user->email ?? null],
                    entityType: $user::class,
                    entityId: $user->getAuthIdentifier(),
                    summary: 'CMS user signed in',
                    actor: $user instanceof User ? $user : null,
                );
            } catch (\Throwable $e) {
                Log::warning('GovernanceServiceProvider login audit telemetry failed', ['error' => $e->getMessage()]);
            }
        });

        Event::listen(Failed::class, function (Failed $event): void {
            try {
                $email = is_array($event->credentials) ? (string) ($event->credentials['email'] ?? $event->credentials['login'] ?? '') : '';
                app(ConfigAuditService::class)->log(
                    section: 'auth',
                    action: 'login_failed',
                    settingKey: 'cms_session',
                    oldValue: null,
                    newValue: ['identifier' => mb_substr($email, 0, 120)],
                    entityType: $event->user ? $event->user::class : null,
                    entityId: $event->user?->getAuthIdentifier(),
                    summary: 'Failed CMS authentication attempt',
                    actor: $event->user instanceof User ? $event->user : null,
                );
            } catch (\Throwable $e) {
                Log::warning('GovernanceServiceProvider failed-login audit telemetry failed', ['error' => $e->getMessage()]);
            }
        });

        Event::listen(Lockout::class, function (Lockout $event): void {
            try {
                app(ConfigAuditService::class)->log(
                    section: 'auth',
                    action: 'login_lockout',
                    settingKey: 'cms_session',
                    oldValue: null,
                    newValue: ['ip' => $event->request->ip(), 'identifier' => mb_substr((string) $event->request->input('email', ''), 0, 120)],
                    summary: 'CMS authentication rate-limit lockout triggered',
                    actor: null,
                );
            } catch (\Throwable $e) {
                Log::warning('GovernanceServiceProvider lockout audit telemetry failed', ['error' => $e->getMessage()]);
            }
        });
    }
}
