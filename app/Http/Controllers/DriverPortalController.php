<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Driver;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class DriverPortalController extends Controller
{
    /**
     * Mobile-friendly driver daily pickup manifest.
     */
    public function showRunSheet(Request $request, $token)
    {
        $driver = Driver::with(['defaultVehicle'])
            ->where('access_token', $token)
            ->where('status', 'active')
            ->firstOrFail();

        $todayDubai = Carbon::now('Asia/Dubai')->startOfDay();
        $minDate = $todayDubai->copy()->subDays(7);
        $maxDate = $todayDubai->copy()->addDays(14);

        $rawDate = trim((string) $request->input('date', ''));
        if ($rawDate === '') {
            $targetDate = $todayDubai->copy();
        } else {
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate)) {
                abort(400, 'Invalid date format.');
            }
            $targetDate = Carbon::createFromFormat('Y-m-d', $rawDate, 'Asia/Dubai')->startOfDay();
            if ($targetDate->lt($minDate) || $targetDate->gt($maxDate)) {
                abort(403, 'Requested run-sheet date is outside the permitted operational window (-7 to +14 days).');
            }
        }
        $selectedDate = $targetDate->format('Y-m-d');

        $bookings = Booking::with(['tour', 'tier', 'addons', 'vehicle', 'waivers'])
            ->where('driver_id', $driver->id)
            ->whereDate('tour_date', $selectedDate)
            ->whereIn('status', ['confirmed', 'completed', 'pending'])
            ->orderBy('pickup_location')
            ->get();

        // Ensure every booking on the manifest has a persistent boarding token for QR check-in
        foreach ($bookings as $booking) {
            if (empty($booking->boarding_token)) {
                $booking->boarding_token = Str::random(32);
                $booking->save();
            }
        }

        $totalGuests = $bookings->sum(fn ($b) => (int) $b->adults + (int) $b->children);
        $totalCashToCollect = $bookings->where('payment_status', '!=', 'paid')->sum('balance_due');
        $pageRobots = 'noindex, nofollow';

        return response()
            ->view('driver.run-sheet', compact('driver', 'selectedDate', 'targetDate', 'bookings', 'totalGuests', 'totalCashToCollect', 'token', 'pageRobots'))
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Check in guests via QR code scan or booking reference / boarding code.
     */
    public function checkIn(Request $request, string $token, ?int $bookingId = null)
    {
        $driver = Driver::where('access_token', $token)
            ->where('status', 'active')
            ->firstOrFail();

        $validated = $request->validate([
            'reference' => 'nullable|string|max:500',
            'boarding_code' => 'nullable|string|max:120',
            'booking_id' => 'nullable|integer|min:1',
        ]);

        $rawReference = trim((string) ($validated['reference'] ?? ''));
        $boardingCode = trim((string) ($validated['boarding_code'] ?? ''));
        $resolvedBookingId = $bookingId ?: (isset($validated['booking_id']) ? (int) $validated['booking_id'] : null);

        $parsedReference = '';
        if ($rawReference !== '') {
            if (preg_match('/\/booking\/([A-Za-z0-9\-_]+)/i', $rawReference, $refMatch)) {
                $parsedReference = strtoupper(trim($refMatch[1]));
                $queryString = (string) parse_url($rawReference, PHP_URL_QUERY);
                if ($queryString !== '' && $boardingCode === '') {
                    parse_str($queryString, $queryParams);
                    $boardingCode = trim((string) ($queryParams['boarding'] ?? $queryParams['code'] ?? $queryParams['token'] ?? ''));
                }
            } else {
                $parsedReference = strtoupper(ltrim($rawReference, '#'));
            }
        }

        if ($resolvedBookingId === null && $parsedReference === '' && $boardingCode === '') {
            $msg = 'Please scan a QR boarding pass or enter a booking reference.';
            if ($request->wantsJson() || $request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }

            return back()->with('error', $msg);
        }

        $todayDubai = Carbon::now('Asia/Dubai')->startOfDay();
        $minDate = $todayDubai->copy()->subDays(7)->toDateString();
        $maxDate = $todayDubai->copy()->addDays(14)->toDateString();

        $query = Booking::with(['tour', 'waivers'])
            ->whereIn('status', ['confirmed', 'pending', 'completed'])
            ->whereDate('tour_date', '>=', $minDate)
            ->whereDate('tour_date', '<=', $maxDate);

        if ($resolvedBookingId !== null) {
            $booking = $query->where('id', $resolvedBookingId)->first();
        } else {
            $booking = $query->where(function ($q) use ($parsedReference, $rawReference, $boardingCode) {
                if ($parsedReference !== '') {
                    $q->whereRaw('UPPER(reference) = ?', [$parsedReference]);
                }
                if ($rawReference !== '') {
                    $q->orWhere('boarding_token', $rawReference);
                }
                if ($boardingCode !== '') {
                    $q->orWhere('boarding_token', $boardingCode);
                }
            })->first();
        }

        if (! $booking) {
            $msg = 'Booking not found in the active operational schedule.';
            if ($request->wantsJson() || $request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 404);
            }

            return back()->with('error', $msg);
        }

        $isAssignedToDriver = ((int) $booking->driver_id === (int) $driver->id);
        $bookingDateYmd = $booking->tour_date ? $booking->tour_date->format('Y-m-d') : null;
        $isTodayWindow = ($bookingDateYmd === $todayDubai->toDateString())
            && in_array($booking->status, ['confirmed', 'pending'], true);

        if (! $isAssignedToDriver && ! $isTodayWindow) {
            $msg = 'This booking is not assigned to your run sheet or scheduled for today.';
            if ($request->wantsJson() || $request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 403);
            }

            return back()->with('error', $msg);
        }

        if ($boardingCode !== '') {
            $validStoredToken = ! empty($booking->boarding_token) && (
                hash_equals((string) $booking->boarding_token, $boardingCode)
                || (strlen($boardingCode) >= 8 && str_starts_with((string) $booking->boarding_token, $boardingCode))
            );
            $validHmacToken = $booking->verifySelfServiceToken($boardingCode, 'boarding');

            if (! $validStoredToken && ! $validHmacToken) {
                $msg = 'Invalid boarding code for booking #'.$booking->reference.'.';
                if ($request->wantsJson() || $request->expectsJson()) {
                    return response()->json(['success' => false, 'message' => $msg], 422);
                }

                return back()->with('error', $msg);
            }
        }

        if (empty($booking->boarding_token)) {
            $booking->boarding_token = Str::random(32);
        }
        if ($booking->checked_in_at === null) {
            $booking->checked_in_at = now();
        }
        $booking->checked_in_by_driver_id = $driver->id;

        $currentStatus = $booking->pickup_status ?: 'scheduled';
        if (in_array($currentStatus, ['scheduled', 'en_route', 'arrived'], true)) {
            $booking->pickup_status = 'picked_up';
        }
        $booking->save();

        $waiversCount = $booking->waivers()->count();
        $requiresWaiver = (bool) ($booking->tour?->requires_waiver ?? false);
        $balanceDue = $booking->payment_status === 'paid' ? 0.0 : (float) ($booking->balance_due ?? 0);

        $warnings = [];
        if ($requiresWaiver && $waiversCount === 0) {
            $warnings[] = 'Safety waiver not signed yet — please share the mobile waiver link with the guest before departure.';
        }
        if ($balanceDue > 0) {
            $warnings[] = 'Cash balance due on pickup: AED '.number_format($balanceDue, 2);
        }

        $successMessage = "Checked in #{$booking->reference} ({$booking->name}) — status: ".str_replace('_', ' ', (string) $booking->pickup_status).'.';

        if ($request->wantsJson() || $request->expectsJson()) {
            return response()->json([
                'success' => true,
                'booking_id' => $booking->id,
                'reference' => $booking->reference,
                'guest_name' => $booking->name,
                'guests' => (int) $booking->adults + (int) $booking->children,
                'pickup_status' => $booking->pickup_status,
                'checked_in_at' => $booking->checked_in_at?->toIso8601String(),
                'waivers_signed' => $waiversCount,
                'requires_waiver' => $requiresWaiver,
                'balance_due' => $balanceDue,
                'warnings' => $warnings,
                'message' => $successMessage,
            ]);
        }

        $redirect = back()->with('success', $successMessage);
        if (! empty($warnings)) {
            $redirect->with('warning', implode(' | ', $warnings));
        }

        return $redirect;
    }

    /**
     * Update pickup status from driver mobile portal.
     */
    public function updateStatus(Request $request, $token, $bookingId)
    {
        $driver = Driver::where('access_token', $token)
            ->where('status', 'active')
            ->firstOrFail();

        $todayDubai = Carbon::now('Asia/Dubai')->startOfDay();
        $minDate = $todayDubai->copy()->subDays(7)->toDateString();
        $maxDate = $todayDubai->copy()->addDays(14)->toDateString();

        $booking = Booking::where('id', $bookingId)
            ->where('driver_id', $driver->id)
            ->whereIn('status', ['confirmed', 'pending'])
            ->whereDate('tour_date', '>=', $minDate)
            ->whereDate('tour_date', '<=', $maxDate)
            ->firstOrFail();

        $request->validate([
            'status' => 'nullable|in:scheduled,en_route,arrived,picked_up,completed,no_show',
            'pickup_status' => 'nullable|in:scheduled,en_route,arrived,picked_up,completed,no_show',
            'driver_notes' => 'nullable|string|max:1000',
        ]);

        $status = $request->input('pickup_status', $request->input('status'));
        if ($status) {
            $booking->pickup_status = $status;
        }

        if ($request->has('driver_notes')) {
            $booking->driver_notes = $request->input('driver_notes');
        }

        $booking->save();

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'status' => $booking->pickup_status]);
        }

        return back()->with('success', "Pickup status updated to {$booking->pickup_status}.");
    }
}
