<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\User;
use App\Models\WhatsappAutomationRule;
use App\Models\WhatsappBusinessAccount;
use App\Models\WhatsappCloudTemplate;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Services\Governance\ConfigAuditService;
use App\Services\NotificationManagementService;
use App\Services\SettingsService;
use App\Services\WhatsApp\WhatsappAutomationService;
use App\Services\WhatsApp\WhatsappCloudApiService;
use App\Support\SchemaCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Universal Multi-Company Meta WhatsApp Business Cloud API (v25.0) Hub Controller.
 *
 * Manages:
 *  - Multi-account WABA / Phone Number / Encrypted Credentials CRUD & Live Health Checks
 *  - Meta Graph API Message Template Sync, Builder & Approval Submission
 *  - Inbound Auto-Responder & Outbound Lifecycle Automation Rules CRUD
 *  - Two-Way Live Cloud Inbox, 24h/72h Window Tracking, Opt-Out Compliance & Direct Messaging
 */
class AdminWhatsappCloudController extends Controller
{
    private const VALID_TABS = ['inbox', 'accounts', 'templates', 'automations', 'logs'];

    public function __construct(
        protected WhatsappCloudApiService $api,
        protected WhatsappAutomationService $automation,
        protected ConfigAuditService $audit,
        protected SettingsService $settings,
    ) {}

