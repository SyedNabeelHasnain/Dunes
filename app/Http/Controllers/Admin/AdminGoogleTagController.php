<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GoogleTag;
use App\Services\Governance\ConfigAuditService;
use App\Services\GoogleTagManagerService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminGoogleTagController extends Controller
{
    public function __construct(
        protected GoogleTagManagerService $tagManager,
        protected ConfigAuditService $audit,
    ) {}

    /**
     * Authorize Google Tag CRUD operations using the same RBAC boundary as tracking settings.
     */
    protected function authorizeManage(Request $request): void
    {
        $actor = $request->user();
        if ($actor && method_exists($actor, 'hasAnyPermission') && ! $actor->hasAnyPermission(['security.manage', 'seo.manage', '*'])) {
            abort(403, 'Insufficient permissions to manage Google Tags.');
        }
    }

    /**
     * Create a new managed Google Tag (AW-, G-, GT-, or GTM-).
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        $validated = $this->validateTagRequest($request);
        $actorId = $request->user()?->id;

        $tag = DB::transaction(function () use ($validated, $actorId): GoogleTag {
            if ($validated['is_primary'] && $validated['tag_type'] !== GoogleTag::TYPE_GTM) {
                GoogleTag::query()->where('is_primary', true)->update(['is_primary' => false]);
            }

            return GoogleTag::create(array_merge($validated, [
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ]));
        });

        $this->audit->log(
            section: 'tracking',
            action: 'created',
            settingKey: 'google_tag:'.$tag->tag_id,
            oldValue: null,
            newValue: json_encode($tag->only(['name', 'tag_id', 'tag_type', 'loader_endpoint', 'injection_mode', 'is_primary', 'is_active'])),
            entityType: GoogleTag::class,
            entityId: $tag->id,
            summary: "Added Google Tag {$tag->tag_id} ({$tag->name})",
            actor: $request->user(),
        );

        $this->syncAndFlush();

        return redirect()
            ->route('admin.settings.google')
            ->with('success', "Google Tag {$tag->tag_id} added and activated cleanly.")
            ->header('X-LiteSpeed-Purge', '*');
    }

    /**
     * Update an existing managed Google Tag.
     */
    public function update(Request $request, GoogleTag $googleTag): RedirectResponse
    {
        $this->authorizeManage($request);

        $validated = $this->validateTagRequest($request, $googleTag->id);
        $before = $googleTag->only(['name', 'tag_id', 'tag_type', 'loader_endpoint', 'injection_mode', 'enhanced_conversions', 'send_page_view', 'is_primary', 'is_active', 'sort_order', 'notes']);

        DB::transaction(function () use ($googleTag, $validated, $request): void {
            if ($validated['is_primary'] && $validated['tag_type'] !== GoogleTag::TYPE_GTM) {
                GoogleTag::query()
                    ->where('id', '!=', $googleTag->id)
                    ->where('is_primary', true)
                    ->update(['is_primary' => false]);
            }

            $googleTag->update(array_merge($validated, [
                'updated_by' => $request->user()?->id,
            ]));
        });

        $after = $googleTag->fresh()->only(array_keys($before));
        $this->audit->log(
            section: 'tracking',
            action: 'updated',
            settingKey: 'google_tag:'.$googleTag->tag_id,
            oldValue: json_encode($before),
            newValue: json_encode($after),
            entityType: GoogleTag::class,
            entityId: $googleTag->id,
            summary: "Updated Google Tag {$googleTag->tag_id}",
            actor: $request->user(),
        );

        $this->syncAndFlush();

        return redirect()
            ->route('admin.settings.google')
            ->with('success', "Google Tag {$googleTag->tag_id} updated.")
            ->header('X-LiteSpeed-Purge', '*');
    }

    /**
     * Toggle active/paused status on a Google Tag.
     */
    public function toggle(Request $request, GoogleTag $googleTag): RedirectResponse
    {
        $this->authorizeManage($request);

        $oldActive = (bool) $googleTag->is_active;
        $googleTag->update([
            'is_active' => ! $oldActive,
            'updated_by' => $request->user()?->id,
        ]);

        $state = $googleTag->is_active ? 'activated' : 'paused';
        $this->audit->log(
            section: 'tracking',
            action: 'updated',
            settingKey: 'google_tag:'.$googleTag->tag_id,
            oldValue: $oldActive ? 'active' : 'paused',
            newValue: $state,
            entityType: GoogleTag::class,
            entityId: $googleTag->id,
            summary: "Google Tag {$googleTag->tag_id} {$state}",
            actor: $request->user(),
        );

        $this->syncAndFlush();

        return redirect()
            ->route('admin.settings.google')
            ->with('success', "Google Tag {$googleTag->tag_id} {$state}.")
            ->header('X-LiteSpeed-Purge', '*');
    }

    /**
     * Mark a non-GTM Google Tag as the primary <head> loader script.
     */
    public function setPrimary(Request $request, GoogleTag $googleTag): RedirectResponse
    {
        $this->authorizeManage($request);

        if ($googleTag->tag_type === GoogleTag::TYPE_GTM) {
            return redirect()
                ->route('admin.settings.google')
                ->with('error', 'GTM containers load independently and cannot replace the primary gtag/AW loader.');
        }

        DB::transaction(function () use ($googleTag, $request): void {
            GoogleTag::query()->where('is_primary', true)->update(['is_primary' => false]);
            $googleTag->update([
                'is_primary' => true,
                'is_active' => true,
                'updated_by' => $request->user()?->id,
            ]);
        });

        $this->audit->log(
            section: 'tracking',
            action: 'updated',
            settingKey: 'google_tag:'.$googleTag->tag_id,
            oldValue: 'secondary',
            newValue: 'primary',
            entityType: GoogleTag::class,
            entityId: $googleTag->id,
            summary: "Set {$googleTag->tag_id} as Primary Google Tag loader",
            actor: $request->user(),
        );

        $this->syncAndFlush();

        return redirect()
            ->route('admin.settings.google')
            ->with('success', "{$googleTag->tag_id} is now the Primary <head> Google Tag loader.")
            ->header('X-LiteSpeed-Purge', '*');
    }

    /**
     * Delete a managed Google Tag.
     */
    public function destroy(Request $request, GoogleTag $googleTag): RedirectResponse
    {
        $this->authorizeManage($request);

        $snapshot = $googleTag->only(['id', 'name', 'tag_id', 'tag_type']);
        $wasPrimary = (bool) $googleTag->is_primary;

        DB::transaction(function () use ($googleTag, $wasPrimary): void {
            $googleTag->delete();

            if ($wasPrimary) {
                $replacement = GoogleTag::query()
                    ->where('tag_type', '!=', GoogleTag::TYPE_GTM)
                    ->active()
                    ->ordered()
                    ->first();

                if ($replacement) {
                    $replacement->update(['is_primary' => true]);
                }
            }
        });

        $this->audit->log(
            section: 'tracking',
            action: 'deleted',
            settingKey: 'google_tag:'.$snapshot['tag_id'],
            oldValue: json_encode($snapshot),
            newValue: null,
            entityType: GoogleTag::class,
            entityId: $snapshot['id'],
            summary: "Deleted Google Tag {$snapshot['tag_id']}",
            actor: $request->user(),
        );

        $this->syncAndFlush();

        return redirect()
            ->route('admin.settings.google')
            ->with('success', "Google Tag {$snapshot['tag_id']} removed.")
            ->header('X-LiteSpeed-Purge', '*');
    }

    /**
     * Safely parse a pasted Google Tag or Event Snippet and return ONLY validated identifiers.
     */
    public function parseSnippet(Request $request): JsonResponse
    {
        $this->authorizeManage($request);

        $validated = $request->validate([
            'snippet' => ['required', 'string', 'max:8000'],
        ]);

        $parsed = $this->tagManager->parseGoogleSnippet($validated['snippet']);

        return response()->json($parsed, ($parsed['found'] ?? false) ? 200 : 422);
    }

    protected function validateTagRequest(Request $request, ?int $ignoreId = null): array
    {
        $expectedType = (string) $request->input('tag_type', '');
        $normalizedTagId = GoogleTag::normalizeTagId((string) $request->input('tag_id', ''), $expectedType ?: null);
        $inferredType = GoogleTag::isValidTagId($normalizedTagId) ? GoogleTag::inferTagType($normalizedTagId) : $expectedType;

        $request->merge([
            'tag_id' => $normalizedTagId,
            'tag_type' => $inferredType ?: GoogleTag::TYPE_ADS,
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'tag_id' => [
                'required',
                'string',
                'max:40',
                'regex:/^(AW-\d{6,15}|G-[A-Z0-9]{6,16}|GT-[A-Z0-9]{6,16}|GTM-[A-Z0-9]{5,14})$/',
                Rule::unique('google_tags', 'tag_id')->ignore($ignoreId),
            ],
            'tag_type' => ['required', 'string', 'in:ads,ga4,google_tag,gtm'],
            'loader_endpoint' => ['required', 'string', 'in:gtag,gtm'],
            'injection_mode' => ['required', 'string', 'in:head_async,deferred_idle'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [
            'tag_id.regex' => 'Tag ID must be a valid Google Ads (AW-...), GA4 (G-...), Google Tag (GT-...), or Tag Manager (GTM-...) ID.',
            'tag_id.unique' => 'This Google Tag ID is already registered in your Tag Manager list.',
        ]);

        $validated['loader_endpoint'] = $validated['tag_type'] === GoogleTag::TYPE_GTM
            ? GoogleTag::LOADER_GTM
            : $validated['loader_endpoint'];
        $validated['enhanced_conversions'] = $request->boolean('enhanced_conversions');
        $validated['send_page_view'] = $request->boolean('send_page_view');
        $validated['is_primary'] = $validated['tag_type'] !== GoogleTag::TYPE_GTM && $request->boolean('is_primary');
        $validated['is_active'] = $request->boolean('is_active', true);
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 10);

        return $validated;
    }

    protected function syncAndFlush(): void
    {
        $this->tagManager->syncLegacySettingsFromTags();
        Cache::forget('site_home_cache');
        app(SettingsService::class)->clearCache();
    }
}
