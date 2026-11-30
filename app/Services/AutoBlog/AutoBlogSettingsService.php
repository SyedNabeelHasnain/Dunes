<?php

namespace App\Services\AutoBlog;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class AutoBlogSettingsService
{
    public const CACHE_KEY = 'auto_blog_settings_cache_v1';

    public const SECRET_KEYS = [
        'auto_blog_llm_api_key',
        'auto_blog_critic_api_key',
        'auto_blog_pexels_api_key',
        'auto_blog_pixabay_api_key',
    ];

    public const DEFAULT_CLICHE_BLACKLIST = [
        'delve',
        'delving',
        'tapestry',
        'testament to',
        'in conclusion',
        'it is worth noting',
        "it's worth noting",
        'in today\'s fast-paced world',
        'fast-paced world',
        'game-changer',
        'game changer',
        'unleash',
        'elevate your',
        'embark on a journey',
        'unforgettable journey',
        'bustling metropolis',
        'hidden gem',
        'beckons',
        'symphony of',
        'kaleidoscope of',
        'without further ado',
        'look no further',
        'whether you are a',
        "whether you're a",
        'nestled in the heart',
        'in the heart of',
        'a must-visit',
        'realm of',
        'ever-evolving',
        'landscape of',
        'moreover',
        'furthermore',
        'consequently',
        'pivotal role',
        'holistic approach',
        'seamlessly blends',
        'rich tapestry',
        'beacon of',
        'treasure trove',
        'paramount importance',
        'unparalleled experience',
        'second to none',
        'leaves no stone unturned',
        'bucket list adventure',
        'once-in-a-lifetime experience',
        'world-class experience',
        'indulge in',
        'immerse yourself in',
        'like never before',
        'beyond imagination',
        'unlock the magic',
        'magic awaits',
        'journey of a lifetime',
        'at the end of the day',
        'in summary',
        'to sum up',
        'all in all',
        'rest assured',
        'needless to say',
        'first and foremost',
    ];

    public const DEFAULT_SAFETY_BLOCKLIST = [
        'murder',
        'killed',
        'dead',
        'death',
        'suicide',
        'terrorist',
        'bomb',
        'shooting',
        'massacre',
        'war',
        'airstrike',
        'missile',
        'crash',
        'earthquake',
        'tsunami',
        'scandal',
        'arrested',
        'prison',
        'porn',
        'xxx',
        'casino',
        'gambling',
        'betting',
        'crypto scam',
        'fraud',
        'overdose',
        'protest',
        'riot',
        'election',
        'rayna tours',
        'oceanair',
        'platinum heritage',
        'getyourguide',
        'viator',
        'headout',
        'klook',
    ];

    public const DEFAULT_AUTHORS = [
        [
            'name' => 'Tariq Al Mansoori',
            'title' => 'Senior Desert Marshal & UAE Travel Editor',
            'bio' => 'Licensed Dubai desert expedition lead with 12 years guiding off-road convoys across Lahbab Red Dunes, Hatta, and Abu Dhabi cultural routes.',
        ],
        [
            'name' => 'Nadia Haddad',
            'title' => 'Dubai Cultural & Family Itinerary Specialist',
            'bio' => 'UAE hospitality researcher and family travel planner covering Old Dubai heritage districts, cruise port shore excursions, and Marina waterfront dining.',
        ],
        [
            'name' => 'Samir Khoury',
            'title' => 'UAE Adventure & Off-Road Operations Lead',
            'bio' => 'Certified dune safety instructor and motorsport enthusiast specializing in Can-Am buggy routes, sunrise photography trips, and seasonal desert logistics.',
        ],
    ];

    public function getDefaults(): array
    {
        return [
            'auto_blog_enabled' => '0',
            'auto_blog_posts_per_day' => '1',
            'auto_blog_schedule_times' => '09:30,16:30',
            'auto_blog_timezone' => 'Asia/Dubai',
            'auto_blog_active_days' => 'mon,tue,wed,thu,fri,sat,sun',
            'auto_blog_publish_mode' => 'approval_queue', // approval_queue | auto
            'auto_blog_trend_mode' => 'bridgeable_top3', // bridgeable_top3 | strict_raw_top3
            'auto_blog_trend_geo' => 'AE',
            'auto_blog_min_bridge_score' => '55',
            'auto_blog_trend_cooldown_days' => '30',
            'auto_blog_keyword_cooldown_days' => '7',
            'auto_blog_word_min' => '750',
            'auto_blog_word_max' => '1150',
            'auto_blog_min_quality_score' => '85',
            'auto_blog_max_topic_attempts' => '4',
            'auto_blog_max_title_similarity' => '0.55',
            'auto_blog_max_body_similarity' => '0.45',
            'auto_blog_llm_provider' => 'gemini', // gemini | openai | anthropic | openrouter
            'auto_blog_llm_model' => 'gemini-2.5-pro',
            'auto_blog_llm_api_key' => '',
            'auto_blog_critic_provider' => 'same', // same | gemini | openai | anthropic | openrouter
            'auto_blog_critic_model' => 'gemini-2.5-flash',
            'auto_blog_critic_api_key' => '',
            'auto_blog_openrouter_base_url' => 'https://openrouter.ai/api/v1',
            'auto_blog_monthly_budget_usd' => '25.00',
            'auto_blog_stock_priority' => 'pexels,pixabay,wikimedia,dam_fallback',
            'auto_blog_pexels_api_key' => '',
            'auto_blog_pixabay_api_key' => '',
            'auto_blog_images_per_post' => '2',
            'auto_blog_image_format' => 'webp', // webp | avif
            'auto_blog_vision_verify_images' => '0',
            'auto_blog_translation_engine' => 'llm', // llm | translation_manager
            'auto_blog_auto_indexnow' => '1',
            'auto_blog_notify_admin' => '1',
            'auto_blog_notify_email' => '',
            'auto_blog_cliche_blacklist' => implode("\n", self::DEFAULT_CLICHE_BLACKLIST),
            'auto_blog_safety_blocklist' => implode("\n", self::DEFAULT_SAFETY_BLOCKLIST),
            'auto_blog_authors_json' => json_encode(self::DEFAULT_AUTHORS, JSON_UNESCAPED_UNICODE),
        ];
    }

