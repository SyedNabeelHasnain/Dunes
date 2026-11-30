<?php

namespace App\Services\AutoBlog;

use App\Models\AutoBlogRun;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Tour;
use App\Services\Ai\LlmGatewayService;
use Illuminate\Support\Str;

class BlogEditorialGeneratorService
{
    public function __construct(
        protected AutoBlogSettingsService $settings,
        protected LlmGatewayService $llm
    ) {}

    /**
     * Ideate a completely original topic bridging 3 UAE Trends + 3 Niche Keywords and write a complete background draft.
     */
    public function generateDraft(
        array $selectedTrends,
        array $selectedNicheKeywords,
        array $rejectedAttempts = [],
        ?AutoBlogRun $trackRun = null
    ): array {
        $wordMin = (int) $this->settings->get('auto_blog_word_min', '750');
        $wordMax = (int) $this->settings->get('auto_blog_word_max', '1150');
        $targetMid = (int) round(($wordMin + $wordMax) / 2);

        $grounding = $this->buildGroundingContext();
        $author = $this->pickAuthorPersona();
        $blacklistSample = array_slice($this->settings->getClicheBlacklist(), 0, 35);

        $systemPrompt = implode("\n", [
            'You are a senior, veteran Dubai travel journalist and licensed UAE tour specialist writing for Dunes Discovery Tourism (dunesdiscoverytourism.com, DET License #1430583).',
            'Your writing must read 100% like a real, experienced human guide in Dubai sharing practical, grounded insider advice.',
            '',
            'ABSOLUTE HARD RULES (VIOLATION CAUSES IMMEDIATE REJECTION):',
            "1. Word count of content_html (plain prose words excluding HTML tags) MUST strictly be between {$wordMin} and {$wordMax} words (aim for ~{$targetMid} words).",
            '2. NEVER use em-dashes (—), en-dashes (–), HTML entities &mdash;/&ndash;, or double hyphens (--). Use commas, parentheses, colons, or split into crisp shorter sentences instead.',
            '3. NEVER use ANY emojis, pictographs, or decorative Unicode symbols anywhere in title, subtitle, excerpt, content, meta, or FAQs.',
            '4. NEVER use AI clichés or robotic fillers such as: ' . implode(', ', $blacklistSample) . '.',
            '5. NEVER place an <h1> tag inside content_html (the page template renders title as the single H1). Use <h2> (at least 3) and <h3> strictly sequentially without skipping heading levels.',
            '6. Ground EVERY tour name, internal link URL, AED price range, and timing strictly in the Verified Dunes Discovery Catalog provided below. Never invent fake URLs or fake tour prices.',
            '7. Integrate ALL 6 keywords (the 3 Niche Keywords + the 3 UAE Trending Keywords) naturally into the topic and prose so the reader gets real, timely value without keyword stuffing (density <= 2.5%).',
            '8. Include practical formatting inside content_html: crisp paragraphs, bullet points (<ul><li>), at least ONE useful responsive comparison/schedule <table> when relevant, and optional structured chart_spec data (3-5 numeric comparison bars, e.g. Best Time of Day, Budget Breakdown, or Comfort Index) that our frontend renders as a clean CSS visual chart.',
            '9. Write 3 to 5 genuinely useful FAQs with concise, factual answers (zero em-dashes, zero emojis).',
            '10. Output ONLY a single valid JSON object matching the requested schema.',
        ]);

        $userPayload = [
            'today_dubai_date' => now((string) $this->settings->get('auto_blog_timezone', 'Asia/Dubai'))->format('F j, Y'),
            'required_niche_keywords_3' => array_column($selectedNicheKeywords, 'keyword'),
            'required_uae_trending_keywords_3' => array_map(static fn ($t) => [
                'keyword' => $t['keyword'],
                'approx_traffic' => $t['approx_traffic'] ?? null,
                'bridge_angle' => $t['bridge_angle'] ?? null,
                'news_context' => $t['news_context'] ?? [],
            ], $selectedTrends),
            'assigned_author' => $author,
            'verified_tours_catalog' => $grounding['tours'],
            'available_blog_categories' => $grounding['categories'],
            'existing_blog_titles_do_not_duplicate' => $grounding['existing_blogs'],
            'previous_rejected_attempts_avoid_these_mistakes' => $rejectedAttempts,
            'required_json_schema' => [
                'topic_angle' => '1-2 sentence explanation of how the 3 UAE trends and 3 niche keywords connect authentically for a Dubai traveler',
                'title' => 'SEO H1 title (50-65 chars, compelling, human, zero emojis, zero em-dashes)',
                'subtitle' => '1 sentence practical deck under title (90-140 chars)',
                'slug' => 'lowercase-hyphen-url-slug',
                'category_slug' => 'must match one slug from available_blog_categories',
                'focus_keyword' => 'unique primary focus keyword not used by existing blogs',
                'secondary_keywords' => ['kw1', 'kw2', 'kw3', 'kw4'],
                'meta_title' => 'SEO title tag (50-60 chars)',
                'meta_desc' => 'SEO meta description (135-155 chars)',
                'meta_keywords' => 'comma-separated 6-8 SEO keywords',
                'excerpt' => '2 sentence editorial summary (130-190 chars)',
                'ai_summary' => 'Direct, factual 2-sentence quick summary for readers and AI answer engines',
                'tags' => ['3 to 5 concise blog tags'],
                'content_html' => "Complete HTML article body ({$wordMin}-{$wordMax} words) using <p>, <h2>, <h3>, <ul>, <li>, <table>, <blockquote>. No <h1>, no <img> tags yet (media stage inserts verified DAM figures), internal links must use exact '/slug' paths from verified_tours_catalog or existing_blog_titles_do_not_duplicate.",
                'chart_spec' => [
                    'title' => 'Optional data chart title (e.g., Dubai Excursion Time & Value Comparison)',
                    'subtitle' => 'Short explanatory note',
                    'unit' => '% or AED or hrs',
                    'bars' => [
                        ['label' => 'Item label', 'value' => 85, 'display' => '85% / AED 180', 'note' => 'Short insight'],
                    ],
                ],
                'faqs' => [
                    ['question' => 'Specific traveler question?', 'answer' => 'Direct 2-3 sentence factual answer.'],
                ],
                'image_search_queries' => [
                    '2 to 3 concrete photographic search phrases for stock photo discovery (e.g. Dubai red sand dunes sunset 4x4, Dubai Marina evening skyline)',
                ],
            ],
        ];

        $res = $this->llm->generateJson(
            $systemPrompt,
            "Plan and draft a completely unique, natural, human-quality blog post using this briefing JSON:\n" . json_encode($userPayload, JSON_UNESCAPED_UNICODE),
            'writer',
            0.72,
            5500,
            $trackRun
        );

        return $this->normalizeDraftPayload($res['data'], $author, $grounding['categories']);
    }

