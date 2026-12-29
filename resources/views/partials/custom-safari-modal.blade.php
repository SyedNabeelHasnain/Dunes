@php
    $cat = $customSafariCatalog ?? app(\App\Services\CustomSafariPricingService::class)->getCatalog();
    $b1 = $cat['bases']['evening_classic'];
    $b2 = $cat['bases']['evening_premium'];
    $b3 = $cat['bases']['morning'];
    $b4 = $cat['bases']['overnight'];
    $trShared = $cat['transfers']['shared_4x4'];
    $trPrivate = $cat['transfers']['private_4x4'];
    $trVip = $cat['transfers']['vip_suv'];
    $spNone = $cat['sports']['none'];
    $spQ250 = $cat['sports']['quad_250'];
    $spQ400 = $cat['sports']['quad_400'];
    $spBuggy = $cat['sports']['buggy_1000'];
    $adVipTable = $cat['addons']['vip_table'];
    $adShisha = $cat['addons']['shisha'];
    $initialModalTotal = (int) round($b1['price'] * 2);
@endphp
<!-- Build Your Own Safari Customizer Modal (Tailwind v4 + Alpine.js) -->
<div id="customSafariModal"
     x-data="customSafariModal({
        waPhone: '{{ preg_replace('/[^0-9]/','',(string)($settings['site_whatsapp'] ?? '971502456056')) }}',
        defaultBase: { key: 'evening_classic', name: @js(__('ui.customizer.base_std_evening_title')), price: {{ (float) $b1['price'] }}, tourId: {{ (int) $b1['tour_id'] }} },
        defaultTransfer: { key: 'shared_4x4', name: @js(__('ui.customizer.vehicle_shared_title')), price: 0, type: 'flat' },
        defaultSports: { key: 'none', name: @js(__('ui.customizer.sports_none_title')), price: 0, type: 'per_person' },
        noneLabel: @js(__('ui.customizer.none'))
     })"
     x-show="$store.modal.active === 'custom-safari'"
     x-cloak
     style="display: none;"
     class="fixed inset-0 z-50 overflow-y-auto"
     role="dialog"
     aria-modal="true"
     aria-labelledby="customSafariModalLabel"
     @keydown.escape.window="if ($store.modal.active === 'custom-safari') $store.modal.close()">

    <!-- Backdrop -->
    <div x-show="$store.modal.active === 'custom-safari'"
         x-transition:enter="ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed inset-0 bg-slate-950/80 backdrop-blur-sm transition-opacity z-0"
         @click="$store.modal.close()"></div>

    <!-- Modal Dialog Panel (Lazy-mounted on open to save initial DOM nodes) -->
    <template x-if="$store.modal.active === 'custom-safari'">
    <div class="relative z-10 min-h-full flex items-center justify-center p-2 sm:p-4 text-center">
        <div class="relative z-10 w-full max-w-5xl transform overflow-hidden rounded-3xl bg-slate-950 text-start align-middle shadow-2xl transition-all border border-orange-500/40 text-white flex flex-col max-h-[92vh]"
             @click.stop>

            <!-- Modal Header -->
            <div class="flex items-center justify-between p-4 sm:p-5 border-b border-slate-800 bg-slate-900/90 backdrop-blur-md shrink-0">
                <div>
                    <div class="flex items-center gap-2 mb-1">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-primary/20 text-primary border border-primary/40 uppercase tracking-wider">
                            <i class="bi bi-sliders" aria-hidden="true"></i> {{ __('ui.customizer.badge') }}
                        </span>
                        <span class="px-2 py-0.5 rounded-full text-[9px] font-bold bg-emerald-500/20 text-emerald-400 border border-emerald-500/30">
                            DET #1430583
                        </span>
                    </div>
                    <p class="text-base sm:text-lg font-black text-white mb-0" id="customSafariModalLabel">
                        {{ __('ui.customizer.title') }}
                    </p>
                </div>
                <button type="button"
                        class="w-11 h-11 rounded-full bg-slate-800 text-slate-300 hover:text-white hover:bg-slate-700 flex items-center justify-center transition-colors cursor-pointer"
                        @click="$store.modal.close()"
                        aria-label="{{ __('ui.common.close') }}">
                    <i class="bi bi-x-lg text-sm" aria-hidden="true"></i>
                </button>
            </div>

            <!-- Modal Body (Scrollable) -->
            <div class="p-4 sm:p-6 overflow-y-auto flex-1">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

                    <!-- Left: Customizer Options (7 cols) -->
                    <div class="lg:col-span-7 space-y-6">

                        <!-- Step 1: Base -->
                        <div>
                            <div class="block text-xs font-black uppercase tracking-wider text-slate-300 mb-2.5">
                                {{ __('ui.customizer.step1_title') }}
                            </div>
                            <div class="grid grid-cols-2 gap-2.5">
                                <!-- Base 1 -->
                                <div @click="selectBase({ key: 'evening_classic', name: @js(__('ui.customizer.base_std_evening_title')), price: {{ (float) $b1['price'] }}, tourId: {{ (int) $b1['tour_id'] }} })"
                                     class="p-3 rounded-2xl cursor-pointer transition-all border text-start"
                                     :class="base.key === 'evening_classic' ? 'bg-orange-500/15 border-primary shadow-sm' : 'bg-slate-900/90 border-slate-700/80 hover:border-slate-500'">
                                    <div class="flex items-center justify-between mb-1.5">
                                        <i class="bi bi-sunset text-lg text-amber-400" aria-hidden="true"></i>
                                        <span class="px-2 py-0.5 rounded-full bg-amber-400 text-slate-950 font-black text-[9px]">{{ __('ui.customizer.badge_popular') }}</span>
                                    </div>
                                    <div class="font-bold text-white text-xs mb-0.5">{{ __('ui.customizer.base_std_evening_title') }}</div>
                                    <div class="text-slate-300 text-[10px] leading-tight">{{ __('ui.customizer.base_std_evening_desc') }}</div>
                                    <div class="font-extrabold text-amber-400 text-xs mt-2">
                                        <span data-aed="{{ (float) $b1['price'] }}" x-text="$store.currency ? $store.currency.formatDisplayPrice({{ (float) $b1['price'] }}) : '{{ __('ui.common.aed') }} {{ (int) $b1['price'] }}'">{{ __('ui.common.aed') }} {{ (int) $b1['price'] }}</span>{{ __('ui.customizer.per_guest') }}
                                    </div>
                                </div>

                                <!-- Base 2 -->
                                <div @click="selectBase({ key: 'evening_premium', name: @js(__('ui.customizer.base_vip_evening_title')), price: {{ (float) $b2['price'] }}, tourId: {{ (int) $b2['tour_id'] }} })"
                                     class="p-3 rounded-2xl cursor-pointer transition-all border text-start"
                                     :class="base.key === 'evening_premium' ? 'bg-orange-500/15 border-primary shadow-sm' : 'bg-slate-900/90 border-slate-700/80 hover:border-slate-500'">
                                    <div class="flex items-center justify-between mb-1.5">
                                        <i class="bi bi-award text-lg text-amber-400" aria-hidden="true"></i>
                                        <span class="px-2 py-0.5 rounded-full bg-slate-800 text-amber-400 border border-amber-400/40 font-black text-[9px]">{{ __('ui.customizer.badge_vip') }}</span>
                                    </div>
                                    <div class="font-bold text-white text-xs mb-0.5">{{ __('ui.customizer.base_vip_evening_title') }}</div>
                                    <div class="text-slate-300 text-[10px] leading-tight">{{ __('ui.customizer.base_vip_evening_desc') }}</div>
                                    <div class="font-extrabold text-amber-400 text-xs mt-2">
                                        <span data-aed="{{ (float) $b2['price'] }}" x-text="$store.currency ? $store.currency.formatDisplayPrice({{ (float) $b2['price'] }}) : '{{ __('ui.common.aed') }} {{ (int) $b2['price'] }}'">{{ __('ui.common.aed') }} {{ (int) $b2['price'] }}</span>{{ __('ui.customizer.per_guest') }}
                                    </div>
                                </div>

                                <!-- Base 3 -->
                                <div @click="selectBase({ key: 'morning', name: @js(__('ui.customizer.base_morning_title')), price: {{ (float) $b3['price'] }}, tourId: {{ (int) $b3['tour_id'] }} })"
                                     class="p-3 rounded-2xl cursor-pointer transition-all border text-start"
                                     :class="base.key === 'morning' ? 'bg-orange-500/15 border-primary shadow-sm' : 'bg-slate-900/90 border-slate-700/80 hover:border-slate-500'">
                                    <div class="flex items-center justify-between mb-1.5">
                                        <i class="bi bi-sunrise text-lg text-sky-400" aria-hidden="true"></i>
                                        <span class="px-2 py-0.5 rounded-full bg-sky-500/20 text-sky-300 font-black text-[9px]">{{ __('ui.customizer.badge_cooler') }}</span>
                                    </div>
                                    <div class="font-bold text-white text-xs mb-0.5">{{ __('ui.customizer.base_morning_title') }}</div>
                                    <div class="text-slate-300 text-[10px] leading-tight">{{ __('ui.customizer.base_morning_desc') }}</div>
                                    <div class="font-extrabold text-amber-400 text-xs mt-2">
                                        <span data-aed="{{ (float) $b3['price'] }}" x-text="$store.currency ? $store.currency.formatDisplayPrice({{ (float) $b3['price'] }}) : '{{ __('ui.common.aed') }} {{ (int) $b3['price'] }}'">{{ __('ui.common.aed') }} {{ (int) $b3['price'] }}</span>{{ __('ui.customizer.per_guest') }}
                                    </div>
                                </div>

                                <!-- Base 4 -->
                                <div @click="selectBase({ key: 'overnight', name: @js(__('ui.customizer.base_overnight_title')), price: {{ (float) $b4['price'] }}, tourId: {{ (int) $b4['tour_id'] }} })"
                                     class="p-3 rounded-2xl cursor-pointer transition-all border text-start"
                                     :class="base.key === 'overnight' ? 'bg-orange-500/15 border-primary shadow-sm' : 'bg-slate-900/90 border-slate-700/80 hover:border-slate-500'">
                                    <div class="flex items-center justify-between mb-1.5">
                                        <i class="bi bi-moon-stars text-lg text-emerald-400" aria-hidden="true"></i>
                                        <span class="px-2 py-0.5 rounded-full bg-emerald-500/20 text-emerald-300 font-black text-[9px]">{{ __('ui.customizer.badge_glamping') }}</span>
                                    </div>
                                    <div class="font-bold text-white text-xs mb-0.5">{{ __('ui.customizer.base_overnight_title') }}</div>
                                    <div class="text-slate-300 text-[10px] leading-tight">{{ __('ui.customizer.base_overnight_desc') }}</div>
                                    <div class="font-extrabold text-amber-400 text-xs mt-2">
                                        <span data-aed="{{ (float) $b4['price'] }}" x-text="$store.currency ? $store.currency.formatDisplayPrice({{ (float) $b4['price'] }}) : '{{ __('ui.common.aed') }} {{ (int) $b4['price'] }}'">{{ __('ui.common.aed') }} {{ (int) $b4['price'] }}</span>{{ __('ui.customizer.per_guest') }}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Step 2: Transfer -->
                        <div>
                            <div class="block text-xs font-black uppercase tracking-wider text-slate-300 mb-2.5">
                                {{ __('ui.customizer.step2_title') }}
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <div @click="transfer = { key: 'shared_4x4', name: @js(__('ui.customizer.vehicle_shared_title')), price: 0, type: 'flat' }"
                                     class="p-2.5 rounded-xl cursor-pointer transition-all border text-start"
                                     :class="transfer.key === 'shared_4x4' ? 'bg-orange-500/15 border-primary' : 'bg-slate-900/90 border-slate-700/80 hover:border-slate-500'">
                                    <div class="font-bold text-white text-xs">{{ __('ui.customizer.vehicle_shared_title') }}</div>
                                    <div class="text-emerald-400 font-bold text-[10px] mt-1">{{ __('ui.customizer.free_included') }}</div>
                                </div>
                                <div @click="transfer = { key: 'private_4x4', name: @js(__('ui.customizer.vehicle_private_title')), price: {{ (float) $trPrivate['price'] }}, type: 'flat' }"
                                     class="p-2.5 rounded-xl cursor-pointer transition-all border text-start"
                                     :class="transfer.key === 'private_4x4' ? 'bg-orange-500/15 border-primary' : 'bg-slate-900/90 border-slate-700/80 hover:border-slate-500'">
                                    <div class="font-bold text-white text-xs">{{ __('ui.customizer.vehicle_private_title') }}</div>
                                    <div class="text-amber-400 font-bold text-[10px] mt-1">+<span data-aed="{{ (float) $trPrivate['price'] }}" x-text="$store.currency ? $store.currency.formatDisplayPrice({{ (float) $trPrivate['price'] }}) : 'AED {{ (int) $trPrivate['price'] }}'">AED {{ (int) $trPrivate['price'] }}</span> {{ __('ui.customizer.flat_rate') }}</div>
                                </div>
                                <div @click="transfer = { key: 'vip_suv', name: @js(__('ui.customizer.vehicle_vip_suv_title')), price: {{ (float) $trVip['price'] }}, type: 'flat' }"
                                     class="p-2.5 rounded-xl cursor-pointer transition-all border text-start"
                                     :class="transfer.key === 'vip_suv' ? 'bg-orange-500/15 border-primary' : 'bg-slate-900/90 border-slate-700/80 hover:border-slate-500'">
                                    <div class="font-bold text-white text-xs">{{ __('ui.customizer.vehicle_vip_suv_title') }}</div>
                                    <div class="text-amber-400 font-bold text-[10px] mt-1">+<span data-aed="{{ (float) $trVip['price'] }}" x-text="$store.currency ? $store.currency.formatDisplayPrice({{ (float) $trVip['price'] }}) : 'AED {{ (int) $trVip['price'] }}'">AED {{ (int) $trVip['price'] }}</span> {{ __('ui.customizer.flat_rate') }}</div>
                                </div>
                            </div>
                        </div>

                        <!-- Step 3: Sports -->
                        <div>
                            <div class="block text-xs font-black uppercase tracking-wider text-slate-300 mb-2.5">
                                {{ __('ui.customizer.step3_title') }}
                            </div>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                <div @click="sports = { key: 'none', name: @js(__('ui.customizer.sports_none_title')), price: 0, type: 'per_person' }"
                                     class="p-2 rounded-xl cursor-pointer transition-all border text-start"
                                     :class="sports.key === 'none' ? 'bg-orange-500/15 border-primary' : 'bg-slate-900/90 border-slate-700/80 hover:border-slate-500'">
                                    <div class="font-bold text-white text-xs">{{ __('ui.customizer.none') }}</div>
                                    <div class="text-emerald-400 font-bold text-[9px] mt-1">{{ __('ui.customizer.included') }}</div>
                                </div>
                                <div @click="sports = { key: 'quad_250', name: @js(__('ui.customizer.addon_quad250_title')), price: {{ (float) $spQ250['price'] }}, type: 'per_person' }"
                                     class="p-2 rounded-xl cursor-pointer transition-all border text-start"
                                     :class="sports.key === 'quad_250' ? 'bg-orange-500/15 border-primary' : 'bg-slate-900/90 border-slate-700/80 hover:border-slate-500'">
                                    <div class="font-bold text-white text-xs">{{ __('ui.customizer.addon_quad250_title') }}</div>
                                    <div class="text-amber-400 font-bold text-[9px] mt-1">+<span data-aed="{{ (float) $spQ250['price'] }}" x-text="$store.currency ? $store.currency.formatDisplayPrice({{ (float) $spQ250['price'] }}) : 'AED {{ (int) $spQ250['price'] }}'">AED {{ (int) $spQ250['price'] }}</span></div>
                                </div>
                                <div @click="sports = { key: 'quad_400', name: @js(__('ui.customizer.addon_quad400_title')), price: {{ (float) $spQ400['price'] }}, type: 'per_person' }"
                                     class="p-2 rounded-xl cursor-pointer transition-all border text-start"
                                     :class="sports.key === 'quad_400' ? 'bg-orange-500/15 border-primary' : 'bg-slate-900/90 border-slate-700/80 hover:border-slate-500'">
                                    <div class="font-bold text-white text-xs">{{ __('ui.customizer.addon_quad400_title') }}</div>
                                    <div class="text-amber-400 font-bold text-[9px] mt-1">+<span data-aed="{{ (float) $spQ400['price'] }}" x-text="$store.currency ? $store.currency.formatDisplayPrice({{ (float) $spQ400['price'] }}) : 'AED {{ (int) $spQ400['price'] }}'">AED {{ (int) $spQ400['price'] }}</span></div>
                                </div>
                                <div @click="sports = { key: 'buggy_1000', name: @js(__('ui.customizer.addon_buggy_title')), price: {{ (float) $spBuggy['price'] }}, type: 'per_2_seater' }"
                                     class="p-2 rounded-xl cursor-pointer transition-all border text-start"
                                     :class="sports.key === 'buggy_1000' ? 'bg-orange-500/15 border-primary' : 'bg-slate-900/90 border-slate-700/80 hover:border-slate-500'">
                                    <div class="font-bold text-white text-xs">{{ __('ui.customizer.addon_buggy_title') }}</div>
                                    <div class="text-amber-400 font-bold text-[9px] mt-1">+<span data-aed="{{ (float) $spBuggy['price'] }}" x-text="$store.currency ? $store.currency.formatDisplayPrice({{ (float) $spBuggy['price'] }}) : 'AED {{ (int) $spBuggy['price'] }}'">AED {{ (int) $spBuggy['price'] }}</span></div>
                                </div>
                            </div>
                        </div>

                        <!-- Step 4: Addons -->
                        <div>
                            <div class="block text-xs font-black uppercase tracking-wider text-slate-300 mb-2.5">
                                {{ __('ui.customizer.step4_camp_title') }}
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div @click="toggleAddon({ key: 'vip_table', name: @js(__('ui.customizer.addon_vip_service_title')), price: {{ (float) $adVipTable['price'] }}, type: 'per_person' })"
                                     class="p-2.5 rounded-xl cursor-pointer transition-all border flex items-center justify-between"
                                     :class="hasAddon('vip_table') ? 'bg-orange-500/15 border-primary' : 'bg-slate-900/90 border-slate-700/80 hover:border-slate-500'">
                                    <div class="flex items-center gap-2">
                                        <input type="checkbox" id="customAddonVipTable" name="custom_addon_vip_table" :checked="hasAddon('vip_table')" aria-label="{{ __('ui.customizer.addon_vip_service_title') }}" tabindex="-1" class="rounded border-slate-700 text-primary focus:ring-0 pointer-events-none">
                                        <span class="text-white text-xs font-semibold">{{ __('ui.customizer.addon_vip_service_title') }}</span>
                                    </div>
                                    <span class="text-amber-400 text-[10px] font-bold">+<span data-aed="{{ (float) $adVipTable['price'] }}" x-text="$store.currency ? $store.currency.formatDisplayPrice({{ (float) $adVipTable['price'] }}) : 'AED {{ (int) $adVipTable['price'] }}'">AED {{ (int) $adVipTable['price'] }}</span></span>
                                </div>
                                <div @click="toggleAddon({ key: 'shisha', name: @js(__('ui.customizer.addon_shisha_title')), price: {{ (float) $adShisha['price'] }}, type: 'flat' })"
                                     class="p-2.5 rounded-xl cursor-pointer transition-all border flex items-center justify-between"
                                     :class="hasAddon('shisha') ? 'bg-orange-500/15 border-primary' : 'bg-slate-900/90 border-slate-700/80 hover:border-slate-500'">
                                    <div class="flex items-center gap-2">
                                        <input type="checkbox" id="customAddonShisha" name="custom_addon_shisha" :checked="hasAddon('shisha')" aria-label="{{ __('ui.customizer.addon_shisha_title') }}" tabindex="-1" class="rounded border-slate-700 text-primary focus:ring-0 pointer-events-none">
                                        <span class="text-white text-xs font-semibold">{{ __('ui.customizer.addon_shisha_title') }}</span>
                                    </div>
                                    <span class="text-amber-400 text-[10px] font-bold">+<span data-aed="{{ (float) $adShisha['price'] }}" x-text="$store.currency ? $store.currency.formatDisplayPrice({{ (float) $adShisha['price'] }}) : 'AED {{ (int) $adShisha['price'] }}'">AED {{ (int) $adShisha['price'] }}</span></span>
                                </div>
                            </div>
                        </div>

                    </div>

                    <!-- Right: Summary & Instant Checkout (5 cols) -->
                    <div class="lg:col-span-5">
                        <div class="p-4 sm:p-5 rounded-2xl bg-slate-900/95 border border-slate-700/80 flex flex-col h-full justify-between shadow-xl">

                            <!-- Guest Counter -->
                            <div>
                                <div class="flex items-center justify-between p-3 rounded-xl bg-slate-950/80 border border-slate-700/80 mb-4">
                                    <div>
                                        <div class="font-bold text-white text-xs">{{ __('ui.customizer.guests_label') }}</div>
                                        <div class="text-slate-300 text-[10px]">{{ __('ui.customizer.adults_age_hint') }}</div>
                                    </div>
                                    <div class="flex items-center gap-3">
                                        <button type="button"
                                                class="w-11 h-11 rounded-full border border-slate-700 hover:border-slate-500 bg-slate-800 text-white flex items-center justify-center text-sm font-bold transition-colors cursor-pointer"
                                                @click="decrementAdults()"
                                                aria-label="Decrease guests">-</button>
                                        <span class="font-black text-white text-base w-6 text-center" x-text="adults">2</span>
                                        <button type="button"
                                                class="w-11 h-11 rounded-full border border-amber-400/50 hover:bg-amber-400 hover:text-slate-950 bg-slate-800 text-amber-400 flex items-center justify-center text-sm font-bold transition-colors cursor-pointer"
                                                @click="incrementAdults()"
                                                aria-label="Increase guests">+</button>
                                    </div>
                                </div>

                                <!-- Live Specs Breakdown -->
                                <div class="space-y-2 mb-4 text-xs">
                                    <div class="flex justify-between text-slate-300">
                                        <span>{{ __('ui.customizer.summary_base') }}:</span>
                                        <strong class="text-white font-semibold text-end" x-text="base.name">{{ __('ui.customizer.base_std_evening_title') }}</strong>
                                    </div>
                                    <div class="flex justify-between text-slate-300">
                                        <span>{{ __('ui.customizer.summary_vehicle') }}:</span>
                                        <strong class="text-white font-semibold text-end" x-text="transfer.name">{{ __('ui.customizer.vehicle_shared_title') }}</strong>
                                    </div>
                                    <div class="flex justify-between text-slate-300">
                                        <span>{{ __('ui.customizer.summary_sports') }}:</span>
                                        <strong class="text-white font-semibold text-end" x-text="sports.name">{{ __('ui.customizer.sports_none_title') }}</strong>
                                    </div>
                                    <div class="flex justify-between text-slate-300">
                                        <span>{{ __('ui.customizer.summary_addons') }}:</span>
                                        <strong class="text-white font-semibold text-end" x-text="summaryAddons">{{ __('ui.customizer.none') }}</strong>
                                    </div>
                                </div>
                            </div>

                            <!-- Total Display & CTAs -->
                            <div class="pt-4 border-t border-slate-700/80 text-center">
                                <span class="text-[10px] uppercase font-bold text-slate-300 block tracking-wider mb-0.5">{{ __('ui.customizer.summary_total') }}</span>
                                <div class="text-3xl font-black text-amber-400 font-mono my-1" :data-aed="total" x-text="$store.currency ? $store.currency.formatDisplayPrice(total) : ('AED ' + total)">{{ __('ui.common.aed') }} {{ $initialModalTotal }}</div>
                                <div class="text-emerald-400 font-semibold text-[10px] mb-4 flex items-center justify-center gap-1">
                                    <i class="bi bi-shield-check" aria-hidden="true"></i> {{ __('ui.customizer.guarantee_line') }}
                                </div>

                                <div class="space-y-2">
                                    <button type="button"
                                            class="w-full py-3.5 min-h-[44px] rounded-full bg-gradient-to-r from-orange-500 to-amber-500 hover:from-orange-600 hover:to-amber-600 text-white font-extrabold text-xs sm:text-sm shadow-md transition-all cursor-pointer flex items-center justify-center gap-2"
                                            @click="book()">
                                        <i class="bi bi-calendar-check-fill" aria-hidden="true"></i>
                                        <span>{{ __('ui.customizer.book_custom_btn') }}</span>
                                    </button>
                                    <a :href="waUrl"
                                       target="_blank"
                                       rel="noopener noreferrer"
                                       class="w-full py-3 min-h-[44px] rounded-full bg-emerald-500 hover:bg-emerald-600 text-white font-bold text-xs sm:text-sm shadow-xs transition-colors flex items-center justify-center gap-2 cursor-pointer"
                                       :data-tour-name="base ? base.name : 'Custom Desert Safari'"
                                       @click.prevent.stop="window.openWhatsApp ? window.openWhatsApp(base ? base.name : 'Custom Desert Safari', waUrl) : null">
                                        <i class="bi bi-whatsapp" aria-hidden="true"></i>
                                        <span>{{ __('ui.customizer.whatsapp_help') }}</span>
                                    </a>
                                </div>
                            </div>

                        </div>
                    </div>

                </div>
            </div>

        </div>
    </div>
    </template>
</div>
