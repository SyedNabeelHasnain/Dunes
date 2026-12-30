<?php

namespace App\Providers;

use App\Models\BlogPost;
use App\Models\Booking;
use App\Models\Contact;
use App\Models\Language;
use App\Models\Review;
use App\Models\Tour;
use App\Models\UnblockRequest;
use App\Models\WhatsappBusinessAccount;
use App\Models\WhatsappConversation;
use App\Models\WhatsappInquiry;
use App\Observers\BlogPostObserver;
use App\Observers\TourObserver;
use App\Services\CmsContentService;
use App\Services\FrontendLayoutDataService;
use App\Services\IndexNowService;
use App\Services\Localization\LocaleManager;
use App\Services\Routing\LocalizedUrlGenerator;
use App\Services\SettingsService;
use App\Support\SchemaCache;
use App\Validation\AppValidator;
use App\View\Composers\FrontendLayoutComposer;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        $this->app->singleton(CmsContentService::class);
        $this->app->singleton(FrontendLayoutDataService::class);
        $this->app->singleton(LocaleManager::class);
        $this->app->singleton(IndexNowService::class);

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
        // Flush memoized schema checks before and after migrations run
        Event::listen([MigrationsStarted::class, MigrationsEnded::class], static function (): void {
            SchemaCache::flush();
        });

        // Register model observers for real-time IndexNow search engine dissemination
        Tour::observe(TourObserver::class);
        BlogPost::observe(BlogPostObserver::class);

        // Support AVIF in Laravel's built-in 'image' validator
        Validator::resolver(function ($translator, $data, $rules, $messages, $customAttributes) {
            return new AppValidator($translator, $data, $rules, $messages, $customAttributes);
        });

        // Enforce OWASP ASVS password baseline (stronger in production while keeping test fixtures valid)
        Password::defaults(function () {
            $rule = Password::min(10);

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

        View::composer([
            'layouts.app',
            'partials.layout.*',
            'partials.booking-modal',
            'partials.comparison-drawer',
            'partials.search-modal',
            'partials.top-banner',
            'partials.welcome-offer-modal',
            'partials.custom-safari-modal',
            'tours.customizer',
        ], FrontendLayoutComposer::class);

        View::composer(['layouts.admin', 'admin.*'], function ($view) {
            try {
                $sidebarCounts = Cache::remember('admin_sidebar_counts', 15, function () {
                    $pendingBookings = Booking::where('status', 'pending')->whereNull('deleted_at')->count();
                    $draftBookings = Booking::where('status', 'draft')->whereNull('deleted_at')->count();
                    $newInquiries = SchemaCache::hasColumn('contacts', 'is_spam')
                        ? Contact::clean()->where('status', 'new')->whereNull('deleted_at')->count()
                        : Contact::where('status', 'new')->whereNull('deleted_at')->count();

                    $unreadWhatsapp = 0;
                    try {
                        $unreadWhatsapp = WhatsappInquiry::where(function ($q) {
                            $q->where('is_read', false)->orWhereNull('is_read');
                        })->count();
                    } catch (\Throwable $ex) {
                    }

                    $pendingReviews = 0;
                    try {
                        $pendingReviews = Review::where('status', 'pending')->count();
                    } catch (\Throwable $ex) {
                    }

                    $pendingAppeals = 0;
                    try {
                        $pendingAppeals = UnblockRequest::where('status', 'pending')->count();
                    } catch (\Throwable $ex) {
                    }

                    $unreadWhatsappCloud = 0;
                    $whatsappCloudActive = false;
                    try {
                        if (SchemaCache::hasTable('whatsapp_conversations')) {
                            $unreadWhatsappCloud = (int) WhatsappConversation::where('unread_count', '>', 0)->sum('unread_count');
                        }
                        if (SchemaCache::hasTable('whatsapp_business_accounts')) {
                            $whatsappCloudActive = WhatsappBusinessAccount::where('is_active', true)->exists();
                        }
                    } catch (\Throwable $ex) {
                    }

                    return [
                        'pending_bookings' => $pendingBookings,
                        'draft_bookings' => $draftBookings,
                        'new_inquiries' => $newInquiries,
                        'unread_whatsapp' => $unreadWhatsapp,
                        'unread_whatsapp_cloud' => $unreadWhatsappCloud,
                        'whatsapp_cloud_active' => $whatsappCloudActive,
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
                    'unread_whatsapp_cloud' => 0,
                    'whatsapp_cloud_active' => false,
                    'pending_reviews' => 0,
                    'pending_appeals' => 0,
                ]);
            }
        });
    }
}
