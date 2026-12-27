<?php

namespace App\Models;

use App\Services\DynamicPricingTokenService;
use App\Traits\HasSeoMetadata;
use App\Traits\HasTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Tour extends Model
{
    use HasFactory, HasSeoMetadata, HasTranslations;

    public array $translatable = [
        'name',
        'short_desc',
        'full_desc',
        'meta_title',
        'meta_desc',
        'meta_keywords',
    ];

    protected $fillable = [
        'slug', 'name', 'category_id', 'short_desc', 'full_desc', 'duration',
        'pickup_time', 'dropoff_time', 'min_age', 'group_size', 'languages',
        'hero_image', 'thumb_image', 'og_image', 'video_url', 'gallery_images', 'rating',
        'review_count', 'is_bestseller', 'is_featured', 'status', 'priority',
        'meta_title', 'meta_desc', 'meta_keywords',
        'daily_guest_capacity', 'daily_vehicle_capacity', 'cutoff_time_dubai',
        'cutoff_hours_before', 'requires_waiver',
    ];

    protected $casts = [
        'is_bestseller' => 'boolean',
        'is_featured' => 'boolean',
        'gallery_images' => 'array',
        'rating' => 'float',
        'review_count' => 'integer',
        'min_age' => 'integer',
        'priority' => 'integer',
        'daily_guest_capacity' => 'integer',
        'daily_vehicle_capacity' => 'integer',
        'cutoff_hours_before' => 'integer',
        'requires_waiver' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saved(static function (): void {
            DynamicPricingTokenService::flushCache();
        });
        static::deleted(static function (): void {
            DynamicPricingTokenService::flushCache();
        });
    }

    /**
     * Get all resolved image-only URLs for this tour (used for hero slider, cards, preload, schema, and feeds).
     */
    public function getImageList(): array
    {
        $urls = [];

        foreach ($this->getMediaList() as $item) {
            if (($item['type'] ?? 'image') === 'image' && ! empty($item['url'])) {
                $urls[] = $item['url'];
            }
        }

        // Default fallback if still empty
        if (empty($urls)) {
            $urls[] = resolve_tour_image('desert-safari-poster.avif');
        }

        return array_values(array_unique($urls));
    }

    /**
     * Get the unified ordered showcase media list (photos + uploaded/promo videos) for the tour page showcase.
     *
     * @return array<int, array{type: 'image'|'video', url: string, poster: ?string, mime: ?string}>
     */
    public function getMediaList(): array
    {
        $rawItems = [];

        // 1. Fixed primary image (thumbnail, or hero image)
        $primary = $this->thumb_image ?: $this->hero_image;
        if ($primary) {
            $rawItems[] = $primary;
        }

        // 2. Hero image if distinct from thumbnail
        if ($this->hero_image && $this->hero_image !== $primary) {
            $rawItems[] = $this->hero_image;
        }

        // 3. User-uploaded or admin-specified gallery items (photos and/or MP4/WebM/MOV videos)
        if (! empty($this->gallery_images) && is_array($this->gallery_images)) {
            foreach ($this->gallery_images as $gItem) {
                if (is_string($gItem) && trim($gItem) !== '') {
                    $rawItems[] = trim($gItem);
                }
            }
        }

        // 4. Optional direct promo video file (if configured on tour and not already in gallery)
        if (! empty($this->video_url) && is_video_media_url($this->video_url)) {
            $rawItems[] = trim($this->video_url);
        }

        // 5. Curated related images catalog from public/images
        $related = static::getDefaultGalleryForSlug($this->slug, $this->category?->slug);
        foreach ($related as $relFile) {
            $rawItems[] = $relFile;
        }

        $items = [];
        $seen = [];

        foreach ($rawItems as $raw) {
            $resolvedUrl = resolve_tour_image($raw);
            if ($resolvedUrl === '' || isset($seen[$resolvedUrl])) {
                continue;
            }
            $seen[$resolvedUrl] = true;

            if (is_video_media_url($resolvedUrl)) {
                $items[] = [
                    'type' => 'video',
                    'url' => $resolvedUrl,
                    'poster' => resolve_video_poster_url($resolvedUrl),
                    'mime' => video_media_mime_type($resolvedUrl),
                ];
            } else {
                $items[] = [
                    'type' => 'image',
                    'url' => $resolvedUrl,
                    'poster' => null,
                    'mime' => null,
                ];
            }
        }

        if (empty($items)) {
            $items[] = [
                'type' => 'image',
                'url' => resolve_tour_image('desert-safari-poster.avif'),
                'poster' => null,
                'mime' => null,
            ];
        }

        return $items;
    }

    /**
     * Get all resolved video media items attached to this tour.
     *
     * @return array<int, array{type: 'video', url: string, poster: ?string, mime: ?string}>
     */
    public function getVideoList(): array
    {
        return array_values(array_filter(
            $this->getMediaList(),
            static fn (array $item): bool => ($item['type'] ?? '') === 'video'
        ));
    }

    /**
     * Accessor for $tour->image_urls
     */
    public function getImageUrlsAttribute(): array
    {
        return $this->getImageList();
    }

    /**
     * Map each tour slug / category to its curated collection of high-resolution related images.
     */
    public static function getDefaultGalleryForSlug(?string $slug, ?string $categorySlug = null): array
    {
        $catalog = [
            'evening-desert-safari-dubai' => [
                'evening-desert-safari-dubai-4x4-land-cruiser-lahbab-dunes.webp',
                'evening-desert-safari-dubai-dune-bashing-suv-climb.webp',
                'evening-desert-safari-dubai-hero.avif',
                'evening-desert-safari-dubai-hut-camp-entrance-dune-discovery-tourism.avif',
                'dubai-desert-safari-bbq-dune-discovery-tourism.avif',
                'Evening-desert-safari-night-lights-desert-dune-discovery-tourism.avif',
                'dubai-desert-safar-camel-ride-dune-discovery-tourism.avif',
            ],
            'morning-desert-safari-dubai' => [
                'morning-desert-safari-dubai-golden-desert-landscape.webp',
                'morning-desert-safari-dubai-land-cruiser-convoy-ridge.webp',
                'morning-desert-safari-dubai-sunrise-over-red-dunes.webp',
                'morning-desert-safari-dubai-hero.avif',
                'desert-safari-dubai-jeep-in-desert.avif',
                'desert-safari-dune-bashing.avif',
            ],
            'overnight-desert-safari-dubai' => [
                'overnight-desert-safari-dubai-stargazing-milky-way-dunes.webp',
                'evening-desert-safari-dubai-hut-camp-entrance-dune-discovery-tourism.avif',
                'Evening-desert-safari-night-lights-desert-dune-discovery-tourism.avif',
                'morning-desert-safari-dubai-sunrise-over-red-dunes.webp',
                'dubai-desert-safari-bbq-dune-discovery-tourism.avif',
                'overnight-desert-safari-dubai-hero.avif',
            ],
            'desert-safari-quad-biking-dubai' => [
                'desert-safari-quad-biking-dubai-atv-rider-safety-flag.webp',
                'desert-safari-quad-biking-dubai-riders-golden-dunes.webp',
                'dubai-desert-safari-buggy-dune-discovery-tourism.avif',
                'desert-dubai-bashing-dune-drive-dune-discovery-tourism.avif',
                'desert-safari-quad-biking-hero.avif',
            ],
            'dubai-city-tour' => [
                'dubai-city-tour-burj-khalifa-downtown-skyline-panorama.webp',
                'dubai-city-tour-burj-khalifa-twilight-architectural-portrait.webp',
                'dubai-city-tour-burj-al-arab-aerial-palm-jumeirah.webp',
                'dubai-city-tour-burj-al-arab-madinat-jumeirah-palms.webp',
                'dubai-city-tour-atlantis-the-palm-resort-waters.webp',
                'dubai-city-tour-dubai-creek-abra-boat-al-seef-wind-towers.webp',
                'dubai-city-tour-hero.avif',
            ],
            'abu-dhabi-city-tour-from-dubai' => [
                'abu-dhabi-city-tour-sheikh-zayed-grand-mosque-marble-courtyard.webp',
                'abu-dhabi-city-tour-sheikh-zayed-grand-mosque-facade-kandura.webp',
                'abu-dhabi-city-tour-sheikh-zayed-grand-mosque-arched-colonnade.webp',
                'abu-dhabi-city-tour-sheikh-zayed-grand-mosque-chandelier-interior.webp',
                'abu-dhabi-city-tour-sheikh-zayed-grand-mosque-twilight-reflection.webp',
                'abu-dhabi-city-tour-louvre-abu-dhabi-floating-dome.webp',
                'abu-dhabi-city-tour-hero.avif',
            ],
            'dhow-cruise-catamaran-cruise-dinner-dubai' => [
                'dhow-cruise-catamaran-dubai-marina-illuminated-night-skyline.webp',
                'dhow-cruise-catamaran-dubai-marina-traditional-wooden-boat.webp',
                'dubai-marina-dinner-dhow-cruise-dune-discovery-tourism.avif',
                'dhow-cruise-dinner-dubai-dune-disovery-tourism.avif',
                'dubai-marina-dhow-cruise-hero.avif',
                'ocean-empress-dhow-cruise-hero.avif',
            ],
            'dune-buggy-rental-dubai' => [
                'dune-buggy-rental-dubai-can-am-maverick-x3-desert.webp',
                'dune-buggy-rental-dubai-polaris-rzr-convoy-red-dunes.webp',
                'dubai-desert-safari-buggy-dune-discovery-tourism.avif',
                'desert-safari-quad-biking-dubai-riders-golden-dunes.webp',
                'desert-safari-quad-biking-hero.avif',
            ],
        ];

        if ($slug && isset($catalog[$slug])) {
            return $catalog[$slug];
        }

        if ($categorySlug === 'desert-safari') {
            return [
                'evening-desert-safari-dubai-4x4-land-cruiser-lahbab-dunes.webp',
                'morning-desert-safari-dubai-golden-desert-landscape.webp',
                'dubai-desert-safar-camel-ride-dune-discovery-tourism.avif',
                'dubai-desert-safari-bbq-dune-discovery-tourism.avif',
            ];
        }

        if (in_array($categorySlug, ['city-tours', 'city-tour'], true)) {
            return [
                'dubai-city-tour-burj-khalifa-downtown-skyline-panorama.webp',
                'dubai-city-tour-atlantis-the-palm-resort-waters.webp',
                'abu-dhabi-city-tour-sheikh-zayed-grand-mosque-marble-courtyard.webp',
            ];
        }

        if (in_array($categorySlug, ['cruises', 'water-activity', 'dhow-cruises'], true)) {
            return [
                'dhow-cruise-catamaran-dubai-marina-illuminated-night-skyline.webp',
                'dhow-cruise-dinner-dubai-dune-disovery-tourism.avif',
            ];
        }

        return [
            'evening-desert-safari-dubai-4x4-land-cruiser-lahbab-dunes.webp',
            'evening-desert-safari-dubai-hero.avif',
            'dubai-desert-safari-bbq-dune-discovery-tourism.avif',
        ];
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function itineraries()
    {
        return $this->hasMany(Itinerary::class)->orderBy('priority', 'asc');
    }

    public function tiers()
    {
        return $this->belongsToMany(Tier::class, 'tour_tiers')
            ->withPivot('price', 'old_price', 'child_price', 'price_type', 'guest_count')
            ->orderBy('tiers.priority', 'asc');
    }

    /** @return Collection<int, Tier> */
    public function pricedActiveTiers(): Collection
    {
        return $this->tiers->filter(fn (Tier $tier) => $tier->status === 'active'
            && is_numeric($tier->pivot?->price) && (float) $tier->pivot->price > 0);
    }

    public function scopeForSyndication(Builder $query): Builder
    {
        return $query->where('status', 'active')
            ->whereDoesntHave('seoMeta', fn (Builder $meta) => $meta
                ->whereIn('editorial_status', ['draft', 'in_review', 'needs_revision', 'archived'])
                ->orWhere('robots_directive', 'like', '%noindex%'));
    }

    public function addons()
    {
        return $this->belongsToMany(Addon::class, 'tour_addons')
            ->withPivot('price')
            ->orderBy('addons.priority', 'asc');
    }

    public function contentItems()
    {
        return $this->belongsToMany(ContentItem::class, 'tour_content', 'tour_id', 'content_id')
            ->withPivot('tier_id');
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function availabilityRules()
    {
        return $this->hasMany(TourAvailabilityRule::class);
    }

    public function pricingRules()
    {
        return $this->hasMany(TourPricingRule::class);
    }

    public function costRules()
    {
        return $this->hasMany(TourCostRule::class);
    }

    /**
     * Compute starting price across active tiers dynamically.
     */
    public function getStartingPriceAttribute(): float
    {
        if ($this->relationLoaded('tiers') && $this->tiers->isNotEmpty()) {
            $min = $this->tiers
                ->filter(fn ($t) => ($t->status ?? 'active') === 'active')
                ->map(fn ($t) => (float) ($t->pivot->price ?? 0))
                ->filter(fn (float $price) => $price > 0)
                ->min();
            if ($min !== null && $min > 0) {
                return (float) $min;
            }
        }

        if (! empty($this->slug)) {
            $snapshot = app(DynamicPricingTokenService::class)->getSnapshot();
            $slugMin = $snapshot['tours_by_slug'][strtolower((string) $this->slug)]['min_price'] ?? null;
            if (is_numeric($slugMin) && (float) $slugMin > 0) {
                return (float) $slugMin;
            }
            if (! empty($snapshot['site_min_price']) && (float) $snapshot['site_min_price'] > 0) {
                return (float) $snapshot['site_min_price'];
            }
        }

        return 79.00;
    }
}
