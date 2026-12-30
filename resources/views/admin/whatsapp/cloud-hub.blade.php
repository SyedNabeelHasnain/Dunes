@extends('layouts.admin')

@section('page_title', 'WhatsApp Business Cloud API & Auto-Responder Hub')

@section('content')
@php
    $tab = $activeTab ?? 'inbox';
    $hasComposePrefill = ! empty($composePrefill['phone'] ?? '');
    $dayLabels = [0 => 'Sun', 1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat'];
    $tplCatalogJson = \Illuminate\Support\Js::from($templatesCatalog ?? []);
@endphp

<div class="space-y-6" x-data="{ showQuickCompose: {{ $hasComposePrefill ? 'true' : 'false' }}, sendMode: '{{ $activeConversation && $activeConversation->hasOpenServiceWindow() && ! $hasComposePrefill ? 'text' : ($approvedTemplates->isNotEmpty() ? 'template' : 'text') }}', quickSendMode: '{{ $approvedTemplates->isNotEmpty() ? 'template' : 'text' }}', quickTplId: '', replyTplId: '', templatesCatalog: {{ $tplCatalogJson }}, getTpl(id) { return id && this.templatesCatalog[String(id)] ? this.templatesCatalog[String(id)] : null; }, editAccountId: null, editRuleId: null }">

    <!-- Top Header & Actions -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="flex items-start gap-3.5">
            <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center text-2xl shadow-sm shrink-0">
                <i class="bi bi-whatsapp"></i>
            </div>
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h1 class="text-xl font-black text-slate-900 tracking-tight">Meta WhatsApp Business Cloud API Hub</h1>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-emerald-50 text-emerald-700 border border-emerald-200">Graph v25.0</span>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">Universal Multi-Company CRUD</span>
                </div>
                <p class="text-xs text-slate-500 mt-1">Manage configurable Meta Business WABA credentials, sync approved templates, automate 24/7 inbound auto-replies &amp; lifecycle notifications, and chat via two-way inbox.</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if($canSendMessages)
                <button type="button" @click="showQuickCompose = !showQuickCompose" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition cursor-pointer">
                    <i class="bi bi-send-plus-fill"></i> Direct Quick Send
                </button>
            @endif
            <a href="{{ route('admin.whatsapp.settings') }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold transition">
                <i class="bi bi-link-45deg"></i> Click-to-Chat (wa.me)
            </a>
            <a href="{{ route('admin.settings.meta') }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold transition">
                <i class="bi bi-facebook text-blue-600"></i> Meta Pixel &amp; CAPI
            </a>
        </div>
    </div>

    @if(! $tablesReady)
        <div class="rounded-2xl border border-amber-300 bg-amber-50 p-6 text-sm text-amber-900">
            <div class="font-black text-base mb-1"><i class="bi bi-database-exclamation me-1.5"></i> Database Migrations Required</div>
            <p class="text-xs">The WhatsApp Business Cloud API database tables have not been migrated yet. Run <code>php artisan migrate</code> or trigger Run Migrations from Admin Settings.</p>
        </div>
    @else

    <!-- Flash Alerts -->
    @if(session('success'))
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-800 flex items-center gap-2">
            <i class="bi bi-check-circle-fill text-emerald-600 text-base shrink-0"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if(session('error'))
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-800 flex items-center gap-2">
            <i class="bi bi-exclamation-octagon-fill text-rose-600 text-base shrink-0"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif
    @if($errors->any())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-800">
            <div class="font-black mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i> Please check the highlighted fields:</div>
            <ul class="list-disc ps-5 space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Live KPI Strip -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-3.5">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
            <div class="text-[10px] font-black uppercase tracking-wider text-slate-400">Active Cloud Accounts</div>
            <div class="text-2xl font-black text-slate-900 mt-1">{{ $stats['active_accounts'] }} <span class="text-xs font-semibold text-slate-400">/ {{ $accounts->count() }}</span></div>
            <div class="text-[11px] text-emerald-600 font-semibold mt-0.5">{{ $stats['active_accounts'] > 0 ? 'API Armed & Ready' : 'Awaiting Meta Setup' }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
            <div class="text-[10px] font-black uppercase tracking-wider text-slate-400">Open 24h Windows</div>
            <div class="text-2xl font-black text-emerald-600 mt-1">{{ $stats['open_service_windows'] }}</div>
            <div class="text-[11px] text-slate-500 mt-0.5">{{ $stats['unread_conversations'] }} unread thread(s)</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
            <div class="text-[10px] font-black uppercase tracking-wider text-slate-400">Cloud Messages</div>
            <div class="text-2xl font-black text-slate-900 mt-1">{{ number_format($stats['total_sent']) }} <span class="text-xs font-bold text-sky-600">/ {{ number_format($stats['total_received']) }}</span></div>
            <div class="text-[11px] text-slate-500 mt-0.5">Sent / Received total</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
            <div class="text-[10px] font-black uppercase tracking-wider text-slate-400">Approved Templates</div>
            <div class="text-2xl font-black text-indigo-600 mt-1">{{ $stats['approved_templates'] }} <span class="text-xs font-semibold text-slate-400">/ {{ $templates->count() }}</span></div>
            <div class="text-[11px] text-slate-500 mt-0.5">Synced from Meta WABA</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs col-span-2 md:col-span-1">
            <div class="text-[10px] font-black uppercase tracking-wider text-slate-400">Active Automations</div>
            <div class="text-2xl font-black text-amber-600 mt-1">{{ $stats['active_rules'] }} <span class="text-xs font-semibold text-slate-400">/ {{ $rules->count() }}</span></div>
            <div class="text-[11px] text-slate-500 mt-0.5">Auto-responder &amp; alerts</div>
        </div>
    </div>

    <!-- Collapsible Quick Direct Send Drawer (Works from anywhere: Bookings, Customer 360, or Ad-Hoc) -->
    @if($canSendMessages)
    <div x-show="showQuickCompose" x-cloak class="bg-white rounded-2xl border-2 border-emerald-200 shadow-sm p-5">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h2 class="text-sm font-black text-slate-900 flex items-center gap-2">
                    <i class="bi bi-send-check-fill text-emerald-600"></i> Direct Send via Meta WhatsApp Cloud API
                </h2>
                <p class="text-[11px] text-slate-500">Send an approved Meta template to any customer phone anytime (or free-form text if the guest messaged you within the last 24 hours).</p>
            </div>
            <button type="button" @click="showQuickCompose = false" class="text-slate-400 hover:text-slate-700 p-1 cursor-pointer" aria-label="Close Direct Quick Send">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <form action="{{ route('admin.whatsapp-cloud.send') }}" method="POST" class="space-y-4">
            @csrf
            <input type="hidden" name="booking_id" value="{{ $composePrefill['booking_id'] ?? '' }}">
            <input type="hidden" name="whatsapp_inquiry_id" value="{{ $composePrefill['inquiry_id'] ?? '' }}">

            <div class="grid grid-cols-1 md:grid-cols-4 gap-3.5">
                <div>
                    <label for="qs_account_id" class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Sender Cloud Account</label>
                    <select name="account_id" id="qs_account_id" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 outline-hidden focus:border-emerald-500">
                        <option value="">Default Active Account</option>
                        @foreach($accounts->where('is_active', true) as $acc)
                            <option value="{{ $acc->id }}">{{ $acc->name }} ({{ $acc->display_phone_number ?: $acc->phone_number_id }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="qs_recipient_phone" class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Recipient Phone (E.164) *</label>
                    <input type="text" name="recipient_phone" id="qs_recipient_phone" value="{{ old('recipient_phone', $composePrefill['phone'] ?? '') }}" placeholder="+971501234567" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono text-slate-800 outline-hidden focus:border-emerald-500">
                </div>
                <div>
                    <label for="qs_customer_name" class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Guest Name (Optional)</label>
                    <input type="text" name="customer_name" id="qs_customer_name" value="{{ old('customer_name', $composePrefill['name'] ?? '') }}" placeholder="Guest Name" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 outline-hidden focus:border-emerald-500">
                </div>
                <div>
                    <label for="qs_send_mode" class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Message Type *</label>
                    <select name="send_mode" id="qs_send_mode" x-model="quickSendMode" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 outline-hidden focus:border-emerald-500">
                        <option value="template">Approved Meta Template (Anytime)</option>
                        <option value="text">Free-Form Text (Within 24h Window)</option>
                        <option value="interactive_buttons">Interactive Quick-Reply Buttons (Within 24h)</option>
                    </select>
                </div>
            </div>

            <div x-show="quickSendMode === 'template'" class="grid grid-cols-1 md:grid-cols-2 gap-3.5 bg-slate-50 p-4 rounded-xl border border-slate-200/80">
                <div class="space-y-2.5">
                    <div>
                        <label for="qs_template_id" class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Select Meta Template *</label>
                        <select name="template_id" id="qs_template_id" x-model="quickTplId" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 outline-hidden focus:border-emerald-500">
                            <option value="">-- Choose Approved Template --</option>
                            @foreach($templates as $tpl)
                                <option value="{{ $tpl->id }}">[{{ $tpl->status }}] {{ $tpl->name }} ({{ $tpl->language }}) · {{ $tpl->category }}{{ $tpl->header_format === 'DOCUMENT' ? ' · PDF Header' : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <template x-if="getTpl(quickTplId)">
                        <div class="rounded-xl bg-white border border-slate-200 p-3 text-[11px] text-slate-700 space-y-1">
                            <div class="flex items-center justify-between">
                                <span class="font-black uppercase text-[10px] text-slate-400">Live Template Preview</span>
                                <span x-show="getTpl(quickTplId).header_format === 'DOCUMENT'" class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-bold text-[10px]">DOCUMENT / PDF Header</span>
                            </div>
                            <p class="whitespace-pre-line leading-relaxed" x-text="getTpl(quickTplId).body_text"></p>
                        </div>
                    </template>
                    @if(! empty($composePrefill['booking_id']))
                        <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
                            <input type="checkbox" name="attach_booking_voucher_pdf" id="qs_attach_pdf" value="1" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                            <span>Attach live Booking #{{ $composePrefill['booking_id'] }} PDF Ticket Voucher (requires DOCUMENT header)</span>
                        </label>
                    @endif
                </div>
                <div>
                    <template x-if="getTpl(quickTplId) && getTpl(quickTplId).indices.length > 0">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <template x-for="idx in getTpl(quickTplId).indices" :key="'qs_var_' + idx">
                                <div>
                                    <label :for="'qs_param_' + idx" class="block text-[10px] font-bold text-slate-500 mb-1" x-text="'Variable {' + '{' + idx + '}' + '}'"></label>
                                    <input type="text" name="template_params[]" :id="'qs_param_' + idx" :placeholder="'Value for {' + '{' + idx + '}' + '}'" required class="w-full rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-800 outline-hidden focus:border-emerald-500">
                                </div>
                            </template>
                        </div>
                    </template>
                    <template x-if="!getTpl(quickTplId)">
                        <div class="h-full flex items-center justify-center rounded-xl border border-dashed border-slate-200 bg-white/60 p-4 text-[11px] text-slate-400 text-center">
                            Select a Meta template to inspect its body and fill its exact dynamic variables.
                        </div>
                    </template>
                    <template x-if="getTpl(quickTplId) && getTpl(quickTplId).indices.length === 0">
                        <div class="h-full flex items-center justify-center rounded-xl border border-emerald-200 bg-emerald-50/50 p-4 text-[11px] font-semibold text-emerald-700 text-center">
                            This template requires zero dynamic variables — ready to send immediately.
                        </div>
                    </template>
                </div>
            </div>

            <div x-show="quickSendMode !== 'template'" class="space-y-3 bg-slate-50 p-4 rounded-xl border border-slate-200/80">
                <div>
                    <label for="qs_message_body" class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Message Body *</label>
                    <textarea name="message_body" id="qs_message_body" rows="3" placeholder="Type your WhatsApp reply..." class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 outline-hidden focus:border-emerald-500"></textarea>
                </div>
                <div x-show="quickSendMode === 'interactive_buttons'">
                    <label for="qs_quick_buttons" class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Quick-Reply Buttons (1 per line, max 3 buttons, max 20 chars each)</label>
                    <textarea name="quick_reply_buttons" id="qs_quick_buttons" rows="2" placeholder="Prices &amp; Packages&#10;Confirm Pickup&#10;Speak to Agent" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 outline-hidden focus:border-emerald-500"></textarea>
                </div>
            </div>

            <div class="flex justify-end gap-2">
                <button type="button" @click="showQuickCompose = false" class="px-4 py-2 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">Cancel</button>
                <button type="submit" class="inline-flex items-center gap-1.5 px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs cursor-pointer">
                    <i class="bi bi-whatsapp"></i> Send via Cloud API Now
                </button>
            </div>
        </form>
    </div>
    @endif

    <!-- Tab Navigation -->
    <div class="border-b border-slate-200 flex items-center gap-1 overflow-x-auto pb-px">
        @php
            $tabs = [
                'inbox' => ['label' => 'Two-Way Inbox', 'icon' => 'bi-chat-left-text-fill', 'badge' => $stats['unread_conversations']],
                'accounts' => ['label' => 'Cloud API Accounts', 'icon' => 'bi-plug-fill', 'badge' => $accounts->count()],
                'templates' => ['label' => 'Meta Templates', 'icon' => 'bi-file-earmark-richtext-fill', 'badge' => $templates->count()],
                'automations' => ['label' => 'Auto-Responder & Automations', 'icon' => 'bi-robot', 'badge' => $rules->count()],
                'logs' => ['label' => 'Delivery Audit Log', 'icon' => 'bi-journal-check', 'badge' => null],
            ];
        @endphp
        @foreach($tabs as $tKey => $tMeta)
            <a href="{{ route('admin.whatsapp-cloud.index', ['tab' => $tKey]) }}"
               class="inline-flex items-center gap-2 px-4 py-2.5 text-xs font-bold border-b-2 whitespace-nowrap transition {{ $tab === $tKey ? 'border-emerald-600 text-emerald-700 bg-emerald-50/50 rounded-t-xl' : 'border-transparent text-slate-500 hover:text-slate-800 hover:bg-slate-50 rounded-t-xl' }}">
                <i class="bi {{ $tMeta['icon'] }}"></i>
                <span>{{ $tMeta['label'] }}</span>
                @if($tMeta['badge'] !== null)
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-extrabold {{ $tab === $tKey ? 'bg-emerald-600 text-white' : 'bg-slate-200 text-slate-700' }}">{{ $tMeta['badge'] }}</span>
                @endif
            </a>
        @endforeach
    </div>

    {{-- ===================================================================== --}}
    {{-- TAB 1: TWO-WAY LIVE CLOUD INBOX                                       --}}
    {{-- ===================================================================== --}}
    @if($tab === 'inbox')
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <!-- Left Conversations Rail -->
        <div class="lg:col-span-4 bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden flex flex-col max-h-[720px]">
            <form method="GET" action="{{ route('admin.whatsapp-cloud.index') }}" class="p-3.5 border-b border-slate-100 bg-slate-50/70 space-y-2">
                <input type="hidden" name="tab" value="inbox">
                <div class="flex gap-2">
                    <label for="inbox_search" class="sr-only">Search conversations</label>
                    <input type="text" name="search" id="inbox_search" value="{{ request('search') }}" placeholder="Search guest name, phone, message..." class="flex-1 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-800 outline-hidden focus:border-emerald-500">
                    <button type="submit" class="px-3 py-1.5 rounded-xl bg-slate-800 text-white text-xs font-bold hover:bg-slate-900 cursor-pointer" aria-label="Search"><i class="bi bi-search"></i></button>
                </div>
                <div class="flex items-center gap-1.5 text-[11px]">
                    @foreach(['all' => 'All', 'open' => 'Open', 'pending' => 'Pending', 'resolved' => 'Resolved'] as $stVal => $stLbl)
                        <a href="{{ route('admin.whatsapp-cloud.index', array_merge(request()->query(), ['tab' => 'inbox', 'status' => $stVal])) }}"
                           class="px-2.5 py-1 rounded-lg font-bold transition {{ request('status', 'all') === $stVal ? 'bg-emerald-600 text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-100' }}">{{ $stLbl }}</a>
                    @endforeach
                </div>
            </form>

            <div class="divide-y divide-slate-100 overflow-y-auto flex-1">
                @forelse($conversations as $conv)
                    @php
                        $isSelected = $activeConversation && $activeConversation->id === $conv->id;
                        $windowOpen = $conv->hasOpenServiceWindow();
                    @endphp
                    <a href="{{ route('admin.whatsapp-cloud.index', ['tab' => 'inbox', 'conversation_id' => $conv->id, 'status' => request('status', 'all')]) }}"
                       class="block px-4 py-3 transition {{ $isSelected ? 'bg-emerald-50/80 border-s-4 border-emerald-600' : 'hover:bg-slate-50' }}">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="text-xs font-black text-slate-900 truncate flex items-center gap-1.5">
                                    <span>{{ $conv->customer_name ?: $conv->customer_phone }}</span>
                                    @if($conv->opted_out)
                                        <span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-rose-100 text-rose-700">STOP</span>
                                    @endif
                                </div>
                                <div class="text-[11px] font-mono text-slate-500">{{ $conv->customer_phone }}</div>
                            </div>
                            <div class="text-right shrink-0">
                                <div class="text-[10px] text-slate-400">{{ $conv->last_message_at?->diffForHumans(null, true) ?? '' }}</div>
                                @if($conv->unread_count > 0)
                                    <span class="inline-block mt-1 px-1.5 py-0.2 rounded-full bg-emerald-600 text-white text-[10px] font-black">{{ $conv->unread_count }}</span>
                                @endif
                            </div>
                        </div>
                        <p class="text-[11px] text-slate-600 truncate mt-1.5">{{ $conv->last_message_preview ?: 'No messages yet' }}</p>
                        <div class="flex items-center gap-1.5 mt-2 flex-wrap">
                            <span class="px-1.5 py-0.5 rounded text-[9px] font-bold {{ $windowOpen ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500' }}">
                                {{ $windowOpen ? '24h Open' : 'Template Only' }}
                            </span>
                            @if($conv->hasOpenFreeEntryWindow())
                                <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-blue-100 text-blue-800">72h Ad Free</span>
                            @endif
                            @if($conv->booking)
                                <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-100 text-amber-800">#{{ $conv->booking->reference }}</span>
                            @endif
                        </div>
                    </a>
                @empty
                    <div class="p-8 text-center space-y-2">
                        <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center text-xl mx-auto"><i class="bi bi-chat-square-dots"></i></div>
                        <div class="text-xs font-bold text-slate-700">No Cloud API Conversations Yet</div>
                        <p class="text-[11px] text-slate-500">Incoming customer messages via Meta Webhooks and outbound Cloud API messages will appear here in real time.</p>
                    </div>
                @endforelse
            </div>
        </div>

        <!-- Right Active Thread & Composer -->
        <div class="lg:col-span-8 bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden flex flex-col min-h-[560px] max-h-[720px]">
            @if($activeConversation)
                <!-- Conversation Header -->
                <div class="px-5 py-3.5 border-b border-slate-200/80 bg-slate-50/80 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="text-sm font-black text-slate-900">{{ $activeConversation->customer_name ?: $activeConversation->customer_phone }}</h2>
                            <span class="text-xs font-mono text-slate-500">{{ $activeConversation->customer_phone }}</span>
                            @if($activeConversation->hasOpenServiceWindow())
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                    24h Window Open · expires {{ $activeConversation->service_window_expires_at?->diffForHumans() }}
                                </span>
                            @else
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                    24h Window Closed · Approved Template Required
                                </span>
                            @endif
                            @if($activeConversation->opted_out)
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-200">Opted Out (STOP)</span>
                            @endif
                        </div>
                        <div class="flex items-center gap-3 mt-1 text-[11px] text-slate-500">
                            <span>Account: <strong>{{ $activeConversation->account?->name ?? 'Default' }}</strong></span>
                            @if($activeConversation->booking)
                                <a href="{{ route('admin.bookings.show', $activeConversation->booking->id) }}" class="text-primary font-bold hover:underline">Booking #{{ $activeConversation->booking->reference }} ({{ $activeConversation->booking->status }})</a>
                            @endif
                            @if($activeConversation->inquiry)
                                <a href="{{ route('admin.whatsapp.leads', ['search' => $activeConversation->inquiry->ref_code]) }}" class="text-emerald-700 font-bold hover:underline">Lead #{{ $activeConversation->inquiry->ref_code }}</a>
                            @endif
                        </div>
                    </div>

                    @if($canSendMessages)
                    <div class="flex items-center gap-2">
                        <form action="{{ route('admin.whatsapp-cloud.inbox.status', $activeConversation->id) }}" method="POST" class="inline-flex items-center gap-1">
                            @csrf
                            <label for="conv_status_select" class="sr-only">Conversation Status</label>
                            <select name="status" id="conv_status_select" onchange="this.form.submit()" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-700">
                                @foreach(['open' => 'Open', 'pending' => 'Pending', 'resolved' => 'Resolved', 'archived' => 'Archived'] as $sK => $sL)
                                    <option value="{{ $sK }}" {{ $activeConversation->status === $sK ? 'selected' : '' }}>{{ $sL }}</option>
                                @endforeach
                            </select>
                        </form>
                        <form action="{{ route('admin.whatsapp-cloud.inbox.toggle-opt-out', $activeConversation->id) }}" method="POST" class="inline">
                            @csrf
                            <button type="submit" class="px-2.5 py-1 rounded-lg border text-[11px] font-bold cursor-pointer {{ $activeConversation->opted_out ? 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100' : 'border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100' }}">
                                {{ $activeConversation->opted_out ? 'Re-Subscribe' : 'Mark Opt-Out' }}
                            </button>
                        </form>
                    </div>
                    @endif
                </div>

                <!-- Messages Transcript -->
                <div class="flex-1 overflow-y-auto p-5 space-y-3 bg-slate-50/40">
                    @forelse($activeMessages as $msg)
                        @php $isOut = $msg->direction === 'outbound'; @endphp
                        <div class="flex {{ $isOut ? 'justify-end' : 'justify-start' }}">
                            <div class="max-w-[82%] rounded-2xl px-4 py-2.5 shadow-2xs border {{ $isOut ? 'bg-emerald-600 text-white border-emerald-700 rounded-br-sm' : 'bg-white text-slate-800 border-slate-200 rounded-bl-sm' }}">
                                <div class="flex items-center gap-2 mb-1 text-[10px] {{ $isOut ? 'text-emerald-100' : 'text-slate-400' }}">
                                    <span class="font-bold uppercase">{{ $msg->message_type }}</span>
                                    @if($msg->template_name)
                                        <span class="font-mono">({{ $msg->template_name }})</span>
                                    @endif
                                    @if($msg->is_automated)
                                        <span class="px-1.5 py-0.2 rounded bg-black/15 font-bold">AUTO</span>
                                    @endif
                                </div>
                                <div class="text-xs whitespace-pre-line leading-relaxed">{{ $msg->body_text }}</div>
                                @if($msg->media_filename)
                                    <div class="mt-1.5 inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold {{ $isOut ? 'bg-white/15 text-white' : 'bg-slate-100 text-slate-700' }}">
                                        <i class="bi bi-paperclip"></i> {{ $msg->media_filename }}
                                    </div>
                                @endif
                                @if($msg->error_message)
                                    <div class="mt-1.5 text-[10px] font-bold {{ $isOut ? 'bg-rose-900/40 text-rose-100' : 'bg-rose-50 text-rose-700' }} px-2 py-1 rounded">
                                        <i class="bi bi-exclamation-circle me-1"></i>{{ $msg->error_message }}
                                    </div>
                                @endif
                                <div class="flex items-center justify-end gap-1.5 mt-1 text-[10px] {{ $isOut ? 'text-emerald-100/90' : 'text-slate-400' }}">
                                    <span>{{ $msg->created_at?->format('M j, H:i') }}</span>
                                    @if($isOut)
                                        @if($msg->status === 'read')
                                            <i class="bi bi-check2-all text-sky-200" title="Read"></i>
                                        @elseif($msg->status === 'delivered')
                                            <i class="bi bi-check2-all" title="Delivered"></i>
                                        @elseif($msg->status === 'sent')
                                            <i class="bi bi-check2" title="Sent"></i>
                                        @elseif($msg->status === 'failed')
                                            <i class="bi bi-x-circle-fill text-rose-200" title="Failed"></i>
                                        @endif
                                    @endif
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="text-center py-10 text-xs text-slate-400">No messages recorded in this thread yet.</div>
                    @endforelse
                </div>

                <!-- Reply Composer -->
                @if($canSendMessages)
                <form action="{{ route('admin.whatsapp-cloud.send') }}" method="POST" class="p-4 border-t border-slate-200 bg-white space-y-2.5">
                    @csrf
                    <input type="hidden" name="conversation_id" value="{{ $activeConversation->id }}">
                    <input type="hidden" name="account_id" value="{{ $activeConversation->account_id }}">
                    <input type="hidden" name="recipient_phone" value="{{ $activeConversation->customer_phone }}">

                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <div class="flex items-center gap-1.5">
                            <button type="button" @click="sendMode = 'text'" :class="sendMode === 'text' ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-600'" class="px-2.5 py-1 rounded-lg text-[11px] font-bold cursor-pointer">Free-Form Text</button>
                            <button type="button" @click="sendMode = 'template'" :class="sendMode === 'template' ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-600'" class="px-2.5 py-1 rounded-lg text-[11px] font-bold cursor-pointer">Approved Template</button>
                            <button type="button" @click="sendMode = 'interactive_buttons'" :class="sendMode === 'interactive_buttons' ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-600'" class="px-2.5 py-1 rounded-lg text-[11px] font-bold cursor-pointer">Quick-Reply Buttons</button>
                        </div>
                        <input type="hidden" name="send_mode" x-model="sendMode">
                    </div>

                    <div x-show="sendMode === 'template'" class="space-y-2">
                        <label for="reply_template_id" class="sr-only">Template</label>
                        <select name="template_id" id="reply_template_id" x-model="replyTplId" class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-800">
                            <option value="">-- Select Meta Template --</option>
                            @foreach($templates as $tpl)
                                <option value="{{ $tpl->id }}">[{{ $tpl->status }}] {{ $tpl->name }} ({{ $tpl->language }})</option>
                            @endforeach
                        </select>
                        <template x-if="getTpl(replyTplId)">
                            <div class="rounded-lg bg-slate-50 border border-slate-200 px-3 py-2 text-[11px] text-slate-600 whitespace-pre-line" x-text="getTpl(replyTplId).body_text"></div>
                        </template>
                        <template x-if="getTpl(replyTplId) && getTpl(replyTplId).indices.length > 0">
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                <template x-for="idx in getTpl(replyTplId).indices" :key="'reply_var_' + idx">
                                    <input type="text" name="template_params[]" :id="'reply_param_' + idx" :aria-label="'Template parameter ' + idx" :placeholder="'Param {' + '{' + idx + '}' + '}'" required class="rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs">
                                </template>
                            </div>
                        </template>
                    </div>

                    <div x-show="sendMode !== 'template'" class="space-y-2">
                        <label for="reply_message_body" class="sr-only">Reply message</label>
                        <textarea name="message_body" id="reply_message_body" rows="2" placeholder="{{ $activeConversation->hasOpenServiceWindow() ? 'Write a live WhatsApp reply...' : '24h window closed — switch to Approved Template tab above to re-engage this customer.' }}" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-800 outline-hidden focus:border-emerald-500"></textarea>
                        <div x-show="sendMode === 'interactive_buttons'">
                            <label for="reply_quick_buttons" class="sr-only">Quick-reply buttons (one per line, max 3)</label>
                            <textarea name="quick_reply_buttons" id="reply_quick_buttons" rows="2" placeholder="One button label per line (max 3 buttons, max 20 chars each)" class="w-full rounded-xl border border-slate-200 px-3 py-1.5 text-xs"></textarea>
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs cursor-pointer">
                            <i class="bi bi-send-fill"></i> Send Message
                        </button>
                    </div>
                </form>
                @endif
            @else
                <div class="flex-1 flex flex-col items-center justify-center p-10 text-center space-y-3">
                    <div class="w-16 h-16 rounded-3xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-3xl"><i class="bi bi-whatsapp"></i></div>
                    <h2 class="text-base font-black text-slate-900">Select a Conversation or Start Direct Messaging</h2>
                    <p class="text-xs text-slate-500 max-w-md">Once your Meta WhatsApp Business Cloud API account is connected under the <strong>Cloud API Accounts</strong> tab, incoming customer chats and automated booking/lead notifications will stream right here.</p>
                    @if($accounts->isEmpty() && $canManageAccounts)
                        <a href="{{ route('admin.whatsapp-cloud.index', ['tab' => 'accounts']) }}" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-700">
                            <i class="bi bi-plug-fill"></i> Connect Your First Meta Cloud API Account
                        </a>
                    @endif
                </div>
            @endif
        </div>
    </div>
    @endif

    {{-- ===================================================================== --}}
    {{-- TAB 2: CLOUD API ACCOUNTS CRUD (UNIVERSAL MULTI-COMPANY)              --}}
    {{-- ===================================================================== --}}
    @if($tab === 'accounts')
    <div class="space-y-6">
        <!-- Connection Blueprint Guide -->
        <div class="rounded-2xl border border-sky-200 bg-sky-50/70 p-5 text-xs text-sky-950 space-y-2">
            <div class="font-black text-sm flex items-center gap-2 text-sky-900">
                <i class="bi bi-diagram-3-fill text-sky-600"></i> Meta WhatsApp Business Cloud API Live Connection Checklist
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 pt-1">
                <div class="bg-white/90 rounded-xl p-3 border border-sky-100">
                    <div class="font-black text-sky-800 mb-1">1. Dedicated Cloud API Number</div>
                    <p class="text-[11px] text-slate-600">Use a dedicated WhatsApp Cloud API phone number in Meta Business Portfolio. Your existing <code>wa.me</code> mobile app number stays 100% untouched.</p>
                </div>
                <div class="bg-white/90 rounded-xl p-3 border border-sky-100">
                    <div class="font-black text-sky-800 mb-1">2. Permanent System User Token</div>
                    <p class="text-[11px] text-slate-600">In Meta Business Settings → System Users, generate a never-expiring token with <code>whatsapp_business_messaging</code>, <code>whatsapp_business_management</code> &amp; <code>business_management</code>.</p>
                </div>
                <div class="bg-white/90 rounded-xl p-3 border border-sky-100">
                    <div class="font-black text-sky-800 mb-1">3. Verify Webhook &amp; Subscribe</div>
                    <p class="text-[11px] text-slate-600">Paste your account's Callback URL &amp; Verify Token below into Meta App Dashboard → WhatsApp → Configuration, click <strong>Verify and save</strong>, and subscribe to <code>messages</code>.</p>
                </div>
            </div>
            <div class="pt-1 text-[11px] text-sky-900">
                Unified Multi-Account Webhook URL (optional): <code class="px-2 py-0.5 rounded bg-white border border-sky-200 font-mono select-all">{{ $unifiedWebhookUrl }}</code>
            </div>
        </div>

        <!-- Existing Accounts List -->
        @forelse($accounts as $acc)
            @php
                $bh = is_array($acc->business_hours_json) ? $acc->business_hours_json : [];
                $bhDays = array_map('intval', is_array($bh['days'] ?? null) ? $bh['days'] : [0,1,2,3,4,5,6]);
                $healthCls = match($acc->last_health_status) {
                    'healthy' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                    'auth_failed', 'error' => 'bg-rose-50 text-rose-700 border-rose-200',
                    default => 'bg-slate-100 text-slate-600 border-slate-200',
                };
            @endphp
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
                <div class="p-5 flex flex-col lg:flex-row lg:items-start justify-between gap-4">
                    <div class="space-y-2 flex-1 min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="text-base font-black text-slate-900">{{ $acc->name }}</h3>
                            @if($acc->company_label)
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200">{{ $acc->company_label }}</span>
                            @endif
                            @if($acc->is_default)
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-600 text-white">DEFAULT</span>
                            @endif
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $acc->is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-700 border-amber-200' }}">
                                {{ $acc->is_active ? 'Active' : 'Paused' }}
                            </span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $healthCls }}">
                                Health: {{ strtoupper($acc->last_health_status ?: 'untested') }}
                            </span>
                            @if($acc->quality_rating)
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">Quality: {{ $acc->quality_rating }}</span>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-xs text-slate-600 font-mono">
                            <span>WABA: <strong>{{ $acc->waba_id }}</strong></span>
                            <span>Phone ID: <strong>{{ $acc->phone_number_id }}</strong></span>
                            <span>Graph: <strong>{{ $acc->resolvedGraphVersion() }}</strong></span>
                            @if($acc->display_phone_number)
                                <span>Display: <strong>{{ $acc->display_phone_number }}</strong></span>
                            @endif
                            @if($acc->verified_name)
                                <span>Verified: <strong>{{ $acc->verified_name }}</strong></span>
                            @endif
                        </div>

                        @if($acc->last_health_message)
                            <div class="text-[11px] text-slate-500"><i class="bi bi-activity me-1"></i>{{ $acc->last_health_message }} @if($acc->last_health_checked_at) · checked {{ $acc->last_health_checked_at->diffForHumans() }} @endif</div>
                        @endif

                        @if($canManageAccounts)
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-2">
                                <div class="rounded-xl bg-slate-50 border border-slate-200/80 p-3">
                                    <div class="text-[10px] font-black uppercase text-slate-500 mb-1">Per-Account Webhook Callback URL (Paste in Meta)</div>
                                    <div class="text-[11px] font-mono text-slate-800 break-all select-all">{{ $acc->webhookUrl() }}</div>
                                </div>
                                <div class="rounded-xl bg-slate-50 border border-slate-200/80 p-3 flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="text-[10px] font-black uppercase text-slate-500 mb-1">Webhook Verify Token (Paste in Meta)</div>
                                        <div class="text-[11px] font-mono text-slate-800 break-all select-all">{{ $accountVerifyTokens[$acc->id] ?? 'Not generated' }}</div>
                                    </div>
                                    <form action="{{ route('admin.whatsapp-cloud.accounts.rotate-verify-token', $acc->id) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="px-2 py-1 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-[10px] font-bold text-slate-600 cursor-pointer shrink-0" title="Rotate Verify Token">Rotate</button>
                                    </form>
                                </div>
                            </div>
                        @endif
                    </div>

                    @if($canManageAccounts)
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <form action="{{ route('admin.whatsapp-cloud.accounts.test', $acc->id) }}" method="POST">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold cursor-pointer"><i class="bi bi-heart-pulse me-1"></i> Verify Connection</button>
                        </form>
                        <form action="{{ route('admin.whatsapp-cloud.templates.sync') }}" method="POST">
                            @csrf
                            <input type="hidden" name="account_id" value="{{ $acc->id }}">
                            <button type="submit" class="px-3 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold cursor-pointer"><i class="bi bi-arrow-repeat me-1"></i> Sync Templates</button>
                        </form>
                        <button type="button" @click="editAccountId = (editAccountId === {{ $acc->id }} ? null : {{ $acc->id }})" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold cursor-pointer">
                            <i class="bi bi-pencil-square me-1"></i> Edit
                        </button>
                        @if(! $acc->is_default)
                            <form action="{{ route('admin.whatsapp-cloud.accounts.set-default', $acc->id) }}" method="POST">
                                @csrf
                                <button type="submit" class="px-3 py-1.5 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-xs font-bold cursor-pointer">Set Default</button>
                            </form>
                        @endif
                        <form action="{{ route('admin.whatsapp-cloud.accounts.toggle', $acc->id) }}" method="POST">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold cursor-pointer">{{ $acc->is_active ? 'Pause' : 'Activate' }}</button>
                        </form>
                        <form action="{{ route('admin.whatsapp-cloud.accounts.destroy', $acc->id) }}" method="POST" onsubmit="return confirm('Delete this WhatsApp Cloud API account and all its synced templates and message threads?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-3 py-1.5 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold cursor-pointer"><i class="bi bi-trash3"></i></button>
                        </form>
                    </div>
                    @endif
                </div>

                <!-- Inline Edit Account Form -->
                @if($canManageAccounts)
                <div x-show="editAccountId === {{ $acc->id }}" x-cloak class="border-t border-slate-200 bg-slate-50/80 p-5">
                    <form action="{{ route('admin.whatsapp-cloud.accounts.update', $acc->id) }}" method="POST" class="space-y-4">
                        @csrf
                        @method('PUT')
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3.5">
                            <div>
                                <label for="edit_acc_name_{{ $acc->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">Profile Name *</label>
                                <input type="text" name="name" id="edit_acc_name_{{ $acc->id }}" value="{{ $acc->name }}" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                            </div>
                            <div>
                                <label for="edit_acc_company_{{ $acc->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">Company / Brand Label</label>
                                <input type="text" name="company_label" id="edit_acc_company_{{ $acc->id }}" value="{{ $acc->company_label }}" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                            </div>
                            <div>
                                <label for="edit_acc_graph_{{ $acc->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">Graph API Version</label>
                                <select name="graph_api_version" id="edit_acc_graph_{{ $acc->id }}" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono">
                                    @foreach($supportedVersions as $ver)
                                        <option value="{{ $ver }}" {{ $acc->resolvedGraphVersion() === $ver ? 'selected' : '' }}>{{ $ver }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="edit_acc_waba_{{ $acc->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">WABA ID *</label>
                                <input type="text" name="waba_id" id="edit_acc_waba_{{ $acc->id }}" value="{{ $acc->waba_id }}" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono">
                            </div>
                            <div>
                                <label for="edit_acc_phone_id_{{ $acc->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">Phone Number ID *</label>
                                <input type="text" name="phone_number_id" id="edit_acc_phone_id_{{ $acc->id }}" value="{{ $acc->phone_number_id }}" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono">
                            </div>
                            <div>
                                <label for="edit_acc_display_phone_{{ $acc->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">Display Phone Number</label>
                                <input type="text" name="display_phone_number" id="edit_acc_display_phone_{{ $acc->id }}" value="{{ $acc->display_phone_number }}" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono">
                            </div>
                            <div>
                                <label for="edit_acc_app_id_{{ $acc->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">Meta App ID</label>
                                <input type="text" name="meta_app_id" id="edit_acc_app_id_{{ $acc->id }}" value="{{ $acc->meta_app_id }}" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono">
                            </div>
                            <div>
                                <label for="edit_acc_app_secret_{{ $acc->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">Meta App Secret (Leave blank to keep encrypted)</label>
                                <input type="password" name="meta_app_secret" id="edit_acc_app_secret_{{ $acc->id }}" autocomplete="new-password" placeholder="{{ $acc->meta_app_secret_encrypted ? 'Encrypted & saved — paste to rotate' : 'Paste Meta App Secret' }}" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono">
                            </div>
                            <div>
                                <label for="edit_acc_token_{{ $acc->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">Permanent System User Token (Leave blank to keep)</label>
                                <input type="password" name="access_token" id="edit_acc_token_{{ $acc->id }}" autocomplete="new-password" placeholder="{{ $acc->access_token_encrypted ? 'Encrypted & saved — paste to rotate' : 'EAAG...' }}" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono">
                            </div>
                            <div>
                                <label for="edit_acc_tz_{{ $acc->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">Timezone</label>
                                <input type="text" name="timezone" id="edit_acc_tz_{{ $acc->id }}" value="{{ $acc->timezone ?: 'Asia/Dubai' }}" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono">
                            </div>
                            <div class="md:col-span-2">
                                <label for="edit_acc_staff_{{ $acc->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">Admin Staff Alert WhatsApp Numbers (comma-separated E.164)</label>
                                <input type="text" name="admin_alert_phones" id="edit_acc_staff_{{ $acc->id }}" value="{{ $acc->admin_alert_phones }}" placeholder="+971501112222, +971503334444" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3.5 pt-2 border-t border-slate-200">
                            <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700">
                                <input type="hidden" name="business_hours_enabled" value="0">
                                <input type="checkbox" name="business_hours_enabled" value="1" {{ ! empty($bh['enabled']) ? 'checked' : '' }} class="rounded border-slate-300 text-emerald-600">
                                <span>Enforce Business Hours (After-Hours Auto-Reply)</span>
                            </label>
                            <div class="flex items-center gap-2">
                                <label for="edit_bh_start_{{ $acc->id }}" class="text-[11px] font-bold text-slate-600">Start</label>
                                <input type="time" name="business_hours_start" id="edit_bh_start_{{ $acc->id }}" value="{{ $bh['start'] ?? '08:00' }}" class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-xs">
                                <label for="edit_bh_end_{{ $acc->id }}" class="text-[11px] font-bold text-slate-600">End</label>
                                <input type="time" name="business_hours_end" id="edit_bh_end_{{ $acc->id }}" value="{{ $bh['end'] ?? '22:00' }}" class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-xs">
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                @foreach($dayLabels as $dNum => $dLbl)
                                    <label class="inline-flex items-center gap-1 text-[11px] bg-white border border-slate-200 rounded px-1.5 py-0.5 cursor-pointer">
                                        <input type="checkbox" name="business_hours_days[]" value="{{ $dNum }}" {{ in_array($dNum, $bhDays, true) ? 'checked' : '' }} class="rounded border-slate-300 text-emerald-600">
                                        <span>{{ $dLbl }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        <div class="flex items-center justify-between pt-2">
                            <div class="flex items-center gap-4 text-xs font-bold text-slate-700">
                                <label class="inline-flex items-center gap-1.5">
                                    <input type="hidden" name="is_active" value="0">
                                    <input type="checkbox" name="is_active" value="1" {{ $acc->is_active ? 'checked' : '' }} class="rounded border-slate-300 text-emerald-600"> Active
                                </label>
                                <label class="inline-flex items-center gap-1.5">
                                    <input type="hidden" name="auto_mark_read" value="0">
                                    <input type="checkbox" name="auto_mark_read" value="1" {{ $acc->auto_mark_read ? 'checked' : '' }} class="rounded border-slate-300 text-emerald-600"> Auto-Send Read Receipts
                                </label>
                                <label class="inline-flex items-center gap-1.5">
                                    <input type="hidden" name="is_sandbox" value="0">
                                    <input type="checkbox" name="is_sandbox" value="1" {{ $acc->is_sandbox ? 'checked' : '' }} class="rounded border-slate-300 text-amber-600"> Sandbox / Test Number
                                </label>
                            </div>
                            <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">Save Account Changes</button>
                        </div>
                    </form>
                </div>
                @endif
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-xs text-slate-500">
                No WhatsApp Business Cloud API accounts configured yet. Add your first Meta Cloud API account below!
            </div>
        @endforelse

        <!-- Add New Account Form -->
        @if($canManageAccounts)
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 bg-slate-50/70">
                <h2 class="text-sm font-black text-slate-900 flex items-center gap-2">
                    <i class="bi bi-plus-circle-fill text-emerald-600"></i> Add New WhatsApp Business Cloud API Account
                </h2>
                <p class="text-[11px] text-slate-500 mt-0.5">All tokens and Meta App Secrets are encrypted at rest with Laravel AES-256-CBC and never exposed to browsers or non-security staff.</p>
            </div>
            <form action="{{ route('admin.whatsapp-cloud.accounts.store') }}" method="POST" class="p-6 space-y-5">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label for="new_acc_name" class="block text-xs font-bold text-slate-700 mb-1">Account Profile Name *</label>
                        <input type="text" name="name" id="new_acc_name" value="{{ old('name') }}" required placeholder="e.g. Primary Concierge Cloud API" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs">
                    </div>
                    <div>
                        <label for="new_acc_company" class="block text-xs font-bold text-slate-700 mb-1">Company / Brand Label</label>
                        <input type="text" name="company_label" id="new_acc_company" value="{{ old('company_label', $defaultCompanyLabel) }}" placeholder="e.g. Your Company Name" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs">
                    </div>
                    <div>
                        <label for="new_acc_graph" class="block text-xs font-bold text-slate-700 mb-1">Meta Graph API Version</label>
                        <select name="graph_api_version" id="new_acc_graph" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-mono bg-white">
                            @foreach($supportedVersions as $ver)
                                <option value="{{ $ver }}" {{ $ver === 'v25.0' ? 'selected' : '' }}>{{ $ver }}{{ $ver === 'v25.0' ? ' (Latest Recommended)' : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="new_acc_waba" class="block text-xs font-bold text-slate-700 mb-1">WhatsApp Business Account ID (WABA ID) *</label>
                        <input type="text" name="waba_id" id="new_acc_waba" value="{{ old('waba_id') }}" required placeholder="e.g. 123456789012345" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-mono">
                    </div>
                    <div>
                        <label for="new_acc_phone_id" class="block text-xs font-bold text-slate-700 mb-1">Phone Number ID *</label>
                        <input type="text" name="phone_number_id" id="new_acc_phone_id" value="{{ old('phone_number_id') }}" required placeholder="e.g. 987654321098765" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-mono">
                    </div>
                    <div>
                        <label for="new_acc_display_phone" class="block text-xs font-bold text-slate-700 mb-1">Dedicated Cloud Display Number</label>
                        <input type="text" name="display_phone_number" id="new_acc_display_phone" value="{{ old('display_phone_number') }}" placeholder="+971 5X XXX XXXX" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-mono">
                    </div>
                    <div>
                        <label for="new_acc_app_id" class="block text-xs font-bold text-slate-700 mb-1">Meta App ID</label>
                        <input type="text" name="meta_app_id" id="new_acc_app_id" value="{{ old('meta_app_id') }}" placeholder="Numeric Meta App ID" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-mono">
                    </div>
                    <div>
                        <label for="new_acc_app_secret" class="block text-xs font-bold text-slate-700 mb-1">Meta App Secret (Required for Webhook HMAC)</label>
                        <input type="password" name="meta_app_secret" id="new_acc_app_secret" autocomplete="new-password" placeholder="From Meta App Settings → Basic" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-mono">
                    </div>
                    <div>
                        <label for="new_acc_token" class="block text-xs font-bold text-slate-700 mb-1">Permanent System User Access Token *</label>
                        <input type="password" name="access_token" id="new_acc_token" required autocomplete="new-password" placeholder="EAAG..." class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-mono">
                    </div>
                    <div>
                        <label for="new_acc_verify" class="block text-xs font-bold text-slate-700 mb-1">Webhook Verify Token (Auto-generated if blank)</label>
                        <input type="text" name="webhook_verify_token" id="new_acc_verify" value="{{ old('webhook_verify_token') }}" placeholder="Leave blank to auto-generate strong token" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-mono">
                    </div>
                    <div>
                        <label for="new_acc_tz" class="block text-xs font-bold text-slate-700 mb-1">Business Timezone</label>
                        <input type="text" name="timezone" id="new_acc_tz" value="{{ old('timezone', 'Asia/Dubai') }}" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-mono">
                    </div>
                    <div>
                        <label for="new_acc_staff" class="block text-xs font-bold text-slate-700 mb-1">Admin Team Alert Phones (E.164, comma-separated)</label>
                        <input type="text" name="admin_alert_phones" id="new_acc_staff" value="{{ old('admin_alert_phones') }}" placeholder="+971501234567" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-mono">
                    </div>
                </div>

                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80 grid grid-cols-1 md:grid-cols-3 gap-3 items-center">
                    <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
                        <input type="hidden" name="business_hours_enabled" value="0">
                        <input type="checkbox" name="business_hours_enabled" id="new_bh_enabled" value="1" class="rounded border-slate-300 text-emerald-600">
                        <span>Enable Business Hours Schedule</span>
                    </label>
                    <div class="flex items-center gap-2">
                        <label for="new_bh_start" class="text-[11px] font-bold text-slate-600">Open</label>
                        <input type="time" name="business_hours_start" id="new_bh_start" value="08:00" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs">
                        <label for="new_bh_end" class="text-[11px] font-bold text-slate-600">Close</label>
                        <input type="time" name="business_hours_end" id="new_bh_end" value="22:00" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs">
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach($dayLabels as $dNum => $dLbl)
                            <label class="inline-flex items-center gap-1 text-[11px] bg-white border border-slate-200 rounded px-1.5 py-0.5 cursor-pointer">
                                <input type="checkbox" name="business_hours_days[]" value="{{ $dNum }}" checked class="rounded border-slate-300 text-emerald-600">
                                <span>{{ $dLbl }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
                    <div class="flex flex-wrap items-center gap-4 text-xs font-bold text-slate-700">
                        <label class="inline-flex items-center gap-1.5"><input type="hidden" name="is_default" value="0"><input type="checkbox" name="is_default" value="1" checked class="rounded border-slate-300 text-emerald-600"> Set as Default</label>
                        <label class="inline-flex items-center gap-1.5"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked class="rounded border-slate-300 text-emerald-600"> Active</label>
                        <label class="inline-flex items-center gap-1.5"><input type="hidden" name="auto_mark_read" value="0"><input type="checkbox" name="auto_mark_read" value="1" checked class="rounded border-slate-300 text-emerald-600"> Auto-Send Read Receipts</label>
                    </div>
                    <button type="submit" class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs cursor-pointer">
                        <i class="bi bi-shield-lock-fill"></i> Save Encrypted Cloud Account
                    </button>
                </div>
            </form>
        </div>
        @endif
    </div>
    @endif

    {{-- ===================================================================== --}}
    {{-- TAB 3: META MESSAGE TEMPLATES SYNC & BUILDER                          --}}
    {{-- ===================================================================== --}}
    @if($tab === 'templates')
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3 bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
            <div>
                <h2 class="text-sm font-black text-slate-900">Meta Approved Message Templates</h2>
                <p class="text-[11px] text-slate-500">Meta requires an approved template to initiate outbound messages outside a customer's 24-hour reply window (e.g. Booking Confirmations, PDF Vouchers, Pickup Reminders).</p>
            </div>
            @if($canManageAutomations && $accounts->isNotEmpty())
                <form action="{{ route('admin.whatsapp-cloud.templates.sync') }}" method="POST" class="flex items-center gap-2">
                    @csrf
                    <label for="sync_tpl_account" class="sr-only">Account to sync</label>
                    <select name="account_id" id="sync_tpl_account" class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs">
                        @foreach($accounts as $acc)
                            <option value="{{ $acc->id }}">{{ $acc->name }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-xs cursor-pointer">
                        <i class="bi bi-arrow-repeat"></i> Sync from Meta
                    </button>
                </form>
            @endif
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-[10px] font-black uppercase tracking-wider text-slate-500 border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3">Template Name</th>
                            <th class="px-4 py-3">Category / Lang</th>
                            <th class="px-4 py-3">Header</th>
                            <th class="px-4 py-3">Body Preview</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($templates as $tpl)
                            @php
                                $stBadge = match(strtoupper($tpl->status)) {
                                    'APPROVED' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'PENDING' => 'bg-amber-50 text-amber-700 border-amber-200',
                                    'REJECTED' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    default => 'bg-slate-100 text-slate-600 border-slate-200',
                                };
                            @endphp
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-3">
                                    <div class="font-mono font-bold text-slate-900">{{ $tpl->name }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $tpl->account?->name }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-bold text-[10px]">{{ $tpl->category }}</span>
                                    <span class="ms-1 font-mono text-[11px] text-slate-500">{{ $tpl->language }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $tpl->header_format === 'DOCUMENT' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600' }}">{{ $tpl->header_format }}</span>
                                </td>
                                <td class="px-4 py-3 max-w-md">
                                    <div class="text-slate-700 line-clamp-2">{{ $tpl->body_text }}</div>
                                    @if($tpl->rejected_reason)
                                        <div class="text-[10px] text-rose-600 font-bold mt-1">Rejected: {{ $tpl->rejected_reason }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold border {{ $stBadge }}">{{ $tpl->status }}</span>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap space-x-1">
                                    @if($canManageAutomations)
                                        @if(! $tpl->isApproved())
                                            <form action="{{ route('admin.whatsapp-cloud.templates.submit', $tpl->id) }}" method="POST" class="inline">
                                                @csrf
                                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold cursor-pointer">Submit to Meta</button>
                                            </form>
                                        @endif
                                        <form action="{{ route('admin.whatsapp-cloud.templates.destroy', $tpl->id) }}" method="POST" class="inline" onsubmit="return confirm('Remove this template from the CMS?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="px-2 py-1 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-bold cursor-pointer"><i class="bi bi-trash3"></i></button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">No templates synced yet. Click <strong>Sync from Meta</strong> above or author a new template below.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if($canManageAutomations && $accounts->isNotEmpty())
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-6">
            <h3 class="text-sm font-black text-slate-900 mb-1 flex items-center gap-2">
                <i class="bi bi-file-earmark-plus-fill text-indigo-600"></i> Create &amp; Submit Meta WhatsApp Template
            </h3>
            <p class="text-[11px] text-slate-500 mb-4">Use positional placeholders like <code>&#123;&#123;1&#125;&#125;</code>, <code>&#123;&#123;2&#125;&#125;</code>. Choose Header Format <strong>DOCUMENT</strong> for templates that carry live PDF Ticket Vouchers.</p>
            <form action="{{ route('admin.whatsapp-cloud.templates.store') }}" method="POST" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-4 gap-3.5">
                    <div>
                        <label for="tpl_account_id" class="block text-xs font-bold text-slate-700 mb-1">Cloud Account *</label>
                        <select name="account_id" id="tpl_account_id" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                            @foreach($accounts as $acc)
                                <option value="{{ $acc->id }}">{{ $acc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="tpl_name" class="block text-xs font-bold text-slate-700 mb-1">Template Name (lowercase_snake) *</label>
                        <input type="text" name="name" id="tpl_name" required placeholder="e.g. booking_confirmed_voucher" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-mono">
                    </div>
                    <div>
                        <label for="tpl_language" class="block text-xs font-bold text-slate-700 mb-1">Language Code *</label>
                        <input type="text" name="language" id="tpl_language" value="en_US" required placeholder="en_US or ar" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-mono">
                    </div>
                    <div>
                        <label for="tpl_category" class="block text-xs font-bold text-slate-700 mb-1">Category *</label>
                        <select name="category" id="tpl_category" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                            <option value="UTILITY">UTILITY (Transactional Alerts &amp; Confirmations)</option>
                            <option value="MARKETING">MARKETING (Recovery &amp; Promotions)</option>
                            <option value="AUTHENTICATION">AUTHENTICATION (OTP / Verification)</option>
                        </select>
                    </div>
                    <div>
                        <label for="tpl_header_format" class="block text-xs font-bold text-slate-700 mb-1">Header Format *</label>
                        <select name="header_format" id="tpl_header_format" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                            <option value="NONE">NONE</option>
                            <option value="DOCUMENT">DOCUMENT (PDF Ticket Voucher Attachment)</option>
                            <option value="TEXT">TEXT</option>
                            <option value="IMAGE">IMAGE</option>
                            <option value="VIDEO">VIDEO</option>
                        </select>
                    </div>
                    <div>
                        <label for="tpl_header_text" class="block text-xs font-bold text-slate-700 mb-1">Header Text (if TEXT)</label>
                        <input type="text" name="header_text" id="tpl_header_text" placeholder="Optional header line" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                    </div>
                    <div class="md:col-span-2">
                        <label for="tpl_footer_text" class="block text-xs font-bold text-slate-700 mb-1">Footer Text (Optional, max 60 chars)</label>
                        <input type="text" name="footer_text" id="tpl_footer_text" placeholder="Reply STOP to opt out" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                    <div>
                        <label for="tpl_body_text" class="block text-xs font-bold text-slate-700 mb-1">Template Body Text *</label>
                        <textarea name="body_text" id="tpl_body_text" rows="4" required placeholder="Hello &#123;&#123;1&#125;&#125;, your reservation #&#123;&#123;4&#125;&#125; for &#123;&#123;2&#125;&#125; on &#123;&#123;3&#125;&#125; is confirmed! Your official PDF voucher is attached." class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs"></textarea>
                    </div>
                    <div>
                        <label for="tpl_examples" class="block text-xs font-bold text-slate-700 mb-1">Sample Values for Meta Review (one per line: <code>1=John Doe</code>)</label>
                        <textarea name="variable_examples" id="tpl_examples" rows="4" placeholder="1=Sarah Johnson&#10;2=Evening Desert Safari&#10;3=Fri, Jan 15, 2027&#10;4=DDT260115ABCDE" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-mono"></textarea>
                    </div>
                </div>
                <div class="flex items-center justify-between pt-2">
                    <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
                        <input type="checkbox" name="submit_to_meta" id="tpl_submit_meta" value="1" class="rounded border-slate-300 text-indigo-600">
                        <span>Submit directly to Meta Graph API for approval immediately</span>
                    </label>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold cursor-pointer">Save Template</button>
                </div>
            </form>
        </div>
        @endif
    </div>
    @endif

    {{-- ===================================================================== --}}
    {{-- TAB 4: INBOUND AUTO-RESPONDER & LIFECYCLE AUTOMATIONS CRUD            --}}
    {{-- ===================================================================== --}}
    @if($tab === 'automations')
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3 bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
            <div>
                <h2 class="text-sm font-black text-slate-900">Inbound Auto-Responder &amp; Lifecycle Automations</h2>
                <p class="text-[11px] text-slate-500">Available dynamic placeholders: <code>{company_name}</code>, <code>{company_website}</code>, <code>{guest_name}</code>, <code>{guest_phone}</code>, <code>{tour_name}</code>, <code>{tour_date}</code>, <code>{reference}</code>, <code>{total_aed}</code>, <code>{pickup_time}</code>, <code>{pickup_location}</code>, <code>{driver_name}</code>, <code>{vehicle_plate}</code>, <code>{payment_amount}</code>, <code>{payment_url}</code>, <code>{manage_url}</code>, <code>{waiver_url}</code>, <code>{review_url}</code>.</p>
            </div>
            @if($canManageAutomations)
                <form action="{{ route('admin.whatsapp-cloud.automations.seed') }}" method="POST">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold shadow-xs cursor-pointer">
                        <i class="bi bi-magic"></i> Seed Universal Starter Rules (12)
                    </button>
                </form>
            @endif
        </div>

        <div class="space-y-3">
            @forelse($rules as $rule)
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
                    <div class="p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                        <div class="space-y-1.5 min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase {{ $rule->direction === 'inbound' ? 'bg-teal-50 text-teal-700 border border-teal-200' : 'bg-indigo-50 text-indigo-700 border border-indigo-200' }}">{{ $rule->direction }}</span>
                                <span class="text-sm font-black text-slate-900">{{ $rule->name }}</span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $rule->is_active ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-500 border border-slate-200' }}">{{ $rule->is_active ? 'ACTIVE' : 'PAUSED' }}</span>
                                @if($rule->attach_booking_voucher_pdf)
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200"><i class="bi bi-file-earmark-pdf me-0.5"></i> + PDF Voucher</span>
                                @endif
                            </div>
                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-slate-500">
                                <span>Trigger: <strong class="text-slate-700">{{ $triggerLabels[$rule->trigger_event] ?? $rule->trigger_event }}</strong></span>
                                <span>Mode: <strong class="uppercase text-slate-700">{{ $rule->response_mode }}</strong></span>
                                <span>Priority: <strong>{{ $rule->priority }}</strong></span>
                                <span>Cooldown: <strong>{{ $rule->cooldown_minutes }}m</strong></span>
                                <span>Runs: <strong>{{ $rule->execution_count }}</strong></span>
                                @if($rule->template)
                                    <span>Template: <code class="text-indigo-700 font-bold">{{ $rule->template->name }}</code> ({{ $rule->template->status }})</span>
                                @endif
                            </div>
                            @if($rule->match_keywords)
                                <div class="text-[11px] text-slate-600">Keywords ({{ $rule->match_type }}): <code class="bg-slate-100 px-1.5 py-0.5 rounded">{{ $rule->match_keywords }}</code></div>
                            @endif
                            @if($rule->message_body)
                                <div class="text-[11px] text-slate-600 line-clamp-2">{{ $rule->message_body }}</div>
                            @endif
                        </div>

                        @if($canManageAutomations)
                        <div class="flex items-center gap-2 shrink-0">
                            <form action="{{ route('admin.whatsapp-cloud.automations.toggle', $rule->id) }}" method="POST">
                                @csrf
                                <button type="submit" class="px-3 py-1.5 rounded-xl border text-xs font-bold cursor-pointer {{ $rule->is_active ? 'border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100' : 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100' }}">{{ $rule->is_active ? 'Pause' : 'Enable' }}</button>
                            </form>
                            <button type="button" @click="editRuleId = (editRuleId === {{ $rule->id }} ? null : {{ $rule->id }})" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 cursor-pointer">Edit</button>
                            <form action="{{ route('admin.whatsapp-cloud.automations.destroy', $rule->id) }}" method="POST" onsubmit="return confirm('Delete this automation rule?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="px-2.5 py-1.5 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold cursor-pointer"><i class="bi bi-trash3"></i></button>
                            </form>
                        </div>
                        @endif
                    </div>

                    @if($canManageAutomations)
                    @php
                        $varMapLines = '';
                        if (is_array($rule->template_variable_map_json)) {
                            foreach ($rule->template_variable_map_json as $k => $v) {
                                $varMapLines .= "{$k}={$v}\n";
                            }
                        }
                        $btnLines = '';
                        if (is_array($rule->quick_reply_buttons_json)) {
                            foreach ($rule->quick_reply_buttons_json as $b) {
                                $btnLines .= ($b['id'] ?? '').'|'.($b['title'] ?? '')."\n";
                            }
                        }
                    @endphp
                    <div x-show="editRuleId === {{ $rule->id }}" x-cloak class="border-t border-slate-200 bg-slate-50/80 p-5">
                        <form action="{{ route('admin.whatsapp-cloud.automations.update', $rule->id) }}" method="POST" class="space-y-3.5">
                            @csrf
                            @method('PUT')
                            <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                                <div class="md:col-span-2">
                                    <label for="er_name_{{ $rule->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">Rule Name *</label>
                                    <input type="text" name="name" id="er_name_{{ $rule->id }}" value="{{ $rule->name }}" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                                </div>
                                <div>
                                    <label for="er_trigger_{{ $rule->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">Trigger Event *</label>
                                    <select name="trigger_event" id="er_trigger_{{ $rule->id }}" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                                        @foreach($triggerLabels as $tk => $tl)
                                            <option value="{{ $tk }}" {{ $rule->trigger_event === $tk ? 'selected' : '' }}>{{ $tl }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label for="er_mode_{{ $rule->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">Response Mode *</label>
                                    <select name="response_mode" id="er_mode_{{ $rule->id }}" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                                        <option value="text" {{ $rule->response_mode === 'text' ? 'selected' : '' }}>Free-Form Text</option>
                                        <option value="interactive_buttons" {{ $rule->response_mode === 'interactive_buttons' ? 'selected' : '' }}>Interactive Quick-Reply Buttons</option>
                                        <option value="template" {{ $rule->response_mode === 'template' ? 'selected' : '' }}>Approved Meta Template</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="er_template_{{ $rule->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">Linked Meta Template</label>
                                    <select name="template_id" id="er_template_{{ $rule->id }}" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                                        <option value="">-- None --</option>
                                        @foreach($templates as $tpl)
                                            <option value="{{ $tpl->id }}" {{ (int) $rule->template_id === (int) $tpl->id ? 'selected' : '' }}>[{{ $tpl->status }}] {{ $tpl->name }} ({{ $tpl->language }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label for="er_scope_{{ $rule->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">Recipient Scope</label>
                                    <select name="recipient_scope" id="er_scope_{{ $rule->id }}" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                                        <option value="customer" {{ $rule->recipient_scope === 'customer' ? 'selected' : '' }}>Customer / Guest</option>
                                        <option value="driver" {{ $rule->recipient_scope === 'driver' ? 'selected' : '' }}>Assigned Safari Captain</option>
                                        <option value="admin_team" {{ $rule->recipient_scope === 'admin_team' ? 'selected' : '' }}>Admin Alert Staff Phones</option>
                                        <option value="custom_phones" {{ $rule->recipient_scope === 'custom_phones' ? 'selected' : '' }}>Custom Recipient Phones</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="er_priority_{{ $rule->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">Priority (Lower = First)</label>
                                    <input type="number" name="priority" id="er_priority_{{ $rule->id }}" value="{{ $rule->priority }}" min="1" max="999" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                                </div>
                                <div>
                                    <label for="er_cooldown_{{ $rule->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">Cooldown (Minutes)</label>
                                    <input type="number" name="cooldown_minutes" id="er_cooldown_{{ $rule->id }}" value="{{ $rule->cooldown_minutes }}" min="0" max="10080" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                <div>
                                    <label for="er_keywords_{{ $rule->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">Inbound Keywords (comma-separated, EN/AR)</label>
                                    <input type="text" name="match_keywords" id="er_keywords_{{ $rule->id }}" value="{{ $rule->match_keywords }}" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                                </div>
                                <div>
                                    <label for="er_varmap_{{ $rule->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">Template Variables (<code>1={guest_name}</code>)</label>
                                    <textarea name="template_variable_map" id="er_varmap_{{ $rule->id }}" rows="2" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-mono">{{ trim($varMapLines) }}</textarea>
                                </div>
                                <div>
                                    <label for="er_buttons_{{ $rule->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">Quick-Reply Buttons (1/line, max 3)</label>
                                    <textarea name="quick_reply_buttons" id="er_buttons_{{ $rule->id }}" rows="2" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-mono">{{ trim($btnLines) }}</textarea>
                                </div>
                            </div>

                            <div>
                                <label for="er_body_{{ $rule->id }}" class="block text-[11px] font-bold text-slate-700 mb-1">Message Body (Text / Interactive / Preview)</label>
                                <textarea name="message_body" id="er_body_{{ $rule->id }}" rows="3" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">{{ $rule->message_body }}</textarea>
                            </div>

                            <div class="flex items-center justify-between pt-2">
                                <div class="flex items-center gap-4 text-xs font-bold text-slate-700">
                                    <label class="inline-flex items-center gap-1.5"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" {{ $rule->is_active ? 'checked' : '' }} class="rounded border-slate-300 text-emerald-600"> Active</label>
                                    <label class="inline-flex items-center gap-1.5"><input type="hidden" name="attach_booking_voucher_pdf" value="0"><input type="checkbox" name="attach_booking_voucher_pdf" value="1" {{ $rule->attach_booking_voucher_pdf ? 'checked' : '' }} class="rounded border-slate-300 text-amber-600"> Attach Live Booking PDF Voucher</label>
                                </div>
                                <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">Save Rule</button>
                            </div>
                        </form>
                    </div>
                    @endif
                </div>
            @empty
                <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-xs text-slate-500">
                    No automation rules configured yet. Click <strong>Seed Universal Starter Rules (12)</strong> above or create a custom rule below.
                </div>
            @endforelse
        </div>

        <!-- Create New Automation Rule -->
        @if($canManageAutomations)
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-6">
            <h3 class="text-sm font-black text-slate-900 mb-4 flex items-center gap-2">
                <i class="bi bi-plus-circle-fill text-emerald-600"></i> Create Custom Auto-Responder or Lifecycle Rule
            </h3>
            <form action="{{ route('admin.whatsapp-cloud.automations.store') }}" method="POST" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-4 gap-3.5">
                    <div class="md:col-span-2">
                        <label for="new_rule_name" class="block text-xs font-bold text-slate-700 mb-1">Rule Name *</label>
                        <input type="text" name="name" id="new_rule_name" required placeholder="e.g. Arabic Pricing Keyword Reply" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label for="new_rule_trigger" class="block text-xs font-bold text-slate-700 mb-1">Trigger Event *</label>
                        <select name="trigger_event" id="new_rule_trigger" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                            @foreach($triggerLabels as $tk => $tl)
                                <option value="{{ $tk }}">{{ $tl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="new_rule_mode" class="block text-xs font-bold text-slate-700 mb-1">Response Mode *</label>
                        <select name="response_mode" id="new_rule_mode" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                            <option value="text">Free-Form Text (Inbound 24h)</option>
                            <option value="interactive_buttons">Interactive Quick-Reply Buttons (Inbound 24h)</option>
                            <option value="template">Approved Meta Template (Outbound / Anytime)</option>
                        </select>
                    </div>
                    <div>
                        <label for="new_rule_account" class="block text-xs font-bold text-slate-700 mb-1">Cloud Account</label>
                        <select name="account_id" id="new_rule_account" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                            <option value="">Any / Default Active Account</option>
                            @foreach($accounts as $acc)
                                <option value="{{ $acc->id }}">{{ $acc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="new_rule_tpl" class="block text-xs font-bold text-slate-700 mb-1">Linked Meta Template (if Template mode)</label>
                        <select name="template_id" id="new_rule_tpl" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                            <option value="">-- Select Template --</option>
                            @foreach($templates as $tpl)
                                <option value="{{ $tpl->id }}">[{{ $tpl->status }}] {{ $tpl->name }} ({{ $tpl->language }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="new_rule_scope" class="block text-xs font-bold text-slate-700 mb-1">Recipient Scope</label>
                        <select name="recipient_scope" id="new_rule_scope" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                            <option value="customer">Customer / Guest</option>
                            <option value="driver">Assigned Safari Captain</option>
                            <option value="admin_team">Admin Team Alert Phones</option>
                            <option value="custom_phones">Custom Phone Numbers</option>
                        </select>
                    </div>
                    <div>
                        <label for="new_rule_cooldown" class="block text-xs font-bold text-slate-700 mb-1">Cooldown (Minutes)</label>
                        <input type="number" name="cooldown_minutes" id="new_rule_cooldown" value="15" min="0" max="10080" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-3.5">
                    <div>
                        <label for="new_rule_keywords" class="block text-xs font-bold text-slate-700 mb-1">Inbound Keywords (comma-separated)</label>
                        <input type="text" name="match_keywords" id="new_rule_keywords" placeholder="price, booking, pickup, السعر" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label for="new_rule_varmap" class="block text-xs font-bold text-slate-700 mb-1">Template Variable Map (1 per line)</label>
                        <textarea name="template_variable_map" id="new_rule_varmap" rows="2" placeholder="1={guest_name}&#10;2={tour_name}" class="w-full rounded-xl border border-slate-200 px-3 py-1.5 text-xs font-mono"></textarea>
                    </div>
                    <div>
                        <label for="new_rule_buttons" class="block text-xs font-bold text-slate-700 mb-1">Quick-Reply Buttons (max 3, 1 per line)</label>
                        <textarea name="quick_reply_buttons" id="new_rule_buttons" rows="2" placeholder="Prices &amp; Packages&#10;Book Now&#10;Speak to Agent" class="w-full rounded-xl border border-slate-200 px-3 py-1.5 text-xs"></textarea>
                    </div>
                </div>

                <div>
                    <label for="new_rule_body" class="block text-xs font-bold text-slate-700 mb-1">Message Body</label>
                    <textarea name="message_body" id="new_rule_body" rows="3" placeholder="Welcome to {company_name}! How can we assist you today?" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs"></textarea>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
                    <div class="flex items-center gap-4 text-xs font-bold text-slate-700">
                        <label class="inline-flex items-center gap-1.5"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked class="rounded border-slate-300 text-emerald-600"> Activate Immediately</label>
                        <label class="inline-flex items-center gap-1.5"><input type="hidden" name="attach_booking_voucher_pdf" value="0"><input type="checkbox" name="attach_booking_voucher_pdf" value="1" class="rounded border-slate-300 text-amber-600"> Attach Booking PDF Voucher (DOCUMENT Header)</label>
                    </div>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">Create Automation Rule</button>
                </div>
            </form>
        </div>
        @endif
    </div>
    @endif

    {{-- ===================================================================== --}}
    {{-- TAB 5: DELIVERY AUDIT LOG                                             --}}
    {{-- ===================================================================== --}}
    @if($tab === 'logs')
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <div>
                <h2 class="text-sm font-black text-slate-900">WhatsApp Cloud API Delivery &amp; Webhook Audit Log</h2>
                <p class="text-[11px] text-slate-500">Real-time immutable log of the latest 60 inbound &amp; outbound Cloud API messages with Meta delivery receipts.</p>
            </div>
            <span class="text-xs font-bold text-slate-500">{{ $recentMessages->count() }} entries</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-[10px] font-black uppercase tracking-wider text-slate-500 border-b border-slate-200">
                    <tr>
                        <th class="px-4 py-2.5">Time</th>
                        <th class="px-4 py-2.5">Direction</th>
                        <th class="px-4 py-2.5">Contact</th>
                        <th class="px-4 py-2.5">Type / Rule</th>
                        <th class="px-4 py-2.5">Content Preview</th>
                        <th class="px-4 py-2.5">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($recentMessages as $m)
                        @php
                            $mBadge = match($m->status) {
                                'read' => 'bg-sky-50 text-sky-700 border-sky-200',
                                'delivered', 'received' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                'sent' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                                'failed' => 'bg-rose-50 text-rose-700 border-rose-200',
                                default => 'bg-slate-100 text-slate-600 border-slate-200',
                            };
                        @endphp
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-2.5 whitespace-nowrap text-slate-500">{{ $m->created_at?->format('M j, H:i') }}</td>
                            <td class="px-4 py-2.5">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $m->direction === 'outbound' ? 'bg-emerald-50 text-emerald-700' : 'bg-blue-50 text-blue-700' }}">
                                    {{ strtoupper($m->direction) }}
                                </span>
                            </td>
                            <td class="px-4 py-2.5">
                                <div class="font-bold text-slate-800">{{ $m->conversation?->customer_name ?: 'Guest' }}</div>
                                <div class="font-mono text-[10px] text-slate-500">{{ $m->conversation?->customer_phone }}</div>
                            </td>
                            <td class="px-4 py-2.5">
                                <div class="font-bold text-slate-700">{{ $m->template_name ?: $m->message_type }}</div>
                                @if($m->automationRule)
                                    <div class="text-[10px] text-slate-400">Auto: {{ $m->automationRule->name }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 max-w-sm">
                                <div class="truncate text-slate-700" title="{{ $m->body_text }}">{{ $m->body_text }}</div>
                                @if($m->error_message)
                                    <div class="text-[10px] text-rose-600 font-bold truncate" title="{{ $m->error_message }}">{{ $m->error_message }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-2.5">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold border {{ $mBadge }}">{{ strtoupper($m->status) }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">No WhatsApp Cloud API messages have been sent or received yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endif

    @endif
</div>
@endsection
