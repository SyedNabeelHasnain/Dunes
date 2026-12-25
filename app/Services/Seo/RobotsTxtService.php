<?php

namespace App\Services\Seo;

use App\Models\Setting;

/**
 * Manages robots.txt directives, AI crawler category controls, and validation.
 */
class RobotsTxtService
{
    public const BOT_GROUPS = [
        'search_engines' => [
            'label' => 'Search Engines (Google, Bing, Apple)',
            'bots' => ['Googlebot', 'Bingbot', 'Applebot'],
        ],
        'ai_search' => [
            'label' => 'AI Search & Citation Crawlers',
            'bots' => ['OAI-SearchBot', 'Claude-SearchBot', 'PerplexityBot'],
        ],
        'user_requested' => [
            'label' => 'User-Requested Page Access',
            'bots' => ['ChatGPT-User', 'Claude-User'],
        ],
        'google_extended' => [
            'label' => 'Gemini Training & Grounding',
            'bots' => ['Google-Extended'],
        ],
        'ai_scrapers' => [
            'label' => 'AI Training & Bulk Scrapers',
            'bots' => ['GPTBot', 'ClaudeBot', 'CCBot', 'anthropic-ai', 'Bytespider', 'Amazonbot', 'Diffbot'],
        ],
    ];

    public function getCurrentContent(): string
    {
        $stored = Setting::getVal('robots_txt_content');
        if (is_string($stored) && trim($stored) !== '') {
            return $stored;
        }

        $publicPath = public_path('robots.txt');
        if (file_exists($publicPath)) {
            return (string) file_get_contents($publicPath);
        }

        return $this->defaultContent();
    }

    /**
     * Parse robots.txt into User-agent stanzas: [['agents' => [...], 'rules' => [['directive' => 'allow|disallow', 'path' => '...']]]]
     */
    private function parseStanzas(string $content): array
    {
        $stanzas = [];
        $current = null;
        $seenRuleInCurrent = false;

        foreach (preg_split('/\R/', $content) ?: [] as $rawLine) {
            $line = trim((string) preg_replace('/#.*$/', '', $rawLine));
            if ($line === '') {
                if ($current !== null && $seenRuleInCurrent) {
                    $stanzas[] = $current;
                    $current = null;
                    $seenRuleInCurrent = false;
                }

                continue;
            }

            if (preg_match('/^User-agent:\s*(.+)$/i', $line, $m)) {
                $agent = trim($m[1]);
                if ($current === null || $seenRuleInCurrent) {
                    if ($current !== null) {
                        $stanzas[] = $current;
                    }
                    $current = ['agents' => [$agent], 'rules' => []];
                    $seenRuleInCurrent = false;
                } else {
                    $current['agents'][] = $agent;
                }

                continue;
            }

            if ($current !== null && preg_match('/^([\w-]+):\s*(.*)$/i', $line, $m) && strtolower($m[1]) !== 'sitemap') {
                $current['rules'][] = [
                    'directive' => strtolower($m[1]),
                    'path' => trim($m[2]),
                ];
                $seenRuleInCurrent = true;
            }
        }

        if ($current !== null) {
            $stanzas[] = $current;
        }

        return $stanzas;
    }

    public function getBotStates(?string $content = null): array
    {
        $content ??= $this->getCurrentContent();
        $stanzas = $this->parseStanzas($content);
        $states = [];

        foreach (self::BOT_GROUPS as $group) {
            foreach ($group['bots'] as $bot) {
                $botLower = strtolower($bot);
                $matches = array_filter($stanzas, fn ($s) => in_array($botLower, array_map('strtolower', $s['agents']), true));
                if (empty($matches)) {
                    $states[$bot] = 'inherit';

                    continue;
                }
                $allow = false;
                $disallow = false;
                foreach ($matches as $stanza) {
                    foreach ($stanza['rules'] as $rule) {
                        if ($rule['directive'] === 'disallow' && $rule['path'] === '/') {
                            $disallow = true;
                        } elseif ($rule['directive'] === 'allow' && $rule['path'] === '/') {
                            $allow = true;
                        }
                    }
                }
                $states[$bot] = $disallow && ! $allow ? 'disallow' : 'allow';
            }
        }

        return $states;
    }

