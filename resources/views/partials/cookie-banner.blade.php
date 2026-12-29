@php
    $bannerEnabled = ($settings['privacy_consent_banner_enabled'] ?? '1') !== '0';
    $bannerHeadline = $settings['privacy_banner_headline'] ?? 'Your Privacy & Cookie Choices';
    $bannerSummary = $settings['privacy_banner_summary'] ?? 'We use essential cookies to keep bookings working securely, and optional analytics & marketing cookies only with your consent.';
    $privacyEmail = $settings['privacy_contact_email'] ?? ($settings['site_email'] ?? 'info@dunesdiscoverytourism.com');
@endphp

@if($bannerEnabled)
<div x-data="{
        showBanner: false,
        showPrefs: false,
        analytics: false,
        marketing: false,
        functional: false,
        saving: false,
        scrollLocked: false,
        preferencesTrigger: null,
        releaseFocusTrap: null,
        init() {
            const current = window.DunesConsent ? window.DunesConsent.get() : null;
            const currentVersion = window.DunesConsent ? String(window.DunesConsent.version || '') : '';
            const versionMismatch = current && current.version && currentVersion && String(current.version) !== currentVersion;
            if (!current || !current.decided || versionMismatch) {
                this.showBanner = true;
            } else {
                this.analytics = !!current.analytics;
                this.marketing = !!current.marketing;
                this.functional = !!current.functional;
            }
            window.addEventListener('open-cookie-preferences', (event) => {
                const latest = window.DunesConsent ? window.DunesConsent.get() : null;
                if (latest) {
                    this.analytics = !!latest.analytics;
                    this.marketing = !!latest.marketing;
                    this.functional = !!latest.functional;
                }
                this.openPreferences(event.detail || document.activeElement);
            });
        },
        openPreferences(trigger) {
            if (this.showPrefs) return;
            this.preferencesTrigger = trigger;
            this.showPrefs = true;
            this.$nextTick(() => {
                const dialog = this.$refs.preferencesDialog;
                if (!this.showPrefs || !dialog) return;
                if (!dialog.open) {
                    dialog.showModal();
                }
                if (!this.scrollLocked) {
                    this.scrollLocked = true;
                    window.lockBodyScroll();
                }
                this.releaseFocusTrap?.();
                this.releaseFocusTrap = this.$trapDialogFocus(dialog, () => this.closePreferences());
            });
        },
        closePreferences() {
            if (!this.showPrefs && !this.scrollLocked && !this.releaseFocusTrap) return;
            const dialog = this.$refs.preferencesDialog;
            this.releaseFocusTrap?.();
            this.releaseFocusTrap = null;
            if (dialog?.open) {
                try { dialog.close(); } catch (e) {}
            }
            if (this.scrollLocked) {
                this.scrollLocked = false;
                window.unlockBodyScroll();
            }
            this.showPrefs = false;
            const trigger = this.preferencesTrigger;
            this.preferencesTrigger = null;
            this.$nextTick(() => {
                if (trigger?.getClientRects().length) {
                    trigger.focus();
                } else {
                    document.getElementById('cookiePreferencesTrigger')?.focus();
                }
            });
        },
        async submitConsent(action) {
            this.saving = true;
            if (action === 'accept_all') { this.analytics = true; this.marketing = true; this.functional = true; }
            if (action === 'reject_all' || action === 'withdraw') { this.analytics = false; this.marketing = false; this.functional = false; }

            const payload = {
                consent_id: (window.DunesConsent && window.DunesConsent.get()?.id) || '',
                action: action,
                analytics: this.analytics,
                marketing: this.marketing,
                functional: this.functional,
                page_url: window.location.href
            };

            if (window.DunesConsent && typeof window.DunesConsent.update === 'function') {
                window.DunesConsent.update(payload);
            }

            try {
                const res = await fetch('/api/v1/privacy/consent', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': window.CSRF_TOKEN || '',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(payload)
                });
                if (res.ok) {
                    const data = await res.json();
                    if (data && data.consent && data.consent.id && window.DunesConsent && typeof window.DunesConsent.update === 'function') {
                        window.DunesConsent.update(Object.assign({}, payload, { id: data.consent.id, version: data.consent.version || window.DunesConsent.version }));
                    }
                }
            } catch (e) {}

            this.saving = false;
            this.showBanner = false;
            this.closePreferences();
        }
    }"
    class="relative z-50">
    <!-- Cookie Consent Bar -->
    <div x-show="showBanner && !showPrefs"
         x-cloak
         role="region"
         aria-label="Cookie Consent Notice"
         class="fixed bottom-4 start-4 end-4 sm:start-6 sm:end-auto sm:max-w-lg bg-slate-950/95 backdrop-blur-md text-white rounded-2xl border border-slate-800 shadow-2xl p-5 z-50">
        <div class="flex items-start gap-3">
            <div class="w-9 h-9 rounded-xl bg-amber-500/15 text-amber-400 flex items-center justify-center shrink-0">
                <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
            </div>
            <div class="space-y-2 flex-1">
                <p class="text-sm font-extrabold text-white">{{ $bannerHeadline }}</p>
                <p class="text-sm text-slate-300 leading-relaxed">
                    {{ $bannerSummary }}
                    <a href="{{ localized_route('cookies') }}" class="text-amber-400 underline hover:text-amber-300 inline-block py-1">Cookie Policy</a> ·
                    <a href="{{ localized_route('privacy') }}" class="text-amber-400 underline hover:text-amber-300 inline-block py-1">Privacy Policy</a>
                </p>
                <div class="flex flex-wrap items-center gap-2 pt-1">
                    <button type="button" @click="submitConsent('accept_all')" :disabled="saving" class="px-4 py-2.5 min-h-[44px] rounded-xl bg-primary hover:bg-primary-dark text-white text-xs font-bold transition cursor-pointer">
                        Accept All
                    </button>
                    <button type="button" @click="submitConsent('reject_all')" :disabled="saving" class="px-3.5 py-2.5 min-h-[44px] rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-100 text-xs font-bold transition cursor-pointer">
                        Essential Only
                    </button>
                    <button type="button" @click="openPreferences($event.currentTarget)" class="px-3.5 py-2.5 min-h-[44px] rounded-xl border border-slate-700 text-slate-200 hover:text-white text-xs font-semibold transition cursor-pointer">
                        Manage Preferences
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Granular Cookie Preference Modal (WCAG 2.2 Dialog Semantics, Lazy-mounted on open) -->
    <template x-if="showPrefs">
    <dialog x-ref="preferencesDialog"
         @keydown.escape.stop.prevent="closePreferences()"
         @cancel.prevent="closePreferences()"
         @click.self="closePreferences()"
         aria-labelledby="cookiePrefsTitle"
         class="fixed inset-0 m-0 h-dvh w-full max-h-none max-w-none items-center justify-center bg-transparent p-4 open:flex backdrop:bg-slate-950/70 backdrop:backdrop-blur-xs">
        <div class="bg-white text-slate-900 rounded-2xl border border-slate-200 shadow-2xl max-w-md w-full max-h-full overflow-y-auto p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <p id="cookiePrefsTitle" class="text-base font-extrabold text-slate-900 mb-0">Cookie &amp; Privacy Preferences</p>
                <button type="button" @click="closePreferences()" autofocus aria-label="Close Cookie Preferences" class="w-11 h-11 rounded-full flex items-center justify-center text-slate-500 hover:text-slate-700 hover:bg-slate-100 cursor-pointer">
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </div>

            <div class="space-y-3 text-xs">
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 flex items-center justify-between gap-3">
                    <div>
                        <div class="font-bold text-slate-900">Strictly Necessary Cookies</div>
                        <div class="text-slate-500">Required for CSRF protection, session security, and booking cart continuity.</div>
                    </div>
                    <span class="rounded-full bg-emerald-100 text-emerald-800 px-2.5 py-0.5 font-bold shrink-0">Always On</span>
                </div>

                <label for="cookieConsentAnalytics" class="rounded-xl border border-slate-200 p-3 flex items-center justify-between gap-3 cursor-pointer hover:bg-slate-50">
                    <div>
                        <div class="font-bold text-slate-900">Analytics &amp; Experience Telemetry</div>
                        <div class="text-slate-500">Helps us measure Core Web Vitals and improve booking usability (GA4, Clarity, heatmaps).</div>
                    </div>
                    <input type="checkbox" id="cookieConsentAnalytics" name="consent_analytics" x-model="analytics" class="w-4 h-4 rounded border-slate-300 text-primary">
                </label>

                <label for="cookieConsentMarketing" class="rounded-xl border border-slate-200 p-3 flex items-center justify-between gap-3 cursor-pointer hover:bg-slate-50">
                    <div>
                        <div class="font-bold text-slate-900">Advertising &amp; Attribution Cookies</div>
                        <div class="text-slate-500">Supports Google Ads &amp; Meta attribution only after explicit permission.</div>
                    </div>
                    <input type="checkbox" id="cookieConsentMarketing" name="consent_marketing" x-model="marketing" class="w-4 h-4 rounded border-slate-300 text-primary">
                </label>

                <label for="cookieConsentFunctional" class="rounded-xl border border-slate-200 p-3 flex items-center justify-between gap-3 cursor-pointer hover:bg-slate-50">
                    <div>
                        <div class="font-bold text-slate-900">Functional Personalization</div>
                        <div class="text-slate-500">Saves preferred currency and recently viewed desert safaris.</div>
                    </div>
                    <input type="checkbox" id="cookieConsentFunctional" name="consent_functional" x-model="functional" class="w-4 h-4 rounded border-slate-300 text-primary">
                </label>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100">
                <button type="button" @click="submitConsent('withdraw')" :disabled="saving" class="px-3 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-700 hover:bg-slate-50">
                    Reject / Withdraw Non-Essential
                </button>
                <div class="flex gap-2">
                    <button type="button" @click="submitConsent('custom')" :disabled="saving" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold hover:opacity-90">
                        Save Choices
                    </button>
                    <button type="button" @click="submitConsent('accept_all')" :disabled="saving" class="px-4 py-2 rounded-xl bg-primary text-white text-xs font-bold hover:opacity-90">
                        Accept All
                    </button>
                </div>
            </div>
            <p class="text-[11px] text-slate-500 text-center">
                Data protection inquiries: <a href="mailto:{{ $privacyEmail }}" class="font-semibold text-primary hover:underline">{{ $privacyEmail }}</a>
            </p>
        </div>
    </dialog>
    </template>
</div>
@endif