    /**
     * Render the unified 5-tab WhatsApp Business Cloud API Hub.
     */
    public function index(Request $request)
    {
        $tablesReady = SchemaCache::hasTable('whatsapp_business_accounts')
            && SchemaCache::hasTable('whatsapp_cloud_templates')
            && SchemaCache::hasTable('whatsapp_automation_rules')
            && SchemaCache::hasTable('whatsapp_conversations')
            && SchemaCache::hasTable('whatsapp_messages');

        $actor = Auth::user();
        $canManageAccounts = $this->userCan($actor, ['security.manage']);
        $canManageAutomations = $this->userCan($actor, ['crm.manage', 'security.manage']);
        $canSendMessages = $this->userCan($actor, ['crm.manage', 'bookings.manage']);

        if (! $tablesReady) {
            return view('admin.whatsapp.cloud-hub', [
                'tablesReady' => false,
                'activeTab' => 'accounts',
                'accounts' => collect(),
                'templates' => collect(),
                'templatesCatalog' => [],
                'approvedTemplates' => collect(),
                'rules' => collect(),
                'conversations' => collect(),
                'activeConversation' => null,
                'activeMessages' => collect(),
                'recentMessages' => collect(),
                'accountVerifyTokens' => [],
                'stats' => [
                    'active_accounts' => 0,
                    'total_sent' => 0,
                    'total_received' => 0,
                    'approved_templates' => 0,
                    'active_rules' => 0,
                    'unread_conversations' => 0,
                    'open_service_windows' => 0,
                ],
                'canManageAccounts' => $canManageAccounts,
                'canManageAutomations' => $canManageAutomations,
                'canSendMessages' => $canSendMessages,
                'composePrefill' => [],
                'unifiedWebhookUrl' => $this->unifiedWebhookUrl(),
                'triggerLabels' => WhatsappAutomationRule::ALL_TRIGGERS,
                'supportedVersions' => WhatsappBusinessAccount::SUPPORTED_GRAPH_VERSIONS,
                'defaultCompanyLabel' => (string) ($this->settings->get('site_name', config('app.name', 'Our Company')) ?: 'Our Company'),
            ]);
        }

        $accounts = WhatsappBusinessAccount::query()
            ->withCount(['templates', 'automationRules', 'conversations', 'messages'])
            ->orderByDesc('is_default')
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->get();

        $defaultTab = ($accounts->isEmpty() && $canManageAccounts) ? 'accounts' : 'inbox';
        $requestedTab = (string) $request->query('tab', $defaultTab);
        $activeTab = in_array($requestedTab, self::VALID_TABS, true) ? $requestedTab : $defaultTab;

        // Only expose copyable Webhook Verify Token to users explicitly granted `security.manage`.
        // Raw Access Token & Meta App Secret are NEVER passed to Blade under any role.
        $accountVerifyTokens = [];
        if ($canManageAccounts) {
            foreach ($accounts as $acc) {
                $accountVerifyTokens[$acc->id] = $acc->getWebhookVerifyToken() ?? '';
            }
        }

        $templates = WhatsappCloudTemplate::query()
            ->with('account:id,name,company_label')
            ->orderByRaw("CASE WHEN status = 'APPROVED' THEN 0 WHEN status = 'PENDING' THEN 1 ELSE 2 END")
            ->orderBy('name')
            ->get();

        $approvedTemplates = $templates->filter(fn (WhatsappCloudTemplate $t) => $t->isApproved() && $t->is_active)->values();

        $templatesCatalog = $templates->mapWithKeys(fn (WhatsappCloudTemplate $t): array => [
            (string) $t->id => [
                'id' => (int) $t->id,
                'name' => (string) $t->name,
                'language' => (string) $t->language,
                'status' => (string) $t->status,
                'category' => (string) $t->category,
                'header_format' => (string) $t->header_format,
                'body_text' => (string) $t->body_text,
                'indices' => $t->bodyVariableIndices(),
            ],
        ])->all();

        $rules = WhatsappAutomationRule::query()
            ->with(['account:id,name', 'template:id,name,language,status,header_format'])
            ->orderBy('direction')
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        // Filter conversations for Two-Way Inbox
        $convQuery = WhatsappConversation::query()
            ->with(['account:id,name,display_phone_number', 'inquiry:id,ref_code,tour_name', 'booking:id,reference,tour_name,status'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id');

        if ($request->filled('account_id')) {
            $convQuery->where('account_id', (int) $request->query('account_id'));
        }
        $convStatus = (string) $request->query('status', 'all');
        if (in_array($convStatus, ['open', 'pending', 'resolved', 'archived'], true)) {
            $convQuery->where('status', $convStatus);
        }
        if ($request->filled('search')) {
            $needle = trim((string) $request->query('search'));
            $convQuery->where(function ($q) use ($needle): void {
                $q->where('customer_name', 'like', "%{$needle}%")
                    ->orWhere('customer_phone', 'like', "%{$needle}%")
                    ->orWhere('wa_id', 'like', "%{$needle}%")
                    ->orWhere('last_message_preview', 'like', "%{$needle}%");
            });
        }

        $conversations = $convQuery->limit(60)->get();

        $activeConversation = null;
        $activeMessages = collect();
        $selectedConvId = (int) $request->query('conversation_id', 0);
        if ($selectedConvId > 0) {
            $activeConversation = WhatsappConversation::with(['account', 'inquiry', 'booking'])->find($selectedConvId);
        } elseif ($conversations->isNotEmpty() && ! $request->filled('compose_phone')) {
            $activeConversation = $conversations->first();
        }

        if ($activeConversation) {
            if ($activeConversation->unread_count > 0 && $canSendMessages) {
                $activeConversation->update(['unread_count' => 0]);
                Cache::forget('admin_sidebar_counts');
            }
            $activeMessages = WhatsappMessage::query()
                ->where('conversation_id', $activeConversation->id)
                ->orderBy('id')
                ->limit(120)
                ->get();
        }

        $recentMessages = WhatsappMessage::query()
            ->with(['account:id,name', 'conversation:id,customer_name,customer_phone', 'automationRule:id,name'])
            ->latest('id')
            ->limit(60)
            ->get();

        $stats = [
            'active_accounts' => $accounts->where('is_active', true)->count(),
            'total_sent' => (int) $accounts->sum('total_messages_sent'),
            'total_received' => (int) $accounts->sum('total_messages_received'),
            'approved_templates' => $templates->where('status', 'APPROVED')->count(),
            'active_rules' => $rules->where('is_active', true)->count(),
            'unread_conversations' => (int) WhatsappConversation::where('unread_count', '>', 0)->count(),
            'open_service_windows' => (int) WhatsappConversation::where('service_window_expires_at', '>', now())->count(),
        ];

        $composePrefill = [
            'phone' => trim((string) $request->query('compose_phone', '')),
            'name' => trim((string) $request->query('compose_name', '')),
            'booking_id' => $request->filled('booking_id') ? (int) $request->query('booking_id') : null,
            'inquiry_id' => $request->filled('inquiry_id') ? (int) $request->query('inquiry_id') : null,
        ];

        return view('admin.whatsapp.cloud-hub', [
            'tablesReady' => true,
            'activeTab' => $activeTab,
            'accounts' => $accounts,
            'templates' => $templates,
            'templatesCatalog' => $templatesCatalog,
            'approvedTemplates' => $approvedTemplates,
            'rules' => $rules,
            'conversations' => $conversations,
            'activeConversation' => $activeConversation,
            'activeMessages' => $activeMessages,
            'recentMessages' => $recentMessages,
            'accountVerifyTokens' => $accountVerifyTokens,
            'stats' => $stats,
            'canManageAccounts' => $canManageAccounts,
            'canManageAutomations' => $canManageAutomations,
            'canSendMessages' => $canSendMessages,
            'composePrefill' => $composePrefill,
            'unifiedWebhookUrl' => $this->unifiedWebhookUrl(),
            'triggerLabels' => WhatsappAutomationRule::ALL_TRIGGERS,
            'supportedVersions' => WhatsappBusinessAccount::SUPPORTED_GRAPH_VERSIONS,
            'defaultCompanyLabel' => (string) ($this->settings->get('site_name', config('app.name', 'Our Company')) ?: 'Our Company'),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 1. UNIVERSAL MULTI-COMPANY CLOUD API ACCOUNTS CRUD (`security.manage`)
    // ─────────────────────────────────────────────────────────────────────────

    public function storeAccount(Request $request): RedirectResponse
    {
        $validated = $this->validateAccountInput($request, true);

        $account = DB::transaction(function () use ($validated, $request): WhatsappBusinessAccount {
            $isFirst = WhatsappBusinessAccount::count() === 0;
            $makeDefault = $isFirst || $request->boolean('is_default');
            if ($makeDefault) {
                WhatsappBusinessAccount::query()->update(['is_default' => false]);
            }

            $account = new WhatsappBusinessAccount([
                'name' => trim($validated['name']),
                'company_label' => trim((string) ($validated['company_label'] ?? '')) ?: null,
                'slug' => WhatsappBusinessAccount::generateSlug($validated['name']),
                'meta_app_id' => trim((string) ($validated['meta_app_id'] ?? '')) ?: null,
                'waba_id' => trim($validated['waba_id']),
                'phone_number_id' => trim($validated['phone_number_id']),
                'display_phone_number' => trim((string) ($validated['display_phone_number'] ?? '')) ?: null,
                'graph_api_version' => $validated['graph_api_version'] ?? WhatsappBusinessAccount::DEFAULT_GRAPH_VERSION,
                'timezone' => trim((string) ($validated['timezone'] ?? 'Asia/Dubai')) ?: 'Asia/Dubai',
                'business_hours_json' => $this->extractBusinessHours($request),
                'admin_alert_phones' => trim((string) ($validated['admin_alert_phones'] ?? '')) ?: null,
                'is_default' => $makeDefault,
                'is_active' => $request->boolean('is_active', true),
                'is_sandbox' => $request->boolean('is_sandbox', false),
                'auto_mark_read' => $request->boolean('auto_mark_read', true),
                'last_health_status' => 'untested',
                'created_by' => Auth::id(),
            ]);

            $account->setAccessToken($validated['access_token']);
            if (! empty($validated['meta_app_secret'])) {
                $account->setMetaAppSecret($validated['meta_app_secret']);
            }
            $verifyToken = trim((string) ($validated['webhook_verify_token'] ?? ''));
            $account->setWebhookVerifyToken($verifyToken !== '' ? $verifyToken : WhatsappBusinessAccount::generateWebhookVerifyToken());
            $account->save();

            return $account;
        });

        Cache::forget('admin_sidebar_counts');
        $this->logAudit('whatsapp_cloud', 'account_created', "account:{$account->id}", "Created WhatsApp Cloud API account '{$account->name}' (WABA {$account->waba_id}).");

        return redirect()
            ->route('admin.whatsapp-cloud.index', ['tab' => 'accounts'])
            ->with('success', "WhatsApp Cloud API account '{$account->name}' created! Copy its Webhook Callback URL & Verify Token below into Meta App Dashboard, then click Verify Connection.");
    }

    public function updateAccount(Request $request, int $id): RedirectResponse
    {
        $account = WhatsappBusinessAccount::findOrFail($id);
        $validated = $this->validateAccountInput($request, false);

        DB::transaction(function () use ($account, $validated, $request): void {
            $makeDefault = $request->boolean('is_default');
            if ($makeDefault) {
                WhatsappBusinessAccount::where('id', '!=', $account->id)->update(['is_default' => false]);
            }

            $account->fill([
                'name' => trim($validated['name']),
                'company_label' => trim((string) ($validated['company_label'] ?? '')) ?: null,
                'meta_app_id' => trim((string) ($validated['meta_app_id'] ?? '')) ?: null,
                'waba_id' => trim($validated['waba_id']),
                'phone_number_id' => trim($validated['phone_number_id']),
                'display_phone_number' => trim((string) ($validated['display_phone_number'] ?? '')) ?: null,
                'graph_api_version' => $validated['graph_api_version'] ?? $account->resolvedGraphVersion(),
                'timezone' => trim((string) ($validated['timezone'] ?? 'Asia/Dubai')) ?: 'Asia/Dubai',
                'business_hours_json' => $this->extractBusinessHours($request),
                'admin_alert_phones' => trim((string) ($validated['admin_alert_phones'] ?? '')) ?: null,
                'is_default' => $makeDefault || $account->is_default,
                'is_active' => $request->boolean('is_active', true),
                'is_sandbox' => $request->boolean('is_sandbox', false),
                'auto_mark_read' => $request->boolean('auto_mark_read', true),
            ]);

            if (! empty($validated['access_token'])) {
                $account->setAccessToken($validated['access_token']);
            }
            if (! empty($validated['meta_app_secret'])) {
                $account->setMetaAppSecret($validated['meta_app_secret']);
            }
            if (! empty($validated['webhook_verify_token'])) {
                $account->setWebhookVerifyToken($validated['webhook_verify_token']);
            }
            $account->save();
        });

        Cache::forget('admin_sidebar_counts');
        $this->logAudit('whatsapp_cloud', 'account_updated', "account:{$account->id}", "Updated WhatsApp Cloud API account '{$account->name}'.");

        return redirect()
            ->route('admin.whatsapp-cloud.index', ['tab' => 'accounts'])
            ->with('success', "Updated WhatsApp Cloud API account '{$account->name}' securely (blank secret fields preserved).");
    }

    public function toggleAccount(int $id): RedirectResponse
    {
        $account = WhatsappBusinessAccount::findOrFail($id);
        $account->update(['is_active' => ! $account->is_active]);
        Cache::forget('admin_sidebar_counts');

        $state = $account->is_active ? 'enabled' : 'paused';
        $this->logAudit('whatsapp_cloud', 'account_toggled', "account:{$account->id}", "WhatsApp Cloud API account '{$account->name}' {$state}.");

        return redirect()
            ->route('admin.whatsapp-cloud.index', ['tab' => 'accounts'])
            ->with('success', "Account '{$account->name}' is now {$state}.");
    }

    public function setDefaultAccount(int $id): RedirectResponse
    {
        $account = WhatsappBusinessAccount::findOrFail($id);
        DB::transaction(function () use ($account): void {
            WhatsappBusinessAccount::query()->update(['is_default' => false]);
            $account->update(['is_default' => true]);
        });
        Cache::forget('admin_sidebar_counts');

        return redirect()
            ->route('admin.whatsapp-cloud.index', ['tab' => 'accounts'])
            ->with('success', "'{$account->name}' is now the default WhatsApp Cloud API sender account.");
    }

    public function testAccountHealth(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $account = WhatsappBusinessAccount::findOrFail($id);
        $result = $this->api->verifyAccountHealth($account);

        if ($request->expectsJson()) {
            return response()->json($result, $result['success'] ? 200 : 422);
        }

        return redirect()
            ->route('admin.whatsapp-cloud.index', ['tab' => 'accounts'])
            ->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function rotateVerifyToken(int $id): RedirectResponse
    {
        $account = WhatsappBusinessAccount::findOrFail($id);
        $account->setWebhookVerifyToken(WhatsappBusinessAccount::generateWebhookVerifyToken());
        $account->save();

        $this->logAudit('whatsapp_cloud', 'verify_token_rotated', "account:{$account->id}", "Rotated webhook verify token for '{$account->name}'.");

        return redirect()
            ->route('admin.whatsapp-cloud.index', ['tab' => 'accounts'])
            ->with('success', "Rotated Webhook Verify Token for '{$account->name}'. Update the new token in Meta App Dashboard → WhatsApp → Configuration.");
    }

    public function destroyAccount(int $id): RedirectResponse
    {
        $account = WhatsappBusinessAccount::findOrFail($id);
        $name = $account->name;
        $wasDefault = (bool) $account->is_default;

        DB::transaction(function () use ($account, $wasDefault): void {
            $accountId = (int) $account->id;
            $templateIds = WhatsappCloudTemplate::where('account_id', $accountId)->pluck('id')->all();

            if ($templateIds !== []) {
                WhatsappAutomationRule::whereIn('template_id', $templateIds)->update([
                    'template_id' => null,
                    'is_active' => false,
                ]);
            }
            WhatsappAutomationRule::where('account_id', $accountId)->update([
                'account_id' => null,
                'is_active' => false,
            ]);

            WhatsappMessage::where('account_id', $accountId)->delete();
            WhatsappConversation::where('account_id', $accountId)->delete();
            WhatsappCloudTemplate::where('account_id', $accountId)->delete();
            $account->delete();

            if ($wasDefault) {
                $next = WhatsappBusinessAccount::orderByDesc('is_active')->orderBy('id')->first();
                $next?->update(['is_default' => true]);
            }
        });

        Cache::forget('admin_sidebar_counts');
        $this->logAudit('whatsapp_cloud', 'account_deleted', "account:{$id}", "Deleted WhatsApp Cloud API account '{$name}' and associated templates/threads.");

        return redirect()
            ->route('admin.whatsapp-cloud.index', ['tab' => 'accounts'])
            ->with('success', "Deleted WhatsApp Cloud API account '{$name}' and cleaned up all linked templates and threads.");
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 2. META MESSAGE TEMPLATES SYNC & BUILDER CRUD
    // ─────────────────────────────────────────────────────────────────────────

    public function syncTemplates(Request $request): JsonResponse|RedirectResponse
    {
        $account = $request->filled('account_id')
            ? WhatsappBusinessAccount::findOrFail((int) $request->input('account_id'))
            : WhatsappBusinessAccount::orderByDesc('is_default')->orderBy('id')->first();

        if (! $account) {
            $msg = 'Create and configure a WhatsApp Cloud API account first before syncing templates.';

            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : redirect()->route('admin.whatsapp-cloud.index', ['tab' => 'accounts'])->with('error', $msg);
        }

        $res = $this->api->syncTemplates($account);

        if ($request->expectsJson()) {
            return response()->json($res, $res['success'] ? 200 : 422);
        }

        return redirect()
            ->route('admin.whatsapp-cloud.index', ['tab' => 'templates'])
            ->with($res['success'] ? 'success' : 'error', $res['message']);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'account_id' => ['required', 'integer', 'exists:whatsapp_business_accounts,id'],
            'name' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9_]{2,120}$/'],
            'language' => ['required', 'string', 'max:20', 'regex:/^[a-z]{2}(_[A-Z]{2})?$/'],
            'category' => ['required', 'string', Rule::in(WhatsappCloudTemplate::VALID_CATEGORIES)],
            'header_format' => ['required', 'string', Rule::in(WhatsappCloudTemplate::VALID_HEADER_FORMATS)],
            'header_text' => ['nullable', 'string', 'max:160'],
            'body_text' => ['required', 'string', 'max:1024'],
            'footer_text' => ['nullable', 'string', 'max:60'],
            'variable_examples' => ['nullable', 'string', 'max:2000'],
            'status' => ['nullable', 'string', Rule::in(['DRAFT', 'PENDING', 'APPROVED'])],
            'submit_to_meta' => ['nullable', 'boolean'],
        ]);

        $account = WhatsappBusinessAccount::findOrFail((int) $validated['account_id']);
        $examples = $this->parseKeyValueLines((string) ($validated['variable_examples'] ?? ''));

        $template = WhatsappCloudTemplate::updateOrCreate(
            [
                'account_id' => $account->id,
                'name' => strtolower(trim($validated['name'])),
                'language' => trim($validated['language']),
            ],
            [
                'category' => strtoupper($validated['category']),
                'status' => $validated['status'] ?? 'DRAFT',
                'header_format' => strtoupper($validated['header_format']),
                'header_text' => trim((string) ($validated['header_text'] ?? '')) ?: null,
                'body_text' => trim($validated['body_text']),
                'footer_text' => trim((string) ($validated['footer_text'] ?? '')) ?: null,
                'variable_examples_json' => $examples !== [] ? $examples : null,
                'is_active' => true,
            ]
        );

        if ($request->boolean('submit_to_meta')) {
            $sub = $this->api->submitTemplateToMeta($account, $template);

            return redirect()
                ->route('admin.whatsapp-cloud.index', ['tab' => 'templates'])
                ->with($sub['success'] ? 'success' : 'error', $sub['message']);
        }

        return redirect()
            ->route('admin.whatsapp-cloud.index', ['tab' => 'templates'])
            ->with('success', "Saved template '{$template->name}' ({$template->language}). Click 'Submit to Meta' when ready for review.");
    }

    public function updateTemplate(Request $request, int $id): RedirectResponse
    {
        $template = WhatsappCloudTemplate::findOrFail($id);
        $validated = $request->validate([
            'category' => ['required', 'string', Rule::in(WhatsappCloudTemplate::VALID_CATEGORIES)],
            'header_format' => ['required', 'string', Rule::in(WhatsappCloudTemplate::VALID_HEADER_FORMATS)],
            'header_text' => ['nullable', 'string', 'max:160'],
            'body_text' => ['required', 'string', 'max:1024'],
            'footer_text' => ['nullable', 'string', 'max:60'],
            'variable_examples' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $examples = $this->parseKeyValueLines((string) ($validated['variable_examples'] ?? ''));
        $template->update([
            'category' => strtoupper($validated['category']),
            'header_format' => strtoupper($validated['header_format']),
            'header_text' => trim((string) ($validated['header_text'] ?? '')) ?: null,
            'body_text' => trim($validated['body_text']),
            'footer_text' => trim((string) ($validated['footer_text'] ?? '')) ?: null,
            'variable_examples_json' => $examples !== [] ? $examples : $template->variable_examples_json,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('admin.whatsapp-cloud.index', ['tab' => 'templates'])
            ->with('success', "Updated template '{$template->name}'.");
    }

    public function submitTemplate(int $id): RedirectResponse
    {
        $template = WhatsappCloudTemplate::with('account')->findOrFail($id);
        if (! $template->account) {
            return redirect()->route('admin.whatsapp-cloud.index', ['tab' => 'templates'])->with('error', 'Linked WhatsApp account not found.');
        }

        $res = $this->api->submitTemplateToMeta($template->account, $template);

        return redirect()
            ->route('admin.whatsapp-cloud.index', ['tab' => 'templates'])
            ->with($res['success'] ? 'success' : 'error', $res['message']);
    }

    public function destroyTemplate(int $id): RedirectResponse
    {
        $template = WhatsappCloudTemplate::findOrFail($id);
        $name = $template->name;

        DB::transaction(function () use ($template): void {
            WhatsappAutomationRule::where('template_id', $template->id)->update([
                'template_id' => null,
                'is_active' => false,
            ]);
            $template->delete();
        });

        return redirect()
            ->route('admin.whatsapp-cloud.index', ['tab' => 'templates'])
            ->with('success', "Removed template '{$name}' from CMS catalog (any automation rules using it were safely paused).");
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 3. INBOUND AUTO-RESPONDER & LIFECYCLE AUTOMATION RULES CRUD
    // ─────────────────────────────────────────────────────────────────────────

    public function seedStarterRules(Request $request): RedirectResponse
    {
        $accountId = $request->filled('account_id') ? (int) $request->input('account_id') : null;
        $created = $this->automation->seedStarterAutomationRules($accountId);

        return redirect()
            ->route('admin.whatsapp-cloud.index', ['tab' => 'automations'])
            ->with('success', $created > 0
                ? "Seeded {$created} universal starter auto-responder & lifecycle automation rule(s). Review, map your approved Meta templates, and activate."
                : 'All universal starter automation rules are already present.');
    }

    public function storeRule(Request $request): RedirectResponse
    {
        $validated = $this->validateRuleInput($request);
        $direction = in_array($validated['trigger_event'], WhatsappAutomationRule::INBOUND_TRIGGERS, true) ? 'inbound' : 'outbound';
        $slug = Str::slug(mb_substr($validated['name'], 0, 60)).'-'.strtolower(Str::random(6));

        $rule = WhatsappAutomationRule::create([
            'account_id' => ! empty($validated['account_id']) ? (int) $validated['account_id'] : null,
            'name' => trim($validated['name']),
            'slug' => $slug,
            'direction' => $direction,
            'trigger_event' => $validated['trigger_event'],
            'priority' => (int) ($validated['priority'] ?? 50),
            'match_keywords' => trim((string) ($validated['match_keywords'] ?? '')) ?: null,
            'match_type' => $validated['match_type'] ?? 'contains',
            'response_mode' => $validated['response_mode'],
            'template_id' => ! empty($validated['template_id']) ? (int) $validated['template_id'] : null,
            'template_variable_map_json' => $this->parseKeyValueLines((string) ($validated['template_variable_map'] ?? '')) ?: null,
            'attach_booking_voucher_pdf' => $request->boolean('attach_booking_voucher_pdf', false),
            'message_body' => trim((string) ($validated['message_body'] ?? '')) ?: null,
            'quick_reply_buttons_json' => $this->parseQuickReplyButtons((string) ($validated['quick_reply_buttons'] ?? '')) ?: null,
            'recipient_scope' => $validated['recipient_scope'] ?? 'customer',
            'custom_recipient_phones' => trim((string) ($validated['custom_recipient_phones'] ?? '')) ?: null,
            'cooldown_minutes' => max(0, (int) ($validated['cooldown_minutes'] ?? 15)),
            'is_active' => $request->boolean('is_active', true),
        ]);

        $this->logAudit('whatsapp_cloud', 'rule_created', "rule:{$rule->id}", "Created automation rule '{$rule->name}' ({$rule->trigger_event}).");

        return redirect()
            ->route('admin.whatsapp-cloud.index', ['tab' => 'automations'])
            ->with('success', "Automation rule '{$rule->name}' created.");
    }

    public function updateRule(Request $request, int $id): RedirectResponse
    {
        $rule = WhatsappAutomationRule::findOrFail($id);
        $validated = $this->validateRuleInput($request);
        $direction = in_array($validated['trigger_event'], WhatsappAutomationRule::INBOUND_TRIGGERS, true) ? 'inbound' : 'outbound';

        $rule->update([
            'account_id' => ! empty($validated['account_id']) ? (int) $validated['account_id'] : null,
            'name' => trim($validated['name']),
            'direction' => $direction,
            'trigger_event' => $validated['trigger_event'],
            'priority' => (int) ($validated['priority'] ?? 50),
            'match_keywords' => trim((string) ($validated['match_keywords'] ?? '')) ?: null,
            'match_type' => $validated['match_type'] ?? 'contains',
            'response_mode' => $validated['response_mode'],
            'template_id' => ! empty($validated['template_id']) ? (int) $validated['template_id'] : null,
            'template_variable_map_json' => $this->parseKeyValueLines((string) ($validated['template_variable_map'] ?? '')) ?: null,
            'attach_booking_voucher_pdf' => $request->boolean('attach_booking_voucher_pdf', false),
            'message_body' => trim((string) ($validated['message_body'] ?? '')) ?: null,
            'quick_reply_buttons_json' => $this->parseQuickReplyButtons((string) ($validated['quick_reply_buttons'] ?? '')) ?: null,
            'recipient_scope' => $validated['recipient_scope'] ?? 'customer',
            'custom_recipient_phones' => trim((string) ($validated['custom_recipient_phones'] ?? '')) ?: null,
            'cooldown_minutes' => max(0, (int) ($validated['cooldown_minutes'] ?? 15)),
            'is_active' => $request->boolean('is_active', true),
        ]);

        $this->logAudit('whatsapp_cloud', 'rule_updated', "rule:{$rule->id}", "Updated automation rule '{$rule->name}'.");

        return redirect()
            ->route('admin.whatsapp-cloud.index', ['tab' => 'automations'])
            ->with('success', "Updated automation rule '{$rule->name}'.");
    }

    public function toggleRule(int $id): RedirectResponse
    {
        $rule = WhatsappAutomationRule::findOrFail($id);
        $rule->update(['is_active' => ! $rule->is_active]);

        return redirect()
            ->route('admin.whatsapp-cloud.index', ['tab' => 'automations'])
            ->with('success', "Rule '{$rule->name}' is now ".($rule->is_active ? 'active' : 'paused').'.');
    }

    public function destroyRule(int $id): RedirectResponse
    {
        $rule = WhatsappAutomationRule::findOrFail($id);
        $name = $rule->name;
        $rule->delete();

        return redirect()
            ->route('admin.whatsapp-cloud.index', ['tab' => 'automations'])
            ->with('success', "Deleted automation rule '{$name}'.");
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 4. TWO-WAY LIVE CLOUD INBOX & DIRECT CMS MESSAGING
    // ─────────────────────────────────────────────────────────────────────────

    public function showConversation(int $id): JsonResponse
    {
        $conversation = WhatsappConversation::with(['account:id,name,display_phone_number', 'inquiry:id,ref_code,tour_name', 'booking:id,reference,tour_name,status'])->findOrFail($id);

        if ($conversation->unread_count > 0) {
            $conversation->update(['unread_count' => 0]);
            Cache::forget('admin_sidebar_counts');
        }

        $messages = WhatsappMessage::query()
            ->where('conversation_id', $conversation->id)
            ->orderBy('id')
            ->limit(150)
            ->get()
            ->map(fn (WhatsappMessage $m): array => [
                'id' => $m->id,
                'direction' => $m->direction,
                'message_type' => $m->message_type,
                'template_name' => $m->template_name,
                'body_text' => $m->body_text,
                'media_filename' => $m->media_filename,
                'status' => $m->status,
                'is_automated' => (bool) $m->is_automated,
                'error_message' => $m->error_message,
                'timestamp' => $m->created_at?->format('M j, H:i'),
            ]);

        return response()->json([
            'success' => true,
            'conversation' => [
                'id' => $conversation->id,
                'customer_name' => $conversation->customer_name ?: $conversation->customer_phone,
                'customer_phone' => $conversation->customer_phone,
                'status' => $conversation->status,
                'opted_out' => (bool) $conversation->opted_out,
                'has_open_service_window' => $conversation->hasOpenServiceWindow(),
                'service_window_expires_at' => $conversation->service_window_expires_at?->diffForHumans(),
                'has_open_free_entry_window' => $conversation->hasOpenFreeEntryWindow(),
                'booking_id' => $conversation->booking_id,
                'booking_reference' => $conversation->booking?->reference,
                'inquiry_ref' => $conversation->inquiry?->ref_code,
            ],
            'messages' => $messages,
        ]);
    }

    public function updateConversationStatus(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $conversation = WhatsappConversation::findOrFail($id);
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['open', 'pending', 'resolved', 'archived'])],
        ]);
        $conversation->update(['status' => $validated['status']]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'status' => $conversation->status]);
        }

        return redirect()
            ->route('admin.whatsapp-cloud.index', ['tab' => 'inbox', 'conversation_id' => $conversation->id])
            ->with('success', "Conversation marked as {$conversation->status}.");
    }

    public function toggleConversationOptOut(int $id): RedirectResponse
    {
        $conversation = WhatsappConversation::findOrFail($id);
        $nextState = ! $conversation->opted_out;
        $conversation->update([
            'opted_out' => $nextState,
            'opted_out_at' => $nextState ? now() : null,
        ]);

        return redirect()
            ->route('admin.whatsapp-cloud.index', ['tab' => 'inbox', 'conversation_id' => $conversation->id])
            ->with('success', $nextState
                ? "Contact {$conversation->customer_phone} marked as Opted Out (automated/marketing sends blocked)."
                : "Contact {$conversation->customer_phone} re-subscribed to WhatsApp Cloud API messages.");
    }

    /**
     * Send a direct WhatsApp message (free-form text, quick-reply buttons, or approved Meta template + optional PDF voucher).
     */
    public function sendMessage(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'account_id' => ['nullable', 'integer', 'exists:whatsapp_business_accounts,id'],
            'conversation_id' => ['nullable', 'integer', 'exists:whatsapp_conversations,id'],
            'recipient_phone' => ['nullable', 'string', 'max:40'],
            'customer_name' => ['nullable', 'string', 'max:160'],
            'booking_id' => ['nullable', 'integer', 'exists:bookings,id'],
            'whatsapp_inquiry_id' => ['nullable', 'integer', 'exists:whatsapp_inquiries,id'],
            'send_mode' => ['required', 'string', Rule::in(['text', 'template', 'interactive_buttons'])],
            'message_body' => ['nullable', 'string', 'max:4096'],
            'template_id' => ['nullable', 'integer', 'exists:whatsapp_cloud_templates,id'],
            'template_params' => ['nullable', 'array', 'max:12'],
            'template_params.*' => ['nullable', 'string', 'max:500'],
            'quick_reply_buttons' => ['nullable', 'string', 'max:500'],
            'attach_booking_voucher_pdf' => ['nullable', 'boolean'],
        ]);

        $conversation = ! empty($validated['conversation_id'])
            ? WhatsappConversation::find((int) $validated['conversation_id'])
            : null;

        $accountId = ! empty($validated['account_id'])
            ? (int) $validated['account_id']
            : ($conversation?->account_id ?: null);

        $account = $this->api->resolveAccount($accountId);
        if (! $account) {
            $err = 'No active WhatsApp Business Cloud API account with configured credentials was found. Configure one under Cloud API Accounts first.';

            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $err], 422)
                : back()->with('error', $err);
        }

        $recipientPhone = trim((string) ($validated['recipient_phone'] ?? $conversation?->customer_phone ?? ''));
        if ($recipientPhone === '') {
            $err = 'Recipient phone number is required (international E.164 format, e.g. +971501234567).';

            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $err], 422)
                : back()->with('error', $err);
        }

        $meta = [
            'customer_name' => $validated['customer_name'] ?? $conversation?->customer_name,
            'booking_id' => ! empty($validated['booking_id']) ? (int) $validated['booking_id'] : $conversation?->booking_id,
            'whatsapp_inquiry_id' => ! empty($validated['whatsapp_inquiry_id']) ? (int) $validated['whatsapp_inquiry_id'] : $conversation?->whatsapp_inquiry_id,
            'sent_by' => Auth::id(),
            'is_automated' => false,
            'related_type' => ! empty($validated['booking_id']) ? 'booking' : (! empty($validated['whatsapp_inquiry_id']) ? 'whatsapp_inquiry' : 'manual'),
            'related_id' => ! empty($validated['booking_id']) ? (int) $validated['booking_id'] : (! empty($validated['whatsapp_inquiry_id']) ? (int) $validated['whatsapp_inquiry_id'] : null),
            'enforce_service_window' => true,
        ];

        $mode = $validated['send_mode'];
        if ($mode === 'template') {
            if (empty($validated['template_id'])) {
                $err = 'Select a synced Meta WhatsApp template to send outside the 24-hour window.';

                return $request->expectsJson()
                    ? response()->json(['success' => false, 'message' => $err], 422)
                    : back()->with('error', $err);
            }

            $template = WhatsappCloudTemplate::findOrFail((int) $validated['template_id']);
            $rawParams = array_values(array_map(
                static fn ($v): string => trim((string) $v),
                is_array($validated['template_params'] ?? null) ? $validated['template_params'] : []
            ));
            $expectedCount = count($template->bodyVariableIndices());
            $bodyParams = $expectedCount > 0 ? array_slice(array_pad($rawParams, $expectedCount, '-'), 0, $expectedCount) : [];

            $headerParam = null;
            if ($request->boolean('attach_booking_voucher_pdf') && ! empty($meta['booking_id']) && $template->header_format === 'DOCUMENT') {
                $booking = Booking::with(['tour', 'tier', 'addons'])->find((int) $meta['booking_id']);
                if ($booking) {
                    $pdfBinary = app(NotificationManagementService::class)->generateVoucherPdfBinary($booking);
                    if (is_string($pdfBinary) && strlen($pdfBinary) > 500) {
                        $pdfName = 'Ticket-Voucher-'.$booking->reference.'.pdf';
                        $up = $this->api->uploadMediaBinary($account, $pdfBinary, $pdfName, 'application/pdf');
                        if ($up['success'] && ! empty($up['media_id'])) {
                            $headerParam = [
                                'type' => 'document',
                                'media_id' => $up['media_id'],
                                'filename' => $pdfName,
                            ];
                        }
                    }
                }
            }

            if ($bodyParams !== []) {
                $meta['body_text'] = $template->renderPreview(array_combine($template->bodyVariableIndices(), $bodyParams) ?: []);
            } else {
                $meta['body_text'] = $template->body_text;
            }

            $result = $this->api->sendTemplateMessage(
                $account,
                $recipientPhone,
                $template->name,
                $template->language,
                $bodyParams,
                $headerParam,
                $meta
            );
        } elseif ($mode === 'interactive_buttons') {
            $buttons = $this->parseQuickReplyButtons((string) ($validated['quick_reply_buttons'] ?? ''));
            $result = $this->api->sendInteractiveButtonsMessage(
                $account,
                $recipientPhone,
                (string) ($validated['message_body'] ?? ''),
                $buttons,
                $meta
            );
        } else {
            $result = $this->api->sendTextMessage(
                $account,
                $recipientPhone,
                (string) ($validated['message_body'] ?? ''),
                $meta
            );
        }

        $targetConvId = $result['message_record']?->conversation_id ?? $conversation?->id;

        if ($request->expectsJson()) {
            return response()->json([
                'success' => $result['success'],
                'message' => $result['success']
                    ? 'WhatsApp message sent via Meta Cloud API!'
                    : ($result['error'] ?? 'Failed to send WhatsApp message.'),
                'meta_message_id' => $result['meta_message_id'],
                'conversation_id' => $targetConvId,
            ], $result['success'] ? 200 : 422);
        }

        $redirectParams = ['tab' => 'inbox'];
        if ($targetConvId) {
            $redirectParams['conversation_id'] = $targetConvId;
        }

        return redirect()
            ->route('admin.whatsapp-cloud.index', $redirectParams)
            ->with(
                $result['success'] ? 'success' : 'error',
                $result['success']
                    ? 'WhatsApp message sent via Meta Cloud API (ID: '.($result['meta_message_id'] ?? 'dispatched').').'
                    : ($result['error'] ?? 'Failed to send message.')
            );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // INTERNAL VALIDATION & PARSING HELPERS
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    protected function validateAccountInput(Request $request, bool $isCreate): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'company_label' => ['nullable', 'string', 'max:140'],
            'meta_app_id' => ['nullable', 'string', 'max:64', 'regex:/^[0-9]{4,64}$/'],
            'meta_app_secret' => ['nullable', 'string', 'max:255'],
            'waba_id' => ['required', 'string', 'max:64', 'regex:/^[0-9]{5,64}$/'],
            'phone_number_id' => ['required', 'string', 'max:64', 'regex:/^[0-9]{5,64}$/'],
            'display_phone_number' => ['nullable', 'string', 'max:40'],
            'access_token' => [$isCreate ? 'required' : 'nullable', 'string', 'max:1024'],
            'webhook_verify_token' => ['nullable', 'string', 'max:120'],
            'graph_api_version' => ['nullable', 'string', Rule::in(WhatsappBusinessAccount::SUPPORTED_GRAPH_VERSIONS)],
            'timezone' => ['nullable', 'string', 'max:64'],
            'business_hours_enabled' => ['nullable', 'boolean'],
            'business_hours_start' => ['nullable', 'string', 'regex:/^\d{2}:\d{2}$/'],
            'business_hours_end' => ['nullable', 'string', 'regex:/^\d{2}:\d{2}$/'],
            'business_hours_days' => ['nullable', 'array'],
            'business_hours_days.*' => ['integer', 'between:0,6'],
            'admin_alert_phones' => ['nullable', 'string', 'max:500'],
            'is_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'is_sandbox' => ['nullable', 'boolean'],
            'auto_mark_read' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateRuleInput(Request $request): array
    {
        return $request->validate([
            'account_id' => ['nullable', 'integer', 'exists:whatsapp_business_accounts,id'],
            'name' => ['required', 'string', 'max:140'],
            'trigger_event' => ['required', 'string', Rule::in(array_keys(WhatsappAutomationRule::ALL_TRIGGERS))],
            'priority' => ['nullable', 'integer', 'min:1', 'max:999'],
            'match_keywords' => ['nullable', 'string', 'max:1500'],
            'match_type' => ['nullable', 'string', Rule::in(['contains', 'exact', 'starts_with'])],
            'response_mode' => ['required', 'string', Rule::in(WhatsappAutomationRule::VALID_RESPONSE_MODES)],
            'template_id' => ['nullable', 'integer', 'exists:whatsapp_cloud_templates,id'],
            'template_variable_map' => ['nullable', 'string', 'max:2000'],
            'attach_booking_voucher_pdf' => ['nullable', 'boolean'],
            'message_body' => ['nullable', 'string', 'max:4096'],
            'quick_reply_buttons' => ['nullable', 'string', 'max:500'],
            'recipient_scope' => ['nullable', 'string', Rule::in(WhatsappAutomationRule::VALID_RECIPIENT_SCOPES)],
            'custom_recipient_phones' => ['nullable', 'string', 'max:500'],
            'cooldown_minutes' => ['nullable', 'integer', 'min:0', 'max:10080'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @return array{enabled: bool, start: string, end: string, days: list<int>}
     */
    protected function extractBusinessHours(Request $request): array
    {
        $days = array_values(array_unique(array_map('intval', is_array($request->input('business_hours_days')) ? $request->input('business_hours_days') : [0, 1, 2, 3, 4, 5, 6])));

        return [
            'enabled' => $request->boolean('business_hours_enabled', false),
            'start' => (string) ($request->input('business_hours_start') ?: '08:00'),
            'end' => (string) ($request->input('business_hours_end') ?: '22:00'),
            'days' => $days !== [] ? $days : [0, 1, 2, 3, 4, 5, 6],
        ];
    }

    /**
     * Parse either JSON (`{"1":"{guest_name}"}`) or line-by-line (`1={guest_name}`) into a clean key=>value array.
     *
     * @return array<string, string>
     */
    protected function parseKeyValueLines(string $raw): array
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return [];
        }

        if (str_starts_with($trimmed, '{')) {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                $out = [];
                foreach ($decoded as $k => $v) {
                    $key = trim((string) $k);
                    if ($key !== '') {
                        $out[$key] = trim((string) $v);
                    }
                }

                return $out;
            }
        }

        $out = [];
        $autoIdx = 1;
        foreach (preg_split('/\r?\n/', $trimmed) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (str_contains($line, '=')) {
                [$k, $v] = explode('=', $line, 2);
                $key = trim($k);
                if ($key !== '') {
                    $out[$key] = trim($v);
                }
            } else {
                $out[(string) $autoIdx] = $line;
                $autoIdx++;
            }
        }

        return $out;
    }

    /**
     * Parse up to 3 Meta interactive quick-reply buttons (one per line: `Title` or `id|Title`).
     *
     * @return list<array{id: string, title: string}>
     */
    protected function parseQuickReplyButtons(string $raw): array
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return [];
        }

        if (str_starts_with($trimmed, '[')) {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                $out = [];
                foreach (array_slice($decoded, 0, 3) as $idx => $item) {
                    $title = mb_substr(trim((string) ($item['title'] ?? '')), 0, 20);
                    if ($title !== '') {
                        $out[] = [
                            'id' => mb_substr(trim((string) ($item['id'] ?? 'btn_'.($idx + 1))), 0, 64),
                            'title' => $title,
                        ];
                    }
                }

                return $out;
            }
        }

        $out = [];
        $lines = preg_split('/\r?\n/', $trimmed) ?: [];
        foreach (array_slice($lines, 0, 3) as $idx => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (str_contains($line, '|')) {
                [$id, $title] = explode('|', $line, 2);
            } else {
                $title = $line;
                $id = 'btn_'.($idx + 1).'_'.Str::slug(mb_substr($title, 0, 16));
            }
            $cleanTitle = mb_substr(trim($title), 0, 20);
            if ($cleanTitle !== '') {
                $out[] = [
                    'id' => mb_substr(trim($id) ?: 'btn_'.($idx + 1), 0, 64),
                    'title' => $cleanTitle,
                ];
            }
        }

        return $out;
    }

    protected function unifiedWebhookUrl(): string
    {
        $url = url('/api/v1/webhooks/meta/whatsapp');
        if (app()->environment('production') && str_starts_with($url, 'http://')) {
            return 'https://'.substr($url, 7);
        }

        return $url;
    }

    /**
     * @param  list<string>  $permissions
     */
    protected function userCan(?User $user, array $permissions): bool
    {
        if (! $user) {
            return false;
        }
        if (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
            return true;
        }
        if (method_exists($user, 'normalizedRole') && $user->normalizedRole() === 'viewer') {
            return false;
        }

        return method_exists($user, 'hasAnyPermission') && $user->hasAnyPermission($permissions);
    }

    protected function logAudit(string $section, string $action, string $key, string $summary): void
    {
        try {
            $actor = Auth::user();
            $this->audit->log(
                section: $section,
                action: $action,
                settingKey: $key,
                oldValue: null,
                newValue: null,
                summary: $summary,
                actor: $actor instanceof User ? $actor : null,
            );
        } catch (\Throwable $e) {
            Log::debug('WhatsApp Cloud API audit log skipped', ['error' => $e->getMessage()]);
        }
    }
}
