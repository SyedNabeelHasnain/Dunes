export function initBookingPromoCodeModule() {
    window.appliedPromoCoupon = window.appliedPromoCoupon || null;
    try {
        const urlParams = new URLSearchParams(window.location.search);
        const urlPromo = urlParams.get('promo') || urlParams.get('coupon');
        if (urlPromo) {
            window.pendingPromoCode = urlPromo.toUpperCase().trim();
        }
    } catch {}

    window.__initBookingPromoCode = function () {
        if (window.__bookingPromoBound) return;
        const promoInput = document.getElementById('bookingPromoCode');
        if (!promoInput) return;
        window.__bookingPromoBound = true;

        const hiddenPromoInput = document.getElementById('bookingPromoInput');
        const applyBtn = document.getElementById('applyPromoBtn');
        const removeBtn = document.getElementById('removePromoBtn');
        const successBox = document.getElementById('promoSuccessBox');
        const inputGroup = document.getElementById('promoInputGroup');
        const errorBox = document.getElementById('promoErrorBox');
        const errorMsg = document.getElementById('promoErrorMessage');
        const codeLabel = document.getElementById('promoCodeLabel');
        const discountBadge = document.getElementById('promoDiscountBadge');
        const savingsLabel = document.getElementById('promoSavingsText');
        const appliedBadge = document.getElementById('promoAppliedBadge');

        if (window.pendingPromoCode && promoInput) {
            promoInput.value = window.pendingPromoCode;
            if (hiddenPromoInput) hiddenPromoInput.value = window.pendingPromoCode;
        }

        window.validateCurrentPromo = function (isSilent = false) {
            if (!promoInput) return;
            const code = (promoInput.value || hiddenPromoInput?.value || window.pendingPromoCode || '').trim().toUpperCase();
            if (code) {
                promoInput.value = code;
                if (hiddenPromoInput) hiddenPromoInput.value = code;
            }
            if (!code) {
                if (!isSilent && errorBox) {
                    if (errorMsg) errorMsg.innerText = 'Please enter a promo or voucher code.';
                    errorBox.classList.remove('hidden');
                    errorBox.classList.add('flex');
                    if (inputGroup) {
                        inputGroup.classList.add('border-red-400', 'shake-field');
                        setTimeout(() => inputGroup.classList.remove('shake-field'), 500);
                    }
                }
                return;
            }

            let subtotal = 0;
            if (window.App && typeof window.App.calculateBaseTotal === 'function') {
                subtotal = window.App.calculateBaseTotal();
            } else if (window.DunesApp && typeof window.DunesApp.calculateBaseTotal === 'function') {
                subtotal = window.DunesApp.calculateBaseTotal();
            }

            const adults = parseInt(document.getElementById('bookingAdults')?.value || '1', 10);
            const children = parseInt(document.getElementById('bookingChildren')?.value || '0', 10);
            const totalGuests = Math.max(1, adults + children);

            if (subtotal <= 0) {
                const selectedTierCard = document.querySelector('.tier-card.selected');
                if (selectedTierCard && selectedTierCard.dataset.price) {
                    const p = parseFloat(selectedTierCard.dataset.price) || 0;
                    const pType = (selectedTierCard.dataset.priceType || 'per person').toLowerCase();
                    const rawChildPrice = parseFloat(selectedTierCard.dataset.childPrice || 0);
                    const childPrice = rawChildPrice > 0 ? rawChildPrice : (p * 0.70);
                    if (['per buggy', 'per vehicle', 'per group', 'private'].includes(pType)) {
                        const capacity = parseInt(selectedTierCard.dataset.capacity || '2', 10) || 2;
                        const vehicles = Math.ceil(Math.max(1, adults + children) / capacity);
                        subtotal = p * vehicles;
                    } else {
                        subtotal = (p * adults) + (childPrice * children);
                    }
                }
            }

            if (subtotal <= 0) {
                const rawTxt = document.getElementById('bookingTotal')?.innerText?.replace(/[^0-9.]/g, '') || document.getElementById('summaryTotal')?.innerText?.replace(/[^0-9.]/g, '') || '0';
                subtotal = parseFloat(rawTxt) || 0;
            }

            if (subtotal <= 0) {
                window.pendingPromoCode = code;
                return;
            }

            const emailVal = document.getElementById('bookingEmail')?.value?.trim();
            const email = (emailVal && emailVal.includes('@')) ? emailVal : null;
            const dateVal = document.getElementById('bookingDate')?.value?.trim();
            const tourDate = dateVal || null;
            const tourVal = document.getElementById('bookingTour')?.value;
            const tourId = tourVal ? parseInt(tourVal, 10) : null;
            const tierVal = document.getElementById('selectedTier')?.value || (window.App ? window.App.selectedTier : null);
            const tierId = tierVal ? parseInt(tierVal, 10) : null;

            if (!isSilent) {
                if (applyBtn) {
                    applyBtn.disabled = true;
                    applyBtn.innerHTML = '<span class="inline-block w-3 h-3 border-2 border-white border-t-transparent rounded-full animate-spin me-1"></span> Checking...';
                }
                if (promoInput) promoInput.disabled = true;
                if (errorBox) {
                    errorBox.classList.add('hidden');
                    errorBox.classList.remove('flex');
                }
                if (inputGroup) inputGroup.classList.remove('border-red-400', 'shake-field');
            }

            fetch('/api/v1/coupon/validate', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || window.CSRF_TOKEN || ''
                },
                body: JSON.stringify({
                    code: code,
                    subtotal: subtotal,
                    tour_id: tourId,
                    tier_id: tierId,
                    email: email,
                    adults: adults,
                    children: children,
                    guests: totalGuests,
                    date: tourDate
                })
            })
                .then(res => res.json().then(data => ({ status: res.status, body: data })))
                .then(({ status, body }) => {
                    if (!isSilent) {
                        if (applyBtn) {
                            applyBtn.disabled = false;
                            applyBtn.innerHTML = '<span>Apply</span> <i class="bi bi-arrow-right-short rtl:rotate-180 text-base" aria-hidden="true"></i>';
                        }
                        if (promoInput) promoInput.disabled = false;
                    }

                    if (status === 200 && body.success && body.coupon) {
                        window.appliedPromoCoupon = body.coupon;
                        window.pendingPromoCode = null;
                        if (codeLabel) codeLabel.innerText = body.coupon.code;
                        if (discountBadge) {
                            if (body.coupon.discount_type === 'percentage') {
                                discountBadge.innerText = `${Math.round(body.coupon.discount_value)}% OFF`;
                            } else if (body.coupon.discount_type === 'per_person') {
                                discountBadge.innerText = `AED ${body.coupon.discount_value}/guest`;
                            } else {
                                discountBadge.innerText = 'Flat Discount';
                            }
                        }
                        if (savingsLabel) {
                            savingsLabel.innerText = body.coupon.savings_text || `AED ${body.coupon.discount_amount} saved`;
                        }

                        if (inputGroup) {
                            inputGroup.classList.add('hidden');
                            inputGroup.classList.remove('border-red-400', 'shake-field');
                        }
                        if (successBox) {
                            successBox.classList.remove('hidden');
                            successBox.classList.add('flex');
                        }
                        if (appliedBadge) appliedBadge.classList.remove('hidden');
                        if (errorBox) {
                            errorBox.classList.add('hidden');
                            errorBox.classList.remove('flex');
                        }

                        if (window.App && typeof window.App.updateTotal === 'function') {
                            window.App.updateTotal();
                        } else if (window.DunesApp && typeof window.DunesApp.updateTotal === 'function') {
                            window.DunesApp.updateTotal();
                        }

                        if (!isSilent && window.DunesTracker && typeof window.DunesTracker.track === 'function') {
                            window.DunesTracker.track('apply_coupon', {
                                coupon: body.coupon.code,
                                value: parseFloat(body.coupon.discount_amount) || 0,
                                currency: 'AED',
                                content_name: 'Promo Code ' + body.coupon.code
                            });
                        }
                    } else if (isSilent) {
                        const oldCode = window.appliedPromoCoupon ? window.appliedPromoCoupon.code : code;
                        window.removeCurrentPromo(true);
                        if (window.App && typeof window.App.toast === 'function') {
                            window.App.toast(`Promo code ${oldCode} was removed: ${body.message || 'Not eligible for selected tour/package'}`, 'warning');
                        }
                    } else {
                        window.appliedPromoCoupon = null;
                        if (errorBox) {
                            if (errorMsg) errorMsg.innerText = body.message || 'Invalid promo code. Please check for typos and try again.';
                            errorBox.classList.remove('hidden');
                            errorBox.classList.add('flex');
                        }
                        if (inputGroup) {
                            inputGroup.classList.add('border-red-400', 'shake-field');
                            setTimeout(() => inputGroup.classList.remove('shake-field'), 500);
                        }
                    }
                })
                .catch(() => {
                    if (!isSilent) {
                        if (applyBtn) {
                            applyBtn.disabled = false;
                            applyBtn.innerHTML = '<span>Apply</span> <i class="bi bi-arrow-right-short rtl:rotate-180 text-base" aria-hidden="true"></i>';
                        }
                        if (promoInput) promoInput.disabled = false;
                        if (errorBox) {
                            if (errorMsg) errorMsg.innerText = 'Unable to validate promo code. Please check connection and try again.';
                            errorBox.classList.remove('hidden');
                            errorBox.classList.add('flex');
                        }
                    }
                });
        };

        window.removeCurrentPromo = function (isSilent = false) {
            window.appliedPromoCoupon = null;
            window.pendingPromoCode = null;
            if (promoInput) promoInput.value = '';
            if (hiddenPromoInput) hiddenPromoInput.value = '';
            if (inputGroup) {
                inputGroup.classList.remove('hidden', 'border-red-400', 'shake-field');
            }
            if (successBox) {
                successBox.classList.add('hidden');
                successBox.classList.remove('flex');
            }
            if (appliedBadge) appliedBadge.classList.add('hidden');
            if (errorBox) {
                errorBox.classList.add('hidden');
                errorBox.classList.remove('flex');
            }

            if (window.App && typeof window.App.updateTotal === 'function') {
                window.App.updateTotal();
            } else if (window.DunesApp && typeof window.DunesApp.updateTotal === 'function') {
                window.DunesApp.updateTotal();
            }

            if (!isSilent && window.App && typeof window.App.toast === 'function') {
                window.App.toast('Promo code removed', 'success');
            }
        };

        window.revalidateAppliedPromo = function () {
            if (window.appliedPromoCoupon && promoInput && promoInput.value.trim()) {
                window.validateCurrentPromo(true);
            }
        };

        if (applyBtn) applyBtn.addEventListener('click', () => window.validateCurrentPromo(false));
        if (removeBtn) removeBtn.addEventListener('click', () => window.removeCurrentPromo(false));
        promoInput.addEventListener('input', function () {
            if (errorBox) {
                errorBox.classList.add('hidden');
                errorBox.classList.remove('flex');
            }
            if (inputGroup) inputGroup.classList.remove('border-red-400', 'shake-field');
        });
        promoInput.addEventListener('keypress', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                window.validateCurrentPromo(false);
            }
        });

        ['bookingTour', 'selectedTier', 'bookingDate', 'bookingAdults', 'bookingChildren'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.addEventListener('change', window.revalidateAppliedPromo);
        });
        const emailInput = document.getElementById('bookingEmail');
        if (emailInput) {
            emailInput.addEventListener('change', window.revalidateAppliedPromo);
            emailInput.addEventListener('blur', window.revalidateAppliedPromo);
        }

        document.querySelectorAll('#bookingModal [data-action="plus"], #bookingModal [data-action="minus"]').forEach(btn => {
            btn.addEventListener('click', () => {
                setTimeout(window.revalidateAppliedPromo, 100);
            });
        });
    };

    const tryBind = () => {
        if (document.getElementById('bookingPromoCode')) {
            window.__initBookingPromoCode();
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', tryBind);
    } else {
        tryBind();
    }
}
