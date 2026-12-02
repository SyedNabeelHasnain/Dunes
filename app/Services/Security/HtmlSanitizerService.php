<?php

namespace App\Services\Security;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Strict DOMDocument allowlist HTML sanitizer for CMS editorial rich content.
 * Eliminates Stored XSS (<script>, <iframe>, on* handlers, javascript: URIs)
 * while preserving legitimate editorial markup (headings, tables, lists, links, images, charts).
 */
class HtmlSanitizerService
{
    /** @var array<string, list<string>> */
    private const ALLOWED_TAGS = [
        'p' => ['class', 'id', 'dir', 'lang'],
        'br' => [],
        'hr' => ['class'],
        'h2' => ['class', 'id'],
        'h3' => ['class', 'id'],
        'h4' => ['class', 'id'],
        'h5' => ['class', 'id'],
        'h6' => ['class', 'id'],
        'strong' => ['class'],
        'b' => ['class'],
        'em' => ['class'],
        'i' => ['class', 'aria-hidden'],
        'u' => ['class'],
        's' => ['class'],
        'del' => ['class'],
        'ins' => ['class'],
        'mark' => ['class'],
        'small' => ['class'],
        'sup' => ['class'],
        'sub' => ['class'],
        'span' => ['class', 'id', 'dir', 'lang', 'aria-hidden'],
        'div' => ['class', 'id', 'dir', 'lang', 'role'],
        'section' => ['class', 'id', 'aria-label', 'aria-labelledby'],
        'article' => ['class', 'id'],
        'aside' => ['class', 'id', 'aria-label'],
        'blockquote' => ['class', 'cite'],
        'pre' => ['class'],
        'code' => ['class'],
        'ul' => ['class', 'id'],
        'ol' => ['class', 'id', 'start'],
        'li' => ['class', 'id'],
        'dl' => ['class'],
        'dt' => ['class'],
        'dd' => ['class'],
        'details' => ['class', 'open'],
        'summary' => ['class'],
        'figure' => ['class', 'id'],
        'figcaption' => ['class'],
        'a' => ['href', 'title', 'target', 'rel', 'class', 'id', 'aria-label'],
        'img' => ['src', 'alt', 'title', 'width', 'height', 'loading', 'decoding', 'class', 'id', 'srcset', 'sizes'],
        'picture' => ['class'],
        'source' => ['srcset', 'type', 'media', 'sizes'],
        'table' => ['class', 'id'],
        'caption' => ['class'],
        'colgroup' => ['class'],
        'col' => ['class', 'span'],
        'thead' => ['class'],
        'tbody' => ['class'],
        'tfoot' => ['class'],
        'tr' => ['class'],
        'th' => ['class', 'scope', 'colspan', 'rowspan'],
        'td' => ['class', 'colspan', 'rowspan'],
    ];

    /** @var list<string> Tags whose entire subtree (including text content) must be stripped */
    private const DROP_SUBTREE_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed', 'applet',
        'form', 'input', 'textarea', 'select', 'option', 'button',
        'meta', 'link', 'base', 'noscript', 'template', 'svg', 'math',
    ];

    public static function sanitize(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        // Fast-path plain text without angle brackets
        if (! str_contains($html, '<')) {
            return $html;
        }

        $prev = libxml_use_internal_errors(true);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $wrapped = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body><div id="__ddt_root__">'.$html.'</div></body></html>';
        $dom->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $dom->getElementById('__ddt_root__');
        if (! $root) {
            return strip_tags($html);
        }

        self::sanitizeChildren($root);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $dom->saveHTML($child);
        }

        return $output;
    }

    private static function sanitizeChildren(DOMNode $parent): void
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $node) {
            if ($node->nodeType === XML_COMMENT_NODE) {
                $parent->removeChild($node);

                continue;
            }

            if ($node->nodeType !== XML_ELEMENT_NODE || ! $node instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($node->tagName);

            if (in_array($tag, self::DROP_SUBTREE_TAGS, true)) {
                $parent->removeChild($node);

                continue;
            }

            if (! array_key_exists($tag, self::ALLOWED_TAGS)) {
                // Unwrap disallowed formatting tags while sanitizing their inner children
                self::sanitizeChildren($node);
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);

                continue;
            }

            $allowedAttrs = self::ALLOWED_TAGS[$tag];
            $attrNames = [];
            foreach ($node->attributes as $attr) {
                $attrNames[] = $attr->name;
            }

            foreach ($attrNames as $attrName) {
                $lowerAttr = strtolower($attrName);
                // Always strip inline event handlers and unknown attributes
                if (str_starts_with($lowerAttr, 'on') || ! in_array($lowerAttr, $allowedAttrs, true)) {
                    $node->removeAttribute($attrName);

                    continue;
                }

                $val = trim((string) $node->getAttribute($attrName));

                if (in_array($lowerAttr, ['href', 'src', 'cite'], true) && ! self::isSafeUrl($val, $lowerAttr === 'src')) {
                    $node->removeAttribute($attrName);

                    continue;
                }

                if ($lowerAttr === 'target' && ! in_array(strtolower($val), ['_blank', '_self'], true)) {
                    $node->removeAttribute($attrName);
                }
            }

            if ($tag === 'a' && strtolower((string) $node->getAttribute('target')) === '_blank') {
                $rel = strtolower((string) $node->getAttribute('rel'));
                $tokens = array_filter(preg_split('/\s+/', $rel) ?: []);
                foreach (['noopener', 'noreferrer'] as $req) {
                    if (! in_array($req, $tokens, true)) {
                        $tokens[] = $req;
                    }
                }
                $node->setAttribute('rel', implode(' ', $tokens));
            }

            self::sanitizeChildren($node);
        }
    }

    private static function isSafeUrl(string $url, bool $allowDataImage = false): bool
    {
        if ($url === '') {
            return true;
        }

        // Normalize whitespace/control characters used to smuggle javascript: URIs
        $normalized = preg_replace('/[\x00-\x20]+/', '', strtolower($url)) ?? '';

        if (str_starts_with($normalized, '#') || str_starts_with($normalized, '/')) {
            return ! str_starts_with($normalized, '//');
        }

        if ($allowDataImage && preg_match('/^data:image\/(png|jpeg|jpg|webp|avif|gif);base64,/i', $normalized)) {
            return true;
        }

        $scheme = parse_url($normalized, PHP_URL_SCHEME);

        return in_array($scheme, ['http', 'https', 'mailto', 'tel'], true);
    }
}
