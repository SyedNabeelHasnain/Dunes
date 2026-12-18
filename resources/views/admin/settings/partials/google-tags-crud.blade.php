@php
    $managedGoogleTags = $googleTags ?? collect();
    $previewMarkup = $headTagPreview ?? '';
    $activeTagsCount = $managedGoogleTags->where('is_active', true)->count();
    $directHeadCount = $managedGoogleTags->where('is_active', true)->where('injection_mode', 'head_async')->count();
@endphp

<!-- Managed Google Tags & Script Loader CRUD -->
<div class="rounded-2xl border border-slate-200 bg-white shadow-xs overflow-hidden mb-8" id="googleTagsCrudSection">
    <div class="px-6 py-4 border-b border-slate-100 bg-gradient-to-r from-slate-50 via-white to-blue-50/40 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div class="flex items-center gap-3.5">
            <div class="w-11 h-11 rounded-xl bg-blue-600 text-white flex items-center justify-center text-lg shadow-xs shrink-0">
                <i class="bi bi-code-square"></i>
            </div>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h5 class="text-sm sm:text-base font-extrabold text-slate-900 leading-tight">Google Tags &amp; Direct &lt;head&gt; Script Manager (CRUD)</h5>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">{{ $activeTagsCount }} Active</span>
                    @if($directHeadCount > 0)
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-800 border border-blue-200">Direct &lt;head&gt; Instant Verify</span>
                    @endif
                </div>
                <p class="text-xs text-slate-500 mt-0.5">Add, edit, toggle, reorder, or remove Google Ads (<code>AW-</code>), GA4 (<code>G-</code>), Google Tag (<code>GT-</code>), and GTM (<code>GTM-</code>) tags safely with Consent Mode v2 &amp; zero double-counting.</p>
            </div>
        </div>
        <div class="flex items-center gap-2 shrink-0">
            <button type="button" id="toggleHeadPreviewBtn" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 transition cursor-pointer">
                <i class="bi bi-eye"></i> Live &lt;head&gt; Preview
            </button>
            <button type="button" id="openCreateGoogleTagBtn" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-primary hover:bg-primary/90 text-xs font-extrabold text-white shadow-xs transition cursor-pointer">
                <i class="bi bi-plus-lg"></i> Add Google Tag
            </button>
        </div>
    </div>

    @php
        $hasActiveGtmInDirectMode = ($gTrackingMode ?? 'direct_gtag') === 'direct_gtag'
            && $managedGoogleTags->where('is_active', true)->where('tag_type', 'gtm')->isNotEmpty();
    @endphp
    @if($hasActiveGtmInDirectMode)
        <div class="mx-6 mt-4 p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 flex items-start gap-2.5">
            <i class="bi bi-info-circle-fill text-amber-600 mt-0.5 shrink-0"></i>
            <div>
                <strong>Multiple Containers Active in Direct gtag.js Mode:</strong> You have a Google Tag Manager container (<code>GTM-</code>) active while <strong>Event Routing Mode</strong> is set to <strong>Direct gtag.js</strong>. If you do not host extra third-party tags inside GTM, click <strong>Active → Paused</strong> on the GTM row below so Google Tag Assistant sees only one clean Google Tag (<code>AW-</code> + <code>G-</code>) with zero container overlap.
            </div>
        </div>
    @endif

    @if($errors->hasAny(['name', 'tag_id', 'tag_type', 'loader_endpoint', 'injection_mode', 'sort_order', 'notes']))
        <div class="mx-6 mt-4 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-800">
            <div class="font-extrabold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i> Could not save Google Tag:</div>
            <ul class="list-disc ps-5 space-y-0.5">
                @foreach(['name', 'tag_id', 'tag_type', 'loader_endpoint', 'injection_mode', 'sort_order', 'notes'] as $field)
                    @error($field)
                        <li>{{ $message }}</li>
                    @enderror
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Collapsible Live <head> Rendered Preview -->
    <div id="headTagPreviewPanel" class="hidden mx-6 mt-4 rounded-2xl border border-slate-800 bg-slate-950 text-slate-100 overflow-hidden">
        <div class="px-4 py-2.5 bg-slate-900 border-b border-slate-800 flex items-center justify-between">
            <span class="text-[11px] font-bold text-slate-300 flex items-center gap-1.5">
                <i class="bi bi-terminal text-emerald-400"></i> Exact &lt;head&gt; Output Emitted on Public Pages
            </span>
            <button type="button" id="copyHeadPreviewBtn" class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-[11px] font-bold text-slate-200 transition cursor-pointer">
                <i class="bi bi-clipboard me-1"></i> Copy
            </button>
        </div>
        <pre id="headTagPreviewCode" class="p-4 text-[11px] font-mono leading-relaxed overflow-x-auto text-emerald-300 whitespace-pre">{{ $previewMarkup }}</pre>
    </div>

    <!-- Tags CRUD Table -->
    <div class="overflow-x-auto mt-2">
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-50 text-[11px] uppercase tracking-wider text-slate-500 border-y border-slate-100">
                <tr>
                    <th class="px-5 py-3 font-bold">Tag &amp; Name</th>
                    <th class="px-4 py-3 font-bold">Tag ID</th>
                    <th class="px-4 py-3 font-bold">Script Loader</th>
                    <th class="px-4 py-3 font-bold">Injection Mode</th>
                    <th class="px-4 py-3 font-bold">Enhanced Conv.</th>
                    <th class="px-4 py-3 font-bold">Status</th>
                    <th class="px-5 py-3 font-bold text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($managedGoogleTags as $tag)
                    @php
                        $tagPayload = [
                            'id' => $tag->id,
                            'name' => $tag->name,
                            'tag_id' => $tag->tag_id,
                            'tag_type' => $tag->tag_type,
                            'loader_endpoint' => $tag->loader_endpoint,
                            'injection_mode' => $tag->injection_mode,
                            'enhanced_conversions' => (bool) $tag->enhanced_conversions,
                            'send_page_view' => (bool) $tag->send_page_view,
                            'is_primary' => (bool) $tag->is_primary,
                            'is_active' => (bool) $tag->is_active,
                            'sort_order' => (int) $tag->sort_order,
                            'notes' => (string) ($tag->notes ?? ''),
                            'update_url' => route('admin.settings.google.tags.update', $tag),
                        ];
                    @endphp
                    <tr class="hover:bg-slate-50/70 transition-colors">
                        <td class="px-5 py-3.5">
                            <div class="font-extrabold text-slate-900 flex items-center gap-1.5">
                                {{ $tag->name }}
                                @if($tag->is_primary)
                                    <span class="px-1.5 py-0.5 rounded bg-blue-100 text-blue-800 text-[10px] font-black uppercase tracking-wider">Primary</span>
                                @endif
                            </div>
                            @if(!empty($tag->notes))
                                <div class="text-[11px] text-slate-500 mt-0.5 max-w-xs truncate" title="{{ $tag->notes }}">{{ $tag->notes }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3.5 whitespace-nowrap">
                            <span class="font-mono font-bold text-slate-900 bg-slate-100 px-2 py-1 rounded-lg border border-slate-200">{{ $tag->tag_id }}</span>
                            <div class="text-[10px] font-semibold text-slate-500 mt-1">{{ $tag->typeLabel() }}</div>
                        </td>
                        <td class="px-4 py-3.5 whitespace-nowrap font-mono text-[11px] text-slate-700">
                            @if($tag->tag_type === 'gtm' || $tag->loader_endpoint === 'gtm')
                                <span class="px-2 py-0.5 rounded-md bg-purple-50 text-purple-800 border border-purple-200 font-bold">/gtm.js</span>
                            @else
                                <span class="px-2 py-0.5 rounded-md bg-sky-50 text-sky-800 border border-sky-200 font-bold">/gtag/js</span>
                            @endif
                        </td>
                        <td class="px-4 py-3.5 whitespace-nowrap">
                            @if($tag->injection_mode === 'head_async')
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                    <i class="bi bi-lightning-charge-fill"></i> Direct &lt;head&gt;
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                    <i class="bi bi-clock"></i> Deferred Idle
                                </span>
                            @endif
                        </td>
                        <td class="px-4 py-3.5 whitespace-nowrap">
                            @if($tag->tag_type === 'gtm')
                                <span class="text-[11px] text-slate-400">N/A</span>
                            @elseif($tag->enhanced_conversions)
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">ON</span>
                            @else
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-500 border border-slate-200">OFF</span>
                            @endif
                        </td>
                        <td class="px-4 py-3.5 whitespace-nowrap">
                            <form action="{{ route('admin.settings.google.tags.toggle', $tag) }}" method="POST" class="inline">
                                @csrf
                                <button type="submit" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-bold cursor-pointer transition {{ $tag->is_active ? 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200/70' : 'bg-amber-100 text-amber-800 hover:bg-amber-200/70' }}" title="Click to toggle status">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $tag->is_active ? 'bg-emerald-600' : 'bg-amber-600' }}"></span>
                                    {{ $tag->is_active ? 'Active' : 'Paused' }}
                                </button>
                            </form>
                        </td>
                        <td class="px-5 py-3.5 whitespace-nowrap text-right">
                            <div class="inline-flex items-center justify-end gap-1.5">
                                @if(! $tag->is_primary && $tag->tag_type !== 'gtm')
                                    <form action="{{ route('admin.settings.google.tags.set-primary', $tag) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="px-2.5 py-1.5 rounded-lg border border-blue-200 bg-blue-50 hover:bg-blue-100 text-[11px] font-bold text-blue-700 transition cursor-pointer" title="Use as primary <head> script loader">
                                            Set Primary
                                        </button>
                                    </form>
                                @endif
                                <button type="button"
                                        class="js-edit-google-tag px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-[11px] font-bold text-slate-700 transition cursor-pointer"
                                        data-tag-json="{{ e(json_encode($tagPayload)) }}">
                                    <i class="bi bi-pencil-square"></i> Edit
                                </button>
                                <form action="{{ route('admin.settings.google.tags.destroy', $tag) }}" method="POST" class="inline js-delete-google-tag-form" data-tag-id="{{ $tag->tag_id }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-[11px] font-bold text-rose-700 transition cursor-pointer" title="Delete tag">
                                        <i class="bi bi-trash3"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-6 py-8 text-center text-slate-500">
                            <div class="font-bold text-slate-700 mb-1">No managed Google Tags yet</div>
                            <div class="text-xs">Click <strong>Add Google Tag</strong> above and paste your Google Tag snippet (e.g. <code>AW-17859624049</code>) to configure instant <code>&lt;head&gt;</code> verification.</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<!-- Create / Edit Google Tag Modal -->
<div id="googleTagModal" class="hidden fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="googleTagModalTitle">
    <div id="googleTagModalBackdrop" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"></div>
    <div class="relative min-h-full flex items-center justify-center p-4">
        <div class="relative w-full max-w-2xl rounded-2xl bg-white shadow-2xl border border-slate-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 bg-slate-50 flex items-center justify-between">
                <div>
                    <h6 id="googleTagModalTitle" class="text-sm font-extrabold text-slate-900">Add Google Tag</h6>
                    <p class="text-[11px] text-slate-500 mt-0.5">Paste Google's tag snippet to auto-fill safely, or enter your Tag ID below.</p>
                </div>
                <button type="button" id="closeGoogleTagModalBtn" class="w-8 h-8 rounded-full bg-white border border-slate-200 text-slate-500 hover:text-slate-900 flex items-center justify-center cursor-pointer" aria-label="Close modal">
                    <i class="bi bi-x-lg text-xs"></i>
                </button>
            </div>

            <!-- Smart Google Snippet Parser (Safe Structured Extractor — Never Stores Raw JS) -->
            <div class="px-6 pt-5 pb-4 bg-blue-50/50 border-b border-blue-100">
                <label for="googleSnippetInput" class="block text-[11px] font-black uppercase tracking-wider text-blue-800 mb-1.5">
                    <i class="bi bi-magic me-1"></i> Paste Google Tag or Event Snippet (Auto-Extract)
                </label>
                <textarea id="googleSnippetInput" rows="3" class="w-full rounded-xl border border-blue-200 bg-white px-3 py-2 text-xs font-mono text-slate-800 placeholder-slate-400 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-hidden" placeholder='Paste e.g. <script async src="https://www.googletagmanager.com/gtm.js?id=AW-17859624049"></script> or an Event snippet with send_to'></textarea>
                <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                    <span class="text-[11px] text-slate-500">Extracts only validated Tag ID, script loader (<code>gtag/js</code> vs <code>gtm.js</code>), &amp; Conversion Label.</span>
                    <button type="button" id="extractGoogleSnippetBtn" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold transition cursor-pointer">
                        <i class="bi bi-cpu"></i> Extract Details
                    </button>
                </div>
                <div id="snippetParseFeedback" class="hidden mt-2.5 rounded-xl p-2.5 text-xs"></div>
            </div>

            <form id="googleTagCrudForm" action="{{ route('admin.settings.google.tags.store') }}" method="POST" class="p-6 space-y-4">
                @csrf
                <input type="hidden" name="_method" id="googleTagMethodField" value="POST" disabled>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="gtName" class="block text-xs font-bold text-slate-700 mb-1">Friendly Name <span class="text-rose-500">*</span></label>
                        <input type="text" name="name" id="gtName" required maxlength="120" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 focus:border-primary focus:ring-1 focus:ring-primary outline-hidden" placeholder="e.g. Google Ads Primary Tag">
                    </div>
                    <div>
                        <label for="gtTagId" class="block text-xs font-bold text-slate-700 mb-1">Google Tag ID <span class="text-rose-500">*</span></label>
                        <input type="text" name="tag_id" id="gtTagId" required maxlength="40" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs font-mono text-slate-800 focus:border-primary focus:ring-1 focus:ring-primary outline-hidden" placeholder="e.g. AW-17859624049 or G-7PF5SML0BT">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="gtTagType" class="block text-xs font-bold text-slate-700 mb-1">Tag Type</label>
                        <select name="tag_type" id="gtTagType" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs text-slate-800 focus:border-primary outline-hidden">
                            <option value="ads">Google Ads (AW-)</option>
                            <option value="ga4">Google Analytics 4 (G-)</option>
                            <option value="google_tag">Google Tag (GT-)</option>
                            <option value="gtm">Tag Manager (GTM-)</option>
                        </select>
                    </div>
                    <div>
                        <label for="gtLoaderEndpoint" class="block text-xs font-bold text-slate-700 mb-1">Script Loader Endpoint</label>
                        <select name="loader_endpoint" id="gtLoaderEndpoint" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs font-mono text-slate-800 focus:border-primary outline-hidden">
                            <option value="gtag">/gtag/js (Standard)</option>
                            <option value="gtm">/gtm.js (Unified/Container)</option>
                        </select>
                    </div>
                    <div>
                        <label for="gtInjectionMode" class="block text-xs font-bold text-slate-700 mb-1">Injection Mode</label>
                        <select name="injection_mode" id="gtInjectionMode" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs text-slate-800 focus:border-primary outline-hidden">
                            <option value="head_async">Direct &lt;head&gt; Async (Instant Verify)</option>
                            <option value="deferred_idle">Deferred Idle (requestIdleCallback)</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                    <label class="flex items-center gap-2.5 p-3 rounded-xl border border-slate-200 bg-slate-50/70 cursor-pointer">
                        <input type="hidden" name="enhanced_conversions" value="0">
                        <input type="checkbox" name="enhanced_conversions" id="gtEnhanced" value="1" checked class="rounded text-primary focus:ring-primary w-4 h-4">
                        <span class="text-xs font-bold text-slate-800">Enhanced Conversions (<code>allow_enhanced_conversions</code>)</span>
                    </label>
                    <label class="flex items-center gap-2.5 p-3 rounded-xl border border-slate-200 bg-slate-50/70 cursor-pointer">
                        <input type="hidden" name="send_page_view" value="0">
                        <input type="checkbox" name="send_page_view" id="gtSendPageView" value="1" class="rounded text-primary focus:ring-primary w-4 h-4">
                        <span class="text-xs font-bold text-slate-800">Send Page View (GA4 streams)</span>
                    </label>
                    <label class="flex items-center gap-2.5 p-3 rounded-xl border border-blue-200 bg-blue-50/50 cursor-pointer">
                        <input type="hidden" name="is_primary" value="0">
                        <input type="checkbox" name="is_primary" id="gtIsPrimary" value="1" class="rounded text-blue-600 focus:ring-blue-500 w-4 h-4">
                        <span class="text-xs font-bold text-blue-900">Primary &lt;head&gt; Loader Script</span>
                    </label>
                    <label class="flex items-center gap-2.5 p-3 rounded-xl border border-emerald-200 bg-emerald-50/50 cursor-pointer">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" id="gtIsActive" value="1" checked class="rounded text-emerald-600 focus:ring-emerald-500 w-4 h-4">
                        <span class="text-xs font-bold text-emerald-900">Active on Public Website</span>
                    </label>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="gtSortOrder" class="block text-xs font-bold text-slate-700 mb-1">Priority Order</label>
                        <input type="number" name="sort_order" id="gtSortOrder" min="0" max="999" value="10" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs text-slate-800 focus:border-primary outline-hidden">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="gtNotes" class="block text-xs font-bold text-slate-700 mb-1">Admin Notes (Optional)</label>
                        <input type="text" name="notes" id="gtNotes" maxlength="255" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs text-slate-800 focus:border-primary outline-hidden" placeholder="e.g. Dunes Discovery Tourism LLC account 239-224-5533">
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                    <button type="button" id="cancelGoogleTagModalBtn" class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit" id="saveGoogleTagSubmitBtn" class="px-5 py-2 rounded-xl bg-primary hover:bg-primary/90 text-xs font-extrabold text-white shadow-xs cursor-pointer">
                        Save Google Tag
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function initGoogleTagsCrud() {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initGoogleTagsCrud, { once: true });
        return;
    }
    const storeUrl = @json(route('admin.settings.google.tags.store'));
    const parseUrl = @json(route('admin.settings.google.tags.parse-snippet'));
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const modal = document.getElementById('googleTagModal');
    const form = document.getElementById('googleTagCrudForm');
    const methodField = document.getElementById('googleTagMethodField');
    const titleEl = document.getElementById('googleTagModalTitle');
    const submitBtn = document.getElementById('saveGoogleTagSubmitBtn');

    const fName = document.getElementById('gtName');
    const fTagId = document.getElementById('gtTagId');
    const fTagType = document.getElementById('gtTagType');
    const fLoader = document.getElementById('gtLoaderEndpoint');
    const fInjection = document.getElementById('gtInjectionMode');
    const fEnhanced = document.getElementById('gtEnhanced');
    const fPageView = document.getElementById('gtSendPageView');
    const fPrimary = document.getElementById('gtIsPrimary');
    const fActive = document.getElementById('gtIsActive');
    const fSort = document.getElementById('gtSortOrder');
    const fNotes = document.getElementById('gtNotes');

    const snippetInput = document.getElementById('googleSnippetInput');
    const snippetFeedback = document.getElementById('snippetParseFeedback');

    function openModal() {
        modal?.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    }

    function closeModal() {
        modal?.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    }

    function resetForCreate() {
        form.action = storeUrl;
        methodField.value = 'POST';
        methodField.disabled = true;
        titleEl.textContent = 'Add Google Tag';
        submitBtn.textContent = 'Save Google Tag';
        fName.value = '';
        fTagId.value = '';
        fTagType.value = 'ads';
        fLoader.value = 'gtag';
        fInjection.value = 'head_async';
        fEnhanced.checked = true;
        fPageView.checked = false;
        fPrimary.checked = false;
        fActive.checked = true;
        fSort.value = '10';
        fNotes.value = '';
        snippetInput.value = '';
        snippetFeedback.classList.add('hidden');
        snippetFeedback.innerHTML = '';
    }

    function populateForEdit(tag) {
        form.action = tag.update_url;
        methodField.value = 'PUT';
        methodField.disabled = false;
        titleEl.textContent = 'Edit Google Tag (' + tag.tag_id + ')';
        submitBtn.textContent = 'Update Google Tag';
        fName.value = tag.name || '';
        fTagId.value = tag.tag_id || '';
        fTagType.value = tag.tag_type || 'ads';
        fLoader.value = tag.loader_endpoint || 'gtag';
        fInjection.value = tag.injection_mode || 'head_async';
        fEnhanced.checked = !!tag.enhanced_conversions;
        fPageView.checked = !!tag.send_page_view;
        fPrimary.checked = !!tag.is_primary;
        fActive.checked = !!tag.is_active;
        fSort.value = String(tag.sort_order ?? 10);
        fNotes.value = tag.notes || '';
        snippetInput.value = '';
        snippetFeedback.classList.add('hidden');
        snippetFeedback.innerHTML = '';
    }

    document.getElementById('openCreateGoogleTagBtn')?.addEventListener('click', function() {
        resetForCreate();
        openModal();
    });

    document.querySelectorAll('.js-edit-google-tag').forEach(function(btn) {
        btn.addEventListener('click', function() {
            try {
                const payload = JSON.parse(btn.getAttribute('data-tag-json') || '{}');
                populateForEdit(payload);
                openModal();
            } catch (e) {}
        });
    });

    document.querySelectorAll('.js-delete-google-tag-form').forEach(function(delForm) {
        delForm.addEventListener('submit', function(e) {
            const tid = delForm.getAttribute('data-tag-id') || 'this tag';
            if (!window.confirm('Remove Google Tag ' + tid + ' from live injection?')) {
                e.preventDefault();
            }
        });
    });

    document.getElementById('closeGoogleTagModalBtn')?.addEventListener('click', closeModal);
    document.getElementById('cancelGoogleTagModalBtn')?.addEventListener('click', closeModal);
    document.getElementById('googleTagModalBackdrop')?.addEventListener('click', closeModal);

    document.getElementById('toggleHeadPreviewBtn')?.addEventListener('click', function() {
        document.getElementById('headTagPreviewPanel')?.classList.toggle('hidden');
    });

    document.getElementById('copyHeadPreviewBtn')?.addEventListener('click', async function() {
        const text = document.getElementById('headTagPreviewCode')?.textContent || '';
        try {
            await navigator.clipboard.writeText(text);
            this.innerHTML = '<i class="bi bi-check2 me-1"></i> Copied';
            setTimeout(() => { this.innerHTML = '<i class="bi bi-clipboard me-1"></i> Copy'; }, 1800);
        } catch (e) {}
    });

    fTagId?.addEventListener('input', function() {
        const val = this.value.trim().toUpperCase();
        if (val.startsWith('AW-')) { fTagType.value = 'ads'; }
        else if (val.startsWith('GTM-')) { fTagType.value = 'gtm'; fLoader.value = 'gtm'; }
        else if (val.startsWith('GT-')) { fTagType.value = 'google_tag'; }
        else if (val.startsWith('G-')) { fTagType.value = 'ga4'; fPageView.checked = true; }
    });

    document.getElementById('extractGoogleSnippetBtn')?.addEventListener('click', async function() {
        const raw = (snippetInput?.value || '').trim();
        if (!raw) {
            snippetFeedback.className = 'mt-2.5 rounded-xl p-2.5 text-xs bg-amber-50 border border-amber-200 text-amber-900';
            snippetFeedback.textContent = 'Paste a Google Tag or Event Snippet first.';
            snippetFeedback.classList.remove('hidden');
            return;
        }

        const btn = this;
        const orig = btn.innerHTML;
        btn.disabled = true;
        btn.textContent = 'Extracting...';

        try {
            const res = await fetch(parseUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({ snippet: raw })
            });
            const data = await res.json();
            snippetFeedback.classList.remove('hidden');

            if (res.ok && data.found) {
                if (data.tag_id) fTagId.value = data.tag_id;
                if (data.tag_type) fTagType.value = data.tag_type;
                if (data.loader_endpoint) fLoader.value = data.loader_endpoint;
                if (data.injection_mode) fInjection.value = data.injection_mode;
                if (!fName.value.trim() && data.suggested_name) fName.value = data.suggested_name;
                fEnhanced.checked = data.tag_type === 'ads' ? (data.enhanced_conversions !== false) : false;
                fPageView.checked = data.tag_type === 'ga4';

                snippetFeedback.className = 'mt-2.5 rounded-xl p-3 text-xs bg-emerald-50 border border-emerald-200 text-emerald-900 space-y-2';
                let msg = 'Extracted ' + (data.tag_id || 'tag') + ' using /' + (data.loader_endpoint === 'gtm' ? 'gtm.js' : 'gtag/js') + ' loader.';
                snippetFeedback.textContent = msg;

                if (data.conversion_label) {
                    const row = document.createElement('div');
                    row.className = 'flex flex-wrap items-center gap-2 pt-1';
                    const code = document.createElement('code');
                    code.className = 'px-2 py-0.5 rounded bg-white border border-emerald-300 font-mono font-bold text-emerald-900';
                    code.textContent = 'Label: ' + data.conversion_label;
                    row.appendChild(code);

                    const applyBooking = document.createElement('button');
                    applyBooking.type = 'button';
                    applyBooking.className = 'px-2.5 py-1 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-[11px] font-bold cursor-pointer';
                    applyBooking.textContent = 'Fill Booking Label';
                    applyBooking.addEventListener('click', function() {
                        const target = document.getElementById('google_conversion_label');
                        if (target) { target.value = data.conversion_label; closeModal(); target.focus(); }
                    });
                    row.appendChild(applyBooking);

                    const applyWa = document.createElement('button');
                    applyWa.type = 'button';
                    applyWa.className = 'px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-[11px] font-bold cursor-pointer';
                    applyWa.textContent = 'Fill WhatsApp Label';
                    applyWa.addEventListener('click', function() {
                        const target = document.getElementById('google_ads_label_whatsapp');
                        if (target) { target.value = data.conversion_label; closeModal(); target.focus(); }
                    });
                    row.appendChild(applyWa);

                    snippetFeedback.appendChild(row);
                }
            } else {
                snippetFeedback.className = 'mt-2.5 rounded-xl p-2.5 text-xs bg-rose-50 border border-rose-200 text-rose-900';
                snippetFeedback.textContent = data.message || 'Could not detect a valid Google Tag ID or Conversion Label.';
            }
        } catch (e) {
            snippetFeedback.className = 'mt-2.5 rounded-xl p-2.5 text-xs bg-rose-50 border border-rose-200 text-rose-900';
            snippetFeedback.textContent = 'Network error while parsing snippet.';
        } finally {
            btn.disabled = false;
            btn.innerHTML = orig;
        }
    });

    // Smart auto-extractor when pasting full Google Ads Event Snippets directly into Conversion Label inputs
    ['google_conversion_label', 'google_ads_label_whatsapp'].forEach(function(inputId) {
        const input = document.getElementById(inputId);
        if (!input) return;
        input.addEventListener('paste', function(e) {
            const pasted = (e.clipboardData || window.clipboardData)?.getData('text') || '';
            if (!pasted) return;
            const sendToMatch = pasted.match(/['"]?send_to['"]?\s*[:=]\s*['"]?AW-\d+\/([A-Za-z0-9_-]{10,40})['"]?/i)
                || pasted.match(/\bAW-\d+\/([A-Za-z0-9_-]{10,40})\b/i);
            if (sendToMatch && sendToMatch[1]) {
                e.preventDefault();
                input.value = sendToMatch[1].trim();
                input.classList.remove('border-rose-400', 'bg-rose-50/30');
                input.classList.add('border-emerald-400', 'bg-emerald-50/40');
            }
        });
    });
})();
</script>
