<?php

namespace App\Services\Seo;

use App\Models\AutoBlogKeyword;
use App\Models\BlogPost;
use App\Models\Page;
use App\Models\Tour;
use App\Models\WikiArticle;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Provides keyword mapping matrix, focus + secondary keyword cannibalization detection,
 * HTML-safe multi-entity internal linking suggestions, content gap analysis,
 * and on-page readability (Flesch-Kincaid) + pixel-width analysis.
 */
class KeywordIntelligenceService
{
    /**
     * Build complete sitewide keyword inventory, cannibalization groups, content gaps,
     * and HTML-safe internal link opportunities across Tours, Blogs, Wiki & Pages.
     */
    public function buildReport(): array
    {
        $entries = [];

        $tours = Tour::where('status', 'active')->with('seoMeta')->get();
        foreach ($tours as $tour) {
            $focus = trim((string) ($tour->seoMeta?->focus_keyword ?: ''));
            $entries[] = [
                'entity_type' => Tour::class,
                'type_label' => 'Tour',
                'id' => $tour->id,
                'title' => (string) $tour->getTranslation('name', 'en', true),
                'url' => url('/'.$tour->slug),
                'path' => '/'.$tour->slug,
                'focus_keyword' => $focus,
                'secondary_keywords' => $tour->seoMeta?->secondary_keywords ?? [],
                'search_intent' => $tour->seoMeta?->search_intent ?? 'transactional',
                'editorial_status' => $tour->seoMeta?->editorial_status ?? 'published',
                'word_count' => str_word_count(strip_tags((string) $tour->getTranslation('full_desc', 'en', true))),
                'edit_route' => route('admin.tours.edit', $tour->id),
            ];
        }

        $blogs = BlogPost::publiclyPublished()->with('seoMeta')->get();
        foreach ($blogs as $post) {
            $focus = trim((string) ($post->seoMeta?->focus_keyword ?: $post->focus_keyword ?: ''));
            $entries[] = [
                'entity_type' => BlogPost::class,
                'type_label' => 'Blog Post',
                'id' => $post->id,
                'title' => (string) $post->getTranslation('title', 'en', true),
                'url' => url('/blog/'.$post->slug),
                'path' => '/blog/'.$post->slug,
                'focus_keyword' => $focus,
                'secondary_keywords' => $post->seoMeta?->secondary_keywords ?? [],
                'search_intent' => $post->seoMeta?->search_intent ?? 'informational',
                'editorial_status' => $post->seoMeta?->editorial_status ?? 'published',
                'word_count' => str_word_count(strip_tags((string) $post->getTranslation('content', 'en', true))),
                'edit_route' => route('admin.blogs.edit', $post->id),
            ];
        }

        $wikiArticles = WikiArticle::where('status', 'published')->with(['pillar', 'seoMeta'])->get();
        foreach ($wikiArticles as $article) {
            $focus = trim((string) ($article->seoMeta?->focus_keyword ?: ''));
            $pillarSlug = $article->pillar?->slug ?? 'guide';
            $entries[] = [
                'entity_type' => WikiArticle::class,
                'type_label' => 'Wiki Article',
                'id' => $article->id,
                'title' => (string) $article->getTranslation('title', 'en', true),
                'url' => url('/wiki/'.$pillarSlug.'/'.$article->slug),
                'path' => '/wiki/'.$pillarSlug.'/'.$article->slug,
                'focus_keyword' => $focus,
                'secondary_keywords' => $article->seoMeta?->secondary_keywords ?? [],
                'search_intent' => $article->seoMeta?->search_intent ?? 'informational',
                'editorial_status' => $article->seoMeta?->editorial_status ?? 'published',
                'word_count' => str_word_count(strip_tags((string) $article->getTranslation('content', 'en', true))),
                'edit_route' => route('admin.wiki.articles.edit', $article->id),
            ];
        }

        $pages = Page::where('status', 'published')->with(['seoMeta', 'sections'])->get();
        foreach ($pages as $page) {
            $focus = trim((string) ($page->seoMeta?->focus_keyword ?: ''));
            $sectionWords = 0;
            foreach ($page->sections ?? [] as $section) {
                $chunk = implode(' ', array_filter([
                    is_string($section->title ?? null) ? $section->title : '',
                    is_string($section->subtitle ?? null) ? $section->subtitle : '',
                    is_string($section->content ?? null) ? $section->content : '',
                    is_array($section->content_json ?? null) ? json_encode($section->content_json) : '',
                ]));
                $sectionWords += str_word_count(strip_tags($chunk));
            }
            $baseWords = str_word_count(strip_tags(implode(' ', array_filter([
                (string) ($page->getTranslation('title', 'en', true) ?: ''),
                (string) ($page->getTranslation('subtitle', 'en', true) ?: ''),
            ]))));

            $entries[] = [
                'entity_type' => Page::class,
                'type_label' => 'Page',
                'id' => $page->id,
                'title' => (string) ($page->getTranslation('title', 'en', true) ?: $page->name),
                'url' => url('/'.ltrim($page->slug, '/')),
                'path' => '/'.ltrim($page->slug, '/'),
                'focus_keyword' => $focus,
                'secondary_keywords' => $page->seoMeta?->secondary_keywords ?? [],
                'search_intent' => $page->seoMeta?->search_intent ?? 'navigational',
                'editorial_status' => $page->seoMeta?->editorial_status ?? 'published',
                'word_count' => $sectionWords + $baseWords,
                'edit_route' => route('admin.pages.edit', $page->id),
            ];
        }

        // Detect cannibalization across focus keywords AND secondary keyword collisions
        $byKeyword = [];
        $allMappedKeywords = [];
        foreach ($entries as $entry) {
            $kw = strtolower(trim($entry['focus_keyword']));
            if ($kw !== '') {
                $byKeyword[$kw]['primary'][] = $entry;
                $allMappedKeywords[$kw] = true;
            }
            foreach ((array) ($entry['secondary_keywords'] ?? []) as $secKw) {
                $secNorm = strtolower(trim((string) $secKw));
                if ($secNorm !== '' && $secNorm !== $kw) {
                    $byKeyword[$secNorm]['secondary'][] = $entry;
                    $allMappedKeywords[$secNorm] = true;
                }
            }
        }

        $cannibalization = [];
        foreach ($byKeyword as $kw => $buckets) {
            $primary = $buckets['primary'] ?? [];
            $secondary = $buckets['secondary'] ?? [];
            $combined = array_merge($primary, $secondary);
            // Flag when >=2 primary URLs compete OR a primary URL collides with secondary targets
            if (count($primary) > 1 || (count($primary) === 1 && count($secondary) >= 1)) {
                $isPrimaryClash = count($primary) > 1;
                $cannibalization[] = [
                    'keyword' => $kw,
                    'collision_type' => $isPrimaryClash ? 'primary_focus' : 'primary_vs_secondary',
                    'count' => count($combined),
                    'items' => $combined,
                    'severity' => count($primary) >= 3 ? 'high' : ($isPrimaryClash ? 'medium' : 'low'),
                    'recommendation' => $isPrimaryClash
                        ? "Differentiate search intent or consolidate pages competing for primary keyword '{$kw}' via canonical/301 or unique long-tail focus terms."
                        : "URL(s) list '{$kw}' as a secondary keyword while another URL targets it as primary focus; add an internal link pointing to the primary URL.",
                ];
            }
        }

        $unmappedCount = collect($entries)->filter(fn ($e) => $e['focus_keyword'] === '')->count();
        $linkSuggestions = $this->suggestInternalLinks($tours, $blogs, $wikiArticles);
        $contentGaps = $this->detectContentGaps($allMappedKeywords);

        return [
            'entries' => $entries,
            'cannibalization' => $cannibalization,
            'unmapped_count' => $unmappedCount,
            'mapped_count' => count($entries) - $unmappedCount,
            'link_suggestions' => $linkSuggestions,
            'content_gaps' => $contentGaps,
        ];
    }

