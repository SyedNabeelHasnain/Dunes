<?php

namespace App\Http\Controllers;

use App\Models\BlogPost;
use App\Models\Booking;
use App\Models\Category;
use App\Models\Faq;
use App\Models\FaqAssignment;
use App\Models\Review;
use App\Models\SearchLog;
use App\Models\Tier;
use App\Models\Tour;
use App\Models\WikiArticle;
use App\Services\ReviewMediaGalleryService;
use App\Services\SettingsService;
use App\Services\TourGlanceService;
use App\Support\SchemaCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TourController extends Controller
{
    /**
     * Display the tour catalog.
     */
    public function index(Request $request)
    {
        if ($request->filled('q') || $request->filled('search')) {
            $searchTerm = trim((string) ($request->input('q') ?? $request->input('search')));

            return redirect()->to(localized_route('tours.search', ['q' => $searchTerm]), 301);
        }

        $selectedCategorySlug = $request->input('category');
        $categories = Category::orderBy('priority', 'asc')->get();
        $tours = Tour::where('status', 'active')
            ->with(['tiers', 'category'])
            ->orderBy('priority', 'asc')
            ->get();

        $settingsService = app(SettingsService::class);
        $currentLocale = app()->getLocale();
        $currentYear = date('Y');

        if ($currentLocale === 'en' || empty($currentLocale)) {
            $defaultTitle = "Dubai Desert Safari & City Tours ({$currentYear}) | Dunes Discovery";
            $defaultDesc = 'Compare certified Dubai desert safaris, 1000cc dune buggies, quad bikes & dhow cruises. Instant voucher & free cancellation.';
            $defaultKeys = 'dubai desert safari tours, dune buggy dubai, quad biking dubai, dhow cruise dubai, abu dhabi city tour';

            $pageTitle = $settingsService->get('seo_tours_title') ?: $defaultTitle;
            $pageDesc = $settingsService->get('seo_tours_description') ?: $defaultDesc;
            $pageKeys = $settingsService->get('seo_tours_keywords') ?: $defaultKeys;
        } else {
            $pageTitle = $settingsService->get("seo_tours_title_{$currentLocale}") ?: __('ui.seo.tours_title', ['year' => $currentYear]);
            $pageDesc = $settingsService->get("seo_tours_description_{$currentLocale}") ?: __('ui.seo.tours_description');
            $pageKeys = $settingsService->get("seo_tours_keywords_{$currentLocale}") ?: __('ui.seo.tours_keywords');
        }

        $ogImageSetting = $settingsService->get('seo_tours_og_image');
        $ogImage = resolve_og_image($ogImageSetting, 'images/dubai-desert-safari-tour-dune-discovery-tourism.avif');
        $canonical = localized_route('tours.index');
        $pageRobots = (! empty($selectedCategorySlug) || ! empty($request->query()))
            ? 'noindex, follow'
            : 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';

        $recentTourBookingCounts = $this->getRecentTourBookingCounts();

        return view('tours.index', compact('categories', 'tours', 'selectedCategorySlug', 'recentTourBookingCounts', 'pageTitle', 'pageDesc', 'pageKeys', 'canonical', 'ogImage', 'pageRobots'));
    }

    /**
     * Real 24-hour booking counts per tour (never fabricated synthetic numbers).
     *
     * @return array<int, int>
     */
    protected function getRecentTourBookingCounts(): array
    {
        try {
            if (! SchemaCache::hasTable('bookings')) {
                return [];
            }

            return Cache::remember('site_recent_tour_booking_counts_24h', 300, function (): array {
                return Booking::where('created_at', '>=', now()->subHours(24))
                    ->whereNotIn('status', ['cancelled', 'draft', 'incomplete'])
                    ->whereNotNull('tour_id')
                    ->select('tour_id', DB::raw('COUNT(*) as cnt'))
                    ->groupBy('tour_id')
                    ->pluck('cnt', 'tour_id')
                    ->map(fn ($v) => (int) $v)
                    ->all();
            });
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Persist internal search query telemetry (non-blocking).
     */
    protected function recordSearchLog(Request $request, string $rawQuery, string $scope, int $resultsCount, bool $isZeroResult): void
    {
        try {
            $normalized = mb_strtolower(trim($rawQuery), 'UTF-8');
            if (mb_strlen($normalized, 'UTF-8') < 2 || ! SchemaCache::hasTable('search_logs')) {
                return;
            }

            SearchLog::create([
                'query_normalized' => mb_substr($normalized, 0, 255, 'UTF-8'),
                'raw_query' => mb_substr(trim($rawQuery), 0, 255, 'UTF-8'),
                'scope' => $scope,
                'locale' => app()->getLocale() ?: 'en',
                'results_count' => max(0, $resultsCount),
                'is_zero_result' => $isZeroResult,
                'client_ip_hash' => hash('sha256', (string) $request->ip().'|'.(string) config('app.key')),
                'searched_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::debug('TourController search log persistence failed', ['error' => $e->getMessage()]);
        }
    }

    public function showBuggy(...$params)
    {
        return $this->show('dune-buggy-rental-dubai');
    }

    /**
     * Display details for a specific tour.
     */
    public function show(...$params)
    {
        $slug = (string) end($params);

        // Handle legacy tour & policy slug redirects across all locales (301 Permanent)
        $legacySlugRedirects = [
            'morning-desert-safari' => fn () => localized_route('tours.show', 'morning-desert-safari-dubai'),
            'overnight-desert-safari' => fn () => localized_route('tours.show', 'overnight-desert-safari-dubai'),
            'evening-desert-safari' => fn () => localized_route('tours.show', 'evening-desert-safari-dubai'),
            'copy-of-dubai-city-tour-1' => fn () => localized_route('tours.show', 'dubai-city-tour'),
            'luxury-vip-desert-safari-dubai' => fn () => localized_route('tours.show', 'evening-desert-safari-dubai'),
            'vip-desert-safari-dubai' => fn () => localized_route('tours.show', 'evening-desert-safari-dubai'),
            'desert-safari-dubai' => fn () => localized_route('tours.show', 'evening-desert-safari-dubai'),
            'dubai-desert-safari' => fn () => localized_route('tours.show', 'evening-desert-safari-dubai'),
            'desert-safari' => fn () => localized_route('tours.show', 'evening-desert-safari-dubai'),
            'safari-dubai' => fn () => localized_route('tours.show', 'evening-desert-safari-dubai'),
            'desert-safaris-dubai' => fn () => localized_route('tours.index'),
            'dubai-desert-safaris' => fn () => localized_route('tours.index'),
            'packages' => fn () => localized_route('tours.index'),
            'tour' => fn () => localized_route('tours.index'),
            'dubai-marina-dhow-cruise' => fn () => localized_route('tours.show', 'dhow-cruise-catamaran-cruise-dinner-dubai'),
            'ocean-empress-dhow-cruise' => fn () => localized_route('tours.show', 'dhow-cruise-catamaran-cruise-dinner-dubai'),
            'dhow-cruise-marina' => fn () => localized_route('tours.show', 'dhow-cruise-catamaran-cruise-dinner-dubai'),
            'dhow-cruise-dubai' => fn () => localized_route('tours.show', 'dhow-cruise-catamaran-cruise-dinner-dubai'),
            'dhow-cruise' => fn () => localized_route('tours.show', 'dhow-cruise-catamaran-cruise-dinner-dubai'),
            'abu-dhabi-city-tour' => fn () => localized_route('tours.show', 'abu-dhabi-city-tour-from-dubai'),
            'abu-dhabi-tour' => fn () => localized_route('tours.show', 'abu-dhabi-city-tour-from-dubai'),
            'city-tour-dubai' => fn () => localized_route('tours.show', 'dubai-city-tour'),
            'dubai-city-tours' => fn () => localized_route('tours.show', 'dubai-city-tour'),
            'quad-bike-tour-dubai' => fn () => localized_route('tours.show', 'desert-safari-quad-biking-dubai'),
            'quad-biking-safari' => fn () => localized_route('tours.show', 'desert-safari-quad-biking-dubai'),
            'quad-biking-dubai' => fn () => localized_route('tours.show', 'desert-safari-quad-biking-dubai'),
            'quad-bike-dubai' => fn () => localized_route('tours.show', 'desert-safari-quad-biking-dubai'),
            'quad-biking' => fn () => localized_route('tours.show', 'desert-safari-quad-biking-dubai'),
            'buggy-tour-dubai' => fn () => localized_route('tours.buggy'),
            'dune-buggy-dubai' => fn () => localized_route('tours.buggy'),
            'dune-buggy-rental' => fn () => localized_route('tours.buggy'),
            'dune-buggies-dubai' => fn () => localized_route('tours.buggy'),
            'custom-safari' => fn () => localized_route('tours.customizer'),
            'pricing-guide' => fn () => localized_route('rate-card'),
            'pricing' => fn () => localized_route('rate-card'),
            'faqs' => fn () => localized_route('faq'),
            'terms' => fn () => localized_route('terms'),
            'terms-and-conditions' => fn () => localized_route('terms'),
            'terms-conditions' => fn () => localized_route('terms'),
            'privacy' => fn () => localized_route('privacy'),
            'cookies' => fn () => localized_route('cookies'),
            'refund-policy' => fn () => localized_route('cancellation'),
            'cancellation-policy' => fn () => localized_route('cancellation'),
            'payment-policy' => fn () => localized_route('payment.security'),
            'payment-security' => fn () => localized_route('payment.security'),
            'security-policy' => fn () => localized_route('payment.security'),
            'waiver' => fn () => localized_route('safety.waiver'),
            'safety-waiver' => fn () => localized_route('safety.waiver'),
            'safety-policy' => fn () => localized_route('safety.waiver'),
            'ai-policy' => fn () => localized_route('ai.editorial'),
            'editorial-policy' => fn () => localized_route('ai.editorial'),
            'sustainability' => fn () => localized_route('responsible.tourism'),
            'responsible-tourism' => fn () => localized_route('responsible.tourism'),
        ];

        if (isset($legacySlugRedirects[$slug])) {
            $targetUrl = $legacySlugRedirects[$slug]();
            $queryString = request()->getQueryString();
            if ($queryString) {
                $targetUrl .= (str_contains($targetUrl, '?') ? '&' : '?').$queryString;
            }

            return redirect()->to($targetUrl, 301);
        }

        // Support Wix/legacy imported slugs starting with 'copy-of-'
        if (str_starts_with($slug, 'copy-of-')) {
            $cleaned = preg_replace('/^copy-of-/', '', $slug);
            $cleaned = preg_replace('/-\d+$/', '', $cleaned);
            $matched = Tour::where('slug', $cleaned)->exists() ? $cleaned : 'dubai-city-tour';
            $targetUrl = localized_route('tours.show', $matched);
            $queryString = request()->getQueryString();
            if ($queryString) {
                $targetUrl .= (str_contains($targetUrl, '?') ? '&' : '?').$queryString;
            }

            return redirect()->to($targetUrl, 301);
        }

        $query = Tour::where('slug', $slug)
            ->with(['itineraries', 'tiers', 'addons', 'contentItems', 'category']);

        $isStaff = auth()->check() && in_array(
            (string) (auth()->user()->role ?? ''),
            ['super_admin', 'admin', 'editor', 'marketing_seo', 'ops_dispatcher'],
            true
        );
        if (! $isStaff) {
            $query->where('status', 'active');
        }

        $tour = $query->first();

        if (! $tour) {
            if (BlogPost::publiclyPublished()->where('slug', $slug)->exists()) {
                return redirect()->to(localized_route('blog.show', $slug), 301);
            }

            abort(404);
        }

        // Resolve tour-accurate Glance profile up front (also guides safe FAQ fallback if a tour has 0 tour FAQs)
        $tourGlance = app(TourGlanceService::class)->forTour($tour);

        // Separate content items by type
        $highlights = $tour->contentItems->where('type', 'highlight')->sortBy('priority');
        $inclusions = $tour->contentItems->where('type', 'inclusion')->sortBy('priority');
        $exclusions = $tour->contentItems->where('type', 'exclusion')->sortBy('priority');

        // Fetch assigned FAQs
        $faqIds = FaqAssignment::where('entity_type', 'tour')
            ->where('entity_id', $tour->id)
            ->pluck('faq_id');

        $faqs = Faq::whereIn('id', $faqIds)
            ->where('status', 'active')
            ->orderBy('priority', 'asc')
            ->get();

        // Safe fallback to general FAQs if no specific tour FAQs are assigned
        if ($faqs->isEmpty()) {
            $generalFaqIds = FaqAssignment::where('entity_type', 'general')
                ->pluck('faq_id');

            $fallbackCandidates = Faq::whereIn('id', $generalFaqIds)
                ->where('status', 'active')
                ->orderBy('priority', 'asc')
                ->get();

            $profile = (string) ($tourGlance['profile'] ?? '');
            $isNonDesert = in_array($profile, [
                TourGlanceService::PROFILE_DUBAI_CITY,
                TourGlanceService::PROFILE_ABU_DHABI_CITY,
                TourGlanceService::PROFILE_DINNER_CRUISE,
            ], true);
            $isNoBbqDesert = in_array($profile, [
                TourGlanceService::PROFILE_MORNING_SAFARI,
                TourGlanceService::PROFILE_DUNE_BUGGY,
            ], true);

            if ($isNonDesert || $isNoBbqDesert) {
                $fallbackCandidates = $fallbackCandidates->reject(static function (Faq $faq) use ($isNonDesert, $profile): bool {
                    $text = strtolower((string) $faq->getTranslation('question', 'en').' '.(string) $faq->getTranslation('answer', 'en'));
                    if ($isNonDesert && preg_match('/\b(desert safari|dune bashing|bbq dinner|bbq|sandboarding|desert)\b/i', $text)) {
                        return true;
                    }
                    if (in_array($profile, [TourGlanceService::PROFILE_DUBAI_CITY, TourGlanceService::PROFILE_ABU_DHABI_CITY], true) && preg_match('/\b(vegetarian|buffet)\b/i', $text)) {
                        return true;
                    }
                    if ($profile === TourGlanceService::PROFILE_DUNE_BUGGY && preg_match('/\b(bbq dinner|bbq|children aged 3|aged 3\+|standard,\s*premium\s*and\s*vip)\b/i', $text)) {
                        return true;
                    }
                    if ($profile === TourGlanceService::PROFILE_MORNING_SAFARI && preg_match('/\b(bbq dinner|bbq|vegetarian)\b/i', $text)) {
                        return true;
                    }

                    return false;
                })->values();
            }

            $faqs = $fallbackCandidates->take(6);
        }

        // Fetch related tours (same category, excluding current tour)
        $relatedTours = Tour::where('category_id', $tour->category_id)
            ->where('id', '!=', $tour->id)
            ->where('status', 'active')
            ->with(['tiers', 'category'])
            ->orderBy('priority', 'asc')
            ->limit(3)
            ->get();

        // If not enough related tours, fill with other featured/bestseller tours
        if ($relatedTours->count() < 3) {
            $extraTours = Tour::where('id', '!=', $tour->id)
                ->where('status', 'active')
                ->whereNotIn('id', $relatedTours->pluck('id'))
                ->with(['tiers', 'category'])
                ->orderBy('is_featured', 'desc')
                ->orderBy('priority', 'asc')
                ->limit(3 - $relatedTours->count())
                ->get();

            $relatedTours = $relatedTours->concat($extraTours);
        }

        // Dynamic High-CTR SEO Metadata
        $minPrice = $tour->pricedActiveTiers()->min('pivot.price') ?? 0;
        $currentYear = date('Y');
        $currentLocale = app()->getLocale();

        $priceText = $minPrice > 0 ? __('ui.common.from').' '.__('ui.common.aed').' '.number_format($minPrice) : 'Best Rates';
        $hasLocaleMetaTitle = $currentLocale && $currentLocale !== 'en' && method_exists($tour, 'hasTranslation') && $tour->hasTranslation('meta_title', $currentLocale);
        $hasLocaleMetaDesc = $currentLocale && $currentLocale !== 'en' && method_exists($tour, 'hasTranslation') && $tour->hasTranslation('meta_desc', $currentLocale);

        if ($currentLocale && $currentLocale !== 'en') {
            $pageTitle = $hasLocaleMetaTitle
                ? $tour->getTranslation('meta_title', $currentLocale)
                : "{$tour->name} ({$currentYear}) — {$priceText} | Dunes Discovery";
            $pageDesc = $hasLocaleMetaDesc
                ? $tour->getTranslation('meta_desc', $currentLocale)
                : "{$tour->name} — {$priceText}. ".Str::limit(strip_tags($tour->short_desc ?? ''), 130);
        } else {
            $enPriceText = $minPrice > 0 ? 'From AED '.number_format($minPrice) : 'Best Rates';
            $pageTitle = $tour->meta_title ?: "{$tour->name} Dubai {$currentYear}: {$enPriceText} | Dunes Discovery";
            $defaultDesc = trim($tourGlance['default_meta_desc'].' '.$enPriceText.'.');
            $pageDesc = $tour->meta_desc ?: (strlen($tour->short_desc ?? '') > 50 ? strip_tags($tour->short_desc) : $defaultDesc);
        }

        $pageTitle = resolve_pricing_tokens((string) $pageTitle, $tour, $currentLocale);
        $pageDesc = resolve_pricing_tokens((string) $pageDesc, $tour, $currentLocale);

        $pageKeys = $tour->meta_keywords ?: strtolower("{$tour->name}, {$tour->name} dubai, book {$tour->name}, desert safari dubai, dubai tours {$currentYear}");
        $canonical = ($currentLocale && $currentLocale !== 'en') ? url('/'.$currentLocale.'/'.$tour->slug) : url('/'.$tour->slug);
        $pageRobots = (! empty(request()->query()))
            ? 'noindex, follow'
            : 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';

        $ogImage = resolve_tour_image($tour->og_image ?: ($tour->hero_image ?: 'evening-desert-safari-dubai-dune-discovery-tourism.avif'));

        $tourReviews = Review::publiclyVisible()->forTour($tour->id);
        $tourReviewSummary = (clone $tourReviews)->ratingAggregate()->first();
        $approvedReviews = $tourReviews
            ->latest('published_date')
            ->take(6)
            ->get();

        // Track form load timestamp for analytics
        session(["form_load.booking_{$tour->id}" => microtime(true)]);

        try {
            $tourGalleryItems = app(ReviewMediaGalleryService::class)->getTourItems($tour, 8);
        } catch (\Throwable $e) {
            $tourGalleryItems = [];
        }

        try {
            $tourVideoReviews = app(ReviewMediaGalleryService::class)->getTourVideoReviews($tour, 4);
        } catch (\Throwable $e) {
            $tourVideoReviews = [];
        }

        return view('tours.show', compact('tour', 'tourGlance', 'highlights', 'inclusions', 'exclusions', 'faqs', 'relatedTours', 'pageTitle', 'pageDesc', 'pageKeys', 'canonical', 'pageRobots', 'ogImage', 'minPrice', 'approvedReviews', 'tourReviewSummary', 'tourGalleryItems', 'tourVideoReviews'));
    }

    /**
     * Search tours with dynamic SERP query matching & GEO intent optimization.
     */
    public function search(Request $request)
    {
        $rawQuery = (string) ($request->input('q') ?? $request->input('search') ?? '');
        $cleanQuery = trim(preg_replace('/[^\p{L}\p{N}\s\-\+\&]/u', ' ', strip_tags($rawQuery)));
        $cleanQuery = preg_replace('/\s+/', ' ', $cleanQuery);

        if ($request->ajax() || $request->wantsJson()) {
            return $this->liveSearch($request);
        }

        if (empty($cleanQuery)) {
            return redirect()->to(localized_route('tours.index'), 301);
        }

        $categories = Category::orderBy('priority', 'asc')->get();
        $allActiveTours = Tour::where('status', 'active')->with(['tiers', 'category'])->get();

        // 1. Intent Detection
        $intent = $this->analyzeSearchIntent($cleanQuery);

        // 2. Score and Rank Tours based on Search Query & Intent
        $scoredTours = $this->scoreAndRankTours($allActiveTours, $cleanQuery, $intent);

        // Apply optional faceted search filters (category, max_price, sort)
        $selectedCategory = trim((string) $request->input('category', ''));
        $maxPriceFilter = $request->filled('max_price') && is_numeric($request->input('max_price'))
            ? max(0.0, (float) $request->input('max_price'))
            : null;
        $sortBy = (string) $request->input('sort', 'relevance');

        if ($selectedCategory !== '' && $selectedCategory !== 'all') {
            $scoredTours = $scoredTours->filter(function ($tour) use ($selectedCategory) {
                $catSlug = strtolower((string) ($tour->category?->slug ?? ''));
                $catName = strtolower((string) ($tour->category?->name ?? ''));

                return $catSlug === strtolower($selectedCategory) || $catName === strtolower($selectedCategory);
            })->values();
        }

        if ($maxPriceFilter !== null && $maxPriceFilter > 0) {
            $scoredTours = $scoredTours->filter(function ($tour) use ($maxPriceFilter) {
                $price = (float) ($tour->tiers->min('pivot.price') ?? $tour->starting_price ?? 0);

                return $price > 0 && $price <= $maxPriceFilter;
            })->values();
        }

        if ($sortBy === 'price_asc') {
            $scoredTours = $scoredTours->sortBy(fn ($t) => (float) ($t->tiers->min('pivot.price') ?? $t->starting_price ?? 999999))->values();
        } elseif ($sortBy === 'price_desc') {
            $scoredTours = $scoredTours->sortByDesc(fn ($t) => (float) ($t->tiers->min('pivot.price') ?? $t->starting_price ?? 0))->values();
        } elseif ($sortBy === 'rating') {
            $scoredTours = $scoredTours->sortByDesc(fn ($t) => (float) ($t->rating ?? 0))->values();
        }

        $matchedCount = $scoredTours->count();
        $isFallback = false;
        if ($scoredTours->isEmpty()) {
            $isFallback = true;
            // Graceful fallback to top 3 active bestsellers
            $tours = Tour::where('status', 'active')
                ->where(function ($q) {
                    $q->where('is_bestseller', true)->orWhere('is_featured', true);
                })
                ->with(['tiers', 'category'])
                ->orderBy('priority', 'asc')
                ->take(3)
                ->get();

            if ($tours->isEmpty()) {
                $tours = Tour::where('status', 'active')->with(['tiers', 'category'])->take(3)->get();
            }
        } else {
            $tours = $scoredTours;
        }

        $this->recordSearchLog($request, $cleanQuery, 'tours', $matchedCount, $isFallback);
        $recentTourBookingCounts = $this->getRecentTourBookingCounts();

        // 3. Dynamic Price Calculation
        $minPrice = $tours->flatMap->tiers->min('pivot.price') ?? 120;
        if ($minPrice <= 0) {
            $minPrice = 120;
        }

        $displayQuery = Str::headline($cleanQuery);
        $currentYear = date('Y');

        // 4. Exact-Query SERP Snippets (Triggers Google Query Bolding + Higher CTR)
        $priceText = 'from AED '.number_format($minPrice);
        $pageTitle = "{$displayQuery} Dubai ({$currentYear} Deals {$priceText}) | Dunes Discovery";
        $pageDesc = "Looking for {$displayQuery}? Compare verified Dubai desert safari packages with 4x4 hotel pickup, 5-star live BBQ dinner, and instant confirmation. DET Licensed #1430583.";
        $pageKeys = strtolower("{$cleanQuery}, {$cleanQuery} dubai, best {$cleanQuery} dubai, desert safari dubai, dunes discovery");
        $canonical = localized_route('tours.search');
        $pageRobots = 'noindex, follow';

        $ogImage = asset('images/desert-safari-poster.avif');
        if ($tours->isNotEmpty() && $tours->first()->hero_image) {
            $imgFile = preg_replace('/\.(jpg|jpeg|png|webp)$/i', '.avif', $tours->first()->hero_image);
            $ogImage = asset('images/'.$imgFile);
        }

        // 5. Generative Engine Optimization (GEO) Direct-Answer Synthesis
        $aiOverview = $this->generateGeoDirectAnswer($cleanQuery, $intent, $minPrice, $tours->count());
        if ($isFallback) {
            $aiOverview['title'] = 'Recommended Dubai Desert Safaris (Bestsellers)';
            $aiOverview['summary'] = "While no specific package directly matches \"{$displayQuery}\", here are Dubai's highest-rated desert safari adventures. Each package includes 4x4 hotel transfers, red dune bashing in Lahbab, 5-star halal live BBQ dinner, and live entertainment shows.";
        }

        return view('tours.search', compact(
            'cleanQuery',
            'displayQuery',
            'tours',
            'categories',
            'selectedCategory',
            'maxPriceFilter',
            'sortBy',
            'recentTourBookingCounts',
            'intent',
            'isFallback',
            'minPrice',
            'aiOverview',
            'pageTitle',
            'pageDesc',
            'pageKeys',
            'canonical',
            'pageRobots',
            'ogImage'
        ));
    }

    /**
     * Real-time live search auto-complete and category filtering.
     */
    public function liveSearch(Request $request)
    {
        try {
            $rawQuery = (string) ($request->input('q') ?? $request->input('query') ?? $request->input('search') ?? '');
            $cleanQuery = trim(preg_replace('/[^\p{L}\p{N}\s\-\+\&]/u', ' ', strip_tags($rawQuery)));
            $cleanQuery = preg_replace('/\s+/', ' ', $cleanQuery);
            $categoryFilter = trim((string) ($request->input('category') ?? ''));

            $isAll = $request->boolean('all');

            if (mb_strlen($cleanQuery) < 2 && empty($categoryFilter) && ! $isAll) {
                return response()->json([
                    'success' => true,
                    'query' => $cleanQuery,
                    'count' => 0,
                    'categories' => [],
                    'results' => [],
                ]);
            }

            // Resilient active tours retrieval (plain-array cache for serializable_classes=false safety)
            $allActiveTours = null;
            $cacheKey = 'site_active_tours_search_'.app()->getLocale();
            try {
                $cached = Cache::get($cacheKey);
                if (is_array($cached) && ! empty($cached) && isset($cached[0]['attributes'])) {
                    $allActiveTours = collect($cached)->map(function (array $entry) {
                        $tour = (new Tour)->newFromBuilder($entry['attributes']);
                        if (! empty($entry['category']) && is_array($entry['category'])) {
                            $tour->setRelation('category', (new Category)->newFromBuilder($entry['category']));
                        } else {
                            $tour->setRelation('category', null);
                        }
                        $tiers = collect($entry['tiers'] ?? [])->map(function (array $tierEntry) use ($tour) {
                            $tier = (new Tier)->newFromBuilder($tierEntry['attributes']);
                            if (! empty($tierEntry['pivot']) && is_array($tierEntry['pivot'])) {
                                $tier->setRelation('pivot', $tier->newPivot($tour, $tierEntry['pivot'], 'tour_tiers', true));
                            }

                            return $tier;
                        });
                        $tour->setRelation('tiers', $tiers);

                        return $tour;
                    });
                } elseif ($cached !== null) {
                    Cache::forget($cacheKey);
                }
            } catch (\Throwable $e) {
                $allActiveTours = null;
            }

            if (! $allActiveTours) {
                $allActiveTours = Tour::where('status', 'active')
                    ->with(['tiers', 'category'])
                    ->orderBy('priority', 'asc')
                    ->get();
                try {
                    $serializable = $allActiveTours->map(function (Tour $tour) {
                        return [
                            'attributes' => $tour->getAttributes(),
                            'category' => $tour->category ? $tour->category->getAttributes() : null,
                            'tiers' => $tour->tiers->map(fn ($tier) => [
                                'attributes' => $tier->getAttributes(),
                                'pivot' => $tier->pivot ? $tier->pivot->getAttributes() : null,
                            ])->all(),
                        ];
                    })->all();
                    Cache::put($cacheKey, $serializable, 600);
                } catch (\Throwable $e) {
                    Log::debug('TourController liveSearch catalog cache write failed', ['error' => $e->getMessage()]);
                }
            }

            if (! empty($cleanQuery)) {
                $intent = $this->analyzeSearchIntent($cleanQuery);
                $scoredTours = $this->scoreAndRankTours($allActiveTours, $cleanQuery, $intent);
            } else {
                $scoredTours = $allActiveTours;
            }

            // Calculate available categories and their counts in the matched set
            $availableCategories = $scoredTours->groupBy(function ($tour) {
                return ($tour && $tour->category) ? $tour->category->name : 'Desert Safari';
            })->map(function ($group, $name) {
                $first = $group ? $group->first() : null;

                return [
                    'name' => $name,
                    'slug' => ($first && $first->category) ? $first->category->slug : Str::slug($name),
                    'count' => $group ? $group->count() : 0,
                ];
            })->values();

            // If category filter is applied, narrow down the tours
            if (! empty($categoryFilter) && $categoryFilter !== 'all') {
                $scoredTours = $scoredTours->filter(function ($tour) use ($categoryFilter) {
                    if (! $tour) {
                        return false;
                    }
                    $catSlug = $tour->category ? $tour->category->slug : 'desert-safari';
                    $catName = $tour->category ? $tour->category->name : 'Desert Safari';

                    return strtolower($catSlug) === strtolower($categoryFilter) || strtolower($catName) === strtolower($categoryFilter);
                });
            }

            $results = $scoredTours->map(function ($tour) {
                $minPrice = 0.0;
                if ($tour && $tour->tiers && $tour->tiers->isNotEmpty()) {
                    $minPrice = (float) ($tour->tiers->min('pivot.price') ?? 0);
                }
                $thumbImage = ($tour->thumb_image ?? null) ?: (($tour->hero_image ?? null) ?: 'desert-safari-poster.avif');
                $thumbImage = preg_replace('/\.(jpg|jpeg|png|webp)$/i', '.avif', $thumbImage);
                $tourUrl = function_exists('localized_route') ? localized_route('tours.show', $tour->slug) : url('/'.$tour->slug);

                return [
                    'id' => $tour->id,
                    'name' => $tour->name,
                    'slug' => $tour->slug,
                    'url' => $tourUrl,
                    'category' => $tour->category ? $tour->category->name : 'Desert Safari',
                    'category_slug' => $tour->category ? $tour->category->slug : 'desert-safari',
                    'duration' => $tour->duration ?: '4-6 Hours',
                    'rating' => (float) ($tour->rating ?: 4.9),
                    'reviews_count' => (int) ($tour->review_count ?: 850),
                    'price' => (float) $minPrice,
                    'price_formatted' => $minPrice > 0 ? 'From AED '.number_format($minPrice) : 'Best Rates',
                    'image' => asset('images/'.$thumbImage),
                    'is_bestseller' => (bool) $tour->is_bestseller,
                    'is_featured' => (bool) $tour->is_featured,
                    'badge' => $tour->is_bestseller ? 'Bestseller' : ($tour->is_featured ? 'Popular' : ($tour->category ? $tour->category->name : 'Safari')),
                    'highlights' => $tour->short_desc ? Str::limit(strip_tags($tour->short_desc), 85) : 'Luxury 4x4 Transfers, Red Dunes & BBQ Dinner',
                ];
            })->values();

            $articles = [];
            $locations = [];
            if ($cleanQuery !== '') {
                try {
                    $escapedQuery = addcslashes($cleanQuery, '%_!');
                    $likeQuery = "%{$escapedQuery}%";

                    $matchedBlogs = BlogPost::publiclyPublished()
                        ->where(function ($qBuilder) use ($likeQuery) {
                            $qBuilder->whereRaw("title LIKE ? ESCAPE '!'", [$likeQuery])
                                ->orWhereRaw("excerpt LIKE ? ESCAPE '!'", [$likeQuery])
                                ->orWhereRaw("slug LIKE ? ESCAPE '!'", [$likeQuery]);
                        })
                        ->orderByDesc('published_at')
                        ->limit(4)
                        ->get();

                    foreach ($matchedBlogs as $b) {
                        $articles[] = [
                            'type' => 'blog',
                            'title' => (string) $b->title,
                            'excerpt' => Str::limit(strip_tags((string) $b->excerpt), 90),
                            'url' => function_exists('localized_route') ? localized_route('blog.show', $b->slug) : url('/blog/'.$b->slug),
                        ];
                    }

                    $matchedWiki = WikiArticle::published()
                        ->whereHas('pillar', fn ($pq) => $pq->where('status', 'active'))
                        ->where(function ($qBuilder) use ($likeQuery) {
                            $qBuilder->whereRaw("title LIKE ? ESCAPE '!'", [$likeQuery])
                                ->orWhereRaw("excerpt LIKE ? ESCAPE '!'", [$likeQuery])
                                ->orWhereRaw("slug LIKE ? ESCAPE '!'", [$likeQuery]);
                        })
                        ->with('pillar')
                        ->limit(4)
                        ->get();

                    foreach ($matchedWiki as $wa) {
                        if (! $wa->pillar) {
                            continue;
                        }
                        $articles[] = [
                            'type' => 'wiki',
                            'title' => (string) $wa->title,
                            'excerpt' => Str::limit(strip_tags((string) $wa->excerpt), 90),
                            'url' => function_exists('localized_route')
                                ? localized_route('wiki.article', ['pillarSlug' => $wa->pillar->slug, 'articleSlug' => $wa->slug])
                                : url('/wiki/'.$wa->pillar->slug.'/'.$wa->slug),
                        ];
                    }

                    $hubs = [
                        'Lahbab Red Dunes', 'Downtown Dubai', 'Dubai Marina', 'Palm Jumeirah',
                        'JBR (Jumeirah Beach Residence)', 'Business Bay', 'Deira', 'Bur Dubai',
                        'Al Barsha', 'Dubai Creek', 'Port Rashid Cruise Terminal', 'Abu Dhabi',
                    ];
                    $qLower = mb_strtolower($cleanQuery);
                    foreach ($hubs as $hub) {
                        if (str_contains(mb_strtolower($hub), $qLower)) {
                            $locations[] = [
                                'name' => $hub,
                                'type' => 'pickup_or_destination',
                                'url' => function_exists('localized_route') ? localized_route('tours.index') : url('/tours'),
                            ];
                        }
                    }
                } catch (\Throwable $suppEx) {
                    Log::debug('liveSearch supplementary enrichment failed: '.$suppEx->getMessage());
                }
            }

            if ($cleanQuery !== '' && ! $isAll) {
                $totalMatches = $results->count() + count($articles) + count($locations);
                $this->recordSearchLog($request, $cleanQuery, 'live', $totalMatches, $totalMatches === 0);
            }

            return response()->json([
                'success' => true,
                'query' => $cleanQuery,
                'count' => $results->count(),
                'categories' => $availableCategories,
                'results' => $results,
                'articles' => $articles,
                'locations' => $locations,
            ]);
        } catch (\Throwable $e) {
            Log::error('liveSearch unexpected error: '.$e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Search is temporarily unavailable. Please try again.',
                'query' => (string) ($request->input('q') ?? ''),
                'count' => 0,
                'categories' => [],
                'results' => [],
            ], 500);
        }
    }

    /**
     * Analyze search query intent vector for Generative Engine Optimization (GEO).
     */
    protected function analyzeSearchIntent(string $query): array
    {
        $q = strtolower($query);

        // Quad Biking / ATV
        if (preg_match('/\b(quad|atv|four wheeler|quads|yamaha|raptor)\b/i', $q)) {
            return [
                'type' => 'quad_biking',
                'badge' => 'Quad Biking & ATV Adventures',
                'icon' => 'bi-speedometer2',
                'pills' => ['250cc Quad', '350cc Raptor', 'Quad + Evening BBQ', 'Lahbab Red Dunes', 'Under AED 250'],
                'ai_title' => 'Quad Biking Safaris in Dubai: Key Highlights & Rates',
                'summary' => 'Quad biking safaris in Dubai feature high-performance 250cc-400cc automatic ATVs in the open high red dunes of Lahbab. Riders aged 16+ receive a full safety briefing before riding on designated desert tracks. Packages include full protective gear (helmet, goggles), professional guide marshals, and 4x4 Land Cruiser hotel pickup.',
                'specs' => [
                    'Engine Sizes' => '250cc – 400cc Automatic',
                    'Minimum Age' => 'Age 16+ (Safety Briefing)',
                    'Location' => 'Lahbab Red Dunes',
                    'Safety Gear' => 'Helmets & Goggles Included',
                ],
            ];
        }

        // Dune Buggy
        if (preg_match('/\b(buggy|buggies|can-am|canam|polaris|rzr|maverick)\b/i', $q)) {
            return [
                'type' => 'dune_buggy',
                'badge' => 'High-Power 1000cc Dune Buggies',
                'icon' => 'bi-ev-front',
                'pills' => ['1000cc Can-Am Maverick', 'Polaris RZR XP', '2-Seater Buggy', '4-Seater Buggy', 'Lahbab Red Dunes'],
                'ai_title' => 'Dubai Dune Buggy Rentals: Specifications & Experience Guide',
                'summary' => 'Dune buggy tours in Dubai provide high-octane 1000cc Can-Am Maverick X3 Turbo and Polaris RZR XP self-drive expeditions across Lahbab Desert. Equipped with full tubular roll cages, 4-point racing harnesses, automatic transmission, lead marshal escort, and sandboarding.',
                'specs' => [
                    'Engine Power' => '1000cc Turbo (195-200 HP)',
                    'Seater Capacity' => '1, 2, or 4 Passengers',
                    'Minimum Age' => 'Drivers 16+ · Passengers 6+',
                    'Terrain' => 'High Lahbab Desert Dunes',
                ],
            ];
        }

        // VIP / Luxury / Private
        if (preg_match('/\b(vip|luxury|private|premium|royal|exclusive|table service)\b/i', $q)) {
            return [
                'type' => 'vip_luxury',
                'badge' => 'VIP & Private Desert Safaris',
                'icon' => 'bi-gem',
                'pills' => ['Private 4x4 Land Cruiser', 'VIP Table Service', 'Falconry Experience', '5-Star Live BBQ Buffet'],
                'ai_title' => 'VIP Desert Safari in Dubai: Exclusive Services & Camp Perks',
                'summary' => 'VIP Desert Safari packages in Dubai upgrade standard safaris with private door-to-door 4x4 Land Cruiser pickup, reserved air-conditioned VIP lounge seating, and live table-served 5-star international BBQ dining with dedicated waiter service.',
                'specs' => [
                    'Transfer Type' => 'Private 4x4 Land Cruiser',
                    'Camp Seating' => 'Reserved VIP Lounge Area',
                    'Dinner Service' => 'Live Table Waiter Service',
                    'Entertainment' => 'Front-Row Fire & Tanoura Shows',
                ],
            ];
        }

        // Morning / Sunrise
        if (preg_match('/\b(morning|sunrise|early|dawn)\b/i', $q)) {
            return [
                'type' => 'morning',
                'badge' => 'Morning Desert Safari & Sunrise',
                'icon' => 'bi-sunrise',
                'pills' => ['4x4 Dune Bashing', 'Camel Trekking', 'Sandboarding', 'Sunrise Photo Stop', 'Under AED 150'],
                'ai_title' => 'Morning Desert Safari in Dubai: Timing, Itinerary & Benefits',
                'summary' => 'Morning Desert Safaris operate daily from 7:00 AM to 11:00 AM (pickup 7:00 AM – 7:30 AM, return 10:30 AM – 11:00 AM), taking advantage of pleasant morning temperatures and crisp desert light. Includes 45 minutes of extreme red dune bashing, camel rides, sandboarding, and hotel pickup.',
                'specs' => [
                    'Schedule' => '7:00 AM – 11:00 AM Daily',
                    'Dune Bashing' => '45 Minutes (Lahbab)',
                    'Activities' => 'Sandboarding & Camel Rides',
                    'Ideal For' => 'Early Risers & Quick Layovers',
                ],
            ];
        }

        // Overnight
        if (preg_match('/\b(overnight|camping|camp|stargazing|sleep)\b/i', $q)) {
            return [
                'type' => 'overnight',
                'badge' => 'Overnight Desert Safari & Camping',
                'icon' => 'bi-moon-stars',
                'pills' => ['Bedouin Tent Stay', 'Campfire Stargazing', 'Arabic Breakfast', 'Sunrise Photography'],
                'ai_title' => 'Overnight Dubai Desert Safari: Bedouin Camping & Stargazing',
                'summary' => 'Overnight Desert Safaris feature the full evening safari program (dune bashing, live shows, BBQ dinner) followed by peaceful desert camping in Bedouin tents with sleeping bags, campfire stargazing, Arabian breakfast at sunrise, and morning dune trekking.',
                'specs' => [
                    'Duration' => '16 Hours (2:45 PM – 7:00 AM Next Day)',
                    'Accommodation' => 'Private Bedouin Tents & Mattresses',
                    'Meals Included' => '5-Star BBQ Dinner + Fresh Breakfast',
                    'Experience' => 'Night Stargazing & Sunrise Views',
                ],
            ];
        }

        // Dhow Cruise & Water
        if (preg_match('/\b(dhow|cruise|boat|marina cruise|creek cruise|yacht|catamaran)\b/i', $q)) {
            return [
                'type' => 'dhow_cruise',
                'badge' => 'Dubai Marina Dinner Cruises',
                'icon' => 'bi-water',
                'pills' => ['Wooden Cruise Dinner', 'Yacht Dinner', 'With Pick & Drop', 'Without Pick & Drop'],
                'ai_title' => 'Dubai Marina Wooden Cruise Dinner & Yacht Dinner: Sights & Rates',
                'summary' => 'Dubai Marina dinner cruises sail past JBR, Bluewaters Island, and Ain Dubai aboard traditional Wooden Cruise Dinner vessels or luxury Yacht Dinner boats. Enjoy 2 hours of scenic evening cruising, an international buffet dinner (veg & non-veg), unlimited soft beverages, and flexible direct boarding or hotel pick & drop.',
                'specs' => [
                    'Cruising Time' => '8:30 PM – 10:30 PM (2 Hours)',
                    'Vessel Options' => 'Wooden Cruise Dinner or Yacht Dinner',
                    'Dining' => 'International Buffet & Soft Drinks',
                    'Transfers' => 'Direct Boarding or Hotel Pick & Drop',
                ],
            ];
        }

        // City Sightseeing (Dubai & Abu Dhabi)
        if (preg_match('/\b(city tour|sightseeing|abu dhabi|mosque|sheikh zayed|burj khalifa|palm jumeirah|emirates palace|gold souk)\b/i', $q)) {
            return [
                'type' => 'city_tour',
                'badge' => 'Dubai & Abu Dhabi Guided City Tours',
                'icon' => 'bi-compass-fill',
                'pills' => ['Half Day Dubai City', 'Full Day Private Dubai', 'Abu Dhabi Day Trip', 'Private Land Cruiser (Up to 6)'],
                'ai_title' => 'Dubai & Abu Dhabi City Tours: Landmarks, Shared & Private Options',
                'summary' => 'Guided UAE city tours cover Old & Modern Dubai landmarks (Burj Khalifa, Palm Jumeirah, Burj Al Arab, Dubai Creek & Gold Souk) as well as full-day Abu Dhabi trips to Sheikh Zayed Grand Mosque and Emirates Palace. Choose per-person shared AC transfers or private Land Cruiser vehicles for up to 6 guests.',
                'specs' => [
                    'Duration Options' => 'Half Day (4h) · Full Day (8h–10h)',
                    'Transfer Options' => 'Shared AC or Private Land Cruiser (Up to 6)',
                    'Key Landmarks' => 'Burj Khalifa, Palm & Grand Mosque',
                    'Guides' => 'Licensed Multilingual UAE Guides',
                ],
            ];
        }

        // Default Evening / General Desert Safari
        return [
            'type' => 'evening_safari',
            'badge' => 'Dubai Desert Safari Experiences',
            'icon' => 'bi-sun-fill',
            'pills' => ['4x4 Hotel Pickup', 'Halal Live BBQ Dinner', '3 Live Entertainment Shows', 'Camel Ride & Sandboarding', 'VIP Table Upgrade'],
            'ai_title' => 'Dubai Desert Safari Tour Guide: What is Included & What to Expect',
            'summary' => 'The quintessential Dubai desert safari features 4x4 Land Cruiser hotel pickup, 40-45 minutes of exhilarating dune bashing across Lahbab Red Dunes, camel riding, sandboarding, 3 live stage shows (Tanoura, Fire Show, Belly Dance), and an open 5-star live BBQ dinner buffet.',
            'specs' => [
                'Operating Hours' => '2:30 PM – 9:30 PM Daily',
                'Pickup & Dropoff' => 'Door-to-Door 4x4 Hotel Transfers',
                'Dining' => '5-Star Live BBQ Buffet (100% Halal)',
                'License' => 'DET Licensed Operator #1430583',
            ],
        ];
    }

    /**
     * Score and rank active tours by Unicode-safe multi-field match with synonym expansion & bounded typo tolerance.
     */
    protected function scoreAndRankTours($allTours, string $query, array $intent)
    {
        $qLower = mb_strtolower($query, 'UTF-8');
        $stopWords = ['in', 'the', 'a', 'an', 'to', 'for', 'of', 'and', 'dubai', 'tour', 'tours', 'best', 'deals', 'packages'];
        $rawTokens = array_values(array_filter(preg_split('/\s+/u', $qLower) ?: [], function ($t) use ($stopWords) {
            return mb_strlen($t, 'UTF-8') > 1 && ! in_array($t, $stopWords, true);
        }));

        // Expand domain synonyms BEFORE matching so e.g. "atv" matches "quad", "barbecue" matches "bbq", "yacht" matches "cruise"
        $synonymMap = [
            'atv' => ['quad', 'quads'],
            'quad' => ['atv'],
            'quads' => ['quad', 'atv'],
            'buggies' => ['buggy'],
            'canam' => ['can-am', 'buggy'],
            '4x4' => ['land cruiser', 'dune bashing'],
            'barbecue' => ['bbq', 'dinner'],
            'bbq' => ['barbecue', 'dinner'],
            'yacht' => ['cruise', 'dhow', 'marina'],
            'boat' => ['cruise', 'dhow'],
            'sunset' => ['evening'],
            'sunrise' => ['morning'],
            'camping' => ['overnight', 'camp'],
            'luxury' => ['vip', 'private'],
            'royal' => ['vip', 'private'],
        ];

        $tokens = $rawTokens;
        foreach ($rawTokens as $rt) {
            if (isset($synonymMap[$rt])) {
                foreach ($synonymMap[$rt] as $syn) {
                    $tokens[] = $syn;
                }
            }
        }
        $tokens = array_values(array_unique($tokens));

        $scored = [];

        foreach ($allTours as $tour) {
            $score = 0;
            $allNames = method_exists($tour, 'getTranslations') ? array_values($tour->getTranslations('name')) : [];
            $allNames[] = (string) $tour->name;
            $tName = mb_strtolower(implode(' ', array_filter($allNames)), 'UTF-8');

            $allShort = method_exists($tour, 'getTranslations') ? array_values($tour->getTranslations('short_desc')) : [];
            $allFull = method_exists($tour, 'getTranslations') ? array_values($tour->getTranslations('full_desc')) : [];
            $allDesc = array_merge($allShort, $allFull, [(string) ($tour->short_desc ?? ''), (string) ($tour->full_desc ?? '')]);
            $tDesc = mb_strtolower(implode(' ', array_filter($allDesc)), 'UTF-8');

            $tKeys = mb_strtolower((string) ($tour->meta_keywords ?? ''), 'UTF-8');
            $catSlug = mb_strtolower((string) ($tour->category ? $tour->category->slug : ''), 'UTF-8');
            $catName = mb_strtolower((string) ($tour->category ? $tour->category->name : ''), 'UTF-8');
            $tierNames = mb_strtolower((string) $tour->tiers->pluck('name')->implode(' '), 'UTF-8');

            // Exact phrase matches
            if (str_contains($tName, $qLower)) {
                $score += 60;
            }
            if (str_contains($tKeys, $qLower)) {
                $score += 35;
            }
            if (str_contains($catSlug, $qLower) || str_contains($catName, $qLower)) {
                $score += 30;
            }

            // Token + synonym matches
            $hasTermMatch = (
                str_contains($tName, $qLower) ||
                str_contains($tKeys, $qLower) ||
                str_contains($catSlug, $qLower) ||
                str_contains($catName, $qLower)
            );

            foreach ($tokens as $token) {
                $matchedThisToken = false;
                if (str_contains($tName, $token)) {
                    $score += 15;
                    $matchedThisToken = true;
                }
                if (str_contains($tKeys, $token)) {
                    $score += 10;
                    $matchedThisToken = true;
                }
                if (str_contains($catSlug, $token) || str_contains($catName, $token)) {
                    $score += 10;
                    $matchedThisToken = true;
                }
                if (str_contains($tierNames, $token)) {
                    $score += 8;
                    $matchedThisToken = true;
                }
                if (str_contains($tDesc, $token)) {
                    $score += 4;
                    $matchedThisToken = true;
                }
                if ($matchedThisToken) {
                    $hasTermMatch = true;
                }
            }

            // Bounded Levenshtein typo tolerance (distance <= 1 for ASCII words >= 5 chars, e.g. "saffari" -> "safari")
            if (! $hasTermMatch && ! empty($rawTokens)) {
                $nameWords = array_values(array_unique(preg_split('/[^a-z0-9]+/', $tName.' '.$catName) ?: []));
                foreach ($rawTokens as $rt) {
                    if (strlen($rt) < 5 || preg_match('/[^a-z0-9]/', $rt)) {
                        continue;
                    }
                    foreach ($nameWords as $nw) {
                        if (strlen($nw) < 4 || abs(strlen($nw) - strlen($rt)) > 1) {
                            continue;
                        }
                        if (levenshtein($rt, $nw) <= 1) {
                            $score += 12;
                            $hasTermMatch = true;
                            break 2;
                        }
                    }
                }
            }

            if ($hasTermMatch) {
                // Intent-specific boosts
                if ($intent['type'] === 'quad_biking' && (str_contains($tName, 'quad') || str_contains($tName, 'atv') || str_contains($tierNames, 'quad'))) {
                    $score += 40;
                }
                if ($intent['type'] === 'dune_buggy' && (str_contains($tName, 'buggy') || str_contains($tName, 'can-am') || str_contains($tName, 'polaris'))) {
                    $score += 40;
                }
                if ($intent['type'] === 'vip_luxury' && (str_contains($tName, 'vip') || str_contains($tName, 'private') || str_contains($tierNames, 'vip'))) {
                    $score += 35;
                }
                if ($intent['type'] === 'morning' && str_contains($tName, 'morning')) {
                    $score += 35;
                }
                if ($intent['type'] === 'overnight' && str_contains($tName, 'overnight')) {
                    $score += 35;
                }
                if ($intent['type'] === 'dhow_cruise' && (str_contains($tName, 'cruise') || str_contains($tName, 'dhow') || $catSlug === 'water-activity')) {
                    $score += 35;
                }

                // Quality score boosts
                if ($tour->is_bestseller) {
                    $score += 5;
                }
                if ($tour->is_featured) {
                    $score += 3;
                }

                $scored[] = [
                    'tour' => $tour,
                    'score' => $score,
                ];
            }
        }

        usort($scored, function ($a, $b) {
            if ($a['score'] === $b['score']) {
                return $a['tour']->priority <=> $b['tour']->priority;
            }

            return $b['score'] <=> $a['score'];
        });

        return collect(array_column($scored, 'tour'));
    }

    /**
     * Synthesize GEO direct-answer metadata for search engines & AI overviews.
     */
    protected function generateGeoDirectAnswer(string $query, array $intent, float $minPrice, int $resultCount): array
    {
        $formattedPrice = number_format($minPrice);

        return [
            'title' => $intent['ai_title'],
            'summary' => $intent['summary'],
            'quick_stats' => array_merge($intent['specs'], [
                'Starting Price' => "From AED {$formattedPrice}",
                'Verified Packages' => "{$resultCount} Available",
                'Operator License' => 'DET #1430583 (Govt. Approved)',
            ]),
            'verified_note' => 'All tours operated by Dunes Discovery Tourism LLC are licensed by the Dubai Department of Economy and Tourism (DET License #1430583) and include 24-hour free cancellation and instant confirmation.',
        ];
    }

    /**
     * Display the interactive Build Your Own Safari Customizer.
     */
    public function customizer(Request $request)
    {
        $allTours = Tour::where('status', 'active')->with(['tiers', 'category'])->orderBy('priority', 'asc')->get();
        $categories = Category::orderBy('priority', 'asc')->get();
        $currentLocale = app()->getLocale();
        $currentYear = date('Y');

        $localizedMeta = [
            'ar' => [
                'title' => "صمّم رحلة سفاري صحراء دبي الخاصة بك ({$currentYear}) | Dunes Discovery",
                'desc' => 'صمّم تجربتك الخاصة في صحراء دبي مع سيارات لاند كروزر خاصة، عربات باجي 1000cc، دراجات رباعية، وخدمة كبار الشخصيات بأسعار فورية مباشرة.',
            ],
            'ru' => [
                'title' => "Конструктор индивидуального сафари в пустыне Дубая ({$currentYear}) | Dunes Discovery",
                'desc' => 'Соберите собственное сафари в Дубае: индивидуальный Land Cruiser 4x4, багги Can-Am 1000cc, квадроциклы и VIP-обслуживание с мгновенным расчетом цены.',
            ],
            'es' => [
                'title' => "Diseña tu Propio Safari en el Desierto de Dubái ({$currentYear}) | Dunes Discovery",
                'desc' => 'Personaliza tu safari a medida en Dubái: Land Cruiser 4x4 privado, buggies Can-Am 1000cc, quads ATV y servicio VIP en mesa con precios en tiempo real.',
            ],
            'it' => [
                'title' => "Crea il Tuo Safari Su Misura nel Deserto di Dubai ({$currentYear}) | Dunes Discovery",
                'desc' => 'Personalizza il tuo safari nel deserto di Dubai: Land Cruiser 4x4 privato, buggy Can-Am 1000cc, quad ATV e servizio VIP al tavolo con prezzi in tempo reale.',
            ],
        ];

        $pageTitle = $localizedMeta[$currentLocale]['title'] ?? "Build Your Own Dubai Desert Safari ({$currentYear}) | Customizer";
        $pageDesc = $localizedMeta[$currentLocale]['desc'] ?? 'Customize your private Dubai desert safari with 4x4 Land Cruisers, 1000cc buggies, quad bikes & VIP dining at live prices.';
        $pageKeys = 'custom desert safari dubai, build your own safari dubai, bespoke desert safari, private land cruiser safari, vip desert safari customizer';
        $canonical = localized_route('tours.customizer');
        $ogImage = asset('images/desert-safari-poster.avif');
        $pageRobots = ! empty($request->query()) ? 'noindex, follow' : 'index, follow';

        return view('tours.customizer', compact('allTours', 'categories', 'pageTitle', 'pageDesc', 'pageKeys', 'canonical', 'ogImage', 'pageRobots'));
    }
}
