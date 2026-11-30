<?php

namespace App\Services\AutoBlog;

use App\Models\BlogPost;
use App\Models\Language;
use App\Models\Tour;
use Illuminate\Support\Facades\App;

class BlogLocaleVerificationService
{
    public function __construct(
        protected BlogQualityGateService $qualityGate
    ) {}

    /**
     * Test Base English and EVERY active localized copy for completeness, RTL integrity,
     * zero forbidden chars, DOM balance, and live Blade/JSON-LD render health.
     *
     * @return array{all_passed: bool, failed_locales: array<int, string>, locales: array<string, array<string, mixed>>}
     */
    public function verifyAllActiveLocales(BlogPost $post): array
    {
        $post->load(['category', 'tags', 'faqs']);
        $activeLanguages = Language::getActive();
        $originalLocale = App::getLocale();

        $enTitle = trim((string) $post->getTranslation('title', 'en', false));
        $enBodyPlain = $this->qualityGate->extractProseText((string) $post->getTranslation('content', 'en', false));
        $enWordCount = max(1, $this->qualityGate->countWords($enBodyPlain));

        $results = [];
        $failedLocales = [];

        foreach ($activeLanguages as $lang) {
            $code = strtolower((string) $lang->code);
            $errors = [];

            $title = trim((string) $post->getTranslation('title', $code, false));
            $excerpt = trim((string) $post->getTranslation('excerpt', $code, false));
            $content = trim((string) $post->getTranslation('content', $code, false));
            $metaTitle = trim((string) $post->getTranslation('meta_title', $code, false));
            $metaDesc = trim((string) $post->getTranslation('meta_desc', $code, false));

            // 1. Completeness
            foreach (['title' => $title, 'excerpt' => $excerpt, 'content' => $content, 'meta_title' => $metaTitle, 'meta_desc' => $metaDesc] as $fieldName => $val) {
                if ($val === '') {
                    $errors[] = "Missing '{$fieldName}' translation for locale [{$code}].";
                }
            }

            foreach ($post->faqs as $idx => $faq) {
                $fq = trim((string) $faq->getTranslation('question', $code, false));
                $fa = trim((string) $faq->getTranslation('answer', $code, false));
                if ($fq === '' || $fa === '') {
                    $errors[] = 'FAQ #' . ($idx + 1) . " missing translation for locale [{$code}].";
                }
            }

            // 2. Non-verbatim translation check for non-English locales
            if ($code !== 'en' && $title !== '' && strtolower($title) === strtolower($enTitle)) {
                $errors[] = "Title for [{$code}] was not translated (identical to English).";
            }

            $bodyPlain = $this->qualityGate->extractProseText($content);
            $wordCount = $this->qualityGate->countWords($bodyPlain);

            // 3. Word parity check (non-English must be reasonably complete vs base EN)
            if ($code !== 'en' && $wordCount < (int) round($enWordCount * 0.45)) {
                $errors[] = "Translated body for [{$code}] looks truncated ({$wordCount} words vs {$enWordCount} EN words).";
            }

            // 4. Arabic / RTL script verification
            $rtlChecked = false;
            if ($code === 'ar' || $lang->isRtl()) {
                $rtlChecked = true;
                if ($code === 'ar' && $bodyPlain !== '') {
                    $arabicLetters = preg_match_all('/\p{Arabic}/u', $bodyPlain);
                    $allLetters = preg_match_all('/\p{L}/u', $bodyPlain);
                    $ratio = $allLetters > 0 ? ($arabicLetters / $allLetters) : 0.0;
                    if ($ratio < 0.55) {
                        $errors[] = 'Arabic script density too low (' . round($ratio * 100, 1) . '% < 55%).';
                    }
                }
                if (preg_match('/dir=["\']ltr["\']/i', $content)) {
                    $errors[] = "Hardcoded dir='ltr' detected in RTL [{$code}] HTML body.";
                }
            }

            // 5. Forbidden punctuation, emoji & HTML outline check
            $combined = $title . "\n" . $excerpt . "\n" . $bodyPlain;
            if (preg_match(BlogQualityGateService::DASH_PATTERN, $combined . "\n" . $content)) {
                $errors[] = "Forbidden em-dash/en-dash detected in [{$code}] copy.";
            }
            if (preg_match(BlogQualityGateService::EMOJI_PATTERN, $combined)) {
                $errors[] = "Forbidden emoji detected in [{$code}] copy.";
            }
            if (preg_match('/<h1\b/i', $content)) {
                $errors[] = "Embedded <h1> detected in [{$code}] body HTML.";
            }

            // 6. Live Blade View + JSON-LD Render Smoke Test
            $renderOk = false;
            try {
                App::setLocale($code);
                $matchedTour = Tour::where('status', 'active')->with(['category', 'tiers'])->first();
                $rendered = view('blog.show', [
                    'post' => $post,
                    'relatedPosts' => collect(),
                    'matchedTour' => $matchedTour,
                    'recommendedTours' => collect(),
                    'processedContent' => $content,
                    'currentLocale' => $code,
                    'pageTitle' => $metaTitle ?: $title,
                    'pageDesc' => $metaDesc ?: $excerpt,
                    'pageKeys' => (string) $post->getTranslation('meta_keywords', $code, true),
                    'canonical' => url(($code === 'en' ? '' : '/' . $code) . '/blog/' . $post->slug),
                    'ogImage' => $post->featured_image_url,
                    'ogType' => 'article',
                    'pageRobots' => 'index, follow',
                    'settings' => [],
                ])->render();

                if (! str_contains($rendered, '<h1')) {
                    $errors[] = "Rendered [{$code}] view is missing primary <h1>.";
                }
                if (! str_contains($rendered, '"@type":"BlogPosting"') && ! str_contains($rendered, '"@type": "BlogPosting"')) {
                    $errors[] = "Rendered [{$code}] view is missing BlogPosting JSON-LD schema.";
                }
                $renderOk = true;
            } catch (\Throwable $e) {
                $errors[] = "Live Blade render failed for [{$code}]: " . mb_substr($e->getMessage(), 0, 220);
            }

            $passed = empty($errors);
            if (! $passed) {
                $failedLocales[] = $code;
            }

            $results[$code] = [
                'passed' => $passed,
                'language_name' => $lang->name,
                'direction' => $lang->direction ?? 'ltr',
                'rtl_checked' => $rtlChecked,
                'word_count' => $wordCount,
                'render_ok' => $renderOk,
                'errors' => $errors,
            ];
        }

        App::setLocale($originalLocale);

        return [
            'all_passed' => empty($failedLocales),
            'failed_locales' => $failedLocales,
            'locales' => $results,
        ];
    }
}
