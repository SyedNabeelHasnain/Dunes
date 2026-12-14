<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Language;
use App\Models\Tour;
use App\Models\TourGlanceBadge;
use App\Services\Governance\ConfigAuditService;
use App\Services\SettingsService;
use App\Traits\NormalizesLocalizedInputs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminTourBadgeController extends Controller
{
    use NormalizesLocalizedInputs;

    public function index()
    {
        $badges = TourGlanceBadge::orderBy('priority', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $tours = Tour::orderBy('priority', 'asc')
            ->orderBy('id', 'asc')
            ->get(['id', 'name', 'slug', 'status']);

        $languages = Language::getActive();
        $colorThemes = TourGlanceBadge::COLOR_THEMES;
        $iconOptions = TourGlanceBadge::ICON_OPTIONS;
        $licenseNumber = app(SettingsService::class)->get('company_license_number', '1430583') ?: '1430583';

        return view('admin.tour-badges.index', compact(
            'badges',
            'tours',
            'languages',
            'colorThemes',
            'iconOptions',
            'licenseNumber'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $rules = $this->baseValidationRules();
        $validated = $request->validate($rules);

        $normalized = $this->normalizeLocalizedData(
            ['label' => $request->input('label')],
            ['label']
        );

        $enLabel = $this->extractSlugSource($normalized['label'] ?? '', 'trust-badge');
        $rawSlug = trim((string) ($validated['slug'] ?? ''));
        $slug = $this->generateUniqueSlug($rawSlug !== '' ? $rawSlug : $enLabel);

        $scope = (string) $validated['scope'];
        $tourIds = $scope === 'specific_tours'
            ? array_values(array_unique(array_map('intval', $validated['tour_ids'] ?? [])))
            : null;

        $badge = TourGlanceBadge::create([
            'slug' => $slug,
            'label' => $normalized['label'],
            'icon' => (string) $validated['icon'],
            'color_theme' => (string) $validated['color_theme'],
            'scope' => $scope,
            'tour_ids' => $tourIds,
            'priority' => (int) $validated['priority'],
            'status' => (string) $validated['status'],
        ]);

        app(ConfigAuditService::class)->log(
            section: 'tours',
            action: 'created',
            settingKey: 'tour_glance_badge:'.$badge->slug,
            oldValue: null,
            newValue: $badge->toArray(),
            entityType: TourGlanceBadge::class,
            entityId: (int) $badge->id,
            summary: 'Created Glance Trust Badge: '.$badge->resolvedLabel('en')
        );

        return redirect()->route('admin.tour-badges.index')
            ->with('success', 'Trust badge "'.$badge->resolvedLabel('en').'" created successfully.');
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $badge = TourGlanceBadge::findOrFail($id);
        $before = $badge->toArray();

        $rules = $this->baseValidationRules($badge->id);
        $validated = $request->validate($rules);

        $normalized = $this->normalizeLocalizedData(
            ['label' => $request->input('label')],
            ['label'],
            $badge
        );

        $enLabel = $this->extractSlugSource($normalized['label'] ?? '', $badge->slug);
        $rawSlug = trim((string) ($validated['slug'] ?? ''));
        $slug = $this->generateUniqueSlug($rawSlug !== '' ? $rawSlug : $enLabel, $badge->id);

        $scope = (string) $validated['scope'];
        $tourIds = $scope === 'specific_tours'
            ? array_values(array_unique(array_map('intval', $validated['tour_ids'] ?? [])))
            : null;

        $badge->update([
            'slug' => $slug,
            'label' => $normalized['label'],
            'icon' => (string) $validated['icon'],
            'color_theme' => (string) $validated['color_theme'],
            'scope' => $scope,
            'tour_ids' => $tourIds,
            'priority' => (int) $validated['priority'],
            'status' => (string) $validated['status'],
        ]);

        app(ConfigAuditService::class)->log(
            section: 'tours',
            action: 'updated',
            settingKey: 'tour_glance_badge:'.$badge->slug,
            oldValue: $before,
            newValue: $badge->fresh()?->toArray(),
            entityType: TourGlanceBadge::class,
            entityId: (int) $badge->id,
            summary: 'Updated Glance Trust Badge: '.$badge->resolvedLabel('en')
        );

        return redirect()->route('admin.tour-badges.index')
            ->with('success', 'Trust badge "'.$badge->resolvedLabel('en').'" updated successfully.');
    }

    public function destroy(string $id): RedirectResponse
    {
        $badge = TourGlanceBadge::findOrFail($id);
        $before = $badge->toArray();
        $title = $badge->resolvedLabel('en') ?: $badge->slug;

        $badge->delete();

        app(ConfigAuditService::class)->log(
            section: 'tours',
            action: 'deleted',
            settingKey: 'tour_glance_badge:'.$before['slug'],
            oldValue: $before,
            newValue: null,
            entityType: TourGlanceBadge::class,
            entityId: (int) $before['id'],
            summary: 'Deleted Glance Trust Badge: '.$title
        );

        return redirect()->route('admin.tour-badges.index')
            ->with('success', 'Trust badge "'.$title.'" deleted.');
    }

    public function toggleStatus(string $id): JsonResponse
    {
        $badge = TourGlanceBadge::findOrFail($id);
        $oldStatus = (string) $badge->status;
        $badge->status = $badge->status === 'active' ? 'inactive' : 'active';
        $badge->save();

        app(ConfigAuditService::class)->log(
            section: 'tours',
            action: 'updated',
            settingKey: 'tour_glance_badge:'.$badge->slug.'.status',
            oldValue: $oldStatus,
            newValue: $badge->status,
            entityType: TourGlanceBadge::class,
            entityId: (int) $badge->id,
            summary: 'Toggled Glance Trust Badge "'.$badge->resolvedLabel('en').'" to '.$badge->status
        );

        return response()->json([
            'success' => true,
            'status' => $badge->status,
            'message' => 'Badge status updated to '.ucfirst($badge->status).'.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function baseValidationRules(?int $ignoreId = null): array
    {
        $isLocalizedArray = is_array(request()->input('label'));

        $rules = [
            'slug' => [
                'nullable',
                'string',
                'max:100',
                'regex:/^[a-z0-9-]+$/',
                Rule::unique('tour_glance_badges', 'slug')->ignore($ignoreId),
            ],
            'icon' => ['required', 'string', 'max:80', 'regex:/^bi-[a-z0-9-]+$/'],
            'color_theme' => ['required', 'string', Rule::in(array_keys(TourGlanceBadge::COLOR_THEMES))],
            'scope' => ['required', 'string', 'in:all,specific_tours'],
            'tour_ids' => ['nullable', 'required_if:scope,specific_tours', 'array'],
            'tour_ids.*' => ['integer', 'exists:tours,id'],
            'priority' => ['required', 'integer', 'min:0', 'max:999'],
            'status' => ['required', 'string', 'in:active,inactive'],
        ];

        if ($isLocalizedArray) {
            $rules['label'] = ['required', 'array'];
            $rules['label.en'] = ['required', 'string', 'max:120'];
            $rules['label.*'] = ['nullable', 'string', 'max:120'];
        } else {
            $rules['label'] = ['required', 'string', 'max:120'];
        }

        return $rules;
    }

    protected function generateUniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source);
        if ($base === '') {
            $base = 'trust-badge';
        }
        $base = Str::limit($base, 90, '');
        $candidate = $base;
        $counter = 2;

        while (TourGlanceBadge::where('slug', $candidate)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()) {
            $candidate = $base.'-'.$counter;
            $counter++;
        }

        return $candidate;
    }
}
