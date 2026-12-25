<?php

namespace App\Observers;

use App\Http\Controllers\GoogleThingsToDoFeedController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SyndicationFeedController;
use App\Models\Language;
use App\Models\Tour;
use App\Services\IndexNowService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class TourObserver
{
    /**
     * Handle the Tour "saved" event.
     */
    public function saved(Tour $tour): void
    {
        $this->syncCachesAndIndexNow($tour);
    }

    /**
     * Handle the Tour "deleted" event.
     */
    public function deleted(Tour $tour): void
    {
        $this->syncCachesAndIndexNow($tour);
    }

    /**
     * Flush stale caches and push updated URLs to IndexNow.
     */
    protected function syncCachesAndIndexNow(Tour $tour): void
    {
        try {
            // Flush related caches (all sitemaps, feeds, search catalogs, header tours)
            Cache::forget('site_tours_header_cache');
            Cache::forget(SyndicationFeedController::TOURS_CACHE_KEY);
            Cache::forget('site_home_cache');
            SitemapController::flushAllSitemapCaches();
            GoogleThingsToDoFeedController::flushCache();

            $activeCodes = ['en', 'ar', 'ru', 'es', 'it'];
            try {
                $dbCodes = Language::where('is_active', true)->pluck('code')->all();
                if (! empty($dbCodes)) {
                    $activeCodes = array_values(array_unique(array_merge($activeCodes, $dbCodes)));
                }
            } catch (\Throwable $e) {
                Log::debug('TourObserver active locale lookup failed during cache invalidation', ['error' => $e->getMessage()]);
            }

            foreach ($activeCodes as $code) {
                Cache::forget('site_active_tours_search_'.$code);
                Cache::forget('site_search_modal_catalog_v4_'.$code);
                Cache::forget('site_compare_tours_v1_'.$code);
                Cache::forget('site_home_general_faqs_'.$code);
                Cache::forget('site_home_general_faqs_v2_'.$code);
            }

            // Never submit unpublished/draft tours; during tests only submit if IndexNowService is explicitly bound/mocked
            if ($tour->status !== 'active') {
                return;
            }

            if (app()->runningUnitTests()) {
                if (! app()->bound(IndexNowService::class)) {
                    return;
                }
            } elseif (app()->runningInConsole()) {
                return;
            }

            $urls = [url('/'.$tour->slug)];
            foreach ($activeCodes as $code) {
                if ($code !== 'en') {
                    $urls[] = url('/'.$code.'/'.$tour->slug);
                }
            }

            $service = app(IndexNowService::class);
            if ($service->isEnabled()) {
                if (app()->runningUnitTests()) {
                    $service->submit($urls);
                } else {
                    // Submit asynchronously after HTTP response so admin saves never stall
                    dispatch(static function () use ($urls) {
                        try {
                            app(IndexNowService::class)->submit($urls);
                        } catch (\Throwable $ex) {
                            Log::warning('TourObserver async IndexNow failed: '.$ex->getMessage());
                        }
                    })->afterResponse();
                }
            }
        } catch (\Throwable $e) {
            Log::warning('TourObserver IndexNow submission notice: '.$e->getMessage());
        }
    }
}
