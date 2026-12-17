<?php

namespace App\Services;

/**
 * Dedicated high-relevancy Google Ads landing page registry (/city/{slug}).
 *
 * Covers Campaign 3 (Dubai City Tour) and Campaign 4 (Abu Dhabi City Tour from Dubai).
 * Every slug matches its Google Ads Display Path (<= 15 chars), serves HTTP 200 directly
 * (zero 301 redirect chain), resolves live MySQL tour/tier/addon pricing via
 * DynamicPricingTokenService, and carries `noindex, follow` with a canonical pointing
 * to its parent organic tour page so paid search achieves maximum Quality Score with
 * zero SEO cannibalization.
 */
class CityAdLandingPageService
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        $dubaiStops = [
            '1. Bluewaters Island',
            '2. Ain Dubai',
            '3. JBR The Beach',
            '4. Dubai Marina Walk',
            '5. Palm Jumeirah',
            '6. Atlantis The Palm',
            '7. Atlantis The Royal',
            '8. Burj Al Arab',
            '9. Boxpark',
            '10. City Walk',
            '11. Museum of the Future',
            '12. Dubai Frame',
            '13. Dubai Creek',
            '14. Dubai Gold Souk',
            '15. Jumeirah 1',
            '16. Jumeirah 2',
            '17. Jumeirah 3',
        ];

        $abuDhabiStops = [
            '1. Last Exit Highway Stop',
            '2. Aldar Headquarters',
            '3. Sheikh Zayed Grand Mosque',
            '4. Andaz Capital Gate',
            '5. Etihad Towers',
            '6. Emirates Palace',
            '7. Qasr Al Watan Exterior',
            '8. Heritage Village',
            '9. Abu Dhabi Corniche',
            '10. Abu Dhabi Dates Market',
            '11. Yas Island',
            '12. Ferrari World Photo Stop',
        ];

        return [
            // ── Campaign 3: Dubai City Tour ──────────────────────────────────
            'dubai-tour' => [
                'slug' => 'dubai-tour',
                'campaign' => 'dubai-city',
                'tour_slug' => 'dubai-city-tour',
                'preferred_tier_slug' => 'dubai-city-tour-half-day-private',
                'meta_title' => 'Dubai City Tour {{year}} | Shared {{tier_price:dubai-city-tour-half-day|AED 100}} & Private {{tier_price:dubai-city-tour-half-day-private|AED 400}}',
                'meta_description' => 'Guided Dubai City Tour from {{tier_price:dubai-city-tour-half-day|AED 100}} or Private Land Cruiser at {{tier_price:dubai-city-tour-half-day-private|AED 400}} (6 pax). Hotel pickup, Old & New Dubai sights.',
                'badge' => 'Direct Licensed Dubai Operator (DET #1430583)',
                'h1' => 'Dubai City Tour',
                'subtitle' => 'Explore 17 iconic Old and Modern Dubai landmarks with doorstep hotel pickup, chilled bottled water, and an English-speaking guide. Book Shared ({{tier_price:dubai-city-tour-half-day|AED 100}}/person) or Private Land Cruiser ({{tier_price:dubai-city-tour-half-day-private|AED 400}} for 4h / {{tier_price:dubai-city-tour-full-day-private|AED 600}} for 8h, up to 6 guests).',
                'hero_image' => 'images/dubai-city-tour-hero.avif',
                'hero_caption_left' => 'Air-Conditioned Vehicle & Licensed English Guide',
                'hero_caption_right' => 'Pay Online or Cash on Pickup',
                'landmarks_title' => 'All 17 Signature Landmarks Covered on Our Dubai Route',
                'landmarks' => $dubaiStops,
                'dress_code_note' => null,
                'quick_facts' => [
                    ['label' => 'Shared Half-Day', 'value' => '{{tier_price:dubai-city-tour-half-day|AED 100}} / Person (4 Hours)'],
                    ['label' => 'Private Half-Day', 'value' => '{{tier_price:dubai-city-tour-half-day-private|AED 400}} / Car (Up to 6 Pax)'],
                    ['label' => 'Private Full-Day', 'value' => '{{tier_price:dubai-city-tour-full-day-private|AED 600}} / Car (8 Hours)'],
                    ['label' => 'Hotel Pickup', 'value' => 'All Dubai Hotels & Cruise Ports'],
                ],
                'highlights' => [
                    'Covers all 17 Old and New Dubai landmarks: Palm Jumeirah, Atlantis, Burj Al Arab, Museum of the Future, Dubai Frame, Creek & Gold Souk',
                    'Half-Day Shared ({{tier_price:dubai-city-tour-half-day|AED 100}}/pp), Half-Day Private Land Cruiser ({{tier_price:dubai-city-tour-half-day-private|AED 400}}), or Full-Day Private ({{tier_price:dubai-city-tour-full-day-private|AED 600}})',
                    'Private options seat up to 6 guests in an exclusive Toyota Land Cruiser with custom stop pacing',
                    'Door-to-door air-conditioned pickup and return from Marina, JBR, Palm, Downtown, Business Bay, Bur Dubai & Deira',
                    'Optional attraction ticket add-ons available during booking: Burj Khalifa 124th Floor ({{addon_price:burj-khalifa-124|AED 169}}) or Dubai Frame ({{addon_price:dubai-frame|AED 55}})',
                    'Chilled bottled water included, pay online or cash on pickup, and free 24-hour cancellation',
                ],
                'comparison' => [
                    ['topic' => 'Comfort & Heat Protection', 'dunes' => 'Cool AC Toyota Land Cruiser or guided vehicle right from your hotel door', 'others' => 'Open-top hop-on buses waiting 45+ minutes in traffic and midday heat'],
                    ['topic' => 'Family & Group Value', 'dunes' => 'Private 4x4 for up to 6 guests from {{tier_price:dubai-city-tour-half-day-private|AED 400}} flat (just AED 67/person for 6)', 'others' => 'Big Bus passes cost AED 275 to AED 450 per single person'],
                    ['topic' => 'Transparent Pricing', 'dunes' => 'Direct DET-licensed operator (#1430583) with zero OTA markup', 'others' => 'Reseller commissions and surprise pickup exclusions'],
                ],
                'faqs' => [
                    ['q' => 'What is the difference between Shared ({{tier_price:dubai-city-tour-half-day|AED 100}}), Half-Day Private ({{tier_price:dubai-city-tour-half-day-private|AED 400}}), and Full-Day Private ({{tier_price:dubai-city-tour-full-day-private|AED 600}})?', 'a' => 'Half-Day Shared ({{tier_price:dubai-city-tour-half-day|AED 100}}/person, ~4 hours) uses a shared AC vehicle. Half-Day Private ({{tier_price:dubai-city-tour-half-day-private|AED 400}}/car, up to 6 guests, ~4 hours) and Full-Day Private ({{tier_price:dubai-city-tour-full-day-private|AED 600}}/car, up to 6 guests, ~8 hours) give your group an exclusive Toyota Land Cruiser with flexible stop durations.'],
                    ['q' => 'Are interior attraction tickets like Burj Khalifa or Dubai Frame included?', 'a' => 'The base city tour covers guided sightseeing, exterior photo stops, and walking time at Dubai Creek and Gold Souk. You can easily add Burj Khalifa 124th Floor (+{{addon_price:burj-khalifa-124|AED 169}}), Dubai Frame (+{{addon_price:dubai-frame|AED 55}}), Dubai Aquarium (+{{addon_price:dubai-aquarium|AED 135}}), or lunch during checkout.'],
                    ['q' => 'Do you pick up from my Dubai hotel or cruise ship terminal?', 'a' => 'Yes. Door-to-door pickup and return are included across all Dubai hotel areas as well as Port Rashid and Dubai Harbour cruise terminals.'],
                    ['q' => 'Can I pay cash on pickup and cancel for free if plans change?', 'a' => 'Yes. Pay securely online or select Cash on Pickup, backed by 100% free cancellation or rescheduling up to 24 hours before pickup.'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I want to book the Dubai City Tour (Shared {{tier_price:dubai-city-tour-half-day|AED 100}}/pp, Half-Day Private {{tier_price:dubai-city-tour-half-day-private|AED 400}}, or Full-Day Private {{tier_price:dubai-city-tour-full-day-private|AED 600}}). Please confirm availability.',
            ],

            'private-dubai' => [
                'slug' => 'private-dubai',
                'campaign' => 'dubai-city',
                'tour_slug' => 'dubai-city-tour',
                'preferred_tier_slug' => 'dubai-city-tour-half-day-private',
                'meta_title' => 'Private Dubai City Tour | Land Cruiser {{tier_price:dubai-city-tour-half-day-private|AED 400}} (Up to 6 Pax)',
                'meta_description' => 'Private 4x4 Land Cruiser Dubai City Tour for up to 6 guests. Half-Day {{tier_price:dubai-city-tour-half-day-private|AED 400}}, Full-Day {{tier_price:dubai-city-tour-full-day-private|AED 600}}. Zero sharing, hotel pickup.',
                'badge' => 'Private Land Cruiser for Up to 6 Guests ({{tier_price:dubai-city-tour-half-day-private|AED 400}})',
                'h1' => 'Private Dubai City Tour by Land Cruiser',
                'subtitle' => 'Your own private air-conditioned Toyota Land Cruiser and licensed English-speaking guide exclusively for your family, partner, or group of up to 6 guests. Zero sharing, zero bus loops, and total control over photo stops.',
                'hero_image' => 'images/dubai-city-tour-burj-al-arab-madinat-jumeirah-palms.webp',
                'hero_caption_left' => 'Exclusive Private 4x4 Toyota Land Cruiser (Up to 6 Guests)',
                'hero_caption_right' => 'Flexible Start Time & Custom Stops',
                'landmarks_title' => '17 Iconic Dubai Stops at Your Own Pace',
                'landmarks' => $dubaiStops,
                'dress_code_note' => null,
                'quick_facts' => [
                    ['label' => 'Half-Day Private', 'value' => '{{tier_price:dubai-city-tour-half-day-private|AED 400}} Total (4h · 6 Pax)'],
                    ['label' => 'Full-Day Private', 'value' => '{{tier_price:dubai-city-tour-full-day-private|AED 600}} Total (8h · 6 Pax)'],
                    ['label' => 'Vehicle', 'value' => 'Private Toyota Land Cruiser'],
                    ['label' => 'Payment', 'value' => 'Pay Online or Cash on Pickup'],
                ],
                'highlights' => [
                    'Flat per-vehicle pricing: {{tier_price:dubai-city-tour-half-day-private|AED 400}} for Half-Day (4h) or {{tier_price:dubai-city-tour-full-day-private|AED 600}} for Full-Day (8h) carrying up to 6 guests',
                    'Direct doorstep lobby pickup with zero waiting or looping around other hotels for strangers',
                    'Ideal for families with young children, strollers, or seniors who want relaxed door-to-door sightseeing',
                    'Customize time at Palm Jumeirah, Atlantis, Burj Al Arab, Museum of the Future, Dubai Frame, Creek & Gold Souk',
                    'Optional tickets added cleanly at checkout: Burj Khalifa (+{{addon_price:burj-khalifa-124|AED 169}}), Dubai Frame (+{{addon_price:dubai-frame|AED 55}}), or Lunch (+{{addon_price:lunch-package|AED 120}})',
                    'Licensed English-speaking driver-guide, chilled bottled water, and free 24-hour cancellation',
                ],
                'comparison' => [
                    ['topic' => 'Private Car Price', 'dunes' => '{{tier_price:dubai-city-tour-half-day-private|AED 400}} (4h) / {{tier_price:dubai-city-tour-full-day-private|AED 600}} (8h) flat for up to 6 guests', 'others' => 'AED 800 to AED 1,800+ on major OTA platforms and hotel desks'],
                    ['topic' => 'Itinerary Control', 'dunes' => 'Stay longer at spots you love and skip stops you already visited', 'others' => 'Rigid group timetable with rushed 10-minute photo stops'],
                    ['topic' => 'Comfort for Kids & Seniors', 'dunes' => 'Spacious AC Land Cruiser with child seats available on request', 'others' => 'Long walks to bus stops and crowded coach seating'],
                ],
                'faqs' => [
                    ['q' => 'Is {{tier_price:dubai-city-tour-half-day-private|AED 400}} per person or for the entire private Land Cruiser?', 'a' => '{{tier_price:dubai-city-tour-half-day-private|AED 400}} (Half-Day, 4 hours) and {{tier_price:dubai-city-tour-full-day-private|AED 600}} (Full-Day, 8 hours) are flat total rates for the entire private Toyota Land Cruiser carrying up to 6 guests.'],
                    ['q' => 'Can we choose our own pickup time for a private Dubai city tour?', 'a' => 'Yes. Standard morning pickup starts at 9:00 AM, and private bookings can request a custom morning or afternoon departure time in booking notes or via WhatsApp.'],
                    ['q' => 'Can we fit a stroller or luggage in the Land Cruiser?', 'a' => 'Yes. Our Toyota Land Cruiser trunk easily accommodates folding strollers or travel suitcases for up to 4 to 6 guests.'],
                    ['q' => 'Do we pay extra for hotel pickup in Palm Jumeirah, Marina, or Downtown?', 'a' => 'No. Doorstep pickup and return across all Dubai hotel zones are 100% included in your flat private vehicle rate.'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I want to book a Private Dubai City Tour by Land Cruiser (Half-Day {{tier_price:dubai-city-tour-half-day-private|AED 400}} or Full-Day {{tier_price:dubai-city-tour-full-day-private|AED 600}} for up to 6 guests). Please confirm available times.',
            ],

            'full-day-dubai' => [
                'slug' => 'full-day-dubai',
                'campaign' => 'dubai-city',
                'tour_slug' => 'dubai-city-tour',
                'preferred_tier_slug' => 'dubai-city-tour-full-day-private',
                'meta_title' => 'Full-Day Private Dubai City Tour | 8h Land Cruiser {{tier_price:dubai-city-tour-full-day-private|AED 600}}',
                'meta_description' => '8-hour Full-Day Private Dubai City Tour in a Land Cruiser (up to 6 guests) at {{tier_price:dubai-city-tour-full-day-private|AED 600}} flat. Old & Modern Dubai highlights.',
                'badge' => '8-Hour Private Land Cruiser | All Old & New Dubai ({{tier_price:dubai-city-tour-full-day-private|AED 600}})',
                'h1' => 'Full-Day Private Dubai City Tour (8 Hours)',
                'subtitle' => 'See both Historic Old Dubai and Futuristic Modern Dubai in one unhurried 8-hour day inside your own private Toyota Land Cruiser for up to 6 guests at {{tier_price:dubai-city-tour-full-day-private|AED 600}} flat, with time for lunch and optional ticketed attractions.',
                'hero_image' => 'images/dubai-city-tour-burj-khalifa-downtown-skyline-panorama.webp',
                'hero_caption_left' => 'Full 8-Hour Private Land Cruiser (9:00 AM to 5:00 PM)',
                'hero_caption_right' => 'Up to 6 Guests for {{tier_price:dubai-city-tour-full-day-private|AED 600}} Flat',
                'landmarks_title' => 'Complete 8-Hour Old & Modern Dubai Sightseeing Route',
                'landmarks' => $dubaiStops,
                'dress_code_note' => null,
                'quick_facts' => [
                    ['label' => 'Full-Day Rate', 'value' => '{{tier_price:dubai-city-tour-full-day-private|AED 600}} Total (Up to 6 Pax)'],
                    ['label' => 'Duration', 'value' => '8 Hours (9:00 AM to 5:00 PM)'],
                    ['label' => 'Vehicle', 'value' => 'Private Toyota Land Cruiser'],
                    ['label' => 'Add-On Tickets', 'value' => 'Burj Khalifa, Frame & Aquarium'],
                ],
                'highlights' => [
                    'Full 8-hour private Toyota Land Cruiser and English-speaking guide for up to 6 guests at {{tier_price:dubai-city-tour-full-day-private|AED 600}} flat',
                    'Unhurried exploration across Old Dubai (Dubai Creek, Gold Souk, Spice Souk) plus Modern Dubai (Marina, Palm, Atlantis, Burj Al Arab, Downtown)',
                    'Built-in lunch break with local recommendations along Dubai Creek, Marina, or Downtown Dubai',
                    'Ample time to add interior visits: Burj Khalifa 124th Floor (+{{addon_price:burj-khalifa-124|AED 169}}), Dubai Frame (+{{addon_price:dubai-frame|AED 55}}), or Dubai Aquarium (+{{addon_price:dubai-aquarium|AED 135}})',
                    'Zero hotel-loop delays: direct lobby pickup at 9:00 AM (or custom private start time) and return by 5:00 PM',
                    'Pay online or cash on pickup with 100% free 24-hour cancellation from DET-licensed operator #1430583',
                ],
                'comparison' => [
                    ['topic' => 'Full-Day Private Value', 'dunes' => '{{tier_price:dubai-city-tour-full-day-private|AED 600}} total per Land Cruiser (only AED 100/person for a family of 6)', 'others' => 'AED 950 to AED 1,800+ on third-party tour marketplaces'],
                    ['topic' => 'Pacing & Stops', 'dunes' => 'Full 8 hours allowing real walking time at Gold Souk, Creek & Downtown', 'others' => 'Rushed 4-hour drive-bys with almost no time to step out'],
                    ['topic' => 'Attraction Flexibility', 'dunes' => 'Driver waits smoothly while you visit Burj Khalifa or Dubai Frame', 'others' => 'Fixed shared coach schedule cannot wait for ticketed visits'],
                ],
                'faqs' => [
                    ['q' => 'What makes the 8-hour Full-Day Private tour ({{tier_price:dubai-city-tour-full-day-private|AED 600}}) better than the Half-Day tour?', 'a' => 'Half-Day (4 hours) covers our 17 highlights at an efficient pace. Full-Day Private (8 hours at {{tier_price:dubai-city-tour-full-day-private|AED 600}} for up to 6 guests) adds generous walking time in Old Dubai and Downtown, a relaxed lunch stop, and time to go inside Burj Khalifa or Dubai Frame without rushing.'],
                    ['q' => 'Is lunch included in the Full-Day Dubai City Tour?', 'a' => 'Chilled bottled water is included free. Lunch is flexible so you can dine where you prefer, or you can pre-add our Lunch Package (+{{addon_price:lunch-package|AED 120}}/person) during checkout.'],
                    ['q' => 'Can the driver drop us off at Dubai Mall or a restaurant at 5:00 PM instead of our hotel?', 'a' => 'Yes. Since the Land Cruiser is 100% private, we can drop you off at Dubai Mall for the evening fountains, your hotel, or any central Dubai venue.'],
                    ['q' => 'How many passengers fit in the Full-Day Private Land Cruiser?', 'a' => 'Each private Toyota Land Cruiser comfortably seats up to 6 guests (adults and children combined) for one flat {{tier_price:dubai-city-tour-full-day-private|AED 600}} rate.'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I want to book the 8-Hour Full-Day Private Dubai City Tour ({{tier_price:dubai-city-tour-full-day-private|AED 600}} per Land Cruiser up to 6 guests). Please confirm date availability.',
            ],

            'old-new-dubai' => [
                'slug' => 'old-new-dubai',
                'campaign' => 'dubai-city',
                'tour_slug' => 'dubai-city-tour',
                'preferred_tier_slug' => 'dubai-city-tour-half-day',
                'meta_title' => 'Old & Modern Dubai Sightseeing Tour | Creek, Palm & Burj',
                'meta_description' => 'See Gold Souk, Dubai Creek, Burj Khalifa, Palm Jumeirah, Burj Al Arab & Museum of the Future with hotel pickup. From {{tier_price:dubai-city-tour-half-day|AED 100}}.',
                'badge' => 'Old Heritage Creek to Futuristic Downtown in 1 Route',
                'h1' => 'Old & Modern Dubai Guided Sightseeing Tour',
                'subtitle' => 'Bridge Dubai heritage and futuristic architecture in a single smooth guided tour. Explore Dubai Creek and Gold Souk alongside Palm Jumeirah, Atlantis, Burj Al Arab, Museum of the Future, and Dubai Frame from {{tier_price:dubai-city-tour-half-day|AED 100}}/person.',
                'hero_image' => 'images/dubai-city-tour-dubai-creek-abra-boat-al-seef-wind-towers.webp',
                'hero_caption_left' => '17 Old & New Dubai Highlights With Local Guide',
                'hero_caption_right' => 'From {{tier_price:dubai-city-tour-half-day|AED 100}}/Person or Private {{tier_price:dubai-city-tour-half-day-private|AED 400}}',
                'landmarks_title' => 'Every Old & New Dubai Landmark on Our Guided Route',
                'landmarks' => $dubaiStops,
                'dress_code_note' => null,
                'quick_facts' => [
                    ['label' => 'Starting Rate', 'value' => 'From {{tier_price:dubai-city-tour-half-day|AED 100}} / Person'],
                    ['label' => 'Private Car', 'value' => '{{tier_price:dubai-city-tour-half-day-private|AED 400}} (4h) / {{tier_price:dubai-city-tour-full-day-private|AED 600}} (8h)'],
                    ['label' => 'Landmarks', 'value' => '17 Signature Photo & Walk Stops'],
                    ['label' => 'Hotel Pickup', 'value' => 'Included From All Dubai Hotels'],
                ],
                'highlights' => [
                    'Old Dubai highlights: historic Dubai Creek waterfront, traditional Gold Souk alleys, and authentic heritage commentary',
                    'Modern coastal icons: Bluewaters Island, Ain Dubai, JBR, Dubai Marina Walk, Palm Jumeirah, Atlantis The Palm & Atlantis The Royal',
                    'Architectural wonders: Burj Al Arab photo stop, Museum of the Future exterior, Dubai Frame, Boxpark & City Walk',
                    'Choose Shared Half-Day ({{tier_price:dubai-city-tour-half-day|AED 100}}/person), Private Half-Day ({{tier_price:dubai-city-tour-half-day-private|AED 400}}), or Private Full-Day ({{tier_price:dubai-city-tour-full-day-private|AED 600}})',
                    'Door-to-door AC pickup across all Dubai hotels with chilled bottled water and English-speaking guide',
                    'Rated 5.0 across 495+ verified traveler reviews with free 24-hour cancellation and cash-on-pickup option',
                ],
                'comparison' => [
                    ['topic' => 'Route Completeness', 'dunes' => 'All 17 Old & Modern Dubai sights sequenced cleanly to avoid backtracking', 'others' => 'Separate pricey tickets for Old Dubai vs New Dubai loops'],
                    ['topic' => 'Direct Operator Rate', 'dunes' => 'Starts at {{tier_price:dubai-city-tour-half-day|AED 100}}/person with zero broker fees', 'others' => 'AED 160 to AED 350+ via international booking portals'],
                    ['topic' => 'Guided Insights', 'dunes' => 'Live English-speaking local guide sharing real Dubai history & photo tips', 'others' => 'Pre-recorded bus headsets often out of sync with traffic'],
                ],
                'faqs' => [
                    ['q' => 'Does this tour include both Old Dubai (Gold Souk & Creek) and New Dubai (Palm & Marina)?', 'a' => 'Yes. Our itinerary connects modern coastal Dubai (Bluewaters, JBR, Marina, Palm Jumeirah, Atlantis, Burj Al Arab, Museum of the Future, Dubai Frame) with historic Old Dubai (Dubai Creek and Gold Souk).'],
                    ['q' => 'What time does the Half-Day sightseeing tour pick up and finish?', 'a' => 'Standard pickup starts around 9:00 AM from your Dubai hotel and returns around 1:00 PM (~4 hours), leaving your afternoon free for the beach or an Evening Desert Safari.'],
                    ['q' => 'Is this sightseeing tour suitable for kids and elderly guests?', 'a' => 'Yes. Most sightseeing is from the cool air-conditioned vehicle with short, flat photo stops and gentle walking at Dubai Creek and Gold Souk.'],
                    ['q' => 'Can we pay cash when picked up at our hotel?', 'a' => 'Yes. You can book online right now with Cash on Pickup or secure card checkout, both with free 24-hour cancellation.'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I want to book the Old & Modern Dubai Sightseeing Tour (from {{tier_price:dubai-city-tour-half-day|AED 100}}/person or Private {{tier_price:dubai-city-tour-half-day-private|AED 400}}). Please share available times.',
            ],

            'dubai-layover' => [
                'slug' => 'dubai-layover',
                'campaign' => 'dubai-city',
                'tour_slug' => 'dubai-city-tour',
                'preferred_tier_slug' => 'dubai-city-tour-half-day-private',
                'meta_title' => 'Dubai Layover & Cruise Port City Tour | 4h Private 4x4',
                'meta_description' => 'Punctual 4h Dubai City Tour from DXB Airport, Port Rashid & Dubai Harbour. Private Land Cruiser {{tier_price:dubai-city-tour-half-day-private|AED 400}} with luggage space.',
                'badge' => 'DXB Airport Layover & Cruise Port Express Tour',
                'h1' => 'Dubai Layover & Cruise Port Private City Tour',
                'subtitle' => 'Short flight stopover at DXB or cruise call at Port Rashid / Dubai Harbour? See 17 top Dubai landmarks in 4 smooth hours inside a private Toyota Land Cruiser ({{tier_price:dubai-city-tour-half-day-private|AED 400}} total up to 6 guests) with secure suitcase storage and guaranteed on-time return.',
                'hero_image' => 'images/dubai-city-tour-atlantis-the-palm-resort-waters.webp',
                'hero_caption_left' => 'Direct DXB Airport, Port Rashid & Dubai Harbour Pickup',
                'hero_caption_right' => 'Suitcase Storage & Guaranteed On-Time Return',
                'landmarks_title' => 'Maximize Your 4-Hour Transit Across 17 Dubai Icons',
                'landmarks' => $dubaiStops,
                'dress_code_note' => null,
                'quick_facts' => [
                    ['label' => 'Private 4x4 (4h)', 'value' => '{{tier_price:dubai-city-tour-half-day-private|AED 400}} Total (Up to 6 Pax)'],
                    ['label' => 'Pickup Hubs', 'value' => 'DXB, Port Rashid & Dubai Harbour'],
                    ['label' => 'Luggage Space', 'value' => 'Fits Suitcases in 4x4 Trunk'],
                    ['label' => 'Schedule', 'value' => 'Timed Strictly to Ship or Flight'],
                ],
                'highlights' => [
                    'Built for Emirates/flydubai transit passengers and Port Rashid / Dubai Harbour cruise guests on tight schedules',
                    'Flat {{tier_price:dubai-city-tour-half-day-private|AED 400}} Private Toyota Land Cruiser rate covers up to 6 guests (or {{tier_price:dubai-city-tour-full-day-private|AED 600}} for 8-hour layovers)',
                    'Keep your carry-ons and suitcases locked safely in your private 4x4 trunk while you explore',
                    'Custom pickup hour synced directly to your flight landing or cruise gangway clearance',
                    'Live WhatsApp driver name, plate number, and arrival ETA so you step straight from terminal to AC car',
                    'Guaranteed punctual return to your cruise ship terminal, DXB departure hall, or Dubai hotel',
                ],
                'comparison' => [
                    ['topic' => 'Cruise Line Shore Price', 'dunes' => '{{tier_price:dubai-city-tour-half-day-private|AED 400}} total for up to 6 guests in a private Land Cruiser', 'others' => 'Cruise desk excursions charge AED 350 to AED 600 per single guest'],
                    ['topic' => 'Luggage Handling', 'dunes' => 'Locked safely inside your private 4x4 trunk during every photo stop', 'others' => 'Shared transit buses refuse suitcases and waste locker fees'],
                    ['topic' => 'On-Time Return Guarantee', 'dunes' => 'Dedicated driver tracks your exact boarding or flight check-in cutoff', 'others' => 'Rigid fixed-hour tours misaligned with flight or ship schedules'],
                ],
                'faqs' => [
                    ['q' => 'How long should my DXB airport layover be for the 4-hour Dubai City Tour?', 'a' => 'We recommend at least a 7-hour layover between scheduled landing and next departure so you have comfortable buffer time for immigration, the 4-hour private city tour, and airport check-in.'],
                    ['q' => 'Do you pick up right outside Port Rashid and Dubai Harbour cruise terminals?', 'a' => 'Yes. Our licensed drivers pick up directly from the designated tour pickup bays at both Mina Rashid (Port Rashid) and Dubai Harbour with real-time WhatsApp coordination.'],
                    ['q' => 'Can we store our suitcases in the Land Cruiser during our transit tour?', 'a' => 'Yes. Book the Private Half-Day ({{tier_price:dubai-city-tour-half-day-private|AED 400}}) or Full-Day ({{tier_price:dubai-city-tour-full-day-private|AED 600}}) Land Cruiser and your bags stay locked safely in the trunk throughout the tour.'],
                    ['q' => 'Can you pick us up from our hotel after checkout and drop us at DXB Airport or the cruise port?', 'a' => 'Yes. On Private bookings, we gladly pick you up from your hotel with your luggage, run the city tour, and drop you directly at DXB Terminal 1/2/3 or your cruise ship terminal.'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I need a Dubai Layover / Cruise Port Private City Tour ({{tier_price:dubai-city-tour-half-day-private|AED 400}} for 4h or {{tier_price:dubai-city-tour-full-day-private|AED 600}} for 8h). Please confirm pickup from DXB / Cruise Terminal.',
            ],

            // ── Campaign 4: Abu Dhabi City Tour from Dubai ───────────────────
            'abu-dhabi' => [
                'slug' => 'abu-dhabi',
                'campaign' => 'abu-dhabi-city',
                'tour_slug' => 'abu-dhabi-city-tour-from-dubai',
                'preferred_tier_slug' => 'abu-dhabi-city-tour-private',
                'meta_title' => 'Abu Dhabi City Tour from Dubai | {{tier_price:abu-dhabi-city-tour|AED 130}} or Private {{tier_price:abu-dhabi-city-tour-private|AED 700}}',
                'meta_description' => 'Full-day Abu Dhabi City Tour from Dubai: Sheikh Zayed Grand Mosque, Emirates Palace, Corniche & Yas Island. Pay online or cash.',
                'badge' => 'Full-Day UAE Capital Tour From Dubai (DET #1430583)',
                'h1' => 'Abu Dhabi City Tour from Dubai',
                'subtitle' => 'Discover all 12 highlights of the UAE capital in a smooth 10-hour day trip from your Dubai hotel. Includes Sheikh Zayed Grand Mosque entry & guided visit, Emirates Palace, Qasr Al Watan exterior, Heritage Village, Corniche, and Yas Island from {{tier_price:abu-dhabi-city-tour|AED 130}}/person or Private Land Cruiser at {{tier_price:abu-dhabi-city-tour-private|AED 700}} (up to 6 guests).',
                'hero_image' => 'images/abu-dhabi-city-tour-hero.avif',
                'hero_caption_left' => '10-Hour Guided Day Trip From All Dubai Hotels',
                'hero_caption_right' => 'Shared {{tier_price:abu-dhabi-city-tour|AED 130}}/pp or Private {{tier_price:abu-dhabi-city-tour-private|AED 700}}',
                'landmarks_title' => 'All 12 Verified Abu Dhabi Stops Included in Your Day Trip',
                'landmarks' => $abuDhabiStops,
                'dress_code_note' => 'Sheikh Zayed Grand Mosque Dress Code: All visitors must wear loose, opaque clothing covering shoulders, arms, and ankles (no shorts or tight garments). Women must also bring a headscarf/shawl to cover hair (the mosque no longer loans free abayas; affordable abayas can be bought at Souq Al Jami before entry).',
                'quick_facts' => [
                    ['label' => 'Shared Tour', 'value' => '{{tier_price:abu-dhabi-city-tour|AED 130}} / Person (AC Coach)'],
                    ['label' => 'Private 4x4 Car', 'value' => '{{tier_price:abu-dhabi-city-tour-private|AED 700}} / Car (Up to 6 Pax)'],
                    ['label' => 'Duration', 'value' => '10 Hours (8:00 AM to 6:00 PM)'],
                    ['label' => 'Grand Mosque', 'value' => 'Visitor Access & Guided Walk'],
                ],
                'highlights' => [
                    'Full 12-stop UAE capital route: Last Exit, Aldar HQ, Sheikh Zayed Grand Mosque, Capital Gate, Etihad Towers, Emirates Palace, Qasr Al Watan exterior, Heritage Village, Corniche, Dates Market, Yas Island & Ferrari World photo stop',
                    'Choose Shared AC Tour ({{tier_price:abu-dhabi-city-tour|AED 130}}/person) or Private Toyota Land Cruiser ({{tier_price:abu-dhabi-city-tour-private|AED 700}} total for up to 6 guests)',
                    'Sheikh Zayed Grand Mosque arranged visitor access & guided walk included plus clear dress-code prep before pickup',
                    'Doorstep pickup from all Dubai hotels (Marina, JBR, Palm, Downtown, Business Bay, Bur Dubai & Deira) at 8:00 AM, returning ~6:00 PM',
                    'Optional add-ons available during booking: Louvre Abu Dhabi (+{{addon_price:louvre-abu-dhabi|AED 65}}), Qasr Al Watan interior (+{{addon_price:qasr-al-watan|AED 65}}), Emirates Palace Tea (+{{addon_price:emirates-palace-tea|AED 220}}), or Ferrari World (+{{addon_price:ferrari-world|AED 310}})',
                    'Pay online or cash on pickup with 100% free 24-hour cancellation from DET-licensed operator #1430583',
                ],
                'comparison' => [
                    ['topic' => 'Direct Operator Pricing', 'dunes' => 'Shared {{tier_price:abu-dhabi-city-tour|AED 130}}/pp or Private Land Cruiser {{tier_price:abu-dhabi-city-tour-private|AED 700}} (up to 6 guests)', 'others' => 'OTAs charge AED 180 to AED 300/pp shared and AED 1,100 to AED 1,600+ private'],
                    ['topic' => 'Grand Mosque Preparation', 'dunes' => 'Clear WhatsApp dress-code checklist & Friday prayer timing handled smoothly', 'others' => 'Zero advance guidance causing stressful entry refusals at the gate'],
                    ['topic' => 'Private Comfort Option', 'dunes' => 'Zero 90-minute hotel bus loops when choosing Private 4x4 at {{tier_price:abu-dhabi-city-tour-private|AED 700}}', 'others' => 'Overcrowded 50-seat buses spending 2 hours collecting other hotels'],
                ],
                'faqs' => [
                    ['q' => 'What is the difference between Shared ({{tier_price:abu-dhabi-city-tour|AED 130}}) and Private ({{tier_price:abu-dhabi-city-tour-private|AED 700}}) Abu Dhabi tours?', 'a' => 'The Shared Abu Dhabi City Tour ({{tier_price:abu-dhabi-city-tour|AED 130}}/person) provides air-conditioned shared transport with a licensed guide across all 12 stops. The Abu Dhabi Private Tour ({{tier_price:abu-dhabi-city-tour-private|AED 700}} flat for up to 6 guests) provides an exclusive Toyota Land Cruiser directly from your hotel with zero extra pickups and custom pacing.'],
                    ['q' => 'Are free abayas still provided at Sheikh Zayed Grand Mosque?', 'a' => 'No. The mosque discontinued free abaya loans. Women should arrive in loose, non-sheer long sleeves, full-length trousers/skirt, and a headscarf (or purchase an affordable abaya at Souq Al Jami before entering). Men must wear long trousers and covered shoulders.'],
                    ['q' => 'Can we visit Sheikh Zayed Grand Mosque on a Friday?', 'a' => 'Yes. On Fridays the mosque runs split visitor hours around Friday prayer (typically 9:00 AM to 11:30 AM and reopening around 2:30 PM to 3:00 PM). Our guide sequences the 12 stops smoothly so you never miss the mosque visit.'],
                    ['q' => 'Do we need to bring our passports for the Abu Dhabi day trip from Dubai?', 'a' => 'Please carry a passport copy (digital or printed) or Emirates ID for inter-emirate travel and mosque check-in.'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I want to book the Abu Dhabi City Tour from Dubai (Shared {{tier_price:abu-dhabi-city-tour|AED 130}}/pp or Private Land Cruiser {{tier_price:abu-dhabi-city-tour-private|AED 700}}). Please confirm available seats.',
            ],

            'grand-mosque' => [
                'slug' => 'grand-mosque',
                'campaign' => 'abu-dhabi-city',
                'tour_slug' => 'abu-dhabi-city-tour-from-dubai',
                'preferred_tier_slug' => 'abu-dhabi-city-tour',
                'meta_title' => 'Sheikh Zayed Grand Mosque Tour from Dubai | From {{tier_price:abu-dhabi-city-tour|AED 130}}',
                'meta_description' => 'Guided Sheikh Zayed Grand Mosque trip from Dubai with dress code tips, Emirates Palace & Corniche. Shared {{tier_price:abu-dhabi-city-tour|AED 130}} / Car {{tier_price:abu-dhabi-city-tour-private|AED 700}}.',
                'badge' => 'Guided Sheikh Zayed Grand Mosque Visit + 11 Capital Stops',
                'h1' => 'Sheikh Zayed Grand Mosque Tour from Dubai',
                'subtitle' => 'Step inside the iconic white marble courtyards, reflective pools, Swarovski chandelier halls, and world-record hand-knotted carpet of Sheikh Zayed Grand Mosque with seamless round-trip Dubai hotel transport from {{tier_price:abu-dhabi-city-tour|AED 130}}/person.',
                'hero_image' => 'images/abu-dhabi-city-tour-sheikh-zayed-grand-mosque-marble-courtyard.webp',
                'hero_caption_left' => 'Arranged Mosque Visitor Access & Guided Walk Included',
                'hero_caption_right' => 'Clear Dress-Code Prep Sent Before Pickup',
                'landmarks_title' => 'Sheikh Zayed Grand Mosque Plus 11 Signature Abu Dhabi Stops',
                'landmarks' => $abuDhabiStops,
                'dress_code_note' => 'Important Mosque Dress Code: Loose, opaque clothing covering wrists, shoulders, and ankles is strictly enforced for all adults. Women must cover their hair with a scarf/shawl. Men should avoid shorts and sleeveless tops. Need an abaya? Our guide stops at the underground Souq Al Jami mall right before entry.',
                'quick_facts' => [
                    ['label' => 'Shared Rate', 'value' => '{{tier_price:abu-dhabi-city-tour|AED 130}} / Person All-In'],
                    ['label' => 'Private Car', 'value' => '{{tier_price:abu-dhabi-city-tour-private|AED 700}} Total (Up to 6 Pax)'],
                    ['label' => 'Mosque Access', 'value' => 'Visitor Registration & Guided Walk'],
                    ['label' => 'Dubai Pickup', 'value' => '8:00 AM Return ~6:00 PM'],
                ],
                'highlights' => [
                    'Arranged visitor registration and unhurried guided walk inside Sheikh Zayed Grand Mosque with top photo spots',
                    'Advance WhatsApp dress-code checklist and Friday prayer schedule handling so entry is 100% stress-free',
                    'Continues past Emirates Palace, Etihad Towers, Qasr Al Watan exterior, Heritage Village, Corniche, Dates Market & Yas Island',
                    'Book Shared AC transfer ({{tier_price:abu-dhabi-city-tour|AED 130}}/person) or Private Land Cruiser ({{tier_price:abu-dhabi-city-tour-private|AED 700}} for up to 6 guests)',
                    'Chilled bottled water provided, licensed English-speaking guide, and doorstep pickup from all Dubai hotels',
                    'Pay securely online or cash on pickup with free 24-hour cancellation from DET-licensed operator #1430583',
                ],
                'comparison' => [
                    ['topic' => 'Transport Hassle', 'dunes' => 'Direct hotel pickup in Dubai straight to the Grand Mosque visitor center', 'others' => '2-hour RTA intercity bus plus local Abu Dhabi taxi transfers'],
                    ['topic' => 'Dress-Code Support', 'dunes' => 'Clear instructions sent ahead plus guided Souq Al Jami stop if needed', 'others' => 'Unprepared solo visitors turned away at security checkpoints'],
                    ['topic' => 'Total Day Value', 'dunes' => 'Grand Mosque + 11 capital landmarks from {{tier_price:abu-dhabi-city-tour|AED 130}}/person', 'others' => 'Private taxi round-trip alone costs AED 600+ with zero guide'],
                ],
                'faqs' => [
                    ['q' => 'Is Sheikh Zayed Grand Mosque entry ticket included in the {{tier_price:abu-dhabi-city-tour|AED 130}} tour?', 'a' => 'Yes. Arranged visitor entry pass registration and a guided walk through the marble courtyard, reflective pools, and main prayer hall viewing vantage are completely included.'],
                    ['q' => 'How much time do we spend inside Sheikh Zayed Grand Mosque?', 'a' => 'We allocate approximately 90 minutes to 2 hours at the Grand Mosque complex so you have ample time for guided commentary and unhurried photography.'],
                    ['q' => 'Can I still visit if I forgot a headscarf or modest outfit?', 'a' => 'Yes. While the mosque no longer provides free abaya loans, our guide leads you through the air-conditioned Souq Al Jami entrance mall where modest abayas and scarves can be bought for roughly AED 45 to AED 70.'],
                    ['q' => 'Does the tour pick up from Dubai Marina, Palm Jumeirah, Downtown, and Deira?', 'a' => 'Yes. Round-trip pickup and drop-off are included from hotels and residences across all Dubai districts.'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I want to book the Sheikh Zayed Grand Mosque Tour from Dubai (Shared {{tier_price:abu-dhabi-city-tour|AED 130}}/pp or Private {{tier_price:abu-dhabi-city-tour-private|AED 700}}). Please confirm availability.',
            ],

            'private-ad' => [
                'slug' => 'private-ad',
                'campaign' => 'abu-dhabi-city',
                'tour_slug' => 'abu-dhabi-city-tour-from-dubai',
                'preferred_tier_slug' => 'abu-dhabi-city-tour-private',
                'meta_title' => 'Private Abu Dhabi Tour from Dubai | Land Cruiser {{tier_price:abu-dhabi-city-tour-private|AED 700}}',
                'meta_description' => 'Exclusive Private Land Cruiser Abu Dhabi Tour from Dubai for up to 6 guests at {{tier_price:abu-dhabi-city-tour-private|AED 700}} flat. Custom pace, Grand Mosque & stops.',
                'badge' => 'Private Land Cruiser From Dubai ({{tier_price:abu-dhabi-city-tour-private|AED 700}} · Up to 6 Pax)',
                'h1' => 'Private Abu Dhabi Tour from Dubai',
                'subtitle' => 'Skip 90-minute shared coach pickups. Travel straight down Sheikh Zayed Road from your Dubai hotel lobby in an exclusive Toyota Land Cruiser for up to 6 guests at {{tier_price:abu-dhabi-city-tour-private|AED 700}} flat, with custom stop timing across Abu Dhabi.',
                'hero_image' => 'images/abu-dhabi-city-tour-sheikh-zayed-grand-mosque-arched-colonnade.webp',
                'hero_caption_left' => 'Exclusive Private Land Cruiser (Up to 6 Guests)',
                'hero_caption_right' => 'Direct Highway Departure, Zero Bus Loops',
                'landmarks_title' => 'All 12 Abu Dhabi Landmarks Customized to Your Group',
                'landmarks' => $abuDhabiStops,
                'dress_code_note' => 'Grand Mosque Dress Code Reminder: Loose, non-sheer clothing covering shoulders, arms, and ankles for all guests plus a headscarf for women. Your private driver-guide also provides a quick Souq Al Jami stop if anyone needs a scarf or abaya.',
                'quick_facts' => [
                    ['label' => 'Private Vehicle', 'value' => '{{tier_price:abu-dhabi-city-tour-private|AED 700}} Total (Up to 6 Pax)'],
                    ['label' => 'Per-Guest Value', 'value' => 'From AED 117/pp for 6 Guests'],
                    ['label' => 'Fleet Model', 'value' => 'Private Toyota Land Cruiser'],
                    ['label' => 'Start Time', 'value' => 'Flexible 8:00 AM to 9:30 AM'],
                ],
                'highlights' => [
                    'Flat {{tier_price:abu-dhabi-city-tour-private|AED 700}} total price for your own private Toyota Land Cruiser carrying up to 6 guests (35%+ below OTA rates)',
                    'Zero waiting for 40 strangers: depart straight from your Dubai hotel lobby to Abu Dhabi (~90 min highway drive)',
                    'Full control over pacing at Sheikh Zayed Grand Mosque, Emirates Palace, Qasr Al Watan, Corniche, Heritage Village & Dates Market',
                    'Ideal for families with kids, seniors, or couples wanting to add Louvre Abu Dhabi (+{{addon_price:louvre-abu-dhabi|AED 65}}) or Qasr Al Watan (+{{addon_price:qasr-al-watan|AED 65}})',
                    'Choose your own lunch restaurant along Abu Dhabi Corniche, Marina Mall, or Emirates Palace',
                    'Direct DET-licensed Dubai operator (#1430583) with pay-on-pickup cash option and free 24-hour cancellation',
                ],
                'comparison' => [
                    ['topic' => 'Private 4x4 Price', 'dunes' => '{{tier_price:abu-dhabi-city-tour-private|AED 700}} flat per Land Cruiser for up to 6 guests', 'others' => 'AED 1,100 to AED 1,650+ on international booking portals'],
                    ['topic' => 'Travel Time Saved', 'dunes' => 'Save up to 2 hours vs shared hotel-hopping coaches', 'others' => '90-minute morning pickup loop plus slow drop-off loop'],
                    ['topic' => 'Add-On Freedom', 'dunes' => 'Easily spend 2 hours inside Louvre or Qasr Al Watan while your driver waits', 'others' => 'Group buses cannot wait for custom museum visits'],
                ],
                'faqs' => [
                    ['q' => 'Is {{tier_price:abu-dhabi-city-tour-private|AED 700}} per person or for the entire private Land Cruiser?', 'a' => '{{tier_price:abu-dhabi-city-tour-private|AED 700}} is the flat total price for the entire private Toyota Land Cruiser carrying up to 6 guests round-trip from Dubai to Abu Dhabi and back.'],
                    ['q' => 'Can we customize the Abu Dhabi stops or skip certain stops?', 'a' => 'Yes. Because the vehicle and guide are exclusively yours, you can spend extra time at Sheikh Zayed Grand Mosque, add interior Louvre Abu Dhabi or Qasr Al Watan visits, or choose a specific lunch spot.'],
                    ['q' => 'Are child seats available for toddlers on the highway drive to Abu Dhabi?', 'a' => 'Yes. Mention your child ages in the booking notes or WhatsApp message and we install complimentary child or booster seats before pickup.'],
                    ['q' => 'Can we pay cash directly to our driver on the day of the tour?', 'a' => 'Yes. Book online with Cash on Pickup selected or pay securely by card, backed by free 24-hour cancellation.'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I want to book the Private Abu Dhabi Tour from Dubai ({{tier_price:abu-dhabi-city-tour-private|AED 700}} per Land Cruiser up to 6 guests). Please confirm availability.',
            ],

            'mosque-louvre' => [
                'slug' => 'mosque-louvre',
                'campaign' => 'abu-dhabi-city',
                'tour_slug' => 'abu-dhabi-city-tour-from-dubai',
                'preferred_tier_slug' => 'abu-dhabi-city-tour-private',
                'meta_title' => 'Abu Dhabi Mosque, Louvre & Qasr Al Watan Tour from Dubai',
                'meta_description' => 'Visit Sheikh Zayed Grand Mosque plus optional Louvre & Qasr Al Watan tickets from Dubai. Shared {{tier_price:abu-dhabi-city-tour|AED 130}} / Private {{tier_price:abu-dhabi-city-tour-private|AED 700}}.',
                'badge' => 'Cultural Capital Day Trip | Mosque, Louvre & Presidential Palace',
                'h1' => 'Abu Dhabi Grand Mosque, Louvre & Qasr Al Watan Tour',
                'subtitle' => 'Experience the cultural masterpieces of Abu Dhabi in one seamless day trip from Dubai. Visit Sheikh Zayed Grand Mosque and customize your itinerary with Louvre Abu Dhabi (+{{addon_price:louvre-abu-dhabi|AED 65}}), Qasr Al Watan (+{{addon_price:qasr-al-watan|AED 65}}), or Emirates Palace Tea (+{{addon_price:emirates-palace-tea|AED 220}}).',
                'hero_image' => 'images/abu-dhabi-city-tour-louvre-abu-dhabi-floating-dome.webp',
                'hero_caption_left' => 'Add Official Louvre (+{{addon_price:louvre-abu-dhabi|AED 65}}) & Qasr Al Watan (+{{addon_price:qasr-al-watan|AED 65}}) Tickets',
                'hero_caption_right' => 'Private Land Cruiser Recommended for Interior Visits',
                'landmarks_title' => 'Cultural Icons & Full 12-Stop Abu Dhabi Route',
                'landmarks' => $abuDhabiStops,
                'dress_code_note' => 'Cultural Visit Tip: Louvre Abu Dhabi is closed on Mondays. For guests combining Sheikh Zayed Grand Mosque with interior Louvre Abu Dhabi and Qasr Al Watan visits, our Private Land Cruiser ({{tier_price:abu-dhabi-city-tour-private|AED 700}} up to 6 guests) guarantees relaxed museum time without group bus deadlines.',
                'quick_facts' => [
                    ['label' => 'Base Tour', 'value' => 'Shared {{tier_price:abu-dhabi-city-tour|AED 130}} / Private {{tier_price:abu-dhabi-city-tour-private|AED 700}}'],
                    ['label' => 'Louvre Add-On', 'value' => '+{{addon_price:louvre-abu-dhabi|AED 65}} / Guest (Closed Mon)'],
                    ['label' => 'Qasr Al Watan', 'value' => '+{{addon_price:qasr-al-watan|AED 65}} / Guest Interior'],
                    ['label' => 'Duration', 'value' => '10 Hours Door-to-Door'],
                ],
                'highlights' => [
                    'Sheikh Zayed Grand Mosque visitor access & guided walk included on every Shared and Private departure',
                    'Add Louvre Abu Dhabi entry tickets (+{{addon_price:louvre-abu-dhabi|AED 65}}/guest) directly inside our booking calculator with zero hidden markup',
                    'Add Qasr Al Watan Presidential Palace interior entry (+{{addon_price:qasr-al-watan|AED 65}}/guest) or Emirates Palace Afternoon Tea (+{{addon_price:emirates-palace-tea|AED 220}}/guest)',
                    'Private Land Cruiser ({{tier_price:abu-dhabi-city-tour-private|AED 700}} up to 6 guests) waits comfortably while you explore each gallery at your own pace',
                    'Also passes Emirates Palace, Etihad Towers, Abu Dhabi Corniche, Heritage Village, Dates Market & Yas Island',
                    'Licensed Dubai operator (DET #1430583) with transparent itemized pricing and free 24-hour cancellation',
                ],
                'comparison' => [
                    ['topic' => 'Ticket Transparency', 'dunes' => 'Louvre (+{{addon_price:louvre-abu-dhabi|AED 65}}) & Qasr Al Watan (+{{addon_price:qasr-al-watan|AED 65}}) priced cleanly as optional add-ons', 'others' => 'Confusing combo markups hiding AED 200+ broker margins'],
                    ['topic' => 'Museum Time Flexibility', 'dunes' => 'Private Land Cruiser gives you unhurried time inside Louvre & Palace halls', 'others' => 'Rushed 45-minute shared bus stops barely enough to clear security'],
                    ['topic' => 'All-In Group Savings', 'dunes' => 'Private car ({{tier_price:abu-dhabi-city-tour-private|AED 700}}) + tickets saves families 30% to 50% vs OTA bundles', 'others' => 'Per-person combo tickets multiply fast for groups of 3 to 6'],
                ],
                'faqs' => [
                    ['q' => 'Are Louvre Abu Dhabi and Qasr Al Watan interior tickets included in the base price?', 'a' => 'Sheikh Zayed Grand Mosque and Heritage Village entry are included in the base rate. Louvre Abu Dhabi (+{{addon_price:louvre-abu-dhabi|AED 65}}/guest) and Qasr Al Watan interior (+{{addon_price:qasr-al-watan|AED 65}}/guest) can be toggled on directly in the booking form so you only pay for the museums you want to enter.'],
                    ['q' => 'Can we visit Louvre Abu Dhabi on a Monday?', 'a' => 'Louvre Abu Dhabi is closed on Mondays. On Mondays, we recommend pairing Sheikh Zayed Grand Mosque with Qasr Al Watan Presidential Palace (+{{addon_price:qasr-al-watan|AED 65}}) and Emirates Palace.'],
                    ['q' => 'Should we book Shared or Private if we want to go inside both Louvre and Qasr Al Watan?', 'a' => 'We strongly recommend the Private Land Cruiser ({{tier_price:abu-dhabi-city-tour-private|AED 700}} flat for up to 6 guests) so your driver waits on your schedule while you enjoy both interiors without rushing.'],
                    ['q' => 'Can we add Ferrari World tickets instead of museums for kids?', 'a' => 'Yes. Ferrari World general admission (+{{addon_price:ferrari-world|AED 310}}/guest) can also be added directly during booking on private Abu Dhabi itineraries.'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I want to book an Abu Dhabi Grand Mosque + Louvre / Qasr Al Watan tour from Dubai (Shared {{tier_price:abu-dhabi-city-tour|AED 130}} or Private {{tier_price:abu-dhabi-city-tour-private|AED 700}}). Please confirm tickets and timing.',
            ],

            'ad-shore-tour' => [
                'slug' => 'ad-shore-tour',
                'campaign' => 'abu-dhabi-city',
                'tour_slug' => 'abu-dhabi-city-tour-from-dubai',
                'preferred_tier_slug' => 'abu-dhabi-city-tour-private',
                'meta_title' => 'Abu Dhabi Shore Excursion from Dubai Cruise Port | Private',
                'meta_description' => 'Reliable Abu Dhabi day tour from Port Rashid, Dubai Harbour & Dubai hotels. Private Land Cruiser {{tier_price:abu-dhabi-city-tour-private|AED 700}} with on-time return.',
                'badge' => 'Port Rashid & Dubai Harbour Shore Excursion Ready',
                'h1' => 'Abu Dhabi Shore Excursion from Dubai Cruise Port',
                'subtitle' => 'Docking at Mina Rashid (Port Rashid) or Dubai Harbour? Experience Sheikh Zayed Grand Mosque and Abu Dhabi highlights in a private Toyota Land Cruiser ({{tier_price:abu-dhabi-city-tour-private|AED 700}} flat up to 6 guests) with guaranteed back-on-board return timing.',
                'hero_image' => 'images/abu-dhabi-city-tour-hero.avif',
                'hero_caption_left' => 'Direct Port Rashid, Dubai Harbour & Hotel Pickup',
                'hero_caption_right' => 'Guaranteed On-Time Ship Return + Trunk Space',
                'landmarks_title' => 'Complete 12-Stop Abu Dhabi Shore Excursion Route',
                'landmarks' => $abuDhabiStops,
                'dress_code_note' => 'Cruise Passenger Note: Please bring your ship boarding card, passport copy, and modest attire for Sheikh Zayed Grand Mosque (shoulders, arms, and ankles covered; headscarf for women). Share your all-aboard time on WhatsApp so we lock in a safe return buffer.',
                'quick_facts' => [
                    ['label' => 'Private 4x4 Car', 'value' => '{{tier_price:abu-dhabi-city-tour-private|AED 700}} Total (Up to 6 Pax)'],
                    ['label' => 'Shared Option', 'value' => '{{tier_price:abu-dhabi-city-tour|AED 130}} / Person'],
                    ['label' => 'Cruise Ports', 'value' => 'Port Rashid & Dubai Harbour'],
                    ['label' => 'Return Buffer', 'value' => 'Guaranteed Back Before Boarding'],
                ],
                'highlights' => [
                    'Direct pickup from Port Rashid (Mina Rashid) and Dubai Harbour cruise terminal gates plus all Dubai hotels',
                    'Private Toyota Land Cruiser ({{tier_price:abu-dhabi-city-tour-private|AED 700}} total up to 6 guests) beats cruise ship excursion pricing by 50%+',
                    'Depart right when you walk off the ship and return with a safe buffer before your ship all-aboard cutoff',
                    'Disembarking today? Store suitcases safely inside your private Land Cruiser trunk and drop off at DXB Airport or your hotel after the tour',
                    'Covers Sheikh Zayed Grand Mosque, Emirates Palace, Etihad Towers, Qasr Al Watan exterior, Heritage Village, Corniche & Yas Island',
                    'Live WhatsApp driver name, plate number, and terminal meeting coordinates from DET-licensed operator #1430583',
                ],
                'comparison' => [
                    ['topic' => 'Cruise Excursion Cost', 'dunes' => '{{tier_price:abu-dhabi-city-tour-private|AED 700}} total for up to 6 guests (~AED 117/person for 6)', 'others' => 'Cruise line buses charge AED 450 to AED 750+ per single passenger'],
                    ['topic' => 'Terminal Waiting Time', 'dunes' => 'Meet your private driver immediately at the terminal pickup bay', 'others' => 'Wait 45+ minutes boarding a 50-seat ship tour bus'],
                    ['topic' => 'Post-Cruise Luggage', 'dunes' => 'Suitcases ride safely in your Land Cruiser trunk with hotel or DXB drop-off', 'others' => 'Ship shore tours require separate luggage transfers'],
                ],
                'faqs' => [
                    ['q' => 'Will we make it back to Port Rashid or Dubai Harbour before our cruise ship departs?', 'a' => 'Yes. Share your ship name and exact all-aboard time when booking. On Private Land Cruiser tours ({{tier_price:abu-dhabi-city-tour-private|AED 700}}), our driver tailors departure and pacing to bring you back to the terminal at least 90 minutes before boarding cutoff.'],
                    ['q' => 'Can we do this Abu Dhabi tour on disembarkation day with our suitcases?', 'a' => 'Yes. Book the Private Land Cruiser ({{tier_price:abu-dhabi-city-tour-private|AED 700}} up to 6 guests). We pick you up with your luggage at the cruise port, tour Abu Dhabi, and drop you off at DXB Airport or your Dubai hotel.'],
                    ['q' => 'Where exactly does the driver meet us at Port Rashid or Dubai Harbour?', 'a' => 'We send your driver name, vehicle plate number, and exact terminal meeting pin on WhatsApp the evening prior and upon arrival at the designated tour pickup lane.'],
                    ['q' => 'Can we pay cash in AED when meeting the driver at the cruise terminal?', 'a' => 'Yes. Pay securely online before sailing or choose Cash on Pickup, backed by 100% free 24-hour cancellation (including full refund if your ship skips port).'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I am arriving at Dubai Cruise Port (Port Rashid / Dubai Harbour) and want to book the Abu Dhabi Shore Excursion (Private {{tier_price:abu-dhabi-city-tour-private|AED 700}} or Shared {{tier_price:abu-dhabi-city-tour|AED 130}}). Please confirm pickup.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $slug): ?array
    {
        $key = strtolower(trim($slug));
        $cfg = self::all()[$key] ?? null;

        if ($cfg === null) {
            return null;
        }

        return app(DynamicPricingTokenService::class)->resolveArray($cfg);
    }

    /**
     * @return array<int, string>
     */
    public static function slugs(): array
    {
        return array_keys(self::all());
    }
}
