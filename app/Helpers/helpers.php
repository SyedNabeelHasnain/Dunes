<?php

use App\Models\Language;
use App\Models\Review;
use App\Models\Tour;
use App\Services\DynamicPricingTokenService;
use App\Services\ReviewMediaGalleryService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

if (! function_exists('buildHtmlAttrs')) {
    function buildHtmlAttrs(array $attrs = []): string
    {
        $parts = [];
        foreach ($attrs as $key => $value) {
            if ($value === null || $value === false) {
                continue;
            }
            $k = htmlspecialchars((string) $key, ENT_QUOTES, 'UTF-8');
            if ($value === true) {
                $parts[] = $k;
            } else {
                $parts[] = $k.'="'.htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8').'"';
            }
        }

        return $parts ? ' '.implode(' ', $parts) : '';
    }
}

if (! function_exists('renderFloatingInput')) {
    function renderFloatingInput(array $opts = []): string
    {
        $type = $opts['type'] ?? 'text';
        $id = $opts['id'] ?? '';
        $name = $opts['name'] ?? '';
        $label = $opts['label'] ?? '';
        $placeholder = $opts['placeholder'] ?? '';
        $autocomplete = $opts['autocomplete'] ?? '';
        $required = ! empty($opts['required']);
        $wrapperClass = $opts['wrapperClass'] ?? 'relative rounded-xl';
        $inputClass = $opts['inputClass'] ?? 'w-full rounded-xl border border-slate-200 px-3.5 pt-5 pb-2 text-base sm:text-xs font-semibold text-slate-800 outline-hidden focus:border-primary';
        $labelClass = $opts['labelClass'] ?? 'absolute text-[10px] uppercase font-bold text-slate-400 start-3.5 top-1.5 transition-all pointer-events-none';
        $wrapperAttrs = $opts['wrapperAttrs'] ?? [];
        $inputAttrs = $opts['inputAttrs'] ?? [];
        $labelAttrs = $opts['labelAttrs'] ?? [];

        $wrapperAttrs['class'] = $wrapperClass;
        $inputAttrs['type'] = $type;
        $inputAttrs['id'] = $id;
        $inputAttrs['name'] = $name;
        $inputAttrs['class'] = $inputClass;

        if ($placeholder !== '') {
            $inputAttrs['placeholder'] = $placeholder;
        }
        if ($autocomplete !== '') {
            $inputAttrs['autocomplete'] = $autocomplete;
        }
        if ($required) {
            $inputAttrs['required'] = true;
        }
        if ($type === 'tel') {
            $extLabelAttrs = array_merge($labelAttrs, [
                'for' => $id,
                'class' => $opts['labelClass'] ?? 'block text-[11px] font-extrabold text-slate-700 uppercase tracking-wider mb-1.5',
            ]);
            $inputAttrs['class'] = $opts['inputClass'] ?? 'w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-base sm:text-sm font-semibold text-slate-800 outline-hidden focus:border-primary';

            return '<div><label'.buildHtmlAttrs($extLabelAttrs).'>'.htmlspecialchars($label, ENT_QUOTES, 'UTF-8').'</label><div'.buildHtmlAttrs($wrapperAttrs).'><input'.buildHtmlAttrs($inputAttrs).'></div></div>';
        }
        if ($labelClass !== '') {
            $labelAttrs['class'] = $labelClass;
        }
        $labelAttrs['for'] = $id;

        return '<div'.buildHtmlAttrs($wrapperAttrs).'><input'.buildHtmlAttrs($inputAttrs).'><label'.buildHtmlAttrs($labelAttrs).'>'.htmlspecialchars($label, ENT_QUOTES, 'UTF-8').'</label></div>';
    }
}