    /**
     * Targeted editorial revision pass when a strong topic needs specific deterministic or tone fixes.
     */
    public function reviseDraft(
        array $draft,
        array $issuesToFix,
        array $selectedTrends,
        array $selectedNicheKeywords,
        ?AutoBlogRun $trackRun = null
    ): array {
        $wordMin = (int) $this->settings->get('auto_blog_word_min', '750');
        $wordMax = (int) $this->settings->get('auto_blog_word_max', '1150');

        $systemPrompt = implode("\n", [
            'You are a strict human managing editor polishing a Dubai travel article for Dunes Discovery Tourism.',
            "Fix EVERY single listed issue while keeping the article natural, authentic, grounded, and strictly between {$wordMin} and {$wordMax} words.",
            'ABSOLUTE RULES: Zero em-dashes (—), zero en-dashes (–), zero double hyphens (--), zero emojis, zero AI clichés, zero <h1> inside content_html, strictly sequential <h2>/<h3>.',
            'Return the complete revised JSON object with the exact same keys as the input draft.',
        ]);

        $userPrompt = json_encode([
            'issues_that_must_be_fixed' => $issuesToFix,
            'required_niche_keywords' => array_column($selectedNicheKeywords, 'keyword'),
            'required_trending_keywords' => array_column($selectedTrends, 'keyword'),
            'current_draft' => $draft,
        ], JSON_UNESCAPED_UNICODE);

        $res = $this->llm->generateJson($systemPrompt, $userPrompt, 'writer', 0.45, 5500, $trackRun);

        $grounding = $this->buildGroundingContext();

        return $this->normalizeDraftPayload(
            array_merge($draft, $res['data']),
            [
                'name' => $draft['author_name'] ?? 'Dunes Discovery Editorial Team',
                'title' => $draft['author_title'] ?? 'Dubai Travel Specialist',
                'bio' => $draft['author_bio'] ?? '',
            ],
            $grounding['categories']
        );
    }

    public function buildGroundingContext(): array
    {
        $tours = Tour::where('status', 'active')
            ->with('tiers')
            ->orderBy('priority')
            ->get()
            ->map(static function (Tour $t) {
                $minPrice = $t->tiers->min('price') ?: $t->price;
                $maxPrice = $t->tiers->max('price') ?: $t->price;

                return [
                    'name' => (string) $t->getTranslation('name', 'en', true),
                    'url' => '/' . ltrim((string) $t->slug, '/'),
                    'price_range_aed' => $minPrice ? ($minPrice === $maxPrice ? "AED {$minPrice}" : "AED {$minPrice} to {$maxPrice}") : 'On request',
                    'duration' => (string) ($t->duration ?? ''),
                ];
            })
            ->values()
            ->all();

        $categories = BlogCategory::where('status', 'active')
            ->orderBy('priority')
            ->get()
            ->map(static fn (BlogCategory $c) => [
                'id' => $c->id,
                'slug' => $c->slug,
                'name' => (string) $c->getTranslation('name', 'en', true),
            ])
            ->values()
            ->all();

        $existingBlogs = BlogPost::orderByDesc('id')
            ->limit(120)
            ->get(['id', 'slug', 'title', 'focus_keyword'])
            ->map(static fn (BlogPost $p) => [
                'id' => $p->id,
                'url' => '/blog/' . $p->slug,
                'title' => (string) $p->getTranslation('title', 'en', true),
                'focus_keyword' => (string) ($p->focus_keyword ?? ''),
            ])
            ->values()
            ->all();

        return [
            'tours' => $tours,
            'categories' => $categories,
            'existing_blogs' => $existingBlogs,
        ];
    }

