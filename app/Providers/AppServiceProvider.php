<?php

namespace App\Providers;

use App\Models\Language;
use App\Services\Routing\LocalizedUrlGenerator;
use App\Services\SettingsService;
use App\Validation\AppValidator;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if (file_exists(base_path('../public_html'))) {
            $this->app->usePublicPath(base_path('../public_html'));
        }

        $this->app->singleton(SettingsService::class, fn () => new SettingsService);
        $this->app->singleton(\App\Services\CmsContentService::class);
        $this->app->singleton(\App\Services\Localization\LocaleManager::class);
        $this->app->singleton(\App\Services\IndexNowService::class);

        $this->app->singleton('url', function ($app) {
            $routes = $app['router']->getRoutes();
            $app->instance('routes', $routes);

            $url = new LocalizedUrlGenerator(
                $routes,
                $app->rebinding('request', function ($app, $request) {
                    $app['url']->setRequest($request);
                }),
                $app['config']['app.asset_url']
            );

            $url->setSessionResolver(function () use ($app) {
                return $app['session'] ?? null;
            });

            $url->setKeyResolver(function () use ($app) {
                $config = $app->make('config');

                return [$config->get('app.key'), ...($config->get('app.previous_keys') ?? [])];
            });

            $app->rebinding('routes', function ($app, $routes) {
                $app['url']->setRoutes($routes);
            });

            return $url;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Register model observers for real-time IndexNow search engine dissemination
        \App\Models\Tour::observe(\App\Observers\TourObserver::class);
        \App\Models\BlogPost::observe(\App\Observers\BlogPostObserver::class);

        // Support AVIF in Laravel's built-in 'image' validator
        Validator::resolver(function ($translator, $data, $rules, $messages, $customAttributes) {
            return new AppValidator($translator, $data, $rules, $messages, $customAttributes);
        });

        // Enforce OWASP ASVS password baseline (stronger in production while keeping test fixtures valid)
        \Illuminate\Validation\Rules\Password::defaults(function () {
            $rule = \Illuminate\Validation\Rules\Password::min(10);

            return $this->app->isProduction()
                ? $rule->mixedCase()->numbers()->symbols()->uncompromised()
                : $rule;
        });

        // Force HTTPS in production
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Ensure Dompdf font cache directory exists and is writable
        $fontDir = storage_path('fonts');
        if (! is_dir($fontDir)) {
            @mkdir($fontDir, 0775, true);
        }

        View::composer('*', function ($view) {
            $viewData = $view->getData();
            $viewName = (string) $view->getName();
            $isAdminView = str_starts_with($viewName, 'admin.') || str_starts_with($viewName, 'layouts.admin');

            if (! array_key_exists('settings', $viewData)) {
                try {
                    $settingsService = app(SettingsService::class);
                    $view->with('settings', $isAdminView ? $settingsService->all() : $settingsService->publicAll());
                } catch (\Throwable $e) {
                    $view->with('settings', collect());
                }
            }

            if (! array_key_exists('activeLanguages', $viewData)) {
                try {
                    $view->with('activeLanguages', Language::getActive());
                } catch (\Throwable $e) {
                    $view->with('activeLanguages', Language::fallbackCollection());
                }
            }
        });

        View::composer(['layouts.admin', 'admin.*'], function ($view) {
            try {
                $sidebarCounts = \Illuminate\Support\Facades\Cache::remember('admin_sidebar_counts', 15, function () {
                    $pendingBookings = \App\Models\Booking::where('status', 'pending')->whereNull('deleted_at')->count();
                    $draftBookings = \App\Models\Booking::where('status', 'draft')->whereNull('deleted_at')->count();
                    $newInquiries = \Illuminate\Support\Facades\Schema::hasColumn('contacts', 'is_spam')
                        ? \App\Models\Contact::clean()->where('status', 'new')->whereNull('deleted_at')->count()
                        : \App\Models\Contact::where('status', 'new')->whereNull('deleted_at')->count();

                    $unreadWhatsapp = 0;
                    try {
                        $unreadWhatsapp = \App\Models\WhatsappInquiry::where(function ($q) {
                            $q->where('is_read', false)->orWhereNull('is_read');
                        })->count();
                    } catch (\Throwable $ex) {}

                    $pendingReviews = 0;
                    try {
                        $pendingReviews = \App\Models\Review::where('status', 'pending')->count();
                    } catch (\Throwable $ex) {}

                    $pendingAppeals = 0;
                    try {
                        $pendingAppeals = \App\Models\UnblockRequest::where('status', 'pending')->count();
                    } catch (\Throwable $ex) {}

                    return [
                        'pending_bookings' => $pendingBookings,
                        'draft_bookings' => $draftBookings,
                        'new_inquiries' => $newInquiries,
                        'unread_whatsapp' => $unreadWhatsapp,
                        'pending_reviews' => $pendingReviews,
                        'pending_appeals' => $pendingAppeals,
                    ];
                });
                $view->with('sidebarCounts', $sidebarCounts);
            } catch (\Throwable $e) {
                $view->with('sidebarCounts', [
                    'pending_bookings' => 0,
                    'draft_bookings' => 0,
                    'new_inquiries' => 0,
                    'unread_whatsapp' => 0,
                    'pending_reviews' => 0,
                    'pending_appeals' => 0,
                ]);
            }
        });
    }
}
