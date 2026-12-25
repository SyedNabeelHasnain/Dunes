import { readLocalStorage } from '../utils/dom.js';

export function registerCurrencyStore(Alpine) {
// =============================================================================
// 1. ALPINE.JS REACTIVE STORES
// =============================================================================

/**
 * 1.1 Currency Store: Multi-currency conversion (AED, USD, EUR, GBP, SAR, INR)
 */
Alpine.store('currency', {
    code: 'AED',
    rates: {
        'AED': 1.0,
        'USD': 0.2723,
        'EUR': 0.2510,
        'GBP': 0.2150,
        'SAR': 1.0210,
        'INR': 22.85
    },
    symbols: {
        'AED': 'AED',
        'USD': '$',
        'EUR': '€',
        'GBP': '£',
        'SAR': 'SAR',
        'INR': '₹'
    },
    flags: {
        'AED': '\uD83C\uDDE6\uD83C\uDDEA',
        'USD': '\uD83C\uDDFA\uD83C\uDDF8',
        'EUR': '\uD83C\uDDEA\uD83C\uDDFA',
        'GBP': '\uD83C\uDDEC\uD83C\uDDE7',
        'SAR': '\uD83C\uDDF8\uD83C\uDDE6',
        'INR': '\uD83C\uDDEE\uD83C\uDDF3'
    },

    init() {
        if (window.DunesRates && typeof window.DunesRates === 'object') {
            this.rates = Object.assign({}, this.rates, window.DunesRates);
        }
        document.querySelectorAll('.currency-option[data-currency][data-rate]').forEach(btn => {
            const c = btn.dataset.currency;
            const r = parseFloat(btn.dataset.rate);
            if (c && !isNaN(r) && r > 0) {
                this.rates[c] = r;
            }
        });
        const saved = readLocalStorage('dunes_currency');
        this.code = Object.hasOwn(this.rates, saved) ? saved : 'AED';
        // Skip redundant full-DOM price rewrite on initial load when already in default SSR AED
        if (this.code !== 'AED') {
            this.setCurrency(this.code, false);
        }
    },

    set(code) {
        this.setCurrency(code, true);
    },

    format(aed) {
        return this.formatDisplayPrice(aed);
    },

    setCurrency(code, showToast = false) {
        if (!Object.hasOwn(this.rates, code)) return;
        this.code = code;
        try {
            localStorage.setItem('dunes_currency', code);
        } catch (e) {}
        try {
            document.cookie = `dunes_currency=${encodeURIComponent(code)};path=/;max-age=31536000;SameSite=Lax`;
        } catch (e) {}

        const flag = this.flags[code] || '';
        const symbol = this.symbols[code] || code;

        // Update UI text indicators
        document.querySelectorAll('.current-currency-flag').forEach(el => el.textContent = flag);
        document.querySelectorAll('.current-currency-code').forEach(el => el.textContent = code);

        // Update dropdown option states
        document.querySelectorAll('.currency-option').forEach(btn => {
            const isMatch = btn.dataset.currency === code;
            btn.classList.toggle('active', isMatch);
            const check = btn.querySelector('.checkmark');
            if (check) {
                check.classList.toggle('d-none', !isMatch);
                check.classList.toggle('hidden', !isMatch);
            }
        });

        // Re-evaluate all [data-aed] price elements across the portal
        this.convertAllPrices(code);

        // Re-calculate booking modal totals if present
        if (window.App && typeof window.App.updateTotal === 'function') {
            window.App.updateTotal();
        }

        if (showToast && window.App && typeof window.App.toast === 'function') {
            window.App.toast(`Display currency set to ${code} (${symbol})`, 'success');
        }

        try {
            window.dispatchEvent(new CustomEvent('currencyChanged', { detail: { currency: code, symbol: symbol } }));
        } catch (e) {}
    },

    formatPriceHtml(aedAmount, isOldPrice = false, showAedSuffix = true, isAddon = false) {
        const aed = parseFloat(aedAmount) || 0;
        const code = this.code || 'AED';
        const prefix = isAddon ? '+' : '';

        if (code === 'AED') {
            const formatted = Number(aed).toLocaleString('en-US', {
                minimumFractionDigits: (aed % 1 !== 0) ? 2 : 0,
                maximumFractionDigits: 2
            });
            return `${prefix}AED ${formatted}`;
        }

        const rate = this.rates[code] || 1;
        const symbol = this.symbols[code] || code;
        const converted = aed * rate;

        let formattedForeign;
        if (code === 'INR') {
            formattedForeign = `${prefix}${symbol}${Math.round(converted).toLocaleString('en-US')}`;
        } else if (code === 'SAR') {
            formattedForeign = `${prefix}${Math.round(converted).toLocaleString('en-US')} SAR`;
        } else {
            if (converted >= 10) {
                formattedForeign = `${prefix}${symbol}${Math.round(converted).toLocaleString('en-US')}`;
            } else {
                formattedForeign = `${prefix}${symbol}${Number(converted).toFixed(2)}`;
            }
        }

        if (isOldPrice) {
            return formattedForeign;
        }

        if (showAedSuffix) {
            const baseStr = Number(aed).toLocaleString('en-US', {
                minimumFractionDigits: (aed % 1 !== 0) ? 2 : 0,
                maximumFractionDigits: 2
            });
            return `${formattedForeign} <small class="text-muted fw-normal" style="font-size: 0.75em; letter-spacing: 0;">(${prefix}AED ${baseStr})</small>`;
        }

        return formattedForeign;
    },

    convertAllPrices(code) {
        const targetCode = code || this.code || 'AED';

        // 1. Update elements with explicit [data-aed]
        document.querySelectorAll('[data-aed]').forEach(el => {
            const aed = parseFloat(el.dataset.aed);
            if (isNaN(aed) || aed <= 0) return;

            const isOld = el.classList.contains('text-decoration-line-through') ||
                          el.classList.contains('line-through') ||
                          el.classList.contains('old') ||
                          el.classList.contains('rc-old-price');
            const isAddon = el.dataset.isAddon === 'true' || el.textContent.trim().startsWith('+');
            const noSub = el.dataset.noSub === 'true' || isOld;

            el.innerHTML = this.formatPriceHtml(aed, isOld, !noSub, isAddon);
        });

        // 2. Auto-scan elements with price classes that might not yet have data-aed initialized
        const priceSelectors = [
            '.rc-cur-price', '.rc-old-price', '.tier-card-price .current', '.tier-card-price .old',
            '.package-option .text-primary', '.package-option .text-secondary'
        ];
        document.querySelectorAll(priceSelectors.join(',')).forEach(el => {
            if (!el.dataset.aed) {
                const txt = el.textContent.trim();
                const match = txt.match(/(?:AED|Dhs|د\.إ)\s*([0-9,]+(?:\.[0-9]{1,2})?)/i) || (el.dataset.price ? [null, el.dataset.price] : null);
                if (match) {
                    const val = parseFloat(String(match[1]).replace(/,/g, ''));
                    if (!isNaN(val) && val > 0) {
                        el.dataset.aed = val;
                        const isOld = el.classList.contains('text-decoration-line-through') || el.classList.contains('old') || el.classList.contains('rc-old-price');
                        el.innerHTML = this.formatPriceHtml(val, isOld, !isOld);
                    }
                }
            }
        });

        // 3. Update modal totals if available
        if (window.App && typeof window.App.updateTotal === 'function') {
            window.App.updateTotal();
        }
    },

    formatDisplayPrice(aedAmount) {
        const aed = parseFloat(aedAmount) || 0;
        const code = this.code || 'AED';
        const formattedAED = 'AED ' + Number(aed).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        if (code === 'AED') {
            return formattedAED;
        }

        const rate = this.rates[code] || 1;
        const converted = aed * rate;
        const symbol = this.symbols[code] || code;
        let formattedForeign;
        if (code === 'INR' || code === 'SAR') {
            formattedForeign = `${symbol} ${Number(converted).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
        } else {
            formattedForeign = `${symbol}${Number(converted).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
        }

        return `${formattedForeign} <span class="text-muted fw-normal small" style="font-size: 0.85em;">(~ ${formattedAED})</span>`;
    }
});
}
