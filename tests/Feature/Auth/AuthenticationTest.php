<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Security\TotpService;
use Database\Seeders\UserSeeder;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_enrolled_user_is_authenticated_only_after_completing_the_second_factor(): void
    {
        $secret = app(TotpService::class)->generateSecret();
        $user = $this->enrolledUser($secret);
        $intended = route('admin.profile');

        $this->withSession(['url.intended' => $intended])
            ->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => '1'])
            ->assertRedirect(route('login.two-factor'))
            ->assertCookieMissing(Auth::guard('web')->getRecallerName());
        $this->assertGuest();
        $this->assertNull($user->fresh()->last_login_at);

        $this->get(route('login.two-factor'))->assertOk()->assertSee('Verify your sign-in')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-LiteSpeed-Cache-Control', 'no-cache');
        $this->from(route('login.two-factor'))->post(route('login.two-factor.verify'), ['code' => 'invalid'])
            ->assertRedirect(route('login.two-factor'))
            ->assertSessionHasErrors('code')
            ->assertSessionMissing('_old_input.code');
        $this->assertGuest();

        $code = app(TotpService::class)->generateCode($secret, now()->timestamp);
        $this->post(route('login.two-factor.verify'), ['code' => $code])
            ->assertRedirect($intended)
            ->assertCookie(Auth::guard('web')->getRecallerName());
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_authenticator_and_recovery_codes_are_accepted_only_once(): void
    {
        $this->freezeTime();
        $totp = app(TotpService::class);
        $secret = $totp->generateSecret();
        $recovery = $totp->generateRecoveryCodes(1);
        $user = $this->enrolledUser($secret, $recovery['hashed']);
        $login = ['email' => $user->email, 'password' => 'password'];
        $verifyUrl = route('login.two-factor.verify');
        $code = $totp->generateCode($secret, now()->timestamp);

        $this->post('/login', $login)->assertRedirect(route('login.two-factor'));
        $this->post($verifyUrl, ['code' => $code])->assertRedirect(route('dashboard', absolute: false));
        $this->post('/logout');

        $this->post('/login', $login)->assertRedirect(route('login.two-factor'));
        $this->from(route('login.two-factor'))->post($verifyUrl, ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post($verifyUrl, ['code' => $recovery['plain'][0]])->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->post('/logout');

        $this->post('/login', $login)->assertRedirect(route('login.two-factor'));
        $this->from(route('login.two-factor'))->post($verifyUrl, ['code' => $recovery['plain'][0]])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_password_change_and_expiry_require_restarting_an_enrolled_sign_in(): void
    {
        $this->freezeTime();
        $totp = app(TotpService::class);
        $secret = $totp->generateSecret();
        $user = $this->enrolledUser($secret);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('login.two-factor'));
        $user->update(['password' => 'new-staff-password']);

        $this->from(route('login.two-factor'))->post(route('login.two-factor.verify'), [
            'code' => $totp->generateCode($secret, now()->timestamp),
        ])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post('/login', ['email' => $user->email, 'password' => 'new-staff-password'])
            ->assertRedirect(route('login.two-factor'));
        $this->travel(5)->minutes();
        $this->get(route('login.two-factor'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_emergency_password_recovery_preserves_enrolled_mfa(): void
    {
        config(['services.admin.recovery_password' => 'isolated-admin-recovery-password']);
        $totp = app(TotpService::class);
        $secret = $totp->generateSecret();
        $user = User::where('email', 'admin@dunesdiscoverytourism.com')->firstOrFail();
        $user->forceFill([
            'password' => 'existing-admin-password',
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->post('/login', ['email' => $user->email, 'password' => config('services.admin.recovery_password')])
            ->assertRedirect(route('login.two-factor'));
        $this->assertGuest();
        $this->assertTrue(Hash::check('existing-admin-password', $user->fresh()->password));

        $this->post(route('login.two-factor.verify'), ['code' => $totp->generateCode($secret, now()->timestamp)])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check(config('services.admin.recovery_password'), $user->fresh()->password));
    }

    private function enrolledUser(string $secret, array $recoveryHashes = []): User
    {
        return User::factory()->create([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_recovery_codes' => Crypt::encryptString(json_encode($recoveryHashes, JSON_THROW_ON_ERROR)),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    public function test_admin_can_authenticate_via_username_and_self_heal_corrupted_hash(): void
    {
        config(['services.admin.recovery_password' => 'admin123']);
        $admin = User::firstOrCreate(
            ['name' => 'admin'],
            ['email' => 'dunesdiscovery85@gmail.com', 'password' => 'initial']
        );
        $admin->password = 'corrupted_or_legacy_hash_xyz';
        $admin->save();

        $response = $this->post('/login', [
            'email' => 'admin',
            'password' => 'admin123',
        ]);

        $this->assertAuthenticatedAs($admin);
        $response->assertRedirect(route('dashboard', absolute: false));

        // Verify password hash in DB was healed
        $this->assertTrue(Hash::check('admin123', $admin->fresh()->password));
    }

    public function test_admin_can_self_heal_and_auto_create_when_table_empty(): void
    {
        config(['services.admin.recovery_password' => 'admin123']);
        User::query()->delete();
        $this->assertEquals(0, User::count());

        $response = $this->post('/login', [
            'email' => 'admin@dunesdiscoverytourism.com',
            'password' => 'admin123',
        ]);

        $this->assertAuthenticated();
        $this->assertEquals(1, User::count());
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_user_seeder_seeds_valid_hash_and_resilient_accounts(): void
    {
        $this->seed(UserSeeder::class);

        $admin = User::where('name', 'Admin')->orWhere('email', 'dunesdiscovery85@gmail.com')->first();
        $this->assertNotNull($admin);
        $this->assertTrue(Hash::check('admin123', $admin->password));
    }

    public function test_token_mismatch_exception_redirects_to_login_with_status_message(): void
    {
        $request = Request::create('/admin', 'POST');
        $request->setLaravelSession($this->app['session']->driver());
        $exception = new TokenMismatchException('CSRF token mismatch.');

        $response = $this->app->make(ExceptionHandler::class)->render($request, $exception);

        $this->assertEquals(302, $response->getStatusCode());
        $this->assertEquals(route('login'), $response->headers->get('Location'));
    }

    public function test_too_many_requests_exception_redirects_to_login_gracefully(): void
    {
        $request = Request::create('/login', 'POST');
        $request->setLaravelSession($this->app['session']->driver());
        $exception = new HttpException(429, 'Too Many Requests');

        $response = $this->app->make(ExceptionHandler::class)->render($request, $exception);

        $this->assertEquals(302, $response->getStatusCode());
        $this->assertEquals(route('login'), $response->headers->get('Location'));
    }
}
