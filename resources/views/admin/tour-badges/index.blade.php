@extends('layouts.admin')

@section('page_title', 'Glance Trust Badges')

@php
    $activeCount = $badges->where('status', 'active')->count();
    $globalCount = $badges->where('scope', 'all')->count();
    $scopedCount = $badges->where('scope', 'specific_tours')->count();
    $tourNameMap = $tours->mapWithKeys(fn ($t) => [$t->id => $t->getTranslation('name', 'en') ?: $t->slug])->all();

    $badgeBootstrap = $badges->map(function ($b) use ($languages, $licenseNumber) {
        $labels = [];
        foreach ($languages as $lang) {
            $labels[$lang->code] = (string) ($b->getTranslation('label', $lang->code, false) ?? '');
        }
        if (($labels['en'] ?? '') === '') {
            $labels['en'] = (string) ($b->getTranslation('label', 'en') ?? '');
        }

        return [
            'id' => (int) $b->id,
            'slug' => (string) $b->slug,
            'labels' => $labels,
            'resolved_en' => $b->resolvedLabel('en', $licenseNumber),
            'icon' => $b->safeIcon(),
            'color_theme' => (string) $b->color_theme,
            'scope' => (string) $b->scope,
            'tour_ids' => array_map('intval', is_array($b->tour_ids) ? $b->tour_ids : []),
            'priority' => (int) $b->priority,
            'status' => (string) $b->status,
            'update_url' => route('admin.tour-badges.update', $b->id),
            'toggle_url' => route('admin.tour-badges.toggle-status', $b->id),
        ];
    })->values()->all();

    $bootstrapPayload = [
        'licenseNumber' => $licenseNumber,
        'storeUrl' => route('admin.tour-badges.store'),
        'themes' => $colorThemes,
        'languages' => $languages->map(fn ($l) => [
            'code' => $l->code,
            'name' => $l->name,
            'native_name' => $l->native_name,
            'dir' => $l->direction ?: 'ltr',
        ])->values()->all(),
        'badges' => $badgeBootstrap,
    ];
@endphp

