<?php

namespace App\Services;

use App\Models\Review;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TripAdvisorReviewSyncService
{
    /**
     * Default Location ID for Dunes Discovery Tourism LLC on TripAdvisor.
     */
    public const DEFAULT_LOCATION_ID = '29026644';

    protected SettingsService $settings;

    public function __construct(SettingsService $settings)
    {
        $this->settings = $settings;
    }

    /**
     * Report the import restriction for existing CMS and console callers.
     *
     * @return array<string, mixed>
     */
    public function sync(bool $force = false): array
    {
        return [
            'success' => false,
            'message' => Review::PROVIDER_IMPORT_NOTICE,
        ];
    }

    /**
     * Fetch reviews from TripAdvisor Content API v1.
     *
     * @return array<string, mixed>
     */
    public function fetchFromTripAdvisor(?string $apiKey, string $locationId): array
    {
        if (empty($apiKey)) {
            return [
                'error' => 'TripAdvisor Content API key is not configured. Set TRIPADVISOR_API_KEY in .env or Portal Settings.',
            ];
        }

        try {
            $baseUrl = 'https://api.content.tripadvisor.com/api/v1/location/'.urlencode($locationId);

            // Step 1: Fetch Location Details (Rating & Review Count)
            $detailsResponse = Http::timeout(12)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'X-TripAdvisor-API-Key' => $apiKey,
                ])
                ->get("{$baseUrl}/details", [
                    'key' => $apiKey,
                    'language' => 'en',
                    'currency' => 'AED',
                ]);

            $details = $detailsResponse->successful() ? $detailsResponse->json() : [];
            $rating = isset($details['rating']) ? (float) $details['rating'] : null;
            $reviewsCount = isset($details['num_reviews']) ? (int) $details['num_reviews'] : null;
            $webUrl = $details['web_url'] ?? null;

            // Step 2: Fetch Location Reviews
            $reviewsResponse = Http::timeout(12)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'X-TripAdvisor-API-Key' => $apiKey,
                ])
                ->get("{$baseUrl}/reviews", [
                    'key' => $apiKey,
                    'language' => 'en',
                ]);

            if ($reviewsResponse->successful()) {
                $reviewsJson = $reviewsResponse->json();
                $reviews = $reviewsJson['data'] ?? [];

                if (! empty($reviews)) {
                    return [
                        'reviews' => $reviews,
                        'rating' => $rating ?: 5.0,
                        'reviews_count' => $reviewsCount ?: count($reviews),
                        'url' => $webUrl ?: $this->getTripAdvisorReviewUrl(),
                    ];
                }
            }

            if (! $reviewsResponse->successful()) {
                $errorData = $reviewsResponse->json();
                $message = $errorData['message'] ?? $errorData['error']['message'] ?? ('HTTP '.$reviewsResponse->status());

                return [
                    'error' => 'TripAdvisor Content API returned: '.$message,
                ];
            }
        } catch (\Throwable $e) {
            $safeMsg = (string) preg_replace('/(key=)[^&\s]+/i', '$1[REDACTED]', $e->getMessage());
            Log::warning('TripAdvisor API fetch exception: '.$safeMsg);

            return [
                'error' => 'TripAdvisor API connection failure: '.$safeMsg,
            ];
        }

        return [
            'error' => 'Unable to retrieve reviews from TripAdvisor Content API.',
        ];
    }

    /**
     * Normalize a TripAdvisor review into consistent schema across API responses and catalog data.
     */
    public function normalizeReview(array $raw, ?string $fallbackUrl = null): ?array
    {
        // 1. Identify Review ID
        $reviewId = (string) ($raw['id'] ?? $raw['source_review_id'] ?? '');
        if (empty($reviewId)) {
            $authorSeed = $raw['user']['username'] ?? $raw['reviewer_name'] ?? 'traveler';
            $dateSeed = $raw['published_date'] ?? now()->toDateString();
            $reviewId = 'ta_'.md5($authorSeed.'_'.$dateSeed);
        }

        // 2. Identify Author Information
        $authorName = $raw['user']['username'] ?? $raw['reviewer_name'] ?? $raw['author_name'] ?? 'TripAdvisor Traveler';

        // Avatar: handle both nested API avatar object and direct string URL
        $authorAvatar = null;
        if (isset($raw['user']['avatar']) && is_array($raw['user']['avatar'])) {
            $authorAvatar = $raw['user']['avatar']['medium']
                ?? $raw['user']['avatar']['small']
                ?? $raw['user']['avatar']['thumbnail']
                ?? $raw['user']['avatar']['large']
                ?? null;
        } elseif (isset($raw['user']['avatar']) && is_string($raw['user']['avatar'])) {
            $authorAvatar = $raw['user']['avatar'];
        } elseif (! empty($raw['reviewer_avatar_url'])) {
            $authorAvatar = $raw['reviewer_avatar_url'];
        }

        // Profile URL
        $authorProfileUrl = $raw['user']['profile_url']
            ?? $raw['reviewer_profile_url']
            ?? (isset($raw['user']['username']) ? 'https://www.tripadvisor.com/Profile/'.urlencode($raw['user']['username']) : null);

        // 3. Review Link
        $reviewUrl = $raw['url'] ?? $raw['review_url'] ?? $fallbackUrl;

        // 4. Rating (1-5)
        $rating = (float) ($raw['rating'] ?? 5.0);
        $rating = max(1.0, min(5.0, $rating));

        // 5. Review Text and Title
        $text = trim((string) ($raw['text'] ?? $raw['review_text'] ?? ''));
        $title = trim((string) ($raw['title'] ?? $raw['review_title'] ?? ''));
        if (empty($title)) {
            $title = $this->generateTitle($rating, $text);
        }

        // 6. Published Date
        $publishedDateStr = $raw['published_date'] ?? $raw['travel_date'] ?? null;
        $publishedDate = null;
        if (! empty($publishedDateStr)) {
            try {
                $publishedDate = Carbon::parse($publishedDateStr)->toDateString();
            } catch (\Throwable $e) {
                $publishedDate = now()->toDateString();
            }
        } else {
            $publishedDate = now()->toDateString();
        }

        // 7. Owner Response
        $ownerResponseText = null;
        $ownerResponseDate = null;
        if (! empty($raw['owner_response']['text'])) {
            $ownerResponseText = $raw['owner_response']['text'];
            if (! empty($raw['owner_response']['published_date'])) {
                try {
                    $ownerResponseDate = Carbon::parse($raw['owner_response']['published_date'])->toDateTimeString();
                } catch (\Throwable $e) {
                }
            }
        } elseif (! empty($raw['owner_response_text'])) {
            $ownerResponseText = $raw['owner_response_text'];
            $ownerResponseDate = ! empty($raw['owner_response_date']) ? $raw['owner_response_date'] : null;
        }

        // 8. Auto-Approval: 4 and 5 star reviews auto-approved; lower ratings marked pending
        $status = ($rating >= 4.0) ? 'approved' : 'pending';
        if (! empty($raw['status'])) {
            $status = $raw['status'];
        }

        // 9. Auto-Feature exceptional 5-star reviews with rich commentary
        $isFeatured = ($rating >= 5.0 && mb_strlen($text) >= 30);
        if (isset($raw['is_featured'])) {
            $isFeatured = (bool) $raw['is_featured'];
        }

        return [
            'source_review_id' => $reviewId,
            'reviewer_name' => $authorName,
            'reviewer_avatar_url' => $authorAvatar ?: 'images/avatars/avatar_1.jpg',
            'reviewer_profile_url' => $authorProfileUrl ?: $fallbackUrl,
            'review_url' => $reviewUrl ?: $fallbackUrl,
            'rating' => $rating,
            'review_title' => $title,
            'review_text' => $text ?: 'Rated '.number_format($rating, 0).' stars on TripAdvisor.',
            'photos' => $raw['photos'] ?? [],
            'published_date' => $publishedDate,
            'status' => $status,
            'is_featured' => $isFeatured,
            'owner_response_text' => $ownerResponseText,
            'owner_response_date' => $ownerResponseDate,
        ];
    }

    /**
     * Generate an engaging title for TripAdvisor reviews based on rating and snippet.
     */
    protected function generateTitle(float $rating, string $text): string
    {
        if (! empty($text)) {
            $firstSentence = preg_split('/(?<=[.?!])\s+/', trim($text), 2)[0] ?? '';
            if (mb_strlen($firstSentence) >= 10 && mb_strlen($firstSentence) <= 60) {
                return rtrim($firstSentence, '.!');
            }
        }

        if ($rating >= 5.0) {
            return 'Outstanding Desert Safari Experience!';
        } elseif ($rating >= 4.0) {
            return 'Great Tour & Highly Recommended';
        } else {
            return 'TripAdvisor Traveler Review';
        }
    }

    /**
     * Purge all frontend and portal review caches.
     */
    public function purgeCaches(): void
    {
        try {
            flush_review_and_social_proof_caches();
            Cache::forget('site_settings_cache');
            Cache::forget('tripadvisor_reviews_cache');
            $this->settings->clearCache();
        } catch (\Throwable $e) {
            Log::warning('Error purging TripAdvisor review caches: '.$e->getMessage());
        }
    }

    /**
     * Retrieve the last successful sync timestamp.
     */
    public function getLastSyncedAt(): ?string
    {
        return $this->settings->get('tripadvisor_last_synced_at');
    }

    /**
     * Retrieve synchronization summary statistics.
     *
     * @return array<string, mixed>
     */
    public function getSyncStats(): array
    {
        $totalTripAdvisor = Review::where('source', 'tripadvisor')->count();
        $approvedTripAdvisor = Review::where('source', 'tripadvisor')->where('status', 'approved')->count();
        $fiveStarTripAdvisor = Review::where('source', 'tripadvisor')->where('rating', '>=', 4.8)->count();
        $lastSynced = $this->getLastSyncedAt();

        return [
            'total_tripadvisor' => $totalTripAdvisor,
            'approved_tripadvisor' => $approvedTripAdvisor,
            'five_star_tripadvisor' => $fiveStarTripAdvisor,
            'last_synced_at' => $lastSynced,
            'last_synced_human' => $lastSynced ? Carbon::parse($lastSynced)->diffForHumans() : 'Never',
        ];
    }

    /**
     * Resolve TripAdvisor API Key from multiple potential environment & database sources.
     */
    public function getApiKey(): ?string
    {
        $key = config('services.tripadvisor.api_key');
        if (! empty($key)) {
            return $key;
        }

        return $this->settings->get('tripadvisor_api_key');
    }

    /**
     * Resolve TripAdvisor Location ID.
     */
    public function getLocationId(): string
    {
        $locId = config('services.tripadvisor.location_id');
        if (! empty($locId)) {
            return (string) $locId;
        }

        $settingId = $this->settings->get('tripadvisor_location_id');
        if (! empty($settingId)) {
            return (string) $settingId;
        }

        return self::DEFAULT_LOCATION_ID;
    }

    /**
     * Retrieve public TripAdvisor listing/review URL for Dunes Discovery Tourism.
     */
    public function getTripAdvisorReviewUrl(): string
    {
        return $this->settings->get(
            'social_tripadvisor',
            'https://www.tripadvisor.com/Attraction_Review-g295424-d'.$this->getLocationId().'-Reviews-Dunes_Discovery-Dubai_Emirate_of_Dubai.html'
        ) ?: 'https://www.tripadvisor.com/Attraction_Review-g295424-d'.$this->getLocationId().'-Reviews-Dunes_Discovery-Dubai_Emirate_of_Dubai.html';
    }
}