    public function all(): array
    {
        $defaults = $this->getDefaults();
        $keys = array_keys($defaults);

        $stored = Cache::remember(self::CACHE_KEY, 1800, function () use ($keys) {
            return Setting::whereIn('setting_key', $keys)->pluck('setting_value', 'setting_key')->toArray();
        });

        $merged = array_merge($defaults, $stored);

        foreach (self::SECRET_KEYS as $secretKey) {
            $merged[$secretKey] = $this->decryptSecret((string) ($merged[$secretKey] ?? ''));
        }

        // Optional .env fallbacks when CMS key is blank
        if ($merged['auto_blog_llm_api_key'] === '') {
            $merged['auto_blog_llm_api_key'] = (string) match ($merged['auto_blog_llm_provider']) {
                'openai' => env('OPENAI_API_KEY', ''),
                'anthropic' => env('ANTHROPIC_API_KEY', ''),
                'openrouter' => env('OPENROUTER_API_KEY', ''),
                default => env('GEMINI_API_KEY', ''),
            };
        }
        if ($merged['auto_blog_pexels_api_key'] === '') {
            $merged['auto_blog_pexels_api_key'] = (string) env('PEXELS_API_KEY', '');
        }
        if ($merged['auto_blog_pixabay_api_key'] === '') {
            $merged['auto_blog_pixabay_api_key'] = (string) env('PIXABAY_API_KEY', '');
        }

        return $merged;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        return $all[$key] ?? $default;
    }

    public function isEnabled(): bool
    {
        return in_array((string) $this->get('auto_blog_enabled', '0'), ['1', 'true', 'yes'], true);
    }

    public function getClicheBlacklist(): array
    {
        return $this->parseLines((string) $this->get('auto_blog_cliche_blacklist', ''));
    }

    public function getSafetyBlocklist(): array
    {
        return $this->parseLines((string) $this->get('auto_blog_safety_blocklist', ''));
    }

    public function getAuthorPersonas(): array
    {
        $raw = (string) $this->get('auto_blog_authors_json', '');
        $decoded = json_decode($raw, true);

        return is_array($decoded) && ! empty($decoded) ? $decoded : self::DEFAULT_AUTHORS;
    }

    public function getScheduleTimes(): array
    {
        $raw = (string) $this->get('auto_blog_schedule_times', '09:30');
        $parts = array_filter(array_map('trim', explode(',', $raw)));
        $valid = [];
        foreach ($parts as $p) {
            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $p)) {
                $valid[] = $p;
            }
        }

        return ! empty($valid) ? array_values(array_unique($valid)) : ['09:30'];
    }

    public function getStockPriority(): array
    {
        $raw = (string) $this->get('auto_blog_stock_priority', 'pexels,pixabay,wikimedia,dam_fallback');
        $allowed = ['pexels', 'pixabay', 'wikimedia', 'dam_fallback'];
        $items = array_values(array_intersect(
            array_map(static fn ($v) => strtolower(trim($v)), explode(',', $raw)),
            $allowed
        ));

        return ! empty($items) ? $items : $allowed;
    }

    public function update(array $input): void
    {
        $defaults = $this->getDefaults();

        foreach ($defaults as $key => $defaultVal) {
            if (! array_key_exists($key, $input)) {
                continue;
            }

            $value = $input[$key];

            if (in_array($key, self::SECRET_KEYS, true)) {
                $trimmed = trim((string) $value);
                // Empty secret input preserves existing key unless explicit clear marker passed
                if ($trimmed === '' || str_contains($trimmed, '••••')) {
                    continue;
                }
                if ($trimmed === '__CLEAR__') {
                    $storedValue = '';
                } else {
                    $storedValue = 'enc::' . Crypt::encryptString($trimmed);
                }
            } else {
                $storedValue = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : trim((string) $value);
            }

            Setting::updateOrCreate(
                ['setting_key' => $key],
                ['setting_value' => $storedValue]
            );
        }

        $this->clearCache();
    }

    public function getMaskedSecrets(): array
    {
        $all = $this->all();
        $out = [];
        foreach (self::SECRET_KEYS as $k) {
            $val = (string) ($all[$k] ?? '');
            if ($val === '') {
                $out[$k] = '';
            } elseif (strlen($val) <= 8) {
                $out[$k] = '••••••••';
            } else {
                $out[$k] = substr($val, 0, 4) . '••••••••' . substr($val, -4);
            }
        }

        return $out;
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget('site_settings_cache');
    }

    protected function decryptSecret(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        if (str_starts_with($raw, 'enc::')) {
            try {
                return Crypt::decryptString(substr($raw, 5));
            } catch (\Throwable) {
                return '';
            }
        }

        return $raw;
    }

    protected function parseLines(string $text): array
    {
        $lines = preg_split('/[\r\n,]+/', $text) ?: [];

        return array_values(array_unique(array_filter(array_map(
            static fn ($line) => strtolower(trim((string) $line)),
            $lines
        ))));
    }
}