    /**
     * Extract custom User-agent: * rules beyond the baseline protected directives.
     */
    public function extractCustomDisallows(?string $content = null): string
    {
        $content ??= $this->getCurrentContent();
        $stanzas = $this->parseStanzas($content);
        $defaults = [
            'allow:/',
            'disallow:/admin/',
            'disallow:/booking/draft',
            'disallow:/ajax.php',
        ];

        $custom = [];
        foreach ($stanzas as $stanza) {
            if (! in_array('*', $stanza['agents'], true)) {
                continue;
            }
            foreach ($stanza['rules'] as $rule) {
                if (! in_array($rule['directive'], ['allow', 'disallow'], true)) {
                    continue;
                }
                $sig = $rule['directive'].':'.$rule['path'];
                if ($rule['path'] === '' || in_array(strtolower($sig), $defaults, true)) {
                    continue;
                }
                $label = ucfirst($rule['directive']).': '.$rule['path'];
                if (! in_array($label, $custom, true)) {
                    $custom[] = $label;
                }
            }
        }

        return implode("\n", $custom);
    }

    /**
     * Build clean robots.txt directives from selected bot policy map + custom lines.
     */
    public function compileFromBotPolicies(array $botPolicies, string $customDisallows = '', string $previousContent = ''): string
    {
        $baseUrl = rtrim((string) config('app.url', 'https://dunesdiscoverytourism.com'), '/');
        if (! str_starts_with($baseUrl, 'http')) {
            $baseUrl = 'https://dunesdiscoverytourism.com';
        }

        $siteRules = [
            'Allow: /',
            'Disallow: /admin/',
            'Disallow: /booking/draft',
            'Disallow: /ajax.php',
        ];

        foreach (preg_split('/\R/', $customDisallows) ?: [] as $line) {
            $trimmed = trim($line);
            if ($trimmed !== '' && ! in_array(strtolower($trimmed), ['disallow: /search', 'disallow: /thankyou', 'disallow: /payment-cancel', 'disallow: /unsubscribe/'], true)) {
                $siteRules[] = str_starts_with(strtolower($trimmed), 'disallow:') || str_starts_with(strtolower($trimmed), 'allow:')
                    ? $trimmed
                    : 'Disallow: /'.ltrim($trimmed, '/');
            }
        }

        $previousStates = $this->getBotStates($previousContent);
        $botPolicies += $previousStates;
        $stanzas = $this->parseStanzas($previousContent);
        $previousSiteRules = [];
        foreach ($stanzas as $stanza) {
            if (in_array('*', $stanza['agents'], true)) {
                $previousSiteRules = array_merge($previousSiteRules, $stanza['rules']);
            }
        }
        $extraRules = [];
        $otherGroups = [];
        $knownAgents = array_change_key_case($previousStates, CASE_LOWER);
        foreach ($stanzas as $stanza) {
            foreach ($stanza['agents'] as $agent) {
                $name = strtolower($agent);
                foreach ($stanza['rules'] as $rule) {
                    $line = ucfirst($rule['directive']).': '.$rule['path'];
                    if ($name !== '*' && ! isset($knownAgents[$name])) {
                        $otherGroups[$agent][] = $line;

                        continue;
                    }
                    // The visual form only owns root access and the shared site path list.
                    if (in_array($rule['directive'], ['allow', 'disallow'], true)
                        && ($rule['path'] === '/' || in_array($rule, $previousSiteRules, true))) {
                        continue;
                    }
                    $extraRules[$name][] = $line;
                }
            }
        }
        $lines = ['User-agent: *', ...$siteRules, ...array_unique($extraRules['*'] ?? []), ''];

        foreach (self::BOT_GROUPS as $group) {
            foreach ($group['bots'] as $bot) {
                if ($botPolicies[$bot] === 'inherit') {
                    continue;
                }
                $rules = $botPolicies[$bot] === 'disallow' ? ['Disallow: /'] : $siteRules;
                if ($botPolicies[$bot] !== 'disallow' || $previousStates[$bot] === 'disallow') {
                    $rules = array_unique([...$rules, ...($extraRules[strtolower($bot)] ?? [])]);
                }
                $lines = [...$lines, "User-agent: {$bot}", ...$rules, ''];
            }
        }

        foreach ($otherGroups as $agent => $rules) {
            $lines = [...$lines, "User-agent: {$agent}", ...array_unique($rules), ''];
        }
        $canonicalSitemap = "{$baseUrl}/sitemap_index.xml";
        $legacyDuplicateSitemap = strtolower("{$baseUrl}/sitemap.xml");
        $lines[] = "Sitemap: {$canonicalSitemap}";
        preg_match_all('/^Sitemap:\s*(\S+)/im', $previousContent, $sitemaps);
        foreach ($sitemaps[1] as $sitemap) {
            $normalizedSitemap = strtolower(trim($sitemap));
            if ($normalizedSitemap === strtolower($canonicalSitemap) || $normalizedSitemap === $legacyDuplicateSitemap) {
                continue;
            }
            if (! in_array('Sitemap: '.$sitemap, $lines, true)) {
                $lines[] = 'Sitemap: '.$sitemap;
            }
        }
        $lines[] = '';
        $lines[] = '# Generative Engine Optimization (GEO) & LLM Documentation';
        $lines[] = '# https://llmstxt.org/';
        $lines[] = "# {$baseUrl}/llms.txt";
        $lines[] = "# {$baseUrl}/llms-full.txt";

        return implode("\n", $lines);
    }

