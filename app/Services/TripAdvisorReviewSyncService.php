<?php

namespace App\Services;

use App\Models\Review;
use App\Models\Setting;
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

    /**
     * Cooldown duration between synchronization attempts in seconds.
     */
    public const SYNC_COOLDOWN_SECONDS = 60;

    /**
     * Cache key for the rate limit cooldown timestamp.
     */
    public const SYNC_COOLDOWN_KEY = 'tripadvisor_reviews_last_synced_timestamp';

    /**
     * Cache key for the concurrency mutex lock.
     */
    public const SYNC_LOCK_KEY = 'tripadvisor_reviews_sync_lock';

    protected SettingsService $settings;

    public function __construct(SettingsService $settings)
    {
        $this->settings = $settings;
    }

    /**
     * Whether TripAdvisor Reviews synchronization is enabled in CMS settings.
     */
    public function isSyncEnabled(): bool
    {
        return $this->settings->get('reviews_tripadvisor_sync_enabled', '1') !== '0';
    }

    /**
     * Execute synchronization of TripAdvisor reviews and rating metrics via TripAdvisor Content API.
     *
     * @param  bool  $force  Bypass the rate-limit cooldown
     * @return array<string, mixed>
     */
    public function sync(bool $force = false): array
    {
        if (! $this->isSyncEnabled()) {
            return [
                'success' => false,
                'paused' => true,
                'rate_limited' => false,
                'message' => 'TripAdvisor Reviews sync is currently paused in CMS settings. Enable the TripAdvisor Auto-Sync switch in the Reviews Hub to resume.',
                'last_synced_at' => $this->getLastSyncedAt(),
            ];
        }

        $lock = Cache::lock(self::SYNC_LOCK_KEY, 30);

        if (! $lock->get()) {
            return [
                'success' => false,
                'rate_limited' => true,
                'message' => 'TripAdvisor Review synchronization is currently in progress. Please wait a moment.',
                'last_synced_at' => $this->getLastSyncedAt(),
            ];
        }

        // Enforce cooldown unless explicitly forced
        $lastSyncedTimestamp = Cache::get(self::SYNC_COOLDOWN_KEY);
        if (! $force && $lastSyncedTimestamp && (now()->timestamp - $lastSyncedTimestamp) < self::SYNC_COOLDOWN_SECONDS) {
            $lock->release();
            $remaining = self::SYNC_COOLDOWN_SECONDS - (now()->timestamp - $lastSyncedTimestamp);

            return [
                'success' => false,
                'rate_limited' => true,
                'message' => "Rate limit active. Please wait {$remaining} seconds before syncing again.",
                'last_synced_at' => $this->getLastSyncedAt(),
            ];
        }

        try {
            $apiKey = $this->getApiKey();
            $locationId = $this->getLocationId();

            $fetchResult = $this->fetchFromTripAdvisor($apiKey, $locationId);

            if (! empty($fetchResult['error'])) {
                $errorMsg = (string) $fetchResult['error'];
                Log::warning('TripAdvisor Content API live review sync failed: '.$errorMsg);

                return [
                    'success' => false,
                    'rate_limited' => false,
                    'message' => $errorMsg,
                    'last_synced_at' => $this->getLastSyncedAt(),
                ];
            }

            $rawReviews = is_array($fetchResult['reviews'] ?? null) ? $fetchResult['reviews'] : [];
            $rating = $fetchResult['rating'] ?? null;
            $reviewsCount = $fetchResult['reviews_count'] ?? null;
            $locationUrl = $fetchResult['url'] ?? $this->getTripAdvisorReviewUrl();

            $added = 0;
            $updated = 0;
            $skipped = 0;
            $seenBatchKeys = [];

            foreach ($rawReviews as $raw) {
                $normalized = $this->normalizeReview($raw, $locationUrl);

                if (! $normalized || empty($normalized['reviewer_name'])) {
                    $skipped++;

                    continue;
                }

                $dedupKey = mb_strtolower(trim($normalized['reviewer_name']), 'UTF-8').'|'.$normalized['published_date'].'|'.number_format((float) $normalized['rating'], 1);
                if (isset($seenBatchKeys[$dedupKey])) {
                    $skipped++;

                    continue;
                }
                $seenBatchKeys[$dedupKey] = true;

                $existing = Review::where('source', 'tripadvisor')
                    ->where('source_review_id', $normalized['source_review_id'])
                    ->first();

                if (! $existing && ! empty($normalized['published_date'])) {
                    $existing = Review::where('source', 'tripadvisor')
                        ->whereRaw('LOWER(reviewer_name) = ?', [mb_strtolower(trim($normalized['reviewer_name']), 'UTF-8')])
                        ->whereDate('published_date', $normalized['published_date'])
                        ->first();
                }

                if ($existing) {
                    $existing->update([
                        'source_review_id' => $existing->source_review_id ?: $normalized['source_review_id'],
                        'reviewer_name' => $normalized['reviewer_name'],
                        'reviewer_avatar_url' => $normalized['reviewer_avatar_url'] ?: $existing->reviewer_avatar_url,
                        'reviewer_profile_url' => $normalized['reviewer_profile_url'] ?: $existing->reviewer_profile_url,
                        'review_url' => $normalized['review_url'] ?: $existing->review_url,
                        'rating' => $normalized['rating'],
                        'review_title' => ! empty($existing->review_title) ? $existing->review_title : $normalized['review_title'],
                        'review_text' => $normalized['review_text'] ?: $existing->review_text,
                        'photos' => ! empty($existing->photos) ? $existing->photos : $normalized['photos'],
                        'published_date' => $normalized['published_date'] ?: $existing->published_date,
                        'owner_response_text' => $normalized['owner_response_text'] ?? $existing->owner_response_text,
                        'owner_response_date' => $normalized['owner_response_date'] ?? $existing->owner_response_date,
                        'imported_at' => now(),
                    ]);
                    $updated++;
                } else {
                    Review::create([
                        'source' => 'tripadvisor',
                        'source_review_id' => $normalized['source_review_id'],
                        'reviewer_name' => $normalized['reviewer_name'],
                        'reviewer_avatar_url' => $normalized['reviewer_avatar_url'],
                        'reviewer_profile_url' => $normalized['reviewer_profile_url'],
                        'review_url' => $normalized['review_url'],
                        'rating' => $normalized['rating'],
                        'review_title' => $normalized['review_title'],
                        'review_text' => $normalized['review_text'],
                        'photos' => $normalized['photos'],
                        'published_date' => $normalized['published_date'],
                        'status' => $normalized['status'],
                        'is_featured' => $normalized['is_featured'],
                        'owner_response_text' => $normalized['owner_response_text'] ?? null,
                        'owner_response_date' => $normalized['owner_response_date'] ?? null,
                        'imported_at' => now(),
                    ]);
                    $added++;
                }
            }

            $syncedAt = now()->toIso8601String();
            Setting::updateOrCreate(
                ['setting_key' => 'tripadvisor_last_synced_at'],
                ['setting_value' => $syncedAt]
            );

            if ($rating !== null) {
                Setting::updateOrCreate(
                    ['setting_key' => 'tripadvisor_rating'],
                    ['setting_value' => number_format((float) $rating, 1, '.', '')]
                );
            }

            if ($reviewsCount !== null) {
                Setting::updateOrCreate(
                    ['setting_key' => 'tripadvisor_reviews_count'],
                    ['setting_value' => (string) (int) $reviewsCount]
                );
            }

            Cache::put(self::SYNC_COOLDOWN_KEY, now()->timestamp, 3600);
            $this->purgeCaches();

            $totalTripAdvisor = Review::where('source', 'tripadvisor')->count();
            Log::info("TripAdvisor reviews sync completed: added {$added}, updated {$updated}, skipped {$skipped}, total {$totalTripAdvisor}.");

            return [
                'success' => true,
                'rate_limited' => false,
                'added' => $added,
                'updated' => $updated,
                'skipped' => $skipped,
                'total' => $totalTripAdvisor,
                'rating' => $rating !== null ? round((float) $rating, 1) : 5.0,
                'reviews_count' => $reviewsCount !== null ? (int) $reviewsCount : $totalTripAdvisor,
                'last_synced_at' => $syncedAt,
                'message' => "Successfully synchronized TripAdvisor Reviews: {$added} new added, {$updated} updated.",
            ];
        } catch (\Throwable $e) {
            $safeMsg = (string) preg_replace('/(key=)[^&\s]+/i', '$1[REDACTED]', $e->getMessage());
            Log::error('TripAdvisor review synchronization exception: '.$safeMsg);

            return [
                'success' => false,
                'rate_limited' => false,
                'message' => 'Error during TripAdvisor sync: '.$safeMsg,
                'last_synced_at' => $this->getLastSyncedAt(),
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * Fetch reviews from TripAdvisor Content API v1 (with Referer & Origin headers for domain-restricted API keys).
     *
     * @return array<string, mixed>
     */
    public function fetchFromTripAdvisor(?string $apiKey, string $locationId): array
    {
        if (empty($apiKey)) {
            return [
                'error' => 'TripAdvisor Content API key is not configured. Add your key under Portal Settings → General Settings → TripAdvisor Content API Key.',
            ];
        }

        $origin = rtrim((string) config('app.url', 'https://dunesdiscoverytourism.com'), '/');
        $headers = [
            'Accept' => 'application/json',
            'Referer' => $origin.'/',
            'Origin' => $origin,
            'X-TripAdvisor-API-Key' => $apiKey,
        ];

        try {
            $baseUrl = 'https://api.content.tripadvisor.com/api/v1/location/'.urlencode($locationId);

            // Step 1: Fetch Location Details (Rating & Review Count)
            $detailsResponse = Http::timeout(12)
                ->withHeaders($headers)
                ->get("{$baseUrl}/details", [
                    'key' => $apiKey,
                    'language' => 'en',
                    'currency' => 'AED',
                ]);

            $details = $detailsResponse->successful() ? ($detailsResponse->json() ?? []) : [];
            $rating = isset($details['rating']) ? (float) $details['rating'] : null;
            $reviewsCount = isset($details['num_reviews']) ? (int) $details['num_reviews'] : null;
            $webUrl = $details['web_url'] ?? null;

            // Step 2: Fetch Location Reviews
            $reviewsResponse = Http::timeout(12)
                ->withHeaders($headers)
                ->get("{$baseUrl}/reviews", [
                    'key' => $apiKey,
                    'language' => 'en',
                ]);

            if ($reviewsResponse->successful()) {
                $reviewsJson = $reviewsResponse->json() ?? [];
                $reviews = is_array($reviewsJson['data'] ?? null) ? $reviewsJson['data'] : [];

                return [
                    'reviews' => $reviews,
                    'rating' => $rating,
                    'reviews_count' => $reviewsCount ?: count($reviews),
                    'url' => $webUrl ?: $this->getTripAdvisorReviewUrl(),
                ];
            }

            $errorData = $reviewsResponse->json() ?? [];
            $message = (string) ($errorData['message'] ?? $errorData['error']['message'] ?? ('HTTP '.$reviewsResponse->status()));
            $safeMsg = (string) preg_replace('/(key=)[^&\s]+/i', '$1[REDACTED]', $message);

            if ($reviewsResponse->status() === 401 || $reviewsResponse->status() === 403) {
                return [
                    'error' => "TripAdvisor Content API rejected credentials (HTTP {$reviewsResponse->status()}): {$safeMsg}. Ensure {$origin} or your server IP is whitelisted in TripAdvisor Developer Portal.",
                ];
            }

            return [
                'error' => 'TripAdvisor Content API returned: '.$safeMsg,
            ];
        } catch (\Throwable $e) {
            $safeMsg = (string) preg_replace('/(key=)[^&\s]+/i', '$1[REDACTED]', $e->getMessage());
            Log::warning('TripAdvisor API fetch exception: '.$safeMsg);

            return [
                'error' => 'TripAdvisor API connection failure: '.$safeMsg,
            ];
        }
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
        $authorName = (string) ($raw['user']['username'] ?? $raw['reviewer_name'] ?? $raw['author_name'] ?? 'TripAdvisor Traveler');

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
            ?? (isset($raw['user']['username']) ? 'https://www.tripadvisor.com/Profile/'.urlencode((string) $raw['user']['username']) : null);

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
                    Log::debug('TripAdvisorReviewSyncService owner response date parse failed', ['error' => $e->getMessage()]);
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
            'reviewer_name' => trim($authorName),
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
            'sync_enabled' => $this->isSyncEnabled(),
            'api_key_configured' => ! empty($this->getApiKey()),
            'location_id' => $this->getLocationId(),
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
            return trim((string) $key);
        }

        $settingKey = $this->settings->get('tripadvisor_api_key');

        return ! empty($settingKey) ? trim((string) $settingKey) : null;
    }

    /**
     * Resolve TripAdvisor Location ID.
     */
    public function getLocationId(): string
    {
        $locId = config('services.tripadvisor.location_id');
        if (! empty($locId)) {
            return trim((string) $locId);
        }

        $settingId = $this->settings->get('tripadvisor_location_id');
        if (! empty($settingId)) {
            return trim((string) $settingId);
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
