<?php

namespace App\Services;

class SocialProfileService
{
    public const CANONICAL_TRIPADVISOR_URL = 'https://www.tripadvisor.com/Attraction_Review-g295424-d29026644-Reviews-Dunes_Discovery-Dubai_Emirate_of_Dubai.html';

    /**
     * Full ordered registry of supported social media platforms.
     * Adding a live URL for any platform in Admin -> Settings -> General automatically
     * activates it in the Website Footer, Contact Page, Email Templates, Twitter/X Cards,
     * and Schema.org Organization sameAs graph.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function platformRegistry(): array
    {
        return [
            'instagram' => [
                'setting_key' => 'social_instagram',
                'label' => 'Instagram',
                'aria_label' => 'Follow Dunes Discovery Tourism on Instagram',
                'icon' => 'bi-instagram',
                'admin_icon_color' => 'text-rose-600',
                'hover_class' => 'hover:bg-gradient-to-tr hover:from-amber-500 hover:via-rose-500 hover:to-purple-600 hover:text-white',
                'placeholder' => 'https://instagram.com/dunesdiscoverytourism',
                'help' => 'Official Instagram profile URL.',
            ],
            'facebook' => [
                'setting_key' => 'social_facebook',
                'label' => 'Facebook',
                'aria_label' => 'Follow Dunes Discovery Tourism on Facebook',
                'icon' => 'bi-facebook',
                'admin_icon_color' => 'text-blue-700',
                'hover_class' => 'hover:bg-blue-600 hover:text-white',
                'placeholder' => 'https://facebook.com/dunesdiscoverytourism',
                'help' => 'Official Facebook page URL.',
            ],
            'tiktok' => [
                'setting_key' => 'social_tiktok',
                'label' => 'TikTok',
                'aria_label' => 'Follow Dunes Discovery Tourism on TikTok',
                'icon' => 'bi-tiktok',
                'admin_icon_color' => 'text-slate-900',
                'hover_class' => 'hover:bg-slate-900 hover:text-white',
                'placeholder' => 'https://tiktok.com/@dunesdiscoverytourism',
                'help' => 'Official TikTok channel URL.',
            ],
            'youtube' => [
                'setting_key' => 'social_youtube',
                'label' => 'YouTube',
                'aria_label' => 'Subscribe to Dunes Discovery Tourism on YouTube',
                'icon' => 'bi-youtube',
                'admin_icon_color' => 'text-red-600',
                'hover_class' => 'hover:bg-red-600 hover:text-white',
                'placeholder' => 'https://youtube.com/@yourchannel',
                'help' => 'Official YouTube channel URL (leave empty until channel is live).',
            ],
            'twitter' => [
                'setting_key' => 'social_twitter',
                'alias_keys' => ['social_x'],
                'label' => 'X (Twitter)',
                'aria_label' => 'Follow Dunes Discovery Tourism on X (Twitter)',
                'icon' => 'bi-twitter-x',
                'admin_icon_color' => 'text-slate-900',
                'hover_class' => 'hover:bg-slate-900 hover:text-white',
                'placeholder' => 'https://x.com/dunesdiscovery',
                'help' => 'Official X / Twitter profile URL (also syncs twitter:site handle).',
            ],
            'linkedin' => [
                'setting_key' => 'social_linkedin',
                'label' => 'LinkedIn',
                'aria_label' => 'Connect with Dunes Discovery Tourism on LinkedIn',
                'icon' => 'bi-linkedin',
                'admin_icon_color' => 'text-sky-700',
                'hover_class' => 'hover:bg-sky-700 hover:text-white',
                'placeholder' => 'https://www.linkedin.com/company/dunes-discovery-tourism',
                'help' => 'Official LinkedIn company page URL.',
            ],
            'pinterest' => [
                'setting_key' => 'social_pinterest',
                'label' => 'Pinterest',
                'aria_label' => 'Follow Dunes Discovery Tourism on Pinterest',
                'icon' => 'bi-pinterest',
                'admin_icon_color' => 'text-red-700',
                'hover_class' => 'hover:bg-red-700 hover:text-white',
                'placeholder' => 'https://www.pinterest.com/dunesdiscoverytourism',
                'help' => 'Optional Pinterest profile URL.',
            ],
            'snapchat' => [
                'setting_key' => 'social_snapchat',
                'label' => 'Snapchat',
                'aria_label' => 'Follow Dunes Discovery Tourism on Snapchat',
                'icon' => 'bi-snapchat',
                'admin_icon_color' => 'text-amber-500',
                'hover_class' => 'hover:bg-amber-400 hover:text-slate-900',
                'placeholder' => 'https://www.snapchat.com/add/dunesdiscovery',
                'help' => 'Optional Snapchat public profile URL.',
            ],
            'threads' => [
                'setting_key' => 'social_threads',
                'label' => 'Threads',
                'aria_label' => 'Follow Dunes Discovery Tourism on Threads',
                'icon' => 'bi-threads',
                'admin_icon_color' => 'text-slate-800',
                'hover_class' => 'hover:bg-slate-800 hover:text-white',
                'placeholder' => 'https://www.threads.net/@dunesdiscoverytourism',
                'help' => 'Optional Threads profile URL.',
            ],
        ];
    }

    /**
     * All setting keys managed by the Social Media Registry.
     *
     * @return list<string>
     */
    public static function settingKeys(): array
    {
        $keys = [];
        foreach (self::platformRegistry() as $meta) {
            $keys[] = $meta['setting_key'];
            foreach (($meta['alias_keys'] ?? []) as $alias) {
                $keys[] = $alias;
            }
        }

        return array_values(array_unique(array_merge($keys, ['social_tripadvisor', 'social_google'])));
    }

