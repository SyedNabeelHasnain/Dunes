<?php

namespace App\Http\Controllers;

use App\Models\Review;
use App\Models\Tour;
use App\Services\AdLandingPageService;
use App\Services\CityAdLandingPageService;
use App\Services\DynamicPricingTokenService;
use App\Support\SchemaCache;
use Illuminate\Support\Facades\Log;

class AdLandingController extends Controller
{
    /**
     * Display a dedicated high-relevancy paid-search landing page (/safari/{slug}).
     */
    public function show(string $slug)
    {
        $landing = AdLandingPageService::find($slug);
        if (! $landing) {
            abort(404);
        }

        $tour = Tour::where('slug', $landing['tour_slug'])
            ->where('status', 'active')
            ->with(['tiers' => function ($q) {
                $q->where('status', 'active')->orderBy('priority', 'asc');
            }])
            ->first();

        if (! $tour) {
            $tour = Tour::where('status', 'active')
                ->with(['tiers' => function ($q) {
                    $q->where('status', 'active')->orderBy('priority', 'asc');
                }])
                ->orderBy('priority', 'asc')
                ->first();
        }

        $tiers = $tour
            ? $tour->tiers->filter(fn ($t) => ($t->pivot?->price ?? 0) > 0)->sortBy('priority')->values()
            : collect();

        $landing = app(DynamicPricingTokenService::class)->resolveArray($landing, $tour);

        $preferredTier = null;
        if (! empty($landing['preferred_tier_slug']) && $tiers->isNotEmpty()) {
            $preferredTier = $tiers->firstWhere('slug', $landing['preferred_tier_slug']);
        }
        if (! $preferredTier && $tiers->isNotEmpty()) {
            $preferredTier = $tiers->firstWhere('is_popular', true)
                ?? $tiers->firstWhere('is_popular', 1)
                ?? $tiers->first();
        }

        $minPrice = $tiers->isNotEmpty()
            ? (float) $tiers->min(fn ($t) => (float) ($t->pivot?->price ?? 0))
            : (float) ($tour?->min_price ?? 79);

        $reviews = collect();
        $reviewCount = 495;
        $reviewAvg = 5.0;
        try {
            if (SchemaCache::hasTable('reviews')) {
                $approvedCount = Review::where('status', 'approved')->count();
                if ($approvedCount > 0) {
                    $reviewCount = $approvedCount;
                    $reviewAvg = round((float) Review::where('status', 'approved')->avg('rating'), 1);
                }
                $reviews = Review::publiclyVisible()
                    ->whereNotNull('review_text')
                    ->where('review_text', '!=', '')
                    ->orderBy('published_date', 'desc')
                    ->limit(3)
                    ->get();
            }
        } catch (\Throwable $e) {
            Log::debug('AdLandingController safari landing reviews load failed', ['slug' => $slug, 'error' => $e->getMessage()]);
        }

        $pageTitle = $landing['meta_title'];
        $pageDesc = $landing['meta_description'];
        $canonical = url('/'.ltrim((string) $landing['tour_slug'], '/'));
        // Paid search landing pages are intentionally excluded from organic search indexing to avoid SEO cannibalization;
        // Google Ads Quality Score evaluates landing page relevance and speed independently of robots noindex.
        $pageRobots = 'noindex, follow';
        $ogImage = resolve_og_image($landing['hero_image'] ?? null, 'images/evening-desert-safari-dubai-dune-discovery-tourism.avif');
        $landingUrl = url('/safari/'.$landing['slug']);

        return view('landing.safari-ad', compact(
            'landing',
            'tour',
            'tiers',
            'preferredTier',
            'minPrice',
            'reviews',
            'reviewCount',
            'reviewAvg',
            'pageTitle',
            'pageDesc',
            'canonical',
            'pageRobots',
            'ogImage',
            'landingUrl'
        ));
    }

    /**
     * Display a dedicated high-relevancy paid-search landing page for Dubai & Abu Dhabi City Tours (/city/{slug}).
     */
    public function showCity(string $slug)
    {
        $landing = CityAdLandingPageService::find($slug);
        if (! $landing) {
            abort(404);
        }

        $tour = Tour::where('slug', $landing['tour_slug'])
            ->where('status', 'active')
            ->with([
                'tiers' => function ($q) {
                    $q->where('status', 'active')->orderBy('priority', 'asc');
                },
                'addons' => function ($q) {
                    $q->where('status', 'active')->orderBy('priority', 'asc');
                },
            ])
            ->first();

        if (! $tour) {
            abort(404);
        }

        $tiers = $tour->tiers->filter(fn ($t) => ($t->pivot?->price ?? 0) > 0)->sortBy('priority')->values();
        $addons = $tour->addons->filter(fn ($a) => (float) ($a->pivot?->price ?? $a->default_price ?? 0) > 0)->values();
        $landing = app(DynamicPricingTokenService::class)->resolveArray($landing, $tour);

        $preferredTier = null;
        if (! empty($landing['preferred_tier_slug']) && $tiers->isNotEmpty()) {
            $preferredTier = $tiers->firstWhere('slug', $landing['preferred_tier_slug']);
        }
        if (! $preferredTier && $tiers->isNotEmpty()) {
            $preferredTier = $tiers->firstWhere('is_popular', true)
                ?? $tiers->firstWhere('is_popular', 1)
                ?? $tiers->first();
        }

        $minPrice = $tiers->isNotEmpty()
            ? (float) $tiers->min(fn ($t) => (float) ($t->pivot?->price ?? 0))
            : (float) $tour->starting_price;

        $reviews = collect();
        $reviewCount = 495;
        $reviewAvg = 5.0;
        try {
            if (SchemaCache::hasTable('reviews')) {
                $approvedCount = Review::where('status', 'approved')->count();
                if ($approvedCount > 0) {
                    $reviewCount = $approvedCount;
                    $reviewAvg = round((float) Review::where('status', 'approved')->avg('rating'), 1);
                }
                $reviews = Review::publiclyVisible()
                    ->whereNotNull('review_text')
                    ->where('review_text', '!=', '')
                    ->orderBy('published_date', 'desc')
                    ->limit(3)
                    ->get();
            }
        } catch (\Throwable $e) {
            Log::debug('AdLandingController city landing reviews load failed', ['slug' => $slug, 'error' => $e->getMessage()]);
        }

        $pageTitle = $landing['meta_title'];
        $pageDesc = $landing['meta_description'];
        $canonical = url('/'.ltrim((string) $landing['tour_slug'], '/'));
        $pageRobots = 'noindex, follow';
        $ogImage = resolve_og_image($landing['hero_image'] ?? null, 'images/dubai-city-tour-hero.avif');
        $landingUrl = url('/city/'.$landing['slug']);

        return view('landing.city-ad', compact(
            'landing',
            'tour',
            'tiers',
            'addons',
            'preferredTier',
            'minPrice',
            'reviews',
            'reviewCount',
            'reviewAvg',
            'pageTitle',
            'pageDesc',
            'canonical',
            'pageRobots',
            'ogImage',
            'landingUrl'
        ));
    }
}
