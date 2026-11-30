<?php

namespace App\Services\AutoBlog;

class BlogUxEnhancerService
{
    protected const ALLOWED_TAGS = [
        'p', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'strong', 'b', 'em', 'i',
        'a', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'blockquote',
        'figure', 'figcaption', 'img', 'div', 'span', 'br', 'dl', 'dt', 'dd',
    ];

    public function __construct(
        protected BlogQualityGateService $qualityGate
    ) {}

    /**
     * Sanitize HTML, style responsive comparison tables, inject accessible pure-CSS charts,
     * and enforce zero em-dashes/emojis while keeping word count & outline pristine.
     */
    public function enhanceDraft(array $draft): array
    {
        $html = (string) ($draft['content_html'] ?? '');

        // 1. Demote any stray <h1> in body to <h2> just in case
        $html = (string) preg_replace('/<h1(\b[^>]*)>/i', '<h2$1>', $html);
        $html = (string) preg_replace('/<\/h1>/i', '</h2>', $html);

        // 2. Sanitize dangerous tags & attributes
        $html = $this->sanitizeHtml($html);

        // 3. Upgrade bare <table> blocks with clean responsive Tailwind wrappers
        $html = $this->upgradeTables($html);

        // 4. Render structured chart_spec (if provided and not already present) as zero-JS RTL-safe visual bar chart
        if (! empty($draft['chart_spec']) && is_array($draft['chart_spec']) && ! str_contains($html, 'data-editorial-chart="1"')) {
            $chartHtml = $this->renderAccessibleCssChart($draft['chart_spec']);
            if ($chartHtml !== '') {
                $html = $this->insertBeforeLastH2($html, $chartHtml);
            }
        }

        // 5. Final clean pass for forbidden punctuation/emojis across all text fields
        foreach (['title', 'subtitle', 'excerpt', 'meta_title', 'meta_desc', 'meta_keywords', 'ai_summary', 'focus_keyword'] as $field) {
            if (isset($draft[$field]) && is_string($draft[$field])) {
                $draft[$field] = trim($this->qualityGate->sanitizeForbiddenChars($draft[$field]));
            }
        }
        $draft['content_html'] = $this->qualityGate->sanitizeForbiddenChars($html);

        if (! empty($draft['faqs']) && is_array($draft['faqs'])) {
            foreach ($draft['faqs'] as &$faq) {
                $faq['question'] = trim($this->qualityGate->sanitizeForbiddenChars((string) ($faq['question'] ?? '')));
                $faq['answer'] = trim($this->qualityGate->sanitizeForbiddenChars((string) ($faq['answer'] ?? '')));
            }
            unset($faq);
        }

        return $draft;
    }

    /**
     * Inject acquired DAM inline images cleanly into article sections with explicit width/height/alt.
     */
    public function embedInlineImages(string $html, array $inlineMediaItems): string
    {
        if (empty($inlineMediaItems)) {
            return $html;
        }

        // Split after <h2>...</h2></p> boundaries so images sit naturally after section opening paragraphs
        $sections = preg_split('/(?=<h2\b)/i', $html);
        if (! is_array($sections) || count($sections) < 2) {
            foreach ($inlineMediaItems as $img) {
                $html .= "\n" . $this->renderFigureHtml($img);
            }

            return $html;
        }

        $imgIdx = 0;
        for ($i = 1; $i < count($sections) && $imgIdx < count($inlineMediaItems); $i += 2) {
            $figure = $this->renderFigureHtml($inlineMediaItems[$imgIdx]);
            $sections[$i] = rtrim($sections[$i]) . "\n" . $figure . "\n";
            $imgIdx++;
        }

        return implode('', $sections);
    }

    protected function renderFigureHtml(array $media): string
    {
        $url = e((string) ($media['public_url'] ?? ''));
        $alt = e(trim($this->qualityGate->sanitizeForbiddenChars((string) ($media['alt_text'] ?? 'Dubai travel photography'))));
        $caption = e(trim($this->qualityGate->sanitizeForbiddenChars((string) ($media['caption'] ?? ''))));
        $width = max(400, (int) ($media['width'] ?? 1200));
        $height = max(250, (int) ($media['height'] ?? 800));

        $fig = '<figure class="my-8 rounded-2xl overflow-hidden border border-slate-200 bg-slate-50 shadow-xs">';
        $fig .= '<img src="' . $url . '" alt="' . $alt . '" width="' . $width . '" height="' . $height . '" loading="lazy" decoding="async" class="w-full h-auto object-cover m-0">';
        if ($caption !== '') {
            $fig .= '<figcaption class="px-4 py-2.5 text-xs text-slate-600 bg-white border-t border-slate-100">' . $caption . '</figcaption>';
        }
        $fig .= '</figure>';

        return $fig;
    }

