<?php

namespace App\Services;

use App\Models\Tour;
use App\Models\TourGlanceBadge;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class TourGlanceService
{
    public const PROFILE_EVENING_SAFARI = 'evening_safari';

    public const PROFILE_MORNING_SAFARI = 'morning_safari';

    public const PROFILE_OVERNIGHT_SAFARI = 'overnight_safari';

    public const PROFILE_QUAD_SAFARI = 'quad_safari';

    public const PROFILE_DUBAI_CITY = 'dubai_city';

    public const PROFILE_ABU_DHABI_CITY = 'abu_dhabi_city';

    public const PROFILE_DINNER_CRUISE = 'dinner_cruise';

    public const PROFILE_DUNE_BUGGY = 'dune_buggy';

    /**
     * Resolve the canonical glance profile for any Tour (including custom CMS tours via category fallbacks).
     */
    public function resolveProfile(Tour $tour): string
    {
        $rawSlug = strtolower(trim((string) $tour->slug));
        $canonicalSlug = $rawSlug !== '' ? TourSlugResolver::canonical($rawSlug) : '';

        return match ($canonicalSlug) {
            'evening-desert-safari-dubai' => self::PROFILE_EVENING_SAFARI,
            'morning-desert-safari-dubai' => self::PROFILE_MORNING_SAFARI,
            'overnight-desert-safari-dubai' => self::PROFILE_OVERNIGHT_SAFARI,
            'desert-safari-quad-biking-dubai' => self::PROFILE_QUAD_SAFARI,
            'dubai-city-tour' => self::PROFILE_DUBAI_CITY,
            'abu-dhabi-city-tour-from-dubai' => self::PROFILE_ABU_DHABI_CITY,
            'dhow-cruise-catamaran-cruise-dinner-dubai' => self::PROFILE_DINNER_CRUISE,
            'dune-buggy-rental-dubai' => self::PROFILE_DUNE_BUGGY,
            default => $this->resolveFallbackProfile($tour, $rawSlug),
        };
    }

    protected function resolveFallbackProfile(Tour $tour, string $slugLower): string
    {
        $nameLower = strtolower((string) $tour->getTranslation('name', 'en'));
        $haystack = $slugLower.' '.$nameLower;
        $categorySlug = strtolower((string) ($tour->relationLoaded('category') ? ($tour->category?->slug ?? '') : ''));

        if (str_contains($haystack, 'abu-dhabi') || str_contains($haystack, 'abu dhabi') || str_contains($haystack, 'grand mosque')) {
            return self::PROFILE_ABU_DHABI_CITY;
        }
        if (str_contains($haystack, 'cruise') || str_contains($haystack, 'dhow') || str_contains($haystack, 'catamaran') || str_contains($haystack, 'yacht') || $categorySlug === 'water-activity') {
            return self::PROFILE_DINNER_CRUISE;
        }
        if (str_contains($haystack, 'city-tour') || str_contains($haystack, 'city tour') || str_contains($haystack, 'sightseeing') || $categorySlug === 'city-tour') {
            return self::PROFILE_DUBAI_CITY;
        }
        if (str_contains($haystack, 'buggy') || str_contains($haystack, 'can-am') || str_contains($haystack, 'polaris')) {
            return self::PROFILE_DUNE_BUGGY;
        }
        if (str_contains($haystack, 'quad') || str_contains($haystack, 'atv')) {
            return self::PROFILE_QUAD_SAFARI;
        }
        if (str_contains($haystack, 'overnight') || str_contains($haystack, 'camping') || str_contains($haystack, 'stargazing')) {
            return self::PROFILE_OVERNIGHT_SAFARI;
        }
        if (str_contains($haystack, 'morning') || str_contains($haystack, 'sunrise')) {
            return self::PROFILE_MORNING_SAFARI;
        }

        return self::PROFILE_EVENING_SAFARI;
    }

    /**
     * Build the complete localized Experience at a Glance, Badges, Tips, Trust Bar,
     * Hero Meta, Package Card Hints & HowTo Schema payload for a tour page.
     *
     * @return array<string, mixed>
     */
    public function forTour(Tour $tour): array
    {
        $profile = $this->resolveProfile($tour);
        $prefix = "ui.tour_glance.profiles.{$profile}";

        $durationDisplay = $this->resolveDurationDisplay($tour, $profile);
        $languagesDisplay = trim((string) ($tour->languages ?? '')) !== ''
            ? (string) $tour->languages
            : (string) __('ui.tour_glance.languages_val');

        $isCruise = $profile === self::PROFILE_DINNER_CRUISE;
        $isCity = in_array($profile, [self::PROFILE_DUBAI_CITY, self::PROFILE_ABU_DHABI_CITY], true);
        $isSelfDrive = in_array($profile, [self::PROFILE_QUAD_SAFARI, self::PROFILE_DUNE_BUGGY], true);

        $vehicleLabel = $isCruise
            ? __('ui.tour_glance.vessel_transfers')
            : __('ui.tour_glance.transfer_vehicle');
        $vehicleIcon = $isCruise ? 'bi-water' : ($isSelfDrive ? 'bi-speedometer2' : 'bi-truck');

        $facts = [
            [
                'key' => 'duration',
                'icon' => 'bi-clock',
                'label' => __('ui.tour_glance.duration'),
                'value' => $durationDisplay,
            ],
            [
                'key' => 'transfer_vehicle',
                'icon' => $vehicleIcon,
                'label' => $vehicleLabel,
                'value' => __("{$prefix}.vehicle"),
            ],
            [
                'key' => 'destination',
                'icon' => 'bi-geo-alt',
                'label' => __('ui.tour_glance.destination'),
                'value' => __("{$prefix}.destination"),
            ],
            [
                'key' => 'dining_beverages',
                'icon' => 'bi-cup-hot',
                'label' => __('ui.tour_glance.dining_beverages'),
                'value' => __("{$prefix}.dining"),
            ],
            [
                'key' => 'cancellation',
                'icon' => 'bi-arrow-repeat',
                'label' => __('ui.tour_glance.cancellation'),
                'value' => __('ui.tour_glance.cancellation_val'),
            ],
            [
                'key' => 'instant_confirmation',
                'icon' => 'bi-ticket-perforated',
                'label' => __('ui.tour_glance.instant_confirmation'),
                'value' => __('ui.tour_glance.instant_confirm_val'),
            ],
            [
                'key' => 'safety_insurance',
                'icon' => 'bi-shield-check',
                'label' => __('ui.tour_glance.safety_insurance'),
                'value' => __("{$prefix}.safety"),
            ],
            [
                'key' => 'languages',
                'icon' => 'bi-chat-dots',
                'label' => __('ui.tour_glance.languages'),
                'value' => $languagesDisplay,
            ],
        ];

        $tips = [
            [
                'label' => __("{$prefix}.tip_1_label"),
                'value' => __("{$prefix}.tip_1_val"),
            ],
            [
                'label' => __("{$prefix}.tip_2_label"),
                'value' => __("{$prefix}.tip_2_val"),
            ],
            [
                'label' => __("{$prefix}.tip_3_label"),
                'value' => __("{$prefix}.tip_3_val"),
            ],
            [
                'label' => __("{$prefix}.tip_4_label"),
                'value' => __("{$prefix}.tip_4_val"),
            ],
        ];

        $trustSlot3Icon = match ($profile) {
            self::PROFILE_EVENING_SAFARI, self::PROFILE_OVERNIGHT_SAFARI, self::PROFILE_QUAD_SAFARI => 'bi-award-fill',
            self::PROFILE_DINNER_CRUISE => 'bi-cup-hot-fill',
            self::PROFILE_MORNING_SAFARI => 'bi-sunrise-fill',
            self::PROFILE_DUNE_BUGGY => 'bi-shield-check',
            self::PROFILE_DUBAI_CITY, self::PROFILE_ABU_DHABI_CITY => 'bi-compass-fill',
            default => 'bi-award-fill',
        };

        return [
            'profile' => $profile,
            'is_city' => $isCity,
            'is_cruise' => $isCruise,
            'is_buggy' => $profile === self::PROFILE_DUNE_BUGGY,
            'is_morning' => $profile === self::PROFILE_MORNING_SAFARI,
            'is_overnight' => $profile === self::PROFILE_OVERNIGHT_SAFARI,
            'is_quad' => $profile === self::PROFILE_QUAD_SAFARI,
            'duration_display' => $durationDisplay,
            'badges' => $this->resolveBadges($tour),
            'facts' => $facts,
            'tips' => $tips,
            'hero_pickup' => [
                'icon' => $isCruise ? 'bi-water' : 'bi-geo-alt-fill',
                'text' => __("{$prefix}.hero_pickup"),
            ],
            'trust_bar_slot3' => [
                'icon' => $trustSlot3Icon,
                'title' => __("{$prefix}.trust_slot3_title"),
                'desc' => __("{$prefix}.trust_slot3_desc"),
            ],
            'showcase_subtitle' => __("{$prefix}.showcase_subtitle"),
            'hero_alt_suffix' => __("{$prefix}.hero_alt_suffix"),
            'howto' => $this->buildHowTo($tour, $profile),
            'default_meta_desc' => $this->buildFallbackMetaDesc($tour, $profile),
        ];
    }

    /**
     * Resolve active CMS-managed Trust Badges for the tour's Experience at a Glance header.
     *
     * @return array<int, array{slug: string, label: string, icon: string, color_theme: string, pill_class: string, icon_class: string}>
     */
    public function resolveBadges(?Tour $tour = null): array
    {
        $licenseNumber = '1430583';
        try {
            $configured = app(SettingsService::class)->get('company_license_number', '1430583');
            if ($configured !== null && trim($configured) !== '') {
                $licenseNumber = trim($configured);
            }
        } catch (\Throwable $e) {
            Log::debug('TourGlanceService license number setting lookup failed', ['error' => $e->getMessage()]);
        }

        $locale = app()->getLocale() ?: 'en';

        try {
            if (Schema::hasTable('tour_glance_badges')) {
                $allRows = Cache::remember(TourGlanceBadge::CACHE_KEY, 3600, static function (): Collection {
                    return TourGlanceBadge::orderBy('priority', 'asc')
                        ->orderBy('id', 'asc')
                        ->get();
                });

                if ($allRows->isNotEmpty()) {
                    $resolved = [];
                    foreach ($allRows as $badge) {
                        if ($badge->status !== 'active') {
                            continue;
                        }
                        if ($tour && ! $badge->appliesToTour($tour)) {
                            continue;
                        }

                        $label = $badge->resolvedLabel($locale, $licenseNumber);
                        if ($label === '') {
                            continue;
                        }

                        $theme = $badge->themeConfig();
                        $resolved[] = [
                            'slug' => $badge->slug,
                            'label' => $label,
                            'icon' => $badge->safeIcon(),
                            'color_theme' => (string) $badge->color_theme,
                            'pill_class' => $theme['pill_class'],
                            'icon_class' => $theme['icon_class'],
                        ];
                    }

                    return $resolved;
                }
            }
        } catch (\Throwable $e) {
            Log::debug('TourGlanceService badge query failed, using fallback', ['error' => $e->getMessage()]);
        }

        // Graceful fallback when table is not yet migrated/seeded in isolated tests
        $themes = TourGlanceBadge::COLOR_THEMES;

        return [
            [
                'slug' => 'dtcm-license',
                'label' => __('ui.tour_glance.dtcm_badge_tpl', ['license' => $licenseNumber]),
                'icon' => 'bi-patch-check-fill',
                'color_theme' => 'emerald',
                'pill_class' => $themes['emerald']['pill_class'],
                'icon_class' => $themes['emerald']['icon_class'],
            ],
            [
                'slug' => 'direct-local-operator',
                'label' => __('ui.tour_glance.direct_operator_badge'),
                'icon' => 'bi-building-check',
                'color_theme' => 'primary',
                'pill_class' => $themes['primary']['pill_class'],
                'icon_class' => $themes['primary']['icon_class'],
            ],
            [
                'slug' => 'whatsapp-support-24-7',
                'label' => __('ui.tour_glance.whatsapp_support_badge'),
                'icon' => 'bi-whatsapp',
                'color_theme' => 'sky',
                'pill_class' => $themes['sky']['pill_class'],
                'icon_class' => $themes['sky']['icon_class'],
            ],
            [
                'slug' => 'best-price-guaranteed',
                'label' => __('ui.tour_glance.best_price_badge'),
                'icon' => 'bi-award-fill',
                'color_theme' => 'amber',
                'pill_class' => $themes['amber']['pill_class'],
                'icon_class' => $themes['amber']['icon_class'],
            ],
        ];
    }

    /**
     * Resolve accurate display duration (detects Half Day + Full Day mix on Dubai City Tour).
     */
    public function resolveDurationDisplay(Tour $tour, ?string $profile = null): string
    {
        $profile = $profile ?: $this->resolveProfile($tour);

        if ($profile === self::PROFILE_DUBAI_CITY && $tour->relationLoaded('tiers') && $tour->tiers->isNotEmpty()) {
            $hasHalfDay = false;
            $hasFullDay = false;
            foreach ($tour->tiers as $tier) {
                $tierText = strtolower(trim((string) $tier->getTranslation('name', 'en').' '.(string) $tier->slug));
                if (str_contains($tierText, 'half day') || str_contains($tierText, 'half-day')) {
                    $hasHalfDay = true;
                }
                if (str_contains($tierText, 'full day') || str_contains($tierText, 'full-day')) {
                    $hasFullDay = true;
                }
            }
            if ($hasHalfDay && $hasFullDay) {
                return (string) __('ui.tour_glance.profiles.dubai_city.duration_multi_tier');
            }
        }

        $raw = trim((string) ($tour->duration ?? ''));
        if ($raw !== '') {
            return $raw;
        }

        return (string) __("ui.tour_glance.profiles.{$profile}.duration_fallback");
    }

    /**
     * Build accurate row fields for the global Tour Comparison Drawer (`partials/comparison-drawer.blade.php`).
     *
     * @return array{duration: string, vehicle: string, dune_bashing: string, dining: string, shows: string, inclusions: string}
     */
    public function forComparison(Tour $tour): array
    {
        $profile = $this->resolveProfile($tour);
        $prefix = "ui.tour_glance.profiles.{$profile}";

        return [
            'duration' => $this->resolveDurationDisplay($tour, $profile),
            'vehicle' => (string) __("{$prefix}.compare_vehicle"),
            'dune_bashing' => (string) __("{$prefix}.compare_activity"),
            'dining' => (string) __("{$prefix}.compare_dining"),
            'shows' => (string) __("{$prefix}.compare_shows"),
            'inclusions' => (string) __("{$prefix}.compare_inclusions"),
        ];
    }

    /**
     * Build tour-accurate HowTo JSON-LD preparation checklist.
     * Preserves exact step names on desert safari profiles required by SEO standards & automated tests.
     *
     * @return array{name: string, description: string, steps: array<int, array{position: int, name: string, text: string}>}
     */
    protected function buildHowTo(Tour $tour, string $profile): array
    {
        $tourName = (string) $tour->name;

        if ($profile === self::PROFILE_DUBAI_CITY) {
            return [
                'name' => "How to Prepare for {$tourName}",
                'description' => "Essential traveler preparation checklist for {$tourName} across Old and Modern Dubai landmarks.",
                'steps' => [
                    [
                        'position' => 1,
                        'name' => 'Wear Breathable Attire & Walking Shoes',
                        'text' => 'Choose light, comfortable smart-casual clothing and supportive walking shoes for exploring Al Fahidi Historical District, Dubai Creek, and the Gold Souk.',
                    ],
                    [
                        'position' => 2,
                        'name' => 'Bring Sun Protection & Valid Photo ID',
                        'text' => 'Carry UV sunglasses, sunscreen, a fully charged phone or camera, and a passport copy or Emirates ID for landmark stops.',
                    ],
                    [
                        'position' => 3,
                        'name' => 'Keep Mobile Voucher & WhatsApp Ready',
                        'text' => 'Have your digital booking voucher and WhatsApp contact active on your phone for smooth hotel lobby pickup coordination.',
                    ],
                    [
                        'position' => 4,
                        'name' => 'Meet Your Licensed Dubai Tour Guide',
                        'text' => 'Board your air-conditioned shared transfer or private Land Cruiser (up to 6 guests) at your hotel lobby for guided Dubai sightseeing.',
                    ],
                ],
            ];
        }

        if ($profile === self::PROFILE_ABU_DHABI_CITY) {
            return [
                'name' => "How to Prepare for {$tourName}",
                'description' => "Essential traveler preparation checklist for {$tourName}, including Sheikh Zayed Grand Mosque dress code and inter-emirate travel.",
                'steps' => [
                    [
                        'position' => 1,
                        'name' => 'Follow Sheikh Zayed Grand Mosque Dress Code',
                        'text' => 'Wear loose, opaque, modest clothing covering shoulders, arms, and ankles. Women must wear a headscarf inside the mosque; transparent or tight outfits are not permitted.',
                    ],
                    [
                        'position' => 2,
                        'name' => 'Wear Easy Slip-On Footwear & Pack Sun Gear',
                        'text' => 'Shoes are removed before entering the Grand Mosque prayer halls. Bring sunglasses, sunscreen, and a fully charged camera for Emirates Palace and Abu Dhabi Corniche.',
                    ],
                    [
                        'position' => 3,
                        'name' => 'Keep Mobile Voucher & Original ID Ready',
                        'text' => 'Carry a valid photo ID or passport copy along with your digital booking voucher and WhatsApp contact for morning departure from Dubai.',
                    ],
                    [
                        'position' => 4,
                        'name' => 'Board Air-Conditioned Transfer from Dubai',
                        'text' => 'Meet your licensed tour guide at your Dubai hotel lobby in a shared AC vehicle or private Land Cruiser (up to 6 guests) for the 10-hour Abu Dhabi day trip.',
                    ],
                ],
            ];
        }

        if ($profile === self::PROFILE_DINNER_CRUISE) {
            return [
                'name' => "How to Prepare for {$tourName}",
                'description' => "Essential traveler preparation checklist for {$tourName} along Dubai Marina, JBR, and Ain Dubai.",
                'steps' => [
                    [
                        'position' => 1,
                        'name' => 'Dress in Smart Casual Evening Attire',
                        'text' => 'Wear smart casual attire with flat shoes or comfortable dress sandals suitable for boat decks, plus a light shawl or jacket for the open-air Marina breeze in winter.',
                    ],
                    [
                        'position' => 2,
                        'name' => 'Confirm Direct Boarding or Hotel Pick & Drop',
                        'text' => 'Check whether your selected Wooden Cruise Dinner or Yacht Dinner package includes hotel transfers or direct boarding at the Dubai Marina pier.',
                    ],
                    [
                        'position' => 3,
                        'name' => 'Arrive 30 Minutes Prior with e-Ticket Ready',
                        'text' => 'Keep your instant WhatsApp or email e-ticket ready and reach the assigned Dubai Marina boarding gate 30 minutes before the 8:30 PM cruise departure.',
                    ],
                    [
                        'position' => 4,
                        'name' => 'Board Vessel for Buffet Dinner & Skyline Views',
                        'text' => 'Enjoy a welcome drink, international veg and non-veg buffet dinner, soft beverages, and panoramic night views of Dubai Marina and Ain Dubai.',
                    ],
                ],
            ];
        }

        if ($profile === self::PROFILE_DUNE_BUGGY) {
            return [
                'name' => "How to Prepare for {$tourName}",
                'description' => "Essential traveler preparation checklist for {$tourName} in Dubai's Lahbab Red Dunes.",
                'steps' => [
                    [
                        'position' => 1,
                        'name' => 'Wear Comfortable Breathable Clothing',
                        'text' => 'Dress in dust-friendly athletic or casual clothes with mandatory closed-toe sneakers or boots for safe pedal control during off-road buggy riding.',
                    ],
                    [
                        'position' => 2,
                        'name' => 'Pack Desert Sun & Sand Protection',
                        'text' => 'Bring UV-protection sunglasses, sunscreen (SPF 50+), and a valid photo ID; full DOT/ECE helmets and protective desert goggles are provided at base.',
                    ],
                    [
                        'position' => 3,
                        'name' => 'Keep Mobile Voucher Ready',
                        'text' => 'Have your digital booking voucher and WhatsApp contact ready on your phone for complimentary 4x4 hotel pickup and off-road waiver check-in (drivers 16+, passengers 6+).',
                    ],
                    [
                        'position' => 4,
                        'name' => 'Complete Safety Briefing & Lead Marshal Check',
                        'text' => 'Strap into your 1000cc Can-Am Maverick X3 or Polaris RZR 4-point harness, review trail signals with your lead marshal, and explore Lahbab Red Dunes.',
                    ],
                ],
            ];
        }

        if ($profile === self::PROFILE_QUAD_SAFARI) {
            return [
                'name' => "How to Prepare for {$tourName}",
                'description' => "Essential traveler preparation checklist for {$tourName} in Dubai's Lahbab Red Dunes.",
                'steps' => [
                    [
                        'position' => 1,
                        'name' => 'Wear Comfortable Breathable Clothing',
                        'text' => 'Dress in casual loose-fitting clothes and closed-toe sneakers or boots suitable for self-drive quad biking and walking on soft desert dunes.',
                    ],
                    [
                        'position' => 2,
                        'name' => 'Pack Desert Sun & Sand Protection',
                        'text' => 'Bring UV-protection sunglasses, sunscreen (SPF 50+), and a light scarf; protective helmets and goggles are supplied for the quad bike session.',
                    ],
                    [
                        'position' => 3,
                        'name' => 'Keep Mobile Voucher Ready',
                        'text' => 'Have your digital booking voucher and WhatsApp contact ready on your phone for 4x4 pickup coordination and ATV briefing (self-drive riders 16+).',
                    ],
                    [
                        'position' => 4,
                        'name' => 'Board Licensed 4x4 Land Cruiser',
                        'text' => 'Meet your RTA-licensed desert captain at your hotel lobby for quad biking, Lahbab red dunes bashing, Bedouin camp activities, and 100% Halal BBQ dinner.',
                    ],
                ],
            ];
        }

        if ($profile === self::PROFILE_MORNING_SAFARI) {
            return [
                'name' => "How to Prepare for {$tourName}",
                'description' => "Essential traveler preparation checklist for {$tourName} in Dubai's Lahbab Red Dunes.",
                'steps' => [
                    [
                        'position' => 1,
                        'name' => 'Wear Comfortable Breathable Clothing',
                        'text' => 'Dress in light, breathable cotton clothing and sneakers or sandals suited for morning temperatures and walking across soft red dunes.',
                    ],
                    [
                        'position' => 2,
                        'name' => 'Pack Desert Sun & Sand Protection',
                        'text' => 'Bring UV-protection sunglasses, sunscreen (SPF 50+), and a fully charged smartphone or camera for crisp morning desert photography.',
                    ],
                    [
                        'position' => 3,
                        'name' => 'Keep Mobile Voucher Ready',
                        'text' => 'Have your digital booking voucher and WhatsApp contact ready on your phone for 7:00 AM – 7:30 AM private 4x4 pickup coordination.',
                    ],
                    [
                        'position' => 4,
                        'name' => 'Board Licensed 4x4 Land Cruiser',
                        'text' => 'Meet your RTA-licensed captain at your hotel lobby for private Lahbab red dunes bashing, sandboarding, camel ride, and Arabic coffee refreshments.',
                    ],
                ],
            ];
        }

        if ($profile === self::PROFILE_OVERNIGHT_SAFARI) {
            return [
                'name' => "How to Prepare for {$tourName}",
                'description' => "Essential traveler preparation checklist for {$tourName} in Dubai's Lahbab Red Dunes.",
                'steps' => [
                    [
                        'position' => 1,
                        'name' => 'Wear Comfortable Breathable Clothing',
                        'text' => 'Dress in comfortable casual layers with a warm hoodie or jacket for cooler desert night temperatures, plus easy footwear for soft desert sand.',
                    ],
                    [
                        'position' => 2,
                        'name' => 'Pack Desert Sun & Sand Protection',
                        'text' => 'Bring UV-protection sunglasses, sunscreen (SPF 50+), personal overnight toiletries, and a camera for sunset, stargazing, and desert sunrise.',
                    ],
                    [
                        'position' => 3,
                        'name' => 'Keep Mobile Voucher Ready',
                        'text' => 'Have your digital booking voucher and WhatsApp contact ready on your phone for afternoon 4x4 pickup and next-morning drop-off coordination.',
                    ],
                    [
                        'position' => 4,
                        'name' => 'Board Licensed 4x4 Land Cruiser',
                        'text' => 'Meet your RTA-licensed desert captain at your hotel lobby for red dunes bashing, BBQ dinner, overnight Bedouin tent stay, and morning desert breakfast.',
                    ],
                ],
            ];
        }

        // Default: Evening Desert Safari (exact contract preserved for SEO & PHPUnit tests)
        return [
            'name' => "How to Prepare for {$tourName}",
            'description' => "Essential traveler preparation checklist for {$tourName} in Dubai's Lahbab Red Dunes.",
            'steps' => [
                [
                    'position' => 1,
                    'name' => 'Wear Comfortable Breathable Clothing',
                    'text' => 'Dress in loose-fitting cotton clothing and closed-toe sneakers or sandals suited for walking across soft desert dunes.',
                ],
                [
                    'position' => 2,
                    'name' => 'Pack Desert Sun & Sand Protection',
                    'text' => 'Bring UV-protection sunglasses, sunscreen (SPF 50+), and a light scarf or keffiyeh for sand breeze protection.',
                ],
                [
                    'position' => 3,
                    'name' => 'Keep Mobile Voucher Ready',
                    'text' => 'Have your digital booking voucher and WhatsApp contact ready on your phone for chauffeur pickup coordination.',
                ],
                [
                    'position' => 4,
                    'name' => 'Board Licensed 4x4 Land Cruiser',
                    'text' => 'Meet your licensed DTCM desert safari captain at your hotel lobby and buckle up for red dunes bashing and dinner.',
                ],
            ],
        ];
    }

    protected function buildFallbackMetaDesc(Tour $tour, string $profile): string
    {
        $tourName = (string) $tour->name;

        return match ($profile) {
            self::PROFILE_DUBAI_CITY => "Book {$tourName} with licensed guides, shared AC or private Land Cruiser options, and 24/7 WhatsApp support. Instant confirmation.",
            self::PROFILE_ABU_DHABI_CITY => "Book {$tourName} visiting Sheikh Zayed Grand Mosque, Emirates Palace, and Abu Dhabi Corniche with shared or private Land Cruiser transfers.",
            self::PROFILE_DINNER_CRUISE => "Book {$tourName} in Dubai Marina aboard a Wooden Cruise Dinner or Yacht Dinner with international buffet dinner and optional hotel transfers.",
            self::PROFILE_DUNE_BUGGY => "Book {$tourName} in Lahbab Red Dunes aboard a 1000cc Can-Am Maverick X3 or Polaris RZR with complimentary 4x4 hotel pickup and safety gear.",
            self::PROFILE_MORNING_SAFARI => "Book {$tourName} in Lahbab Red Dunes with private 4x4 Land Cruiser pickup, red dune bashing, sandboarding, camel ride, and Arabic refreshments.",
            default => "Book {$tourName} in Dubai with RTA-licensed 4x4 Land Cruiser transfers, Lahbab red dunes adventure, and 24/7 WhatsApp assistance. Instant confirmation.",
        };
    }
}
