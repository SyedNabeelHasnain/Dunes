<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingAddon;
use App\Services\QrCodeService;
use App\Services\SettingsService;
use App\Services\TaxInvoiceService;
use App\Services\TourAvailabilityAndYieldService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

class ManageBookingController extends Controller
{
    /**
     * Public self-service booking lookup form.
     */
    public function showLookup(Request $request)
    {
        $settings = app(SettingsService::class)->publicAll();
        $prefillReference = strtoupper(ltrim(trim((string) $request->query('ref', '')), '#'));
        $pageRobots = 'noindex, nofollow';

        return response()
            ->view('booking.manage-lookup', compact('settings', 'prefillReference', 'pageRobots'))
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Verify guest reference + email or trailing phone digits and redirect to signed self-service portal.
     */
    public function verifyLookup(Request $request)
    {
        $validated = $request->validate([
            'reference' => 'required|string|max:40',
            'verifier' => 'required|string|max:190',
        ]);

        $reference = strtoupper(ltrim(trim((string) $validated['reference']), '#'));
        $verifier = trim((string) $validated['verifier']);
        $genericError = 'Booking not found or verification details did not match.';

        if ($reference === '' || $verifier === '') {
            return back()
                ->withInput(['reference' => $request->input('reference')])
                ->withErrors(['lookup' => $genericError]);
        }

        $booking = Booking::whereRaw('UPPER(reference) = ?', [$reference])
            ->where('status', '!=', 'draft')
            ->first();

        if (! $booking || ! $this->matchesGuestVerifier($booking, $verifier)) {
            return back()
                ->withInput(['reference' => $request->input('reference')])
                ->withErrors(['lookup' => $genericError]);
        }

        $token = $booking->generateSelfServiceToken('manage');

        return redirect()->route('booking.manage.show', [
            'reference' => $booking->reference,
            'token' => $token,
        ]);
    }

    /**
     * Render the guest self-service Manage My Booking portal.
     */
    public function show(Request $request, string $reference, string $token)
    {
        $booking = $this->resolveAuthorizedBooking($reference, $token, [
            'tour',
            'tier',
            'addons',
            'driver.defaultVehicle',
            'vehicle',
            'waivers',
            'taxInvoice',
        ]);

        $settings = app(SettingsService::class)->publicAll();
        $totalGuests = max(1, (int) $booking->adults + (int) $booking->children);
        $waiverCount = $booking->waivers->count();
        $waiverToken = $booking->generateSelfServiceToken('waiver');
        $isPickupLocked = $this->isPickupEditLocked($booking);
        $cutoffDubai = $this->getModificationCutoffDubai($booking);
        $canModifyByPolicy = $this->canModifyBy24hPolicy($booking);
        $minRescheduleDate = Carbon::now('Asia/Dubai')->addDay()->format('Y-m-d');
        $dispatchSteps = $this->buildDispatchSteps($booking);
        $guestNotes = $this->extractGuestVisibleNotes($booking->special_requests);

        $attachedAddonIds = $booking->addons
            ->pluck('addon_id')
            ->filter()
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $availableAddons = collect();
        if ($booking->tour_id && ! in_array($booking->status, ['cancelled', 'completed'], true) && $booking->pickup_status !== 'completed') {
            $availableAddons = DB::table('addons')
                ->join('tour_addons', 'addons.id', '=', 'tour_addons.addon_id')
                ->where('tour_addons.tour_id', $booking->tour_id)
                ->where('addons.status', 'active')
                ->when(! empty($attachedAddonIds), static fn ($q) => $q->whereNotIn('addons.id', $attachedAddonIds))
                ->orderBy('addons.priority', 'asc')
                ->select(
                    'addons.id',
                    'addons.name',
                    'addons.description',
                    'addons.icon',
                    'addons.price_type',
                    'tour_addons.price',
                    'addons.default_price'
                )
                ->get()
                ->map(static function ($row) use ($totalGuests) {
                    $priceType = strtolower(trim((string) ($row->price_type ?? 'per_person')));
                    $qty = in_array($priceType, ['per_group', 'flat', 'per_vehicle'], true) ? 1 : $totalGuests;
                    $unitPrice = (float) ($row->price ?? $row->default_price ?? 0);
                    $row->resolved_unit_price = $unitPrice;
                    $row->resolved_quantity = $qty;
                    $row->resolved_line_total = round($unitPrice * $qty, 2);

                    return $row;
                });
        }

        $boardingCode = $booking->boarding_token ?: $booking->generateSelfServiceToken('boarding');
        $boardingQrUrl = null;
        try {
            $voucherBase = Route::has('booking.voucher')
                ? route('booking.voucher', ['reference' => $booking->reference])
                : url('/booking/'.rawurlencode($booking->reference).'/voucher');
            $boardingQrUrl = app(QrCodeService::class)->generateDataUri($voucherBase.'?boarding='.$boardingCode, 140, 1);
        } catch (\Throwable $e) {
            Log::warning('ManageBookingController QR generation failed for #'.$booking->reference.': '.$e->getMessage());
        }

        $pageRobots = 'noindex, nofollow';

        return response()
            ->view('booking.manage-portal', compact(
                'booking',
                'token',
                'settings',
                'totalGuests',
                'waiverCount',
                'waiverToken',
                'isPickupLocked',
                'cutoffDubai',
                'canModifyByPolicy',
                'minRescheduleDate',
                'dispatchSteps',
                'guestNotes',
                'availableAddons',
                'boardingQrUrl',
                'pageRobots'
            ))
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Update hotel pickup location / room number and special dietary notes.
     */
    public function updatePickup(Request $request, string $reference, string $token)
    {
        $booking = $this->resolveAuthorizedBooking($reference, $token);

        if ($this->isPickupEditLocked($booking)) {
            return back()->with('error', 'Pickup details are locked because your safari driver is already dispatched or the booking is completed/cancelled. Please contact our 24/7 WhatsApp concierge for urgent adjustments.');
        }

        $validated = $request->validate([
            'pickup_location' => 'required|string|max:220',
            'room_number' => 'nullable|string|max:50',
            'dietary_notes' => 'nullable|string|max:500',
        ]);

        $pickupLocation = trim((string) $validated['pickup_location']);
        $roomNumber = trim((string) ($validated['room_number'] ?? ''));

        // Clean any prior trailing "(Room: ...)" before applying updated room number
        $pickupLocation = trim((string) preg_replace('/\s*\(Room:[^)]*\)\s*$/i', '', $pickupLocation));
        if ($roomNumber !== '') {
            $pickupLocation = trim($pickupLocation.' (Room: '.$roomNumber.')');
        }

        $dietaryNotes = trim((string) ($validated['dietary_notes'] ?? ''));

        $booking->pickup_location = mb_substr($pickupLocation, 0, 255);
        $booking->special_requests = $this->mergeGuestNotes($booking->special_requests, $dietaryNotes);
        $booking->save();

        return back()->with('success', 'Your hotel pickup details and special notes have been saved.');
    }

    /**
     * Append last-minute tour upgrades / add-ons to an active booking.
     */
    public function addAddons(Request $request, string $reference, string $token)
    {
        $booking = $this->resolveAuthorizedBooking($reference, $token, ['tour']);

        if (in_array($booking->status, ['cancelled', 'completed'], true) || $booking->pickup_status === 'completed') {
            return back()->with('error', 'Add-ons cannot be added to a cancelled or completed booking.');
        }

        $validated = $request->validate([
            'addon_ids' => 'required|array|min:1',
            'addon_ids.*' => 'integer|min:1',
        ]);

        $requestedIds = array_values(array_unique(array_map('intval', $validated['addon_ids'])));

        $result = DB::transaction(function () use ($booking, $requestedIds): array {
            $locked = Booking::where('id', $booking->id)->lockForUpdate()->firstOrFail();

            if (! $locked->tour_id) {
                return ['added_count' => 0, 'added_total' => 0.0];
            }

            $existingIds = BookingAddon::where('booking_id', $locked->id)
                ->pluck('addon_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $eligibleIds = array_values(array_diff($requestedIds, $existingIds));
            if (empty($eligibleIds)) {
                return ['added_count' => 0, 'added_total' => 0.0];
            }

            $addonsData = DB::table('addons')
                ->join('tour_addons', 'addons.id', '=', 'tour_addons.addon_id')
                ->where('tour_addons.tour_id', $locked->tour_id)
                ->where('addons.status', 'active')
                ->whereIn('addons.id', $eligibleIds)
                ->select('addons.id', 'addons.name', 'addons.price_type', 'tour_addons.price', 'addons.default_price')
                ->get();

            if ($addonsData->isEmpty()) {
                return ['added_count' => 0, 'added_total' => 0.0];
            }

            $payingGuests = max(1, (int) $locked->adults + (int) $locked->children);
            $addedCount = 0;
            $addedTotal = 0.0;

            foreach ($addonsData as $addon) {
                $priceType = strtolower(trim((string) ($addon->price_type ?? 'per_person')));
                $qty = in_array($priceType, ['per_group', 'flat', 'per_vehicle'], true) ? 1 : $payingGuests;
                $unitPrice = (float) ($addon->price ?? $addon->default_price ?? 0);

                BookingAddon::create([
                    'booking_id' => $locked->id,
                    'addon_id' => (int) $addon->id,
                    'addon_name' => (string) $addon->name,
                    'quantity' => $qty,
                    'price' => $unitPrice,
                ]);

                $addedTotal += round($unitPrice * $qty, 2);
                $addedCount++;
            }

            if ($addedCount > 0) {
                $previousTotal = (float) ($locked->total ?? 0);
                $previousPaid = (float) ($locked->payment_amount ?? 0);

                if ($locked->payment_status === 'paid' && $previousPaid <= 0 && $previousTotal > 0) {
                    $locked->payment_amount = $previousTotal;
                }

                $locked->addons_total = round((float) ($locked->addons_total ?? 0) + $addedTotal, 2);
                $locked->total = round($previousTotal + $addedTotal, 2);
                $locked->balance_due = round((float) ($locked->balance_due ?? 0) + $addedTotal, 2);

                if ($locked->payment_status === 'paid' && $addedTotal > 0) {
                    $locked->payment_status = 'partial';
                }

                $locked->save();
            }

            return ['added_count' => $addedCount, 'added_total' => round($addedTotal, 2)];
        });

        if ($result['added_count'] === 0) {
            return back()->with('error', 'The selected add-ons are already included in your booking or are currently unavailable.');
        }

        return back()->with(
            'success',
            "Added {$result['added_count']} experience upgrade(s) (+AED ".number_format($result['added_total'], 2).'). Your booking balance has been updated.'
        );
    }

    /**
     * 24-hour policy-enforced self-service date reschedule.
     */
    public function reschedule(Request $request, string $reference, string $token)
    {
        $booking = $this->resolveAuthorizedBooking($reference, $token, ['tour']);

        if (! $this->canModifyBy24hPolicy($booking)) {
            return back()->with(
                'error',
                'Online rescheduling is only available at least 24 hours prior to departure (Dubai time). Please message our 24/7 WhatsApp concierge and we will gladly assist you.'
            );
        }

        $validated = $request->validate([
            'new_date' => 'required|date_format:Y-m-d',
        ]);

        $newDate = $validated['new_date'];
        $tomorrowDubai = Carbon::now('Asia/Dubai')->addDay()->format('Y-m-d');

        if ($newDate < $tomorrowDubai) {
            return back()->withErrors([
                'new_date' => 'Please select a new tour date starting from tomorrow ('.$tomorrowDubai.').',
            ]);
        }

        $currentDate = $booking->tour_date ? $booking->tour_date->format('Y-m-d') : null;
        if ($currentDate === $newDate) {
            return back()->withErrors([
                'new_date' => 'Your booking is already scheduled for this date.',
            ]);
        }

        $requestedGuests = max(1, (int) $booking->adults + (int) $booking->children);
        if ($booking->tour && class_exists(TourAvailabilityAndYieldService::class)) {
            $availability = app(TourAvailabilityAndYieldService::class)->checkAvailability(
                $booking->tour,
                $newDate,
                $requestedGuests,
                (int) $booking->id
            );

            if (empty($availability['available'])) {
                return back()->withErrors([
                    'new_date' => $availability['message']
                        ?: 'The selected date does not have enough seats available. Please choose another date or contact our 24/7 WhatsApp concierge.',
                ]);
            }
        }

        DB::transaction(function () use ($booking, $currentDate, $newDate): void {
            $locked = Booking::where('id', $booking->id)->lockForUpdate()->firstOrFail();

            $locked->tour_date = $newDate;
            $locked->driver_id = null;
            $locked->vehicle_id = null;
            $locked->driver_assigned_at = null;
            $locked->pickup_status = 'scheduled';
            $locked->pickup_reminder_sent_at = null;

            $cleanedNotes = trim((string) preg_replace('/\[DISPATCH:.*?\]/s', '', (string) ($locked->special_requests ?? '')));
            $rescheduleTag = '[RESCHEDULED: '.($currentDate ?: 'open').' -> '.$newDate.' at '.now('Asia/Dubai')->toIso8601String().']';
            $locked->special_requests = trim($cleanedNotes."\n".$rescheduleTag);
            $locked->save();
        });

        $formattedNewDate = Carbon::createFromFormat('Y-m-d', $newDate, 'Asia/Dubai')->format('l, F j, Y');

        return back()->with('success', "Your reservation has been rescheduled to {$formattedNewDate}. A Safari Captain will be reassigned prior to your new pickup date.");
    }

    /**
     * 24-hour policy-enforced self-service booking cancellation.
     */
    public function cancel(Request $request, string $reference, string $token)
    {
        $booking = $this->resolveAuthorizedBooking($reference, $token);

        if ($booking->status === 'cancelled') {
            return back()->with('error', 'This booking has already been cancelled.');
        }

        if (! $this->canModifyBy24hPolicy($booking)) {
            return back()->with(
                'error',
                'Online cancellation is closed within 24 hours of departure (Dubai time). Please contact our 24/7 WhatsApp concierge for urgent assistance.'
            );
        }

        $validated = $request->validate([
            'cancellation_reason' => 'nullable|string|max:300',
        ]);

        $reason = trim((string) ($validated['cancellation_reason'] ?? ''));

        DB::transaction(function () use ($booking, $reason): void {
            $locked = Booking::where('id', $booking->id)->lockForUpdate()->firstOrFail();
            $locked->status = 'cancelled';

            $tag = '[CANCELLED_BY_GUEST: '.now('Asia/Dubai')->toIso8601String().($reason !== '' ? ' | Reason: '.$reason : '').']';
            $existing = trim((string) ($locked->special_requests ?? ''));
            $locked->special_requests = trim($existing !== '' ? $existing."\n".$tag : $tag);
            $locked->save();
        });

        return back()->with('success', 'Your booking has been cancelled under our 24-hour free cancellation policy. If you paid online, our team will process your refund shortly.');
    }

    /**
     * Stream official A4 UAE 5% VAT Tax Invoice PDF.
     */
    public function downloadInvoice(Request $request, string $reference, string $token)
    {
        $booking = $this->resolveAuthorizedBooking($reference, $token, ['tour', 'tier', 'addons', 'taxInvoice']);

        if (! class_exists(TaxInvoiceService::class)) {
            abort(503, 'Tax invoice service is temporarily unavailable.');
        }

        return app(TaxInvoiceService::class)->renderPdfResponse($booking);
    }

    /**
     * Resolve booking by reference and verify stateless HMAC self-service token.
     */
    protected function resolveAuthorizedBooking(string $reference, string $token, array $relations = []): Booking
    {
        $cleanRef = strtoupper(ltrim(trim($reference), '#'));

        $booking = Booking::with($relations)
            ->whereRaw('UPPER(reference) = ?', [$cleanRef])
            ->where('status', '!=', 'draft')
            ->first();

        if (! $booking) {
            abort(404, 'Booking not found.');
        }

        if (! $booking->verifySelfServiceToken($token, 'manage')) {
            abort(403, 'Invalid or expired booking management link.');
        }

        return $booking;
    }

    /**
     * Verify guest email (case-insensitive) or trailing >= 6 phone digits.
     */
    protected function matchesGuestVerifier(Booking $booking, string $verifier): bool
    {
        $bookingEmail = strtolower(trim((string) $booking->email));
        $inputEmail = strtolower(trim($verifier));

        if ($bookingEmail !== '' && $inputEmail !== '' && str_contains($inputEmail, '@')) {
            return hash_equals($bookingEmail, $inputEmail);
        }

        $inputDigits = preg_replace('/\D+/', '', $verifier) ?? '';
        $bookingDigits = preg_replace('/\D+/', '', (string) $booking->phone) ?? '';

        if (strlen($inputDigits) < 6 || strlen($bookingDigits) < 6) {
            return false;
        }

        if (str_ends_with($bookingDigits, $inputDigits)) {
            return true;
        }

        $trimmedBookingDigits = ltrim($bookingDigits, '0');
        if (strlen($trimmedBookingDigits) >= 6 && str_ends_with($inputDigits, $trimmedBookingDigits)) {
            return true;
        }

        return false;
    }

    protected function isPickupEditLocked(Booking $booking): bool
    {
        return in_array($booking->status, ['cancelled', 'completed'], true)
            || in_array($booking->pickup_status, ['en_route', 'arrived', 'picked_up', 'completed'], true);
    }

    protected function getModificationCutoffDubai(Booking $booking): ?Carbon
    {
        if (! $booking->tour_date) {
            return null;
        }

        return Carbon::parse($booking->tour_date->format('Y-m-d').' 09:00:00', 'Asia/Dubai')->subHours(24);
    }

    protected function canModifyBy24hPolicy(Booking $booking): bool
    {
        if ($this->isPickupEditLocked($booking)) {
            return false;
        }

        $cutoff = $this->getModificationCutoffDubai($booking);

        return $cutoff !== null && $cutoff->gt(Carbon::now('Asia/Dubai'));
    }

    protected function extractGuestVisibleNotes(?string $rawNotes): string
    {
        if (! $rawNotes) {
            return '';
        }

        $cleaned = preg_replace('/\[(?:DISPATCH|REVIEW_REQUESTED|RESCHEDULED|CANCELLED_BY_GUEST):.*?\]/s', '', $rawNotes);

        return trim((string) $cleaned);
    }

    protected function mergeGuestNotes(?string $existingRawNotes, string $newGuestNotes): ?string
    {
        $systemTags = [];
        if ($existingRawNotes && preg_match_all('/\[(?:DISPATCH|REVIEW_REQUESTED|RESCHEDULED|CANCELLED_BY_GUEST):.*?\]/s', $existingRawNotes, $matches)) {
            $systemTags = array_map('trim', $matches[0]);
        }

        $parts = [];
        if ($newGuestNotes !== '') {
            $parts[] = $newGuestNotes;
        }
        foreach ($systemTags as $tag) {
            $parts[] = $tag;
        }

        return ! empty($parts) ? implode("\n", $parts) : null;
    }

    /**
     * Build the 5-stage live pickup & dispatch progress stepper.
     *
     * @return array<int, array{key: string, label: string, detail: string, state: 'completed'|'active'|'upcoming'}>
     */
    protected function buildDispatchSteps(Booking $booking): array
    {
        $driverName = $booking->driver?->name ?: $booking->assigned_driver_name;
        $vehicleObj = $booking->vehicle ?: $booking->driver?->defaultVehicle;
        $plate = $vehicleObj?->short_plate ?: $booking->assigned_vehicle_plate;
        $status = $booking->pickup_status ?: 'scheduled';

        $stage = 1; // 1: Booking Received
        if ($driverName || $booking->driver_id) {
            $stage = 2; // Driver Assigned
        }
        if (in_array($status, ['en_route', 'arrived'], true)) {
            $stage = 3; // Driver En Route / Arrived
        }
        if ($status === 'picked_up' || $booking->checked_in_at !== null) {
            $stage = 4; // Guests Onboard
        }
        if ($status === 'completed' || $booking->status === 'completed') {
            $stage = 5; // Experience Completed
        }

        $driverDetail = $driverName
            ? trim('Captain '.$driverName.($plate ? ' • 4x4 '.$plate : ''))
            : 'Assigning your DTCM-licensed Safari Captain';

        $enRouteDetail = match ($status) {
            'arrived' => 'Your captain has arrived at your pickup point',
            'en_route' => 'Your 4x4 captain is en route to your hotel',
            'picked_up', 'completed' => 'Pickup completed on schedule',
            default => 'Captain calls 30–45 min before pickup',
        };

        $onboardDetail = $booking->checked_in_at
            ? 'Boarded at '.$booking->checked_in_at->timezone('Asia/Dubai')->format('g:i A').' GST'
            : ($stage >= 4 ? 'Guests onboard & heading to the dunes' : 'QR boarding check-in upon pickup');

        $completedDetail = $stage >= 5
            ? 'Thank you for adventuring with Dunes Discovery'
            : 'Drop-off back at your Dubai hotel';

        $definitions = [
            1 => ['key' => 'received', 'label' => 'Booking Received', 'detail' => 'Confirmed #'.$booking->reference],
            2 => ['key' => 'assigned', 'label' => 'Driver Assigned', 'detail' => $driverDetail],
            3 => ['key' => 'en_route', 'label' => 'Driver En Route / Arrived', 'detail' => $enRouteDetail],
            4 => ['key' => 'onboard', 'label' => 'Guests Onboard', 'detail' => $onboardDetail],
            5 => ['key' => 'completed', 'label' => 'Experience Completed', 'detail' => $completedDetail],
        ];

        $steps = [];
        foreach ($definitions as $idx => $def) {
            if ($booking->status === 'cancelled') {
                $state = $idx === 1 ? 'completed' : 'upcoming';
            } elseif ($idx < $stage || ($idx === 5 && $stage === 5)) {
                $state = 'completed';
            } elseif ($idx === $stage) {
                $state = 'active';
            } else {
                $state = 'upcoming';
            }

            $steps[] = [
                'key' => $def['key'],
                'label' => $def['label'],
                'detail' => $def['detail'],
                'state' => $state,
            ];
        }

        return $steps;
    }
}
