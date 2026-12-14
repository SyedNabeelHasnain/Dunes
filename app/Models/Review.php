<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Review extends Model
{
    use HasFactory;

    public const FIRST_PARTY_SOURCES = ['manual', 'website', 'direct', 'direct_ugc'];

    public const PROVIDER_SOURCES = ['google', 'tripadvisor'];

    public const HOMEPAGE_CACHE_KEY = 'site_home_first_party_reviews';

    public const HOMEPAGE_STATS_CACHE_KEY = 'site_home_reviews_stats_v1';

    public const PROVIDER_IMPORT_NOTICE = 'Stored provider reviews are restricted to historical access. New provider imports require a confirmed content-storage agreement.';

    protected $fillable = [
        'source', 'source_review_id', 'booking_id', 'review_url', 'published_date',
        'reviewer_name', 'reviewer_avatar_url', 'reviewer_profile_url',
        'rating', 'review_title', 'review_text', 'photos', 'status', 'is_featured',
        'is_local_guide', 'reviewer_reviews_count', 'likes_count',
        'owner_response_text', 'owner_response_date', 'language', 'visited_in',
        'imported_at',
    ];

    protected $casts = [
        'published_date' => 'date',
        'rating' => 'float',
        'is_featured' => 'boolean',
        'is_local_guide' => 'boolean',
        'reviewer_reviews_count' => 'integer',
        'likes_count' => 'integer',
        'owner_response_date' => 'datetime',
        'imported_at' => 'datetime',
        'photos' => 'array',
    ];

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('reviews.status', 'approved')->whereIn('reviews.source', self::FIRST_PARTY_SOURCES)
            ->whereBetween('reviews.rating', [1, 5]);
    }

    public function scopeHomepageApproved(Builder $query, bool $includeProviders = true): Builder
    {
        $sources = $includeProviders
            ? array_merge(self::FIRST_PARTY_SOURCES, self::PROVIDER_SOURCES)
            : self::FIRST_PARTY_SOURCES;

        return $query->where('reviews.status', 'approved')
            ->whereIn('reviews.source', $sources)
            ->whereBetween('reviews.rating', [1, 5]);
    }

    public function scopeForTour(Builder $query, int $tourId): Builder
    {
        return $query->whereHas('booking', fn (Builder $booking) => $booking->where('tour_id', $tourId));
    }

    public function scopeRatingAggregate(Builder $query): Builder
    {
        return $query->selectRaw('COUNT(reviews.rating) as review_count, AVG(reviews.rating) as rating');
    }

    public static function publicRatingsForTours(array $tourIds): array
    {
        if ($tourIds === []) {
            return [];
        }

        return static::publiclyVisible()->join('bookings', 'bookings.id', '=', 'reviews.booking_id')
            ->whereIn('bookings.tour_id', $tourIds)
            ->whereNull('bookings.deleted_at')
            ->ratingAggregate()
            ->addSelect('bookings.tour_id')
            ->groupBy('bookings.tour_id')
            ->get()->keyBy('tour_id')->all();
    }
}
