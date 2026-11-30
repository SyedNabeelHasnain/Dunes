<?php

namespace App\Services\AutoBlog;

use App\Models\AutoBlogRun;
use App\Models\BlogPost;
use App\Models\Tour;
use App\Models\WikiArticle;
use App\Services\Ai\LlmGatewayService;

class BlogUniquenessService
{
    public function __construct(
        protected AutoBlogSettingsService $settings,
        protected LlmGatewayService $llm,
        protected BlogQualityGateService $qualityGate
    ) {}

    /**
     * 4-Layer Uniqueness & Anti-Cannibalization Check against ALL existing blogs, tours, and wiki pages.
     */
    public function verifyUniqueness(array $draft, ?AutoBlogRun $trackRun = null): array
    {
        $maxTitleSim = (float) $this->settings->get('auto_blog_max_title_similarity', '0.55');
        $maxBodySim = (float) $this->settings->get('auto_blog_max_body_similarity', '0.35');

        $candTitle = trim((string) ($draft['title'] ?? ''));
        $candSlug = trim((string) ($draft['slug'] ?? ''));
        $candFocus = mb_strtolower(trim((string) ($draft['focus_keyword'] ?? '')), 'UTF-8');
        $candBodyText = $this->qualityGate->extractProseText((string) ($draft['content_html'] ?? ''));
        $candOpeningFp = hash('sha256', mb_strtolower(mb_substr($candBodyText, 0, 400, 'UTF-8'), 'UTF-8'));

        $candTitleTrigrams = $this->trigrams($candTitle);
        $candBodyTokens = $this->tokenFrequencies($candBodyText);

        $collisions = [];
        $highestTitleMatch = ['score' => 0.0, 'post_id' => null, 'title' => null];
        $highestBodyMatch = ['score' => 0.0, 'post_id' => null, 'title' => null];
        $catalogManifest = [];

        // Layer 1, 2, 3: Deterministic checks across ALL BlogPosts (published, draft, scheduled)
        $existingPosts = BlogPost::with('seoMeta')->get();

        // Precompute corpus Document Frequencies (DF) so shared niche words (desert, safari, dubai, hotel, pickup)
        // are properly down-weighted via true TF-IDF while distinctive topic terms carry full weight
        $docTokenMaps = [];
        $df = [];
        foreach ($candBodyTokens as $tok => $cnt) {
            $df[$tok] = ($df[$tok] ?? 0) + 1;
        }
        foreach ($existingPosts as $post) {
            $exBody = $this->qualityGate->extractProseText((string) $post->getTranslation('content', 'en', true));
            $tokens = $this->tokenFrequencies($exBody);
            $docTokenMaps[$post->id] = ['body' => $exBody, 'tokens' => $tokens];
            foreach ($tokens as $tok => $cnt) {
                $df[$tok] = ($df[$tok] ?? 0) + 1;
            }
        }
        $totalDocs = count($existingPosts) + 1;
        $idf = [];
        foreach ($df as $tok => $docFreq) {
            $idf[$tok] = log(($totalDocs + 1.0) / ($docFreq + 1.0)) + 1.0;
        }
        $candTfIdf = $this->toTfIdfVector($candBodyTokens, $idf);

        foreach ($existingPosts as $post) {
            $exTitle = (string) $post->getTranslation('title', 'en', true);
            $exBody = $docTokenMaps[$post->id]['body'];
            $exFocus = mb_strtolower(trim((string) ($post->seoMeta?->focus_keyword ?: $post->focus_keyword ?: '')), 'UTF-8');

            $catalogManifest[] = [
                'id' => $post->id,
                'slug' => $post->slug,
                'title' => $exTitle,
                'focus_keyword' => $exFocus,
            ];

            if ($candSlug !== '' && strtolower($post->slug) === strtolower($candSlug)) {
                $collisions[] = "Exact slug collision with existing blog #{$post->id} ('{$exTitle}').";
            }

            if ($candFocus !== '' && $exFocus !== '' && $candFocus === $exFocus) {
                $collisions[] = "Exact focus_keyword cannibalization ('{$candFocus}') with existing blog #{$post->id} ('{$exTitle}').";
            }

            if (mb_strlen($exBody, 'UTF-8') >= 200) {
                $exFp = hash('sha256', mb_strtolower(mb_substr($exBody, 0, 400, 'UTF-8'), 'UTF-8'));
                if ($exFp === $candOpeningFp) {
                    $collisions[] = "Opening 400-character fingerprint matches existing blog #{$post->id} ('{$exTitle}').";
                }
            }

            $tSim = $this->jaccardSimilarity($candTitleTrigrams, $this->trigrams($exTitle));
            if ($tSim > $highestTitleMatch['score']) {
                $highestTitleMatch = ['score' => round($tSim, 3), 'post_id' => $post->id, 'title' => $exTitle];
            }

            $exTfIdf = $this->toTfIdfVector($docTokenMaps[$post->id]['tokens'], $idf);
            $bSim = $this->cosineSimilarity($candTfIdf, $exTfIdf);
            if ($bSim > $highestBodyMatch['score']) {
                $highestBodyMatch = ['score' => round($bSim, 3), 'post_id' => $post->id, 'title' => $exTitle];
            }
        }

        // Cross-entity focus_keyword cannibalization check against Tours & WikiArticles
        if ($candFocus !== '') {
            $tourMatch = Tour::whereHas('seoMeta', fn ($q) => $q->whereRaw('LOWER(focus_keyword) = ?', [$candFocus]))->first();
            if ($tourMatch) {
                $collisions[] = "Focus keyword '{$candFocus}' cannibalizes active Tour '{$tourMatch->slug}'.";
            }
            $wikiMatch = WikiArticle::whereHas('seoMeta', fn ($q) => $q->whereRaw('LOWER(focus_keyword) = ?', [$candFocus]))->first();
            if ($wikiMatch) {
                $collisions[] = "Focus keyword '{$candFocus}' cannibalizes Wiki Article '{$wikiMatch->slug}'.";
            }
        }

        if ($highestTitleMatch['score'] >= $maxTitleSim) {
            $collisions[] = "Title similarity ({$highestTitleMatch['score']}) exceeds max ({$maxTitleSim}) against blog #{$highestTitleMatch['post_id']} ('{$highestTitleMatch['title']}').";
        }
        if ($highestBodyMatch['score'] >= $maxBodySim) {
            $collisions[] = "Body lexical similarity ({$highestBodyMatch['score']}) exceeds max ({$maxBodySim}) against blog #{$highestBodyMatch['post_id']} ('{$highestBodyMatch['title']}').";
        }

        // Layer 4: LLM Semantic Conceptual Overlap Check (runs if lexical checks passed & LLM is configured)
        $semanticVerdict = ['is_unique' => true, 'overlapping_post_id' => null, 'reason' => 'Passed lexical checks'];
        if (empty($collisions) && ! empty($catalogManifest) && $this->llm->isConfigured('critic')) {
            try {
                $system = 'You are an SEO cannibalization and editorial originality auditor. Compare a candidate new blog post against the existing catalog. Reject if the candidate covers substantially the same search intent, angle, and comparison as any existing blog post. Return JSON only.';
                $user = json_encode([
                    'candidate' => [
                        'title' => $candTitle,
                        'focus_keyword' => $candFocus,
                        'topic_angle' => $draft['topic_angle'] ?? '',
                        'excerpt' => $draft['excerpt'] ?? '',
                    ],
                    'existing_catalog' => $catalogManifest,
                    'required_json_schema' => [
                        'is_unique' => true,
                        'overlapping_post_id' => null,
                        'overlap_score_0_to_100' => 15,
                        'reason' => 'Short justification',
                    ],
                ], JSON_UNESCAPED_UNICODE);

                $res = $this->llm->generateJson($system, $user, 'critic', 0.1, 600, $trackRun);
                $data = $res['data'];
                $isUnique = (bool) ($data['is_unique'] ?? true);
                $overlapScore = (int) ($data['overlap_score_0_to_100'] ?? 0);
                $semanticVerdict = [
                    'is_unique' => $isUnique && $overlapScore < 65,
                    'overlapping_post_id' => $data['overlapping_post_id'] ?? null,
                    'overlap_score' => $overlapScore,
                    'reason' => trim((string) ($data['reason'] ?? '')),
                ];

                if (! $semanticVerdict['is_unique']) {
                    $collisions[] = 'Semantic conceptual overlap detected (score ' . $overlapScore . '/100' . ($semanticVerdict['overlapping_post_id'] ? ', post #' . $semanticVerdict['overlapping_post_id'] : '') . '): ' . $semanticVerdict['reason'];
                }
            } catch (\Throwable $e) {
                $semanticVerdict['reason'] = 'Semantic check skipped: ' . $e->getMessage();
            }
        }

        return [
            'is_unique' => empty($collisions),
            'existing_blog_count_checked' => count($existingPosts),
            'highest_title_similarity' => $highestTitleMatch,
            'highest_body_similarity' => $highestBodyMatch,
            'semantic_check' => $semanticVerdict,
            'collisions' => $collisions,
        ];
    }

