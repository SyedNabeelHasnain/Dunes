<?php

namespace App\Services\AutoBlog;

use App\Models\AutoBlogRun;
use App\Models\BlogPost;
use App\Models\Language;
use App\Services\Ai\LlmGatewayService;
use App\Services\Translation\TranslationManager;
use Illuminate\Support\Facades\Log;

class BlogMultiLocaleTranslatorService
{
    public function __construct(
        protected AutoBlogSettingsService $settings,
        protected LlmGatewayService $llm,
        protected TranslationManager $translationManager,
        protected BlogQualityGateService $qualityGate
    ) {}

    /**
     * Translate a finalized English BlogPost (+ FAQs + Tags) into ALL active CMS languages (incl. Arabic RTL).
     *
     * @param  array<int, string>|null  $onlyLocales
     * @return array<string, array<string, mixed>>
     */
    public function translatePostToAllActiveLanguages(BlogPost $post, ?AutoBlogRun $trackRun = null, ?array $onlyLocales = null): array
    {
        $post->loadMissing(['faqs', 'tags']);
        $activeLanguages = Language::getActive();
        $engine = (string) $this->settings->get('auto_blog_translation_engine', 'llm');
        $report = [];

        foreach ($activeLanguages as $lang) {
            $code = strtolower((string) $lang->code);
            if ($code === 'en') {
                $report['en'] = ['status' => 'base', 'direction' => 'ltr', 'engine' => 'base_en'];
                continue;
            }
            if ($onlyLocales !== null && ! in_array($code, $onlyLocales, true)) {
                continue;
            }

            try {
                if ($engine === 'translation_manager' && $this->translationManager->isConfigured()) {
                    $translated = $this->translateViaTranslationManager($post, $code);
                    $usedEngine = $this->translationManager->getActiveServiceName();
                } else {
                    $translated = $this->translateViaLlm($post, $lang, $trackRun);
                    $usedEngine = 'llm_editorial';
                }

                $this->applyLocaleTranslation($post, $code, $translated);

                $report[$code] = [
                    'status' => 'translated',
                    'language_name' => $lang->name,
                    'direction' => $lang->direction ?? ($code === 'ar' ? 'rtl' : 'ltr'),
                    'engine' => $usedEngine,
                    'title_preview' => mb_substr((string) ($translated['title'] ?? ''), 0, 80),
                    'word_count' => $this->qualityGate->countWords($this->qualityGate->extractProseText((string) ($translated['content'] ?? ''))),
                    'faqs_translated' => count((array) ($translated['faqs'] ?? [])),
                ];
            } catch (\Throwable $e) {
                Log::warning("BlogMultiLocaleTranslatorService failed for locale [{$code}]: " . $e->getMessage());
                $report[$code] = [
                    'status' => 'failed',
                    'language_name' => $lang->name,
                    'direction' => $lang->direction ?? 'ltr',
                    'error' => mb_substr($e->getMessage(), 0, 260),
                ];
            }
        }

        $post->save();

        return $report;
    }

    protected function translateViaLlm(BlogPost $post, Language $lang, ?AutoBlogRun $trackRun = null): array
    {
        $code = strtolower((string) $lang->code);
        $isRtl = $lang->isRtl();

        $rtlInstructions = $isRtl
            ? 'Target language is RIGHT-TO-LEFT (' . $lang->name . '). Write fluent, natural Modern Standard / Gulf-friendly Arabic read by UAE and GCC travelers. Use proper Arabic punctuation (، and ؟). NEVER add hardcoded dir="ltr" on HTML containers. Keep numerals/AED prices readable and natural.'
            : 'Write fluent, idiomatic native ' . $lang->name . ' prose suitable for discerning international travelers visiting Dubai.';

        $system = implode("\n", [
            "You are an expert native {$lang->name} ({$code}) travel editor transcreating a published Dubai travel guide for Dunes Discovery Tourism.",
            $rtlInstructions,
            'STRICT RULES:',
            '1. Preserve ALL HTML tags, Tailwind classes, data attributes, <table> structure, <figure>/<img> src, width, height, and exact relative internal URLs (href="/...") WITHOUT translating URL slugs.',
            '2. Translate alt="..." and <figcaption> text cleanly into ' . $lang->name . '.',
            '3. NEVER output em-dashes (—), en-dashes (–), or ANY emojis.',
            '4. Preserve natural editorial quality without literal robotic word-for-word translation.',
            '5. Return ONLY a single valid JSON object matching the exact keys provided.',
        ]);

        $faqInput = [];
        foreach ($post->faqs as $faq) {
            $faqInput[] = [
                'id' => $faq->id,
                'question' => (string) $faq->getTranslation('question', 'en', true),
                'answer' => (string) $faq->getTranslation('answer', 'en', true),
            ];
        }

        $tagInput = [];
        foreach ($post->tags as $tag) {
            $tagInput[] = [
                'id' => $tag->id,
                'name' => (string) $tag->getTranslation('name', 'en', true),
            ];
        }

        $payload = [
            'target_locale' => $code,
            'target_language' => $lang->name,
            'direction' => $lang->direction ?? 'ltr',
            'source_en' => [
                'title' => (string) $post->getTranslation('title', 'en', true),
                'subtitle' => (string) $post->getTranslation('subtitle', 'en', true),
                'excerpt' => (string) $post->getTranslation('excerpt', 'en', true),
                'content' => (string) $post->getTranslation('content', 'en', true),
                'meta_title' => (string) $post->getTranslation('meta_title', 'en', true),
                'meta_desc' => (string) $post->getTranslation('meta_desc', 'en', true),
                'meta_keywords' => (string) $post->getTranslation('meta_keywords', 'en', true),
                'author_bio' => (string) $post->getTranslation('author_bio', 'en', true),
                'ai_summary' => (string) $post->getTranslation('ai_summary', 'en', true),
                'faqs' => $faqInput,
                'tags' => $tagInput,
            ],
            'required_json_schema' => [
                'title' => 'string',
                'subtitle' => 'string',
                'excerpt' => 'string',
                'content' => 'HTML string with preserved structure and links',
                'meta_title' => 'string',
                'meta_desc' => 'string',
                'meta_keywords' => 'string',
                'author_bio' => 'string',
                'ai_summary' => 'string',
                'faqs' => [['id' => 1, 'question' => 'string', 'answer' => 'string']],
                'tags' => [['id' => 1, 'name' => 'string']],
            ],
        ];

        $res = $this->llm->generateJson(
            $system,
            'Transcreate this complete English Dubai travel blog into ' . $lang->name . ":\n" . json_encode($payload, JSON_UNESCAPED_UNICODE),
            'writer',
            0.35,
            6500,
            $trackRun
        );

        return $res['data'];
    }

