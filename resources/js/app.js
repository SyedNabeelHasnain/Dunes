/**
 * Dunes Discovery Tourism - Modular ES Reactive State & Business Engine
 * Registers all Alpine stores, Alpine components, and window globals strictly before Alpine.start().
 */

import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';

import './modules/utils/dom.js';
import { initProspectAndJourneyTelemetry } from './modules/telemetry/prospect-and-journey.js';
import { registerCurrencyStore } from './modules/stores/currency-store.js';
import { registerModalAndNavStores } from './modules/stores/modal-and-nav-stores.js';
import { registerCompareStoreAndDelegation } from './modules/stores/compare-store.js';
import { createAndRegisterAppEngine } from './modules/booking/app-engine.js';
import { initReviewPopoverAndBootstrapShim } from './modules/widgets/review-popover-and-shim.js';
import { initBookingPromoCodeModule } from './modules/widgets/promo-coupon.js';
import { initWelcomeOfferModule } from './modules/widgets/welcome-offer.js';
import { initSocialProofModule } from './modules/widgets/social-proof.js';
import { registerSafariMatcherComponents } from './modules/components/safari-matcher.js';
import { registerCustomSafariModal } from './modules/components/custom-safari-modal.js';
import { registerGlobalSearchModal } from './modules/components/global-search-modal.js';

Alpine.plugin(collapse);
window.Alpine = Alpine;

// 1. Telemetry & Attribution Graph
initProspectAndJourneyTelemetry();

// 2. Global Alpine Stores & Event Delegation
registerCurrencyStore(Alpine);
registerModalAndNavStores(Alpine);
registerCompareStoreAndDelegation(Alpine);

// 3. Core Booking, OTP, Anti-Spam & Operator Engine
const App = createAndRegisterAppEngine(Alpine);
initReviewPopoverAndBootstrapShim(Alpine);

// 4. Alpine Data Components
registerSafariMatcherComponents(Alpine);
registerCustomSafariModal(Alpine);
registerGlobalSearchModal(Alpine);

// 5. Boot Alpine Reactivity
Alpine.start();

// 6. Boot App Engine & Extracted Modal/Toast Widgets
const bootAll = () => {
    App.init();
    initBookingPromoCodeModule();
    initWelcomeOfferModule();
    initSocialProofModule();
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootAll);
} else {
    bootAll();
}

// Global spinner animation keyframe injection
const spinStyle = document.createElement('style');
spinStyle.textContent = '@keyframes spin{to{transform:rotate(360deg)}}.spin{animation:spin 1s linear infinite}';
document.head.appendChild(spinStyle);
