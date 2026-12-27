<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StagingPreviewController;
use App\Models\BlogPost;
use App\Models\ContentRevision;
use App\Models\LegalPage;
use App\Models\Page;
use App\Models\SeoMetadata;
use App\Models\Tour;
use App\Models\WikiArticle;
use App\Models\WikiPillar;
use App\Services\Governance\ConfigAuditService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class AdminEditorialController extends Controller
{
    public const ENTITY_MAP = [
        'tour' => Tour::class,
        'blog_post' => BlogPost::class,
        'page' => Page::class,
        'wiki_article' => WikiArticle::class,
        'wiki_pillar' => WikiPillar::class,
        'legal_page' => LegalPage::class,
    ];

    public function __construct(
        protected ConfigAuditService $audit,
    ) {}

    public function updateSeoMeta(Request $request, string $type, int $id): RedirectResponse
    {
        $modelClass = self::ENTITY_MAP[$type] ?? abort(404);
        /** @var Model $entity */
        $entity = $modelClass::findOrFail($id);

        $validated = $request->validate([
            'focus_keyword' => ['nullable', 'string', 'max:190'],
            'secondary_keywords' => ['nullable', 'string', 'max:1000'],
            'search_intent' => ['nullable', Rule::in(['informational', 'commercial', 'transactional', 'navigational'])],
            'canonical_override' => ['nullable', 'string', 'max:500'],
            'robots_directive' => ['nullable', 'string', 'max:128'],
            'og_title' => ['nullable', 'string', 'max:255'],
            'og_description' => ['nullable', 'string', 'max:1000'],
            'og_image' => ['nullable', 'string', 'max:500'],
            'twitter_card' => ['nullable', Rule::in(['summary', 'summary_large_image'])],
            'schema_type_override' => ['nullable', 'string', 'max:64'],
            'schema_json_override' => ['nullable', 'string', 'max:25000'],
            'include_in_sitemap' => ['nullable', 'in:inherit,1,0'],
            'breadcrumb_label' => ['nullable', 'string', 'max:160'],
            'editorial_status' => ['required', Rule::in(['published', 'draft', 'in_review', 'approved', 'needs_revision'])],
            'review_notes' => ['nullable', 'string', 'max:1000'],
            'stale_after_days' => ['nullable', 'integer', 'min:30', 'max:1095'],
            'change_summary' => ['nullable', 'string', 'max:255'],
        ]);

        // Validate custom JSON-LD syntax AND Schema.org @context/@type structure if provided
        $customJson = trim((string) ($validated['schema_json_override'] ?? ''));
        if ($customJson !== '') {
            $decodedSchema = json_decode($customJson, true);
            if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decodedSchema)) {
                return back()->withInput()->withErrors(['schema_json_override' => 'Custom JSON-LD syntax error: '.json_last_error_msg()]);
            }
            if (empty($decodedSchema['@context']) || (empty($decodedSchema['@type']) && empty($decodedSchema['@graph']))) {
                return back()->withInput()->withErrors(['schema_json_override' => 'Custom JSON-LD must declare "@context" (e.g. https://schema.org) and either "@type" or "@graph".']);
            }
        }

        $sitemapOverride = match ($validated['include_in_sitemap'] ?? 'inherit') {
            '1' => true,
            '0' => false,
            default => null,
        };

        $secondary = collect(explode(',', (string) ($validated['secondary_keywords'] ?? '')))
            ->map(fn ($s) => trim($s))
            ->filter()
            ->values()
            ->all();

        $user = $request->user();
        $editorialStatus = $validated['editorial_status'];
        if (in_array($editorialStatus, ['approved', 'published'], true) && $user && method_exists($user, 'hasAnyPermission') && ! $user->hasAnyPermission(['content.publish', 'governance.approve', '*'])) {
            $editorialStatus = 'in_review';
        }

        $meta = SeoMetadata::firstOrNew([
            'entity_type' => $modelClass,
            'entity_id' => $entity->id,
        ]);

        $oldMeta = $meta->exists ? $meta->toArray() : null;

        // Preserve optional fields when omitted from the submitted form so existing overrides (e.g. og_image) are never wiped
        $fillPayload = [
            'focus_keyword' => ($validated['focus_keyword'] ?? null) ?: null,
            'secondary_keywords' => $secondary ?: null,
            'search_intent' => ($validated['search_intent'] ?? null) ?: null,
            'canonical_override' => ($validated['canonical_override'] ?? null) ?: null,
            'robots_directive' => ($validated['robots_directive'] ?? null) ?: null,
            'og_title' => ($validated['og_title'] ?? null) ?: null,
            'og_description' => ($validated['og_description'] ?? null) ?: null,
            'schema_json_override' => $customJson !== '' ? $customJson : null,
            'include_in_sitemap' => $sitemapOverride,
            'editorial_status' => $editorialStatus,
        ];
        foreach (['og_image', 'twitter_card', 'schema_type_override', 'breadcrumb_label', 'review_notes', 'stale_after_days'] as $optionalField) {
            if ($request->has($optionalField)) {
                $val = $validated[$optionalField] ?? null;
                $fillPayload[$optionalField] = ($val === '' || $val === null) ? null : $val;
            }
        }

        $meta->fill($fillPayload);

        if (in_array($editorialStatus, ['approved', 'published'], true)) {
            $meta->reviewed_by = $user?->id;
            $meta->reviewed_by_name = $user?->name;
            $meta->reviewed_at = now();
            $meta->approved_by = $user?->id;
            $meta->approved_at = now();
        }

        $meta->save();

        // Sync matching direct columns on BlogPost without wiping og_image when omitted from panel
        if ($entity instanceof BlogPost) {
            $blogSync = [
                'focus_keyword' => $meta->focus_keyword,
                'robots' => $meta->robots_directive,
                'canonical_url' => $meta->canonical_override,
                'og_title' => $meta->og_title,
                'og_desc' => $meta->og_description,
            ];
            if ($request->has('og_image')) {
                $blogSync['og_image'] = $meta->og_image;
            }
            $entity->update($blogSync);
        }

        if (method_exists($entity, 'recordRevision')) {
            $entity->refresh();
            $entity->recordRevision(
                ($validated['change_summary'] ?? null) ?: 'Updated SEO & Editorial Metadata',
                $editorialStatus
            );
        }

        $this->audit->log(
            section: 'editorial',
            action: 'updated',
            settingKey: "{$type}:{$entity->id}",
            oldValue: $oldMeta,
            newValue: $meta->toArray(),
            entityType: $modelClass,
            entityId: $entity->id,
            summary: "Updated SEO metadata & editorial status ({$editorialStatus}) on {$type} #{$entity->id}",
            actor: $user,
        );

        Cache::forget('site_home_cache');
        SitemapController::flushAllSitemapCaches();

        return back()->with('success', 'SEO, Schema & Editorial metadata saved with revision snapshot.');
    }

    public function resetSeoMeta(string $type, int $id): RedirectResponse
    {
        $modelClass = self::ENTITY_MAP[$type] ?? abort(404);
        $entity = $modelClass::findOrFail($id);

        $meta = SeoMetadata::where('entity_type', $modelClass)->where('entity_id', $entity->id)->first();
        if ($meta) {
            $old = $meta->toArray();
            $meta->update([
                'canonical_override' => null,
                'robots_directive' => null,
                'og_title' => null,
                'og_description' => null,
                'og_image' => null,
                'twitter_card' => null,
                'schema_type_override' => null,
                'schema_json_override' => null,
                'include_in_sitemap' => null,
            ]);

            if ($entity instanceof BlogPost) {
                $entity->update([
                    'robots' => null,
                    'canonical_url' => null,
                    'og_title' => null,
                    'og_desc' => null,
                    'og_image' => null,
                ]);
            }

            $this->audit->log(
                section: 'editorial',
                action: 'reset_to_default',
                settingKey: "{$type}:{$entity->id}",
                oldValue: $old,
                newValue: $meta->fresh()->toArray(),
                entityType: $modelClass,
                entityId: $entity->id,
                summary: "Reset item SEO overrides on {$type} #{$entity->id} to template/global defaults",
            );
        }

        SitemapController::flushAllSitemapCaches();

        return back()->with('success', 'Item SEO overrides cleared — now inheriting Content Type Template & Global Defaults.');
    }

    public function restoreRevision(Request $request, int $revisionId): RedirectResponse
    {
        $revision = ContentRevision::findOrFail($revisionId);
        $modelClass = $revision->entity_type;

        if (! in_array($modelClass, array_values(self::ENTITY_MAP), true) || ! class_exists($modelClass)) {
            abort(403, 'Revision entity type is not permitted for rollback.');
        }

        $actor = $request->user();
        $canPublish = $actor && (! method_exists($actor, 'hasAnyPermission') || $actor->hasAnyPermission(['content.publish', 'governance.approve', '*']));

        $entity = $modelClass::findOrFail($revision->entity_id);
        $snapshot = is_array($revision->snapshot) ? $revision->snapshot : [];
        $attrs = is_array($snapshot['attributes'] ?? null) ? $snapshot['attributes'] : [];

        // Record current state before rolling back so rollback itself is reversible
        if (method_exists($entity, 'recordRevision')) {
            $entity->recordRevision("Pre-rollback checkpoint before restoring v{$revision->version_number}");
        }

        $fillable = method_exists($entity, 'getFillable') ? $entity->getFillable() : [];
        $restorable = array_intersect_key($attrs, array_flip($fillable));

        // Decode raw JSON strings for array/json-cast attributes so forceFill() does not double-encode them
        foreach ($restorable as $attrKey => $attrVal) {
            if (is_string($attrVal) && method_exists($entity, 'hasCast') && $entity->hasCast($attrKey, ['array', 'json', 'object', 'collection'])) {
                $decoded = json_decode($attrVal, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $restorable[$attrKey] = $decoded;
                }
            }
        }

        if ($restorable !== []) {
            $entity->forceFill($restorable)->save();
        }

        if (is_array($snapshot['seo_meta'] ?? null) && $snapshot['seo_meta'] !== []) {
            $metaAttrs = collect($snapshot['seo_meta'])->except(['id', 'entity_type', 'entity_id', 'created_at', 'updated_at'])->all();
            if (! $canPublish && in_array($metaAttrs['editorial_status'] ?? null, ['approved', 'published'], true)) {
                $metaAttrs['editorial_status'] = 'in_review';
            }
            SeoMetadata::updateOrCreate(
                ['entity_type' => $modelClass, 'entity_id' => $entity->id],
                $metaAttrs
            );
        }

        $this->audit->log(
            section: 'editorial',
            action: 'rolled_back',
            settingKey: class_basename($modelClass).":{$entity->id}",
            oldValue: ['restored_version' => $revision->version_number],
            newValue: ['revision_id' => $revision->id],
            entityType: $modelClass,
            entityId: $entity->id,
            summary: "Rolled back {$modelClass} #{$entity->id} to Revision v{$revision->version_number}",
        );

        Cache::forget('site_home_cache');
        SitemapController::flushAllSitemapCaches();

        return back()->with('success', "Restored content & SEO state from Revision v{$revision->version_number}.");
    }

    /**
     * Compare a stored revision snapshot (attributes + SEO metadata) against the live entity state.
     */
    public function revisionDiff(int $revisionId): JsonResponse
    {
        $revision = ContentRevision::findOrFail($revisionId);
        $modelClass = $revision->entity_type;

        if (! in_array($modelClass, array_values(self::ENTITY_MAP), true) || ! class_exists($modelClass)) {
            abort(403, 'Revision entity type is not permitted for diff inspection.');
        }

        $entity = $modelClass::findOrFail($revision->entity_id);
        $currentSeoMeta = SeoMetadata::where('entity_type', $modelClass)
            ->where('entity_id', $entity->id)
            ->first();

        $snapshot = is_array($revision->snapshot) ? $revision->snapshot : [];
        $revAttrs = is_array($snapshot['attributes'] ?? null) ? $snapshot['attributes'] : [];
        $revSeo = is_array($snapshot['seo_meta'] ?? null) ? $snapshot['seo_meta'] : [];

        $curAttrs = $entity->getAttributes();
        $curSeo = $currentSeoMeta ? $currentSeoMeta->toArray() : [];

        $ignoredAttrKeys = ['id', 'created_at', 'updated_at', 'deleted_at'];
        $ignoredSeoKeys = ['id', 'entity_type', 'entity_id', 'created_at', 'updated_at'];

        $diffs = [];

        $attrKeys = array_values(array_diff(
            array_unique(array_merge(array_keys($revAttrs), array_keys($curAttrs))),
            $ignoredAttrKeys
        ));

        foreach ($attrKeys as $key) {
            $revVal = $revAttrs[$key] ?? null;
            $curVal = $curAttrs[$key] ?? null;

            $diffs[] = [
                'field' => (string) $key,
                'revision_value' => $revVal,
                'current_value' => $curVal,
                'changed' => $this->diffValuesDiffer($revVal, $curVal),
            ];
        }

        $seoKeys = array_values(array_diff(
            array_unique(array_merge(array_keys($revSeo), array_keys($curSeo))),
            $ignoredSeoKeys
        ));

        foreach ($seoKeys as $key) {
            $revVal = $revSeo[$key] ?? null;
            $curVal = $curSeo[$key] ?? null;

            $diffs[] = [
                'field' => 'seo_meta.'.$key,
                'revision_value' => $revVal,
                'current_value' => $curVal,
                'changed' => $this->diffValuesDiffer($revVal, $curVal),
            ];
        }

        return response()->json([
            'success' => true,
            'revision_id' => $revision->id,
            'version_number' => $revision->version_number,
            'entity_type' => $revision->entity_type,
            'entity_id' => $revision->entity_id,
            'diffs' => $diffs,
        ]);
    }

    /**
     * Issue a signed 120-minute staging preview URL for supported CMS content types.
     */
    public function previewLink(Request $request, string $type, int $id): JsonResponse|RedirectResponse
    {
        if (! array_key_exists($type, StagingPreviewController::PREVIEW_ENTITY_MAP)) {
            abort(404, 'Unsupported staging preview entity type.');
        }

        $modelClass = StagingPreviewController::PREVIEW_ENTITY_MAP[$type];
        $entity = $modelClass::findOrFail($id);

        $ttlMinutes = 120;
        $url = StagingPreviewController::generateSignedUrl($type, (int) $entity->id, $ttlMinutes);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'preview_url' => $url,
                'expires_in_minutes' => $ttlMinutes,
            ]);
        }

        return redirect()->to($url);
    }

    /**
     * Normalize revision and live values before determining whether a field changed.
     */
    private function diffValuesDiffer(mixed $revisionValue, mixed $currentValue): bool
    {
        $normRev = $this->normalizeComparableValue($revisionValue);
        $normCur = $this->normalizeComparableValue($currentValue);

        return $normRev !== $normCur;
    }

    private function normalizeComparableValue(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed !== '' && ($trimmed[0] === '[' || $trimmed[0] === '{')) {
                $decoded = json_decode($trimmed, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    return json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                }
            }

            return $value;
        }

        if (is_array($value) || is_object($value)) {
            return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        return (string) $value;
    }
}
