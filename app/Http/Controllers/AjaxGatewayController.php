<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\ApiController;
use App\Http\Controllers\Api\EmailVerificationController;
use App\Models\Booking;
use App\Models\LegalPage;
use App\Models\Tour;
use App\Services\Security\ContactSpamGuardService;
use App\Services\SettingsService;
use App\Services\SyntheticTesting\SyntheticVisitorSession;
use App\Support\SchemaCache;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class AjaxGatewayController extends Controller
{
    protected $apiController;

    protected $bookingController;

    protected $pageController;

    protected $emailVerificationController;

    public function __construct(
        ApiController $apiController,
        BookingController $bookingController,
        PageController $pageController,
        EmailVerificationController $emailVerificationController
    ) {
        $this->apiController = $apiController;
        $this->bookingController = $bookingController;
        $this->pageController = $pageController;
        $this->emailVerificationController = $emailVerificationController;
    }

    public function handle(Request $request)
    {
        $action = (string) $request->input('action', '');

        // Enforce POST-only, same-origin anti-CSRF protection, honeypot guard & per-action rate limits
        $mutatingActions = [
            'booking' => 20,
            'contact' => 6,
            'logWhatsApp' => 20,
            'log_whatsapp' => 20,
            'send_otp' => 5,
            'verify_otp' => 10,
            'subscribe_newsletter' => 10,
            'subscribe' => 10,
        ];

        if (array_key_exists($action, $mutatingActions)) {
            if (! $request->isMethod('POST')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Method not allowed for this action.',
                ], 405);
            }

            $originBlock = $this->verifySameOriginMutation($request);
            if ($originBlock !== null) {
                return $originBlock;
            }

            if (in_array($action, ['booking', 'logWhatsApp', 'log_whatsapp'], true)) {
                foreach (ContactSpamGuardService::HONEYPOT_FIELDS as $honeypot) {
                    if (trim((string) $request->input($honeypot, '')) !== '') {
                        return response()->json([
                            'success' => false,
                            'message' => 'Unable to process request.',
                        ], 422);
                    }
                }
            }

            if (! app()->runningUnitTests()) {
                $rateKey = 'ajax_action:'.$action.':'.($request->ip() ?: '0.0.0.0');
                $maxAttempts = $mutatingActions[$action];
                if (RateLimiter::tooManyAttempts($rateKey, $maxAttempts)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Too many requests. Please wait a moment and try again.',
                    ], 429);
                }
                RateLimiter::hit($rateKey, 60);
            }
        }

        switch ($action) {
            case 'getTiers':
                return $this->getTiers($request);

            case 'get_legal_content':
                $type = $request->input('type');
                if (! $type) {
                    return response()->json(['success' => false, 'message' => 'Missing content type']);
                }

                $page = LegalPage::where('slug', $type)->first();
                if (! $page) {
                    return response()->json(['success' => false, 'message' => 'Content not found']);
                }

                $sections = $page->sections()->orderBy('priority', 'asc')->with(['items' => function ($q) {
                    $q->orderBy('priority', 'asc');
                }])->get();

                $html = view('partials.legal-modal-content', compact('page', 'sections'))->render();

                return response()->json(['success' => true, 'html' => $html]);

            case 'geoip':
            case 'get_geoip':
                return $this->apiController->geoip();

            case 'booking':
                return $this->bookingController->checkout($request);

            case 'contact':
                return $this->submitContact($request);

            case 'logWhatsApp':
            case 'log_whatsapp':
                return $this->logWhatsapp($request);

            case 'check_email_status':
                return $this->emailVerificationController->status($request);

            case 'send_otp':
                return $this->emailVerificationController->sendOtp($request);

            case 'verify_otp':
                return $this->emailVerificationController->verifyOtp($request);

            case 'get_social_proof':
            case 'social_proof':
                return $this->getSocialProof();

            case 'subscribe_newsletter':
            case 'subscribe':
                return app(SubscriberController::class)->subscribe($request);

            case 'live_search':
            case 'search':
                return app(TourController::class)->liveSearch($request);

            default:
                return response()->json(['error' => 'Invalid action'], 400);
        }
    }

    /**
     * Protect CSRF-exempt /ajax.php state-changing endpoints against cross-origin forgery
     * and headerless bot abuse while keeping LiteSpeed-cached guest pages 419-free.
     */
    protected function verifySameOriginMutation(Request $request): ?JsonResponse
    {
        $allowedHosts = $this->resolveAllowedHosts($request);

        $secFetchSite = strtolower(trim((string) $request->headers->get('Sec-Fetch-Site', '')));
        if ($secFetchSite !== '' && ! in_array($secFetchSite, ['same-origin', 'same-site', 'none'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Cross-origin request forbidden.',
            ], 403);
        }

        $origin = trim((string) $request->headers->get('Origin', ''));
        $referer = trim((string) $request->headers->get('Referer', ''));

        if ($origin !== '') {
            if (strtolower($origin) === 'null') {
                $refHost = strtolower((string) parse_url($referer, PHP_URL_HOST));
                if (($refHost === '' || ! in_array($refHost, $allowedHosts, true)) && ! $this->hasValidSessionCsrfToken($request)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Untrusted request origin.',
                    ], 403);
                }

                return null;
            }

            $scheme = strtolower((string) parse_url($origin, PHP_URL_SCHEME));
            $originHost = strtolower((string) parse_url($origin, PHP_URL_HOST));
            if (! in_array($scheme, ['http', 'https'], true) || $originHost === '' || ! in_array($originHost, $allowedHosts, true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cross-origin request forbidden.',
                ], 403);
            }

            return null;
        }

        if ($referer !== '') {
            $refHost = strtolower((string) parse_url($referer, PHP_URL_HOST));
            if ($refHost === '' || ! in_array($refHost, $allowedHosts, true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cross-origin referer forbidden.',
                ], 403);
            }

            return null;
        }

        // Neither Origin nor Referer sent (non-browser HTTP client): require valid session CSRF token in production
        if (! app()->runningUnitTests() && ! SyntheticVisitorSession::isSimulating()) {
            if (! $this->hasValidSessionCsrfToken($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Missing origin verification headers.',
                ], 403);
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    protected function resolveAllowedHosts(Request $request): array
    {
        $seeds = array_filter([
            strtolower((string) $request->getHost()),
            strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)),
            'dunesdiscoverytourism.com',
        ]);

        $hosts = [];
        foreach ($seeds as $host) {
            $bare = preg_replace('/^www\./', '', trim($host));
            if ($bare === '') {
                continue;
            }
            $hosts[] = $bare;
            if (! in_array($bare, ['localhost', '127.0.0.1', '::1'], true)) {
                $hosts[] = 'www.'.$bare;
            }
        }

        return array_values(array_unique($hosts));
    }

    protected function hasValidSessionCsrfToken(Request $request): bool
    {
        if (! $request->hasSession()) {
            return false;
        }

        $sessionToken = (string) $request->session()->token();
        $provided = (string) ($request->header('X-CSRF-TOKEN') ?: $request->input('_token', ''));

        return $sessionToken !== '' && $provided !== '' && hash_equals($sessionToken, $provided);
    }

    public function getTiers(Request $request)
    {
        $tourId = (int) $request->input('tour_id');
        $tour = Tour::where('status', 'active')->find($tourId);
        if (! $tour) {
            return response()->json(['error' => 'Invalid tour'], 400);
        }

        $tiersQuery = $tour->tiers()->where('status', 'active');
        $withPivot = ['price', 'old_price', 'price_type'];
        if (SchemaCache::hasColumn('tour_tiers', 'child_price')) {
            $withPivot[] = 'child_price';
        }
        if (SchemaCache::hasColumn('tour_tiers', 'guest_count')) {
            $withPivot[] = 'guest_count';
        }
        $tiersQuery->withPivot($withPivot);

        $tiers = $tiersQuery
            ->get()
            ->map(function ($tier) {
                $guestCount = (int) ($tier->pivot->guest_count ?: ($tier->guest_count ?: 1));
                if ($guestCount <= 0) {
                    if (preg_match('/(6|six)/i', $tier->name ?? '')) {
                        $guestCount = 6;
                    } elseif (preg_match('/(4|four)/i', $tier->name ?? '')) {
                        $guestCount = 4;
                    } elseif (preg_match('/(2|two)/i', $tier->name ?? '')) {
                        $guestCount = 2;
                    } else {
                        $guestCount = 1;
                    }
                }

                return [
                    'id' => $tier->id,
                    'name' => $tier->name,
                    'description' => $tier->description,
                    'is_popular' => $tier->is_popular ? 1 : 0,
                    'price' => $tier->pivot->price,
                    'child_price' => $tier->pivot->child_price ?? 0,
                    'old_price' => $tier->pivot->old_price,
                    'price_type' => $tier->pivot->price_type,
                    'guest_count' => $guestCount,
                    'capacity' => $guestCount,
                ];
            });

        $popularSeen = false;
        $tiers = $tiers->map(function (array $t) use (&$popularSeen) {
            if (! empty($t['is_popular'])) {
                if ($popularSeen) {
                    $t['is_popular'] = 0;
                } else {
                    $popularSeen = true;
                }
            }

            return $t;
        })->values();

        $fallbackAddonImages = [
            'camel-ride' => 'addon-camel-ride-dubai-desert-running-caravan-sunset.webp',
            'falcon-photo' => 'addon-falcon-photo-dubai-desert-safari-camp-falconer.webp',
            'sandboarding' => 'addon-sandboarding-dubai-desert-boards-on-red-dune.webp',
            'dubai-frame' => 'addon-dubai-frame-entry-zabeel-park-panoramic-view.webp',
            'burj-khalifa-124' => 'addon-burj-khalifa-observation-deck-night-view-fountains.webp',
            'burj-khalifa-148' => 'addon-burj-khalifa-observation-deck-fountain-lake-promenade.webp',
            'louvre-abu-dhabi' => 'abu-dhabi-city-tour-louvre-abu-dhabi-floating-dome.webp',
            'quad-biking' => 'desert-safari-quad-biking-dubai-atv-rider-safety-flag.webp',
            'dune-buggy' => 'dune-buggy-rental-dubai-polaris-rzr-convoy-red-dunes.webp',
        ];

        $addons = $tour->addons()
            ->where('status', 'active')
            ->get()
            ->map(function ($addon) use ($fallbackAddonImages) {
                $dbImage = ! empty($addon->image) ? trim((string) $addon->image) : null;

                return [
                    'id' => $addon->id,
                    'name' => $addon->name,
                    'description' => $addon->description,
                    'icon' => $addon->icon ?: 'plus-circle',
                    'price' => (float) $addon->pivot->price,
                    'price_type' => $addon->price_type ?: 'per_person',
                    'image' => $dbImage ?: ($fallbackAddonImages[$addon->slug] ?? null),
                ];
            });

        return response()->json([
            'tiers' => $tiers,
            'addons' => $addons,
        ]);
    }

    public function submitContact(Request $request)
    {
        return $this->pageController->submitContact($request);
    }

    public function logWhatsapp(Request $request)
    {
        return $this->pageController->logWhatsapp($request);
    }

    /**
     * Return non-intrusive live booking social proof items with authentic fallbacks.
     * Excludes unpaid/abandoned online checkouts while keeping confirmed cash & paid bookings.
     */
    public function getSocialProof()
    {
        try {
            $settings = app(SettingsService::class)->all();
            if ((string) ($settings->get('social_proof_enabled', '1')) === '0') {
                return response()->json([
                    'success' => true,
                    'items' => [],
                ]);
            }

            $source = (string) ($settings->get('social_proof_source', 'all'));
            $localeKey = app()->getLocale() ?: 'en';

            $proofs = Cache::remember('site_social_proof_feed_'.$source.'_'.$localeKey, 600, function () use ($source, $localeKey) {
                $list = [];

                if ($source !== 'custom_only') {
                    try {
                        $recentBookings = Booking::whereNotNull('tour_id')
                            ->where(function ($q) {
                                $q->whereIn('status', ['confirmed', 'completed', 'paid', 'advance_paid'])
                                    ->orWhere(function ($cashPending) {
                                        $cashPending->where('status', 'pending')
                                            ->where(function ($pm) {
                                                $pm->where('payment_method', 'cash')
                                                    ->orWhereIn('payment_status', ['paid', 'partial', 'completed']);
                                            });
                                    });
                            })
                            ->with('tour:id,name,slug,hero_image')
                            ->latest()
                            ->take(12)
                            ->get();

                        foreach ($recentBookings as $b) {
                            $tourName = $b->tour ? $b->tour->name : ($b->tour_name ?: 'Premium Desert Safari Dubai');
                            $tourSlug = $b->tour ? $b->tour->slug : 'tours';
                            $heroImage = ($b->tour && $b->tour->hero_image) ? $b->tour->hero_image : 'evening-desert-safari-dubai-hero.avif';

                            $nameParts = preg_split('/\s+/', trim((string) ($b->name ?: 'Guest')));
                            $firstName = $nameParts[0] ?: 'Guest';
                            $initial = isset($nameParts[1]) && ! empty($nameParts[1]) ? strtoupper(substr($nameParts[1], 0, 1)).'.' : '';
                            $displayName = $initial ? "{$firstName} {$initial}" : $firstName;

                            $createdAt = $b->created_at ? Carbon::instance($b->created_at) : now()->subMinute();
                            if ($createdAt->greaterThan(now()->subMinute())) {
                                $createdAt = now()->subMinute();
                            }
                            $timeAgo = $createdAt->copy()->locale($localeKey)->diffForHumans();

                            $list[] = [
                                'name' => $displayName,
                                'tour' => $tourName,
                                'url' => localized_route('tours.show', ['slug' => $tourSlug]),
                                'image' => resolve_tour_image($heroImage),
                                'time_ago' => $timeAgo,
                                'location' => 'Dubai',
                            ];
                        }
                    } catch (\Throwable $e) {
                        Log::debug('Social proof query skipped: '.$e->getMessage());
                    }
                }

                // Never fabricate synthetic customer bookings; return only verified real bookings.
                return $list;
            });

            return response()->json([
                'success' => true,
                'items' => $proofs,
            ]);
        } catch (\Throwable $e) {
            Log::debug('Social proof endpoint fallback: '.$e->getMessage());

            return response()->json([
                'success' => true,
                'items' => [],
            ]);
        }
    }
}