    /**
     * Render a pure HTML + Tailwind accessible horizontal data bar chart (zero JS, 100% RTL-safe).
     */
    protected function renderAccessibleCssChart(array $spec): string
    {
        $title = trim($this->qualityGate->sanitizeForbiddenChars((string) ($spec['title'] ?? '')));
        $subtitle = trim($this->qualityGate->sanitizeForbiddenChars((string) ($spec['subtitle'] ?? '')));
        $bars = is_array($spec['bars'] ?? null) ? array_slice($spec['bars'], 0, 6) : [];

        if ($title === '' || count($bars) < 2) {
            return '';
        }

        $maxVal = 1.0;
        foreach ($bars as $b) {
            $v = (float) ($b['value'] ?? 0);
            if ($v > $maxVal) {
                $maxVal = $v;
            }
        }

        $out = '<div data-editorial-chart="1" class="my-8 rounded-2xl border border-slate-200 bg-slate-50/80 p-5 sm:p-6 not-prose">';
        $out .= '<div class="mb-4">';
        $out .= '<div class="text-sm sm:text-base font-extrabold text-slate-900">' . e($title) . '</div>';
        if ($subtitle !== '') {
            $out .= '<p class="text-xs text-slate-500 mt-1 mb-0">' . e($subtitle) . '</p>';
        }
        $out .= '</div>';
        $out .= '<div class="space-y-3.5">';

        foreach ($bars as $bar) {
            $label = trim($this->qualityGate->sanitizeForbiddenChars((string) ($bar['label'] ?? '')));
            $val = max(0.0, (float) ($bar['value'] ?? 0));
            $display = trim($this->qualityGate->sanitizeForbiddenChars((string) ($bar['display'] ?? (string) $val)));
            $note = trim($this->qualityGate->sanitizeForbiddenChars((string) ($bar['note'] ?? '')));
            if ($label === '') {
                continue;
            }
            $pct = max(8, min(100, (int) round(($val / $maxVal) * 100)));

            $out .= '<div>';
            $out .= '<div class="flex items-center justify-between text-xs font-bold text-slate-800 mb-1">';
            $out .= '<span>' . e($label) . '</span>';
            $out .= '<span class="text-primary">' . e($display) . '</span>';
            $out .= '</div>';
            $out .= '<div class="w-full h-2.5 rounded-full bg-slate-200 overflow-hidden">';
            $out .= '<div class="h-full rounded-full bg-gradient-to-r from-amber-500 to-orange-500" style="width: ' . $pct . '%"></div>';
            $out .= '</div>';
            if ($note !== '') {
                $out .= '<div class="text-[11px] text-slate-500 mt-1">' . e($note) . '</div>';
            }
            $out .= '</div>';
        }

        $out .= '</div></div>';

        return $out;
    }

    protected function upgradeTables(string $html): string
    {
        if (! str_contains(strtolower($html), '<table')) {
            return $html;
        }

        return (string) preg_replace_callback('/<table\b([^>]*)>(.*?)<\/table>/is', static function (array $m): string {
            $inner = $m[2];

            return '<div class="overflow-x-auto my-6 rounded-2xl border border-slate-200 bg-white shadow-2xs">'
                . '<table class="w-full text-start text-xs sm:text-sm border-collapse">'
                . $inner
                . '</table></div>';
        }, $html);
    }

    protected function insertBeforeLastH2(string $html, string $block): string
    {
        $pos = strripos($html, '<h2');
        if ($pos === false || $pos === 0) {
            return $html . "\n" . $block;
        }

        return substr($html, 0, $pos) . "\n" . $block . "\n" . substr($html, $pos);
    }

    protected function sanitizeHtml(string $html): string
    {
        // Strip script/style/iframe blocks completely
        $html = (string) preg_replace('/<(script|style|iframe|object|embed|form)\b[^>]*>.*?<\/\1>/is', '', $html);
        // Strip inline event handlers and javascript: URIs
        $html = (string) preg_replace('/\son[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
        $html = (string) preg_replace('/javascript\s*:/i', '', $html);

        $allowed = '<' . implode('><', self::ALLOWED_TAGS) . '>';
        $html = strip_tags($html, $allowed);

        // Enforce rel="noopener noreferrer" on external links
        $html = (string) preg_replace_callback('/<a\b([^>]*)>/i', static function (array $m): string {
            $attrs = $m[1];
            if (preg_match('/href=["\']https?:\/\//i', $attrs) && ! str_contains(strtolower($attrs), 'dunesdiscoverytourism.com')) {
                if (! preg_match('/\brel=/i', $attrs)) {
                    $attrs .= ' rel="noopener noreferrer"';
                }
                if (! preg_match('/\btarget=/i', $attrs)) {
                    $attrs .= ' target="_blank"';
                }
            }

            return '<a' . $attrs . '>';
        }, $html);

        return trim($html);
    }
}
