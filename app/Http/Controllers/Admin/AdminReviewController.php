<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Models\Setting;
use App\Services\GoogleReviewSyncService;
use App\Services\SettingsService;
use App\Services\TripAdvisorReviewSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminReviewController extends Controller
{
    /**
     * Display a listing of reviews with Analytics & Filters.
     */
    public function index(Request $request)
    {
        $rating = $request->input('rating');
        $status = $request->input('status');
        $source = $request->input('source');
        $search = $request->input('search');

        $query = Review::query();

        if ($rating) {
            $query->where('rating', (float) $rating);
        }
        if ($status) {
            $query->where('status', $status);
        }
        if ($source) {
            $query->where('source', $source);
        }
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('reviewer_name', 'like', "%{$search}%")
                    ->orWhere('review_title', 'like', "%{$search}%")
                    ->orWhere('review_text', 'like', "%{$search}%");
            });
        }

        $reviews = $query->orderBy('published_date', 'desc')->get();

        // 1. Review Key Performance Statistics
        $totalReviews = Review::count();
        $approvedCount = Review::where('status', 'approved')->count();
        $avgRating = $approvedCount > 0
            ? round((float) Review::where('status', 'approved')->avg('rating'), 1)
            : ($totalReviews > 0 ? round((float) Review::avg('rating'), 1) : 5.0);
        $pendingCount = Review::where('status', 'pending')->count();
        $fiveStarCount = Review::where('rating', '>=', 5)->count();
        $fiveStarPct = $totalReviews > 0 ? round(($fiveStarCount / $totalReviews) * 100) : 100;

        $stats = [
            'total' => $totalReviews,
            'avg_rating' => $avgRating,
            'approved' => $approvedCount,
            'pending' => $pendingCount,
            'five_star_pct' => $fiveStarPct,
        ];

        // 2. Star Rating Distribution
        $ratingDistribution = [
            5 => Review::where('rating', '>=', 4.5)->count(),
            4 => Review::whereBetween('rating', [3.5, 4.49])->count(),
            3 => Review::whereBetween('rating', [2.5, 3.49])->count(),
            2 => Review::whereBetween('rating', [1.5, 2.49])->count(),
            1 => Review::where('rating', '<', 1.5)->count(),
        ];

        // 3. Review Source Breakdown
        $sourceBreakdown = Review::select('source', DB::raw('count(*) as count'))
            ->groupBy('source')
            ->get();

        $googleService = app(GoogleReviewSyncService::class);
        $tripAdvisorService = app(TripAdvisorReviewSyncService::class);
        $settingsService = app(SettingsService::class);

        $lastSyncedAt = $googleService->getLastSyncedAt();
        $lastSyncedTripAdvisor = $tripAdvisorService->getLastSyncedAt();
        $googleSyncStats = $googleService->getSyncStats();
        $tripAdvisorSyncStats = $tripAdvisorService->getSyncStats();
        $showProviderOnHome = $settingsService->get('reviews_show_provider_on_home', '1') !== '0';

        return view('admin.reviews.index', compact(
            'reviews',
            'stats',
            'ratingDistribution',
            'sourceBreakdown',
            'rating',
            'status',
            'source',
            'search',
            'lastSyncedAt',
            'lastSyncedTripAdvisor',
            'googleSyncStats',
            'tripAdvisorSyncStats',
            'showProviderOnHome'
        ));
    }

    /**
     * Store a new manual/imported review.
     */
    public function store(Request $request)
    {
        $request->validate([
            'reviewer_name' => 'required|string|max:255',
            'rating' => 'required|numeric|min:1|max:5',
            'review_text' => 'required|string',
            'review_title' => 'nullable|string|max:255',
            'status' => 'required|string|in:approved,pending,rejected',
            'source' => ['nullable', 'string', Rule::in(Review::FIRST_PARTY_SOURCES)],
            'published_date' => 'nullable|date',
        ]);

        Review::create([
            'reviewer_name' => $request->reviewer_name,
            'rating' => (float) $request->rating,
            'review_text' => $request->review_text,
            'review_title' => $request->review_title,
            'status' => $request->status,
            'is_featured' => $request->has('is_featured'),
            'source' => $request->input('source') ?? 'manual',
            'published_date' => $request->input('published_date') ?: now()->toDateString(),
            'imported_at' => now(),
        ]);

        flush_review_and_social_proof_caches();

        return redirect()->route('admin.reviews.index')->with('success', 'Review added successfully.');
    }

    /**
     * Update the specified review.
     */
    public function update(Request $request, string $id)
    {
        $review = Review::findOrFail($id);
        $allowedSources = in_array($review->source, Review::FIRST_PARTY_SOURCES, true)
            ? Review::FIRST_PARTY_SOURCES
            : [$review->source];

        $request->validate([
            'reviewer_name' => 'required|string|max:255',
            'rating' => 'required|numeric|min:1|max:5',
            'review_text' => 'required|string',
            'review_title' => 'nullable|string|max:255',
            'status' => 'required|string|in:approved,pending,rejected',
            'source' => ['nullable', 'string', Rule::in($allowedSources)],
            'published_date' => 'nullable|date',
        ]);

        $review->update([
            'reviewer_name' => $request->reviewer_name,
            'rating' => (float) $request->rating,
            'review_text' => $request->review_text,
            'review_title' => $request->review_title,
            'source' => $request->input('source') ?? $review->source,
            'status' => $request->status,
            'is_featured' => $request->has('is_featured'),
            'published_date' => $request->input('published_date') ?: $review->published_date,
        ]);

        flush_review_and_social_proof_caches();

        return redirect()->route('admin.reviews.index')->with('success', 'Review updated successfully.');
    }

    /**
     * Remove the specified review.
     */
    public function destroy(string $id)
    {
        $review = Review::findOrFail($id);
        $review->delete();

        flush_review_and_social_proof_caches();

        return redirect()->route('admin.reviews.index')->with('success', 'Review deleted successfully.');
    }

    /**
     * Toggle status of a review (approved <-> pending).
     */
    public function toggleStatus(string $id)
    {
        $review = Review::findOrFail($id);
        $review->status = $review->status === 'approved' ? 'pending' : 'approved';
        $review->save();

        flush_review_and_social_proof_caches();

        return response()->json([
            'success' => true,
            'status' => $review->status,
            'message' => 'Review status updated to '.ucfirst($review->status).'.',
        ]);
    }

    /**
     * Trigger on-demand Google Reviews synchronization via AJAX.
     */
    public function syncGoogle(Request $request, GoogleReviewSyncService $syncService)
    {
        $force = $request->boolean('force', false);
        $result = $syncService->sync($force);

        if (! ($result['success'] ?? false)) {
            $statusCode = ($result['rate_limited'] ?? false) ? 429 : 422;

            return response()->json($result, $statusCode);
        }

        return response()->json($result);
    }

    /**
     * Trigger on-demand TripAdvisor Reviews synchronization via AJAX.
     */
    public function syncTripAdvisor(Request $request, TripAdvisorReviewSyncService $syncService)
    {
        $force = $request->boolean('force', false);
        $result = $syncService->sync($force);

        if (! ($result['success'] ?? false)) {
            $statusCode = ($result['rate_limited'] ?? false) ? 429 : 422;

            return response()->json($result, $statusCode);
        }

        return response()->json($result);
    }

    /**
     * Update review synchronization & homepage display toggles directly from the Reviews Hub.
     */
    public function updateSyncSettings(Request $request)
    {
        $validated = $request->validate([
            'reviews_google_sync_enabled' => 'nullable|in:0,1',
            'reviews_tripadvisor_sync_enabled' => 'nullable|in:0,1',
            'reviews_show_provider_on_home' => 'nullable|in:0,1',
        ]);

        $keys = [
            'reviews_google_sync_enabled',
            'reviews_tripadvisor_sync_enabled',
            'reviews_show_provider_on_home',
        ];

        foreach ($keys as $key) {
            if ($request->has($key)) {
                Setting::updateOrCreate(
                    ['setting_key' => $key],
                    ['setting_value' => $request->boolean($key) ? '1' : '0']
                );
            }
        }

        Cache::forget('site_settings_cache');
        app(SettingsService::class)->clearCache();
        flush_review_and_social_proof_caches();

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Review synchronization preferences saved.',
                'settings' => [
                    'reviews_google_sync_enabled' => app(SettingsService::class)->get('reviews_google_sync_enabled', '1') !== '0',
                    'reviews_tripadvisor_sync_enabled' => app(SettingsService::class)->get('reviews_tripadvisor_sync_enabled', '1') !== '0',
                    'reviews_show_provider_on_home' => app(SettingsService::class)->get('reviews_show_provider_on_home', '1') !== '0',
                ],
            ])->header('X-LiteSpeed-Purge', '*');
        }

        return redirect()->route('admin.reviews.index')
            ->with('success', 'Review synchronization & homepage visibility preferences updated.')
            ->header('X-LiteSpeed-Purge', '*');
    }
}