    protected function trigrams(string $text): array
    {
        $clean = mb_strtolower(trim((string) preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text)), 'UTF-8');
        $clean = (string) preg_replace('/\s+/u', ' ', $clean);
        $len = mb_strlen($clean, 'UTF-8');
        if ($len < 3) {
            return $clean !== '' ? [$clean => true] : [];
        }

        $set = [];
        for ($i = 0; $i <= $len - 3; $i++) {
            $set[mb_substr($clean, $i, 3, 'UTF-8')] = true;
        }

        return $set;
    }

    protected function jaccardSimilarity(array $a, array $b): float
    {
        if (empty($a) || empty($b)) {
            return 0.0;
        }
        $intersection = count(array_intersect_key($a, $b));
        $union = count($a) + count($b) - $intersection;

        return $union > 0 ? ($intersection / $union) : 0.0;
    }

    protected function tokenFrequencies(string $text): array
    {
        $stop = array_flip(['the', 'and', 'for', 'that', 'with', 'this', 'from', 'your', 'have', 'will', 'are', 'you', 'can', 'not', 'but', 'all', 'our', 'more', 'when', 'what', 'which', 'their', 'they', 'been', 'into', 'than', 'also', 'about', 'dubai', 'uae']);
        $tokens = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $freq = [];
        foreach ($tokens as $t) {
            if (mb_strlen($t, 'UTF-8') < 3 || isset($stop[$t])) {
                continue;
            }
            $freq[$t] = ($freq[$t] ?? 0) + 1;
        }

        return $freq;
    }

    protected function toTfIdfVector(array $freq, array $idf): array
    {
        $vec = [];
        foreach ($freq as $tok => $count) {
            $vec[$tok] = (1.0 + log($count)) * ($idf[$tok] ?? 1.0);
        }

        return $vec;
    }

    protected function cosineSimilarity(array $vecA, array $vecB): float
    {
        if (empty($vecA) || empty($vecB)) {
            return 0.0;
        }
        $dot = 0.0;
        foreach ($vecA as $k => $v) {
            if (isset($vecB[$k])) {
                $dot += $v * $vecB[$k];
            }
        }
        $magA = sqrt(array_sum(array_map(static fn ($v) => $v * $v, $vecA)));
        $magB = sqrt(array_sum(array_map(static fn ($v) => $v * $v, $vecB)));

        return ($magA > 0 && $magB > 0) ? ($dot / ($magA * $magB)) : 0.0;
    }
}
