import { escapeHtml, prefersReducedMotion, trackAnalyticsEvent } from '../utils/dom.js';

export function registerGlobalSearchModal(Alpine) {
/**
 * 6.4 Global Search Modal Auto-Complete & Real-time Narrowing Component
 */
Alpine.data('globalSearchModal', (config = {}) => ({
    query: '',
    categoryFilter: 'all',
    catalog: Array.isArray(config.catalog) ? config.catalog : [],
    serverResults: [],
    serverArticles: [],
    serverLocations: [],
    serverQuery: '',
    loading: false,
    selectedIndex: -1,
    searchUrl: config.searchUrl || '/search',
    liveSearchUrl: config.liveSearchUrl || '/search/live',
    debounceTimer: null,

    init() {
        this.loadCatalog();
        this.$watch('$store.modal.active', active => {
            if (active === 'search') {
                if (!Array.isArray(this.catalog) || this.catalog.length === 0) {
                    this.loadCatalog();
                }
                this.$nextTick(() => {
                    const input = this.$refs.searchInput;
                    if (input) {
                        input.focus();
                        input.select();
                    }
                });
            } else {
                this.selectedIndex = -1;
            }
        });
    },

    loadCatalog() {
        // 1. Try reading from DOM json script tag if catalog is empty
        if (!Array.isArray(this.catalog) || this.catalog.length === 0) {
            const dataEl = document.getElementById('siteSearchCatalogData');
            if (dataEl && dataEl.textContent) {
                try {
                    const parsed = JSON.parse(dataEl.textContent.trim());
                    if (Array.isArray(parsed) && parsed.length > 0) {
                        this.catalog = parsed;
                        return;
                    }
                } catch (e) {}
            }
        }

        // 2. Fetch full catalog in background if empty
        if (!Array.isArray(this.catalog) || this.catalog.length === 0) {
            const targetUrl = new URL(this.liveSearchUrl || '/search/live', window.location.origin);
            targetUrl.searchParams.set('all', '1');
            fetch(targetUrl.toString(), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(res => res.json())
            .then(data => {
                if (data && data.success && Array.isArray(data.results)) {
                    this.catalog = data.results;
                }
            })
            .catch(() => {});
        }
    },

    get isSearching() {
        return this.query.trim().length >= 2;
    },

    get matchedTours() {
        const q = (this.query || '').trim().toLowerCase();
        if (q.length < 2) return [];

        // If server results match current query and category, use them
        if (this.serverQuery === q && Array.isArray(this.serverResults) && this.serverResults.length > 0) {
            return this.serverResults;
        }

        // Instant 0ms client-side search across preloaded catalog
        const catalogList = Array.isArray(this.catalog) ? this.catalog : [];
        if (catalogList.length === 0) {
            return Array.isArray(this.serverResults) ? this.serverResults : [];
        }

        const tokens = q.split(/\s+/).filter(t => t.length > 1);

        return catalogList.filter(tour => {
            if (!tour || typeof tour !== 'object') return false;
            const name = (tour.name || '').toLowerCase();
            const cat = (tour.category || '').toLowerCase();
            const keywords = (tour.keywords || '').toLowerCase();
            const highlights = (tour.highlights || '').toLowerCase();

            if (name.includes(q) || cat.includes(q) || keywords.includes(q) || highlights.includes(q)) {
                return true;
            }

            if (tokens.length > 1) {
                return tokens.every(t => name.includes(t) || cat.includes(t) || keywords.includes(t) || highlights.includes(t));
            }

            return tokens.some(t => name.includes(t) || cat.includes(t) || keywords.includes(t));
        }).sort((a, b) => {
            const aName = (a.name || '').toLowerCase();
            const bName = (b.name || '').toLowerCase();
            const aExact = aName.includes(q) ? 1 : 0;
            const bExact = bName.includes(q) ? 1 : 0;
            if (aExact !== bExact) return bExact - aExact;
            if (a.is_bestseller !== b.is_bestseller) return (b.is_bestseller ? 1 : 0) - (a.is_bestseller ? 1 : 0);
            return (a.priority || 0) - (b.priority || 0);
        });
    },

    get availableCategories() {
        const list = this.matchedTours;
        if (!Array.isArray(list) || list.length === 0) return [];

        const map = new Map();
        list.forEach(t => {
            if (!t || typeof t !== 'object') return;
            const name = t.category || 'Desert Safari';
            const slug = t.category_slug || 'desert-safari';
            if (!map.has(slug)) {
                map.set(slug, { name, slug, count: 0 });
            }
            map.get(slug).count++;
        });

        return Array.from(map.values());
    },

    get totalMatchCount() {
        return this.matchedTours.length;
    },

    get filteredResults() {
        const list = this.matchedTours;
        if (!Array.isArray(list)) return [];
        if (this.categoryFilter === 'all') {
            return list;
        }
        return list.filter(t => t && ((t.category_slug === this.categoryFilter) || (t.category === this.categoryFilter)));
    },

    handleInput() {
        const q = this.query.trim();
        this.selectedIndex = -1;

        if (q.length < 2) {
            this.serverResults = [];
            this.serverArticles = [];
            this.serverLocations = [];
            this.serverQuery = '';
            this.loading = false;
            this.categoryFilter = 'all';
            return;
        }

        clearTimeout(this.debounceTimer);
        this.loading = true;
        this.debounceTimer = setTimeout(() => {
            this.fetchServerResults();
        }, 180);
    },

    async fetchServerResults() {
        const q = this.query.trim();
        if (q.length < 2) {
            this.loading = false;
            return;
        }

        try {
            const url = new URL(this.liveSearchUrl || '/search/live', window.location.origin);
            url.searchParams.set('q', q);
            if (this.categoryFilter !== 'all') {
                url.searchParams.set('category', this.categoryFilter);
            }

            let res = await fetch(url.toString(), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });

            // Fallback to AJAX gateway if direct live search endpoint returned non-200
            if (!res.ok) {
                const ajaxUrl = new URL('/ajax.php', window.location.origin);
                ajaxUrl.searchParams.set('action', 'live_search');
                ajaxUrl.searchParams.set('q', q);
                if (this.categoryFilter !== 'all') {
                    ajaxUrl.searchParams.set('category', this.categoryFilter);
                }
                res = await fetch(ajaxUrl.toString(), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
            }

            if (res.ok) {
                const data = await res.json();
                if (data && data.success && Array.isArray(data.results)) {
                    if (this.query.trim().toLowerCase() === q.toLowerCase()) {
                        this.serverResults = data.results;
                        this.serverArticles = Array.isArray(data.articles) ? data.articles : [];
                        this.serverLocations = Array.isArray(data.locations) ? data.locations : [];
                        this.serverQuery = q.toLowerCase();
                        trackAnalyticsEvent('search', { search_term: q });
                    }
                }
            }
        } catch (e) {
            // Silently fall back to client catalog
        } finally {
            this.loading = false;
        }
    },

    selectCategory(slug) {
        this.categoryFilter = slug;
        this.selectedIndex = -1;
        if (slug === 'all') {
            this.serverResults = [];
            this.serverQuery = '';
        }
    },

    clearQuery() {
        this.query = '';
        this.serverResults = [];
        this.serverArticles = [];
        this.serverLocations = [];
        this.serverQuery = '';
        this.categoryFilter = 'all';
        this.selectedIndex = -1;
        this.loading = false;
        this.$nextTick(() => {
            this.$refs.searchInput?.focus();
        });
    },

    setQuery(text) {
        this.query = text;
        this.categoryFilter = 'all';
        this.handleInput();
        this.$nextTick(() => {
            this.$refs.searchInput?.focus();
        });
    },

    navigateDown() {
        const count = this.filteredResults.length;
        if (count === 0) return;
        this.selectedIndex = (this.selectedIndex + 1) % count;
        this.scrollToSelected();
    },

    navigateUp() {
        const count = this.filteredResults.length;
        if (count === 0) return;
        this.selectedIndex = (this.selectedIndex - 1 + count) % count;
        this.scrollToSelected();
    },

    scrollToSelected() {
        this.$nextTick(() => {
            const listEl = this.$refs.resultsList;
            if (!listEl) return;
            const activeEl = listEl.querySelector('[data-selected="true"]');
            if (activeEl) {
                activeEl.scrollIntoView({ block: 'nearest', behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
            }
        });
    },

    handleEnter(e) {
        if (this.selectedIndex >= 0 && this.filteredResults[this.selectedIndex]) {
            e.preventDefault();
            window.location.href = this.filteredResults[this.selectedIndex].url;
        }
        // Otherwise allow form to submit naturally
    },

    handleEscape() {
        if (this.query.trim().length > 0) {
            this.clearQuery();
        } else {
            Alpine.store('modal').close();
        }
    },

    highlightMatch(text) {
        if (!text) return '';
        const safeText = escapeHtml(text);
        const q = this.query.trim();
        if (q.length < 2) return safeText;

        const words = q.split(/\s+/).filter(w => w.length > 1).map(w => escapeHtml(w).replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
        if (words.length === 0) return safeText;

        try {
            const regex = new RegExp('(' + words.join('|') + ')', 'gi');
            return safeText.replace(regex, '<mark class="bg-amber-100 text-orange-950 font-black px-0.5 rounded">$1</mark>');
        } catch (e) {
            return safeText;
        }
    }
}));
}
