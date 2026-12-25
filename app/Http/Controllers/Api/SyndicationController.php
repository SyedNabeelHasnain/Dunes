<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Models\Setting;
use App\Models\Tour;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SyndicationController extends Controller
{
    /**
     * Cache TTL in seconds (30 minutes).
     */
    protected int $cacheTtl = 1800;

    /**
     * Return public JSON syndication feed of active tours.
     */
    public function tours(Request $request): JsonResponse
    {
        $category = trim((string) $request->input('category', ''));
        $slug = trim((string) $request->input('tour', $request->input('slug', '')));
        $partnerId = trim((string) $request->input('partner_id', $request->input('partner', '')));
        $limit = $request->filled('limit') ? max(1, min(50, (int) $request->input('limit'))) : 0;

        // Exclude partner_id from cache key so arbitrary partner strings cannot flood cache storage
        $cacheKey = 'syndication_current_tours_'.md5("{$category}_{$slug}_{$limit}");

        $data = Cache::remember($cacheKey, $this->cacheTtl, function () use ($category, $slug, $limit) {
            return $this->buildSyndicationPayload($category, $slug, '', $limit);
        });

        if ($partnerId !== '' && ! empty($data['tours']) && is_array($data['tours'])) {
            foreach ($data['tours'] as &$item) {
                $baseTourUrl = $item['url'] ?? url('/'.($item['slug'] ?? ''));
                $item['booking_url'] = $baseTourUrl.'?'.http_build_query([
                    'utm_source' => $partnerId,
                    'utm_medium' => 'syndication_api',
                    'utm_campaign' => 'partner_'.($item['slug'] ?? 'tour'),
                ]);
            }
            unset($item);
        }

        return response()->json($data, 200, [
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type, Authorization, X-Requested-With',
            'Cache-Control' => 'public, max-age=1800',
        ]);
    }

    /**
     * Build the syndication dataset.
     */
    protected function buildSyndicationPayload(string $categoryFilter, string $slugFilter, string $partnerId = '', int $limit = 0): array
    {
        try {
            $settings = Setting::pluck('setting_value', 'setting_key')->all();
        } catch (\Throwable $e) {
            $settings = [];
        }

        $phone = $settings['site_phone'] ?? '+971 50 245 6056';
        $whatsapp = $settings['site_whatsapp'] ?? '971502456056';
        $license = $settings['company_license_number'] ?? ($settings['site_det_license'] ?? '1430583');

        $providerReviewCount = 0;
        $providerRating = null;
        try {
            $summary = Review::publiclyVisible()->ratingAggregate()->first();
            $providerReviewCount = (int) $summary->review_count;
            $providerRating = $providerReviewCount > 0 ? round($summary->rating, 1) : null;
        } catch (\Throwable $e) {
            Log::debug('SyndicationController provider review summary lookup failed', ['error' => $e->getMessage()]);
        }

        $query = Tour::forSyndication()->with(['category', 'tiers'])->orderBy('priority', 'asc');

        if ($slugFilter !== '') {
            $query->where('slug', $slugFilter);
        }

        if ($categoryFilter !== '') {
            $escapedCategory = addcslashes($categoryFilter, '%_!');
            $query->whereHas('category', function ($q) use ($categoryFilter, $escapedCategory) {
                $q->where('slug', $categoryFilter)
                    ->orWhereRaw("name LIKE ? ESCAPE '!'", ["%{$escapedCategory}%"]);
            });
        }

        if ($limit > 0) {
            $query->limit($limit);
        }

        $tours = $query->get();

        try {
            $tourReviewStats = Review::publicRatingsForTours($tours->modelKeys());
        } catch (\Throwable $e) {
            $tourReviewStats = [];
        }

        $items = [];
        foreach ($tours as $tour) {
            $pricedTiers = $tour->pricedActiveTiers();
            $startingPrice = $pricedTiers->isNotEmpty() ? (float) $pricedTiers->min('pivot.price') : null;

            $timings = $this->resolveAuthoritativeTimings($tour);

            // Build tracking URL
            $bookingUrl = url('/'.$tour->slug);
            if ($partnerId !== '') {
                $bookingUrl .= '?'.http_build_query([
                    'utm_source' => $partnerId,
                    'utm_medium' => 'syndication_api',
                    'utm_campaign' => 'partner_'.$tour->slug,
                ]);
            }

            // Resolve image URLs
            $images = [];
            foreach ($tour->getImageList() as $img) {
                $images[] = $img;
            }

            $tiersData = [];
            foreach ($pricedTiers as $tier) {
                $tiersData[] = [
                    'id' => $tier->id,
                    'name' => $tier->display_name ?: $tier->name,
                    'price_aed' => (float) ($tier->pivot->price ?? 0),
                    'old_price_aed' => (float) ($tier->pivot->old_price ?? 0),
                    'price_type' => $tier->pivot->price_type ?? 'per_person',
                    'guest_count' => (int) ($tier->pivot->guest_count ?? 1),
                ];
            }

            $stat = $tourReviewStats[$tour->id] ?? null;
            $tourRevCount = (int) ($stat?->review_count ?? 0);
            $tourRating = $tourRevCount > 0 ? round($stat->rating, 1) : null;

            $items[] = [
                'id' => $tour->id,
                'slug' => $tour->slug,
                'name' => $tour->name,
                'category' => [
                    'id' => $tour->category?->id,
                    'name' => $tour->category?->name ?? 'Desert Safari',
                    'slug' => $tour->category?->slug ?? 'desert-safari',
                ],
                'duration' => $tour->duration,
                'timings' => [
                    'pickup' => $timings['pickup'],
                    'dropoff' => $timings['dropoff'],
                    'schedule_notes' => $timings['summary'],
                ],
                'schedule' => [
                    'pickup_window' => $timings['pickup'],
                    'dropoff_window' => $timings['dropoff'],
                    'summary' => $timings['summary'],
                ],
                'rating' => $tourRating,
                'review_count' => $tourRevCount,
                'starting_price_aed' => $startingPrice,
                'currency' => 'AED',
                'tiers' => $tiersData,
                'short_description' => strip_tags((string) $tour->short_desc),
                'hero_image' => $images[0] ?? url('/images/placeholder.webp'),
                'gallery_images' => array_slice($images, 1, 5),
                'url' => url('/'.$tour->slug),
                'canonical_url' => url('/'.$tour->slug),
                'booking_url' => $bookingUrl,
                'schema_org' => [
                    '@context' => 'https://schema.org',
                    '@type' => 'TouristTrip',
                    'name' => $tour->name,
                    ...($startingPrice !== null ? ['offers' => [
                        '@type' => 'Offer',
                        'price' => $startingPrice,
                        'priceCurrency' => 'AED',
                    ]] : []),
                ],
                'cancellation_policy' => route('cancellation'),
                'is_bestseller' => (bool) $tour->is_bestseller,
                'is_featured' => (bool) $tour->is_featured,
            ];
        }

        return [
            'status' => 'success',
            'syndication_version' => '1.0',
            'syndicated_at' => now()->toIso8601String(),
            'operator' => [
                'name' => 'Dunes Discovery Tourism LLC',
                'license_det' => (string) $license,
                'portal_url' => url('/'),
                'official_support' => $phone,
            ],
            'provider' => [
                'brand' => 'Dunes Discovery Tourism LLC',
                'license' => 'DET Tourism License #'.$license,
                'verified_operator' => true,
                'rating' => $providerRating,
                'review_count' => $providerReviewCount,
                'website' => url('/'),
                'phone' => $phone,
                'whatsapp' => 'https://wa.me/'.preg_replace('/[^0-9]/', '', $whatsapp),
                'currency' => 'AED',
            ],
            'count' => count($items),
            'total_tours' => count($items),
            'tours' => $items,
        ];
    }

    protected function resolveAuthoritativeTimings(Tour $tour): array
    {
        $pickup = filled($tour->pickup_time) ? trim($tour->pickup_time) : null;
        $dropoff = filled($tour->dropoff_time) ? trim($tour->dropoff_time) : null;
        $notes = array_filter([
            $pickup !== null ? "Pickup: {$pickup}" : null,
            $dropoff !== null ? "Drop-off: {$dropoff}" : null,
        ]);

        return [
            'pickup' => $pickup,
            'dropoff' => $dropoff,
            'summary' => $notes === [] ? null : implode(' · ', $notes),
        ];
    }
}
