export function initWelcomeOfferModule() {
    function setup() {
        const modalEl = document.getElementById('welcomeOfferModal');
        const floatingPill = document.getElementById('welcomeFloatingPill');
        const floatingCode = document.getElementById('floatingPillCode');
        const floatingTimer = document.getElementById('floatingPillTimer');

        const popupActive = modalEl ? modalEl.dataset.popupActive === '1' : false;
        const popupDelaySec = modalEl ? (parseInt(modalEl.dataset.delaySec || '15', 10) || 15) : 15;
        const popupTimerMins = modalEl ? (parseInt(modalEl.dataset.timerMins || '15', 10) || 15) : 15;
        const enableScroll = modalEl ? modalEl.dataset.enableScroll === '1' : false;
        const enableExit = modalEl ? modalEl.dataset.enableExit === '1' : false;

        function showOfferModal() {
            if (window.Alpine && window.Alpine.store('modal')) {
                window.Alpine.store('modal').open('welcome-offer');
                setTimeout(() => {
                    if (window.App && typeof window.App.initPhoneInputs === 'function') {
                        window.App.initPhoneInputs();
                    }
                }, 120);
            }
        }

        function hideOfferModal() {
            if (window.Alpine && window.Alpine.store('modal')) {
                window.Alpine.store('modal').close();
            }
        }

        const durationSeconds = popupTimerMins * 60;
        let timerInterval = null;
        let endTime = 0;
        let claimedCode = null;
        let dismissedUntil = 0;
        let shownInSession = false;

        try {
            claimedCode = localStorage.getItem('dunes_welcome_claimed');
            dismissedUntil = parseInt(localStorage.getItem('dunes_welcome_dismissed_until') || '0', 10) || 0;
        } catch {}
        try {
            endTime = parseInt(sessionStorage.getItem('dunes_welcome_offer_end') || '0', 10) || 0;
            shownInSession = Boolean(sessionStorage.getItem('dunes_welcome_shown_session'));
        } catch {}

        function startTimer() {
            endTime ||= Date.now() + durationSeconds * 1000;
            try { sessionStorage.setItem('dunes_welcome_offer_end', String(endTime)); } catch {}

            if (timerInterval) clearInterval(timerInterval);

            timerInterval = setInterval(() => {
                const now = Date.now();
                const diff = Math.max(0, Math.floor((endTime - now) / 1000));
                const mins = String(Math.floor(diff / 60)).padStart(2, '0');
                const secs = String(diff % 60).padStart(2, '0');
                const timeStr = `${mins}:${secs}`;

                const countdownEl = document.getElementById('welcomeOfferCountdown');
                if (countdownEl) countdownEl.innerText = timeStr;
                if (floatingTimer) floatingTimer.innerText = timeStr;

                if (diff <= 0) {
                    clearInterval(timerInterval);
                    if (countdownEl) countdownEl.innerText = '00:00';
                }
            }, 1000);
        }

        function openBookingWithCode(code) {
            if (!window.Alpine || !window.Alpine.store('modal')) return;
            window.Alpine.store('modal').open('booking', { promo: code });
            window.pendingPromoCode = code;
            setTimeout(() => {
                const promoInput = document.getElementById('bookingPromoInput');
                const promoCodeEl = document.getElementById('bookingPromoCode');
                if (promoInput) promoInput.value = code;
                if (promoCodeEl) promoCodeEl.value = code;
                window.pendingPromoCode = code;
            }, 50);
            if (typeof window.validateCurrentPromo === 'function') {
                setTimeout(() => window.validateCurrentPromo(), 400);
            }
        }

        function showFloatingPill(code) {
            if (!floatingPill) return;
            if (floatingCode) floatingCode.innerText = code;
            floatingPill.classList.remove('hidden');
            floatingPill.classList.add('flex');
            startTimer();
            floatingPill.onclick = function () {
                openBookingWithCode(code);
            };
        }

        function shouldShowWelcomePopup() {
            if (claimedCode) {
                showFloatingPill(claimedCode);
                return false;
            }
            return Date.now() >= dismissedUntil;
        }

        function triggerModal() {
            if (!modalEl || !popupActive || !shouldShowWelcomePopup() || shownInSession) return;
            shownInSession = true;
            try { sessionStorage.setItem('dunes_welcome_shown_session', 'true'); } catch {}
            startTimer();
            showOfferModal();
        }

        if (modalEl && popupActive) {
            setTimeout(triggerModal, popupDelaySec * 1000);

            if (enableScroll) {
                let scrollTriggered = false;
                window.addEventListener('scroll', () => {
                    if (scrollTriggered) return;
                    const maxScroll = document.documentElement.scrollHeight - window.innerHeight;
                    const scrollPercent = maxScroll > 0 ? (window.scrollY / maxScroll) * 100 : 0;
                    if (scrollPercent >= 35) {
                        scrollTriggered = true;
                        triggerModal();
                    }
                }, { passive: true });
            }

            if (enableExit) {
                let exitTriggered = false;
                document.addEventListener('mouseleave', (e) => {
                    if (exitTriggered || e.clientY > 20) return;
                    exitTriggered = true;
                    triggerModal();
                });
            }

            if (claimedCode) {
                showFloatingPill(claimedCode);
            }
        }

        // Top Banner Copy & Book Button
        document.querySelectorAll('.top-banner-copy-btn').forEach(btn => {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                const code = this.dataset.code || 'FIRST25';
                if (window.DunesTracker && typeof window.DunesTracker.track === 'function') {
                    window.DunesTracker.track('select_promotion', {
                        promotion_id: code,
                        promotion_name: 'Top Promo Banner',
                        creative_name: code
                    });
                }
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(code).then(() => {
                        const orig = btn.innerHTML;
                        btn.innerHTML = '<span class="text-emerald-400 font-bold">COPIED!</span> <i class="bi bi-check-lg text-emerald-400" aria-hidden="true"></i>';
                        setTimeout(() => { btn.innerHTML = orig; }, 2000);
                        openBookingWithCode(code);
                    }).catch(() => showOfferModal());
                } else {
                    openBookingWithCode(code);
                }
            });
        });

        // Delegated listeners for lazy-mounted <template x-if="$store.modal.active === 'welcome-offer'"> children
        document.addEventListener('click', (e) => {
            const copyBtn = e.target.closest('#copyVoucherBtn');
            if (copyBtn) {
                const codeDisplay = document.getElementById('generatedVoucherCode');
                const code = codeDisplay ? codeDisplay.innerText.trim() : '';
                if (code && navigator.clipboard) {
                    navigator.clipboard.writeText(code).then(() => {
                        copyBtn.innerHTML = '<i class="bi bi-check-lg text-emerald-500 me-1" aria-hidden="true"></i> Copied!';
                        setTimeout(() => {
                            copyBtn.innerHTML = '<i class="bi bi-clipboard me-1" aria-hidden="true"></i> Copy Code';
                        }, 2000);
                    });
                }
                return;
            }

            const applyBookBtn = e.target.closest('#applyVoucherAndBookBtn');
            if (applyBookBtn) {
                const codeDisplay = document.getElementById('generatedVoucherCode');
                const code = codeDisplay ? codeDisplay.innerText.trim() : '';
                if (code && navigator.clipboard) {
                    navigator.clipboard.writeText(code).catch(() => {});
                }
                hideOfferModal();
                if (code) {
                    setTimeout(() => openBookingWithCode(code), 300);
                }
            }
        });

        document.addEventListener('submit', (e) => {
            const form = e.target;
            if (!form || form.id !== 'welcomeOfferForm') return;
            e.preventDefault();

            const errorBox = document.getElementById('welcomeOfferError');
            const submitBtn = document.getElementById('claimOfferSubmitBtn');
            const formState = document.getElementById('welcomeOfferFormState');
            const successState = document.getElementById('welcomeOfferSuccessState');
            const codeDisplay = document.getElementById('generatedVoucherCode');

            const name = document.getElementById('welcomeName')?.value.trim();
            const email = document.getElementById('welcomeEmail')?.value.trim();
            const phoneInput = document.getElementById('welcomePhone');
            const phone = (window.App && typeof window.App.getFormattedPhone === 'function')
                ? window.App.getFormattedPhone(phoneInput)
                : ((phoneInput && phoneInput._iti && typeof phoneInput._iti.getNumber === 'function' && phoneInput._iti.getNumber())
                    ? phoneInput._iti.getNumber()
                    : phoneInput?.value.trim());

            const phoneValid = (window.App && typeof window.App.isValidPhone === 'function')
                ? window.App.isValidPhone(phoneInput)
                : (phone && phone.replace(/\D/g, '').length >= 7);

            if (!name || !email || !phone || !phoneValid) {
                if (errorBox) {
                    errorBox.innerText = !phoneValid && phone
                        ? 'Please enter a valid phone or WhatsApp number.'
                        : 'Please provide your full name, email, and phone/WhatsApp number.';
                    errorBox.classList.remove('hidden');
                }
                return;
            }

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="inline-block w-4 h-4 border-2 border-white border-t-transparent rounded-full animate-spin me-2"></span> Generating Voucher...';
            }
            if (errorBox) errorBox.classList.add('hidden');

            fetch('/api/v1/welcome-offer/claim', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                },
                body: JSON.stringify({
                    name: name,
                    email: email,
                    phone: phone,
                    website_url: document.getElementById('welcomeWebsiteUrl')?.value || '',
                    company_fax: document.getElementById('welcomeCompanyFax')?.value || ''
                })
            })
                .then(res => res.json().then(data => ({ status: res.status, body: data })))
                .then(({ status, body }) => {
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = '<span>Claim My Discount</span> <i class="bi bi-arrow-right rtl:rotate-180" aria-hidden="true"></i>';
                    }

                    if (status === 200 && body.success && body.coupon) {
                        const code = body.coupon.code;
                        claimedCode = code;
                        try {
                            localStorage.setItem('dunes_welcome_claimed', code);
                            localStorage.removeItem('dunes_welcome_dismissed_until');
                        } catch {}

                        if (window.DunesTracker && typeof window.DunesTracker.track === 'function') {
                            window.DunesTracker.setUserData({ name: name, email: email, phone: phone, city: 'Dubai', country: 'AE' });
                            window.DunesTracker.track('welcome_voucher_claim', {
                                form_name: 'welcome_offer',
                                event_category: 'Welcome Offer',
                                event_label: code,
                                coupon: code,
                                content_name: 'Welcome Offer Voucher',
                                value: 0,
                                currency: 'AED'
                            }, {
                                eventId: body.event_id || undefined,
                                metaEvent: 'Lead'
                            });
                        } else if (typeof window.gtag === 'function') {
                            window.gtag('event', 'welcome_voucher_claim', {
                                event_category: 'Welcome Offer',
                                event_label: code
                            });
                        }

                        if (codeDisplay) codeDisplay.innerText = code;
                        if (formState) formState.classList.add('hidden');
                        if (successState) successState.classList.remove('hidden');

                        showFloatingPill(code);
                    } else if (errorBox) {
                        errorBox.innerText = body.message || 'Unable to generate voucher. Please check your details and try again.';
                        errorBox.classList.remove('hidden');
                    }
                })
                .catch(() => {
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = '<span>Claim My Discount</span> <i class="bi bi-arrow-right rtl:rotate-180" aria-hidden="true"></i>';
                    }
                    if (errorBox) {
                        errorBox.innerText = 'Network error. Please try again.';
                        errorBox.classList.remove('hidden');
                    }
                });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', setup);
    } else {
        setup();
    }
}
