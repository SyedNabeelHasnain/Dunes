<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingWaiver;
use App\Services\QrCodeService;
use App\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class BookingWaiverController extends Controller
{
    /**
     * Display digital liability & off-road safety e-Waiver form and signed participants.
     */
    public function show(Request $request, string $reference, string $token)
    {
        $booking = $this->resolveAuthorizedBooking($reference, $token, ['tour', 'tier', 'waivers']);
        $settings = app(SettingsService::class)->publicAll();
        $totalGuests = max(1, (int) $booking->adults + (int) $booking->children);
        $signedCount = $booking->waivers->count();
        $manageToken = $booking->generateSelfServiceToken('manage');

        $boardingCode = $booking->boarding_token ?: $booking->generateSelfServiceToken('boarding');
        $boardingQrUrl = null;
        try {
            $voucherBase = Route::has('booking.voucher')
                ? route('booking.voucher', ['reference' => $booking->reference])
                : url('/booking/'.rawurlencode($booking->reference).'/voucher');
            $boardingQrUrl = app(QrCodeService::class)->generateDataUri($voucherBase.'?boarding='.$boardingCode, 160, 1);
        } catch (\Throwable $e) {
            Log::warning('BookingWaiverController QR generation failed for #'.$booking->reference.': '.$e->getMessage());
        }

        $pageRobots = 'noindex, nofollow';

        return response()
            ->view('booking.waiver', compact(
                'booking',
                'token',
                'manageToken',
                'settings',
                'totalGuests',
                'signedCount',
                'boardingCode',
                'boardingQrUrl',
                'pageRobots'
            ))
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Validate and store a signed tamper-evident digital safety waiver.
     */
    public function store(Request $request, string $reference, string $token)
    {
        $booking = $this->resolveAuthorizedBooking($reference, $token, ['tour']);

        $validated = $request->validate([
            'participant_name' => 'required|string|max:190',
            'is_minor' => 'nullable|boolean',
            'guardian_name' => 'nullable|required_if:is_minor,1,true|string|max:190',
            'emergency_phone' => 'required|string|max:50',
            'medical_fitness_confirmed' => 'accepted',
            'liability_accepted' => 'accepted',
            'signature_name' => 'required|string|max:190',
            'signature_svg' => 'nullable|string|max:65000',
        ], [
            'guardian_name.required_if' => 'Parent or legal guardian full name is required when signing for a minor participant.',
            'medical_fitness_confirmed.accepted' => 'Please confirm medical and physical fitness acknowledgement.',
            'liability_accepted.accepted' => 'Please accept the off-road desert safari safety and liability waiver.',
        ]);

        $participantName = trim((string) $validated['participant_name']);
        $signatureName = trim((string) $validated['signature_name']);
        $isMinor = filter_var($request->input('is_minor', false), FILTER_VALIDATE_BOOLEAN);
        $guardianName = $isMinor ? trim((string) ($validated['guardian_name'] ?? '')) : null;
        $emergencyPhone = trim((string) $validated['emergency_phone']);
        $safeSvg = $this->sanitizeSignatureSvg($validated['signature_svg'] ?? null);
        $signedAt = now();

        $waiverHash = hash('sha256', implode('|', [
            $booking->reference,
            $participantName,
            $signatureName,
            $signedAt->toIso8601String(),
            (string) $request->ip(),
        ]));

        $waiver = BookingWaiver::create([
            'booking_id' => $booking->id,
            'participant_name' => $participantName,
            'is_minor' => $isMinor,
            'guardian_name' => $guardianName !== '' ? $guardianName : null,
            'emergency_phone' => $emergencyPhone,
            'medical_fitness_confirmed' => true,
            'liability_accepted' => true,
            'signature_name' => $signatureName,
            'signature_svg' => $safeSvg,
            'waiver_hash' => $waiverHash,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            'signed_at' => $signedAt,
        ]);

        if (empty($booking->boarding_token)) {
            $booking->boarding_token = Str::random(32);
            $booking->save();
        }

        return redirect()
            ->route('booking.waiver.show', ['reference' => $booking->reference, 'token' => $token])
            ->with('success', "Digital Safety Waiver signed for {$participantName}. Your QR Boarding Pass is ready below!")
            ->with('just_signed_waiver_id', $waiver->id);
    }

    /**
     * Resolve non-draft booking and verify HMAC waiver token.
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

        if (! $booking->verifySelfServiceToken($token, 'waiver')) {
            abort(403, 'Invalid or expired safety waiver link.');
        }

        return $booking;
    }

    /**
     * Reconstruct an XSS-safe SVG from validated numeric path commands only.
     */
    protected function sanitizeSignatureSvg(?string $rawSvg): ?string
    {
        if (! is_string($rawSvg) || trim($rawSvg) === '') {
            return null;
        }

        $paths = [];
        if (preg_match_all('/\bd=["\']([MLmlHhVvCcSsQqTtAaZz0-9.,\s-]+)["\']/', $rawSvg, $matches)) {
            foreach (array_slice($matches[1], 0, 250) as $d) {
                $cleanD = trim(preg_replace('/\s+/', ' ', $d) ?? '');
                if ($cleanD !== '' && preg_match('/^[MLmlHhVvCcSsQqTtAaZz0-9.,\s-]+$/', $cleanD)) {
                    $paths[] = '<path d="'.$cleanD.'" fill="none" stroke="#0f172a" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>';
                }
            }
        }

        if (empty($paths)) {
            return null;
        }

        $viewBox = '0 0 500 160';
        if (preg_match('/viewBox=["\'](\d+\s+\d+\s+\d+\s+\d+)["\']/', $rawSvg, $vbMatch)) {
            $viewBox = $vbMatch[1];
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="'.$viewBox.'" class="w-full h-full">'.implode('', $paths).'</svg>';
    }
}
