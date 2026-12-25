@php
    $dropdownId = $switcherId ?? 'langCurrencyDropdownBtn';
    $curLocale = $currentLocale ?? app()->getLocale();
    $langs = $activeLanguages ?? \App\Models\Language::getActive();
    $sArr = $settings ?? [];
    $currencies = [
        ['code' => 'AED', 'flag' => 'د.إ', 'symbol' => 'AED', 'rate' => '1', 'label' => 'UAE Dirham'],
        ['code' => 'USD', 'flag' => '$', 'symbol' => '$', 'rate' => (string) ($sArr['currency_rate_usd'] ?? '0.2723'), 'label' => 'US Dollar'],
        ['code' => 'EUR', 'flag' => '€', 'symbol' => '€', 'rate' => (string) ($sArr['currency_rate_eur'] ?? '0.2510'), 'label' => 'Euro'],
        ['code' => 'GBP', 'flag' => '£', 'symbol' => '£', 'rate' => (string) ($sArr['currency_rate_gbp'] ?? '0.2150'), 'label' => 'British Pound'],
        ['code' => 'SAR', 'flag' => '﷼', 'symbol' => 'SAR', 'rate' => (string) ($sArr['currency_rate_sar'] ?? '1.0210'), 'label' => 'Saudi Riyal'],
        ['code' => 'INR', 'flag' => '₹', 'symbol' => '₹', 'rate' => (string) ($sArr['currency_rate_inr'] ?? '22.85'), 'label' => 'Indian Rupee'],
    ];
@endphp
<div class="relative inline-block text-start" x-data="{ open: false, activeTab: 'lang', currencies: @js($currencies) }" @click.outside="open = false" @keydown.escape.window="open = false">
    <button @click="open = !open" :aria-expanded="open" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-full text-xs font-bold text-slate-800 bg-white border border-slate-200/90 shadow-2xs hover:border-primary/50 transition-all cursor-pointer min-h-[44px]" type="button" id="{{ $dropdownId }}" aria-label="{{ __('ui.common.language_currency_switcher') }}">
        <i class="bi bi-globe2 text-xs text-primary leading-none" aria-hidden="true"></i>
        <span class="font-extrabold uppercase text-xs">{{ strtoupper($curLocale) }}</span>
        <span class="text-slate-300">/</span>
        <span class="current-currency-code font-extrabold text-xs" x-text="$store.currency ? $store.currency.code : 'AED'">AED</span>
        <i class="bi bi-chevron-down text-xs text-slate-500 transition-transform duration-200" :class="{ 'rotate-180': open }" aria-hidden="true"></i>
    </button>
    <template x-if="open">
    <div class="absolute end-0 mt-2 w-64 rounded-2xl bg-white p-2.5 shadow-xl border border-slate-200 z-50 focus:outline-none">
        <!-- Tabs Header -->
        <div class="flex items-center p-1 bg-slate-100 rounded-xl mb-2 text-xs font-bold">
            <button type="button" @click="activeTab = 'lang'"
                    :class="activeTab === 'lang' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                    class="flex-1 py-2 min-h-[40px] rounded-lg text-center transition-all cursor-pointer flex items-center justify-center gap-1.5">
                <i class="bi bi-globe2 text-xs text-primary" aria-hidden="true"></i>
                <span>{{ __('ui.common.language') }}</span>
            </button>
            <button type="button" @click="activeTab = 'curr'"
                    :class="activeTab === 'curr' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                    class="flex-1 py-2 min-h-[40px] rounded-lg text-center transition-all cursor-pointer flex items-center justify-center gap-1.5">
                <i class="bi bi-currency-exchange text-xs text-amber-500" aria-hidden="true"></i>
                <span>{{ __('ui.common.currency') }}</span>
            </button>
        </div>

        <!-- Language Tab Content -->
        <div x-show="activeTab === 'lang'" class="space-y-1">
            <div class="px-2 py-0.5 text-xs font-extrabold uppercase tracking-wider text-slate-500">
                {{ __('ui.common.language') }}
            </div>
            @foreach($langs as $language)
                @php
                    $isCur = $language->code === $curLocale;
                    $switchUrl = switch_locale_url($language->code);
                @endphp
                <a href="{{ $switchUrl }}"
                   class="w-full rounded-xl px-3 py-2.5 min-h-[44px] text-xs font-semibold {{ $isCur ? 'bg-orange-50/80 text-primary font-bold' : 'text-slate-700 hover:bg-slate-50 hover:text-primary' }} flex items-center justify-between transition-colors">
                    <span class="flex items-center gap-1.5">
                        <span>{{ $language->name }}</span>
                        @if($language->native_name && $language->native_name !== $language->name)
                            <small class="text-slate-500 font-normal">({{ $language->native_name }})</small>
                        @endif
                    </span>
                    @if($isCur)
                        <i class="bi bi-check2 text-primary font-bold" aria-hidden="true"></i>
                    @endif
                </a>
            @endforeach
        </div>

        <!-- Currency Tab Content -->
        <div x-show="activeTab === 'curr'" class="space-y-1" style="display: none;">
            <div class="px-2 py-0.5 text-xs font-extrabold uppercase tracking-wider text-slate-500">
                {{ __('ui.common.currency') }}
            </div>
            <template x-for="c in currencies" :key="c.code">
                <button type="button"
                        aria-label="{{ __('ui.common.currency') }}"
                        :aria-label="c.code + ' (' + c.label + ')'"
                        @click="open = false; if ($store.currency) { $store.currency.setCurrency(c.code, c.symbol, c.flag, parseFloat(c.rate) || 1); }"
                        class="w-full rounded-xl px-2.5 py-2.5 min-h-[44px] text-xs font-semibold text-slate-700 hover:bg-orange-50 hover:text-primary flex items-center justify-between transition-colors currency-option cursor-pointer"
                        :class="($store.currency && $store.currency.code === c.code) ? 'active bg-orange-50/70 text-primary font-bold' : ''"
                        :data-currency="c.code"
                        :data-flag="c.flag"
                        :data-symbol="c.symbol"
                        :data-rate="c.rate">
                    <span class="flex items-center gap-2">
                        <span class="w-6 h-5 rounded-md bg-slate-100 text-slate-700 font-bold text-xs inline-flex items-center justify-center shrink-0" x-text="c.flag"></span>
                        <span><span x-text="c.code"></span> <small class="text-slate-500 font-normal" x-text="'(' + c.label + ')'"></small></span>
                    </span>
                    <i class="bi bi-check2 text-primary font-bold checkmark" :class="($store.currency && $store.currency.code === c.code) ? '' : 'hidden d-none'" aria-hidden="true"></i>
                </button>
            </template>
        </div>
    </div>
    </template>
</div>