@section('content')
<div class="space-y-6" x-data="tourBadgeManager()" x-init="init()">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-900 tracking-tight">Experience at a Glance — Trust Badges</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Manage the verified trust pills rendered inside every tour page&rsquo;s <strong>Experience at a Glance</strong> box across all active languages.
                Use <code class="px-1.5 py-0.5 rounded bg-slate-100 text-primary font-mono text-[11px]">{license}</code> in any label to auto-inject live License <strong>#{{ $licenseNumber }}</strong>.
            </p>
        </div>
        <button type="button"
                @click="openCreate()"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-primary hover:bg-primary-dark text-white font-bold text-xs shadow-xs transition-all cursor-pointer shrink-0">
            <i class="bi bi-plus-lg" aria-hidden="true"></i> Add Trust Badge
        </button>
    </div>

    <!-- Flash & Validation Alerts -->
    @if(session('success'))
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-800 flex items-center gap-2">
            <i class="bi bi-check-circle-fill text-emerald-600 text-sm" aria-hidden="true"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if($errors->any())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-800 space-y-1">
            <div class="font-bold flex items-center gap-2">
                <i class="bi bi-exclamation-triangle-fill text-rose-600" aria-hidden="true"></i>
                <span>Please correct the following errors:</span>
            </div>
            <ul class="list-disc ps-5 space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Dynamic Toast Notification -->
    <div x-show="toast.show"
         x-cloak
         x-transition
         class="rounded-2xl border px-4 py-3 text-xs font-bold flex items-center justify-between gap-3"
         :class="toast.type === 'error' ? 'border-rose-200 bg-rose-50 text-rose-800' : 'border-emerald-200 bg-emerald-50 text-emerald-800'">
        <div class="flex items-center gap-2">
            <i class="bi" :class="toast.type === 'error' ? 'bi-exclamation-circle-fill text-rose-600' : 'bi-check-circle-fill text-emerald-600'" aria-hidden="true"></i>
            <span x-text="toast.message"></span>
        </div>
        <button type="button" @click="toast.show = false" class="opacity-70 hover:opacity-100 cursor-pointer" aria-label="Dismiss notification">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    </div>

    <!-- KPI Strip -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-4 flex items-center justify-between">
            <div>
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Badges</div>
                <div class="text-2xl font-black text-slate-900 mt-1">{{ $badges->count() }}</div>
            </div>
            <div class="w-10 h-10 rounded-xl bg-slate-100 text-slate-600 flex items-center justify-center text-lg">
                <i class="bi bi-patch-check-fill" aria-hidden="true"></i>
            </div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-4 flex items-center justify-between">
            <div>
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Active on Live Site</div>
                <div class="text-2xl font-black text-emerald-600 mt-1" x-text="activeCount">{{ $activeCount }}</div>
            </div>
            <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-lg">
                <i class="bi bi-broadcast" aria-hidden="true"></i>
            </div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-4 flex items-center justify-between">
            <div>
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Global Badges (All Tours)</div>
                <div class="text-2xl font-black text-primary mt-1">{{ $globalCount }}</div>
            </div>
            <div class="w-10 h-10 rounded-xl bg-primary/10 text-primary flex items-center justify-center text-lg">
                <i class="bi bi-globe2" aria-hidden="true"></i>
            </div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-4 flex items-center justify-between">
            <div>
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Tour-Specific Badges</div>
                <div class="text-2xl font-black text-sky-600 mt-1">{{ $scopedCount }}</div>
            </div>
            <div class="w-10 h-10 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center text-lg">
                <i class="bi bi-compass-fill" aria-hidden="true"></i>
            </div>
        </div>
    </div>

    <!-- Live Frontend Preview Strip -->
    <div class="bg-primary/5 rounded-2xl p-5 border-s-4 border-primary shadow-xs">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="text-sm font-bold text-slate-900 flex items-center gap-2">
                <i class="bi bi-lightning-charge-fill text-primary" aria-hidden="true"></i>
                <span>Live Preview — Experience at a Glance Header (All-Tours Active Pills)</span>
            </div>
            <div class="flex flex-wrap gap-2">
                @forelse($badges->where('status', 'active')->where('scope', 'all') as $previewBadge)
                    @php $pTheme = $previewBadge->themeConfig(); @endphp
                    <span class="{{ $pTheme['pill_class'] }} rounded-full px-3 py-1 text-xs font-bold inline-flex items-center gap-1.5">
                        <i class="bi {{ $previewBadge->safeIcon() }} {{ $pTheme['icon_class'] }}" aria-hidden="true"></i>
                        <span>{{ $previewBadge->resolvedLabel('en', $licenseNumber) }}</span>
                    </span>
                @empty
                    <span class="text-xs text-slate-500 italic">No active global badges configured.</span>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Badges CRUD Table -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-5">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm text-slate-700">
                <thead class="bg-slate-50/80 text-xs font-bold text-slate-500 uppercase tracking-wider border-b border-slate-200">
                    <tr>
                        <th class="py-3 px-4">Order</th>
                        <th class="py-3 px-4">Live Pill Preview</th>
                        <th class="py-3 px-4">Slug &amp; Theme</th>
                        <th class="py-3 px-4">Translations</th>
                        <th class="py-3 px-4">Tour Scope</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-right pe-4">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse($badges as $badge)
                        @php
                            $theme = $badge->themeConfig();
                            $tourIds = array_map('intval', is_array($badge->tour_ids) ? $badge->tour_ids : []);
                        @endphp
                        <tr class="hover:bg-slate-50/60 transition-colors">
                            <td class="py-3.5 px-4 font-black text-slate-600 text-xs">
                                #{{ $badge->priority }}
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="{{ $theme['pill_class'] }} rounded-full px-3 py-1 text-xs font-bold inline-flex items-center gap-1.5">
                                    <i class="bi {{ $badge->safeIcon() }} {{ $theme['icon_class'] }}" aria-hidden="true"></i>
                                    <span>{{ $badge->resolvedLabel('en', $licenseNumber) }}</span>
                                </span>
                                @if(str_contains((string) $badge->getTranslation('label', 'en', false), '{license}'))
                                    <div class="text-[10px] text-slate-400 mt-1 font-mono">Dynamic: {{ $badge->getTranslation('label', 'en', false) }}</div>
                                @endif
                            </td>
                            <td class="py-3.5 px-4">
                                <code class="text-xs font-mono text-primary bg-primary/5 px-2 py-0.5 rounded-md border border-primary/15">{{ $badge->slug }}</code>
                                <div class="text-[11px] text-slate-500 mt-1 flex items-center gap-1.5">
                                    <span class="w-2 h-2 rounded-full {{ $theme['dot_class'] }}"></span>
                                    <span>{{ $theme['name'] }}</span>
                                </div>
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="flex flex-wrap gap-1">
                                    @foreach($languages as $lang)
                                        @php $hasLoc = trim((string) ($badge->getTranslation('label', $lang->code, false) ?? '')) !== ''; @endphp
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase border {{ $hasLoc ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-50 text-slate-400 border-slate-200' }}"
                                              title="{{ $lang->name }}: {{ $hasLoc ? $badge->getTranslation('label', $lang->code, false) : 'Falls back to EN' }}">
                                            {{ $lang->code }}
                                        </span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="py-3.5 px-4">
                                @if($badge->scope === 'specific_tours')
                                    <div class="flex flex-wrap gap-1 max-w-xs">
                                        @forelse($tourIds as $tid)
                                            <span class="px-2 py-0.5 rounded-md bg-sky-50 text-sky-800 border border-sky-200 text-[10px] font-bold">
                                                {{ $tourNameMap[$tid] ?? ('Tour #'.$tid) }}
                                            </span>
                                        @empty
                                            <span class="text-xs text-slate-400">No tours selected</span>
                                        @endforelse
                                    </div>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                        <i class="bi bi-globe2 text-slate-500" aria-hidden="true"></i> All Tours
                                    </span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4">
                                <button type="button"
                                        @click="toggleStatus({{ (int) $badge->id }})"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold border transition cursor-pointer"
                                        :class="statusMap[{{ (int) $badge->id }}] === 'active' ? 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100' : 'bg-slate-100 text-slate-600 border-slate-200 hover:bg-slate-200'">
                                    <span class="w-1.5 h-1.5 rounded-full"
                                          :class="statusMap[{{ (int) $badge->id }}] === 'active' ? 'bg-emerald-500' : 'bg-slate-400'"></span>
                                    <span x-text="statusMap[{{ (int) $badge->id }}] === 'active' ? 'Active' : 'Inactive'">{{ ucfirst($badge->status) }}</span>
                                </button>
                            </td>
                            <td class="py-3.5 px-4 text-right pe-4">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <button type="button"
                                            @click="openEdit({{ (int) $badge->id }})"
                                            class="w-8 h-8 rounded-xl border border-slate-200 hover:border-primary hover:text-primary flex items-center justify-center text-slate-600 bg-white transition shadow-2xs cursor-pointer"
                                            title="Edit Trust Badge"
                                            aria-label="Edit {{ $badge->resolvedLabel('en', $licenseNumber) }}">
                                        <i class="bi bi-pencil-fill text-xs" aria-hidden="true"></i>
                                    </button>
                                    <form action="{{ route('admin.tour-badges.destroy', $badge->id) }}"
                                          method="POST"
                                          class="inline"
                                          data-confirm="Delete trust badge &quot;{{ $badge->resolvedLabel('en', $licenseNumber) }}&quot;? This immediately removes it from public tour pages."
                                          @submit="if (!window.confirm($el.dataset.confirm)) $event.preventDefault()">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="w-8 h-8 rounded-xl border border-rose-200 text-rose-600 hover:bg-rose-50 flex items-center justify-center bg-white transition shadow-2xs cursor-pointer"
                                                title="Delete Trust Badge"
                                                aria-label="Delete {{ $badge->resolvedLabel('en', $licenseNumber) }}">
                                            <i class="bi bi-trash3-fill text-xs" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-10 text-slate-400 text-xs">
                                No trust badges configured yet. Click <strong>Add Trust Badge</strong> to create one.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal: Create / Edit Trust Badge (Pure Alpine.js) -->
    <div x-show="modalOpen"
         x-cloak
         class="relative z-50"
         role="dialog"
         aria-modal="true"
         aria-labelledby="badgeModalTitle">
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity" @click="closeModal()"></div>
        <div class="fixed inset-0 z-10 overflow-y-auto p-4 sm:p-6 flex items-center justify-center">
            <div class="bg-white rounded-3xl border border-slate-200 shadow-2xl max-w-2xl w-full p-6 space-y-5" @click.stop>
                <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <h2 id="badgeModalTitle" class="text-base font-black text-slate-900 flex items-center gap-2">
                        <i class="bi text-primary" :class="mode === 'create' ? 'bi-plus-circle-fill' : 'bi-pencil-square'" aria-hidden="true"></i>
                        <span x-text="mode === 'create' ? 'Add New Glance Trust Badge' : 'Edit Glance Trust Badge'"></span>
                    </h2>
                    <button type="button" @click="closeModal()" class="text-slate-400 hover:text-slate-600 cursor-pointer" aria-label="Close modal">
                        <i class="bi bi-x-lg" aria-hidden="true"></i>
                    </button>
                </div>

                <!-- Live Pill Preview Inside Modal -->
                <div class="rounded-2xl bg-slate-50 border border-slate-200/80 p-3.5 flex flex-wrap items-center justify-between gap-2">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Live Pill Preview</span>
                    <span class="rounded-full px-3 py-1 text-xs font-bold inline-flex items-center gap-1.5"
                          :class="currentTheme().pill_class">
                        <i class="bi" :class="[form.icon, currentTheme().icon_class]" aria-hidden="true"></i>
                        <span x-text="previewText()"></span>
                    </span>
                </div>

                <form :action="formAction" method="POST" class="space-y-4">
                    @csrf
                    <template x-if="mode === 'edit'">
                        <input type="hidden" name="_method" value="PUT">
                    </template>

                    <!-- Localized Label Tabs -->
                    <div class="space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="block text-xs font-bold uppercase text-slate-500 tracking-wider">Badge Label (Multi-Language) *</span>
                            <div class="flex flex-wrap gap-1">
                                <template x-for="lang in languages" :key="lang.code">
                                    <button type="button"
                                            @click="activeLang = lang.code"
                                            class="px-2.5 py-1 rounded-lg text-[11px] font-bold uppercase transition cursor-pointer border"
                                            :class="activeLang === lang.code ? 'bg-primary text-white border-primary' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'">
                                        <span x-text="lang.code"></span>
                                    </button>
                                </template>
                            </div>
                        </div>

                        <template x-for="lang in languages" :key="'input-' + lang.code">
                            <div x-show="activeLang === lang.code">
                                <label :for="'badge_label_' + lang.code" class="block text-[11px] font-semibold text-slate-600 mb-1">
                                    <span x-text="lang.name + ' (' + lang.native_name + ')'"></span>
                                    <span x-show="lang.code === 'en'" class="text-rose-500">* Required</span>
                                </label>
                                <input type="text"
                                       :id="'badge_label_' + lang.code"
                                       :name="'label[' + lang.code + ']'"
                                       x-model="form.labels[lang.code]"
                                       :dir="lang.dir"
                                       :required="lang.code === 'en'"
                                       maxlength="120"
                                       placeholder="e.g. Direct Local Operator or DTCM License #{license}"
                                       class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs text-slate-800 outline-hidden focus:border-primary">
                            </div>
                        </template>
                        <p class="text-[11px] text-slate-400">
                            Tip: Leave non-English languages blank to fall back to English, or fill all 5 active locales. Token <code class="font-mono text-primary">{license}</code> automatically outputs <strong>{{ $licenseNumber }}</strong>.
                        </p>
                    </div>

                    <!-- Slug, Icon & Color Theme -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label for="badge_slug" class="block text-xs font-bold uppercase text-slate-500 tracking-wider mb-1.5">Slug (Optional)</label>
                            <input type="text"
                                   id="badge_slug"
                                   name="slug"
                                   x-model="form.slug"
                                   pattern="[a-z0-9-]*"
                                   placeholder="auto-generated"
                                   class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-mono text-slate-800 outline-hidden focus:border-primary">
                        </div>
                        <div>
                            <label for="badge_icon" class="block text-xs font-bold uppercase text-slate-500 tracking-wider mb-1.5">Icon *</label>
                            <select id="badge_icon"
                                    name="icon"
                                    x-model="form.icon"
                                    class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-800 bg-white outline-hidden focus:border-primary">
                                @foreach($iconOptions as $iconClass => $iconName)
                                    <option value="{{ $iconClass }}">{{ $iconName }} ({{ $iconClass }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="badge_color_theme" class="block text-xs font-bold uppercase text-slate-500 tracking-wider mb-1.5">Color Theme *</label>
                            <select id="badge_color_theme"
                                    name="color_theme"
                                    x-model="form.color_theme"
                                    class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-800 bg-white outline-hidden focus:border-primary">
                                @foreach($colorThemes as $themeKey => $themeCfg)
                                    <option value="{{ $themeKey }}">{{ $themeCfg['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <!-- Priority, Status & Scope -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label for="badge_priority" class="block text-xs font-bold uppercase text-slate-500 tracking-wider mb-1.5">Display Order *</label>
                            <input type="number"
                                   id="badge_priority"
                                   name="priority"
                                   x-model="form.priority"
                                   min="0"
                                   max="999"
                                   required
                                   class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs text-slate-800 outline-hidden focus:border-primary">
                        </div>
                        <div>
                            <label for="badge_status" class="block text-xs font-bold uppercase text-slate-500 tracking-wider mb-1.5">Status *</label>
                            <select id="badge_status"
                                    name="status"
                                    x-model="form.status"
                                    class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-800 bg-white outline-hidden focus:border-primary">
                                <option value="active">Active (Visible)</option>
                                <option value="inactive">Inactive (Hidden)</option>
                            </select>
                        </div>
                        <div>
                            <label for="badge_scope" class="block text-xs font-bold uppercase text-slate-500 tracking-wider mb-1.5">Tour Scope *</label>
                            <select id="badge_scope"
                                    name="scope"
                                    x-model="form.scope"
                                    class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-800 bg-white outline-hidden focus:border-primary">
                                <option value="all">All Active Tours</option>
                                <option value="specific_tours">Specific Tours Only</option>
                            </select>
                        </div>
                    </div>

                    <!-- Tour Checklist when scope === specific_tours -->
                    <div x-show="form.scope === 'specific_tours'" x-cloak class="rounded-2xl border border-slate-200 bg-slate-50 p-3.5 space-y-2">
                        <span class="block text-xs font-bold uppercase text-slate-500 tracking-wider">Select Target Tours *</span>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-44 overflow-y-auto">
                            @foreach($tours as $tourItem)
                                <label for="badge_tour_{{ $tourItem->id }}" class="flex items-center gap-2 p-2 rounded-xl bg-white border border-slate-200 text-xs text-slate-700 cursor-pointer hover:border-primary">
                                    <input type="checkbox"
                                           id="badge_tour_{{ $tourItem->id }}"
                                           name="tour_ids[]"
                                           value="{{ $tourItem->id }}"
                                           :checked="form.tour_ids.includes({{ (int) $tourItem->id }})"
                                           @change="toggleTourId({{ (int) $tourItem->id }}, $event.target.checked)"
                                           class="rounded border-slate-300 text-primary focus:ring-primary">
                                    <span class="truncate font-medium">{{ $tourItem->getTranslation('name', 'en') ?: $tourItem->slug }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" @click="closeModal()" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 text-xs font-bold cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" class="px-5 py-2 rounded-xl bg-primary hover:bg-primary-dark text-white text-xs font-bold shadow-xs transition cursor-pointer">
                            <span x-text="mode === 'create' ? 'Create Badge' : 'Save Changes'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script type="application/json" id="tourBadgesBootstrapJson">@json($bootstrapPayload)</script>
@endsection

@push('scripts')
<script>
window.tourBadgeManager = function () {
    const rawEl = document.getElementById('tourBadgesBootstrapJson');
    const bootstrap = rawEl ? JSON.parse(rawEl.textContent || '{}') : {};
    const statusMap = {};
    (bootstrap.badges || []).forEach((b) => {
        statusMap[b.id] = b.status;
    });

    const emptyLabels = () => {
        const out = {};
        (bootstrap.languages || [{ code: 'en' }]).forEach((l) => {
            out[l.code] = '';
        });
        return out;
    };

    return {
        languages: bootstrap.languages || [{ code: 'en', name: 'English', native_name: 'English', dir: 'ltr' }],
        themes: bootstrap.themes || {},
        licenseNumber: bootstrap.licenseNumber || '1430583',
        storeUrl: bootstrap.storeUrl || '',
        badges: bootstrap.badges || [],
        statusMap,
        activeCount: (bootstrap.badges || []).filter((b) => b.status === 'active').length,
        modalOpen: false,
        mode: 'create',
        activeLang: 'en',
        formAction: bootstrap.storeUrl || '',
        toast: { show: false, type: 'success', message: '' },
        form: {
            id: null,
            slug: '',
            labels: emptyLabels(),
            icon: 'bi-patch-check-fill',
            color_theme: 'primary',
            scope: 'all',
            tour_ids: [],
            priority: 10,
            status: 'active',
        },

        init() {},

        openCreate() {
            this.mode = 'create';
            this.activeLang = 'en';
            this.formAction = this.storeUrl;
            const nextPriority = this.badges.length > 0
                ? Math.max(...this.badges.map((b) => Number(b.priority || 0))) + 1
                : 1;
            this.form = {
                id: null,
                slug: '',
                labels: emptyLabels(),
                icon: 'bi-patch-check-fill',
                color_theme: 'primary',
                scope: 'all',
                tour_ids: [],
                priority: nextPriority,
                status: 'active',
            };
            this.modalOpen = true;
        },

        openEdit(badgeId) {
            const target = this.badges.find((b) => Number(b.id) === Number(badgeId));
            if (!target) return;
            this.mode = 'edit';
            this.activeLang = 'en';
            this.formAction = target.update_url;
            const labels = emptyLabels();
            Object.keys(target.labels || {}).forEach((loc) => {
                labels[loc] = target.labels[loc] || '';
            });
            this.form = {
                id: target.id,
                slug: target.slug || '',
                labels,
                icon: target.icon || 'bi-patch-check-fill',
                color_theme: target.color_theme || 'primary',
                scope: target.scope || 'all',
                tour_ids: Array.isArray(target.tour_ids) ? [...target.tour_ids] : [],
                priority: Number(target.priority || 0),
                status: this.statusMap[target.id] || target.status || 'active',
            };
            this.modalOpen = true;
        },

        closeModal() {
            this.modalOpen = false;
        },

        toggleTourId(tourId, checked) {
            const id = Number(tourId);
            if (checked) {
                if (!this.form.tour_ids.includes(id)) {
                    this.form.tour_ids.push(id);
                }
            } else {
                this.form.tour_ids = this.form.tour_ids.filter((item) => Number(item) !== id);
            }
        },

        currentTheme() {
            return this.themes[this.form.color_theme] || this.themes.primary || {
                pill_class: 'bg-primary/10 text-primary-accessible border border-primary/25',
                icon_class: 'text-primary',
            };
        },

        previewText() {
            const val = (this.form.labels[this.activeLang] || this.form.labels.en || 'Trust Badge Preview').trim();
            return val.replace(/\{license\}/g, this.licenseNumber);
        },

        async toggleStatus(badgeId) {
            const target = this.badges.find((b) => Number(b.id) === Number(badgeId));
            if (!target) return;
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            try {
                const res = await fetch(target.toggle_url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        'Accept': 'application/json',
                    },
                });
                const json = await res.json();
                if (!res.ok || !json.success) {
                    throw new Error(json.message || 'Could not toggle badge status.');
                }
                this.statusMap[badgeId] = json.status;
                this.activeCount = Object.values(this.statusMap).filter((s) => s === 'active').length;
                this.toast = { show: true, type: 'success', message: json.message || 'Status updated.' };
            } catch (err) {
                this.toast = { show: true, type: 'error', message: err.message || 'Request failed.' };
            }
        },
    };
};
</script>
@endpush