    /**
     * Strip already-linked anchors and heading tags before scanning for unlinked mentions.
     */
    protected function extractLinkablePlainText(string $html): string
    {
        $stripped = preg_replace('#<(a|h[1-6]|script|style)\b[^>]*>.*?</\1>#is', ' ', $html) ?? $html;

        return strtolower(trim(preg_replace('/\s+/', ' ', strip_tags($stripped)) ?? ''));
    }

    /**
     * Suggest missing HTML-safe internal links across Blog->Tour, Wiki->Tour, Blog<->Blog, and Blog<->Wiki.
     */
    public function suggestInternalLinks($tours, $blogs, $wikiArticles = null): array
    {
        $suggestions = [];
        $wikiArticles = $wikiArticles ?? collect();

        // Build candidate targets: Tours, Blogs, Wiki Articles
        $targets = [];
        foreach ($tours as $tour) {
            $slug = trim((string) $tour->slug);
            $name = (string) $tour->getTranslation('name', 'en', true);
            $anchor = trim((string) ($tour->seoMeta?->focus_keyword ?: $name));
            if ($slug !== '' && $anchor !== '') {
                $targets[] = [
                    'type' => 'Tour',
                    'slug' => $slug,
                    'title' => $name,
                    'anchor' => $anchor,
                    'url' => '/'.$slug,
                ];
            }
        }
        foreach ($wikiArticles as $wiki) {
            $slug = trim((string) $wiki->slug);
            $title = (string) $wiki->getTranslation('title', 'en', true);
            $anchor = trim((string) ($wiki->seoMeta?->focus_keyword ?: ''));
            $pillarSlug = $wiki->pillar?->slug ?? 'guide';
            if ($slug !== '' && mb_strlen($anchor) >= 6) {
                $targets[] = [
                    'type' => 'Wiki Article',
                    'slug' => $slug,
                    'title' => $title,
                    'anchor' => $anchor,
                    'url' => '/wiki/'.$pillarSlug.'/'.$slug,
                ];
            }
        }
        foreach ($blogs as $bTarget) {
            $slug = trim((string) $bTarget->slug);
            $title = (string) $bTarget->getTranslation('title', 'en', true);
            $anchor = trim((string) ($bTarget->seoMeta?->focus_keyword ?: $bTarget->focus_keyword ?: ''));
            if ($slug !== '' && mb_strlen($anchor) >= 6) {
                $targets[] = [
                    'type' => 'Blog Post',
                    'slug' => $slug,
                    'title' => $title,
                    'anchor' => $anchor,
                    'url' => '/blog/'.$slug,
                ];
            }
        }

        // Scan Blogs -> Tours / Wiki / Other Blogs
        foreach ($blogs as $post) {
            $rawHtml = (string) $post->getTranslation('content', 'en', true);
            if (trim($rawHtml) === '') {
                continue;
            }
            $lowerHtml = strtolower($rawHtml);
            $linkableText = $this->extractLinkablePlainText($rawHtml);
            $blogTitle = (string) $post->getTranslation('title', 'en', true);

            foreach ($targets as $target) {
                if ($target['type'] === 'Blog Post' && $target['slug'] === $post->slug) {
                    continue;
                }
                if (str_contains($lowerHtml, $target['url'])) {
                    continue;
                }
                if (str_contains($linkableText, strtolower($target['anchor']))) {
                    $suggestions[] = [
                        'source_type' => 'Blog Post',
                        'source_title' => $blogTitle,
                        'source_url' => '/blog/'.$post->slug,
                        'edit_url' => route('admin.blogs.edit', $post->id),
                        'anchor_text' => $target['anchor'],
                        'target_type' => $target['type'],
                        'target_title' => $target['title'],
                        'target_url' => $target['url'],
                    ];
                }
                if (count($suggestions) >= 60) {
                    return $suggestions;
                }
            }
        }

        // Scan Wiki Articles -> Tours / Blogs
        foreach ($wikiArticles as $article) {
            $rawHtml = (string) $article->getTranslation('content', 'en', true);
            if (trim($rawHtml) === '') {
                continue;
            }
            $lowerHtml = strtolower($rawHtml);
            $linkableText = $this->extractLinkablePlainText($rawHtml);
            $articleTitle = (string) $article->getTranslation('title', 'en', true);
            $pillarSlug = $article->pillar?->slug ?? 'guide';

            foreach ($targets as $target) {
                if ($target['type'] === 'Wiki Article' && $target['slug'] === $article->slug) {
                    continue;
                }
                if (str_contains($lowerHtml, $target['url'])) {
                    continue;
                }
                if (str_contains($linkableText, strtolower($target['anchor']))) {
                    $suggestions[] = [
                        'source_type' => 'Wiki Article',
                        'source_title' => $articleTitle,
                        'source_url' => '/wiki/'.$pillarSlug.'/'.$article->slug,
                        'edit_url' => route('admin.wiki.articles.edit', $article->id),
                        'anchor_text' => $target['anchor'],
                        'target_type' => $target['type'],
                        'target_title' => $target['title'],
                        'target_url' => $target['url'],
                    ];
                }
                if (count($suggestions) >= 60) {
                    return $suggestions;
                }
            }
        }

        return array_slice($suggestions, 0, 60);
    }

