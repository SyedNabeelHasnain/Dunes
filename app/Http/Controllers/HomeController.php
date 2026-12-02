<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Faq;
use App\Models\FaqAssignment;
use App\Models\Review;
use App\Models\Tour;
use App\Services\ReviewMediaGalleryService;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Cache;

class HomeController extends Controller
{
    /**
     * Show the website front home page.
     */
    public function index()
    {
        if (request()->filled('ref') && request()->input('action') === 'checkout') {
            return redirect()->to(localized_route('booking.recover', ['reference' => request()->input('ref')]), 302);
        }

        $currentLocale = app()->getLocale() ?: 'en';

        try {
            $activeTourModels = Tour::where('status', 'active')
                ->with(['tiers', 'category'])
                ->orderBy('priority', 'asc')
                ->get();

            $toursByCategory = $activeTourModels->groupBy('category_id');
            $categories = Category::orderBy('priority', 'asc')->get()->each(function ($category) use ($toursByCategory) {
                $category->setRelation('tours', $toursByCategory->get($category->id, collect())->values());
            });

            $bestsellers = $activeTourModels->where('is_bestseller', true)->values();

            $allActiveTours = $activeTourModels->map(function ($t) {
                $minPrice = $t->tiers->pluck('pivot.price')->filter(function ($p) {
                    return $p !== null && (float) $p > 0;
                })->min();

                if (! $minPrice) {
                    $minPrice = 79;
                }

                return [
                    'id' => (string) $t->id,
                    'name' => $t->name,
                    'slug' => $t->slug,
                    'category_slug' => $t->category ? $t->category->slug : 'desert-safari',
                    'category_name' => $t->category ? $t->category->name : 'Desert Safari',
                    'duration' => $t->duration ?: '4-6 Hours',
                    'rating' => (float) ($t->rating ?: 4.9),
                    'review_count' => (int) ($t->review_count ?: 500),
                    'min_price' => (float) $minPrice,
                    'short_desc' => $t->short_desc ?: 'Top-rated Dubai tour experience.',
                    'is_bestseller' => (bool) $t->is_bestseller,
                    'is_featured' => (bool) $t->is_featured,
                    'priority' => (int) $t->priority,
                ];
            });
        } catch (\Throwable $e) {
            $categories = collect();
            $bestsellers = collect();
            $allActiveTours = collect();
        }

        try {
            $cachedReviews = Cache::remember('site_home_reviews_feed_v2', 3600, function (): array {
                $featured = collect();

                try {
                    // 1. Primary DB query: approved reviews with valid text & reviewer name
                    $dbReviews = Review::where('status', 'approved')
                        ->whereNotNull('review_text')
                        ->where('review_text', '!=', '')
                        ->whereNotNull('reviewer_name')
                        ->where('reviewer_name', '!=', '')
                        ->where('rating', '>=', 4.0)
                        ->orderByRaw('is_featured DESC, rating DESC, published_date DESC')
                        ->limit(40)
                        ->get()
                        ->map(fn ($r) => [
                            'rating' => (float) $r->rating,
                            'source' => (string) $r->source,
                            'review_url' => (string) $r->review_url,
                            'reviewer_name' => (string) $r->reviewer_name,
                            'reviewer_avatar_url' => (string) $r->reviewer_avatar_url,
                            'published_date' => $r->published_date ? (string) $r->published_date : null,
                            'photos' => is_array($r->photos) ? $r->photos : [],
                            'review_title' => (string) $r->review_title,
                            'review_text' => (string) $r->review_text,
                        ]);

                    $featured = collect($dbReviews);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('HomeController review DB query failed: '.$e->getMessage());
                    $featured = collect();
                }

                $googleCount = $featured->where('source', 'google')->count();
                $tripCount = $featured->where('source', 'tripadvisor')->count();

                // 2. Resilient Fallback: If DB returned fewer than 12 reviews for either source, backfill from authentic reviews.json
                if ($googleCount < 12 || $tripCount < 12 || $featured->count() < 24) {
                    $jsonPath = database_path('seeders/data/reviews.json');
                    if (file_exists($jsonPath)) {
                        $rawJson = json_decode(file_get_contents($jsonPath), true) ?: [];
                        $jsonReviews = collect($rawJson)
                            ->filter(fn ($r) => is_array($r) && ! empty($r['review_text']) && ! empty($r['reviewer_name']) && (float) ($r['rating'] ?? 0) >= 4.0);

                        if ($googleCount < 15) {
                            $neededGoogle = 15 - $googleCount;
                            $jsonGoogle = $jsonReviews->where('source', 'google')->take($neededGoogle);
                            $featured = $featured->concat($jsonGoogle);
                        }

                        if ($tripCount < 15) {
                            $neededTrip = 15 - $tripCount;
                            $jsonTrip = $jsonReviews->where('source', 'tripadvisor')->take($neededTrip);
                            $featured = $featured->concat($jsonTrip);
                        }
                    }
                }

                // Store plain arrays only (Laravel 13 serializable_classes=false safe)
                return $featured->unique('review_text')->values()->all();
            });

            if (! is_array($cachedReviews)) {
                Cache::forget('site_home_reviews_feed_v2');
                $cachedReviews = [];
            }

            $reviews = collect($cachedReviews)->map(fn ($item) => is_array($item) ? (object) $item : $item);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('HomeController reviews cache hydrate failed: '.$e->getMessage());
            $reviews = collect();
        }

        try {
            $faqCacheKey = 'site_home_general_faqs_v2_'.$currentLocale;
            $cachedFaqs = Cache::remember($faqCacheKey, 3600, function (): array {
                return Faq::where('status', 'active')
                    ->whereIn('id', FaqAssignment::where('entity_type', 'general')->select('faq_id'))
                    ->orderBy('priority', 'asc')
                    ->limit(6)
                    ->get()
                    ->map(static fn (Faq $f): array => [
                        'id' => (int) $f->id,
                        'question' => (string) $f->question,
                        'answer' => (string) $f->answer,
                    ])
                    ->values()
                    ->all();
            });

            if (! is_array($cachedFaqs)) {
                Cache::forget($faqCacheKey);
                $cachedFaqs = [];
            }

            $faqs = collect($cachedFaqs)->map(fn ($item) => is_array($item) ? (object) $item : $item);
        } catch (\Throwable $e) {
            $faqs = collect();
        }

        $settingsService = app(SettingsService::class);
        $currentYear = date('Y');

        if ($currentLocale === 'en' || empty($currentLocale)) {
            $defaultTitle = "Dubai Desert Safari from AED 79 ({$currentYear}) | Dunes Discovery";
            $defaultDesc = '4.9/5 rated Dubai desert safari from AED 79. Enjoy 4x4 Lahbab red dunes, camel rides, BBQ dinner & hotel pickup. Book now!';
            $defaultKeys = 'dubai desert safari, desert safari dubai, evening desert safari dubai, dune buggy rental dubai, quad biking dubai, dhow cruise dubai, abu dhabi city tour';

            $pageTitle = $settingsService->get('seo_home_title') ?: $defaultTitle;
            $pageDesc = $settingsService->get('seo_home_description') ?: $defaultDesc;
            $pageKeys = $settingsService->get('seo_home_keywords') ?: $defaultKeys;
            $canonical = rtrim(route('home'), '/').'/';
        } else {
            $pageTitle = $settingsService->get("seo_home_title_{$currentLocale}") ?: __('ui.seo.home_title', ['year' => $currentYear]);
            $pageDesc = $settingsService->get("seo_home_description_{$currentLocale}") ?: __('ui.seo.home_description');
            $pageKeys = $settingsService->get("seo_home_keywords_{$currentLocale}") ?: __('ui.seo.home_keywords');
            $canonical = url('/'.$currentLocale);
        }

        $ogImageSetting = $settingsService->get('seo_home_og_image');
        $ogImage = resolve_og_image($ogImageSetting, 'images/evening-desert-safari-dubai-dune-discovery-tourism.avif');

        try {
            $galleryItems = app(ReviewMediaGalleryService::class)->getHomepageItems(12);
        } catch (\Throwable $e) {
            $galleryItems = [];
        }

        try {
            $galleryService = app(ReviewMediaGalleryService::class);
            $videoReviews = $galleryService->getHomepageVideoReviews();
            $totalVideoReviewsCount = $galleryService->getTotalVideoReviewsCount();
        } catch (\Throwable $e) {
            $videoReviews = [];
            $totalVideoReviewsCount = 0;
        }

        $pageRobots = ! empty(request()->query())
            ? 'noindex, follow'
            : 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';

        return view('index', compact('categories', 'bestsellers', 'reviews', 'faqs', 'allActiveTours', 'galleryItems', 'videoReviews', 'totalVideoReviewsCount', 'pageTitle', 'pageDesc', 'pageKeys', 'canonical', 'ogImage', 'pageRobots'));
    }
}
