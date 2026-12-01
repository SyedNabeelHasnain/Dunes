<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

class CronWebhookController extends Controller
{
    public function status(): JsonResponse
    {
        $lastHeartbeat = Cache::get('scheduler_last_heartbeat');
        $isRecent = $lastHeartbeat && Carbon::parse($lastHeartbeat)->diffInMinutes(now()) <= 3;

        return response()->json([
            'status' => $isRecent ? 'active' : ($lastHeartbeat ? 'stale' : 'pending'),
            'cron_active' => (bool) $isRecent,
            'last_heartbeat' => $lastHeartbeat,
            'server_time' => now()->toIso8601String(),
            'minutes_ago' => $lastHeartbeat ? (int) floor(Carbon::parse($lastHeartbeat)->diffInMinutes(now())) : null,
            'message' => $isRecent
                ? 'Scheduler crontab is active and executing successfully.'
                : ($lastHeartbeat ? 'Scheduler crontab was seen earlier but heartbeat is stale.' : 'No scheduler heartbeat recorded yet. Ensure cron is running with proper directory and PHP path.'),
        ]);
    }

    public function run(Request $request): JsonResponse
    {
        $token = $request->bearerToken() ?: $request->post('token', $request->query('token'));
        $validToken = (string) config('services.cron.secret_token', '');
        if ($validToken === '' && app()->environment('testing')) {
            $validToken = 'dunes_cron_2026';
        }

        if (app()->isProduction() && ($validToken === '' || $validToken === 'dunes_cron_2026')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cron secret token must be configured in production.',
            ], 503, ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow']);
        }

        if (empty($token) || empty($validToken) || ! hash_equals($validToken, (string) $token)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized cron token.',
            ], 403, ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow']);
        }

        Artisan::call('schedule:run');
        Cache::put('scheduler_last_heartbeat', now()->toIso8601String(), 86400);

        return response()->json([
            'status' => 'success',
            'cron_active' => true,
            'server_time' => now()->toIso8601String(),
            'heartbeat' => now()->toIso8601String(),
            'message' => 'Scheduler executed successfully.',
        ], 200, ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow']);
    }
}
