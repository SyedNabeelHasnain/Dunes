<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\SettingsService;
use App\Services\Translation\Drivers\DeepLTranslationDriver;
use App\Services\Translation\Drivers\GoogleTranslationDriver;
use App\Services\Translation\TranslationManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\View\View;

class AdminTranslationSettingController extends Controller
{
    protected TranslationManager $manager;

    public function __construct(TranslationManager $manager)
    {
        $this->manager = $manager;
    }

    /**
     * Show Translation Services Configuration UI.
     */
    public function index(): View
    {
        $svc = app(SettingsService::class);
        $settings = [
            'translation_active_service' => $svc->get('translation_active_service', 'none'),
            'deepl_auth_key' => $svc->get('deepl_auth_key', ''),
            'deepl_endpoint_type' => $svc->get('deepl_endpoint_type', 'free'),
            'google_translate_api_key' => $svc->get('google_translate_api_key', ''),
            'translation_require_review' => $svc->get('translation_require_review', '1'),
        ];

        $activeService = strtolower(trim((string) ($settings['translation_active_service'] ?? 'none')));
        $pendingDrafts = \Illuminate\Support\Facades\Schema::hasTable('content_translation_drafts')
            ? \App\Models\ContentTranslationDraft::where('status', 'pending_review')->latest('id')->limit(100)->get()
            : collect();

        return view('admin.settings.translations', compact('settings', 'activeService', 'pendingDrafts'));
    }

    /**
     * Promote a staged machine-translation draft to live entity columns after human review.
     */
    public function approveDraft(int $id): RedirectResponse
    {
        $draft = \App\Models\ContentTranslationDraft::findOrFail($id);
        $modelClass = $draft->entity_type;

        if (! class_exists($modelClass) || ! is_subclass_of($modelClass, \Illuminate\Database\Eloquent\Model::class)) {
            return back()->with('error', 'Unsupported entity type for translation draft.');
        }

        $record = $modelClass::find($draft->entity_id);
        if (! $record || ! method_exists($record, 'setTranslation')) {
            return back()->with('error', 'Target entity no longer exists or is not translatable.');
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($draft, $record): void {
            $record->setTranslation($draft->attribute, $draft->locale, $draft->translated_text);
            $record->save();

            $draft->update([
                'status' => 'approved',
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
            ]);

            app(\App\Services\Governance\ConfigAuditService::class)->log(
                section: 'translations',
                action: 'approve_draft',
                entityType: $draft->entity_type,
                entityId: $draft->entity_id,
                summary: "Approved {$draft->locale} translation draft #{$draft->id} for {$draft->attribute}"
            );
        });

        \App\Http\Controllers\SitemapController::flushAllSitemapCaches();
        \Illuminate\Support\Facades\Cache::forget('site_tours_header_cache');

        return back()->with('success', "Translation draft #{$draft->id} ({$draft->locale}: {$draft->attribute}) published.");
    }

    /**
     * Reject a staged machine-translation draft without modifying live content.
     */
    public function rejectDraft(int $id): RedirectResponse
    {
        $draft = \App\Models\ContentTranslationDraft::findOrFail($id);
        $draft->update([
            'status' => 'rejected',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        app(\App\Services\Governance\ConfigAuditService::class)->log(
            section: 'translations',
            action: 'reject_draft',
            entityType: $draft->entity_type,
            entityId: $draft->entity_id,
            summary: "Rejected {$draft->locale} translation draft #{$draft->id} for {$draft->attribute}"
        );

        return back()->with('success', "Translation draft #{$draft->id} rejected.");
    }

    /**
     * Update Translation Services Configuration.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'translation_active_service' => 'required|in:none,deepl,google',
            'deepl_auth_key' => 'nullable|string|max:255',
            'deepl_endpoint_type' => 'nullable|in:free,pro',
            'google_translate_api_key' => 'nullable|string|max:255',
            'translation_require_review' => 'nullable|boolean',
        ]);

        $validated['translation_require_review'] = $request->boolean('translation_require_review') ? '1' : '0';

        $svc = app(SettingsService::class);
        $audit = app(\App\Services\Governance\ConfigAuditService::class);

        \Illuminate\Support\Facades\DB::transaction(function () use ($validated, $request, $svc, $audit): void {
            foreach ($validated as $key => $value) {
                $normalized = trim((string) ($value ?? ''));
                $oldVal = $svc->get($key, '');

                // Preserve existing stored API keys when masked password inputs are submitted blank
                if ($normalized === '' && in_array($key, ['deepl_auth_key', 'google_translate_api_key'], true) && $oldVal !== '' && ! $request->boolean('clear_'.$key)) {
                    continue;
                }

                Setting::updateOrCreate(
                    ['setting_key' => $key],
                    ['setting_value' => $normalized]
                );

                if ((string) $oldVal !== $normalized) {
                    $audit->log(
                        section: 'translations',
                        action: 'update',
                        settingKey: $key,
                        oldValue: $oldVal,
                        newValue: $normalized,
                        summary: "Updated translation setting '{$key}'"
                    );
                }
            }
        });

        $this->manager->clearCache();
        $svc->clearCache();

        return redirect()->route('admin.settings.translations')
            ->with('success', 'Translation service settings updated successfully.');
    }

    /**
     * Test connection to a specific translation driver.
     */
    public function testConnection(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'driver' => 'required|string|in:deepl,google',
            'auth_key' => 'nullable|string',
            'endpoint_type' => 'nullable|string',
            'api_key' => 'nullable|string',
        ]);

        $driverName = $validated['driver'];

        try {
            $svc = app(SettingsService::class);
            // Instantiate driver directly with provided test keys or decrypted from database
            if ($driverName === 'deepl') {
                $authKey = ! empty($validated['auth_key'])
                    ? $validated['auth_key']
                    : (string) ($svc->get('deepl_auth_key', '') ?? '');
                $endpointType = ! empty($validated['endpoint_type'])
                    ? $validated['endpoint_type']
                    : (string) ($svc->get('deepl_endpoint_type', 'free') ?? 'free');

                $driver = new DeepLTranslationDriver($authKey, $endpointType);
            } else {
                $apiKey = ! empty($validated['api_key'])
                    ? $validated['api_key']
                    : (string) ($svc->get('google_translate_api_key', '') ?? '');

                $driver = new GoogleTranslationDriver($apiKey);
            }

            $result = $driver->testConnection();

            return response()->json($result);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Connection test error: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Trigger catalog translation via Artisan command.
     */
    public function translateCatalog(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'force' => 'nullable|boolean',
            'locale' => 'nullable|string|max:10',
            'model' => 'nullable|string|max:50',
        ]);

        try {
            $params = [];
            if (! empty($validated['force'])) {
                $params['--force'] = true;
            }
            if (! empty($validated['locale'])) {
                $params['--locale'] = $validated['locale'];
            }
            if (! empty($validated['model'])) {
                $params['--model'] = $validated['model'];
            }

            Artisan::call('app:translate-catalog', $params);
            $output = Artisan::output();

            return response()->json([
                'success' => true,
                'message' => 'Global catalog translation executed successfully.',
                'output' => $output,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Catalog translation error: '.$e->getMessage(),
            ], 500);
        }
    }
}