if (! function_exists('renderFloatingTextarea')) {
    function renderFloatingTextarea(array $opts = []): string
    {
        $id = $opts['id'] ?? '';
        $name = $opts['name'] ?? '';
        $label = $opts['label'] ?? '';
        $placeholder = $opts['placeholder'] ?? '';
        $autocomplete = $opts['autocomplete'] ?? '';
        $required = ! empty($opts['required']);
        $wrapperClass = $opts['wrapperClass'] ?? 'relative rounded-xl';
        $inputClass = $opts['inputClass'] ?? 'w-full rounded-xl border border-slate-200 px-3.5 pt-5 pb-2 text-xs font-semibold text-slate-800 outline-hidden focus:border-primary';
        $labelClass = $opts['labelClass'] ?? 'absolute text-[10px] uppercase font-bold text-slate-400 start-3.5 top-1.5 transition-all pointer-events-none';
        $wrapperAttrs = $opts['wrapperAttrs'] ?? [];
        $inputAttrs = $opts['inputAttrs'] ?? [];
        $labelAttrs = $opts['labelAttrs'] ?? [];

        $wrapperAttrs['class'] = $wrapperClass;
        $inputAttrs['id'] = $id;
        $inputAttrs['name'] = $name;
        $inputAttrs['class'] = $inputClass;

        if ($placeholder !== '') {
            $inputAttrs['placeholder'] = $placeholder;
        }
        if ($autocomplete !== '') {
            $inputAttrs['autocomplete'] = $autocomplete;
        }
        if ($required) {
            $inputAttrs['required'] = true;
        }
        if ($labelClass !== '') {
            $labelAttrs['class'] = $labelClass;
        }
        $labelAttrs['for'] = $id;

        return '<div'.buildHtmlAttrs($wrapperAttrs).'><textarea'.buildHtmlAttrs($inputAttrs).'></textarea><label'.buildHtmlAttrs($labelAttrs).'>'.htmlspecialchars($label, ENT_QUOTES, 'UTF-8').'</label></div>';
    }
}

if (! function_exists('localized_route')) {
    /**
     * Generate a localized URL for a named route.
     */
    function localized_route(string $name, mixed $parameters = [], ?string $locale = null, bool $absolute = true): string
    {
        $targetLocale = $locale ?: app()->getLocale();

        // English is the default root locale - no prefix
        if ($targetLocale === 'en' || empty($targetLocale)) {
            $baseName = str_starts_with($name, 'locale.') ? substr($name, 7) : $name;
            if ($baseName === 'home') {
                return $absolute ? (rtrim(url('/'), '/').'/') : '/';
            }

            return route($baseName, $parameters, $absolute);
        }

        // Non-default locale: if named localized route exists, use it directly
        $localizedName = str_starts_with($name, 'locale.') ? $name : "locale.{$name}";
        $routes = Route::getRoutes();
        if ($routes && $routes->hasNamedRoute($localizedName)) {
            if (is_array($parameters)) {
                $params = array_merge(['locale' => $targetLocale], $parameters);
            } elseif ($parameters !== null && $parameters !== '') {
                $routeObj = $routes->getByName($localizedName);
                $paramNames = $routeObj ? $routeObj->parameterNames() : [];
                $secondParam = $paramNames[1] ?? 'slug';
                $params = ['locale' => $targetLocale, $secondParam => $parameters];
            } else {
                $params = ['locale' => $targetLocale];
            }

            return route($localizedName, $params, $absolute);
        }

        // Fallback: manually construct localized URL
        $baseName = str_starts_with($name, 'locale.') ? substr($name, 7) : $name;
        $relativePath = route($baseName, $parameters, false);
        $cleanPath = preg_replace('#^/[a-z]{2}(-[a-z]{2})?(?=/|$)#', '', $relativePath);
        $localizedPath = ($cleanPath === '/' || $cleanPath === '') ? "/{$targetLocale}" : "/{$targetLocale}{$cleanPath}";

        return $absolute ? url($localizedPath) : $localizedPath;
    }
}

