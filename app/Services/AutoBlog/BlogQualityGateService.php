<?php

namespace App\Services\AutoBlog;

use App\Models\AutoBlogRun;
use App\Models\BlogPost;
use App\Models\Page;
use App\Models\Tour;
use App\Services\Ai\LlmGatewayService;
use App\Services\LocationLandingService;

class BlogQualityGateService
{
    public const EMOJI_PATTERN = '/\p{Extended_Pictographic}|[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}]/u';
    public const DASH_PATTERN = '/\x{2014}|\x{2013}|&mdash;|&ndash;|&#8212;|&#8211;|\s--\s/u';

    public function __construct(
        protected AutoBlogSettingsService $settings,
        protected LlmGatewayService $llm
    ) {}

    /**
     * Hard programmatic PHP checks that NEVER rely solely on LLM obedience.
     */
    public function evaluateDeterministic(
        array $draft,
        array $selectedTrends = [],
        array $selectedNicheKeywords = [],
        bool $requireImages = false
    ): array {
        $errors = [];
        $warnings = [];

        $wordMin = (int) $this->settings->get('auto_blog_word_min', '750');
        $wordMax = (int) $this->settings->get('auto_blog_word_max', '1150');

        $html = (string) ($draft['content_html'] ?? '');
        $plainBody = $this->extractProseText($html);
        $wordCount = $this->countWords($plainBody);

        // Concatenate all text surfaces for forbidden punctuation / emoji / cliché scans
        $allTextParts = [
            (string) ($draft['title'] ?? ''),
            (string) ($draft['subtitle'] ?? ''),
            (string) ($draft['excerpt'] ?? ''),
            (string) ($draft['meta_title'] ?? ''),
            (string) ($draft['meta_desc'] ?? ''),
            (string) ($draft['ai_summary'] ?? ''),
            $plainBody,
        ];
        foreach ((array) ($draft['faqs'] ?? []) as $faq) {
            $allTextParts[] = (string) ($faq['question'] ?? '');
            $allTextParts[] = (string) ($faq['answer'] ?? '');
        }
        $allText = implode("\n", $allTextParts);

        // 1. Word Count Window
        if ($wordCount < $wordMin) {
            $errors[] = "Word count too short: {$wordCount} words (minimum required: {$wordMin}).";
        } elseif ($wordCount > $wordMax) {
            $errors[] = "Word count too long: {$wordCount} words (maximum allowed: {$wordMax}).";
        }

        // 2. Strict Zero Em-Dashes / En-Dashes
        $dashCount = preg_match_all(self::DASH_PATTERN, $allText . "\n" . $html);
        if ($dashCount > 0) {
            $errors[] = "Detected {$dashCount} forbidden em-dash/en-dash character(s) or entity(ies).";
        }

        // 3. Strict Zero Emojis / Pictographs
        $emojiCount = preg_match_all(self::EMOJI_PATTERN, $allText);
        if ($emojiCount > 0) {
            $errors[] = "Detected {$emojiCount} forbidden emoji/pictograph character(s).";
        }

        // 4. Configurable AI-Cliché Blacklist
        $clichesFound = [];
        $lowerAll = mb_strtolower($allText, 'UTF-8');
        foreach ($this->settings->getClicheBlacklist() as $phrase) {
            if ($phrase === '') {
                continue;
            }
            if (preg_match('/\b' . preg_quote($phrase, '/') . '\b/u', $lowerAll)) {
                $clichesFound[] = $phrase;
            }
        }
        if (! empty($clichesFound)) {
            $errors[] = 'Detected banned AI cliché phrase(s): ' . implode(', ', array_slice($clichesFound, 0, 8)) . '.';
        }

        // 5. Embedded <h1> and Heading Hierarchy Check (DOMDocument)
        $headingIssues = $this->auditHtmlDom($html, $requireImages);
        foreach ($headingIssues['errors'] as $e) {
            $errors[] = $e;
        }
        foreach ($headingIssues['warnings'] as $w) {
            $warnings[] = $w;
        }

        // 6. SEO Metadata & Title Bounds
        $titleLen = mb_strlen(trim((string) ($draft['title'] ?? '')), 'UTF-8');
        if ($titleLen < 25 || $titleLen > 90) {
            $errors[] = "Title length ({$titleLen} chars) outside healthy SEO range (25-90 chars).";
        }
        $metaTitleLen = mb_strlen(trim((string) ($draft['meta_title'] ?? '')), 'UTF-8');
        if ($metaTitleLen < 30 || $metaTitleLen > 75) {
            $warnings[] = "Meta title length ({$metaTitleLen} chars) is outside ideal 45-65 chars.";
        }
        $metaDescLen = mb_strlen(trim((string) ($draft['meta_desc'] ?? '')), 'UTF-8');
        if ($metaDescLen < 90 || $metaDescLen > 175) {
            $warnings[] = "Meta description length ({$metaDescLen} chars) is outside ideal 125-160 chars.";
        }
        if (empty($draft['focus_keyword'])) {
            $errors[] = 'Missing focus_keyword.';
        }

        // 7. Keyword Integration & Anti-Stuffing Check
        $kwCoverage = $this->auditKeywordCoverage($lowerAll, $wordCount, $selectedTrends, $selectedNicheKeywords);
        if (! empty($kwCoverage['missing_niche'])) {
            $errors[] = 'Missing required niche keyword concept(s): ' . implode(', ', $kwCoverage['missing_niche']) . '.';
        }
        if (! empty($kwCoverage['missing_trends'])) {
            $warnings[] = 'Weak coverage of trending keyword concept(s): ' . implode(', ', $kwCoverage['missing_trends']) . '.';
        }
        if (! empty($kwCoverage['stuffed'])) {
            $errors[] = 'Keyword stuffing detected (>3.0% density): ' . implode(', ', $kwCoverage['stuffed']) . '.';
        }

        // 8. Internal Link Validity Check
        $brokenLinks = $this->findBrokenInternalLinks($html);
        if (! empty($brokenLinks)) {
            $errors[] = 'Broken or nonexistent internal link(s) detected: ' . implode(', ', $brokenLinks) . '.';
        }

        // 9. FAQ Presence Check
        if (count((array) ($draft['faqs'] ?? [])) < 2) {
            $warnings[] = 'Fewer than 2 structured FAQs generated.';
        }

        return [
            'passed' => empty($errors),
            'word_count' => $wordCount,
            'dash_count' => (int) $dashCount,
            'emoji_count' => (int) $emojiCount,
            'cliches_found' => $clichesFound,
            'broken_links' => $brokenLinks,
            'h2_count' => $headingIssues['h2_count'],
            'image_count' => $headingIssues['image_count'],
            'keyword_coverage' => $kwCoverage,
            'errors' => $errors,
            'warnings' => $warnings,
        ];
    }

