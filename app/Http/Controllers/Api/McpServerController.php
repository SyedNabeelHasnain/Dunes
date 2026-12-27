<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tier;
use App\Models\Tour;
use App\Services\BookingPricingService;
use App\Services\TourAvailabilityAndYieldService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use stdClass;

class McpServerController extends Controller
{
    public const PROTOCOL_VERSION = '2025-03-26';

    public const SERVER_NAME = 'dunes-discovery-tourism-mcp';

    public const SERVER_VERSION = '1.0.0';

    public function __construct(
        protected TourAvailabilityAndYieldService $availability,
        protected BookingPricingService $pricing,
    ) {}

    /**
     * GET /api/v1/mcp — Public Model Context Protocol server discovery metadata.
     */
    public function info(): JsonResponse
    {
        return response()->json([
            'name' => self::SERVER_NAME,
            'version' => self::SERVER_VERSION,
            'protocolVersion' => self::PROTOCOL_VERSION,
            'transport' => 'streamable-http',
            'endpoint' => url('/api/v1/mcp'),
            'operator' => 'Dunes Discovery Tourism LLC',
            'currency' => 'AED',
            'timezone' => 'Asia/Dubai',
            'tools' => array_column($this->toolDefinitions(), 'name'),
        ]);
    }

    /**
     * POST /api/v1/mcp — Strict JSON-RPC 2.0 Model Context Protocol endpoint.
     */
    public function handle(Request $request): JsonResponse
    {
        $payload = $request->json()->all();
        if ($payload === [] && $request->getContent() !== '') {
            $decoded = json_decode($request->getContent(), true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }

        if (
            ! is_array($payload)
            || ($payload['jsonrpc'] ?? null) !== '2.0'
            || ! isset($payload['method'])
            || ! is_string($payload['method'])
            || trim($payload['method']) === ''
        ) {
            return $this->rpcError($payload['id'] ?? null, -32600, 'Invalid JSON-RPC 2.0 request envelope.');
        }

        $id = $payload['id'] ?? null;
        $method = trim($payload['method']);
        $params = is_array($payload['params'] ?? null) ? $payload['params'] : [];

        return match ($method) {
            'initialize' => $this->rpcResult($id, [
                'protocolVersion' => self::PROTOCOL_VERSION,
                'capabilities' => [
                    'tools' => [
                        'listChanged' => false,
                    ],
                ],
                'serverInfo' => [
                    'name' => self::SERVER_NAME,
                    'version' => self::SERVER_VERSION,
                ],
            ]),
            'notifications/initialized', 'ping' => $this->rpcResult($id, new stdClass),
            'tools/list' => $this->rpcResult($id, [
                'tools' => $this->toolDefinitions(),
            ]),
            'tools/call' => $this->handleToolCall($id, $params),
            default => $this->rpcError($id, -32601, "Method not found: {$method}"),
        };
    }

    /**
     * @param  array<string, mixed>  $params
     */
    protected function handleToolCall(mixed $id, array $params): JsonResponse
    {
        $toolName = isset($params['name']) && is_string($params['name']) ? trim($params['name']) : '';
        $args = $params['arguments'] ?? [];

        if ($toolName === '' || ! is_array($args)) {
            return $this->rpcError($id, -32602, 'Invalid params: tools/call requires string "name" and object "arguments".');
        }

        return match ($toolName) {
            'list_tours' => $this->toolListTours($id, $args),
            'get_tour_details' => $this->toolGetTourDetails($id, $args),
            'check_tour_availability' => $this->toolCheckAvailability($id, $args),
            'calculate_live_quote' => $this->toolCalculateQuote($id, $args),
            'create_direct_checkout_link' => $this->toolCreateCheckoutLink($id, $args),
            default => $this->rpcError($id, -32602, "Invalid params: unknown tool '{$toolName}'."),
        };
    }

    /**
     * @param  array<string, mixed>  $args
     */
    protected function toolListTours(mixed $id, array $args): JsonResponse
    {
        $categoryFilter = isset($args['category']) && is_string($args['category']) ? strtolower(trim($args['category'])) : '';

        $tours = Tour::with(['tiers', 'category'])
            ->where('status', 'active')
            ->orderBy('priority')
            ->get();

        if ($categoryFilter !== '') {
            $tours = $tours->filter(static function (Tour $tour) use ($categoryFilter): bool {
                $catSlug = strtolower((string) ($tour->category?->slug ?? ''));
                $catName = strtolower((string) ($tour->category?->name ?? ''));

                return str_contains($catSlug, $categoryFilter)
                    || str_contains($catName, $categoryFilter)
                    || str_contains(strtolower((string) $tour->slug), $categoryFilter);
            })->values();
        }

        $items = $tours->map(static function (Tour $tour): array {
            return [
                'id' => $tour->id,
                'slug' => $tour->slug,
                'name' => $tour->name,
                'category' => $tour->category?->name,
                'short_description' => $tour->short_desc,
                'duration' => $tour->duration,
                'pickup_time' => $tour->pickup_time,
                'starting_price_aed' => round((float) $tour->starting_price, 2),
                'currency' => 'AED',
                'rating' => $tour->rating,
                'review_count' => $tour->review_count,
                'direct_url' => url('/'.$tour->slug),
                'tiers' => $tour->pricedActiveTiers()->values()->map(static fn (Tier $t): array => [
                    'id' => $t->id,
                    'slug' => $t->slug,
                    'name' => $t->display_name ?: $t->name,
                    'price_aed' => round((float) $t->pivot->price, 2),
                    'child_price_aed' => $t->pivot->child_price !== null ? round((float) $t->pivot->child_price, 2) : null,
                    'price_type' => Tier::normalizePriceType($t->pivot->price_type ?? 'per person', $tour),
                ])->all(),
            ];
        })->values()->all();

        return $this->toolSuccess($id, [
            'count' => count($items),
            'currency' => 'AED',
            'tours' => $items,
        ]);
    }

    /**
     * @param  array<string, mixed>  $args
     */
    protected function toolGetTourDetails(mixed $id, array $args): JsonResponse
    {
        $tourIdentifier = $this->extractTourIdentifier($args);
        if ($tourIdentifier === '') {
            return $this->rpcError($id, -32602, 'Invalid params: "tour" (slug or ID) is required.');
        }

        $tour = $this->resolveTour($tourIdentifier, ['tiers', 'addons', 'itineraries', 'category']);
        if (! $tour) {
            return $this->toolError($id, "Tour '{$tourIdentifier}' was not found or is inactive.");
        }

        return $this->toolSuccess($id, [
            'id' => $tour->id,
            'slug' => $tour->slug,
            'name' => $tour->name,
            'category' => $tour->category?->name,
            'short_description' => $tour->short_desc,
            'duration' => $tour->duration,
            'pickup_time' => $tour->pickup_time,
            'dropoff_time' => $tour->dropoff_time,
            'min_age' => $tour->min_age,
            'languages' => $tour->languages,
            'daily_guest_capacity' => $tour->daily_guest_capacity,
            'requires_waiver' => (bool) $tour->requires_waiver,
            'direct_url' => url('/'.$tour->slug),
            'tiers' => $tour->pricedActiveTiers()->values()->map(static fn (Tier $t): array => [
                'id' => $t->id,
                'slug' => $t->slug,
                'name' => $t->display_name ?: $t->name,
                'description' => $t->description,
                'price_aed' => round((float) $t->pivot->price, 2),
                'child_price_aed' => $t->pivot->child_price !== null ? round((float) $t->pivot->child_price, 2) : null,
                'price_type' => Tier::normalizePriceType($t->pivot->price_type ?? 'per person', $tour),
            ])->all(),
            'addons' => $tour->addons
                ->filter(static fn ($a): bool => ($a->status ?? 'active') === 'active')
                ->values()
                ->map(static fn ($a): array => [
                    'id' => $a->id,
                    'name' => $a->name,
                    'price_aed' => round((float) ($a->pivot->price ?? $a->default_price ?? 0), 2),
                    'price_type' => $a->price_type ?? 'per_person',
                ])->all(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $args
     */
    protected function toolCheckAvailability(mixed $id, array $args): JsonResponse
    {
        $tourIdentifier = $this->extractTourIdentifier($args);
        $date = isset($args['date']) && is_string($args['date']) ? trim($args['date']) : '';

        if ($tourIdentifier === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return $this->rpcError($id, -32602, 'Invalid params: "tour" and "date" (YYYY-MM-DD) are required.');
        }

        $guests = isset($args['guests'])
            ? (int) $args['guests']
            : ((int) ($args['adults'] ?? 2) + (int) ($args['children'] ?? 0));

        if ($guests < 1) {
            return $this->rpcError($id, -32602, 'Invalid params: "guests" must be at least 1.');
        }

        $tour = $this->resolveTour($tourIdentifier);
        if (! $tour) {
            return $this->toolError($id, "Tour '{$tourIdentifier}' was not found or is inactive.");
        }

        $avail = $this->availability->checkAvailability($tour, $date, $guests);

        return $this->toolSuccess($id, [
            'tour_id' => $tour->id,
            'tour_slug' => $tour->slug,
            'tour_name' => $tour->name,
            'date' => $date,
            'timezone' => 'Asia/Dubai',
            'requested_guests' => $guests,
            'available' => $avail['available'],
            'remaining_seats' => $avail['remaining_seats'],
            'effective_capacity' => $avail['effective_capacity'],
            'reason_code' => $avail['reason_code'],
            'message' => $avail['message'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $args
     */
    protected function toolCalculateQuote(mixed $id, array $args): JsonResponse
    {
        $tourIdentifier = $this->extractTourIdentifier($args);
        if ($tourIdentifier === '') {
            return $this->rpcError($id, -32602, 'Invalid params: "tour" (slug or ID) is required.');
        }

        $adults = isset($args['adults']) ? (int) $args['adults'] : 2;
        $children = isset($args['children']) ? (int) $args['children'] : 0;
        if ($adults < 1 || $children < 0) {
            return $this->rpcError($id, -32602, 'Invalid params: "adults" must be >= 1 and "children" >= 0.');
        }

        $date = isset($args['date']) && is_string($args['date']) && trim($args['date']) !== ''
            ? trim($args['date'])
            : null;
        if ($date !== null && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return $this->rpcError($id, -32602, 'Invalid params: "date" must use YYYY-MM-DD format.');
        }

        $tour = $this->resolveTour($tourIdentifier);
        if (! $tour) {
            return $this->toolError($id, "Tour '{$tourIdentifier}' was not found or is inactive.");
        }

        $tierIdentifier = $this->extractTierIdentifier($args);
        $tier = $this->resolveTier($tour, $tierIdentifier);
        if (! $tier) {
            return $this->toolError($id, 'Requested tier option was not found on this tour.');
        }

        $addonIds = isset($args['addon_ids']) && is_array($args['addon_ids'])
            ? array_map('intval', $args['addon_ids'])
            : [];

        $quote = $this->pricing->calculateStandardQuote($tour, $tier, $adults, $children, $addonIds, $date);
        if (! $quote['found']) {
            return $this->toolError($id, 'Pricing entry not found for selected tour and tier.');
        }

        $total = round((float) $quote['subtotal'] + (float) $quote['addons_total'], 2);

        return $this->toolSuccess($id, [
            'tour_id' => $tour->id,
            'tour_slug' => $tour->slug,
            'tour_name' => $tour->name,
            'tier_id' => $tier->id,
            'tier_slug' => $tier->slug,
            'tier_name' => $tier->display_name ?: $tier->name,
            'date' => $date,
            'adults' => $adults,
            'children' => $children,
            'currency' => 'AED',
            'subtotal_aed' => $quote['subtotal'],
            'addons_total_aed' => $quote['addons_total'],
            'total_aed' => $total,
            'selected_addons' => $quote['selected_addons'],
            'applied_pricing_rules' => $quote['applied_pricing_rules'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $args
     */
    protected function toolCreateCheckoutLink(mixed $id, array $args): JsonResponse
    {
        $tourIdentifier = $this->extractTourIdentifier($args);
        $date = isset($args['date']) && is_string($args['date']) ? trim($args['date']) : '';

        if ($tourIdentifier === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return $this->rpcError($id, -32602, 'Invalid params: "tour" and "date" (YYYY-MM-DD) are required.');
        }

        $adults = isset($args['adults']) ? (int) $args['adults'] : 2;
        $children = isset($args['children']) ? (int) $args['children'] : 0;
        if ($adults < 1 || $children < 0) {
            return $this->rpcError($id, -32602, 'Invalid params: "adults" must be >= 1 and "children" >= 0.');
        }

        $tour = $this->resolveTour($tourIdentifier);
        if (! $tour) {
            return $this->toolError($id, "Tour '{$tourIdentifier}' was not found or is inactive.");
        }

        $tier = $this->resolveTier($tour, $this->extractTierIdentifier($args));
        if (! $tier) {
            return $this->toolError($id, 'Requested tier option was not found on this tour.');
        }

        $avail = $this->availability->checkAvailability($tour, $date, $adults + $children);
        $quote = $this->pricing->calculateStandardQuote($tour, $tier, $adults, $children, [], $date);
        $total = round((float) $quote['subtotal'] + (float) $quote['addons_total'], 2);

        $checkoutUrl = url(
            '/'.$tour->slug
            .'?book=1&tier='.$tier->id
            .'&date='.rawurlencode($date)
            .'&adults='.$adults
            .'&children='.$children
            .'&utm_source=ai_mcp'
        );

        return $this->toolSuccess($id, [
            'checkout_url' => $checkoutUrl,
            'tour_slug' => $tour->slug,
            'tour_name' => $tour->name,
            'tier_id' => $tier->id,
            'tier_name' => $tier->display_name ?: $tier->name,
            'date' => $date,
            'adults' => $adults,
            'children' => $children,
            'available' => $avail['available'],
            'availability_message' => $avail['message'],
            'quote' => [
                'currency' => 'AED',
                'subtotal_aed' => $quote['subtotal'],
                'addons_total_aed' => $quote['addons_total'],
                'total_aed' => $total,
                'applied_pricing_rules' => $quote['applied_pricing_rules'],
                'payment_options' => ['card_online_ziina', 'cash_on_pickup_zero_advance'],
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $args
     */
    protected function extractTourIdentifier(array $args): string
    {
        foreach (['tour', 'tour_slug_or_id', 'tour_slug', 'tour_id', 'slug', 'productId'] as $key) {
            if (isset($args[$key]) && (is_string($args[$key]) || is_int($args[$key]))) {
                $val = trim((string) $args[$key]);
                if ($val !== '') {
                    return $val;
                }
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $args
     */
    protected function extractTierIdentifier(array $args): ?string
    {
        foreach (['tier', 'tier_slug_or_id', 'tier_id', 'tier_slug', 'optionId'] as $key) {
            if (isset($args[$key]) && (is_string($args[$key]) || is_int($args[$key]))) {
                $val = trim((string) $args[$key]);
                if ($val !== '') {
                    return $val;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $relations
     */
    protected function resolveTour(string $identifier, array $relations = ['tiers']): ?Tour
    {
        return Tour::with($relations)
            ->where('status', 'active')
            ->where(static function ($q) use ($identifier): void {
                $q->where('slug', $identifier);
                if (ctype_digit($identifier)) {
                    $q->orWhere('id', (int) $identifier);
                }
            })
            ->first();
    }

    protected function resolveTier(Tour $tour, ?string $tierIdentifier): ?Tier
    {
        $priced = $tour->pricedActiveTiers()->values();
        $pool = $priced->isNotEmpty() ? $priced : $tour->tiers->values();

        if ($pool->isEmpty()) {
            return null;
        }

        if ($tierIdentifier === null || $tierIdentifier === '') {
            return $pool->first();
        }

        return $pool->first(static fn (Tier $t): bool => (string) $t->id === $tierIdentifier
            || strcasecmp((string) $t->slug, $tierIdentifier) === 0);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function toolSuccess(mixed $id, array $data): JsonResponse
    {
        return $this->rpcResult($id, [
            'content' => [
                [
                    'type' => 'text',
                    'text' => json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                ],
            ],
            'isError' => false,
        ]);
    }

    protected function toolError(mixed $id, string $message): JsonResponse
    {
        return $this->rpcResult($id, [
            'content' => [
                [
                    'type' => 'text',
                    'text' => json_encode(['error' => $message], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                ],
            ],
            'isError' => true,
        ]);
    }

    protected function rpcResult(mixed $id, mixed $result): JsonResponse
    {
        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => $result,
        ]);
    }

    protected function rpcError(mixed $id, int $code, string $message): JsonResponse
    {
        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function toolDefinitions(): array
    {
        return [
            [
                'name' => 'list_tours',
                'description' => 'List active Dubai desert safaris, quad/buggy tours, city tours, and dhow dinner cruises with live AED starting prices.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'category' => [
                            'type' => 'string',
                            'description' => 'Optional category slug or keyword filter (e.g. desert-safari, cruises, city-tours).',
                        ],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'get_tour_details',
                'description' => 'Fetch comprehensive tour metadata, active pricing tiers, add-ons, pickup window, and duration by tour slug or ID.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'tour' => [
                            'type' => 'string',
                            'description' => 'Tour slug (e.g. evening-desert-safari-dubai) or numeric tour ID.',
                        ],
                    ],
                    'required' => ['tour'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'check_tour_availability',
                'description' => 'Check real-time Asia/Dubai seat and 4x4 vehicle capacity, blackout status, and booking cut-off availability for a YYYY-MM-DD date.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'tour' => [
                            'type' => 'string',
                            'description' => 'Tour slug or numeric tour ID.',
                        ],
                        'date' => [
                            'type' => 'string',
                            'description' => 'Departure date in YYYY-MM-DD format.',
                        ],
                        'guests' => [
                            'type' => 'integer',
                            'minimum' => 1,
                            'default' => 2,
                            'description' => 'Total requested guest count (adults + children).',
                        ],
                    ],
                    'required' => ['tour', 'date'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'calculate_live_quote',
                'description' => 'Compute an exact live AED booking quote including seasonal/yield rules, child discounts, vehicle/tent unit pricing, and add-ons.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'tour' => [
                            'type' => 'string',
                            'description' => 'Tour slug or numeric tour ID.',
                        ],
                        'tier' => [
                            'type' => 'string',
                            'description' => 'Optional tier ID or slug (defaults to primary active tier).',
                        ],
                        'date' => [
                            'type' => 'string',
                            'description' => 'Optional departure date in YYYY-MM-DD format for seasonal/yield pricing.',
                        ],
                        'adults' => [
                            'type' => 'integer',
                            'minimum' => 1,
                            'default' => 2,
                        ],
                        'children' => [
                            'type' => 'integer',
                            'minimum' => 0,
                            'default' => 0,
                        ],
                        'addon_ids' => [
                            'type' => 'array',
                            'items' => ['type' => 'integer'],
                            'description' => 'Optional array of active add-on IDs.',
                        ],
                    ],
                    'required' => ['tour'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'create_direct_checkout_link',
                'description' => 'Create a canonical pre-filled direct booking checkout URL on dunesdiscoverytourism.com with live AED quote breakdown.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'tour' => [
                            'type' => 'string',
                            'description' => 'Tour slug or numeric tour ID.',
                        ],
                        'tier' => [
                            'type' => 'string',
                            'description' => 'Optional tier ID or slug (defaults to primary active tier).',
                        ],
                        'date' => [
                            'type' => 'string',
                            'description' => 'Departure date in YYYY-MM-DD format.',
                        ],
                        'adults' => [
                            'type' => 'integer',
                            'minimum' => 1,
                            'default' => 2,
                        ],
                        'children' => [
                            'type' => 'integer',
                            'minimum' => 0,
                            'default' => 0,
                        ],
                    ],
                    'required' => ['tour', 'date'],
                    'additionalProperties' => false,
                ],
            ],
        ];
    }
}