if (! function_exists('switch_locale_url')) {
    /**
     * Generate the clean canonical URL to switch the current page to the target locale.
     */
    function switch_locale_url(string $targetLocale): string
    {
        $request = request();
        $segments = $request->segments();

        // Check if the first segment is an active non-default language
        if (! empty($segments)) {
            $first = $segments[0];
            $knownCodes = ['en', 'ar', 'ru', 'es', 'it'];
            try {
                $languages = Language::getActive();
                if (($languages->contains('code', $first) || in_array($first, $knownCodes, true)) && $first !== 'en') {
                    array_shift($segments);
                } elseif ($first === 'en') {
                    array_shift($segments);
                }
            } catch (Throwable $e) {
                if (in_array($first, $knownCodes, true)) {
                    array_shift($segments);
                }
            }
        }

        if ($targetLocale === 'en' || empty($targetLocale)) {
            $path = empty($segments) ? '/' : '/'.implode('/', $segments);
        } else {
            $path = empty($segments) ? "/{$targetLocale}" : "/{$targetLocale}/".implode('/', $segments);
        }

        $baseUrl = ($path === '/') ? rtrim(url('/'), '/').'/' : url($path);

        $pageNum = (int) $request->query('page', 0);
        if ($pageNum > 1 && empty($request->except('page'))) {
            return $baseUrl.'?page='.$pageNum;
        }

        return $baseUrl;
    }
}

if (! function_exists('resolve_og_image')) {
    /**
     * Normalize any OG image path or URL to an absolute existing asset URL.
     */
    function resolve_og_image(?string $raw, string $fallback = 'images/desert-safari-poster.webp'): string
    {
        if (empty($raw)) {
            return asset($fallback);
        }

        $legacyMap = [
            'og-default.jpg' => 'images/desert-safari-poster.webp',
            'og-home.jpg' => 'images/evening-desert-safari-dubai-dune-discovery-tourism.webp',
            'og-tours.jpg' => 'images/dubai-desert-safari-tour-dune-discovery-tourism.webp',
            'og-blog.jpg' => 'images/desert-safari-dubai-dune-discovery-tourism-HD.webp',
            'og-about.jpg' => 'images/dubai-desert-safar-camel-ride-dune-discovery-tourism.webp',
            'og-contact.jpg' => 'images/dubai-desert-safari-camp-dune-discovery-tourism.webp',
            'og-faq.jpg' => 'images/dubai-desert-safari-dune-bashing-dune-discovery-tourism.webp',
            'og-rate-card.jpg' => 'images/dubai-desert-safari-bbq-dune-discovery-tourism.webp',
        ];

        $basename = basename(parse_url($raw, PHP_URL_PATH) ?: $raw);
        if (isset($legacyMap[$basename])) {
            return asset($legacyMap[$basename]);
        }

        if (str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://')) {
            $parsedHost = strtolower((string) parse_url($raw, PHP_URL_HOST));
            $appHost = strtolower((string) (parse_url(config('app.url'), PHP_URL_HOST) ?: 'dunesdiscoverytourism.com'));
            if (! in_array($parsedHost, [$appHost, 'www.'.$appHost, 'localhost', '127.0.0.1', 'dunesdiscoverytourism.com', 'www.dunesdiscoverytourism.com'], true)) {
                return $raw;
            }
            $raw = (string) (parse_url($raw, PHP_URL_PATH) ?: '');
            if (empty($raw)) {
                return asset($fallback);
            }
        }

        $clean = ltrim($raw, '/');
        if (! str_starts_with($clean, 'images/') && ! str_starts_with($clean, 'storage/') && ! str_starts_with($clean, 'uploads/')) {
            $clean = 'images/'.$clean;
        }

        if (file_exists(public_path($clean))) {
            return asset($clean);
        }

        if (str_starts_with($clean, 'storage/')) {
            $storageRel = substr($clean, strlen('storage/'));
            if (file_exists(storage_path('app/public/'.$storageRel))) {
                return asset($clean);
            }
        }

        $baseNoExt = preg_replace('/\.(jpe?g|png|webp|avif)$/i', '', $clean);
        foreach (['.avif', '.webp', '.jpg', '.jpeg', '.png'] as $ext) {
            if (file_exists(public_path($baseNoExt.$ext))) {
                return asset($baseNoExt.$ext);
            }
        }

        // Also check images/blog/ if a blog image filename was passed without blog/ subfolder
        $blogBase = 'images/blog/'.basename($baseNoExt);
        foreach (['.avif', '.webp', '.jpg', '.jpeg', '.png'] as $ext) {
            if (file_exists(public_path($blogBase.$ext))) {
                return asset($blogBase.$ext);
            }
        }

        return asset($fallback);
    }
}

