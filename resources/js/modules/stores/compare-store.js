import { readStoredArray, escapeHtml } from '../utils/dom.js';

export function registerCompareStoreAndDelegation(Alpine) {
/**
 * 1.4 Comparison Store: Side-by-side tour analysis
 */
Alpine.store('compare', {
    items: [],
    
    init() {
        const savedItems = readStoredArray('dunes_compare');
        const items = savedItems.length ? savedItems : readStoredArray('dunes_compare_ids');
        this.items = items.filter(item => this.getId(item));
        this.syncUI();
    },

    getAllTours() {
        try {
            const raw = document.getElementById('dunesCompareTourData')?.textContent;
            if (raw) return JSON.parse(raw);
        } catch(e) {}
        return [];
    },

    getTourData(tourId) {
        const tours = this.getAllTours();
        return tours.find(t => String(t.id) === String(tourId)) || null;
    },

    getId(item) {
        const id = item && typeof item === 'object' ? item.id : item;
        return typeof id === 'string' || typeof id === 'number' ? String(id) : '';
    },

    add(tour) {
        const id = this.getId(tour);
        if (!id) return;

        const exists = this.items.some(item => this.getId(item) === id);
        if (exists) return;

        if (this.items.length >= 3) {
            if (window.App && typeof window.App.toast === 'function') {
                window.App.toast('You can compare up to 3 safaris at a time. Please remove one first.', 'warning');
            }
            return;
        }

        const tourData = this.getTourData(id);
        this.items.push(tourData || { id: id });
        this.save();
        this.renderDrawer();

        const tourName = tourData ? tourData.name : 'Tour';
        if (window.App && typeof window.App.toast === 'function') {
            window.App.toast(`Added "${tourName}" to comparison`, 'success');
        }
    },

    remove(id) {
        const targetId = String(id);
        this.items = this.items.filter(item => this.getId(item) !== targetId);
        this.save();
        this.renderDrawer();
    },

    toggle(btnOrId) {
        let id;
        if (btnOrId && typeof btnOrId === 'object' && btnOrId.nodeType) {
            id = btnOrId.dataset.tourId || btnOrId.dataset.tour || '';
        } else {
            id = String(btnOrId);
        }
        if (!id) return;

        const exists = this.items.some(item => this.getId(item) === id);
        if (exists) {
            this.remove(id);
        } else {
            this.add(id);
        }
    },

    clear() {
        this.items = [];
        this.save();
        this.renderDrawer();
    },

    loadBestsellers() {
        const all = this.getAllTours();
        const bestsellers = all.filter(t => t.is_bestseller).slice(0, 3);
        if (bestsellers.length > 0) {
            this.items = bestsellers;
        } else {
            this.items = all.slice(0, 3);
        }
        this.save();
        this.renderDrawer();
    },

    save() {
        try {
            localStorage.setItem('dunes_compare', JSON.stringify(this.items));
            const ids = this.items.map(item => this.getId(item));
            localStorage.setItem('dunes_compare_ids', JSON.stringify(ids));
        } catch(e) {}
        this.syncUI();
    },

    syncUI() {
        const count = this.items.length;
        const bar = document.getElementById('compareFloatingBar');
        const countLabel = document.getElementById('compareCountLabel');
        const bubbles = document.getElementById('compareThumbBubbles');

        if (countLabel) countLabel.textContent = count;

        if (bubbles) {
            bubbles.innerHTML = '';
            this.items.forEach(item => {
                const id = this.getId(item);
                const t = this.getTourData(id);
                if (t) {
                    const img = document.createElement('img');
                    img.src = t.thumb;
                    img.alt = t.name;
                    img.className = 'rounded-circle border border-warning';
                    img.style.width = '30px';
                    img.style.height = '30px';
                    img.style.objectFit = 'cover';
                    bubbles.appendChild(img);
                }
            });
        }

        if (bar) {
            if (count > 0) {
                bar.classList.remove('hidden', 'd-none');
            } else {
                bar.classList.add('hidden');
            }
        }

        // Synchronize page buttons
        const currentIds = this.items.map(i => this.getId(i));
        document.querySelectorAll('.btn-toggle-compare').forEach(btn => {
            const tid = String(btn.dataset.tourId);
            const textSpan = btn.querySelector('.compare-btn-text');
            if (currentIds.includes(tid)) {
                btn.classList.remove('btn-outline-secondary');
                btn.classList.add('btn-warning', 'text-dark', 'fw-bold');
                if (textSpan) textSpan.textContent = 'Added';
            } else {
                btn.classList.add('btn-outline-secondary');
                btn.classList.remove('btn-warning', 'text-dark', 'fw-bold');
                if (textSpan) textSpan.textContent = 'Compare';
            }
        });
    },

    renderDrawer() {
        const emptyState = document.getElementById('compareEmptyState');
        const tableWrap = document.getElementById('compareTableWrapper');

        if (this.items.length === 0) {
            if (emptyState) emptyState.classList.remove('hidden', 'd-none');
            if (tableWrap) tableWrap.classList.add('hidden');
            return;
        }

        if (emptyState) emptyState.classList.add('hidden');
        if (tableWrap) tableWrap.classList.remove('hidden', 'd-none');

        const allTours = this.getAllTours();
        const selectedTours = this.items.map(i => allTours.find(x => String(x.id) === this.getId(i))).filter(Boolean);

        const rowHeader = document.getElementById('compareRowHeader');
        const rowPrice = document.getElementById('compareRowPrice');
        const rowDuration = document.getElementById('compareRowDuration');
        const rowVehicle = document.getElementById('compareRowVehicle');
        const rowDuneBashing = document.getElementById('compareRowDuneBashing');
        const rowDining = document.getElementById('compareRowDining');
        const rowShows = document.getElementById('compareRowShows');
        const rowInclusions = document.getElementById('compareRowInclusions');
        const rowCancellation = document.getElementById('compareRowCancellation');
        const rowAction = document.getElementById('compareRowAction');

        // Reset dynamic columns
        [rowHeader, rowPrice, rowDuration, rowVehicle, rowDuneBashing, rowDining, rowShows, rowInclusions, rowCancellation, rowAction].forEach(row => {
            if (!row) return;
            while (row.children.length > 1) {
                row.removeChild(row.lastChild);
            }
        });

        selectedTours.forEach(tour => {
            const safeTourId = parseInt(tour.id, 10) || 0;
            if (rowHeader) {
                const th = document.createElement('th');
                th.style.width = `${Math.floor(100 / (selectedTours.length + 1))}%`;
                th.style.verticalAlign = 'top';
                th.className = 'pb-3 px-2 align-top';
                th.innerHTML = `
                    <div class="relative mb-2 rounded-xl overflow-hidden" style="height: 120px;">
                        <img src="${escapeHtml(tour.thumb)}" alt="${escapeHtml(tour.name)}" width="240" height="120" loading="lazy" decoding="async" class="w-full h-full object-cover">
                        <button type="button" class="absolute top-1.5 end-1.5 w-11 h-11 rounded-full bg-slate-900/85 hover:bg-rose-600 text-white flex items-center justify-center transition-colors cursor-pointer" onclick="Alpine.store('compare').remove('${safeTourId}')" title="Remove from comparison" aria-label="Remove from comparison">
                            <i class="bi bi-x text-base"></i>
                        </button>
                    </div>
                    <h6 class="font-bold text-white text-xs sm:text-sm mb-1 line-clamp-1">${escapeHtml(tour.name)}</h6>
                    <small class="text-amber-400 text-xs"><i class="bi bi-star-fill me-1"></i>${escapeHtml(tour.rating)} (480+ Reviews)</small>
                `;
                rowHeader.appendChild(th);
            }

            if (rowPrice) {
                const tdPrice = document.createElement('td');
                tdPrice.className = 'py-3 px-2';
                tdPrice.innerHTML = `<span class="text-base font-black text-amber-400" data-aed="${escapeHtml(tour.min_price)}">AED ${Math.round(Number(tour.min_price) || 0)}</span> <small class="text-slate-400 text-xs">/ person</small>`;
                rowPrice.appendChild(tdPrice);
            }

            if (rowDuration) {
                const td = document.createElement('td');
                td.className = 'py-3 px-2 text-slate-200 text-xs';
                td.textContent = tour.duration;
                rowDuration.appendChild(td);
            }

            if (rowVehicle) {
                const td = document.createElement('td');
                td.className = 'py-3 px-2 text-slate-200 text-xs';
                td.textContent = tour.vehicle;
                rowVehicle.appendChild(td);
            }

            if (rowDuneBashing) {
                const td = document.createElement('td');
                td.className = 'py-3 px-2 text-slate-200 text-xs';
                td.textContent = tour.dune_bashing;
                rowDuneBashing.appendChild(td);
            }

            if (rowDining) {
                const td = document.createElement('td');
                td.className = 'py-3 px-2 text-slate-200 text-xs';
                td.textContent = tour.dining;
                rowDining.appendChild(td);
            }

            if (rowShows) {
                const td = document.createElement('td');
                td.className = 'py-3 px-2 text-slate-200 text-xs';
                td.textContent = tour.shows;
                rowShows.appendChild(td);
            }

            if (rowInclusions) {
                const td = document.createElement('td');
                td.className = 'py-3 px-2 text-slate-200 text-xs';
                td.textContent = tour.inclusions;
                rowInclusions.appendChild(td);
            }

            if (rowCancellation) {
                const td = document.createElement('td');
                td.className = 'py-3 px-2 text-emerald-400 text-xs font-bold';
                td.innerHTML = '<i class="bi bi-check2-circle me-1"></i>100% Free Refund up to 24h prior';
                rowCancellation.appendChild(td);
            }

            if (rowAction) {
                const td = document.createElement('td');
                td.className = 'py-3 px-2';
                td.innerHTML = `
                    <button type="button" class="btn-desert-animated w-full rounded-full py-2.5 px-3 font-bold text-white text-xs whitespace-nowrap shadow-sm cursor-pointer inline-flex items-center justify-center gap-1" onclick="Alpine.store('modal').close(); Alpine.store('modal').open('booking', { tourId: '${safeTourId}' });">
                        <i class="bi bi-calendar-check me-1"></i> Book This Tour
                    </button>
                `;
                rowAction.appendChild(td);
            }
        });

        // Convert freshly injected prices to currently active currency
        if (Alpine.store('currency')) {
            Alpine.store('currency').convertAllPrices();
        }
    }
});


// =============================================================================
// 2. GLOBAL MODAL & TRIGGER EVENT HANDLERS
// =============================================================================

document.addEventListener('click', (e) => {
    // 2.1 [data-action="open-booking"] Trigger
    const bookingBtn = e.target.closest('[data-action="open-booking"]');
    if (bookingBtn) {
        e.preventDefault();
        const tourId = bookingBtn.dataset.tour || bookingBtn.dataset.tourId || null;
        const tierId = bookingBtn.dataset.tier || bookingBtn.dataset.tierId || null;
        Alpine.store('modal').open('booking', { tourId, tierId });
        return;
    }

    // 2.2 Global [data-bs-toggle="modal"], [data-bs-target], [href^="#"] Triggers
    const modalTrigger = e.target.closest('[data-bs-toggle="modal"], [data-bs-toggle="offcanvas"], [data-bs-target]');
    if (modalTrigger) {
        const target = modalTrigger.dataset.bsTarget || modalTrigger.getAttribute('data-bs-target') || modalTrigger.getAttribute('href');
        if (target) {
            if (target === '#bookingModal') {
                e.preventDefault();
                Alpine.store('modal').open('booking', {
                    tourId: modalTrigger.dataset.tour || modalTrigger.dataset.tourId,
                    tierId: modalTrigger.dataset.tier || modalTrigger.dataset.tierId
                });
                return;
            }
            if (target === '#safariMatcherModal') {
                e.preventDefault();
                Alpine.store('modal').open('safari-matcher');
                return;
            }
            if (target === '#globalSearchModal') {
                e.preventDefault();
                Alpine.store('modal').open('search');
                return;
            }
            if (target === '#welcomeOfferModal') {
                e.preventDefault();
                Alpine.store('modal').open('welcome-offer');
                return;
            }
            if (target === '#customSafariModal') {
                e.preventDefault();
                Alpine.store('modal').open('custom-safari');
                return;
            }
            if (target === '#compareDrawer') {
                e.preventDefault();
                Alpine.store('modal').open('compare');
                return;
            }
            if (target === '#whatsappModal') {
                e.preventDefault();
                window.App?.openWhatsApp(modalTrigger.dataset?.tourName || '', '');
                return;
            }
            if (target === '#legalModal') {
                e.preventDefault();
                Alpine.store('modal').open('legal');
                return;
            }
        }
    }

    // 2.3 Close / Dismiss Buttons
    const dismissBtn = e.target.closest('[data-bs-dismiss="modal"], [data-bs-dismiss="offcanvas"], .btn-close-modal');
    if (dismissBtn) {
        e.preventDefault();
        Alpine.store('modal').close();
        return;
    }

    // 2.4 Currency switcher option click
    const curBtn = e.target.closest('.currency-option');
    if (curBtn) {
        e.preventDefault();
        const cur = curBtn.dataset.currency;
        if (cur) Alpine.store('currency').setCurrency(cur, true);
        return;
    }

    // 2.5 Compare toggle buttons on tour cards
    const compareBtn = e.target.closest('.btn-toggle-compare, [data-action="compare-toggle"]');
    if (compareBtn) {
        e.preventDefault();
        Alpine.store('compare').toggle(compareBtn);
        return;
    }

    // 2.6 Mobile Navigation link navigation
    const sheetLink = e.target.closest('#mobileSheet a');
    if (sheetLink && !sheetLink.classList.contains('nav-review-circle') && !sheetLink.closest('.nav-review-circle')) {
        Alpine.store('mobileNav').close();
    }
});

// Listen for Escape key to close active modals or drawer
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        const modalStore = Alpine.store('modal');
        if (modalStore && modalStore.active && modalStore.active !== 'search') {
            modalStore.close();
        }
        Alpine.store('mobileNav')?.close();
        const popover = document.querySelector('.global-popover-overlay');
        if (popover) popover.remove();
    }
});

}
