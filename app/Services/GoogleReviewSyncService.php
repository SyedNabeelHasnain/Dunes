<?php

namespace App\Services;

use App\Models\Review;
use App\Models\Setting;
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

    /**
     * Cooldown duration between synchronization attempts in seconds.
     */
    public const SYNC_COOLDOWN_SECONDS = 60;

    /**
     * Cache key for the rate limit cooldown timestamp.
     */
    public const SYNC_COOLDOWN_KEY = 'google_reviews_last_synced_timestamp';

    /**
     * Cache key for the concurrency mutex lock.
     */
    public const SYNC_LOCK_KEY = 'google_reviews_sync_lock';

    protected SettingsService $settings;

    public function __construct(SettingsService $settings)
    {
        $this->settings = $settings;
    }

    /**
     * Whether Google Reviews synchronization is enabled in CMS settings.
     */
    public function isSyncEnabled(): bool
    {
        return $this->settings->get('reviews_google_sync_enabled', '1') !== '0';
    }

    /**
     * Execute synchronization of Google reviews and place rating metrics.
     * Queries both Google Places API (New v1) and Legacy Place Details (reviews_sort=newest)
     * so newest AND most-relevant reviews are captured and deduplicated cleanly.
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
                'message' => 'Google Reviews sync is currently paused in CMS settings. Enable the Google Auto-Sync switch in the Reviews Hub to resume.',
                'last_synced_at' => $this->getLastSyncedAt(),
            ];
        }

        $lock = Cache::lock(self::SYNC_LOCK_KEY, 30);

        if (! $lock->get()) {
            return [
                'success' => false,
                'rate_limited' => true,
                'message' => 'Google Review synchronization is currently in progress. Please wait a moment.',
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
            $placeId = $this->getPlaceId();

            $fetchResult = $this->fetchFromGoogle($apiKey, $placeId);

            if (! empty($fetchResult['error'])) {
                $errorMsg = (string) $fetchResult['error'];
                Log::warning('Google Places API live review sync failed: '.$errorMsg);

                return [
                    'success' => false,
                    'rate_limited' => false,
                    'message' => $errorMsg,
                    'last_synced_at' => $this->getLastSyncedAt(),
                ];
            }

            $rawReviews = is_array($fetchResult['reviews'] ?? null) ? $fetchResult['reviews'] : [];
            $placeRating = $fetchResult['rating'] ?? null;
            $userRatingsTotal = $fetchResult['user_ratings_total'] ?? null;
            $placeUrl = $fetchResult['url'] ?? $this->getGoogleReviewUrl();
            $driversUsed = $fetchResult['drivers_used'] ?? [];

            $added = 0;
            $updated = 0;
            $skipped = 0;
            $seenBatchKeys = [];

            foreach ($rawReviews as $raw) {
                $normalized = $this->normalizeReview($raw, $placeUrl);

                if (! $normalized || empty($normalized['reviewer_name'])) {
                    $skipped++;

                    continue;
                }

                // Intra-batch deduplication (when Places v1 + Legacy return the same review with different ID formats)
                $dedupKey = mb_strtolower(trim($normalized['reviewer_name']), 'UTF-8').'|'.$normalized['published_date'].'|'.number_format((float) $normalized['rating'], 1);
                if (isset($seenBatchKeys[$dedupKey])) {
                    $skipped++;

                    continue;
                }
                $seenBatchKeys[$dedupKey] = true;

                $existing = Review::where('source', 'google')
                    ->where('source_review_id', $normalized['source_review_id'])
                    ->first();

                // Secondary match on author + date to prevent duplicate rows across v1 vs legacy ID formats or historical imports
                if (! $existing && ! empty($normalized['published_date'])) {
                    $existing = Review::where('source', 'google')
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
                        'imported_at' => now(),
                    ]);
                    $updated++;
                } else {
                    Review::create([
                        'source' => 'google',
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
                        'imported_at' => now(),
                    ]);
                    $added++;
                }
            }

            $syncedAt = now()->toIso8601String();
            Setting::updateOrCreate(
                ['setting_key' => 'google_reviews_last_synced_at'],
                ['setting_value' => $syncedAt]
            );

            if ($placeRating !== null) {
                Setting::updateOrCreate(
                    ['setting_key' => 'google_place_rating'],
                    ['setting_value' => number_format((float) $placeRating, 1, '.', '')]
                );
            }

            if ($userRatingsTotal !== null) {
                Setting::updateOrCreate(
                    ['setting_key' => 'google_place_user_ratings_total'],
                    ['setting_value' => (string) (int) $userRatingsTotal]
                );
            }

            Cache::put(self::SYNC_COOLDOWN_KEY, now()->timestamp, 3600);
            $this->purgeCaches();

            $totalGoogle = Review::where('source', 'google')->count();
            Log::info("Google reviews sync completed: added {$added}, updated {$updated}, skipped {$skipped}, total {$totalGoogle}.");

            return [
                'success' => true,
                'rate_limited' => false,
                'added' => $added,
                'updated' => $updated,
                'skipped' => $skipped,
                'total' => $totalGoogle,
                'place_rating' => $placeRating !== null ? round((float) $placeRating, 1) : 5.0,
                'user_ratings_total' => $userRatingsTotal !== null ? (int) $userRatingsTotal : $totalGoogle,
                'drivers_used' => $driversUsed,
                'last_synced_at' => $syncedAt,
                'message' => "Successfully synchronized Google Reviews: {$added} new added, {$updated} updated.",
            ];
        } catch (\Throwable $e) {
            $safeMsg = $this->redactSecrets($e->getMessage());
            Log::error('Google review synchronization exception: '.$safeMsg);

            return [
                'success' => false,
                'rate_limited' => false,
                'message' => 'Error during Google sync: '.$safeMsg,
                'last_synced_at' => $this->getLastSyncedAt(),
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * Fetch reviews from Google Places API (combines Legacy reviews_sort=newest + Places API New v1).
     *
     * @return array<string, mixed>
     */
    public function fetchFromGoogle(?string $apiKey, string $placeId): array
    {
        if (empty($apiKey)) {
            return [
                'error' => 'Google Places API key is not configured. Add your key under Portal Settings → Google Integrations → Google Places API Key.',
            ];
        }

        $referer = rtrim((string) config('app.url', 'https://dunesdiscoverytourism.com'), '/').'/';
        $collectedReviews = [];
        $placeRating = null;
        $userRatingsTotal = null;
        $placeUrl = null;
        $driversUsed = [];
        $errors = [];

        // Driver 1: Google Places Details API (Legacy) with reviews_sort=newest (captures the 5 NEWEST reviews)
        try {
            $legacyUrl = 'https://maps.googleapis.com/maps/api/place/details/json';
            $response = Http::timeout(12)
                ->withHeaders(['Referer' => $referer])
                ->get($legacyUrl, [
                    'place_id' => $placeId,
                    'fields' => 'name,rating,user_ratings_total,reviews,url',
                    'reviews_sort' => 'newest',
                    'key' => $apiKey,
                ]);

            if ($response->successful()) {
                $data = $response->json() ?? [];
                $status = (string) ($data['status'] ?? 'UNKNOWN');

                if ($status === 'OK') {
                    $result = $data['result'] ?? [];
                    $placeRating = $result['rating'] ?? $placeRating;
                    $userRatingsTotal = $result['user_ratings_total'] ?? $userRatingsTotal;
                    $placeUrl = $result['url'] ?? $placeUrl;
                    $driversUsed[] = 'places_legacy_newest';
                    if (! empty($result['reviews']) && is_array($result['reviews'])) {
                        foreach ($result['reviews'] as $rev) {
                            $collectedReviews[] = $rev;
                        }
                    }
                } else {
                    $errDetail = (string) ($data['error_message'] ?? "status={$status}");
                    $errors[] = 'Legacy Places API: '.$this->redactSecrets($errDetail);
                }
            } else {
                $errors[] = 'Legacy Places API: HTTP '.$response->status();
            }
        } catch (\Throwable $e) {
            $errors[] = 'Legacy Places API: '.$this->redactSecrets($e->getMessage());
            Log::debug('Places Details API (Legacy) attempt failed: '.$this->redactSecrets($e->getMessage()));
        }

        // Driver 2: Google Places API (New v1 — captures up to 5 most-relevant reviews & latest metrics)
        try {
            $response = Http::timeout(12)
                ->withHeaders([
                    'Referer' => $referer,
                    'X-Goog-Api-Key' => $apiKey,
                    'X-Goog-FieldMask' => 'id,displayName,rating,userRatingCount,reviews,googleMapsUri',
                ])
                ->get('https://places.googleapis.com/v1/places/'.urlencode($placeId));

            if ($response->successful()) {
                $data = $response->json() ?? [];
                $placeRating = $data['rating'] ?? $placeRating;
                $userRatingsTotal = $data['userRatingCount'] ?? $userRatingsTotal;
                $placeUrl = $data['googleMapsUri'] ?? $placeUrl;
                $driversUsed[] = 'places_v1';
                if (! empty($data['reviews']) && is_array($data['reviews'])) {
                    foreach ($data['reviews'] as $rev) {
                        $collectedReviews[] = $rev;
                    }
                }
            } else {
                $errJson = $response->json() ?? [];
                $errDetail = (string) ($errJson['error']['message'] ?? ('HTTP '.$response->status()));
                $errors[] = 'Places API v1: '.$this->redactSecrets($errDetail);
            }
        } catch (\Throwable $e) {
            $errors[] = 'Places API v1: '.$this->redactSecrets($e->getMessage());
            Log::debug('Places API (New v1) attempt exception: '.$this->redactSecrets($e->getMessage()));
        }

        if ($driversUsed !== []) {
            return [
                'reviews' => $collectedReviews,
                'rating' => $placeRating,
                'user_ratings_total' => $userRatingsTotal,
                'url' => $placeUrl,
                'drivers_used' => $driversUsed,
            ];
        }

        return [
            'error' => 'Google Places API failed: '.implode(' | ', $errors ?: ['Unable to retrieve reviews. Verify Google Places API key, billing, and API restrictions.']),
        ];
    }

    /**
     * Normalize a raw Google review into consistent schema across New and Legacy API responses.
     */
    public function normalizeReview(array $raw, ?string $fallbackUrl = null): ?array
    {
        // Legacy: 'author_name', 'time', 'rating', 'text', 'author_url', 'profile_photo_url'
        // New v1: 'name', 'publishTime', 'rating', 'text'['text'], 'authorAttribution'['displayName']
        $isNewFormat = isset($raw['authorAttribution']);

        if ($isNewFormat) {
            $authorName = (string) ($raw['authorAttribution']['displayName'] ?? 'Google Customer');
            $authorAvatar = $raw['authorAttribution']['photoUri'] ?? null;
            $authorUrl = $raw['authorAttribution']['uri'] ?? null;
            $rating = (float) ($raw['rating'] ?? 5.0);
            $text = is_array($raw['text'] ?? null)
                ? (string) ($raw['text']['text'] ?? '')
                : (is_array($raw['originalText'] ?? null) ? (string) ($raw['originalText']['text'] ?? '') : (string) ($raw['text'] ?? ''));
            $publishTime = $raw['publishTime'] ?? null;
            $date = $publishTime ? Carbon::parse($publishTime)->toDateString() : now()->toDateString();
            $reviewId = (string) ($raw['name'] ?? ('g_'.md5($authorName.'_'.($publishTime ?: $date))));
        } else {
            $authorName = (string) ($raw['author_name'] ?? 'Google Customer');
            $authorAvatar = $raw['profile_photo_url'] ?? null;
            $authorUrl = $raw['author_url'] ?? null;
            $rating = (float) ($raw['rating'] ?? 5.0);
            $text = (string) ($raw['text'] ?? '');
            $timestamp = $raw['time'] ?? null;
            $date = $timestamp ? Carbon::createFromTimestamp((int) $timestamp)->toDateString() : now()->toDateString();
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
            'reviewer_name' => trim($authorName),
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

    protected function redactSecrets(string $message): string
    {
        return (string) preg_replace('/(key=)[^&\s]+/i', '$1[REDACTED]', $message);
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
            'sync_enabled' => $this->isSyncEnabled(),
            'api_key_configured' => ! empty($this->getApiKey()),
            'place_id' => $this->getPlaceId(),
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
            return trim((string) $key);
        }

        $settingKey = $this->settings->get('google_places_api_key') ?: $this->settings->get('google_maps_api_key');

        return ! empty($settingKey) ? trim((string) $settingKey) : null;
    }

    /**
     * Resolve Google Place ID.
     */
    public function getPlaceId(): string
    {
        $placeId = config('services.google.place_id');
        if (! empty($placeId)) {
            return trim((string) $placeId);
        }

        $settingId = $this->settings->get('google_place_id');
        if (! empty($settingId)) {
            return trim((string) $settingId);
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