if (! function_exists('normalize_google_ads_id')) {
    /**
     * Normalize a Google Ads tag/customer ID to canonical AW-XXXXXXXXXX format.
     * Converts bare customer IDs like "7927294548" or "792-729-4548" to "AW-7927294548".
     */
    function normalize_google_ads_id(?string $raw): string
    {
        $val = trim((string) $raw);
        if ($val === '') {
            return '';
        }

        // Strip formatting hyphens/spaces in numeric IDs (e.g. 792-729-4548)
        if (preg_match('/^aw[-\s]*(\d[\d\-\s]{4,18}\d)$/i', $val, $m)) {
            return 'AW-'.preg_replace('/\D/', '', $m[1]);
        }

        if (preg_match('/^\d[\d\-\s]{4,18}\d$/', $val)) {
            return 'AW-'.preg_replace('/\D/', '', $val);
        }

        if (str_starts_with(strtolower($val), 'aw-')) {
            return 'AW-'.substr($val, 3);
        }

        return $val;
    }
}

if (! function_exists('sanitize_csv_cell')) {
    /**
     * Neutralize spreadsheet formula injection (=, +, -, @, tab, CR) while keeping E.164 phone numbers readable.
     */
    function sanitize_csv_cell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        if (preg_match('/^[\s]*[=+\-@\t\r]/', $value)) {
            // Preserve legitimate E.164 international phone numbers like "+971 50 245 6056" (digits & spaces only; blocks +123-456 formula injection)
            if (preg_match('/^\+[1-9][0-9\s]{6,16}$/', trim($value))) {
                return $value;
            }

            return "'".$value;
        }

        return $value;
    }
}

if (! function_exists('safe_uploaded_image_ext')) {
    /**
     * Determine a safe server-verified image extension from MIME/magic bytes, never raw client filename.
     */
    function safe_uploaded_image_ext(UploadedFile $file, string $default = 'jpg'): string
    {
        $allowed = ['jpg', 'jpeg', 'png', 'webp', 'avif'];
        $guessed = strtolower((string) ($file->guessExtension() ?: $file->extension() ?: ''));
        if (in_array($guessed, $allowed, true)) {
            return $guessed === 'jpeg' ? 'jpg' : $guessed;
        }

        $mime = strtolower((string) $file->getMimeType());
        $mimeMap = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/avif' => 'avif',
        ];

        return $mimeMap[$mime] ?? $default;
    }
}

if (! function_exists('is_video_media_url')) {
    /**
     * Determine whether a media path or URL points to a supported HTML5 video file.
     */
    function is_video_media_url(?string $raw): bool
    {
        if (empty($raw)) {
            return false;
        }

        $path = (string) (parse_url(trim($raw), PHP_URL_PATH) ?: trim($raw));
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return in_array($ext, ['mp4', 'webm', 'mov', 'ogg', 'ogv', 'm4v'], true);
    }
}

if (! function_exists('video_media_mime_type')) {
    /**
     * Resolve the HTML5 MIME type for a video media path or URL.
     */
    function video_media_mime_type(?string $raw): string
    {
        $path = (string) (parse_url(trim((string) $raw), PHP_URL_PATH) ?: trim((string) $raw));
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($ext) {
            'webm' => 'video/webm',
            'mov' => 'video/quicktime',
            'ogg', 'ogv' => 'video/ogg',
            'm4v', 'mp4' => 'video/mp4',
            default => 'video/mp4',
        };
    }
}

