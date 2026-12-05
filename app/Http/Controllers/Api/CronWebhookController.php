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
        $minutesAgo = $lastHeartbeat ? Carbon::parse($lastHeartbeat)->diffInMinutes(now()) : null;
        $isRecent = $minutesAgo !== null && $minutesAgo >= 0 && $minutesAgo <= 3;

        return response()->json([
            'status' => $isRecent ? 'active' : ($lastHeartbeat ? 'stale' : 'pending'),
            'cron_active' => (bool) $isRecent,
            'last_heartbeat' => $lastHeartbeat,
            'server_time' => now()->toIso8601String(),
            'minutes_ago' => $minutesAgo === null ? null : (int) floor($minutesAgo),
            'message' => $isRecent
                ? 'Scheduler reported a recent heartbeat.'
                : ($lastHeartbeat ? 'Scheduler crontab was seen earlier but heartbeat is stale.' : 'No scheduler heartbeat recorded yet. Ensure cron is running with proper directory and PHP path.'),
        ], 200, ['Cache-Control' => 'no-store, private']);
    }

    public function run(Request $request): JsonResponse
    {
        $token = $request->bearerToken() ?: $request->post('token', $request->query('token'));
        $validToken = (string) config('services.cron.secret_token', '');
        if ($validToken === '' || $validToken === 'dunes_cron_2026') {
            return response()->json([
                'status' => 'error',
                'message' => 'Cron secret token must be configured.',
            ], 503, ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow']);
        }

        if (! is_string($token) || $token === '' || ! hash_equals($validToken, $token)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized cron token.',
            ], 403, ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow']);
        }

        if (Artisan::call('schedule:run') !== 0) {
            return response()->json([
                'status' => 'error',
                'message' => 'Scheduler returned an error.',
            ], 500, ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow']);
        }

        $heartbeat = now()->toIso8601String();
        Cache::put('scheduler_last_heartbeat', $heartbeat, 86400);

        return response()->json([
            'status' => 'success',
            'cron_active' => true,
            'server_time' => $heartbeat,
            'heartbeat' => $heartbeat,
            'message' => 'Scheduler executed successfully.',
        ], 200, ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow']);
    }
}
