<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Ai\CmsCopilotService;
use App\Services\ExecutiveAnomalyAndBriefingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\View\View;

class AdminCopilotController extends Controller
{
    public function __construct(
        protected CmsCopilotService $copilot,
        protected ExecutiveAnomalyAndBriefingService $briefingService,
    ) {}

    /**
     * GET /admin/copilot (admin.copilot.index)
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $briefing = $this->briefingService->generateBriefing();

        $canBookings = $user ? $user->hasPermission('bookings.view') : false;
        $canCrm = $user ? $user->hasPermission('crm.view') : false;
        $canTech = $user ? $user->hasAnyPermission(['audit.view', 'system_health.view']) : false;

        $allowedDomains = array_filter([
            $canBookings ? 'operations' : null,
            $canBookings ? 'revenue' : null,
            $canCrm ? 'crm' : null,
            $canTech ? 'technical' : null,
        ]);

        $anomalies = array_values(array_filter(
            $briefing['anomalies'] ?? [],
            static fn (array $a): bool => in_array($a['domain'] ?? '', $allowedDomains, true)
        ));

        return view('admin.copilot.index', [
            'briefing' => $briefing,
            'anomalies' => $anomalies,
            'canBookings' => $canBookings,
            'canCrm' => $canCrm,
            'canTech' => $canTech,
        ]);
    }

    /**
     * POST /admin/api/copilot/ask (admin.copilot.ask)
     */
    public function ask(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'max:500'],
        ]);

        $res = $this->copilot->ask($validated['question'], $request->user());

        if (! $res['authorized']) {
            return response()->json($res, 403);
        }

        return response()->json($res, 200);
    }

    /**
     * POST /admin/copilot/send-briefing (admin.copilot.send-briefing)
     */
    public function sendBriefing(): RedirectResponse
    {
        Artisan::call('ops:morning-briefing');
        $summary = trim(Artisan::output());

        return back()->with(
            'success',
            'Morning Executive Briefing compiled and dispatched.'.($summary !== '' ? ' '.$summary : '')
        );
    }
}
