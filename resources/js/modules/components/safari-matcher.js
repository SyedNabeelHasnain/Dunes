export function registerSafariMatcherComponents(Alpine) {
/**
 * 6.1 Safari Matcher Modal Component
 */
Alpine.data('safariMatcherModal', (config = {}) => ({
    step: 1,
    answers: { group: null, vibe: null, perk: null },
    loading: false,
    result: {
        id: '1',
        name: 'Standard Evening Desert Safari',
        slug: 'evening-desert-safari-dubai',
        min_price: 120,
        rating: 4.9,
        duration: '6-7 Hours',
        thumb: '/images/desert-safari-poster.avif'
    },
    reasons: [],
    conciergePromoActive: !!config.conciergePromoActive,
    conciergePromoCode: config.conciergePromoCode || '',
    waPhone: config.waPhone || '971502456056',

    selectOption(field, val) {
        this.answers[field] = val;
        if (this.step === 1) {
            this.step = 2;
        } else if (this.step === 2) {
            this.step = 3;
        } else if (this.step === 3) {
            this.calculateResult();
        }
    },

    calculateResult() {
        this.loading = true;
        this.step = 4;
        
        setTimeout(() => {
            let catalog = [];
            const compareScript = document.getElementById('dunesCompareTourData');
            if (compareScript) {
                try { catalog = JSON.parse(compareScript.textContent || '[]'); } catch(e) {}
            }
            if (!catalog || catalog.length === 0) {
                catalog = [
                    { id: '1', name: 'Standard Evening Desert Safari', slug: 'evening-desert-safari-dubai', min_price: 120, rating: 4.9, duration: '6-7 Hours', thumb: '/images/desert-safari-poster.avif' },
                    { id: '2', name: 'VIP Luxury Desert Safari with Table Service', slug: 'vip-desert-safari', min_price: 250, rating: 4.9, duration: '6-7 Hours', thumb: '/images/desert-safari-poster.avif' },
                    { id: '3', name: 'Evening Desert Safari with Quad Biking', slug: 'quad-biking-safari', min_price: 180, rating: 4.9, duration: '6-7 Hours', thumb: '/images/desert-safari-poster.avif' },
                    { id: '4', name: 'Morning Desert Safari with Camel Ride', slug: 'morning-desert-safari', min_price: 130, rating: 4.8, duration: '4 Hours', thumb: '/images/desert-safari-poster.avif' },
                    { id: '5', name: 'Overnight Desert Safari & Camping', slug: 'overnight-desert-safari', min_price: 350, rating: 4.9, duration: '18 Hours', thumb: '/images/desert-safari-poster.avif' },
                    { id: '6', name: 'Dubai Marina Luxury Dhow Cruise Dinner', slug: 'dhow-cruise-marina', min_price: 150, rating: 4.8, duration: '3 Hours', thumb: '/images/desert-safari-poster.avif' }
                ];
            }
            
            let best = catalog[0];
            let maxScore = -999;
            
            catalog.forEach(t => {
                let score = 0;
                const n = (t.name || '').toLowerCase();
                const s = (t.slug || '').toLowerCase();
                
                if (this.answers.vibe === 'morning' && (s.includes('morning') || n.includes('morning'))) score += 50;
                if (this.answers.vibe === 'overnight' && (s.includes('overnight') || n.includes('overnight'))) score += 50;
                if (this.answers.vibe === 'cruise' && (s.includes('cruise') || s.includes('dhow') || n.includes('cruise'))) score += 60;
                if (this.answers.vibe === 'evening' && !s.includes('morning') && !s.includes('overnight') && !s.includes('cruise')) score += 30;
                
                if (this.answers.perk === 'quad_buggy' && (s.includes('quad') || s.includes('buggy') || n.includes('quad') || n.includes('buggy'))) score += 45;
                if (this.answers.perk === 'vip_service' && (s.includes('vip') || n.includes('vip') || s.includes('luxury'))) score += 45;
                if (this.answers.perk === 'private_car' && (s.includes('private') || s.includes('vip'))) score += 35;
                if (this.answers.perk === 'all_inclusive' && (s.includes('evening') || s.includes('standard') || s.includes('red-dunes'))) score += 30;
                
                if (this.answers.group === 'adventure' && (s.includes('quad') || s.includes('buggy') || s.includes('red-dunes'))) score += 30;
                if (this.answers.group === 'luxury' && (s.includes('vip') || s.includes('private'))) score += 30;
                if (this.answers.group === 'family' && (s.includes('standard') || s.includes('evening') || s.includes('morning'))) score += 25;
                if (this.answers.group === 'budget') {
                    if (t.min_price && t.min_price < 150) score += 25;
                    if (t.is_bestseller) score += 15;
                }
                
                if (score > maxScore) {
                    maxScore = score;
                    best = t;
                }
            });
            
            const matched = Object.assign({}, best);
            matched.thumb = matched.thumb || (matched.thumb_image ? '/images/' + matched.thumb_image : '/images/desert-safari-poster.avif');
            this.result = matched;
            
            const bullets = [];
            if (this.answers.group === 'family') bullets.push('Optimized for families: gentle pacing, spacious camp & child-friendly activities.');
            else if (this.answers.group === 'adventure') bullets.push('Adrenaline-packed: extreme red dunes bashing & optional ATV self-drive.');
            else if (this.answers.group === 'luxury') bullets.push('VIP experience: premium comfort, luxury 4x4 & priority table hospitality.');
            else bullets.push("Best value: Dubai's highest-rated classic experience at guaranteed best rates.");

            if (this.answers.vibe === 'morning') bullets.push('Crisp morning timing: cooler desert temperatures and sunrise dunes.');
            else if (this.answers.vibe === 'overnight') bullets.push('Magical overnight stay: authentic Bedouin tent, stargazing & sunrise breakfast.');
            else if (this.answers.vibe === 'cruise') bullets.push('Dubai Marina skyline: tranquil waters, live shows & 5-star international buffet.');
            else bullets.push('Golden hour sunset: prime dune photography & evening cultural live performances.');

            if (this.answers.perk === 'quad_buggy') bullets.push('Includes your desired high-power Quad / Buggy desert track session.');
            else if (this.answers.perk === 'vip_service') bullets.push('Includes exclusive VIP table service with private dedicated waiter.');
            else if (this.answers.perk === 'private_car') bullets.push('Available with private door-to-door Land Cruiser transfers.');
            else bullets.push('All-inclusive: dune bashing, camel riding, sandboarding & 5-star live BBQ dinner.');

            this.reasons = bullets;
            this.loading = false;
        }, 600);
    },

    resetQuiz() {
        this.step = 1;
        this.answers = { group: null, vibe: null, perk: null };
        this.loading = false;
        this.result = {
            id: '1',
            name: 'Standard Evening Desert Safari',
            slug: 'evening-desert-safari-dubai',
            min_price: 120,
            rating: 4.9,
            duration: '6-7 Hours',
            thumb: '/images/desert-safari-poster.avif'
        };
        this.reasons = [];
    },

    book() {
        const targetTourId = this.result ? this.result.id : null;
        const promoCode = this.conciergePromoActive ? this.conciergePromoCode : '';

        if (window.Alpine && Alpine.store('modal')) {
            Alpine.store('modal').open('booking', {
                tourId: targetTourId,
                promo: promoCode
            });
        }
    },

    get waUrl() {
        if (!this.result) return '#';
        const codeText = this.conciergePromoActive && this.conciergePromoCode ? ` with code ${this.conciergePromoCode}` : '';
        const text = encodeURIComponent(`Hi Dunes Discovery! Your Safari Match Concierge recommended "${this.result.name}" for my party${codeText}. Could you please share availability and details?`);
        return `https://wa.me/${this.waPhone}?text=${text}`;
    }
}));

/**
 * 6.2 Safari Matcher Inline Quiz Component
 */
Alpine.data('safariMatcherQuiz', (config = {}) => ({
    step: 1,
    answers: { type: null, time: null, style: null },
    matchedTour: {
        title: 'Evening Desert Safari Dubai',
        category: 'Desert Safari',
        duration: '6 Hours',
        rating: '4.9 (1,200+ Reviews)',
        desc: 'Our top-rated Dubai red dunes safari with 4x4 dune bashing, camel riding, sandboarding, 5-star live BBQ dinner buffet and 3 cultural shows.',
        price: 'AED 150',
        tourId: '1'
    },
    conciergePromoActive: !!config.conciergePromoActive,
    conciergePromoCode: config.conciergePromoCode || '',

    selectChoice(stepNum, val) {
        if (stepNum === 1) {
            this.answers.type = val;
            this.step = 2;
        } else if (stepNum === 2) {
            this.answers.time = val;
            this.step = 3;
        } else if (stepNum === 3) {
            this.answers.style = val;
            this.calculateMatch();
            this.step = 4;
        }
    },

    resolveTourBySlug(slug, fallbackId) {
        const catalog = Alpine.store('compare')?.getAllTours?.() || [];
        const match = catalog.find(t => String(t.slug) === String(slug));
        return match ? {
            tourId: String(match.id),
            price: match.min_price ? ('AED ' + Math.round(Number(match.min_price))) : null,
            duration: match.duration || null,
            title: match.name || null
        } : { tourId: String(fallbackId), price: null, duration: null, title: null };
    },

    calculateMatch() {
        if (this.answers.type === 'quad_buggy') {
            const slug = this.answers.style === 'thrill' ? 'dune-buggy-rental-dubai' : 'desert-safari-quad-biking-dubai';
            const resolved = this.resolveTourBySlug(slug, slug === 'dune-buggy-rental-dubai' ? '8' : '4');
            this.matchedTour = {
                title: resolved.title || 'Can-Am Dune Buggy & Quad Safari',
                category: 'Motorsports',
                duration: resolved.duration || '4-5 Hours',
                rating: '4.9 (850+ Reviews)',
                desc: 'Self-drive powerful 1000cc Can-Am Turbo or 400cc ATV quad bikes across open high red dunes with professional lead marshal.',
                price: resolved.price || 'AED 350',
                tourId: resolved.tourId
            };
        } else if (this.answers.type === 'city') {
            const slug = this.answers.style === 'luxury' ? 'abu-dhabi-city-tour-from-dubai' : 'dubai-city-tour';
            const resolved = this.resolveTourBySlug(slug, slug === 'abu-dhabi-city-tour-from-dubai' ? '6' : '5');
            this.matchedTour = {
                title: resolved.title || 'Dubai City Tour & Iconic Landmarks',
                category: 'City Tours',
                duration: resolved.duration || '5-8 Hours',
                rating: '4.9 (780+ Reviews)',
                desc: 'Guided sightseeing across iconic UAE architecture, Burj Khalifa viewpoints, Palm Jumeirah, heritage souks, or Sheikh Zayed Grand Mosque.',
                price: resolved.price || 'AED 130',
                tourId: resolved.tourId
            };
        } else if (this.answers.type === 'water') {
            const resolved = this.resolveTourBySlug('dhow-cruise-catamaran-cruise-dinner-dubai', '7');
            this.matchedTour = {
                title: resolved.title || 'Wooden Cruise & Yacht Dinner Dubai',
                category: 'Cruises',
                duration: resolved.duration || '2 Hours',
                rating: '4.8 (640+ Reviews)',
                desc: 'Glide past illuminated skyscrapers of Dubai Marina and JBR on a Wooden Cruise Dinner or luxury Yacht Dinner with 5-star international buffet.',
                price: resolved.price || 'AED 130',
                tourId: resolved.tourId
            };
        } else if (this.answers.time === 'morning') {
            const resolved = this.resolveTourBySlug('morning-desert-safari-dubai', '2');
            this.matchedTour = {
                title: resolved.title || 'Morning Desert Safari with Camel Trek',
                category: 'Morning Safari',
                duration: resolved.duration || '4 Hours',
                rating: '4.8 (720+ Reviews)',
                desc: 'Enjoy crisp morning desert air, soft red sunrise dunes, thrilling dune bashing, sandboarding, and traditional camel riding.',
                price: resolved.price || 'AED 130',
                tourId: resolved.tourId
            };
        } else if (this.answers.time === 'overnight') {
            const resolved = this.resolveTourBySlug('overnight-desert-safari-dubai', '3');
            this.matchedTour = {
                title: resolved.title || 'Overnight Stargazing Safari & Camp',
                category: 'Overnight Glamping',
                duration: resolved.duration || '18 Hours',
                rating: '4.9 (410+ Reviews)',
                desc: 'Full evening desert safari followed by private Bedouin tent stay, night campfire stargazing, and fresh cooked morning breakfast.',
                price: resolved.price || 'AED 798',
                tourId: resolved.tourId
            };
        } else if (this.answers.style === 'luxury') {
            const resolved = this.resolveTourBySlug('evening-desert-safari-dubai', '1');
            this.matchedTour = {
                title: 'VIP Luxury Desert Safari with Table Service',
                category: 'VIP Luxury',
                duration: resolved.duration || '6-7 Hours',
                rating: '4.9 (980+ Reviews)',
                desc: 'Private 4x4 Land Cruiser hotel pickup, VIP elevated stage-side table, dedicated private waiter service, and premium BBQ dinner.',
                price: 'AED 250',
                tourId: resolved.tourId
            };
        } else {
            const resolved = this.resolveTourBySlug('evening-desert-safari-dubai', '1');
            this.matchedTour = {
                title: resolved.title || 'Evening Desert Safari Dubai',
                category: 'Desert Safari',
                duration: resolved.duration || '6-7 Hours',
                rating: '4.9 (1,200+ Reviews)',
                desc: "Dubai's flagship red dunes experience with extreme dune bashing, camel riding, sandboarding, 5-star live BBQ dinner and 3 cultural shows.",
                price: resolved.price || 'AED 79',
                tourId: resolved.tourId
            };
        }
    },

    resetQuiz() {
        this.step = 1;
        this.answers = { type: null, time: null, style: null };
    },

    bookMatched() {
        if (window.Alpine && Alpine.store('modal')) {
            Alpine.store('modal').open('booking', {
                tourId: this.matchedTour.tourId,
                promo: this.conciergePromoActive ? this.conciergePromoCode : ''
            });
        }
    }
}));

}