    /**
     * Adversarial Human-Editor LLM critique scoring 6 authenticity & SEO dimensions.
     */
    public function evaluateEditorialCritique(
        array $draft,
        array $selectedTrends,
        array $selectedNicheKeywords,
        ?AutoBlogRun $trackRun = null
    ): array {
        $minScore = (int) $this->settings->get('auto_blog_min_quality_score', '85');

        $system = implode("\n", [
            'You are a tough, skeptical human Managing Editor and Technical SEO Director at a top travel publication reviewing a draft written for Dunes Discovery Tourism (Dubai, UAE).',
            'Your job is to REJECT anything that sounds AI-written, generic, forced, clickbaity, inaccurate, or unhelpful to a real traveler planning a Dubai trip.',
            'Score each dimension strictly from 0 to 100:',
            '- human_authenticity: Does it sound genuinely written by an experienced Dubai local/guide with natural sentence rhythm?',
            '- trend_bridge_naturalness: Do the trending UAE keywords connect smoothly and logically to Dunes Discovery Tourism without feeling shoehorned?',
            '- factual_grounding: Are Dubai places, timings, AED pricing, and safety notes realistic and accurate?',
            '- reader_utility_seo: Does it give concrete, actionable value that genuinely helps dunesdiscoverytourism.com rank and convert?',
            '- zero_ai_cadence: Completely free of generic intros, repetitive triads, puffery, and robotic transitions?',
            '- commercial_taste: Subtle, trustworthy tour mentions without spammy sales language?',
            'Set verdict to:',
            '- "reject_topic" if trend_bridge_naturalness < 72 OR human_authenticity < 72 OR the fundamental angle feels forced/gimmicky.',
            '- "revise_prose" if the topic angle is good (>= 75) but writing, specificity, or pacing needs polishing.',
            '- "approve" ONLY if overall_score >= ' . $minScore . ' AND every single dimension >= 75.',
            'Return ONLY valid JSON.',
        ]);

        $user = json_encode([
            'niche_keywords' => array_column($selectedNicheKeywords, 'keyword'),
            'uae_trends' => array_column($selectedTrends, 'keyword'),
            'draft' => [
                'title' => $draft['title'] ?? '',
                'subtitle' => $draft['subtitle'] ?? '',
                'topic_angle' => $draft['topic_angle'] ?? '',
                'excerpt' => $draft['excerpt'] ?? '',
                'content_html' => $draft['content_html'] ?? '',
                'faqs' => $draft['faqs'] ?? [],
            ],
            'required_json_schema' => [
                'scores' => [
                    'human_authenticity' => 0,
                    'trend_bridge_naturalness' => 0,
                    'factual_grounding' => 0,
                    'reader_utility_seo' => 0,
                    'zero_ai_cadence' => 0,
                    'commercial_taste' => 0,
                ],
                'overall_score' => 0,
                'verdict' => 'approve|revise_prose|reject_topic',
                'strengths' => ['string'],
                'issues' => ['specific actionable critique items'],
                'summary' => '2 sentence editorial assessment',
            ],
        ], JSON_UNESCAPED_UNICODE);

        $res = $this->llm->generateJson($system, $user, 'critic', 0.15, 1600, $trackRun);
        $data = $res['data'];

        $scores = is_array($data['scores'] ?? null) ? $data['scores'] : [];
        $dims = ['human_authenticity', 'trend_bridge_naturalness', 'factual_grounding', 'reader_utility_seo', 'zero_ai_cadence', 'commercial_taste'];
        $cleanScores = [];
        $minDim = 100;
        foreach ($dims as $d) {
            $val = max(0, min(100, (int) ($scores[$d] ?? 0)));
            $cleanScores[$d] = $val;
            $minDim = min($minDim, $val);
        }

        $overall = ! empty($cleanScores) ? (int) round(array_sum($cleanScores) / count($cleanScores)) : 0;
        $verdict = strtolower(trim((string) ($data['verdict'] ?? 'revise_prose')));
        if (! in_array($verdict, ['approve', 'revise_prose', 'reject_topic'], true)) {
            $verdict = 'revise_prose';
        }

        // Enforce hard threshold even if model says approve with low numbers
        if ($overall < $minScore || $minDim < 75) {
            if ($cleanScores['trend_bridge_naturalness'] < 72 || $cleanScores['human_authenticity'] < 72) {
                $verdict = 'reject_topic';
            } elseif ($verdict === 'approve') {
                $verdict = 'revise_prose';
            }
        }

        return [
            'passed' => $verdict === 'approve' && $overall >= $minScore && $minDim >= 75,
            'overall_score' => $overall,
            'min_dimension_score' => $minDim,
            'scores' => $cleanScores,
            'verdict' => $verdict,
            'strengths' => array_values((array) ($data['strengths'] ?? [])),
            'issues' => array_values((array) ($data['issues'] ?? [])),
            'summary' => trim((string) ($data['summary'] ?? '')),
        ];
    }