if (! function_exists('resolve_video_poster_url')) {
    /**
     * Resolve an existing poster image URL for a video path, or null when no poster file exists.
     */
    function resolve_video_poster_url(?string $videoPath): ?string
    {
        if (empty($videoPath)) {
            return null;
        }

        $path = (string) (parse_url(trim($videoPath), PHP_URL_PATH) ?: trim($videoPath));
        $baseName = pathinfo($path, PATHINFO_FILENAME);
        if ($baseName === '') {
            return null;
        }

        $candidates = [
            "images/video-posters/{$baseName}.webp",
            "images/video-posters/{$baseName}.avif",
            "images/video-posters/{$baseName}.jpg",
            "images/video-posters/{$baseName}.jpeg",
            "images/video-posters/{$baseName}.png",
        ];

        foreach ($candidates as $rel) {
            if (file_exists(public_path($rel)) || file_exists(base_path('../public_html/'.$rel))) {
                return asset($rel);
            }
        }

        return null;
    }
}

if (! function_exists('resolve_tour_image')) {
    /**
     * Resolve a tour media path (seeded filename, image/video upload, storage upload, or absolute URL) to a valid web URL.
     */
    function resolve_tour_image(?string $raw, string $fallback = 'images/desert-safari-poster.avif'): string
    {
        if (empty($raw)) {
            return asset($fallback);
        }

        $raw = trim($raw);

        if (str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://')) {
            return $raw;
        }

        $clean = ltrim($raw, '/');

        if (str_starts_with($clean, 'storage/') || str_starts_with($clean, 'videos/') || str_starts_with($clean, 'assets/')) {
            return asset($clean);
        }

        if (str_starts_with($clean, 'tours/') || str_starts_with($clean, 'uploads/')) {
            return asset('storage/'.$clean);
        }

        if (str_starts_with($clean, 'images/')) {
            return asset($clean);
        }

        if (is_video_media_url($clean)) {
            if (file_exists(public_path($clean))) {
                return asset($clean);
            }
            if (file_exists(public_path('videos/'.$clean))) {
                return asset('videos/'.$clean);
            }
            if (file_exists(storage_path('app/public/'.$clean))) {
                return asset('storage/'.$clean);
            }

            return asset('videos/'.$clean);
        }

        if (file_exists(public_path('images/'.$clean))) {
            return asset('images/'.$clean);
        }

        if (file_exists(storage_path('app/public/'.$clean))) {
            return asset('storage/'.$clean);
        }

        $base = preg_replace('/\.(jpe?g|png|webp|avif)$/i', '', $clean);
        foreach (['.avif', '.webp', '.jpg', '.jpeg', '.png'] as $ext) {
            if (file_exists(public_path('images/'.$base.$ext))) {
                return asset('images/'.$base.$ext);
            }
            if (file_exists(storage_path('app/public/'.$base.$ext))) {
                return asset('storage/'.$base.$ext);
            }
        }

        return asset('images/'.$clean);
    }
}

if (! function_exists('sanitize_csv_row')) {
    /**
     * Sanitize an entire CSV row array against spreadsheet formula injection.
     */
    function sanitize_csv_row(array $row): array
    {
        return array_map(static fn ($cell) => sanitize_csv_cell($cell === null ? '' : $cell), $row);
    }
}

if (! function_exists('flush_review_and_social_proof_caches')) {
    /**
     * Purge all homepage review and social-proof feed cache variants.
     */
    function flush_review_and_social_proof_caches(): void
    {
        $keys = [
            'site_home_reviews_feed',
            'site_home_reviews_feed_v2',
            'site_home_first_party_reviews',
            Review::HOMEPAGE_CACHE_KEY,
            Review::HOMEPAGE_STATS_CACHE_KEY,
            ReviewMediaGalleryService::CACHE_KEY_ITEMS,
            ReviewMediaGalleryService::CACHE_KEY_HOMEPAGE,
            'site_llms_txt',
            'site_llms_full_txt',
            'site_social_proof_feed',
            'site_social_proof_feed_all',
            'site_social_proof_feed_bookings_only',
            'site_social_proof_feed_custom_only',
            'site_social_proof_feed_google',
            'site_social_proof_feed_tripadvisor',
            'site_social_proof_feed_website',
            'site_home_cache',
        ];
        foreach ($keys as $key) {
            Cache::forget($key);
        }
    }
}