    protected function translateViaTranslationManager(BlogPost $post, string $code): array
    {
        $plainFields = [
            'title' => (string) $post->getTranslation('title', 'en', true),
            'subtitle' => (string) $post->getTranslation('subtitle', 'en', true),
            'excerpt' => (string) $post->getTranslation('excerpt', 'en', true),
            'meta_title' => (string) $post->getTranslation('meta_title', 'en', true),
            'meta_desc' => (string) $post->getTranslation('meta_desc', 'en', true),
            'meta_keywords' => (string) $post->getTranslation('meta_keywords', 'en', true),
            'author_bio' => (string) $post->getTranslation('author_bio', 'en', true),
            'ai_summary' => (string) $post->getTranslation('ai_summary', 'en', true),
        ];

        $translatedPlain = (array) $this->translationManager->translate($plainFields, $code, 'en', false);
        $translatedHtml = (string) $this->translationManager->translate(
            (string) $post->getTranslation('content', 'en', true),
            $code,
            'en',
            true
        );

        $faqsOut = [];
        foreach ($post->faqs as $faq) {
            $tFaq = (array) $this->translationManager->translate([
                'q' => (string) $faq->getTranslation('question', 'en', true),
                'a' => (string) $faq->getTranslation('answer', 'en', true),
            ], $code, 'en', false);
            $faqsOut[] = [
                'id' => $faq->id,
                'question' => (string) ($tFaq['q'] ?? ''),
                'answer' => (string) ($tFaq['a'] ?? ''),
            ];
        }

        $tagsOut = [];
        foreach ($post->tags as $tag) {
            $tagsOut[] = [
                'id' => $tag->id,
                'name' => (string) $this->translationManager->translate((string) $tag->getTranslation('name', 'en', true), $code, 'en', false),
            ];
        }

        return array_merge($translatedPlain, [
            'content' => $translatedHtml,
            'faqs' => $faqsOut,
            'tags' => $tagsOut,
        ]);
    }

    protected function applyLocaleTranslation(BlogPost $post, string $code, array $translated): void
    {
        foreach (['title', 'subtitle', 'excerpt', 'content', 'meta_title', 'meta_desc', 'meta_keywords', 'author_bio', 'ai_summary'] as $field) {
            $val = trim((string) ($translated[$field] ?? ''));
            if ($val === '') {
                continue;
            }
            $val = $this->qualityGate->sanitizeForbiddenChars($val);
            if ($field === 'content') {
                // Ensure no embedded <h1> or hardcoded dir="ltr" sneaks into RTL body
                $val = (string) preg_replace('/<h1(\b[^>]*)>/i', '<h2$1>', $val);
                $val = (string) preg_replace('/<\/h1>/i', '</h2>', $val);
                $val = (string) preg_replace('/\sdir=["\']ltr["\']/i', '', $val);
            }
            $post->setTranslation($field, $code, $val);
        }

        $faqMap = $post->faqs->keyBy('id');
        foreach ((array) ($translated['faqs'] ?? []) as $tFaq) {
            $fid = (int) ($tFaq['id'] ?? 0);
            if (! isset($faqMap[$fid])) {
                continue;
            }
            $faq = $faqMap[$fid];
            $q = trim($this->qualityGate->sanitizeForbiddenChars((string) ($tFaq['question'] ?? '')));
            $a = trim($this->qualityGate->sanitizeForbiddenChars((string) ($tFaq['answer'] ?? '')));
            if ($q !== '' && $a !== '') {
                $faq->setTranslation('question', $code, $q);
                $faq->setTranslation('answer', $code, $a);
                $faq->save();
            }
        }

        $tagMap = $post->tags->keyBy('id');
        foreach ((array) ($translated['tags'] ?? []) as $tTag) {
            $tid = (int) ($tTag['id'] ?? 0);
            if (! isset($tagMap[$tid])) {
                continue;
            }
            $name = trim($this->qualityGate->sanitizeForbiddenChars((string) ($tTag['name'] ?? '')));
            if ($name !== '') {
                $tag = $tagMap[$tid];
                $tag->setTranslation('name', $code, $name);
                $tag->save();
            }
        }
    }
}