    /**
     * Clean stray em-dashes/en-dashes and emojis cleanly from any text field.
     */
    public function sanitizeForbiddenChars(string $text): string
    {
        $clean = str_replace(['&mdash;', '&#8212;', '—', '&ndash;', '&#8211;', '–'], ', ', $text);
        $clean = (string) preg_replace('/\s--\s/', ', ', $clean);
        $clean = (string) preg_replace(self::EMOJI_PATTERN, '', $clean);
        $clean = (string) preg_replace('/,\s*,+/', ',', $clean);
        $clean = (string) preg_replace('/\s+,/', ',', $clean);

        return $clean;
    }

    public function extractProseText(string $html): string
    {
        $spaced = (string) preg_replace('/<(?:\/p|\/div|\/li|\/h[1-6]|\/tr|\/td|\/th|br\s*\/?)>/i', ' ', $html);
        $plain = html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $plain));
    }

    public function countWords(string $plainText): int
    {
        if ($plainText === '') {
            return 0;
        }
        $words = preg_split('/\s+/u', $plainText, -1, PREG_SPLIT_NO_EMPTY);

        return is_array($words) ? count($words) : 0;
    }

    protected function auditHtmlDom(string $html, bool $requireImages): array
    {
        $errors = [];
        $warnings = [];
        $h2Count = 0;
        $imageCount = 0;

        if (trim($html) === '') {
            return ['errors' => ['Article content_html is empty.'], 'warnings' => [], 'h2_count' => 0, 'image_count' => 0];
        }

        if (preg_match('/<h1\b/i', $html)) {
            $errors[] = 'Embedded <h1> tag detected in content_html (title is already rendered as the single page H1).';
        }

        if (preg_match('/<(?:script|iframe|object|embed|form)\b|\son[a-z]+\s*=/i', $html)) {
            $errors[] = 'Disallowed script, iframe, form, or inline event handler detected in content_html.';
        }

        libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="ab-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        $xpath = new \DOMXPath($dom);

        // Sequential heading hierarchy check (starting from H1 in page template -> first body heading must be H2)
        $headings = $xpath->query('//h1|//h2|//h3|//h4|//h5|//h6');
        $prevLevel = 1;
        if ($headings) {
            foreach ($headings as $h) {
                $lvl = (int) substr($h->nodeName, 1);
                if ($lvl === 2) {
                    $h2Count++;
                }
                if ($lvl > $prevLevel + 1) {
                    $errors[] = "Heading level skipped (<h{$prevLevel}> to <h{$lvl}>).";
                }
                $prevLevel = $lvl;
            }
        }

        if ($h2Count < 3) {
            $errors[] = "Too few <h2> sections ({$h2Count}); at least 3 <h2> sections required for clear structure and TOC.";
        }

        $imgs = $xpath->query('//img');
        if ($imgs) {
            $imageCount = $imgs->length;
            foreach ($imgs as $img) {
                $alt = trim($img->getAttribute('alt'));
                $w = trim($img->getAttribute('width'));
                $h = trim($img->getAttribute('height'));
                if ($alt === '') {
                    $errors[] = 'Inline <img> is missing descriptive alt text.';
                }
                if ($w === '' || $h === '') {
                    $errors[] = 'Inline <img> is missing explicit width/height attributes (causes CLS).';
                }
            }
        }

        if ($requireImages && $imageCount === 0) {
            $warnings[] = 'No inline <img> embedded inside body HTML (featured hero image still required).';
        }

        return [
            'errors' => $errors,
            'warnings' => $warnings,
            'h2_count' => $h2Count,
            'image_count' => $imageCount,
        ];
    }

    protected function auditKeywordCoverage(string $lowerAll, int $wordCount, array $trends, array $nicheKeywords): array
    {
        $missingNiche = [];
        $missingTrends = [];
        $stuffed = [];
        $stopWords = ['the', 'and', 'for', 'with', 'from', 'into', 'your', 'best', 'dubai', 'uae', 'tour', 'tours', 'guide', 'tips', 'in', 'of', 'to', 'on', 'at', 'a', 'an', 'vs'];

        $checkGroup = static function (array $items, array &$missingBucket) use ($lowerAll, $wordCount, $stopWords, &$stuffed) {
            foreach ($items as $item) {
                $kw = mb_strtolower(trim((string) ($item['keyword'] ?? '')), 'UTF-8');
                if ($kw === '') {
                    continue;
                }

                // Exact match or significant token presence (>= 50% of meaningful tokens present)
                $exactHits = substr_count($lowerAll, $kw);
                if ($exactHits > 0 && $wordCount > 0) {
                    $kwWords = max(1, count(preg_split('/\s+/u', $kw, -1, PREG_SPLIT_NO_EMPTY) ?: []));
                    $density = (($exactHits * $kwWords) / $wordCount) * 100;
                    if ($density > 3.0) {
                        $stuffed[] = "{$kw} (" . round($density, 1) . '%)';
                    }
                    continue;
                }

                $tokens = array_values(array_filter(
                    preg_split('/[^\p{L}\p{N}]+/u', $kw, -1, PREG_SPLIT_NO_EMPTY) ?: [],
                    static fn ($t) => mb_strlen($t) >= 3 && ! in_array($t, $stopWords, true)
                ));
                if (empty($tokens)) {
                    continue;
                }
                $matched = 0;
                foreach ($tokens as $tok) {
                    if (str_contains($lowerAll, $tok)) {
                        $matched++;
                    }
                }
                if (($matched / count($tokens)) < 0.5) {
                    $missingBucket[] = $kw;
                }
            }
        };

        $checkGroup($nicheKeywords, $missingNiche);
        $checkGroup($trends, $missingTrends);

        return [
            'missing_niche' => $missingNiche,
            'missing_trends' => $missingTrends,
            'stuffed' => $stuffed,
        ];
    }

    protected function findBrokenInternalLinks(string $html): array
    {
        if (! preg_match_all('/<a\b[^>]*href=["\'](\/[^"\'#?]*)/i', $html, $matches)) {
            return [];
        }

        $knownPaths = [
            '/', '/tours', '/about', '/contact', '/blog', '/gallery', '/wiki',
            '/reviews', '/faq', '/rate-card', '/build-your-own-safari',
            '/privacy-policy', '/terms-conditions', '/cancellation-refund-policy',
        ];

        foreach (Tour::where('status', 'active')->pluck('slug') as $s) {
            $knownPaths[] = '/' . ltrim((string) $s, '/');
        }
        foreach (BlogPost::where('status', 'published')->pluck('slug') as $s) {
            $knownPaths[] = '/blog/' . ltrim((string) $s, '/');
        }
        foreach (Page::where('status', 'published')->pluck('slug') as $s) {
            $knownPaths[] = '/' . ltrim((string) $s, '/');
        }
        if (class_exists(LocationLandingService::class)) {
            foreach (LocationLandingService::getLocations() as $loc) {
                if (! empty($loc['slug'])) {
                    $knownPaths[] = '/' . ltrim((string) $loc['slug'], '/');
                }
            }
        }

        $knownMap = array_flip(array_map(static fn ($p) => rtrim(strtolower($p), '/') ?: '/', $knownPaths));
        $broken = [];

        foreach (array_unique($matches[1]) as $rawPath) {
            $norm = rtrim(strtolower($rawPath), '/') ?: '/';
            if (str_starts_with($norm, '/images/') || str_starts_with($norm, '/storage/')) {
                continue;
            }
            if (! isset($knownMap[$norm])) {
                $broken[] = $rawPath;
            }
        }

        return $broken;
    }
}
