import { escapeHtml, lockBodyScroll, unlockBodyScroll, attachDialogFocusTrap } from '../utils/dom.js';

export function registerModalAndNavStores(Alpine) {
Alpine.magic('trapDialogFocus', () => attachDialogFocusTrap);

/**
 * 1.2 Mobile Navigation Store
 */
Alpine.store('mobileNav', {
    open: false,
    _lastFocused: null,
    _releaseTrap: null,
    toggle() {
        this.open = !this.open;
        const sheet = document.getElementById('mobileSheet') || document.getElementById('mainOffcanvas');
        if (this.open) {
            this._lastFocused = document.activeElement instanceof HTMLElement ? document.activeElement : null;
            lockBodyScroll();
            if (sheet) {
                sheet.classList.add('active');
                this._releaseTrap?.();
                this._releaseTrap = attachDialogFocusTrap(sheet, () => this.close());
            }
        } else {
            this._releaseTrap?.();
            this._releaseTrap = null;
            unlockBodyScroll();
            if (sheet) sheet.classList.remove('active');
            if (this._lastFocused && typeof this._lastFocused.focus === 'function') {
                this._lastFocused.focus();
                this._lastFocused = null;
            }
        }
    },
    close() {
        if (!this.open) return;
        this.open = false;
        this._releaseTrap?.();
        this._releaseTrap = null;
        unlockBodyScroll();
        const sheet = document.getElementById('mobileSheet') || document.getElementById('mainOffcanvas');
        if (sheet) sheet.classList.remove('active');
        if (this._lastFocused && typeof this._lastFocused.focus === 'function') {
            this._lastFocused.focus();
            this._lastFocused = null;
        }
    }
});

/**
 * 1.3 Reactive Modal & Drawer Store
 * Replaces Bootstrap Modal and Offcanvas with pure DOM & Alpine control.
 */
Alpine.store('modal', {
    active: null,
    data: {},
    backdropEl: null,
    _lastFocused: null,
    _releaseTrap: null,

    ensureMounted(id) {
        if (!id) return null;
        const map = {
            'booking': 'bookingModal',
            'safari-matcher': 'safariMatcherModal',
            'search': 'globalSearchModal',
            'welcome-offer': 'welcomeOfferModal',
            'exit-intent': 'exitIntentModal',
            'custom-safari': 'customSafariModal',
            'compare': 'compareDrawer',
            'whatsapp': 'whatsappModal',
            'legal': 'legalModal'
        };
        const normalized = id.startsWith('#') ? id.slice(1) : id;
        const canonicalKey = Object.keys(map).find(k => k === normalized || map[k] === normalized) || normalized;
        const elId = map[canonicalKey] || normalized;
        const existing = document.getElementById(elId);
        if (existing) return existing;

        const tpl = document.querySelector(`template[data-lazy-modal="${canonicalKey}"]`) || document.getElementById(`${elId}Tpl`);
        if (!tpl || !tpl.content) return null;

        const frag = tpl.content.cloneNode(true);
        const parent = tpl.parentNode || document.body;
        parent.insertBefore(frag, tpl.nextSibling);
        tpl.remove();

        const mounted = document.getElementById(elId);
        if (mounted && window.Alpine && typeof window.Alpine.initTree === 'function') {
            try { window.Alpine.initTree(mounted); } catch (e) {}
        }

        if (canonicalKey === 'booking' && window.App) {
            window.App.initForms?.();
            window.App.initPhoneInputs?.();
            window.App.initBooking?.();
            window.App.initPaymentOptions?.();
            window.App.initQty?.();
            window.App.initDateCards?.();
            window.App.initEmailVerification?.();
            if (typeof window.__initBookingPromoCode === 'function') {
                window.__initBookingPromoCode();
            }
        } else if (canonicalKey === 'whatsapp' && window.App) {
            window.App.initForms?.();
            window.App.initPhoneInputs?.();
            window.App.initWhatsAppFormFields?.();
        } else if (window.App) {
            window.App.initForms?.();
            window.App.initPhoneInputs?.();
        }
        return mounted;
    },

    getModalElement(id) {
        if (!id) return null;
        const map = {
            'booking': 'bookingModal',
            'safari-matcher': 'safariMatcherModal',
            'search': 'globalSearchModal',
            'welcome-offer': 'welcomeOfferModal',
            'exit-intent': 'exitIntentModal',
            'custom-safari': 'customSafariModal',
            'compare': 'compareDrawer',
            'whatsapp': 'whatsappModal',
            'legal': 'legalModal'
        };
        const elId = map[id] || (id.startsWith('#') ? id.slice(1) : id);
        return document.getElementById(elId) || this.ensureMounted(id);
    },

    open(id, data = {}) {
        if (id === 'whatsapp') {
            const formEnabled = (
                typeof window.WHATSAPP_FORM_ENABLED === 'undefined' ||
                window.WHATSAPP_FORM_ENABLED === '1' ||
                window.WHATSAPP_FORM_ENABLED === 1 ||
                window.WHATSAPP_FORM_ENABLED === true ||
                window.WHATSAPP_FORM_ENABLED === 'true' ||
                window.WHATSAPP_FORM_ENABLED === 'yes'
            );
            if (!formEnabled && window.App && typeof window.App.openWhatsApp === 'function') {
                window.App.openWhatsApp(data?.tourName || '', data?.href || '');
                return;
            }
        }

        const el = this.getModalElement(id);
        if (!el) {
            console.warn(`[Alpine.modal] Element for "${id}" not found.`);
            return;
        }

        const hadActiveModal = Boolean(this.active);
        if (!hadActiveModal && document.activeElement instanceof HTMLElement) {
            this._lastFocused = document.activeElement;
        }
        // Close any other active modal first (keeping existing body scroll lock)
        if (this.active && this.active !== id) {
            this.close(false);
        }

        this.active = id;
        this.data = data;
        if (!hadActiveModal) {
            lockBodyScroll();
        }

        const isOffcanvas = el.classList.contains('offcanvas');

        // Cleanup any orphaned backdrops from previous modals
        this.removeBackdrops();

        // Display Element
        if (isOffcanvas) {
            el.classList.add('show', 'active');
            el.style.visibility = 'visible';
            el.removeAttribute('aria-hidden');
            el.setAttribute('aria-modal', 'true');
            if (id === 'compare' && Alpine.store('compare')) {
                Alpine.store('compare').renderDrawer();
            }
        } else {
            el.style.display = 'block';
            el.removeAttribute('aria-hidden');
            el.setAttribute('aria-modal', 'true');
            void el.offsetWidth; // Force CSS reflow for smooth fade transition
            el.classList.add('show', 'active');

            if (id === 'compare' && Alpine.store('compare')) {
                Alpine.store('compare').renderDrawer();
            }

            // Modal-specific state initializers
            if (id === 'booking' && window.App) {
                const bf = document.getElementById('bookingForm');
                if (bf) bf._ddtIdempotencyKey = 'ddt_' + Date.now() + '_' + Math.random().toString(36).slice(2, 12);
                window.App.currentStep = 1;
                window.App.initPhoneInputs?.();

                const tourSel = document.getElementById('bookingTour');
                const titleEl = document.getElementById('bookingModalTitle');
                const wrapper = document.getElementById('tourSelectWrapper');

                const isCustomInp = document.getElementById('bookingIsCustomBuilder');
                const customDataInp = document.getElementById('bookingCustomQuoteData');
                const customCard = document.getElementById('customBuilderCard');

                if (data.customQuote) {
                    window.customBuilderQuote = data.customQuote;
                    const quoteBasePrice = parseFloat(data.customQuote.subtotal !== undefined ? data.customQuote.subtotal : data.customQuote.total) || 0;
                    const quoteFinalPrice = parseFloat(data.customQuote.total) || quoteBasePrice;
                    if (isCustomInp) isCustomInp.value = '1';
                    if (customDataInp) customDataInp.value = JSON.stringify(data.customQuote);

                    if (customCard) {
                        customCard.classList.remove('hidden', 'd-none');
                        const itemsEl = document.getElementById('customBuilderSummaryItems');
                        if (itemsEl) {
                            const addonsText = data.customQuote.addons?.length
                                ? data.customQuote.addons.map(a => `${escapeHtml(a.name)} (+AED ${escapeHtml(a.price)})`).join(', ')
                                : 'None';
                            itemsEl.innerHTML = `
                                <div><strong>Base Safari:</strong> ${escapeHtml(data.customQuote.base_name)} (AED ${escapeHtml(data.customQuote.base_price)}/guest)</div>
                                <div><strong>Vehicle Transfer:</strong> ${escapeHtml(data.customQuote.transfer_name)} (${data.customQuote.transfer_price > 0 ? '+AED ' + escapeHtml(data.customQuote.transfer_price) : 'Included'})</div>
                                <div><strong>Motorsports:</strong> ${escapeHtml(data.customQuote.sports_name)} (${data.customQuote.sports_price > 0 ? '+AED ' + escapeHtml(data.customQuote.sports_price) + (data.customQuote.sports_type === 'per_person' ? '/guest' : '') : 'Included'})</div>
                                <div><strong>Addons:</strong> ${addonsText}</div>
                            `;
                        }
                        const priceEl = document.getElementById('customBuilderSummaryPrice');
                        if (priceEl) { priceEl.setAttribute('data-aed', String(quoteFinalPrice)); priceEl.innerText = Alpine.store('currency') ? Alpine.store('currency').formatDisplayPrice(quoteFinalPrice) : `AED ${quoteFinalPrice.toFixed(2)}`; }
                    }

                    if (wrapper) wrapper.classList.add('hidden', 'd-none');
                    if (titleEl) titleEl.textContent = 'Custom Safari Configurator';

                    const tierCardsEl = document.getElementById('tierCards');
                    if (tierCardsEl) {
                        const guestTotal = (parseInt(data.customQuote.adults, 10) || 1) + (parseInt(data.customQuote.children, 10) || 0);
                        tierCardsEl.innerHTML = `
                            <div class="tier-card selected" data-tier="1" data-price="${escapeHtml(quoteBasePrice)}" data-price-type="per package" data-guest-count="${guestTotal}" data-capacity="${guestTotal}">
                                <div class="tier-popular-badge">Configured Spec</div>
                                <div class="tier-card-inner">
                                    <div class="tier-card-info">
                                        <h4>${escapeHtml(data.customQuote.base_name)}</h4>
                                        <p>${escapeHtml(data.customQuote.transfer_name)} &bull; ${escapeHtml(data.customQuote.sports_name)}</p>
                                    </div>
                                    <div class="tier-card-right">
                                        <div class="tier-card-price">
                                            <div class="current" data-aed="${escapeHtml(quoteBasePrice)}">AED ${quoteBasePrice.toFixed(2)}</div>
                                        </div>
                                        <div class="tier-card-check"><i class="bi bi-check-lg"></i></div>
                                    </div>
                                </div>
                            </div>
                        `;
                    }
                    const selectedTier = document.getElementById('selectedTier');
                    if (selectedTier) selectedTier.value = '1';
                    window.App.selectedTier = '1';
                    window.App.selectedPrice = quoteBasePrice;

                    const requestsInput = document.getElementById('bookingRequests');
                    if (requestsInput) requestsInput.value = data.customQuote.spec_text;
                } else {
                    window.customBuilderQuote = null;
                    if (isCustomInp) isCustomInp.value = '0';
                    if (customDataInp) customDataInp.value = '';
                    if (customCard) customCard.classList.add('hidden', 'd-none');

                    if (data.tourId) {
                        window.App.preselectedTourId = String(data.tourId);
                        window.App.preselectedTierId = data.tierId ? String(data.tierId) : null;
                        if (tourSel) {
                            tourSel.value = String(data.tourId);
                            window.App.loadTiers?.(String(data.tourId));
                            if (titleEl && tourSel.selectedIndex >= 0 && tourSel.options[tourSel.selectedIndex]) {
                                titleEl.textContent = tourSel.options[tourSel.selectedIndex].text;
                            }
                        }
                        if (wrapper) wrapper.classList.add('hidden', 'd-none');
                    } else {
                        window.App.preselectedTourId = null;
                        window.App.preselectedTierId = null;
                        if (titleEl) titleEl.textContent = 'Book Your Adventure';
                        if (wrapper) wrapper.classList.remove('hidden', 'd-none');
                    }
                }

                if (data.adults) {
                    const adultsInput = document.getElementById('bookingAdults');
                    if (adultsInput) adultsInput.value = data.adults;
                }
                window.App.syncTourGuestRules?.(data.tourId || (tourSel ? tourSel.value : null));
                if (data.children !== undefined) {
                    const childrenInput = document.getElementById('bookingChildren');
                    if (childrenInput) childrenInput.value = data.children;
                }
                if (data.infants !== undefined) {
                    const infantsInput = document.getElementById('bookingInfants');
                    if (infantsInput) infantsInput.value = data.infants;
                }
                window.App.initDateCards?.();
                if (data.date) {
                    const dateInput = document.getElementById('bookingDate');
                    if (dateInput) {
                        dateInput.value = data.date;
                        dateInput.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                }

                if (data.promo || data.coupon) {
                    const promoCode = String(data.promo || data.coupon).trim().toUpperCase();
                    window.pendingPromoCode = promoCode;
                    const promoInput = document.getElementById('bookingPromoInput');
                    const promoCodeEl = document.getElementById('bookingPromoCode');
                    if (promoInput) promoInput.value = promoCode;
                    if (promoCodeEl) promoCodeEl.value = promoCode;
                    setTimeout(() => {
                        if (typeof window.validateCurrentPromo === 'function') {
                            window.validateCurrentPromo();
                        }
                    }, 350);
                }

                window.App.updateStep?.();
            }

            if (id === 'whatsapp' && window.App) {
                if (data && (data.tourName || data.href)) {
                    const tourNameInp = document.getElementById('waTourName');
                    const pageUrlInp = document.getElementById('waPageUrl');
                    const msgTextInp = document.getElementById('waMessageText');
                    const tourDisplay = document.getElementById('waTourNameDisplay');
                    if (tourNameInp && data.tourName) tourNameInp.value = data.tourName;
                    if (tourDisplay && data.tourName) tourDisplay.textContent = data.tourName;
                    if (pageUrlInp && !pageUrlInp.value) pageUrlInp.value = window.location.href;
                    if (msgTextInp && !msgTextInp.value) {
                        msgTextInp.value = data.tourName
                            ? `Hello, I would like to inquire about ${data.tourName}.`
                            : (window.WHATSAPP_PREFILL_MESSAGE || 'Hello, I would like to inquire about Dubai desert safaris.');
                    }
                }
                window.App.initForms?.();
                window.App.initPhoneInputs?.();
                window.App.initWhatsAppFormFields?.();
                setTimeout(() => {
                    window.App?.initPhoneInputs?.();
                }, 40);
            }

            if (id === 'welcome-offer' && window.App) {
                setTimeout(() => {
                    window.App?.initPhoneInputs?.();
                }, 60);
            }

            if (id === 'search') {
                setTimeout(() => {
                    document.getElementById('globalSearchModalInput')?.focus();
                }, 80);
            }
        }

        // Activate WCAG 2.2 AA dialog focus trap
        this._releaseTrap?.();
        this._releaseTrap = attachDialogFocusTrap(el, () => this.close());

        // Trigger backward-compatible event triggers
        el.dispatchEvent(new CustomEvent(isOffcanvas ? 'shown.bs.offcanvas' : 'shown.bs.modal', { bubbles: true }));
        window.dispatchEvent(new CustomEvent('modal-opened', { detail: { id, data } }));
    },

    close(resetActive = true) {
        if (!this.active) return;
        const closingId = this.active;
        const el = this.getModalElement(closingId);

        this._releaseTrap?.();
        this._releaseTrap = null;

        if (el) {
            const isOffcanvas = el.classList.contains('offcanvas');
            el.classList.remove('show', 'active');
            if (isOffcanvas) {
                el.style.visibility = '';
                el.setAttribute('aria-hidden', 'true');
                el.removeAttribute('aria-modal');
                el.dispatchEvent(new CustomEvent('hidden.bs.offcanvas', { bubbles: true }));
            } else {
                el.style.display = 'none';
                el.setAttribute('aria-hidden', 'true');
                el.removeAttribute('aria-modal');
                el.dispatchEvent(new CustomEvent('hidden.bs.modal', { bubbles: true }));
            }

            if (closingId === 'booking' && window.App) {
                window.App.resetForm?.();
                window.App.preselectedTierId = null;
                window.App.preselectedTourId = null;
            }
        }

        this.removeBackdrops();

        if (resetActive) {
            this.active = null;
            this.data = {};
            unlockBodyScroll();
            if (this._lastFocused && typeof this._lastFocused.focus === 'function') {
                const restoreTarget = this._lastFocused;
                this._lastFocused = null;
                setTimeout(() => restoreTarget.focus(), 20);
            }
        }
        window.dispatchEvent(new CustomEvent('modal-closed', { detail: { id: closingId } }));
    },

    ensureBackdrop(isOffcanvas = false) {
        this.removeBackdrops();
        const backdrop = document.createElement('div');
        backdrop.className = isOffcanvas ? 'offcanvas-backdrop fade' : 'modal-backdrop fade';
        document.body.appendChild(backdrop);
        void backdrop.offsetWidth;
        backdrop.classList.add('show');
        this.backdropEl = backdrop;

        backdrop.addEventListener('click', () => {
            const currentEl = this.getModalElement(this.active);
            if (currentEl && currentEl.dataset.bsBackdrop === 'static') {
                currentEl.classList.add('modal-static');
                setTimeout(() => currentEl.classList.remove('modal-static'), 300);
                return;
            }
            this.close();
        });
    },

    removeBackdrops() {
        document.querySelectorAll('.modal-backdrop, .offcanvas-backdrop').forEach(b => b.remove());
        this.backdropEl = null;
    }
});
}