if (! function_exists('normalize_e164_phone')) {
    /**
     * Normalize a user-submitted phone number into E.164 format (+<country><national>)
     * using an optional separate dial code from intl-tel-input when the visible input
     * contains only national digits. Preserves explicit 'N/A' or empty values safely.
     */
    function normalize_e164_phone(?string $rawPhone, ?string $dialCode = null): string
    {
        $trimmed = trim(strip_tags((string) $rawPhone));
        if ($trimmed === '' || strtoupper($trimmed) === 'N/A') {
            return $trimmed;
        }

        $cleanDial = preg_replace('/[^0-9]/', '', (string) $dialCode);

        // Already explicitly prefixed with +
        if (str_starts_with($trimmed, '+')) {
            $digits = preg_replace('/[^0-9]/', '', $trimmed);

            return $digits !== '' ? '+'.$digits : $trimmed;
        }

        $digits = preg_replace('/[^0-9]/', '', $trimmed);
        if ($digits === '') {
            return $trimmed;
        }

        // International 00 prefix (e.g. 0092345...)
        if (str_starts_with($digits, '00') && strlen($digits) >= 9) {
            return '+'.substr($digits, 2);
        }

        // Apply separate country dial code when supplied (e.g. dialCode='92', digits='3452335376' -> '+923452335376')
        if ($cleanDial !== '' && strlen($cleanDial) <= 4) {
            if (str_starts_with($digits, $cleanDial) && strlen($digits) >= strlen($cleanDial) + 7) {
                return '+'.$digits;
            }

            $national = ltrim($digits, '0');
            if ($national !== '') {
                return '+'.$cleanDial.$national;
            }
        }

        return $trimmed;
    }
}

if (! function_exists('resolve_pricing_tokens')) {
    /**
     * Resolve dynamic live pricing variables (e.g. {{min_price}}, {{tier_price:...}}, {{addon_price:...}})
     * against the active database pricing snapshot without mutating persisted CMS records.
     */
    function resolve_pricing_tokens(?string $text, ?Tour $tour = null, ?string $locale = null): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        if (! str_contains($text, '{{')) {
            return $text;
        }

        try {
            return app(DynamicPricingTokenService::class)->resolve($text, $tour, $locale);
        } catch (Throwable) {
            return $text;
        }
    }
}

if (! function_exists('pricing_token')) {
    /**
     * Resolve a single dynamic pricing token directly by name (safe inside Blade echo directives).
     */
    function pricing_token(string $token, ?string $target = null, ?string $fallback = null, ?Tour $tour = null, ?string $locale = null): string
    {
        try {
            return app(DynamicPricingTokenService::class)->resolveToken($token, $target, $fallback, $tour, $locale);
        } catch (Throwable) {
            return (string) ($fallback ?? '');
        }
    }
}

if (! function_exists('normalize_google_ads_conversion_label')) {
    /**
     * Normalize a Google Ads conversion label, automatically extracting the token from a pasted
     * `AW-XXXX/Label` string or full Google Ads `send_to` event snippet if present.
     */
    function normalize_google_ads_conversion_label(?string $raw): string
    {
        $clean = trim((string) ($raw ?? ''), " \t\n\r\0\x0B'\"");
        if ($clean === '') {
            return '';
        }

        if (preg_match("#['\"]?send_to['\"]?\s*[:=]\s*['\"]?AW-\d+/([A-Za-z0-9_-]{10,40})['\"]?#i", $clean, $m)) {
            return trim($m[1]);
        }

        if (preg_match('#^AW-\d+/([^\s/\'"]+)$#i', $clean, $m)) {
            return trim($m[1]);
        }

        return $clean;
    }
}

if (! function_exists('is_valid_google_ads_conversion_label')) {
    /**
     * Verify whether a configured Google Ads conversion label matches Google's alphanumeric token format
     * (10-40 chars, no spaces) rather than a human-readable conversion action name like "Booking" or "WhatsApp Inquiry".
     */
    function is_valid_google_ads_conversion_label(?string $label): bool
    {
        $clean = normalize_google_ads_conversion_label($label);

        return $clean !== '' && preg_match('/^[A-Za-z0-9_-]{10,40}$/', $clean) === 1;
    }
}
