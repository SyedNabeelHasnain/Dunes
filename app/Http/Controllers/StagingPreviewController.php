<?php

namespace App\Http\Controllers;

use App\Models\BlogPost;
use App\Models\Page;
use App\Models\Tour;
use App\Models\WikiArticle;
use App\Services\Security\HtmlSanitizerService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class StagingPreviewController extends Controller
{
    public const PREVIEW_ENTITY_MAP = [
        'tour' => Tour::class,
        'blog_post' => BlogPost::class,
        'page' => Page::class,
        'wiki_article' => WikiArticle::class,
    ];

    /**
     * Generate an HMAC-SHA256 signed staging preview URL valid for the given TTL in minutes.
     */
    public static function generateSignedUrl(string $type, int $id, int $ttlMinutes = 120): string
    {
        $expires = time() + ($ttlMinutes * 60);
        $sig = hash_hmac('sha256', "{$type}|{$id}|{$expires}", (string) config('app.key'));

        return url("/preview/{$type}/{$id}?expires={$expires}&sig={$sig}");
    }

    /**
     * Render a non-indexed staging preview for any supported CMS entity regardless of publication status.
     */
    public function show(Request $request, string $type, int $id): Response
    {
        if (! array_key_exists($type, self::PREVIEW_ENTITY_MAP)) {
            abort(404, 'Unsupported staging preview entity type.');
        }

        $expires = (int) $request->query('expires', 0);
        $sig = (string) $request->query('sig', '');
        $expectedSig = hash_hmac('sha256', "{$type}|{$id}|{$expires}", (string) config('app.key'));

        if ($expires < time() || $sig === '' || ! hash_equals($expectedSig, $sig)) {
            abort(403, 'Invalid or expired staging preview signature.');
        }

        $modelClass = self::PREVIEW_ENTITY_MAP[$type];
        $relations = match ($type) {
            'page' => ['seoMeta', 'sections'],
            'tour' => ['seoMeta', 'category'],
            'blog_post' => ['seoMeta', 'category'],
            'wiki_article' => ['seoMeta', 'pillar'],
            default => ['seoMeta'],
        };

        $entity = $modelClass::with($relations)->findOrFail($id);
        $seoMeta = $entity->seoMeta;

        $title = match ($type) {
            'tour' => (string) ($entity->name ?? 'Untitled Tour'),
            'page' => (string) ($entity->title ?: ($entity->name ?? 'Untitled Page')),
            default => (string) ($entity->title ?? 'Untitled Content'),
        };

        $slug = (string) ($entity->slug ?? '');
        $status = (string) ($entity->status ?? 'draft');
        $editorialStatus = (string) ($seoMeta?->editorial_status ?? $status);
        $metaTitle = (string) (($entity->meta_title ?? null) ?: ($seoMeta?->og_title ?? $title));
        $metaDescription = (string) (($entity->meta_desc ?? null) ?: ($entity->meta_description ?? null) ?: ($seoMeta?->og_description ?? ''));
        $focusKeyword = (string) ($seoMeta?->focus_keyword ?? ($entity->focus_keyword ?? ''));
        $robotsDirective = (string) ($seoMeta?->robots_directive ?? ($entity->robots ?? 'inherit'));

        $shortHtml = '';
        $bodyHtml = '';

        if ($type === 'tour') {
            $shortHtml = HtmlSanitizerService::sanitize((string) ($entity->short_desc ?? ''));
            $bodyHtml = HtmlSanitizerService::sanitize((string) ($entity->full_desc ?? ''));
        } elseif ($type === 'blog_post' || $type === 'wiki_article') {
            $shortHtml = HtmlSanitizerService::sanitize((string) ($entity->excerpt ?? ($entity->subtitle ?? '')));
            $bodyHtml = HtmlSanitizerService::sanitize((string) ($entity->content ?? ''));
        } elseif ($type === 'page') {
            $shortHtml = HtmlSanitizerService::sanitize((string) ($entity->subtitle ?? ''));
            $sectionsHtml = [];
            foreach ($entity->sections ?? [] as $section) {
                $secTitle = e((string) ($section->title ?? $section->section_key ?? 'Section'));
                $secBody = HtmlSanitizerService::sanitize((string) ($section->content ?? ''));
                $sectionsHtml[] = "<section class=\"preview-section\"><h3>{$secTitle}</h3><div>{$secBody}</div></section>";
            }
            $bodyHtml = implode("\n", $sectionsHtml);
        }

        $expiresDubai = Carbon::createFromTimestamp($expires, 'Asia/Dubai')->format('d M Y, H:i T');
        $typeLabel = strtoupper(str_replace('_', ' ', $type));

        $escapedTitle = e($title);
        $escapedSlug = e($slug);
        $escapedStatus = e(strtoupper($status));
        $escapedEditorialStatus = e(strtoupper($editorialStatus));
        $escapedMetaTitle = e($metaTitle);
        $escapedMetaDescription = e($metaDescription !== '' ? $metaDescription : 'No meta description set.');
        $escapedFocusKeyword = e($focusKeyword);
        $escapedRobots = e($robotsDirective);
        $escapedExpires = e($expiresDubai);

        $shortSection = $shortHtml !== ''
            ? "<div class=\"card\"><div class=\"label\">Summary / Short Description</div><div class=\"prose\">{$shortHtml}</div></div>"
            : '';

        $bodySection = $bodyHtml !== ''
            ? $bodyHtml
            : '<p class="muted">No body content available yet.</p>';

        $focusChip = $escapedFocusKeyword !== ''
            ? "<span class=\"chip\">Focus Keyword: <strong>{$escapedFocusKeyword}</strong></span>"
            : '';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <title>[STAGING PREVIEW] {$escapedTitle}</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Inter, sans-serif; background: #f8fafc; color: #0f172a; line-height: 1.65; }
        .staging-banner { position: sticky; top: 0; z-index: 50; background: linear-gradient(90deg, #b45309, #d97706); color: #fffbeb; padding: 12px 20px; border-bottom: 2px solid #92400e; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; font-size: 13px; font-weight: 700; letter-spacing: 0.02em; box-shadow: 0 4px 14px rgba(15,23,42,0.12); }
        .staging-meta { font-weight: 500; font-size: 12px; opacity: 0.95; }
        .container { max-width: 960px; margin: 28px auto 64px; padding: 0 18px; display: flex; flex-direction: column; gap: 20px; }
        .card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 24px; box-shadow: 0 1px 3px rgba(15,23,42,0.05); }
        .header-title { margin: 0 0 10px; font-size: clamp(1.5rem, 2.8vw, 2.15rem); font-weight: 800; line-height: 1.2; color: #0f172a; }
        .chips { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
        .chip { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; font-size: 12px; background: #f1f5f9; color: #334155; border: 1px solid #e2e8f0; }
        .chip-status { background: #fef3c7; color: #92400e; border-color: #fde68a; font-weight: 700; }
        .label { font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.08em; color: #64748b; margin-bottom: 10px; }
        .serp-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 16px; }
        .serp-url { font-size: 12px; color: #047857; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; margin-bottom: 4px; word-break: break-all; }
        .serp-title { font-size: 18px; font-weight: 700; color: #1d4ed8; margin: 0 0 6px; }
        .serp-desc { font-size: 13.5px; color: #475569; margin: 0; }
        .prose h2, .prose h3, .prose h4 { color: #0f172a; margin-top: 1.4em; margin-bottom: 0.5em; line-height: 1.3; }
        .prose p { margin: 0 0 1em; }
        .prose ul, .prose ol { padding-left: 1.4em; margin: 0 0 1em; }
        .prose img { max-width: 100%; height: auto; border-radius: 12px; }
        .prose table { width: 100%; border-collapse: collapse; margin: 1em 0; font-size: 14px; }
        .prose th, .prose td { border: 1px solid #e2e8f0; padding: 8px 10px; text-align: left; }
        .prose th { background: #f8fafc; }
        .preview-section { padding-bottom: 16px; margin-bottom: 16px; border-bottom: 1px solid #e2e8f0; }
        .preview-section:last-child { border-bottom: 0; margin-bottom: 0; padding-bottom: 0; }
        .muted { color: #64748b; font-style: italic; }
    </style>
</head>
<body>
    <div class="staging-banner" role="banner">
        <div>&#9888; STAGING PREVIEW — UNPUBLISHED / NOT INDEXED</div>
        <div class="staging-meta">{$typeLabel} #{$id} &middot; Expires {$escapedExpires}</div>
    </div>

    <main class="container">
        <div class="card">
            <div class="label">Entity Overview</div>
            <h1 class="header-title">{$escapedTitle}</h1>
            <div class="chips">
                <span class="chip chip-status">Status: {$escapedStatus}</span>
                <span class="chip">Editorial: <strong>{$escapedEditorialStatus}</strong></span>
                <span class="chip">Slug: <code>/{$escapedSlug}</code></span>
                <span class="chip">Robots: <code>{$escapedRobots}</code></span>
                {$focusChip}
            </div>
        </div>

        <div class="card">
            <div class="label">SEO &amp; SERP Metadata Preview</div>
            <div class="serp-box">
                <div class="serp-url">/{$escapedSlug}</div>
                <div class="serp-title">{$escapedMetaTitle}</div>
                <p class="serp-desc">{$escapedMetaDescription}</p>
            </div>
        </div>

        {$shortSection}

        <div class="card">
            <div class="label">Content Preview (Sanitized HTML)</div>
            <div class="prose">
                {$bodySection}
            </div>
        </div>
    </main>
</body>
</html>
HTML;

        return response($html, 200)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->header('Cache-Control', 'no-store, private');
    }
}
