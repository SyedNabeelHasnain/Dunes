export function registerCustomSafariModal(Alpine) {
    window.openSafariCustomizer = function () {
        if (window.Alpine && Alpine.store('modal')) {
            Alpine.store('modal').open('custom-safari');
        }
    };

    Alpine.data('customSafariModal', (config = {}) => ({
        base: config.defaultBase || { key: 'evening_classic', name: 'Standard Evening', price: 79, tourId: 1 },
        transfer: config.defaultTransfer || { key: 'shared_4x4', name: 'Shared 4x4 Land Cruiser', price: 0, type: 'flat' },
        sports: config.defaultSports || { key: 'none', name: 'Scenic Only', price: 0, type: 'per_person' },
        addons: [],
        adults: 2,
        waPhone: config.waPhone || '971502456056',
        noneLabel: config.noneLabel || 'None',

        get isOvernight() {
            return this.base.key === 'overnight' || Number(this.base.tourId) === 3;
        },

        selectBase(nextBase) {
            this.base = nextBase;
            if (this.isOvernight) {
                if (this.adults < 2) {
                    this.adults = 2;
                } else if (this.adults % 2 !== 0) {
                    this.adults += 1;
                }
            }
        },

        incrementAdults() {
            const step = this.isOvernight ? 2 : 1;
            if (this.adults + step <= 30) {
                this.adults += step;
            }
        },

        decrementAdults() {
            if (this.isOvernight) {
                if (this.adults > 2) {
                    this.adults -= 2;
                }
            } else if (this.adults > 1) {
                this.adults -= 1;
            }
        },

        hasAddon(key) {
            return this.addons.some(a => a.key === key);
        },

        toggleAddon(addon) {
            if (this.hasAddon(addon.key)) {
                this.addons = this.addons.filter(a => a.key !== addon.key);
            } else {
                this.addons.push(addon);
            }
        },

        get total() {
            const baseTotal = this.base.price * this.adults;
            const transferTotal = (this.transfer.type === 'flat') ? this.transfer.price : (this.transfer.price * this.adults);
            let sportsTotal = 0;
            if (this.sports.price > 0) {
                if (this.sports.key === 'buggy_1000' || this.sports.type === 'per_2_seater') {
                    sportsTotal = this.sports.price * Math.max(1, Math.ceil(this.adults / 2));
                } else {
                    sportsTotal = (this.sports.type === 'flat') ? this.sports.price : (this.sports.price * this.adults);
                }
            }
            let addonsTotal = 0;
            this.addons.forEach(a => {
                addonsTotal += (a.type === 'flat') ? a.price : (a.price * this.adults);
            });
            return baseTotal + transferTotal + sportsTotal + addonsTotal;
        },

        get summaryAddons() {
            return this.addons.length ? this.addons.map(a => a.name).join(', ') : this.noneLabel;
        },

        get waUrl() {
            const msg = `Hi Dunes Discovery! I configured a custom safari: Base: ${encodeURIComponent(this.base.name)}, Vehicle: ${encodeURIComponent(this.transfer.name)}, Sports: ${encodeURIComponent(this.sports.name)}, Addons: ${encodeURIComponent(this.summaryAddons)}, Guests: ${this.adults} Adults, Total: AED ${this.total}. Can you check availability?`;
            return `https://wa.me/${this.waPhone}?text=${msg}`;
        },

        book() {
            const customQuote = {
                is_custom_builder: 1,
                base_key: this.base.key,
                base_tour_id: this.base.tourId,
                base_name: this.base.name,
                base_price: this.base.price,
                transfer_key: this.transfer.key,
                transfer_name: this.transfer.name,
                transfer_price: this.transfer.price,
                transfer_type: this.transfer.type,
                sports_key: this.sports.key,
                sports_name: this.sports.name,
                sports_price: this.sports.price,
                sports_type: this.sports.type,
                addons: this.addons.map(a => ({ id: a.key, key: a.key, name: a.name, price: a.price, type: a.type })),
                adults: this.adults,
                children: 0,
                subtotal: this.total,
                total: this.total,
                spec_text: `[CUSTOM SAFARI BUILDER SPEC]\n` +
                    `• Base Safari: ${this.base.name} (AED ${this.base.price}/guest)\n` +
                    `• Transfer Vehicle: ${this.transfer.name} (${this.transfer.price > 0 ? '+AED ' + this.transfer.price : 'Included'})\n` +
                    `• Motorsports: ${this.sports.name} (${this.sports.price > 0 ? '+AED ' + this.sports.price + (this.sports.type === 'per_person' ? '/guest' : '') : 'Included'})\n` +
                    `• Camp Addons: ${this.addons.length > 0 ? this.addons.map(a => a.name + ' (+AED ' + a.price + ')').join(', ') : 'None'}\n` +
                    `• Party Size: ${this.adults} Adults\n` +
                    `• Guaranteed Total: AED ${this.total}`
            };

            if (window.Alpine && Alpine.store('modal')) {
                Alpine.store('modal').close();
            }
            setTimeout(() => {
                if (window.Alpine && Alpine.store('modal')) {
                    Alpine.store('modal').open('booking', {
                        tourId: this.base.tourId,
                        adults: this.adults,
                        children: 0,
                        customQuote: customQuote,
                        requests: customQuote.spec_text
                    });
                }
                const tourSelect = document.getElementById('bookingTour');
                if (tourSelect && this.base.tourId) {
                    tourSelect.value = this.base.tourId;
                }
                const adultsInput = document.getElementById('bookingAdults');
                if (adultsInput) adultsInput.value = this.adults;
                const reqInput = document.getElementById('bookingRequests');
                if (reqInput) {
                    reqInput.value = customQuote.spec_text;
                }
            }, 300);
        }
    }));
}
