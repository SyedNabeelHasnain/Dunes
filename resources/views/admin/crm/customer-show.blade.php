@extends('layouts.admin')

@section('page_title', 'Customer 360° Timeline · '.$customer['display_name'])

@section('content')
@php
    $typeIcons = [
        'booking' => ['icon' => 'bi-calendar2-check-fill', 'cls' => 'bg-emerald-100 text-emerald-700 border-emerald-200'],
        'incomplete_booking' => ['icon' => 'bi-cart-dash-fill', 'cls' => 'bg-amber-100 text-amber-800 border-amber-200'],
        'whatsapp_lead' => ['icon' => 'bi-whatsapp', 'cls' => 'bg-teal-100 text-teal-800 border-teal-200'],
        'contact_inquiry' => ['icon' => 'bi-envelope-paper-fill', 'cls' => 'bg-indigo-100 text-indigo-700 border-indigo-200'],
        'subscriber' => ['icon' => 'bi-megaphone-fill', 'cls' => 'bg-slate-200 text-slate-700 border-slate-300'],
        'session_recording' => ['icon' => 'bi-camera-video-fill', 'cls' => 'bg-violet-100 text-violet-700 border-violet-200'],
    ];
@endphp

<div class="space-y-6">
    <!-- Top Breadcrumb & Back Link -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.crm.customers.index') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold">
                <i class="bi bi-arrow-left"></i> Back to Customer 360°
            </a>
            <span class="text-xs font-mono text-slate-400">Cluster #{{ $customer['cluster_key'] }}</span>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if(!empty($customer['phone']) && \Illuminate\Support\Facades\Route::has('admin.whatsapp-cloud.index'))
                <a href="{{ route('admin.whatsapp-cloud.index', ['tab' => 'inbox', 'compose_phone' => $customer['phone'], 'compose_name' => $customer['display_name']]) }}" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-bold shadow-2xs">
                    <i class="bi bi-chat-dots-fill"></i> Send via WhatsApp Cloud API
                </a>
            @endif
            @if($customer['wa_url'])
                <a href="{{ $customer['wa_url'] }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs">
                    <i class="bi bi-whatsapp"></i> Open Direct WhatsApp Chat
                </a>
            @endif
        </div>
    </div>

    @if(session('success'))
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-800 flex items-center gap-2">
            <i class="bi bi-check-circle-fill text-emerald-600"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    <!-- Unified Identity Header Card -->
    <div class="bg-white rounded-3xl border border-slate-200/90 p-6 shadow-xs">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
            <div class="space-y-2">
                <div class="flex items-center gap-2.5 flex-wrap">
                    <h1 class="text-2xl font-black text-slate-900">{{ $customer['display_name'] }}</h1>
                    <span class="px-3 py-1 rounded-full text-xs font-extrabold bg-emerald-50 text-emerald-800 border border-emerald-200">
                        {{ $customer['lifecycle_stage'] }}
                    </span>
                    @if($customer['is_vip'])
                        <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-extrabold bg-amber-100 text-amber-800 border border-amber-300">
                            <i class="bi bi-trophy-fill"></i> VIP Repeat Guest
                        </span>
                    @endif
                    @if($customer['has_gclid'])
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-extrabold bg-blue-50 text-blue-700 border border-blue-200">
                            <i class="bi bi-google"></i> Google Ads GCLID Attributed
                        </span>
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-4 text-xs font-mono text-slate-600">
                    @if($customer['email'])
                        <span><i class="bi bi-envelope-fill text-blue-500 me-1"></i>{{ $customer['email'] }}</span>
                    @endif
                    @if($customer['phone'])
                        <span><i class="bi bi-telephone-fill text-emerald-600 me-1"></i>{{ $customer['phone'] }}</span>
                    @endif
                    @if($customer['country'])
                        <span><i class="bi bi-globe2 text-slate-400 me-1"></i>ISO {{ $customer['country'] }}</span>
                    @endif
                </div>
            </div>

            <div class="grid grid-cols-3 gap-4 shrink-0">
                <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 text-center">
                    <div class="text-[10px] font-bold uppercase text-slate-400">Lifetime Value</div>
                    <div class="text-lg font-black text-emerald-700 mt-0.5">AED {{ number_format((float) $customer['total_booking_value'], 2) }}</div>
                </div>
                <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 text-center">
                    <div class="text-[10px] font-bold uppercase text-slate-400">Bookings</div>
                    <div class="text-lg font-black text-slate-900 mt-0.5">{{ $bookings->count() }}</div>
                </div>
                <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 text-center">
                    <div class="text-[10px] font-bold uppercase text-slate-400">Unified Events</div>
                    <div class="text-lg font-black text-violet-700 mt-0.5">{{ count($timeline) }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Left 8 Cols: Full Chronological 360° Timeline -->
        <div class="lg:col-span-8 space-y-4">
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs">
                <h2 class="text-sm font-black text-slate-900 uppercase tracking-wider mb-4 flex items-center gap-2">
                    <i class="bi bi-clock-history text-primary"></i>
                    Chronological Omnichannel Journey ({{ count($timeline) }})
                </h2>

                <div class="space-y-4">
                    @forelse($timeline as $ev)
                        @php $meta = $typeIcons[$ev['type']] ?? ['icon' => 'bi-circle-fill', 'cls' => 'bg-slate-100 text-slate-600 border-slate-200']; @endphp
                        <div class="flex items-start gap-3.5 p-3.5 rounded-2xl border border-slate-100 hover:border-slate-200 bg-slate-50/50 transition">
                            <div class="w-9 h-9 rounded-xl border flex items-center justify-center shrink-0 {{ $meta['cls'] }}">
                                <i class="bi {{ $meta['icon'] }}"></i>
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="font-black text-xs text-slate-900">
                                        {{ $ev['title'] }}
                                        <span class="ms-1 font-mono text-[11px] text-slate-400">#{{ $ev['reference'] }}</span>
                                    </div>
                                    <span class="text-[11px] text-slate-400">{{ $ev['formatted_time'] }}</span>
                                </div>
                                @if($ev['subtitle'])
                                    <p class="text-xs text-slate-600 mt-1">{{ $ev['subtitle'] }}</p>
                                @endif
                                <div class="flex flex-wrap items-center gap-2 mt-2 text-[10px]">
                                    <span class="px-2 py-0.5 rounded-md bg-white border border-slate-200 font-bold uppercase text-slate-700">{{ $ev['status'] }}</span>
                                    @if($ev['amount_aed'] !== null)
                                        <span class="px-2 py-0.5 rounded-md bg-emerald-50 border border-emerald-200 font-black text-emerald-800">AED {{ number_format((float) $ev['amount_aed'], 2) }}</span>
                                    @endif
                                    @if($ev['gclid'])
                                        <span class="px-2 py-0.5 rounded-md bg-blue-50 border border-blue-200 font-mono font-bold text-blue-700">GCLID: {{ \Illuminate\Support\Str::limit($ev['gclid'], 18) }}</span>
                                    @endif
                                    @if($ev['admin_url'])
                                        <a href="{{ $ev['admin_url'] }}" class="text-primary font-bold hover:underline ms-auto">Inspect Record →</a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="text-center py-8 text-xs text-slate-400">No timeline events found for this cluster.</div>
                    @endforelse
                </div>
            </div>

            @if($recordings->isNotEmpty())
                <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs">
                    <h3 class="text-sm font-black text-slate-900 mb-3 flex items-center gap-2">
                        <i class="bi bi-camera-video-fill text-violet-600"></i>
                        Matched Visitor Session Recordings ({{ $recordings->count() }})
                    </h3>
                    <div class="divide-y divide-slate-100 text-xs">
                        @foreach($recordings as $rec)
                            <div class="py-2.5 flex items-center justify-between gap-3">
                                <div>
                                    <div class="font-bold text-slate-800">Session {{ \Illuminate\Support\Str::limit($rec->session_id, 20) }} · {{ $rec->formatted_duration }}</div>
                                    <div class="text-[11px] text-slate-500">Landing: {{ $rec->clean_landing_page }} · {{ $rec->pages_count }} pages · {{ $rec->max_scroll_percent }}% scroll</div>
                                </div>
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold border {{ $rec->engagement_meta['badge_class'] }}">
                                    {{ $rec->engagement_meta['label'] }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <!-- Right 4 Cols: Smart Pre-Rendered WhatsApp Concierge Links & Quick Lead Convert -->
        <div class="lg:col-span-4 space-y-4">
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs space-y-3">
                <h3 class="text-sm font-black text-slate-900 flex items-center gap-2">
                    <i class="bi bi-whatsapp text-emerald-600"></i>
                    1-Click Smart WhatsApp Templates
                </h3>
                <p class="text-[11px] text-slate-500">Pre-filled with this guest's latest tour, date, voucher &amp; pickup details.</p>

                <div class="space-y-2.5">
                    @forelse($whatsappTemplates as $tpl)
                        <div class="p-3 rounded-xl border border-slate-200/80 bg-slate-50/60 space-y-2">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-xs text-slate-900">{{ $tpl['name'] }}</span>
                                <span class="text-[10px] px-2 py-0.5 rounded bg-white border border-slate-200 text-slate-500 uppercase font-bold">{{ str_replace('_', ' ', $tpl['category']) }}</span>
                            </div>
                            <p class="text-[11px] text-slate-600 leading-relaxed">{{ $tpl['rendered_text'] }}</p>
                            @if($tpl['wa_url'])
                                <a href="{{ $tpl['wa_url'] }}" target="_blank" rel="noopener noreferrer" class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs transition">
                                    <i class="bi bi-whatsapp"></i> Send on WhatsApp
                                </a>
                            @else
                                <div class="text-[10px] text-amber-700 font-semibold">No valid E.164 phone on profile.</div>
                            @endif
                        </div>
                    @empty
                        <div class="text-xs text-slate-400">No active WhatsApp message templates found.</div>
                    @endforelse
                </div>
            </div>

            @php $unconvertedLead = $whatsappLeads->first(fn ($w) => $w->status !== 'converted' && !$w->converted_booking_id); @endphp
            @if($unconvertedLead)
                <div class="bg-white rounded-2xl border border-emerald-200 p-5 shadow-xs space-y-3">
                    <h3 class="text-sm font-black text-slate-900 flex items-center gap-2">
                        <i class="bi bi-lightning-charge-fill text-amber-500"></i>
                        Convert Open WhatsApp Lead (#{{ $unconvertedLead->ref_code ?: 'WA-'.$unconvertedLead->id }})
                    </h3>
                    <form action="{{ route('admin.crm.whatsapp.convert', $unconvertedLead->id) }}" method="POST" class="space-y-2.5 text-xs">
                        @csrf
                        <input type="hidden" name="name" value="{{ $customer['display_name'] }}">
                        <input type="hidden" name="phone" value="{{ $customer['phone'] ?: $unconvertedLead->phone }}">
                        @if($customer['email'])
                            <input type="hidden" name="email" value="{{ $customer['email'] }}">
                        @endif
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Tour</label>
                            <select name="tour_id" class="w-full rounded-xl border border-slate-200 px-3 py-2 bg-white">
                                @foreach($tours as $t)
                                    <option value="{{ $t->id }}">{{ $t->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Tour Date</label>
                                <input type="date" name="tour_date" value="{{ now('Asia/Dubai')->addDay()->toDateString() }}" required class="w-full rounded-xl border border-slate-200 px-2.5 py-1.5">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Adults</label>
                                <input type="number" name="adults" value="2" min="1" max="100" class="w-full rounded-xl border border-slate-200 px-2.5 py-1.5">
                            </div>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Pickup Hotel / Location</label>
                            <input type="text" name="pickup_location" placeholder="Hotel Lobby, Dubai" class="w-full rounded-xl border border-slate-200 px-3 py-1.5">
                        </div>
                        <button type="submit" class="w-full py-2 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-xs cursor-pointer">
                            Convert Lead &amp; Preserve Attribution
                        </button>
                    </form>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