    /**
     * Validate robots.txt text for dangerous rules before saving.
     *
     * @return list<string> Validation errors (empty when valid)
     */
    public function validateContent(string $content): array
    {
        $errors = [];

        if (trim($content) === '') {
            $errors[] = 'robots.txt content cannot be empty.';

            return $errors;
        }

        foreach ($this->parseStanzas($content) as $stanza) {
            if (! in_array('*', $stanza['agents'], true)) {
                continue;
            }
            $hasAllowRoot = false;
            $hasDisallowRoot = false;
            foreach ($stanza['rules'] as $rule) {
                if ($rule['directive'] === 'allow' && $rule['path'] === '/') {
                    $hasAllowRoot = true;
                }
                if ($rule['directive'] === 'disallow' && $rule['path'] === '/') {
                    $hasDisallowRoot = true;
                }
            }
            if ($hasDisallowRoot && ! $hasAllowRoot) {
                $errors[] = 'Wildcard rule "User-agent: * Disallow: /" blocks the entire website from search indexing.';
                break;
            }
        }

        foreach (['/search', '/thankyou', '/payment-cancel', '/unsubscribe/'] as $noindexPage) {
            if (preg_match('/^Disallow:\s*'.preg_quote($noindexPage, '/').'\s*$/im', $content)) {
                $errors[] = "Do not Disallow '{$noindexPage}' so crawlers can read its meta noindex directive cleanly.";
            }
        }

        if (! preg_match('/^Disallow:\s*\/admin\/?/im', $content)) {
            $errors[] = 'robots.txt must disallow /admin/ backend paths.';
        }

        if (! str_contains(strtolower($content), 'sitemap:')) {
            $errors[] = 'Include at least one Sitemap: directive pointing to sitemap_index.xml.';
        }

        return $errors;
    }

    public function persistContent(string $content): void
    {
        Setting::setVal('robots_txt_content', $content);
    }

    private function defaultContent(): string
    {
        return $this->compileFromBotPolicies([]);
    }
}
