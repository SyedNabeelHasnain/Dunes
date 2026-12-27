<?php

namespace App\Http\Controllers;

use App\Models\B2bPartner;
use App\Models\Booking;
use App\Models\Tier;
use App\Models\Tour;
use App\Services\BookingPricingService;
use App\Services\TourAvailabilityAndYieldService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class PartnerPortalController extends Controller
{
    /**
     * Render the tokenized B2B hotel concierge & travel agent booking desk.
     */
    public function show(Request $request, string $token): Response
    {
        $partner = B2bPartner::where('portal_token', $token)
            ->where('status', 'active')
            ->firstOrFail();

        $tours = Tour::with('tiers')
            ->where('status', 'active')
            ->orderBy('priority')
            ->get();

        $recentBookings = Booking::with(['tour', 'tier'])
            ->where('partner_id', $partner->id)
            ->latest('id')
            ->limit(30)
            ->get();

        $summaryRow = Booking::query()
            ->where('partner_id', $partner->id)
            ->whereIn('status', ['confirmed', 'completed'])
            ->selectRaw('
                COUNT(*) AS total_bookings,
                COALESCE(SUM(total), 0) AS gross_revenue,
                COALESCE(SUM(partner_commission), 0) AS earned_commission,
                COALESCE(SUM(CASE WHEN partner_settled_at IS NULL THEN partner_commission ELSE 0 END), 0) AS unsettled_balance,
                COALESCE(SUM(CASE WHEN partner_settled_at IS NOT NULL THEN partner_commission ELSE 0 END), 0) AS settled_total
            ')
            ->first();

        $kpis = [
            'total_bookings' => (int) ($summaryRow->total_bookings ?? 0),
            'gross_revenue' => round((float) ($summaryRow->gross_revenue ?? 0), 2),
            'earned_commission' => round((float) ($summaryRow->earned_commission ?? 0), 2),
            'unsettled_balance' => round((float) ($summaryRow->unsettled_balance ?? 0), 2),
            'settled_total' => round((float) ($summaryRow->settled_total ?? 0), 2),
        ];

        $todayDubai = now('Asia/Dubai')->toDateString();
        $pageRobots = 'noindex, nofollow';

        return response()
            ->view('partner.portal', compact(
                'partner',
                'tours',
                'recentBookings',
                'kpis',
                'token',
                'todayDubai',
                'pageRobots',
            ))
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Create an instant cash-on-pickup B2B partner booking with authoritative availability,
     * dynamic yield pricing, partner guest discount, and commission calculation.
     */
    public function book(Request $request, string $token): RedirectResponse
    {
        $partner = B2bPartner::where('portal_token', $token)
            ->where('status', 'active')
            ->firstOrFail();

        $todayDubai = now('Asia/Dubai')->toDateString();

        $validated = $request->validate([
            'tour_id' => ['required', 'integer', 'exists:tours,id'],
            'tier_id' => ['required', 'integer', 'exists:tiers,id'],
            'date' => ['required', 'date', 'after_or_equal:'.$todayDubai],
            'adults' => ['required', 'integer', 'min:1', 'max:100'],
            'children' => ['nullable', 'integer', 'min:0', 'max:100'],
            'infants' => ['nullable', 'integer', 'min:0', 'max:50'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:50'],
            'pickup_location' => ['required', 'string', 'max:500'],
            'special_requests' => ['nullable', 'string', 'max:2000'],
        ]);

        $tour = Tour::where('id', (int) $validated['tour_id'])
            ->where('status', 'active')
            ->first();

        if (! $tour) {
            return back()
                ->withInput()
                ->with('error', 'The selected tour is currently unavailable.');
        }

        $tier = Tier::findOrFail((int) $validated['tier_id']);
        $date = Carbon::parse($validated['date'], 'Asia/Dubai')->toDateString();
        $adults = (int) $validated['adults'];
        $children = (int) ($validated['children'] ?? 0);
        $infants = (int) ($validated['infants'] ?? 0);
        $payingGuests = max(1, $adults + $children);

        // Enforce live capacity, blackout & Dubai cutoff rules
        $availability = app(TourAvailabilityAndYieldService::class)
            ->checkAvailability($tour, $date, $adults + $children);

        if (! ($availability['available'] ?? false)) {
            return back()
                ->withInput()
                ->with('error', $availability['message'] ?? 'Selected date is unavailable for the requested party size.');
        }

        // Compute authoritative yield-adjusted tour quote
        $quote = app(BookingPricingService::class)
            ->calculateStandardQuote($tour, $tier, $adults, $children, [], $date);

        if (! ($quote['found'] ?? false)) {
            return back()
                ->withInput()
                ->with('error', 'The selected package tier is not configured for this tour.');
        }

        $subtotal = round((float) $quote['subtotal'], 2);
        $addonsTotal = round((float) ($quote['addons_total'] ?? 0.0), 2);
        $originalTotal = round($subtotal + $addonsTotal, 2);

        $discountPct = max(0.0, min(100.0, (float) ($partner->guest_discount_pct ?? 0)));
        $discountAmount = $discountPct > 0
            ? round($subtotal * ($discountPct / 100), 2)
            : 0.0;

        $total = max(0.0, round($originalTotal - $discountAmount, 2));
        $partnerCommission = $partner->calculateCommission($total, $payingGuests);

        do {
            $reference = 'DDT'.now('Asia/Dubai')->format('ymd').strtoupper(Str::random(4));
        } while (Booking::where('reference', $reference)->exists());

        $booking = Booking::create([
            'reference' => $reference,
            'tour_id' => $tour->id,
            'tier_id' => $tier->id,
            'tour_name' => $tour->name,
            'tier_name' => $tier->display_name ?: $tier->name,
            'tour_date' => $date,
            'adults' => $adults,
            'children' => $children,
            'infants' => $infants,
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'phone' => trim($validated['phone']),
            'pickup_location' => trim($validated['pickup_location']),
            'special_requests' => isset($validated['special_requests']) && trim((string) $validated['special_requests']) !== ''
                ? trim((string) $validated['special_requests'])
                : null,
            'discount_type' => $discountAmount > 0 ? 'percentage' : null,
            'discount_rate' => $discountAmount > 0 ? $discountPct : 0.0,
            'discount_amount' => $discountAmount,
            'original_total' => $originalTotal,
            'subtotal' => $subtotal,
            'addons_total' => $addonsTotal,
            'total' => $total,
            'currency' => 'AED',
            'status' => 'confirmed',
            'payment_method' => 'cash',
            'payment_status' => 'unpaid',
            'payment_amount' => 0.00,
            'balance_due' => $total,
            'partner_id' => $partner->id,
            'partner_commission' => $partnerCommission,
            'boarding_token' => Str::random(32),
            'utm_source' => 'b2b_partner',
            'utm_campaign' => $partner->code,
            'traffic_channel' => 'b2b_partner',
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 500),
        ]);

        $voucherUrl = Route::has('booking.voucher')
            ? route('booking.voucher', ['reference' => $booking->reference])
            : url('/booking/'.$booking->reference.'/voucher');

        $redirect = Route::has('partner.portal.show')
            ? redirect()->route('partner.portal.show', ['token' => $token])
            : back();

        return $redirect
            ->with(
                'success',
                "Booking #{$booking->reference} confirmed for {$booking->name} (AED ".number_format($total, 2).' Cash on Pickup · Earned Commission: AED '.number_format($partnerCommission, 2)."). Voucher: {$voucherUrl}"
            )
            ->with('voucher_url', $voucherUrl)
            ->with('booking_reference', $booking->reference);
    }
}
