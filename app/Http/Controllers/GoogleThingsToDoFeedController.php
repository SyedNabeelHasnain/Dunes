<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\Review;
use App\Models\Tour;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class GoogleThingsToDoFeedController extends Controller
{
    /**
     * Cache duration for feeds: 3600 seconds (1 hour).
     */
    protected int $cacheTtl = 3600;

    /**
     * Return Google Things to Do Products XML Feed.
     */
    public function productsXml(): Response
    {
        $this->ensureFeedEnabled();

        $content = Cache::remember('gttd_products_xml_first_party', $this->cacheTtl, function () {
            return $this->buildProductsXml();
        });

        return response($content, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Return Google Things to Do Options & Pricing XML Feed.
     */
    public function optionsXml(): Response
    {
        $this->ensureFeedEnabled();

        $content = Cache::remember('gttd_options_xml', $this->cacheTtl, function () {
            return $this->buildOptionsXml();
        });

        return response($content, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Return Google Things to Do Operators XML Feed.
     */
    public function operatorsXml(): Response
    {
        $this->ensureFeedEnabled();

        $content = Cache::remember('gttd_operators_xml', $this->cacheTtl, function () {
            return $this->buildOperatorsXml();
        });

        return response($content, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Return Unified Consolidated Google Things to Do XML Feed.
     */
    public function unifiedXml(): Response
    {
        $this->ensureFeedEnabled();

        $content = Cache::remember('gttd_unified_xml_first_party', $this->cacheTtl, function () {
            return $this->buildUnifiedXml();
        });

        return response($content, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Return Google Things to Do REST / JSON Feed.
     */
    public function feedJson(): JsonResponse
    {
        $this->ensureFeedEnabled();

        $data = Cache::remember('gttd_feed_json_first_party', $this->cacheTtl, function () {
            $operator = $this->getOperatorData();

            return [
                'metadata' => [
                    'feed_name' => 'Google Things To Do Catalog Feed',
                    'feed_version' => '1.0',
                    'partner_id' => $operator['partner_id'],
                    'generation_timestamp' => now()->toIso8601String(),
                    'publisher' => $operator['name'],
                    'license' => 'Dubai DET #'.$operator['license_number'],
                ],
                'operator' => $operator,
                'products' => $this->getProductsData($operator),
                'options' => $this->getOptionsData(),
            ];
        });

        return response()->json($data, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Return Official Google Things to Do ext.travel.ttd.proto.feeds.v1.ProductFeed JSON.
     */
    public function protoJson(): JsonResponse
    {
        $this->ensureFeedEnabled();

        $data = Cache::remember('gttd_proto_json_first_party', $this->cacheTtl, function () {
            return $this->buildProtoFeedData();
        });

        return response()->json($data, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Flush all GTTD feed caches.
     */
    public static function flushCache(): void
    {
        Cache::forget('gttd_products_xml_first_party');
        Cache::forget('gttd_options_xml');
        Cache::forget('gttd_operators_xml');
        Cache::forget('gttd_unified_xml_first_party');
        Cache::forget('gttd_feed_json_first_party');
        Cache::forget('gttd_proto_json_first_party');
    }

    /**
     * Ensure the feed is enabled in settings.
     */
    protected function ensureFeedEnabled(): void
    {
        $enabled = Setting::where('setting_key', 'gttd_feed_enabled')->value('setting_value');
        if ($enabled !== null && $enabled === '0') {
            abort(404, 'Google Things To Do feed is currently disabled in Portal Settings.');
        }
    }

    /**
     * Operator metadata.
     */
    public function getOperatorData(): array
    {
        $settings = Setting::pluck('setting_value', 'setting_key');
        $placeId = ($settings['google_place_id'] ?? null) ?: 'ChIJbWsIEIVEdEER4uHEhb2dbcQ';
        $siteName = ($settings['site_name'] ?? null) ?: 'Dunes Discovery Tourism L.L.C.';
        $phone = ($settings['site_phone'] ?? null) ?: '+971 50 245 6056';
        $address = ($settings['site_address'] ?? null) ?: 'Al Fahidi, Bur Dubai, Dubai, United Arab Emirates';
        $postalCode = ($settings['site_postal_code'] ?? null) ?: '00000';
        $cid = ($settings['google_cid'] ?? null) ?: '14154142641213989346';
        $partnerId = ($settings['gttd_partner_id'] ?? null) ?: 'dunes-discovery-tourism';
        $defaultPoiPlaceId = ($settings['gttd_default_poi_place_id'] ?? null) ?: 'ChIJt7e4-c9xdj4R_hY6W5xrqU8';

        return [
            'operator_id' => $placeId,
            'partner_id' => $partnerId,
            'default_poi_place_id' => $defaultPoiPlaceId,
            'name' => $siteName,
            'google_business_profile_name' => $placeId,
            'google_cid' => $cid,
            'phone' => $phone,
            'url' => rtrim(url('/'), '/').'/',
            'address' => [
                'street_address' => $address,
                'locality' => 'Dubai',
                'region' => 'Dubai',
                'country_code' => 'AE',
                'postal_code' => $postalCode,
            ],
            'license_number' => ($settings['company_license_number'] ?? null) ?: '1430583',
        ];
    }

    /**
     * Build Products list.
     */
    public function getProductsData(?array $operator = null): array
    {
        $tours = Tour::where('status', 'active')
            ->with(['category', 'tiers', 'contentItems'])
            ->orderBy('priority', 'asc')
            ->get();

        $operator ??= $this->getOperatorData();
        $defaultPoiPlaceId = $operator['default_poi_place_id'] ?? 'ChIJt7e4-c9xdj4R_hY6W5xrqU8';
        $products = [];
        $reviewStats = Review::publicRatingsForTours($tours->modelKeys());

        foreach ($tours as $tour) {
            $reviews = $reviewStats[$tour->id] ?? null;
            $reviewCount = (int) ($reviews?->review_count ?? 0);

            $poi = $this->resolvePoiForTour($tour, $defaultPoiPlaceId);
            $landingUrl = url('/'.$tour->slug).'?utm_source=google&utm_medium=things_to_do&utm_campaign=gttd_free';

            $imageUrl = resolve_tour_image($tour->hero_image ?: $tour->thumb_image);

            // Format duration
            $isoDuration = $this->toIsoDuration($tour->duration);

            // Clean description
            $desc = strip_tags(resolve_pricing_tokens($tour->short_desc ?: $tour->full_desc ?: $tour->name, $tour));
            $desc = trim(preg_replace('/\s+/', ' ', $desc));

            // Extract positive features / inclusions strictly (never export exclusions or not_allowed rows)
            $features = [];
            if ($tour->contentItems && $tour->contentItems->count() > 0) {
                $positiveItems = $tour->contentItems
                    ->whereIn('type', ['inclusion', 'highlight'])
                    ->sortBy(fn ($ci) => ($ci->type === 'inclusion' ? 0 : 1000) + (int) ($ci->priority ?? 99))
                    ->take(5);
                foreach ($positiveItems as $ci) {
                    if (! empty($ci->title)) {
                        $features[] = strip_tags(resolve_pricing_tokens($ci->title, $tour));
                    }
                }
            }
            if (empty($features)) {
                $features = [
                    'Professional Licensed Safari Guide & Driver',
                    'Comfortable 4x4 Air-Conditioned Vehicle Pickup',
                    'Dune Bashing & Desert Photographic Opportunities',
                    'Instant Booking Confirmation & 24/7 Concierge Support',
                ];
            }

            // Nested options for product
            $nestedOptions = [];
            if ($tour->tiers && $tour->tiers->count() > 0) {
                foreach ($tour->tiers as $tier) {
                    $priceNum = (float) ($tier->pivot->price ?? 0);
                    $oldPriceNum = (float) ($tier->pivot->old_price ?? 0);
                    $tierSlug = $tier->slug ?? (string) $tier->id;
                    $optBookingUrl = url('/'.$tour->slug).'?tier='.$tierSlug.'&utm_source=google&utm_medium=things_to_do&utm_campaign=gttd_free';

                    $nestedOptions[] = [
                        'option_id' => 'dunes-opt-'.$tour->id.'-'.$tier->id,
                        'title' => $tour->name.' - '.($tier->display_name ?: $tier->name),
                        'tier_slug' => $tierSlug,
                        'currency' => 'AED',
                        'amount' => number_format($priceNum, 2, '.', ''),
                        'price_micros' => $this->toMicros($priceNum),
                        'original_amount' => $oldPriceNum > $priceNum ? number_format($oldPriceNum, 2, '.', '') : null,
                        'original_price_micros' => $oldPriceNum > $priceNum ? $this->toMicros($oldPriceNum) : null,
                        'landing_page_url' => $optBookingUrl,
                    ];
                }
            }

            $products[] = [
                'product_id' => 'dunes-tour-'.$tour->id,
                'operator_id' => $operator['operator_id'],
                'title' => $tour->name,
                'description' => $desc,
                'landing_page_url' => $landingUrl,
                'inventory_type' => 'EXPERIENCE',
                'category' => $tour->category?->name ?? 'Desert Safari',
                'duration' => $isoDuration,
                'duration_human' => $tour->duration ?: '6 Hours',
                'ratings' => [
                    'average_rating' => $reviewCount > 0 ? round($reviews->rating, 1) : null,
                    'rating_count' => $reviewCount,
                ],
                'location' => [
                    'poi_place_id' => $poi['place_id'],
                    'poi_name' => $poi['name'],
                    'latitude' => $poi['lat'],
                    'longitude' => $poi['lng'],
                    'locality' => $poi['locality'] ?? 'Dubai',
                    'country_code' => $poi['country_code'] ?? 'AE',
                ],
                'media' => [
                    'image_url' => $imageUrl,
                ],
                'features' => $features,
                'options' => $nestedOptions,
                'is_bestseller' => (bool) $tour->is_bestseller,
                'is_featured' => (bool) $tour->is_featured,
            ];
        }

        return $products;
    }

    /**
     * Build Options & Pricing list.
     */
    public function getOptionsData(): array
    {
        $tours = Tour::where('status', 'active')
            ->with(['tiers'])
            ->orderBy('priority', 'asc')
            ->get();

        $options = [];

        foreach ($tours as $tour) {
            $productId = 'dunes-tour-'.$tour->id;
            $tourUrl = url('/'.$tour->slug);

            if ($tour->tiers && $tour->tiers->count() > 0) {
                foreach ($tour->tiers as $tier) {
                    $priceNum = (float) ($tier->pivot->price ?? 0);
                    $oldPriceNum = (float) ($tier->pivot->old_price ?? 0);
                    $tierSlug = $tier->slug ?? (string) $tier->id;
                    $bookingUrl = $tourUrl.'?tier='.$tierSlug.'&utm_source=google&utm_medium=things_to_do&utm_campaign=gttd_free';

                    $options[] = [
                        'option_id' => 'dunes-opt-'.$tour->id.'-'.$tier->id,
                        'product_id' => $productId,
                        'title' => $tour->name.' - '.($tier->display_name ?: $tier->name),
                        'tier_slug' => $tierSlug,
                        'currency' => 'AED',
                        'amount' => number_format($priceNum, 2, '.', ''),
                        'price_micros' => $this->toMicros($priceNum),
                        'original_amount' => $oldPriceNum > $priceNum ? number_format($oldPriceNum, 2, '.', '') : null,
                        'original_price_micros' => $oldPriceNum > $priceNum ? $this->toMicros($oldPriceNum) : null,
                        'landing_page_url' => $bookingUrl,
                        'taxes_and_fees_included' => true,
                        'cancellation_policy' => [
                            'has_free_cancellation' => true,
                            'free_cancellation_hours' => 24,
                            'refund_percent' => 100,
                            'description' => 'Free cancellation up to 24 hours before tour start for 100% full refund.',
                        ],
                        'fulfillment_type' => 'FULFILLMENT_TYPE_MOBILE_TICKET',
                        'instant_confirmation' => true,
                        'supported_languages' => ['en', 'ar', 'ru', 'es', 'it'],
                    ];
                }
            } else {
                // Fallback option if no tiers attached
                $bookingUrl = $tourUrl.'?utm_source=google&utm_medium=things_to_do&utm_campaign=gttd_free';
                $options[] = [
                    'option_id' => 'dunes-opt-'.$tour->id.'-default',
                    'product_id' => $productId,
                    'title' => $tour->name.' - Standard Ticket',
                    'tier_slug' => 'standard',
                    'currency' => 'AED',
                    'amount' => '99.00',
                    'price_micros' => 99000000,
                    'original_amount' => '150.00',
                    'original_price_micros' => 150000000,
                    'landing_page_url' => $bookingUrl,
                    'taxes_and_fees_included' => true,
                    'cancellation_policy' => [
                        'has_free_cancellation' => true,
                        'free_cancellation_hours' => 24,
                        'refund_percent' => 100,
                        'description' => 'Free cancellation up to 24 hours before tour start for 100% full refund.',
                    ],
                    'fulfillment_type' => 'FULFILLMENT_TYPE_MOBILE_TICKET',
                    'instant_confirmation' => true,
                    'supported_languages' => ['en', 'ar', 'ru', 'es', 'it'],
                ];
            }
        }

        return $options;
    }

    /**
     * Build Google Things To Do ext.travel.ttd.proto.feeds.v1.ProductFeed structure.
     */
    public function buildProtoFeedData(): array
    {
        $tours = Tour::where('status', 'active')
            ->with(['category', 'tiers', 'contentItems'])
            ->orderBy('priority', 'asc')
            ->get();

        $operator = $this->getOperatorData();
        $defaultPoiPlaceId = $operator['default_poi_place_id'] ?? 'ChIJt7e4-c9xdj4R_hY6W5xrqU8';
        $products = [];
        $reviewStats = Review::publicRatingsForTours($tours->modelKeys());

        foreach ($tours as $tour) {
            $reviews = $reviewStats[$tour->id] ?? null;
            $reviewCount = (int) ($reviews?->review_count ?? 0);

            $poi = $this->resolvePoiForTour($tour, $defaultPoiPlaceId);
            $landingUrl = url('/'.$tour->slug).'?utm_source=google&utm_medium=things_to_do&utm_campaign=gttd_free';

            $imageUrl = resolve_tour_image($tour->hero_image ?: $tour->thumb_image);

            $isoDuration = $this->toIsoDuration($tour->duration);

            $desc = strip_tags($tour->short_desc ?: $tour->full_desc ?: $tour->name);
            $desc = trim(preg_replace('/\s+/', ' ', $desc));

            // Extract positive features strictly (never export exclusions or not_allowed rows)
            $features = [];
            if ($tour->contentItems && $tour->contentItems->count() > 0) {
                $positiveItems = $tour->contentItems
                    ->whereIn('type', ['inclusion', 'highlight'])
                    ->sortBy(fn ($ci) => ($ci->type === 'inclusion' ? 0 : 1000) + (int) ($ci->priority ?? 99))
                    ->take(6);
                foreach ($positiveItems as $ci) {
                    if (! empty($ci->title)) {
                        $features[] = ['text' => strip_tags($ci->title)];
                    }
                }
            }
            if (empty($features)) {
                $features = [
                    ['text' => 'Professional Licensed Safari Guide & Driver'],
                    ['text' => 'Comfortable 4x4 Air-Conditioned Vehicle Pickup'],
                    ['text' => 'Dune Bashing & Desert Photographic Opportunities'],
                    ['text' => 'Instant Booking Confirmation & 24/7 Concierge Support'],
                ];
            }

            // Options list
            $protoOptions = [];
            if ($tour->tiers && $tour->tiers->count() > 0) {
                foreach ($tour->tiers as $tier) {
                    $priceNum = (float) ($tier->pivot->price ?? 0);
                    $oldPriceNum = (float) ($tier->pivot->old_price ?? 0);
                    $tierSlug = $tier->slug ?? (string) $tier->id;
                    $bookingUrl = url('/'.$tour->slug).'?tier='.$tierSlug.'&utm_source=google&utm_medium=things_to_do&utm_campaign=gttd_free';

                    $cents = (int) round($priceNum * 100);
                    $priceUnits = intdiv($cents, 100);
                    $priceNanos = ($cents % 100) * 10000000;

                    $priceOption = [
                        'price' => [
                            'currency_code' => 'AED',
                            'units' => $priceUnits,
                            'nanos' => $priceNanos,
                        ],
                        'fees_and_taxes' => [
                            'included' => true,
                            'tax_description' => 'Includes 5% UAE VAT and all local tourism municipality fees',
                        ],
                    ];

                    if ($oldPriceNum > $priceNum) {
                        $oldCents = (int) round($oldPriceNum * 100);
                        $oldUnits = intdiv($oldCents, 100);
                        $oldNanos = ($oldCents % 100) * 10000000;
                        $priceOption['original_price'] = [
                            'currency_code' => 'AED',
                            'units' => $oldUnits,
                            'nanos' => $oldNanos,
                        ];
                    }

                    $protoOptions[] = [
                        'option_id' => 'dunes-opt-'.$tour->id.'-'.$tier->id,
                        'title' => $tour->name.' - '.($tier->display_name ?: $tier->name),
                        'landing_page_list' => [
                            'landing_pages' => [
                                [
                                    'url' => $bookingUrl,
                                ],
                            ],
                        ],
                        'price_options' => [
                            $priceOption,
                        ],
                        'cancellation_policy' => [
                            'refund_conditions' => [
                                [
                                    'refund_percent' => 100,
                                    'time_before_start' => 'P1D',
                                ],
                            ],
                        ],
                        'fulfillment_type' => 'FULFILLMENT_TYPE_MOBILE_TICKET',
                        'instant_confirmation' => true,
                        'language_codes' => ['en', 'ar', 'ru', 'es', 'it'],
                    ];
                }
            } else {
                $bookingUrl = url('/'.$tour->slug).'?utm_source=google&utm_medium=things_to_do&utm_campaign=gttd_free';
                $protoOptions[] = [
                    'option_id' => 'dunes-opt-'.$tour->id.'-default',
                    'title' => $tour->name.' - Standard Experience',
                    'landing_page_list' => [
                        'landing_pages' => [
                            [
                                'url' => $bookingUrl,
                            ],
                        ],
                    ],
                    'price_options' => [
                        [
                            'price' => [
                                'currency_code' => 'AED',
                                'units' => 99,
                                'nanos' => 0,
                            ],
                            'original_price' => [
                                'currency_code' => 'AED',
                                'units' => 150,
                                'nanos' => 0,
                            ],
                            'fees_and_taxes' => [
                                'included' => true,
                                'tax_description' => 'Includes 5% UAE VAT and all local tourism municipality fees',
                            ],
                        ],
                    ],
                    'cancellation_policy' => [
                        'refund_conditions' => [
                            [
                                'refund_percent' => 100,
                                'time_before_start' => 'P1D',
                            ],
                        ],
                    ],
                    'fulfillment_type' => 'FULFILLMENT_TYPE_MOBILE_TICKET',
                    'instant_confirmation' => true,
                    'language_codes' => ['en', 'ar', 'ru', 'es', 'it'],
                ];
            }

            $products[] = [
                'product_id' => 'dunes-tour-'.$tour->id,
                'operator' => [
                    'name' => $operator['name'],
                    'google_business_profile_name' => $operator['google_business_profile_name'],
                    'phone_number' => $operator['phone'],
                    'url' => $operator['url'],
                ],
                'title' => $tour->name,
                'description' => $desc,
                'inventory_types' => [
                    'INVENTORY_TYPE_EXPERIENCE',
                    'INVENTORY_TYPE_OFFICIAL',
                ],
                'category' => $tour->category?->name ?? 'Desert Safari',
                'landing_page_list' => [
                    'landing_pages' => [
                        [
                            'url' => $landingUrl,
                            'tag' => 'official',
                        ],
                    ],
                ],
                'rating' => $reviewCount > 0
                    ? ['average_value' => round($reviews->rating, 1), 'rating_count' => $reviewCount]
                    : ['rating_count' => 0],
                'media' => [
                    [
                        'url' => $imageUrl,
                    ],
                ],
                'features' => $features,
                'duration' => $isoDuration,
                'related_locations' => [
                    [
                        'relation_type' => 'RELATION_TYPE_ADMISSION_TICKET_LOCATION',
                        'location' => [
                            'place_info' => [
                                'place_id' => $poi['place_id'],
                                'name' => $poi['name'],
                                'lat_lng' => [
                                    'latitude' => $poi['lat'],
                                    'longitude' => $poi['lng'],
                                ],
                            ],
                        ],
                    ],
                ],
                'options' => $protoOptions,
            ];
        }

        return [
            'feed_metadata' => [
                'feed_name' => 'ext.travel.ttd.proto.feeds.v1.ProductFeed',
                'partner_id' => $operator['partner_id'],
                'nonce' => uniqid('gttd_prod_', true),
                'timestamp' => now()->toIso8601String(),
                'publisher' => $operator['name'],
                'license' => 'Dubai DET #'.$operator['license_number'],
            ],
            'products' => $products,
        ];
    }

    /**
     * Resolve Point of Interest for a given tour.
     */
    public function resolvePoiForTour(Tour $tour, ?string $defaultPoiPlaceId = null): array
    {
        $slug = strtolower($tour->slug);
        $cat = strtolower($tour->category?->name ?? '');
        $defaultPlaceId = $defaultPoiPlaceId ?: (Setting::where('setting_key', 'gttd_default_poi_place_id')->value('setting_value') ?: 'ChIJt7e4-c9xdj4R_hY6W5xrqU8');

        // 1. Abu Dhabi City Tour
        if (str_contains($slug, 'abu-dhabi')) {
            return [
                'name' => 'Sheikh Zayed Grand Mosque, Abu Dhabi',
                'place_id' => 'ChIJUz3K_qV3Xj4R-3qZ7i6F0tY',
                'lat' => 24.4128,
                'lng' => 54.4750,
                'locality' => 'Abu Dhabi',
                'country_code' => 'AE',
            ];
        }

        // 2. Quad Biking Arena (Big Red Sand Dune / Al Badayer)
        if (str_contains($slug, 'quad')) {
            return [
                'name' => 'Big Red Sand Dune (Al Badayer Quad Grounds)',
                'place_id' => 'ChIJy2N8h6Ptdj4R2fP4-dJ7e6M',
                'lat' => 24.9606,
                'lng' => 55.7289,
                'locality' => 'Dubai',
                'country_code' => 'AE',
            ];
        }

        // 3. Dune Buggy Staging Grounds
        if (str_contains($slug, 'buggy')) {
            return [
                'name' => 'Lahbab High Red Dunes Buggy Arena',
                'place_id' => 'ChIJt7e4-c9xdj4R_hY6W5xrqU8',
                'lat' => 24.9754,
                'lng' => 55.5928,
                'locality' => 'Dubai',
                'country_code' => 'AE',
            ];
        }

        // 4. Water Sports / Dhow Cruise / Marina
        if (str_contains($slug, 'dhow') || str_contains($slug, 'cruise') || str_contains($slug, 'marina') || str_contains($cat, 'cruise')) {
            return [
                'name' => 'Dubai Marina Yacht Club & Canal',
                'place_id' => 'ChIJY3Y7ZvhDXz4RcKk7a-JqY6U',
                'lat' => 25.0805,
                'lng' => 55.1403,
                'locality' => 'Dubai',
                'country_code' => 'AE',
            ];
        }

        // 5. City Tours / Downtown Dubai / Burj Khalifa
        if (str_contains($slug, 'city') || str_contains($slug, 'burj') || str_contains($cat, 'city')) {
            return [
                'name' => 'Downtown Dubai & Burj Khalifa',
                'place_id' => 'ChIJv_Q67d5DXz4R3M_4y_iN8t8',
                'lat' => 25.1972,
                'lng' => 55.2744,
                'locality' => 'Dubai',
                'country_code' => 'AE',
            ];
        }

        // 6. Al Marmoom Desert Conservation Reserve
        if (str_contains($slug, 'marmoom') || str_contains($slug, 'conservation')) {
            return [
                'name' => 'Al Marmoom Desert Conservation Reserve',
                'place_id' => 'ChIJY8o_Z0mldj4RsJ1b9YJ-P7Q',
                'lat' => 24.8789,
                'lng' => 55.3370,
                'locality' => 'Dubai',
                'country_code' => 'AE',
            ];
        }

        // 7. Overnight Desert Safari
        if (str_contains($slug, 'overnight')) {
            return [
                'name' => 'Lahbab Desert Conservation Camp & Stargazing',
                'place_id' => $defaultPlaceId,
                'lat' => 24.9754,
                'lng' => 55.5928,
                'locality' => 'Dubai',
                'country_code' => 'AE',
            ];
        }

        // 8. Default: Lahbab Red Dunes Dubai (Primary Safari Location)
        return [
            'name' => 'Lahbab Red Dunes Desert Dubai',
            'place_id' => $defaultPlaceId,
            'lat' => 24.9754,
            'lng' => 55.5928,
            'locality' => 'Dubai',
            'country_code' => 'AE',
        ];
    }

    /**
     * Convert human duration to ISO 8601 duration (e.g. PT6H, PT45M).
     */
    public function toIsoDuration(?string $duration): string
    {
        if (empty($duration)) {
            return 'PT6H';
        }
        if (preg_match('/(\d+)\s*(hour|hr|h)/i', $duration, $m)) {
            return 'PT'.$m[1].'H';
        }
        if (preg_match('/(\d+)\s*(minute|min|m)/i', $duration, $m)) {
            return 'PT'.$m[1].'M';
        }
        if (stripos($duration, 'full day') !== false) {
            return 'PT10H';
        }
        if (stripos($duration, 'overnight') !== false) {
            return 'PT18H';
        }

        return 'PT6H';
    }

    /**
     * Build Products XML string.
     */
    protected function buildProductsXml(): string
    {
        $op = $this->getOperatorData();
        $products = $this->getProductsData($op);
        $now = now()->toIso8601String();
        $partnerId = $this->escapeXml($op['partner_id']);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<feed xmlns="http://www.google.com/schemas/things-to-do/1.0">'."\n";
        $xml .= "  <metadata>\n";
        $xml .= "    <processing_instruction>PROCESS_ALL</processing_instruction>\n";
        $xml .= "    <partner_id>{$partnerId}</partner_id>\n";
        $xml .= "    <generation_timestamp>{$now}</generation_timestamp>\n";
        $xml .= "  </metadata>\n";
        $xml .= "  <products>\n";

        foreach ($products as $p) {
            $productId = $this->escapeXml($p['product_id']);
            $operatorId = $this->escapeXml($p['operator_id']);
            $inventoryType = $this->escapeXml($p['inventory_type']);
            $title = $this->escapeXml($p['title']);
            $desc = $this->escapeXml($p['description']);
            $url = $this->escapeXml($p['landing_page_url']);
            $duration = $this->escapeXml($p['duration']);
            $placeId = $this->escapeXml($p['location']['poi_place_id']);
            $locality = $this->escapeXml($p['location']['locality']);
            $countryCode = $this->escapeXml($p['location']['country_code']);
            $img = $this->escapeXml($p['media']['image_url']);
            $cat = $this->escapeXml($p['category']);

            $xml .= "    <product>\n";
            $xml .= "      <product_id>{$productId}</product_id>\n";
            $xml .= "      <operator_id>{$operatorId}</operator_id>\n";
            $xml .= "      <inventory_types>\n";
            $xml .= "        <inventory_type>{$inventoryType}</inventory_type>\n";
            $xml .= "        <inventory_type>OFFICIAL</inventory_type>\n";
            $xml .= "      </inventory_types>\n";
            $xml .= "      <title lang=\"en\">{$title}</title>\n";
            $xml .= "      <description lang=\"en\">{$desc}</description>\n";
            $xml .= "      <category>{$cat}</category>\n";
            $xml .= "      <landing_page_url>{$url}</landing_page_url>\n";
            $xml .= "      <duration>{$duration}</duration>\n";
            if ($p['ratings']['rating_count'] > 0) {
                $xml .= "      <ratings>\n";
                $xml .= "        <average_rating>{$p['ratings']['average_rating']}</average_rating>\n";
                $xml .= "        <rating_count>{$p['ratings']['rating_count']}</rating_count>\n";
                $xml .= "      </ratings>\n";
            }
            $xml .= "      <location>\n";
            $xml .= "        <place_id>{$placeId}</place_id>\n";
            $xml .= "        <lat_lng>\n";
            $xml .= "          <latitude>{$p['location']['latitude']}</latitude>\n";
            $xml .= "          <longitude>{$p['location']['longitude']}</longitude>\n";
            $xml .= "        </lat_lng>\n";
            $xml .= "        <locality>{$locality}</locality>\n";
            $xml .= "        <country_code>{$countryCode}</country_code>\n";
            $xml .= "      </location>\n";
            $xml .= "      <media>\n";
            $xml .= "        <image>\n";
            $xml .= "          <url>{$img}</url>\n";
            $xml .= "        </image>\n";
            $xml .= "      </media>\n";
            $xml .= "      <features>\n";
            foreach ($p['features'] as $f) {
                $fEsc = $this->escapeXml($f);
                $xml .= "        <feature>{$fEsc}</feature>\n";
            }
            $xml .= "      </features>\n";
            $xml .= "      <cancellation_policy>\n";
            $xml .= "        <free_cancellation_hours>24</free_cancellation_hours>\n";
            $xml .= "      </cancellation_policy>\n";
            $xml .= "      <fulfillment>\n";
            $xml .= "        <fulfillment_type>FULFILLMENT_TYPE_MOBILE_TICKET</fulfillment_type>\n";
            $xml .= "        <instant_confirmation>true</instant_confirmation>\n";
            $xml .= "      </fulfillment>\n";
            $xml .= "      <official_site_partner>true</official_site_partner>\n";
            $xml .= "    </product>\n";
        }

        $xml .= "  </products>\n";
        $xml .= '</feed>';

        return $xml;
    }

    /**
     * Build Options XML string.
     */
    protected function buildOptionsXml(): string
    {
        $op = $this->getOperatorData();
        $options = $this->getOptionsData();
        $now = now()->toIso8601String();
        $partnerId = $this->escapeXml($op['partner_id']);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<feed xmlns="http://www.google.com/schemas/things-to-do/1.0">'."\n";
        $xml .= "  <metadata>\n";
        $xml .= "    <processing_instruction>PROCESS_ALL</processing_instruction>\n";
        $xml .= "    <partner_id>{$partnerId}</partner_id>\n";
        $xml .= "    <generation_timestamp>{$now}</generation_timestamp>\n";
        $xml .= "  </metadata>\n";
        $xml .= "  <options>\n";

        foreach ($options as $opt) {
            $optionId = $this->escapeXml($opt['option_id']);
            $productId = $this->escapeXml($opt['product_id']);
            $currency = $this->escapeXml($opt['currency']);
            $title = $this->escapeXml($opt['title']);
            $url = $this->escapeXml($opt['landing_page_url']);

            $xml .= "    <option>\n";
            $xml .= "      <option_id>{$optionId}</option_id>\n";
            $xml .= "      <product_id>{$productId}</product_id>\n";
            $xml .= "      <title lang=\"en\">{$title}</title>\n";
            $xml .= "      <pricing>\n";
            $xml .= "        <currency>{$currency}</currency>\n";
            $xml .= "        <price_micros>{$opt['price_micros']}</price_micros>\n";
            $xml .= "        <amount>{$opt['amount']}</amount>\n";
            if (! empty($opt['original_amount'])) {
                $xml .= "        <original_amount>{$opt['original_amount']}</original_amount>\n";
                $xml .= "        <original_price_micros>{$opt['original_price_micros']}</original_price_micros>\n";
            }
            $xml .= "        <taxes_and_fees_included>true</taxes_and_fees_included>\n";
            $xml .= "      </pricing>\n";
            $xml .= "      <cancellation_policy>\n";
            $xml .= "        <free_cancellation_hours>24</free_cancellation_hours>\n";
            $xml .= "        <refund_percent>100</refund_percent>\n";
            $xml .= "      </cancellation_policy>\n";
            $xml .= "      <fulfillment>\n";
            $xml .= "        <fulfillment_type>FULFILLMENT_TYPE_MOBILE_TICKET</fulfillment_type>\n";
            $xml .= "        <instant_confirmation>true</instant_confirmation>\n";
            $xml .= "      </fulfillment>\n";
            $xml .= "      <supported_languages>\n";
            $xml .= "        <language>en</language>\n";
            $xml .= "        <language>ar</language>\n";
            $xml .= "        <language>ru</language>\n";
            $xml .= "        <language>es</language>\n";
            $xml .= "        <language>it</language>\n";
            $xml .= "      </supported_languages>\n";
            $xml .= "      <landing_page_url>{$url}</landing_page_url>\n";
            $xml .= "    </option>\n";
        }

        $xml .= "  </options>\n";
        $xml .= '</feed>';

        return $xml;
    }

    /**
     * Build Operators XML string.
     */
    protected function buildOperatorsXml(): string
    {
        $op = $this->getOperatorData();
        $now = now()->toIso8601String();

        $partnerId = $this->escapeXml($op['partner_id']);
        $operatorId = $this->escapeXml($op['operator_id']);
        $gbpName = $this->escapeXml($op['google_business_profile_name']);
        $name = $this->escapeXml($op['name']);
        $phone = $this->escapeXml($op['phone']);
        $url = $this->escapeXml($op['url']);
        $street = $this->escapeXml($op['address']['street_address']);
        $locality = $this->escapeXml($op['address']['locality']);
        $region = $this->escapeXml($op['address']['region']);
        $country = $this->escapeXml($op['address']['country_code']);
        $postal = $this->escapeXml($op['address']['postal_code']);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<feed xmlns="http://www.google.com/schemas/things-to-do/1.0">'."\n";
        $xml .= "  <metadata>\n";
        $xml .= "    <processing_instruction>PROCESS_ALL</processing_instruction>\n";
        $xml .= "    <partner_id>{$partnerId}</partner_id>\n";
        $xml .= "    <generation_timestamp>{$now}</generation_timestamp>\n";
        $xml .= "  </metadata>\n";
        $xml .= "  <operators>\n";
        $xml .= "    <operator>\n";
        $xml .= "      <operator_id>{$operatorId}</operator_id>\n";
        $xml .= "      <name>{$name}</name>\n";
        $xml .= "      <google_business_profile_name>{$gbpName}</google_business_profile_name>\n";
        $xml .= "      <phone>{$phone}</phone>\n";
        $xml .= "      <url>{$url}</url>\n";
        $xml .= "      <address>\n";
        $xml .= "        <street_address>{$street}</street_address>\n";
        $xml .= "        <locality>{$locality}</locality>\n";
        $xml .= "        <region>{$region}</region>\n";
        $xml .= "        <country_code>{$country}</country_code>\n";
        $xml .= "        <postal_code>{$postal}</postal_code>\n";
        $xml .= "      </address>\n";
        $xml .= "    </operator>\n";
        $xml .= "  </operators>\n";
        $xml .= '</feed>';

        return $xml;
    }

    /**
     * Build Unified Consolidated XML string.
     */
    protected function buildUnifiedXml(): string
    {
        $now = now()->toIso8601String();
        $op = $this->getOperatorData();
        $products = $this->getProductsData($op);
        $options = $this->getOptionsData();

        $partnerId = $this->escapeXml($op['partner_id']);
        $operatorId = $this->escapeXml($op['operator_id']);
        $gbpName = $this->escapeXml($op['google_business_profile_name']);
        $name = $this->escapeXml($op['name']);
        $phone = $this->escapeXml($op['phone']);
        $url = $this->escapeXml($op['url']);
        $street = $this->escapeXml($op['address']['street_address']);
        $locality = $this->escapeXml($op['address']['locality']);
        $region = $this->escapeXml($op['address']['region']);
        $country = $this->escapeXml($op['address']['country_code']);
        $postal = $this->escapeXml($op['address']['postal_code']);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<feed xmlns="http://www.google.com/schemas/things-to-do/1.0">'."\n";
        $xml .= "  <metadata>\n";
        $xml .= "    <processing_instruction>PROCESS_ALL</processing_instruction>\n";
        $xml .= "    <partner_id>{$partnerId}</partner_id>\n";
        $xml .= "    <generation_timestamp>{$now}</generation_timestamp>\n";
        $xml .= "  </metadata>\n";

        // Operators block
        $xml .= "  <operators>\n";
        $xml .= "    <operator>\n";
        $xml .= "      <operator_id>{$operatorId}</operator_id>\n";
        $xml .= "      <name>{$name}</name>\n";
        $xml .= "      <google_business_profile_name>{$gbpName}</google_business_profile_name>\n";
        $xml .= "      <phone>{$phone}</phone>\n";
        $xml .= "      <url>{$url}</url>\n";
        $xml .= "      <address>\n";
        $xml .= "        <street_address>{$street}</street_address>\n";
        $xml .= "        <locality>{$locality}</locality>\n";
        $xml .= "        <region>{$region}</region>\n";
        $xml .= "        <country_code>{$country}</country_code>\n";
        $xml .= "        <postal_code>{$postal}</postal_code>\n";
        $xml .= "      </address>\n";
        $xml .= "    </operator>\n";
        $xml .= "  </operators>\n";

        // Products block
        $xml .= "  <products>\n";
        foreach ($products as $p) {
            $productId = $this->escapeXml($p['product_id']);
            $pOperatorId = $this->escapeXml($p['operator_id']);
            $inventoryType = $this->escapeXml($p['inventory_type']);
            $title = $this->escapeXml($p['title']);
            $desc = $this->escapeXml($p['description']);
            $pUrl = $this->escapeXml($p['landing_page_url']);
            $duration = $this->escapeXml($p['duration']);
            $placeId = $this->escapeXml($p['location']['poi_place_id']);
            $pLocality = $this->escapeXml($p['location']['locality']);
            $pCountry = $this->escapeXml($p['location']['country_code']);
            $img = $this->escapeXml($p['media']['image_url']);
            $cat = $this->escapeXml($p['category']);

            $xml .= "    <product>\n";
            $xml .= "      <product_id>{$productId}</product_id>\n";
            $xml .= "      <operator_id>{$pOperatorId}</operator_id>\n";
            $xml .= "      <inventory_types>\n";
            $xml .= "        <inventory_type>{$inventoryType}</inventory_type>\n";
            $xml .= "        <inventory_type>OFFICIAL</inventory_type>\n";
            $xml .= "      </inventory_types>\n";
            $xml .= "      <title lang=\"en\">{$title}</title>\n";
            $xml .= "      <description lang=\"en\">{$desc}</description>\n";
            $xml .= "      <category>{$cat}</category>\n";
            $xml .= "      <landing_page_url>{$pUrl}</landing_page_url>\n";
            $xml .= "      <duration>{$duration}</duration>\n";
            if ($p['ratings']['rating_count'] > 0) {
                $xml .= "      <ratings>\n";
                $xml .= "        <average_rating>{$p['ratings']['average_rating']}</average_rating>\n";
                $xml .= "        <rating_count>{$p['ratings']['rating_count']}</rating_count>\n";
                $xml .= "      </ratings>\n";
            }
            $xml .= "      <location>\n";
            $xml .= "        <place_id>{$placeId}</place_id>\n";
            $xml .= "        <lat_lng>\n";
            $xml .= "          <latitude>{$p['location']['latitude']}</latitude>\n";
            $xml .= "          <longitude>{$p['location']['longitude']}</longitude>\n";
            $xml .= "        </lat_lng>\n";
            $xml .= "        <locality>{$pLocality}</locality>\n";
            $xml .= "        <country_code>{$pCountry}</country_code>\n";
            $xml .= "      </location>\n";
            $xml .= "      <media>\n";
            $xml .= "        <image>\n";
            $xml .= "          <url>{$img}</url>\n";
            $xml .= "        </image>\n";
            $xml .= "      </media>\n";
            $xml .= "      <features>\n";
            foreach ($p['features'] as $f) {
                $fEsc = $this->escapeXml($f);
                $xml .= "        <feature>{$fEsc}</feature>\n";
            }
            $xml .= "      </features>\n";
            $xml .= "      <cancellation_policy>\n";
            $xml .= "        <free_cancellation_hours>24</free_cancellation_hours>\n";
            $xml .= "      </cancellation_policy>\n";
            $xml .= "      <fulfillment>\n";
            $xml .= "        <fulfillment_type>FULFILLMENT_TYPE_MOBILE_TICKET</fulfillment_type>\n";
            $xml .= "        <instant_confirmation>true</instant_confirmation>\n";
            $xml .= "      </fulfillment>\n";
            $xml .= "      <official_site_partner>true</official_site_partner>\n";
            $xml .= "    </product>\n";
        }
        $xml .= "  </products>\n";

        // Options block
        $xml .= "  <options>\n";
        foreach ($options as $opt) {
            $optionId = $this->escapeXml($opt['option_id']);
            $optProductId = $this->escapeXml($opt['product_id']);
            $optCurrency = $this->escapeXml($opt['currency']);
            $optTitle = $this->escapeXml($opt['title']);
            $optUrl = $this->escapeXml($opt['landing_page_url']);

            $xml .= "    <option>\n";
            $xml .= "      <option_id>{$optionId}</option_id>\n";
            $xml .= "      <product_id>{$optProductId}</product_id>\n";
            $xml .= "      <title lang=\"en\">{$optTitle}</title>\n";
            $xml .= "      <pricing>\n";
            $xml .= "        <currency>{$optCurrency}</currency>\n";
            $xml .= "        <price_micros>{$opt['price_micros']}</price_micros>\n";
            $xml .= "        <amount>{$opt['amount']}</amount>\n";
            if (! empty($opt['original_amount'])) {
                $xml .= "        <original_amount>{$opt['original_amount']}</original_amount>\n";
                $xml .= "        <original_price_micros>{$opt['original_price_micros']}</original_price_micros>\n";
            }
            $xml .= "        <taxes_and_fees_included>true</taxes_and_fees_included>\n";
            $xml .= "      </pricing>\n";
            $xml .= "      <cancellation_policy>\n";
            $xml .= "        <free_cancellation_hours>24</free_cancellation_hours>\n";
            $xml .= "        <refund_percent>100</refund_percent>\n";
            $xml .= "      </cancellation_policy>\n";
            $xml .= "      <fulfillment>\n";
            $xml .= "        <fulfillment_type>FULFILLMENT_TYPE_MOBILE_TICKET</fulfillment_type>\n";
            $xml .= "        <instant_confirmation>true</instant_confirmation>\n";
            $xml .= "      </fulfillment>\n";
            $xml .= "      <supported_languages>\n";
            $xml .= "        <language>en</language>\n";
            $xml .= "        <language>ar</language>\n";
            $xml .= "        <language>ru</language>\n";
            $xml .= "        <language>es</language>\n";
            $xml .= "        <language>it</language>\n";
            $xml .= "      </supported_languages>\n";
            $xml .= "      <landing_page_url>{$optUrl}</landing_page_url>\n";
            $xml .= "    </option>\n";
        }
        $xml .= "  </options>\n";

        $xml .= '</feed>';

        return $xml;
    }

    /**
     * Escape XML special characters.
     */
    protected function escapeXml(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * Convert float amount to exact micro-units (1 AED = 1,000,000 micros).
     */
    protected function toMicros(float $amount): int
    {
        if (function_exists('bcmul')) {
            return (int) bcmul(number_format($amount, 2, '.', ''), '1000000', 0);
        }

        return (int) round($amount * 1000000);
    }
}
