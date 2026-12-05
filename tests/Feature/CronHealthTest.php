<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CronHealthTest extends TestCase
{
    public function test_cron_status_returns_pending_when_no_heartbeat(): void
    {
        Cache::forget('scheduler_last_heartbeat');

        $response = $this->getJson('/api/v1/cron/status');

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'pending',
                'cron_active' => false,
                'last_heartbeat' => null,
            ]);
    }

    public function test_cron_status_returns_active_when_heartbeat_is_recent(): void
    {
        Cache::put('scheduler_last_heartbeat', now()->toIso8601String(), 86400);

        $response = $this->getJson('/api/v1/cron/status');

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'active',
                'cron_active' => true,
            ]);
    }

    public function test_cron_status_rejects_future_heartbeats(): void
    {
        Cache::put('scheduler_last_heartbeat', now()->addHour()->toIso8601String(), 86400);

        $response = $this->getJson('/api/v1/cron/status');
        $response->assertOk()->assertJson(['status' => 'stale', 'cron_active' => false]);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_web_route_redirects_to_api_cron_status(): void
    {
        $response = $this->get('/cron-status');
        $response->assertRedirect('/api/v1/cron/status');
    }

    public function test_cron_run_rejects_invalid_token(): void
    {
        config(['services.cron.secret_token' => 'configured-test-token']);
        Artisan::shouldReceive('call')->never();

        $response = $this->getJson('/api/v1/cron/run?token=invalid_token');
        $response->assertStatus(403)
            ->assertJson(['status' => 'error']);
    }

    public function test_cron_run_succeeds_with_valid_token(): void
    {
        config(['services.cron.secret_token' => 'configured-test-token']);
        Artisan::shouldReceive('call')->once()->with('schedule:run')->andReturn(0);
        Cache::forget('scheduler_last_heartbeat');

        $response = $this->getJson('/api/v1/cron/run?token=configured-test-token');
        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'cron_active' => true,
            ]);

        $this->assertNotNull(Cache::get('scheduler_last_heartbeat'));
    }

    public function test_cron_run_requires_configuration(): void
    {
        config(['services.cron.secret_token' => '']);
        Artisan::shouldReceive('call')->never();

        $this->postJson('/api/v1/cron/run', [], ['Authorization' => 'Bearer configured-test-token'])
            ->assertServiceUnavailable();
    }

    public function test_cron_run_keeps_heartbeat_unchanged_after_scheduler_failure(): void
    {
        config(['services.cron.secret_token' => 'configured-test-token']);
        Artisan::shouldReceive('call')->once()->with('schedule:run')->andReturn(1);
        $heartbeat = now()->subMinute()->toIso8601String();
        Cache::put('scheduler_last_heartbeat', $heartbeat, 86400);

        $this->postJson('/api/v1/cron/run', [], ['Authorization' => 'Bearer configured-test-token'])
            ->assertInternalServerError();

        $this->assertSame($heartbeat, Cache::get('scheduler_last_heartbeat'));
    }
}