    /**
     * Identify target niche keywords from AutoBlogKeyword pool that lack any mapped published content.
     */
    protected function detectContentGaps(array $mappedKeywords): array
    {
        $gaps = [];
        try {
            if (! Schema::hasTable('auto_blog_keywords')) {
                return [];
            }

            $keywords = AutoBlogKeyword::where('is_active', true)
                ->orderByDesc('priority')
                ->limit(100)
                ->get();

            foreach ($keywords as $kwRow) {
                $norm = strtolower(trim((string) $kwRow->keyword));
                if ($norm === '' || isset($mappedKeywords[$norm])) {
                    continue;
                }

                $gaps[] = [
                    'keyword' => $kwRow->keyword,
                    'cluster' => $kwRow->cluster ?? 'general',
                    'priority' => (int) ($kwRow->priority ?? 5),
                    'times_used' => (int) ($kwRow->times_used ?? 0),
                    'recommendation' => "No published Tour, Blog, or Wiki page currently targets '{$kwRow->keyword}' as a mapped keyword.",
                ];

                if (count($gaps) >= 25) {
                    break;
                }
            }
        } catch (\Throwable) {
            return [];
        }

        return $gaps;
    }

    /**
     * Compute Flesch Reading Ease score (0-100) for English prose.
     */
    protected function computeFleschReadingEase(string $plainText): array
    {
        $words = preg_split('/\s+/', trim($plainText), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $wordCount = count($words);
        if ($wordCount < 20) {
            return ['score' => null, 'label' => 'Too short for Flesch score'];
        }

        $sentences = preg_split('/[.!?]+(?:\s|$)/', $plainText, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $sentenceCount = max(1, count($sentences));

        $syllables = 0;
        foreach ($words as $w) {
            $clean = strtolower(preg_replace('/[^a-z]/i', '', $w) ?? '');
            if ($clean === '') {
                continue;
            }
            if (strlen($clean) <= 3) {
                $syllables += 1;

                continue;
            }
            $clean = preg_replace('/(?:[^laeiouy]es|ed|[^laeiouy]e)$/', '', $clean) ?? $clean;
            $clean = preg_replace('/^y/', '', $clean) ?? $clean;
            $matches = [];
            preg_match_all('/[aeiouy]{1,2}/', $clean, $matches);
            $syllables += max(1, count($matches[0] ?? []));
        }

        $asl = $wordCount / $sentenceCount;
        $asw = $syllables / max(1, $wordCount);
        $flesch = (int) round(max(0, min(100, 206.835 - (1.015 * $asl) - (84.6 * $asw))));

        $label = match (true) {
            $flesch >= 70 => 'Easy to read (Flesch '.$flesch.')',
            $flesch >= 50 => 'Standard readability (Flesch '.$flesch.')',
            $flesch >= 30 => 'Fairly difficult (Flesch '.$flesch.')',
            default => 'Complex academic prose (Flesch '.$flesch.')',
        };

        return ['score' => $flesch, 'label' => $label];
    }

    /**
     * Analyze on-page SEO & readability metrics for editor live scorecard.
     */
    public function analyzeOnPage(string $title, string $description, string $bodyHtml, ?string $focusKeyword = null): array
    {
        $plainBody = trim(preg_replace('/\s+/', ' ', strip_tags($bodyHtml)) ?? '');
        $wordCount = $plainBody === '' ? 0 : str_word_count($plainBody);
        $titleLen = mb_strlen(trim($title));
        $descLen = mb_strlen(trim($description));
        $estPixelWidth = (int) round($titleLen * 9.2);
        $readability = $this->computeFleschReadingEase($plainBody);

        $checks = [];
        $score = 100;

        if ($titleLen < 30 || $titleLen > 65) {
            $score -= 12;
            $checks[] = ['status' => 'warn', 'label' => "Title is {$titleLen} chars (~{$estPixelWidth}px); ideal is 30–60 chars (<= 580px)."];
        } else {
            $checks[] = ['status' => 'pass', 'label' => "Title length optimal ({$titleLen} chars, ~{$estPixelWidth}px)."];
        }

        if ($descLen < 70 || $descLen > 165) {
            $score -= 12;
            $checks[] = ['status' => 'warn', 'label' => "Meta description is {$descLen} chars; ideal is 110–160 chars."];
        } else {
            $checks[] = ['status' => 'pass', 'label' => "Meta description length optimal ({$descLen} chars)."];
        }

        if ($wordCount < 300) {
            $score -= 15;
            $checks[] = ['status' => 'warn', 'label' => "Body copy has {$wordCount} words; >= 300 words recommended for rich topic authority."];
        } else {
            $checks[] = ['status' => 'pass', 'label' => "Strong topical depth ({$wordCount} words)."];
        }

        if ($readability['score'] !== null) {
            if ($readability['score'] < 45) {
                $score -= 6;
                $checks[] = ['status' => 'warn', 'label' => $readability['label'].' — break long sentences for better comprehension.'];
            } else {
                $checks[] = ['status' => 'pass', 'label' => $readability['label'].'.'];
            }
        }

        if ($focusKeyword !== null && trim($focusKeyword) !== '') {
            $kw = strtolower(trim($focusKeyword));
            if (str_contains(strtolower($title), $kw)) {
                $checks[] = ['status' => 'pass', 'label' => "Focus keyword '{$focusKeyword}' appears in SEO title."];
            } else {
                $score -= 10;
                $checks[] = ['status' => 'warn', 'label' => "Include focus keyword '{$focusKeyword}' in title."];
            }

            if (str_contains(strtolower($plainBody), $kw)) {
                $checks[] = ['status' => 'pass', 'label' => "Focus keyword '{$focusKeyword}' used in body copy."];
            } else {
                $score -= 10;
                $checks[] = ['status' => 'warn', 'label' => "Focus keyword '{$focusKeyword}' missing from body text."];
            }
        } else {
            $score -= 8;
            $checks[] = ['status' => 'info', 'label' => 'Assign a unique Focus Keyword to prevent cannibalization.'];
        }

        // Editor-level WCAG & Semantic Accessibility Checks on body HTML
        $a11yChecks = [];
        if ($bodyHtml !== '') {
            preg_match_all('/<img\b[^>]*>/i', $bodyHtml, $imgMatches);
            $missingAlt = 0;
            foreach ($imgMatches[0] ?? [] as $imgTag) {
                if (! preg_match('/\balt\s*=\s*["\'][^"\']+["\']/i', $imgTag)) {
                    $missingAlt++;
                }
            }
            if ($missingAlt > 0) {
                $score -= 6;
                $a11yChecks[] = ['status' => 'warn', 'label' => "{$missingAlt} embedded image(s) missing descriptive alt text."];
            } else {
                $a11yChecks[] = ['status' => 'pass', 'label' => 'All embedded body images include alt attributes (or none embedded).'];
            }

            if (preg_match_all('/<h([1-6])\b/i', $bodyHtml, $hMatches)) {
                $levels = array_map('intval', $hMatches[1]);
                $skipped = false;
                $prev = 1;
                foreach ($levels as $lvl) {
                    if ($lvl === 1) {
                        $a11yChecks[] = ['status' => 'warn', 'label' => 'Avoid <h1> inside body HTML (page already renders one primary <h1>); use <h2>–<h4>.'];
                        $score -= 4;
                        $skipped = true;
                        break;
                    }
                    if (($lvl - $prev) > 1) {
                        $a11yChecks[] = ['status' => 'warn', 'label' => "Skipped heading level in body (<h{$prev}> to <h{$lvl}>)."];
                        $score -= 4;
                        $skipped = true;
                        break;
                    }
                    $prev = $lvl;
                }
                if (! $skipped) {
                    $a11yChecks[] = ['status' => 'pass', 'label' => 'Body heading hierarchy is sequential (H2 -> H3 -> H4).'];
                }
            }

            preg_match_all('/<a\b[^>]*>(.*?)<\/a>/is', $bodyHtml, $anchorMatches);
            $genericAnchors = 0;
            foreach ($anchorMatches[1] ?? [] as $aText) {
                $cleanA = strtolower(trim(strip_tags($aText)));
                if (in_array($cleanA, ['click here', 'read more', 'learn more', 'here', 'link', 'more'], true)) {
                    $genericAnchors++;
                }
            }
            if ($genericAnchors > 0) {
                $score -= 4;
                $a11yChecks[] = ['status' => 'warn', 'label' => "{$genericAnchors} generic link anchor(s) ('click here' / 'read more'). Use descriptive anchor text."];
            } else {
                $a11yChecks[] = ['status' => 'pass', 'label' => 'No non-descriptive generic anchor text detected.'];
            }
        }

        return [
            'score' => max(0, $score),
            'word_count' => $wordCount,
            'read_minutes' => max(1, (int) ceil($wordCount / 220)),
            'flesch_score' => $readability['score'],
            'readability_label' => $readability['label'],
            'title_chars' => $titleLen,
            'title_pixels' => $estPixelWidth,
            'description_chars' => $descLen,
            'checks' => $checks,
            'accessibility_checks' => $a11yChecks,
        ];
    }

    /**
     * Suggest HTML-safe contextual internal links for a single item's body copy directly inside the editor panel.
     */
    public function suggestLinksForItem(string $bodyHtml, ?string $excludeSlug = null): array
    {
        $lowerHtml = strtolower($bodyHtml);
        $linkable = $this->extractLinkablePlainText($bodyHtml);
        if (trim($linkable) === '') {
            return [];
        }

        $suggestions = [];
        try {
            $tours = Tour::where('status', 'active')->with('seoMeta')->orderBy('priority')->limit(30)->get();
            foreach ($tours as $tour) {
                if ($excludeSlug && $tour->slug === $excludeSlug) {
                    continue;
                }
                if (str_contains($lowerHtml, '/'.$tour->slug)) {
                    continue;
                }
                $name = (string) $tour->getTranslation('name', 'en', true);
                $kw = trim((string) ($tour->seoMeta?->focus_keyword ?: $name));
                if ($kw !== '' && (str_contains($linkable, strtolower($kw)) || str_contains($linkable, strtolower($name)))) {
                    $suggestions[] = [
                        'anchor' => $kw,
                        'target_title' => $name,
                        'target_url' => '/'.$tour->slug,
                    ];
                }
                if (count($suggestions) >= 6) {
                    break;
                }
            }
        } catch (\Throwable $e) {
            Log::debug('KeywordIntelligenceService internal link suggestion scan failed', ['error' => $e->getMessage()]);
        }

        return $suggestions;
    }
}
