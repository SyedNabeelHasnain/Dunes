import { escapeHtml } from '../utils/dom.js';

export function initReviewPopoverAndBootstrapShim(Alpine) {
// =============================================================================
// 4. GLOBAL REVIEW POPOVER ENGINE (taCircle & googleCircle)
// =============================================================================

const reviewData = {
    'taCircle': {
        title: 'TripAdvisor',
        logo: '/images/tripadvisor-color-logo.svg',
        url: 'https://www.tripadvisor.com/Attraction_Review-g295424-d29026644-Reviews-Dunes_Discovery-Dubai_Emirate_of_Dubai.html',
        btnText: 'Read Reviews'
    },
    'googleCircle': {
        title: 'Google Reviews',
        logo: '/images/google-logo.png',
        url: 'https://www.google.com/maps/search/?api=1&query=Google&query_place_id=ChIJbWsIEIVEdEER4uHEhb2dbcQ',
        btnText: 'See Reviews'
    },
    'desktopTaBadge': {
        title: 'TripAdvisor',
        logo: '/images/tripadvisor-color-logo.svg',
        url: 'https://www.tripadvisor.com/Attraction_Review-g295424-d29026644-Reviews-Dunes_Discovery-Dubai_Emirate_of_Dubai.html',
        btnText: 'Read Reviews'
    },
    'desktopGoogleBadge': {
        title: 'Google Reviews',
        logo: '/images/google-logo.png',
        url: 'https://www.google.com/maps/search/?api=1&query=Google&query_place_id=ChIJbWsIEIVEdEER4uHEhb2dbcQ',
        btnText: 'See Reviews'
    },
    'taCircleDrawer': {
        title: 'TripAdvisor',
        logo: '/images/tripadvisor-color-logo.svg',
        url: 'https://www.tripadvisor.com/Attraction_Review-g295424-d29026644-Reviews-Dunes_Discovery-Dubai_Emirate_of_Dubai.html',
        btnText: 'Read Reviews'
    },
    'googleCircleDrawer': {
        title: 'Google Reviews',
        logo: '/images/google-logo.png',
        url: 'https://www.google.com/maps/search/?api=1&query=Google&query_place_id=ChIJbWsIEIVEdEER4uHEhb2dbcQ',
        btnText: 'See Reviews'
    }
};

function toggleReviewPopover(element, event) {
    if (!element) return;
    try {
        if (event) {
            event.stopPropagation();
            event.preventDefault();
        }

        const existing = document.querySelector('.global-popover-overlay');
        const currentTriggerId = existing ? existing.dataset.triggerId : null;

        if (existing) existing.remove();
        document.querySelectorAll('.nav-review-circle').forEach(el => el.classList.remove('active'));

        const elemId = element.id || '';
        if (currentTriggerId && currentTriggerId === elemId) return;

        const data = reviewData[elemId] || (elemId.toLowerCase().includes('google') ? reviewData['googleCircle'] : reviewData['taCircle']);
        if (!data) return;

        const popover = document.createElement('div');
        popover.className = 'global-popover-overlay';
        popover.dataset.triggerId = elemId;

        popover.innerHTML = `
            <div class="review-popover-header">
                <img src="${data.logo}" alt="${data.title}" width="110" height="28" decoding="async" class="review-popover-logo">
            </div>
            <a href="${escapeHtml(element.href || data.url)}" target="_blank" rel="noopener noreferrer" class="review-popover-btn">
                ${data.btnText} <i class="bi bi-arrow-right"></i>
            </a>
        `;

        popover.style.position = 'fixed';
        popover.style.zIndex = '2147483647';
        popover.style.display = 'block';
        popover.style.visibility = 'visible';
        popover.style.opacity = '1';
        popover.style.backgroundColor = 'white';
        popover.style.transform = 'none';

        const btnRect = element.getBoundingClientRect();
        const popoverWidth = 220;
        const margin = 10;

        let left = btnRect.left + (btnRect.width / 2) - (popoverWidth / 2);
        if (left < margin) left = margin;
        else if (left + popoverWidth > window.innerWidth - margin) left = window.innerWidth - margin - popoverWidth;

        const top = btnRect.bottom + 12;
        popover.style.top = `${top}px`;
        popover.style.left = `${left}px`;

        const arrowX = (btnRect.left + btnRect.width / 2) - left;
        popover.style.setProperty('--arrow-left', `${arrowX}px`);

        document.body.appendChild(popover);
        element.classList.add('active');
    } catch (e) {
        console.error('Popover Error:', e);
    }
}

window.toggleReviewPopover = toggleReviewPopover;
window.reviewData = reviewData;

document.addEventListener('click', function(e) {
    const trigger = e.target.closest('#taCircle, #googleCircle, #desktopTaBadge, #desktopGoogleBadge, #taCircleDrawer, #googleCircleDrawer, .nav-review-circle');
    if (trigger) {
        if (!trigger.hasAttribute('onclick')) {
            toggleReviewPopover(trigger, e);
        }
        return;
    }
    if (!e.target.closest('.global-popover-overlay')) {
        const existing = document.querySelector('.global-popover-overlay');
        if (existing) existing.remove();
        document.querySelectorAll('.nav-review-circle').forEach(el => el.classList.remove('active'));
    }
});


// =============================================================================
// 5. BOOTSTRAP JS REPLACEMENT COMPATIBILITY SHIM
// =============================================================================

window.bootstrap = window.bootstrap || {};

const createModalBridge = (element) => ({
    show() {
        const id = typeof element === 'string' ? element : (element?.id || '');
        const map = {
            'bookingModal': 'booking',
            'safariMatcherModal': 'safari-matcher',
            'globalSearchModal': 'search',
            'welcomeOfferModal': 'welcome-offer',
            'customSafariModal': 'custom-safari',
            'compareDrawer': 'compare',
            'whatsappModal': 'whatsapp',
            'legalModal': 'legal'
        };
        Alpine.store('modal').open(map[id] || id);
    },
    hide() {
        Alpine.store('modal').close();
    },
    toggle() {
        if (Alpine.store('modal').active) Alpine.store('modal').close();
        else this.show();
    },
    dispose() {}
});

window.bootstrap.Modal = class {
    constructor(el) { return createModalBridge(el); }
    static getInstance(el) { return createModalBridge(el); }
    static getOrCreateInstance(el) { return createModalBridge(el); }
};

window.bootstrap.Offcanvas = class {
    constructor(el) { return createModalBridge(el); }
    static getInstance(el) { return createModalBridge(el); }
    static getOrCreateInstance(el) { return createModalBridge(el); }
};

window.bootstrap.Tooltip = class {
    constructor(el) { this.el = el; }
    static getInstance() { return { dispose() {}, hide() {}, show() {}, enable() {}, disable() {} }; }
    show() {}
    hide() {}
    dispose() {}
    enable() {}
    disable() {}
    setContent() {}
};

}
