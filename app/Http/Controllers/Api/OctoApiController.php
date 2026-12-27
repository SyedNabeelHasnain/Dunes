<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\B2bPartner;
use App\Models\Booking;
use App\Models\Setting;
use App\Models\Tier;
use App\Models\Tour;
use App\Services\BookingPricingService;
use App\Services\Platform\ApiKeyService;
use App\Services\Platform\OutboundWebhookService;
use App\Services\TourAvailabilityAndYieldService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class OctoApiController extends Controller
{
    public function __construct(
        protected ApiKeyService $apiKeys,
        protected TourAvailabilityAndYieldService $availability,
        protected BookingPricingService $pricing,
        protected OutboundWebhookService $webhooks,
    ) {}

    /**
     * GET /api/octo/v1/supplier
     */
    public function supplier(Request $request): JsonResponse
    {
        $auth = $this->authenticate($request, 'octo:read');
        if ($auth instanceof JsonResponse) {
            return $auth;
        }

        $email = 'info@dunesdiscoverytourism.com';
        $phone = '+971569322156';
        try {
            $email = Setting::getVal('site_email') ?: $email;
            $phone = Setting::getVal('contact_phone') ?: $phone;
        } catch (\Throwable) {
            // Keep static defaults if settings store is uninitialized
        }

        return response()->json([
            'id' => 'dunes-discovery-tourism',
            'name' => 'Dunes Discovery Tourism LLC',
            'endpoint' => url('/api/octo/v1'),
            'documentation' => url('/api/v1/mcp'),
            'contact' => [
                'website' => url('/'),
                'email' => $email,
                'telephone' => $phone,
                'address' => 'Dubai, United Arab Emirates',
            ],
        ]);
    }

    /**
     * GET /api/octo/v1/products
     */
    public function products(Request $request): JsonResponse
    {
        $auth = $this->authenticate($request, 'octo:read');
        if ($auth instanceof JsonResponse) {
            return $auth;
        }

        $tours = Tour::with('tiers')
            ->where('status', 'active')
            ->orderBy('priority')
            ->get();

        return response()->json(
            $tours->map(fn (Tour $tour): array => $this->formatProduct($tour))->values()->all()
        );
    }

    /**
     * GET /api/octo/v1/products/{productId}
     */
    public function product(Request $request, string $productId): JsonResponse
    {
        $auth = $this->authenticate($request, 'octo:read');
        if ($auth instanceof JsonResponse) {
            return $auth;
        }

        $tour = $this->resolveTour($productId);
        if (! $tour) {
            return response()->json([
                'error' => 'INVALID_PRODUCT_ID',
                'errorMessage' => "Product '{$productId}' was not found or is inactive.",
            ], 404);
        }

        return response()->json($this->formatProduct($tour));
    }

    /**
     * POST /api/octo/v1/availability
     */
    public function availability(Request $request): JsonResponse
    {
        $auth = $this->authenticate($request, 'octo:read');
        if ($auth instanceof JsonResponse) {
            return $auth;
        }

        $validator = Validator::make($request->all(), [
            'productId' => ['required', 'string'],
            'optionId' => ['nullable', 'string'],
            'localDateStart' => ['required', 'date_format:Y-m-d'],
            'localDateEnd' => ['required', 'date_format:Y-m-d', 'after_or_equal:localDateStart'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => 'BAD_REQUEST',
                'errorMessage' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();
        $start = Carbon::createFromFormat('Y-m-d', $data['localDateStart'], 'Asia/Dubai')->startOfDay();
        $end = Carbon::createFromFormat('Y-m-d', $data['localDateEnd'], 'Asia/Dubai')->startOfDay();

        if ($start->diffInDays($end) > 31) {
            return response()->json([
                'error' => 'BAD_REQUEST',
                'errorMessage' => 'Availability date range cannot exceed 31 days per request.',
                'errors' => ['localDateEnd' => ['Availability date range cannot exceed 31 days per request.']],
            ], 422);
        }

        $tour = $this->resolveTour($data['productId']);
        if (! $tour) {
            return response()->json([
                'error' => 'INVALID_PRODUCT_ID',
                'errorMessage' => "Product '{$data['productId']}' was not found or is inactive.",
            ], 404);
        }

        $tier = $this->resolveTier($tour, $data['optionId'] ?? null);
        if (! $tier) {
            return response()->json([
                'error' => 'INVALID_OPTION_ID',
                'errorMessage' => 'No active priced option matched for the requested product.',
            ], 400);
        }

        $slots = [];
        for ($cursor = $start->copy(); $cursor->lte($end); $cursor->addDay()) {
            $dateStr = $cursor->toDateString();
            $avail = $this->availability->checkAvailability($tour, $dateStr, 1);
            $quote = $this->pricing->calculateStandardQuote($tour, $tier, 1, 0, [], $dateStr);

            $status = $avail['available']
                ? ($avail['remaining_seats'] === null ? 'FREESALE' : 'AVAILABLE')
                : ($avail['reason_code'] === 'blackout_closed' ? 'CLOSED' : 'SOLD_OUT');

            $slots[] = [
                'id' => "{$tour->slug}:{$tier->id}:{$dateStr}",
                'localDateTimeStart' => "{$dateStr}T14:30:00+04:00",
                'localDateTimeEnd' => "{$dateStr}T21:30:00+04:00",
                'allDay' => false,
                'available' => (bool) $avail['available'],
                'status' => $status,
                'vacancies' => $avail['remaining_seats'],
                'capacity' => $avail['effective_capacity'],
                'maxUnits' => $avail['remaining_seats'],
                'utcCutoffAt' => Carbon::parse("{$dateStr} 10:30:00", 'Asia/Dubai')->utc()->toIso8601String(),
                'openingHours' => [],
                'unitPricing' => [
                    [
                        'unitId' => 'ADULT',
                        'price' => (int) round(((float) $quote['subtotal']) * 100),
                        'currency' => 'AED',
                    ],
                ],
            ];
        }

        return response()->json($slots);
    }

    /**
     * POST /api/octo/v1/bookings
     */
    public function createBooking(Request $request): JsonResponse
    {
        $auth = $this->authenticate($request, 'octo:write');
        if ($auth instanceof JsonResponse) {
            return $auth;
        }
        $apiKey = $auth;

        $input = $request->all();

        // Allow OCTO availabilityId ("{slug}:{tierId}:{YYYY-MM-DD}") to populate missing localDate/optionId/productId
        if (! empty($input['availabilityId']) && is_string($input['availabilityId'])) {
            $availId = trim($input['availabilityId']);
            if (empty($input['localDate']) && preg_match('/(\d{4}-\d{2}-\d{2})/', $availId, $m)) {
                $input['localDate'] = $m[1];
            }
            $parts = explode(':', $availId);
            if (count($parts) >= 3) {
                if (empty($input['productId'])) {
                    $input['productId'] = $parts[0];
                }
                if (empty($input['optionId'])) {
                    $input['optionId'] = $parts[1];
                }
            }
        }

        $validator = Validator::make($input, [
            'productId' => ['required', 'string'],
            'optionId' => ['required', 'string'],
            'localDate' => ['required', 'date_format:Y-m-d'],
            'unitItems' => ['nullable', 'array'],
            'unitItems.*.unitId' => ['required_with:unitItems', 'string'],
            'adults' => ['nullable', 'integer', 'min:0', 'max:200'],
            'children' => ['nullable', 'integer', 'min:0', 'max:200'],
            'contact' => ['required', 'array'],
            'contact.fullName' => ['required', 'string', 'max:190'],
            'contact.emailAddress' => ['required', 'email', 'max:190'],
            'contact.phoneNumber' => ['required', 'string', 'max:60'],
            'pickupPoint' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'resellerReference' => ['nullable', 'string', 'max:120'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => 'BAD_REQUEST',
                'errorMessage' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();
        $dateStr = $data['localDate'];

        [$adults, $children] = $this->extractGuestCounts($input);
        if (($adults + $children) < 1) {
            return response()->json([
                'error' => 'BAD_REQUEST',
                'errorMessage' => 'At least one ADULT or CHILD unit must be specified in unitItems or adults/children.',
                'errors' => ['unitItems' => ['At least one guest unit is required.']],
            ], 422);
        }

        $tour = $this->resolveTour($data['productId']);
        if (! $tour) {
            return response()->json([
                'error' => 'INVALID_PRODUCT_ID',
                'errorMessage' => "Product '{$data['productId']}' was not found or is inactive.",
            ], 404);
        }

        $tier = $this->resolveTier($tour, $data['optionId']);
        if (! $tier) {
            return response()->json([
                'error' => 'INVALID_OPTION_ID',
                'errorMessage' => "Option '{$data['optionId']}' is invalid for product '{$tour->slug}'.",
            ], 400);
        }

        $totalPax = max(1, $adults + $children);
        $avail = $this->availability->checkAvailability($tour, $dateStr, $totalPax);
        if (! $avail['available']) {
            return response()->json([
                'error' => 'AVAILABILITY_UNAVAILABLE',
                'errorMessage' => $avail['message'] ?? "Selected date {$dateStr} is unavailable.",
                'reasonCode' => $avail['reason_code'] ?? 'unavailable',
            ], 400);
        }

        $quote = $this->pricing->calculateStandardQuote($tour, $tier, $adults, $children, [], $dateStr);
        if (! $quote['found']) {
            return response()->json([
                'error' => 'INVALID_OPTION_ID',
                'errorMessage' => 'Pricing matrix entry not found for selected option.',
            ], 400);
        }

        $subtotal = round((float) $quote['subtotal'], 2);
        $addonsTotal = round((float) $quote['addons_total'], 2);
        $total = round($subtotal + $addonsTotal, 2);

        $partner = $apiKey->partner_id ? B2bPartner::find($apiKey->partner_id) : null;
        $partnerCommission = $partner
            ? $partner->calculateCommission($total, max(1, $adults + $children))
            : 0.0;

        $reference = $this->generateUniqueReference();

        $booking = Booking::create([
            'reference' => $reference,
            'tour_id' => $tour->id,
            'tier_id' => $tier->id,
            'tour_name' => $tour->name,
            'tier_name' => $tier->display_name ?: $tier->name,
            'tour_date' => $dateStr,
            'adults' => $adults,
            'children' => $children,
            'infants' => 0,
            'name' => trim((string) $data['contact']['fullName']),
            'email' => trim((string) $data['contact']['emailAddress']),
            'phone' => trim((string) $data['contact']['phoneNumber']),
            'pickup_location' => ! empty($data['pickupPoint'])
                ? trim((string) $data['pickupPoint'])
                : 'Dubai Hotel Pickup (To Be Confirmed)',
            'special_requests' => ! empty($data['notes']) ? trim((string) $data['notes']) : null,
            'original_total' => $total,
            'subtotal' => $subtotal,
            'addons_total' => $addonsTotal,
            'discount_amount' => 0.0,
            'total' => $total,
            'currency' => 'AED',
            'status' => 'confirmed',
            'payment_method' => 'cash',
            'payment_status' => 'unpaid',
            'payment_amount' => 0.0,
            'balance_due' => $total,
            'partner_id' => $apiKey->partner_id,
            'partner_commission' => $partnerCommission,
            'boarding_token' => Str::random(32),
            'utm_source' => 'octo_api',
            'traffic_channel' => 'b2b_octo_api',
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
        ]);

        try {
            $this->webhooks->dispatchEvent('booking.confirmed', [
                'reference' => $booking->reference,
                'status' => $booking->status,
                'source' => 'octo_api',
                'tour_id' => $tour->id,
                'tour_slug' => $tour->slug,
                'tour_name' => $booking->tour_name,
                'tier_id' => $tier->id,
                'tier_name' => $booking->tier_name,
                'tour_date' => $dateStr,
                'adults' => $booking->adults,
                'children' => $booking->children,
                'total_aed' => $total,
                'currency' => 'AED',
                'partner_id' => $booking->partner_id,
                'partner_commission_aed' => $partnerCommission,
                'voucher_url' => url('/booking/'.$booking->reference.'/voucher'),
            ]);
        } catch (\Throwable) {
            // Non-blocking outbound webhook notification
        }

        return response()->json($this->formatBooking($booking, $tour, $tier), 201);
    }

    /**
     * GET /api/octo/v1/bookings/{uuid}
     */
    public function getBooking(Request $request, string $uuid): JsonResponse
    {
        $auth = $this->authenticate($request, 'octo:read');
        if ($auth instanceof JsonResponse) {
            return $auth;
        }
        $apiKey = $auth;

        $booking = $this->findScopedBooking($uuid, $apiKey);
        if (! $booking) {
            return response()->json([
                'error' => 'INVALID_BOOKING_UUID',
                'errorMessage' => "Booking '{$uuid}' was not found.",
            ], 404);
        }

        return response()->json($this->formatBooking($booking));
    }

    /**
     * DELETE /api/octo/v1/bookings/{uuid}
     */
    public function cancelBooking(Request $request, string $uuid): JsonResponse
    {
        $auth = $this->authenticate($request, 'octo:write');
        if ($auth instanceof JsonResponse) {
            return $auth;
        }
        $apiKey = $auth;

        $booking = $this->findScopedBooking($uuid, $apiKey);
        if (! $booking) {
            return response()->json([
                'error' => 'INVALID_BOOKING_UUID',
                'errorMessage' => "Booking '{$uuid}' was not found.",
            ], 404);
        }

        if ($booking->status !== 'cancelled') {
            $booking->update([
                'status' => 'cancelled',
                'balance_due' => 0.0,
            ]);

            try {
                $this->webhooks->dispatchEvent('booking.cancelled', [
                    'reference' => $booking->reference,
                    'status' => 'cancelled',
                    'source' => 'octo_api',
                    'tour_id' => $booking->tour_id,
                    'tour_name' => $booking->tour_name,
                    'tour_date' => $booking->tour_date?->format('Y-m-d'),
                    'total_aed' => (float) $booking->total,
                    'currency' => 'AED',
                    'partner_id' => $booking->partner_id,
                ]);
            } catch (\Throwable) {
                // Non-blocking outbound webhook notification
            }
        }

        return response()->json($this->formatBooking($booking->fresh(['tour', 'tier']) ?? $booking));
    }

    protected function authenticate(Request $request, string $requiredScope): ApiKey|JsonResponse
    {
        $apiKey = $this->apiKeys->authenticateBearer($request->header('Authorization'), $requiredScope);
        if (! $apiKey) {
            return response()->json([
                'error' => 'UNAUTHORIZED',
                'errorMessage' => 'Valid Bearer API key with required OCTO scope is required.',
            ], 401);
        }

        return $apiKey;
    }

    protected function resolveTour(string $productId): ?Tour
    {
        $trimmed = trim($productId);
        if ($trimmed === '') {
            return null;
        }

        return Tour::with('tiers')
            ->where('status', 'active')
            ->where(static function ($q) use ($trimmed): void {
                $q->where('slug', $trimmed);
                if (ctype_digit($trimmed)) {
                    $q->orWhere('id', (int) $trimmed);
                }
            })
            ->first();
    }

    protected function resolveTier(Tour $tour, ?string $optionId): ?Tier
    {
        $pricedTiers = $tour->pricedActiveTiers()->values();
        $pool = $pricedTiers->isNotEmpty() ? $pricedTiers : $tour->tiers->values();

        if ($pool->isEmpty()) {
            return null;
        }

        if ($optionId === null || trim($optionId) === '' || strtoupper(trim($optionId)) === 'DEFAULT') {
            return $pool->first();
        }

        $needle = trim($optionId);

        return $pool->first(static function (Tier $tier) use ($needle): bool {
            return (string) $tier->id === $needle || strcasecmp((string) $tier->slug, $needle) === 0;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: int, 1: int}
     */
    protected function extractGuestCounts(array $input): array
    {
        if (! empty($input['unitItems']) && is_array($input['unitItems'])) {
            $adults = 0;
            $children = 0;

            foreach ($input['unitItems'] as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $unitId = strtoupper(trim((string) ($item['unitId'] ?? 'ADULT')));
                $qty = max(1, (int) ($item['quantity'] ?? 1));
                if ($unitId === 'CHILD') {
                    $children += $qty;
                } else {
                    $adults += $qty;
                }
            }

            if ($adults === 0 && $children > 0) {
                $adults = 1;
                $children = max(0, $children - 1);
            }

            return [$adults, $children];
        }

        return [
            max(0, (int) ($input['adults'] ?? 0)),
            max(0, (int) ($input['children'] ?? 0)),
        ];
    }

    protected function findScopedBooking(string $uuid, ApiKey $apiKey): ?Booking
    {
        $trimmed = trim($uuid);
        if ($trimmed === '') {
            return null;
        }

        $query = Booking::with(['tour', 'tier'])
            ->where('reference', $trimmed)
            ->where('status', '!=', 'draft');

        if ($apiKey->partner_id !== null) {
            $query->where('partner_id', $apiKey->partner_id);
        }

        return $query->first();
    }

    protected function generateUniqueReference(): string
    {
        do {
            $reference = 'DDT'.now('Asia/Dubai')->format('ymd').strtoupper(Str::random(4));
        } while (Booking::withTrashed()->where('reference', $reference)->exists());

        return $reference;
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatProduct(Tour $tour): array
    {
        $activeTiers = $tour->pricedActiveTiers()->values();
        $minAgeChild = max(0, (int) ($tour->min_age ?? 3));

        $options = $activeTiers->map(static function (Tier $tier, int $idx) use ($tour, $minAgeChild): array {
            return [
                'id' => (string) $tier->id,
                'default' => $idx === 0,
                'internalName' => (string) ($tier->display_name ?: $tier->name),
                'reference' => (string) $tier->slug,
                'slug' => (string) $tier->slug,
                'availabilityLocalStartTimes' => ['14:30'],
                'cancellationCutoff' => '24 hours',
                'cancellationCutoffAmount' => 24,
                'cancellationCutoffUnit' => 'hour',
                'requiredContactFields' => ['fullName', 'emailAddress', 'phoneNumber'],
                'restrictions' => [
                    'minUnits' => 1,
                    'maxUnits' => $tour->daily_guest_capacity ?: null,
                ],
                'units' => [
                    [
                        'id' => 'ADULT',
                        'internalName' => 'Adult (12+ yrs)',
                        'reference' => 'ADULT',
                        'type' => 'ADULT',
                        'requiredContactFields' => [],
                        'restrictions' => [
                            'minAge' => 12,
                            'maxAge' => 99,
                            'idRequired' => false,
                            'minQuantity' => 1,
                            'maxQuantity' => null,
                            'paxCount' => 1,
                            'accompaniedBy' => [],
                        ],
                    ],
                    [
                        'id' => 'CHILD',
                        'internalName' => 'Child (3-11 yrs)',
                        'reference' => 'CHILD',
                        'type' => 'CHILD',
                        'requiredContactFields' => [],
                        'restrictions' => [
                            'minAge' => $minAgeChild,
                            'maxAge' => 11,
                            'idRequired' => false,
                            'minQuantity' => 0,
                            'maxQuantity' => null,
                            'paxCount' => 1,
                            'accompaniedBy' => ['ADULT'],
                        ],
                    ],
                ],
            ];
        })->all();

        return [
            'id' => (string) $tour->slug,
            'internalName' => (string) $tour->name,
            'reference' => (string) $tour->id,
            'locale' => 'en',
            'timeZone' => 'Asia/Dubai',
            'allowFreesale' => $tour->daily_guest_capacity === null || (int) $tour->daily_guest_capacity === 0,
            'instantConfirmation' => true,
            'instantDelivery' => true,
            'availabilityRequired' => true,
            'availabilityType' => 'START_TIME',
            'deliveryFormats' => ['PDF_URL', 'QRCODE'],
            'deliveryMethods' => ['VOUCHER', 'TICKET'],
            'redemptionMethod' => 'DIGITAL',
            'defaultCurrency' => 'AED',
            'availableCurrencies' => ['AED'],
            'pricingPer' => 'UNIT',
            'shortDescription' => (string) ($tour->short_desc ?? ''),
            'options' => $options,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatBooking(Booking $booking, ?Tour $tour = null, ?Tier $tier = null): array
    {
        $resolvedTour = $tour ?? $booking->tour;
        $resolvedTier = $tier ?? $booking->tier;
        $productSlug = (string) ($resolvedTour?->slug ?? $booking->tour_id);
        $optionId = (string) ($resolvedTier?->id ?? $booking->tier_id);
        $dateStr = $booking->tour_date ? $booking->tour_date->format('Y-m-d') : now('Asia/Dubai')->toDateString();
        $isCancelled = $booking->status === 'cancelled';
        $voucherUrl = url('/booking/'.$booking->reference.'/voucher');

        return [
            'id' => $booking->reference,
            'uuid' => $booking->reference,
            'testMode' => false,
            'supplierReference' => $booking->reference,
            'status' => $isCancelled ? 'CANCELLED' : 'CONFIRMED',
            'utcCreatedAt' => ($booking->created_at ?? now())->copy()->utc()->toIso8601String(),
            'utcUpdatedAt' => ($booking->updated_at ?? now())->copy()->utc()->toIso8601String(),
            'utcConfirmedAt' => $isCancelled ? null : ($booking->created_at ?? now())->copy()->utc()->toIso8601String(),
            'utcRedeemedAt' => $booking->checked_in_at?->copy()->utc()->toIso8601String(),
            'productId' => $productSlug,
            'optionId' => $optionId,
            'availabilityId' => "{$productSlug}:{$optionId}:{$dateStr}",
            'localDate' => $dateStr,
            'localDateTimeStart' => "{$dateStr}T14:30:00+04:00",
            'cancellable' => ! $isCancelled && $booking->checked_in_at === null,
            'cancellation' => $isCancelled ? [
                'refund' => 'FULL',
                'reason' => 'Cancelled via OCTO API',
                'utcCancelledAt' => ($booking->updated_at ?? now())->copy()->utc()->toIso8601String(),
            ] : null,
            'contact' => [
                'fullName' => $booking->name,
                'emailAddress' => $booking->email,
                'phoneNumber' => $booking->phone,
            ],
            'pickupPoint' => $booking->pickup_location,
            'notes' => $booking->special_requests,
            'adults' => (int) $booking->adults,
            'children' => (int) $booking->children,
            'totalPrice' => round((float) $booking->total, 2),
            'currency' => 'AED',
            'voucherUrl' => $voucherUrl,
            'voucher' => [
                'redemptionMethod' => 'DIGITAL',
                'utcRedeemedAt' => $booking->checked_in_at?->copy()->utc()->toIso8601String(),
                'deliveryOptions' => [
                    [
                        'deliveryFormat' => 'PDF_URL',
                        'deliveryValue' => $voucherUrl,
                    ],
                    [
                        'deliveryFormat' => 'QRCODE',
                        'deliveryValue' => (string) ($booking->boarding_token ?: $booking->reference),
                    ],
                ],
            ],
        ];
    }
}