    /**
     * Validate and normalize a public social profile URL.
     */
    public static function normalizeUrl(?string $raw): ?string
    {
        $url = trim((string) $raw);
        if ($url === '') {
            return null;
        }

        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }

        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        return $url;
    }

    /**
     * Normalize Settings array or Collection into a plain associative array.
     *
     * @param  array<string, mixed>|\Illuminate\Support\Collection<string, mixed>|\ArrayAccess<string, mixed>|null  $settings
     * @return array<string, mixed>
     */
    private static function toSettingsArray(array|\ArrayAccess|null $settings): array
    {
        if (is_array($settings)) {
            return $settings;
        }
        if ($settings instanceof \Illuminate\Support\Collection) {
            return $settings->all();
        }
        if ($settings instanceof \Traversable) {
            return iterator_to_array($settings);
        }

        return [];
    }

    /**
     * Return all configured, valid, active social media profiles for rendering in
     * Footer, Contact page, Email templates, and structured data.
     *
     * @param  array<string, mixed>|\Illuminate\Support\Collection<string, mixed>|\ArrayAccess<string, mixed>|null  $settings
     * @return list<array<string, mixed>>
     */
    public static function getActiveProfiles(array|\ArrayAccess|null $settings): array
    {
        $settings = self::toSettingsArray($settings);
        $active = [];

        foreach (self::platformRegistry() as $key => $meta) {
            $raw = $settings[$meta['setting_key']] ?? null;
            if (empty($raw) && ! empty($meta['alias_keys'])) {
                foreach ($meta['alias_keys'] as $alias) {
                    if (! empty($settings[$alias])) {
                        $raw = $settings[$alias];
                        break;
                    }
                }
            }

            $url = self::normalizeUrl(is_string($raw) ? $raw : null);
            if ($url === null) {
                continue;
            }

            $active[] = [
                'key' => $key,
                'setting_key' => $meta['setting_key'],
                'label' => $meta['label'],
                'aria_label' => $meta['aria_label'],
                'icon' => $meta['icon'],
                'hover_class' => $meta['hover_class'],
                'url' => $url,
            ];
        }

        return $active;
    }

    /**
     * Resolve the canonical TripAdvisor Attraction profile URL (never a UserReviewEdit action form).
     *
     * @param  array<string, mixed>|\Illuminate\Support\Collection<string, mixed>|\ArrayAccess<string, mixed>|null  $settings
     */
    public static function getCanonicalTripAdvisorUrl(array|\ArrayAccess|null $settings): string
    {
        $settings = self::toSettingsArray($settings);
        $raw = self::normalizeUrl(isset($settings['social_tripadvisor']) ? (string) $settings['social_tripadvisor'] : null);
        if ($raw && ! str_contains(strtolower($raw), 'userreviewedit')) {
            return $raw;
        }

        return self::CANONICAL_TRIPADVISOR_URL;
    }

    /**
     * Resolve the canonical Google Business Profile URL (never a login-walled writereview action).
     *
     * @param  array<string, mixed>|\Illuminate\Support\Collection<string, mixed>|\ArrayAccess<string, mixed>|null  $settings
     */
    public static function getCanonicalGoogleProfileUrl(array|\ArrayAccess|null $settings): ?string
    {
        $settings = self::toSettingsArray($settings);
        $cid = preg_replace('/[^0-9]/', '', (string) ($settings['google_cid'] ?? ''));
        if ($cid !== '') {
            return 'https://maps.google.com/?cid=' . $cid;
        }

        $raw = self::normalizeUrl(isset($settings['social_google']) ? (string) $settings['social_google'] : null);
        if ($raw && ! str_contains(strtolower($raw), 'writereview')) {
            return $raw;
        }

        return null;
    }

    /**
     * Build a strictly canonical, deduplicated Schema.org `sameAs` URL array.
     * Automatically reflects every active social platform plus canonical TripAdvisor & Google Business Profile.
     *
     * @param  array<string, mixed>|\Illuminate\Support\Collection<string, mixed>|\ArrayAccess<string, mixed>|null  $settings
     * @return list<string>
     */
    public static function getSameAsUrls(array|\ArrayAccess|null $settings): array
    {
        $settings = self::toSettingsArray($settings);
        $urls = [];

        $googleMapsUrl = self::getCanonicalGoogleProfileUrl($settings);
        if ($googleMapsUrl !== null) {
            $urls[] = $googleMapsUrl;
        }

        $tripAdvisorUrl = self::getCanonicalTripAdvisorUrl($settings);
        if ($tripAdvisorUrl !== '') {
            $urls[] = $tripAdvisorUrl;
        }

        // Apple Business Connect & Bing Places local directory entities when configured
        foreach (['apple_business_connect_url', 'bing_places_url'] as $dirKey) {
            $dirUrl = self::normalizeUrl(isset($settings[$dirKey]) ? (string) $settings[$dirKey] : null);
            if ($dirUrl !== null) {
                $urls[] = $dirUrl;
            }
        }

        foreach (self::getActiveProfiles($settings) as $profile) {
            $urls[] = $profile['url'];
        }

        return array_values(array_unique(array_filter($urls)));
    }

    /**
     * Resolve the `@handle` for Twitter/X Card meta tags (`twitter:site` / `twitter:creator`).
     * Automatically extracts handle from `social_twitter` / `social_x` if configured,
     * falling back to `twitter_handle` setting or `@dunesdiscovery`.
     *
     * @param  array<string, mixed>|\Illuminate\Support\Collection<string, mixed>|\ArrayAccess<string, mixed>|null  $settings
     */
    public static function getTwitterHandle(array|\ArrayAccess|null $settings): string
    {
        $settings = self::toSettingsArray($settings);
        $xUrl = self::normalizeUrl((string) ($settings['social_twitter'] ?? $settings['social_x'] ?? ''));
        if ($xUrl !== null) {
            $path = trim((string) parse_url($xUrl, PHP_URL_PATH), '/');
            $firstSegment = explode('/', $path)[0] ?? '';
            $clean = preg_replace('/[^A-Za-z0-9_]/', '', ltrim($firstSegment, '@'));
            if ($clean !== '' && ! in_array(strtolower($clean), ['intent', 'share', 'home', 'search', 'i'], true)) {
                return '@' . $clean;
            }
        }

        $configured = trim((string) ($settings['twitter_handle'] ?? ''));
        if ($configured !== '') {
            return str_starts_with($configured, '@') ? $configured : '@' . ltrim($configured, '@');
        }

        return '@dunesdiscovery';
    }
}
