export function readLocalStorage(key) {
    try {
        return localStorage.getItem(key);
    } catch {
        return null;
    }
}

export function readStoredArray(key) {
    try {
        const items = JSON.parse(readLocalStorage(key));
        return Array.isArray(items) ? items : [];
    } catch {
        return [];
    }
}

export function escapeHtml(val) {
    return String(val ?? '').replace(/[&<>"']/g, (ch) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
    }[ch]));
}
window.escapeHtml = escapeHtml;

let _bodyScrollLocked = 0;
export function lockBodyScroll() {
    _bodyScrollLocked++;
    if (_bodyScrollLocked > 1) return;
    document.documentElement.classList.add('overflow-hidden');
    document.body.classList.add('overflow-hidden', 'modal-open');
}

export function unlockBodyScroll() {
    _bodyScrollLocked = Math.max(0, _bodyScrollLocked - 1);
    if (_bodyScrollLocked > 0) return;
    document.documentElement.classList.remove('overflow-hidden');
    document.body.classList.remove('overflow-hidden', 'modal-open');
}
window.lockBodyScroll = lockBodyScroll;
window.unlockBodyScroll = unlockBodyScroll;

export const FOCUSABLE_SELECTOR = 'a[href], area[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"]), [role="button"]:not([aria-disabled="true"])';

export const prefersReducedMotion = () =>
    typeof window !== 'undefined' && window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

export const trackAnalyticsEvent = (eventName, params = {}, options = {}) => {
    try {
        if (window.DunesTracker && typeof window.DunesTracker.track === 'function') {
            return window.DunesTracker.track(eventName, params, options);
        }
        if (window.DunesConsent && typeof window.DunesConsent.has === 'function' && !window.DunesConsent.has('analytics')) {
            return null;
        }
        if (typeof window.gtag === 'function') {
            window.gtag('event', eventName, params);
        } else if (Array.isArray(window.dataLayer)) {
            window.dataLayer.push(Object.assign({ event: eventName }, params));
        }
    } catch {}
    return null;
};

export function attachDialogFocusTrap(container, onEscape) {
    if (!container) return () => {};
    const handleKeydown = (e) => {
        if (e.key === 'Escape') {
            if (e.defaultPrevented) {
                return;
            }
            if (e.target && e.target.id === 'globalSearchModalInput' && e.target.value && e.target.value.trim().length > 0) {
                return;
            }
            e.preventDefault();
            onEscape();
            return;
        }
        if (e.key !== 'Tab') return;
        const focusables = Array.from(container.querySelectorAll(FOCUSABLE_SELECTOR)).filter(el => {
            const style = window.getComputedStyle(el);
            return style.display !== 'none' && style.visibility !== 'hidden' && el.offsetParent !== null;
        });
        if (!focusables.length) return;
        const first = focusables[0];
        const last = focusables[focusables.length - 1];
        if (e.shiftKey && (document.activeElement === first || !container.contains(document.activeElement))) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault();
            first.focus();
        }
    };
    document.addEventListener('keydown', handleKeydown);
    setTimeout(() => {
        if (!container.contains(document.activeElement)) {
            const first = Array.from(container.querySelectorAll(FOCUSABLE_SELECTOR)).find(el => el.offsetParent !== null);
            if (first) first.focus();
        }
    }, 60);
    return () => document.removeEventListener('keydown', handleKeydown);
}