    protected function pickAuthorPersona(): array
    {
        $personas = $this->settings->getAuthorPersonas();
        $chosen = $personas[array_rand($personas)];

        return [
            'name' => (string) ($chosen['name'] ?? 'Tariq Al Mansoori'),
            'title' => (string) ($chosen['title'] ?? 'Dubai Travel Specialist'),
            'bio' => (string) ($chosen['bio'] ?? 'Licensed Dubai safari marshal and UAE cultural guide.'),
        ];
    }

    protected function normalizeDraftPayload(array $raw, array $author, array $categories): array
    {
        $title = trim((string) ($raw['title'] ?? ''));
        $slug = Str::slug((string) ($raw['slug'] ?? $title)) ?: 'dubai-travel-guide-' . Str::lower(Str::random(6));

        $validCatSlugs = array_column($categories, 'slug');
        $catSlug = trim((string) ($raw['category_slug'] ?? ''));
        if (! in_array($catSlug, $validCatSlugs, true)) {
            $catSlug = $validCatSlugs[0] ?? 'desert-safari';
        }

        $categoryId = null;
        foreach ($categories as $c) {
            if ($c['slug'] === $catSlug) {
                $categoryId = $c['id'];
                break;
            }
        }

        $faqs = [];
        foreach ((array) ($raw['faqs'] ?? []) as $faq) {
            if (! is_array($faq)) {
                continue;
            }
            $q = trim((string) ($faq['question'] ?? ''));
            $a = trim((string) ($faq['answer'] ?? ''));
            if ($q !== '' && $a !== '') {
                $faqs[] = ['question' => $q, 'answer' => $a];
            }
        }

        $tags = array_values(array_unique(array_filter(array_map(
            static fn ($t) => trim((string) $t),
            is_array($raw['tags'] ?? null) ? $raw['tags'] : explode(',', (string) ($raw['tags'] ?? ''))
        ))));

        $secondary = array_values(array_unique(array_filter(array_map(
            static fn ($k) => trim((string) $k),
            is_array($raw['secondary_keywords'] ?? null) ? $raw['secondary_keywords'] : explode(',', (string) ($raw['secondary_keywords'] ?? ''))
        ))));

        $imageQueries = array_values(array_filter(array_map(
            static fn ($q) => trim((string) $q),
            (array) ($raw['image_search_queries'] ?? [])
        )));
        if (empty($imageQueries)) {
            $imageQueries = ['Dubai red sand dunes desert safari sunset', 'Dubai skyline Marina evening'];
        }

        $contentHtml = trim((string) ($raw['content_html'] ?? $raw['content'] ?? ''));

        return [
            'topic_angle' => trim((string) ($raw['topic_angle'] ?? '')),
            'title' => $title,
            'subtitle' => trim((string) ($raw['subtitle'] ?? '')),
            'slug' => $slug,
            'category_slug' => $catSlug,
            'category_id' => $categoryId,
            'focus_keyword' => trim((string) ($raw['focus_keyword'] ?? '')),
            'secondary_keywords' => $secondary,
            'meta_title' => trim((string) ($raw['meta_title'] ?? $title)),
            'meta_desc' => trim((string) ($raw['meta_desc'] ?? ($raw['excerpt'] ?? ''))),
            'meta_keywords' => trim((string) ($raw['meta_keywords'] ?? implode(', ', $secondary))),
            'excerpt' => trim((string) ($raw['excerpt'] ?? '')),
            'ai_summary' => trim((string) ($raw['ai_summary'] ?? ($raw['excerpt'] ?? ''))),
            'tags' => array_slice($tags, 0, 6),
            'content_html' => $contentHtml,
            'chart_spec' => is_array($raw['chart_spec'] ?? null) ? $raw['chart_spec'] : null,
            'faqs' => array_slice($faqs, 0, 6),
            'image_search_queries' => array_slice($imageQueries, 0, 4),
            'author_name' => $author['name'],
            'author_title' => $author['title'],
            'author_bio' => $author['bio'],
        ];
    }
}
