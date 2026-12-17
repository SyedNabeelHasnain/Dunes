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

        $settingsService = app(SettingsService::class);
        $showProviderReviewsOnHome = $settingsService->get('reviews_show_provider_on_home', '1') !== '0';

        try {
            $cachedReviews = Cache::remember(Review::HOMEPAGE_CACHE_KEY, 3600, function () use ($showProviderReviewsOnHome): array {
                return Review::homepageApproved($showProviderReviewsOnHome)
                    ->whereNotNull('review_text')
                    ->where('review_text', '!=', '')
                    ->whereNotNull('reviewer_name')
                    ->where('reviewer_name', '!=', '')
                    ->orderByDesc('published_date')
                    ->orderByDesc('is_featured')
                    ->orderByDesc('id')
                    ->limit(12)
                    ->get(['reviewer_name', 'rating', 'review_title', 'review_text', 'source', 'published_date', 'review_url', 'is_local_guide'])
                    ->map(static fn (Review $r): array => [
                        'reviewer_name' => (string) $r->reviewer_name,
                        'rating' => (float) $r->rating,
                        'review_title' => (string) ($r->review_title ?? ''),
                        'review_text' => (string) $r->review_text,
                        'source' => (string) ($r->source ?: 'website'),
                        'published_date' => $r->published_date ? $r->published_date->format('Y-m-d') : null,
                        'review_url' => (string) ($r->review_url ?? ''),
                        'is_local_guide' => (bool) $r->is_local_guide,
                    ])
                    ->values()
                    ->all();
            });
            $reviews = is_array($cachedReviews) ? $cachedReviews : [];
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Homepage review feed unavailable: '.$e->getMessage());
            $reviews = [];
        }

        try {
            $homepageReviewStats = Cache::remember(Review::HOMEPAGE_STATS_CACHE_KEY, 3600, function () use ($showProviderReviewsOnHome, $settingsService): array {
                $googleDbCount = Review::where('source', 'google')->where('status', 'approved')->count();
                $taDbCount = Review::where('source', 'tripadvisor')->where('status', 'approved')->count();
                $googleSettingCount = (int) ($settingsService->get('google_place_user_ratings_total', '0') ?: 0);
                $taSettingCount = (int) ($settingsService->get('tripadvisor_reviews_count', '0') ?: 0);
                $googleRating = (float) ($settingsService->get('google_place_rating', '5.0') ?: 5.0);
                $taRating = (float) ($settingsService->get('tripadvisor_rating', '5.0') ?: 5.0);

                return [
                    'show_provider' => $showProviderReviewsOnHome,
                    'total_approved' => Review::homepageApproved($showProviderReviewsOnHome)->count(),
                    'google_count' => max($googleDbCount, $googleSettingCount),
                    'google_rating' => round($googleRating, 1),
                    'tripadvisor_count' => max($taDbCount, $taSettingCount),
                    'tripadvisor_rating' => round($taRating, 1),
                ];
            });
            if (! is_array($homepageReviewStats)) {
                $homepageReviewStats = [];
            }
        } catch (\Throwable $e) {
            $homepageReviewStats = [];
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

            $faqs = collect($cachedFaqs)->map(static function ($item) use ($currentLocale) {
                $obj = is_array($item) ? (object) $item : clone $item;
                $obj->question = resolve_pricing_tokens((string) ($obj->question ?? ''), null, $currentLocale);
                $obj->answer = resolve_pricing_tokens((string) ($obj->answer ?? ''), null, $currentLocale);

                return $obj;
            });
        } catch (\Throwable $e) {
            $faqs = collect();
        }

        $currentYear = date('Y');

        if ($currentLocale === 'en' || empty($currentLocale)) {
            $defaultTitle = "Dubai Desert Safari from {{min_price:evening-desert-safari-dubai|AED 79}} ({$currentYear}) | Dunes Discovery";
            $defaultDesc = '4.9/5 rated Dubai desert safari from {{min_price:evening-desert-safari-dubai|AED 79}}. Enjoy 4x4 Lahbab red dunes, camel rides, BBQ dinner & hotel pickup. Book now!';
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

        $pageTitle = resolve_pricing_tokens((string) $pageTitle, null, $currentLocale);
        $pageDesc = resolve_pricing_tokens((string) $pageDesc, null, $currentLocale);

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

        return view('index', compact('categories', 'bestsellers', 'reviews', 'homepageReviewStats', 'faqs', 'allActiveTours', 'galleryItems', 'videoReviews', 'totalVideoReviewsCount', 'pageTitle', 'pageDesc', 'pageKeys', 'canonical', 'ogImage', 'pageRobots'));
    }
}
