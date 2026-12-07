<?php

namespace App\Services;

use App\Models\Review;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GoogleReviewSyncService
{
    /**
     * Default Place ID for Dunes Discovery Tourism LLC in Dubai.
     */
    public const DEFAULT_PLACE_ID = 'ChIJbWsIEIVEdEER4uHEhb2dbcQ';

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
     * Fetch reviews from Google Places API (supports both Places API v1 and Legacy Place Details).
     *
     * @return array<string, mixed>
     */
    public function fetchFromGoogle(?string $apiKey, string $placeId): array
    {
        if (empty($apiKey)) {
            return [
                'error' => 'Google Places API key is not configured. Set GOOGLE_PLACES_API_KEY in .env or Portal Settings.',
            ];
        }

        // Driver 1: Google Places API (New v1)
        try {
            $response = Http::timeout(12)
                ->withHeaders([
                    'X-Goog-Api-Key' => $apiKey,
                    'X-Goog-FieldMask' => 'id,displayName,rating,userRatingCount,reviews,googleMapsUri',
                ])
                ->get('https://places.googleapis.com/v1/places/'.urlencode($placeId));

            if ($response->successful()) {
                $data = $response->json();
                if (! empty($data['reviews'])) {
                    return [
                        'reviews' => $data['reviews'],
                        'rating' => $data['rating'] ?? null,
                        'user_ratings_total' => $data['userRatingCount'] ?? null,
                        'url' => $data['googleMapsUri'] ?? null,
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::debug('Places API (New) attempt exception: '.$e->getMessage());
        }

        // Driver 2: Google Places Details API (Legacy)
        try {
            $legacyUrl = 'https://maps.googleapis.com/maps/api/place/details/json';
            $response = Http::timeout(12)->get($legacyUrl, [
                'place_id' => $placeId,
                'fields' => 'name,rating,user_ratings_total,reviews,url',
                'reviews_sort' => 'newest',
                'key' => $apiKey,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                $status = $data['status'] ?? 'UNKNOWN';

                if ($status === 'OK' && ! empty($data['result']['reviews'])) {
                    return [
                        'reviews' => $data['result']['reviews'],
                        'rating' => $data['result']['rating'] ?? null,
                        'user_ratings_total' => $data['result']['user_ratings_total'] ?? null,
                        'url' => $data['result']['url'] ?? null,
                    ];
                }

                if ($status !== 'OK') {
                    $errorMessage = $data['error_message'] ?? "Places API returned status: {$status}";

                    return ['error' => $errorMessage];
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Places Details API (Legacy) attempt failed: '.$e->getMessage());
        }

        return [
            'error' => 'Unable to retrieve reviews from Google Places API.',
        ];
    }

    /**
     * Normalize a raw Google review into consistent schema across New and Legacy API responses.
     */
    public function normalizeReview(array $raw, ?string $fallbackUrl = null): ?array
    {
        // Detect schema format
        // Legacy: 'author_name', 'time', 'rating', 'text', 'author_url', 'profile_photo_url'
        // New v1: 'name', 'publishTime', 'rating', 'text'['text'], 'authorAttribution'['displayName']
        $isNewFormat = isset($raw['authorAttribution']);

        if ($isNewFormat) {
            $authorName = $raw['authorAttribution']['displayName'] ?? 'Google Customer';
            $authorAvatar = $raw['authorAttribution']['photoUri'] ?? null;
            $authorUrl = $raw['authorAttribution']['uri'] ?? null;
            $rating = (float) ($raw['rating'] ?? 5.0);
            $text = is_array($raw['text'] ?? null) ? ($raw['text']['text'] ?? '') : (string) ($raw['text'] ?? '');
            $publishTime = $raw['publishTime'] ?? null;
            $date = $publishTime ? Carbon::parse($publishTime)->toDateString() : now()->toDateString();
            $reviewId = $raw['name'] ?? ('g_'.md5($authorName.'_'.($publishTime ?: $date)));
        } else {
            $authorName = $raw['author_name'] ?? 'Google Customer';
            $authorAvatar = $raw['profile_photo_url'] ?? null;
            $authorUrl = $raw['author_url'] ?? null;
            $rating = (float) ($raw['rating'] ?? 5.0);
            $text = (string) ($raw['text'] ?? '');
            $timestamp = $raw['time'] ?? null;
            $date = $timestamp ? Carbon::createFromTimestamp($timestamp)->toDateString() : now()->toDateString();
            $reviewId = 'g_'.md5($authorName.'_'.($timestamp ?: $date));
        }

        $trimmedText = trim($text);
        $title = $this->generateTitle($rating, $trimmedText);

        // Auto-approve 4 and 5 star reviews; mark lower ratings as pending for moderation
        $status = ($rating >= 4.0) ? 'approved' : 'pending';

        // Auto-feature exceptional 5-star reviews with detailed feedback
        $isFeatured = ($rating >= 5.0 && mb_strlen($trimmedText) >= 30);

        return [
            'source_review_id' => $reviewId,
            'reviewer_name' => $authorName,
            'reviewer_avatar_url' => $authorAvatar ?: 'images/avatars/avatar_1.jpg',
            'reviewer_profile_url' => $authorUrl ?: $fallbackUrl,
            'review_url' => $authorUrl ?: $fallbackUrl,
            'rating' => max(1.0, min(5.0, $rating)),
            'review_title' => $title,
            'review_text' => $trimmedText ?: 'Rated '.number_format($rating, 0).' stars on Google.',
            'photos' => [],
            'published_date' => $date,
            'status' => $status,
            'is_featured' => $isFeatured,
        ];
    }

    /**
     * Generate an engaging title for Google reviews based on rating and content snippet.
     */
    protected function generateTitle(float $rating, string $text): string
    {
        if (! empty($text)) {
            // Check if there's a good opening sentence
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
            return 'Google Customer Review';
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
            Cache::forget('google_reviews_cache');
            $this->settings->clearCache();
        } catch (\Throwable $e) {
            Log::warning('Error purging review caches: '.$e->getMessage());
        }
    }

    /**
     * Retrieve the last successful sync timestamp.
     */
    public function getLastSyncedAt(): ?string
    {
        return $this->settings->get('google_reviews_last_synced_at');
    }

    /**
     * Retrieve synchronization summary statistics.
     *
     * @return array<string, mixed>
     */
    public function getSyncStats(): array
    {
        $totalGoogle = Review::where('source', 'google')->count();
        $approvedGoogle = Review::where('source', 'google')->where('status', 'approved')->count();
        $fiveStarGoogle = Review::where('source', 'google')->where('rating', '>=', 4.8)->count();
        $lastSynced = $this->getLastSyncedAt();

        return [
            'total_google' => $totalGoogle,
            'approved_google' => $approvedGoogle,
            'five_star_google' => $fiveStarGoogle,
            'last_synced_at' => $lastSynced,
            'last_synced_human' => $lastSynced ? Carbon::parse($lastSynced)->diffForHumans() : 'Never',
        ];
    }

    /**
     * Resolve Google API Key from multiple potential environment & database sources.
     */
    public function getApiKey(): ?string
    {
        $key = config('services.google.places_api_key');
        if (! empty($key)) {
            return $key;
        }

        return $this->settings->get('google_places_api_key') ?: $this->settings->get('google_maps_api_key');
    }

    /**
     * Resolve Google Place ID.
     */
    public function getPlaceId(): string
    {
        $placeId = config('services.google.place_id');
        if (! empty($placeId)) {
            return $placeId;
        }

        $settingId = $this->settings->get('google_place_id');
        if (! empty($settingId)) {
            return $settingId;
        }

        return self::DEFAULT_PLACE_ID;
    }

    /**
     * Retrieve public Google Review URL for Dunes Discovery Tourism.
     */
    public function getGoogleReviewUrl(): string
    {
        return $this->settings->get(
            'google_review_url',
            'https://search.google.com/local/writereview?placeid='.$this->getPlaceId()
        ) ?: 'https://search.google.com/local/writereview?placeid='.$this->getPlaceId();
    }
}
