<?php

namespace App\Services;

/**
 * Dedicated high-relevancy Google Ads landing page registry (/safari/{slug}).
 *
 * Every slug matches its Google Ads Display Path (<= 15 chars), serves HTTP 200 directly
 * (zero 301 redirect chain), renders live MySQL tour/tier pricing, and carries
 * `noindex, follow` with a canonical pointing to its parent organic tour URL so
 * paid search traffic achieves maximum Quality Score with zero SEO cannibalization.
 */
class AdLandingPageService
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            // ── Campaign 1: Evening & Night Desert Safari Dubai ──────────────
            'evening' => [
                'slug' => 'evening',
                'campaign' => 'evening',
                'tour_slug' => 'evening-desert-safari-dubai',
                'preferred_tier_slug' => 'evening-safari-premium',
                'meta_title' => 'Evening Desert Safari Dubai | 4x4 Red Dunes & BBQ | {{tier_price:evening-safari-classic|AED 79}}',
                'meta_description' => 'Book Evening Desert Safari Dubai from {{tier_price:evening-safari-classic|AED 79}}: 4x4 Land Cruiser pickup, Lahbab red dunes, BBQ buffet & 3 shows.',
                'badge' => 'Direct Licensed Dubai Operator (DET #1430583)',
                'h1' => 'Evening Desert Safari Dubai',
                'subtitle' => '4x4 Land Cruiser or Nissan Patrol pickup straight from your Dubai hotel lobby. Ride high red dunes in Lahbab, catch sunset photos, and enjoy a live BBQ dinner with 3 cultural shows.',
                'hero_image' => 'images/evening-desert-safari-dubai-dune-discovery-tourism.avif',
                'quick_facts' => [
                    ['label' => 'Duration', 'value' => '6 Hours (Afternoon to Night)'],
                    ['label' => 'Hotel Pickup', 'value' => '2:30 PM to 3:00 PM (4x4 Only)'],
                    ['label' => 'Return Drop-off', 'value' => '9:00 PM to 9:30 PM'],
                    ['label' => 'Payment', 'value' => 'Pay Online or Cash on Pickup'],
                ],
                'highlights' => [
                    'Door-to-door 4x4 Land Cruiser or Nissan Patrol pickup from your Dubai hotel (never a bus)',
                    'Red dune bashing in Lahbab Desert with licensed safari drivers and full safety briefing',
                    'Sunset photo stop on high dunes plus free sandboarding and short camel ride',
                    'Freshly grilled BBQ buffet dinner with vegetarian and non-vegetarian options plus soft drinks',
                    '3 live desert camp shows: Tanoura dance, fire performance, and belly dance',
                    'Classic ({{tier_price:evening-safari-classic|AED 79}}), Premium with upgraded camp and seating ({{tier_price:evening-safari-premium|AED 99}}), or Private 4x4 ({{tier_price:evening-safari-private-4x4|AED 550}})',
                ],
                'comparison' => [
                    ['topic' => 'Pickup Vehicle', 'dunes' => 'Air-conditioned 4x4 Land Cruiser or Nissan Patrol at your hotel door', 'others' => 'Crowded 30-seat bus looping hotels for 90+ minutes'],
                    ['topic' => 'Desert Location', 'dunes' => 'High red dunes at Lahbab Desert with real 4x4 dune bashing', 'others' => 'Flat beige sand close to the city with rushed stops'],
                    ['topic' => 'Pricing & Booking', 'dunes' => 'Direct operator pricing from {{tier_price:evening-safari-classic|AED 79}}, pay online or cash on pickup', 'others' => '25% to 35% reseller markups and surprise camp fees'],
                ],
                'faqs' => [
                    ['q' => 'What is the difference between Classic ({{tier_price:evening-safari-classic|AED 79}}) and Premium ({{tier_price:evening-safari-premium|AED 99}})?', 'a' => 'Classic covers shared 4x4 pickup, standard camp seating, dune bashing, BBQ dinner, and 3 shows. Premium upgrades you to an upgraded camp, upgraded seating, extended time/duration, and upgraded camp amenities.'],
                    ['q' => 'Can I book a private 4x4 car for my family or group?', 'a' => 'Yes. Select the Private 4x4 package at {{tier_price:evening-safari-private-4x4|AED 550}} per vehicle for up to 6 guests in your own dedicated Land Cruiser or Nissan Patrol.'],
                    ['q' => 'Do you pick up from my Dubai hotel, and can I pay cash?', 'a' => 'Yes. We pick up from hotels across Dubai Marina, JBR, Palm Jumeirah, Downtown, Business Bay, Al Barsha, Bur Dubai, Deira, and DXB airport hotels. You can pay securely online or pay cash directly to your driver at pickup.'],
                    ['q' => 'How fast do I get confirmation for today or tomorrow?', 'a' => 'Online bookings generate an instant e-ticket by email and WhatsApp. You can also tap WhatsApp now to confirm same-day evening seats in under 2 minutes.'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I want to book the Evening Desert Safari Dubai (Classic {{tier_price:evening-safari-classic|AED 79}} / Premium {{tier_price:evening-safari-premium|AED 99}} / Private 4x4 {{tier_price:evening-safari-private-4x4|AED 550}}). Please share available seats.',
            ],

            'red-dunes' => [
                'slug' => 'red-dunes',
                'campaign' => 'evening',
                'tour_slug' => 'evening-desert-safari-dubai',
                'preferred_tier_slug' => 'evening-safari-premium',
                'meta_title' => 'Lahbab Red Dunes Evening Safari Dubai | 4x4 Land Cruiser',
                'meta_description' => 'Authentic Lahbab High Red Dunes Evening Safari with 4x4 dune bashing, sunset stop, sandboarding & BBQ dinner.',
                'badge' => 'Authentic Lahbab High Red Dunes (Never Al Awir)',
                'h1' => 'Lahbab Red Dunes Desert Safari Dubai',
                'subtitle' => 'Skip flat, crowded city-edge sand. Travel in a licensed 4x4 Land Cruiser or Nissan Patrol straight to the tall orange-red dunes of Lahbab for real dune bashing, sunset views, and BBQ dinner.',
                'hero_image' => 'images/dubai-desert-safari-dune-bashing-dune-discovery-tourism.avif',
                'quick_facts' => [
                    ['label' => 'Location', 'value' => 'Lahbab High Red Dunes, Dubai'],
                    ['label' => 'Hotel Pickup', 'value' => '2:30 PM to 3:00 PM (4x4 Only)'],
                    ['label' => 'Return Drop-off', 'value' => '9:00 PM to 9:30 PM'],
                    ['label' => 'Cancellation', 'value' => 'Free up to 24 Hours Before'],
                ],
                'highlights' => [
                    'Guaranteed Lahbab High Red Dunes drive, famous for steep slopes and deep orange sand',
                    'Skilled DTCM-licensed desert drivers operating modern 4x4 Land Cruisers and Nissan Patrols',
                    'Dedicated sunset photo stop on the highest dune ridge with sandboarding included free',
                    'Traditional camel ride, Arabic coffee, dates, and henna at our desert camp',
                    'Open BBQ buffet dinner (veg and non-veg) with 3 live shows under the desert sky',
                    'Choose Classic ({{tier_price:evening-safari-classic|AED 79}}), Premium upgraded camp & extended time ({{tier_price:evening-safari-premium|AED 99}}), or Private 4x4 ({{tier_price:evening-safari-private-4x4|AED 550}})',
                ],
                'comparison' => [
                    ['topic' => 'Sand Quality', 'dunes' => 'Deep red-orange towering Lahbab dunes built for real dune bashing', 'others' => 'Flat beige Al Awir sand marketed with stock red-dune photos'],
                    ['topic' => 'Safety & Fleet', 'dunes' => 'Roll-cage inspected 4x4 Land Cruisers & Nissan Patrols with licensed captains', 'others' => 'Unlicensed third-party drivers and overbooked vans'],
                    ['topic' => 'Transparency', 'dunes' => 'Direct licensed operator (DET #1430583) with 495+ 5.0-rated reviews', 'others' => 'Middleman agencies adding hidden surcharges at the camp'],
                ],
                'faqs' => [
                    ['q' => 'Does this safari definitely go to Lahbab Red Dunes?', 'a' => 'Yes. Our 4x4 fleet drives directly via the E44 highway to the Lahbab High Red Dunes area, roughly 45 minutes from central Dubai hotels.'],
                    ['q' => 'Is dune bashing adjustable if we have kids or seniors?', 'a' => 'Yes. Tell your driver before entering the dunes, or book the Private 4x4 option ({{tier_price:evening-safari-private-4x4|AED 550}} for up to 6 guests) for complete control over driving intensity.'],
                    ['q' => 'What should we wear for the Red Dunes Evening Safari?', 'a' => 'Wear light, comfortable clothes and open sandals or sneakers you can shake sand out of. Between November and March, bring a light jacket for the cooler desert evening.'],
                    ['q' => 'Can I pay cash on pickup instead of using a card?', 'a' => 'Yes. Both secure online card checkout and cash on pickup are available with free 24-hour cancellation.'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I want to book the Lahbab Red Dunes Evening Desert Safari. Please confirm today or tomorrow availability.',
            ],

            'private-vip' => [
                'slug' => 'private-vip',
                'campaign' => 'evening',
                'tour_slug' => 'evening-desert-safari-dubai',
                'preferred_tier_slug' => 'evening-safari-private-4x4',
                'meta_title' => 'Private & VIP Evening Desert Safari Dubai | Exclusive 4x4',
                'meta_description' => 'Exclusive Private 4x4 Land Cruiser or Nissan Patrol Evening Safari in Dubai with VIP table, BBQ & 3 live shows.',
                'badge' => 'Private 4x4 Vehicle for Up to 6 Guests ({{tier_price:evening-safari-private-4x4|AED 550}})',
                'h1' => 'Private & VIP Evening Desert Safari Dubai',
                'subtitle' => 'Your own private 4x4 Toyota Land Cruiser or Nissan Patrol reserved strictly for your family, partner, or group. Zero sharing, custom dune bashing pace, upgraded camp seating, and direct hotel pickup.',
                'hero_image' => 'images/dubai-desert-safari-camp-dune-discovery-tourism.avif',
                'quick_facts' => [
                    ['label' => 'Private Vehicle', 'value' => '{{tier_price:evening-safari-private-4x4|AED 550}} Total (Up to 6 Guests)'],
                    ['label' => 'Fleet Model', 'value' => 'Private Land Cruiser / Nissan Patrol'],
                    ['label' => 'Pickup Timing', 'value' => 'Flexible 2:30 PM to 3:15 PM'],
                    ['label' => 'Camp Experience', 'value' => 'Upgraded Camp, Seating & Amenities'],
                ],
                'highlights' => [
                    '100% private 4x4 Land Cruiser or Nissan Patrol exclusively for up to 6 guests at {{tier_price:evening-safari-private-4x4|AED 550}} flat',
                    'Set your own dune bashing pace: thrilling red dunes, gentle family ride, or straight to camp',
                    'Direct doorstep pickup and return from your Dubai hotel lobby with zero stops for strangers',
                    'Upgraded desert camp, upgraded seating, extended duration, and upgraded amenities',
                    'Full BBQ buffet dinner (veg & non-veg), sunset photo stop, sandboarding, camel ride & 3 live shows',
                    'Optional VIP table waiter service, quad bikes, or private photography add-ons available during booking',
                ],
                'comparison' => [
                    ['topic' => 'Privacy & Comfort', 'dunes' => 'Dedicated 4x4 car solely for your family or couple (up to 6 seats)', 'others' => 'Squeezed into back seats with strangers and 45-min pickup loops'],
                    ['topic' => 'Family & Senior Safety', 'dunes' => 'Driver adapts speed to kids, seniors, or expectant guests on request', 'others' => 'Fixed aggressive driving with zero flexibility'],
                    ['topic' => 'Private Car Price', 'dunes' => '{{tier_price:evening-safari-private-4x4|AED 550}} flat per vehicle directly from DET-licensed operator #1430583', 'others' => 'AED 750 to AED 1,100+ through OTAs and hotel concierges'],
                ],
                'faqs' => [
                    ['q' => 'Is {{tier_price:evening-safari-private-4x4|AED 550}} per person or for the whole private 4x4 car?', 'a' => '{{tier_price:evening-safari-private-4x4|AED 550}} is the flat total price for the entire private 4x4 Land Cruiser or Nissan Patrol carrying up to 6 guests, including Lahbab dune bashing, upgraded camp, BBQ dinner, and live shows.'],
                    ['q' => 'Can we skip dune bashing or ask for a gentle drive for kids or grandparents?', 'a' => 'Yes. Because the vehicle is exclusively yours, your driver will adjust dune bashing intensity or drive straight to the desert camp on request.'],
                    ['q' => 'Can we add VIP table service or quad bikes to our private safari?', 'a' => 'Yes. You can add VIP seating, private dining table service, quad biking, or camel trek extensions directly in the booking form or via WhatsApp.'],
                    ['q' => 'Is hotel pickup included from Palm Jumeirah, Marina, and Downtown?', 'a' => 'Yes. Free doorstep pickup and return drop-off are included from all major Dubai hotel districts with zero extra surcharge.'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I want to book the Private 4x4 Evening Desert Safari ({{tier_price:evening-safari-private-4x4|AED 550}} per vehicle for up to 6 guests). Please check availability.',
            ],

            'evening-quad' => [
                'slug' => 'evening-quad',
                'campaign' => 'evening',
                'tour_slug' => 'desert-safari-quad-biking-dubai',
                'preferred_tier_slug' => null,
                'meta_title' => 'Evening Desert Safari with Quad Biking Dubai | From {{min_price:desert-safari-quad-biking-dubai|AED 199}}',
                'meta_description' => 'Ride open-desert ATV quad bikes on Lahbab red dunes plus 4x4 evening safari, camel ride, BBQ buffet & 3 shows.',
                'badge' => 'Open Red Dunes ATV + Full Evening BBQ Safari',
                'h1' => 'Evening Desert Safari with Quad Biking Dubai',
                'subtitle' => 'Take control of an automatic ATV quad bike across open Lahbab red dunes, then continue into our full evening desert safari with 4x4 dune bashing, camel ride, BBQ buffet dinner, and 3 live shows.',
                'hero_image' => 'images/desert-safari-quad-biking-hero.avif',
                'quick_facts' => [
                    ['label' => 'Starting Price', 'value' => 'From {{min_price:desert-safari-quad-biking-dubai|AED 199}} / Person'],
                    ['label' => 'Quad Trail', 'value' => 'Open Lahbab Red Dunes (Guided)'],
                    ['label' => 'Duration', 'value' => '6 to 7 Hours (Pickup ~2:00 PM)'],
                    ['label' => 'Gear Included', 'value' => 'Helmet, Goggles & Briefing'],
                ],
                'highlights' => [
                    'Self-drive automatic ATV quad bike session on real open Lahbab red dunes (not a tiny fenced ring)',
                    'Full safety kit included: sanitized helmet, goggles, gloves, and marshal guide',
                    '4x4 hotel pickup and drop-off from Dubai Marina, JBR, Downtown, Palm Jumeirah, Al Barsha & Deira',
                    'Continues straight into sunset dune bashing, sandboarding, and camel ride',
                    'Full BBQ dinner buffet with vegetarian and non-vegetarian dishes plus unlimited soft drinks',
                    '3 live cultural shows (Tanoura, fire show, belly dance) with zero hidden camp charges',
                ],
                'comparison' => [
                    ['topic' => 'Quad Riding Area', 'dunes' => 'Guided open-desert red dune trails with real hills and photo stops', 'others' => 'Crowded 100-meter fenced dust circle behind a camp'],
                    ['topic' => 'All-In Combo Value', 'dunes' => 'From {{min_price:desert-safari-quad-biking-dubai|AED 199}} including 4x4 pickup, quad ride, BBQ dinner & shows', 'others' => 'AED 350 to AED 600+ when bought separately at camp'],
                    ['topic' => 'Beginner Friendly', 'dunes' => 'Easy automatic thumb-throttle ATVs with step-by-step briefing', 'others' => 'Rushed handoffs on poorly maintained bikes'],
                ],
                'faqs' => [
                    ['q' => 'Do I need prior ATV riding experience to ride the quad bike?', 'a' => 'No. Our quad bikes are fully automatic and easy to handle. Your guide gives a full safety briefing and practice run before heading out onto the dunes.'],
                    ['q' => 'Is this the full Evening Desert Safari plus quad biking?', 'a' => 'Yes. Your package includes 4x4 hotel pickup, self-drive quad biking in daylight, 4x4 dune bashing, sunset stop, sandboarding, camel ride, BBQ dinner, and 3 live shows.'],
                    ['q' => 'What is the minimum age for self-drive quad biking?', 'a' => 'Riders aged 16 and above can drive adult single-seater ATVs independently. Younger riders can ride on supervised kids tracks or join family options.'],
                    ['q' => 'Can I pay cash when the 4x4 driver picks us up?', 'a' => 'Yes. Pay securely online or choose Cash on Pickup during booking with free 24-hour cancellation.'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I want to book the Evening Desert Safari with Quad Biking (from {{min_price:desert-safari-quad-biking-dubai|AED 199}}). Please share available slots.',
            ],

            'evening-buggy' => [
                'slug' => 'evening-buggy',
                'campaign' => 'evening',
                'tour_slug' => 'dune-buggy-rental-dubai',
                'preferred_tier_slug' => null,
                'meta_title' => 'Sunset Dune Buggy & Evening Safari Dubai | 1000cc Can-Am',
                'meta_description' => 'Drive a 1000cc Can-Am dune buggy at sunset on Lahbab red dunes with 4x4 pickup, gear & BBQ camp. From {{min_price:dune-buggy-rental-dubai|AED 599}}.',
                'badge' => '1000cc Can-Am Maverick X3 & Polaris Fleet',
                'h1' => 'Sunset Dune Buggy & Evening Safari Dubai',
                'subtitle' => 'Drive a high-power 1000cc Can-Am Maverick X3 or Polaris RZR across tall Lahbab red dunes during golden hour. Priced per buggy (1, 2, or 4 seats) with free 4x4 hotel pickup, safety gear, and optional BBQ camp.',
                'hero_image' => 'images/dubai-desert-safari-buggy-dune-discovery-tourism.avif',
                'quick_facts' => [
                    ['label' => 'Starting Price', 'value' => 'From {{min_price:dune-buggy-rental-dubai|AED 599}} Per Buggy'],
                    ['label' => 'Seating Options', 'value' => '1-Seater, 2-Seater & 4-Seater'],
                    ['label' => 'Hotel Transfer', 'value' => 'Free 4x4 Pickup & Drop-off'],
                    ['label' => 'Safety Specs', 'value' => 'Roll Cage, 4-Point Harness & Marshal'],
                ],
                'highlights' => [
                    'High-output 1000cc Can-Am Maverick X3 Turbo and Polaris RZR buggies maintained daily',
                    'Transparent per-buggy pricing ({{tier_price:dune-buggy-rental-dubai@classic|AED 599}} / {{tier_price:dune-buggy-rental-dubai@premium|AED 899}} / {{tier_price:dune-buggy-rental-dubai@morning-desert-safari-private|AED 1,299}}) with zero hidden transfer fees',
                    'Guided open-desert sunset route across towering Lahbab red dune crests',
                    'Full safety gear included: full-face helmet, goggles, gloves, roll cage, and bucket seats',
                    'Complimentary sandboarding stop, chilled refreshments, and desert sunset photo break',
                    'Optional Evening BBQ Camp and live shows add-on available right after your sunset drive',
                ],
                'comparison' => [
                    ['topic' => 'Hotel Transfer Fee', 'dunes' => 'Complimentary 4x4 Dubai hotel pickup and return included', 'others' => 'Hidden AED 250 to AED 350 transfer surcharge added at checkout'],
                    ['topic' => 'Per-Buggy Pricing', 'dunes' => 'Direct fleet rates from {{min_price:dune-buggy-rental-dubai|AED 599}} per buggy (save 25%+ vs brokers)', 'others' => 'AED 850 to AED 2,400+ reseller pricing'],
                    ['topic' => 'Terrain & Trail', 'dunes' => 'Wide-open Lahbab red dunes led by an experienced desert marshal', 'others' => 'Slow single-file trail on flat sand'],
                ],
                'faqs' => [
                    ['q' => 'Is the price per person or per buggy?', 'a' => 'All dune buggy packages are priced per buggy, so 2 guests can share a 2-seater or 4 guests can share a 4-seater for one flat vehicle rate and swap drivers along the route.'],
                    ['q' => 'Is hotel pickup included in the buggy price?', 'a' => 'Yes. Free round-trip 4x4 transfer from your Dubai hotel is included with zero hidden transfer fee.'],
                    ['q' => 'Can we add the Evening BBQ Dinner Camp and shows after our buggy ride?', 'a' => 'Yes. Let us know in the booking notes or on WhatsApp and we will seamlessly connect your sunset buggy drive straight into our Evening BBQ Camp.'],
                    ['q' => 'What is the minimum age to drive a dune buggy?', 'a' => 'Drivers must be at least 16 years old. Passengers aged 5+ can ride safely strapped into the 4-point harness beside an adult driver.'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I want to book a Sunset Dune Buggy in Dubai (1/2/4 seater from {{min_price:dune-buggy-rental-dubai|AED 599}}/buggy). Please confirm available times.',
            ],

            'overnight' => [
                'slug' => 'overnight',
                'campaign' => 'evening',
                'tour_slug' => 'overnight-desert-safari-dubai',
                'preferred_tier_slug' => null,
                'meta_title' => 'Overnight Desert Safari Dubai | Stargazing & Bedouin Tent',
                'meta_description' => 'Overnight Night Desert Safari Dubai: 4x4 red dunes, BBQ dinner, live shows, stargazing tent & sunrise breakfast.',
                'badge' => 'Full Evening Safari + Private Bedouin Tent & Breakfast',
                'h1' => 'Overnight & Night Desert Safari Dubai',
                'subtitle' => 'Stay after the evening crowds leave. Enjoy 4x4 Lahbab red dune bashing, BBQ dinner, and 3 live shows, then unwind around the night campfire under clear Arabian stars with a private tent and hot sunrise breakfast.',
                'hero_image' => 'images/dubai-desert-safari-camp-dune-discovery-tourism.avif',
                'quick_facts' => [
                    ['label' => 'Starting Price', 'value' => 'From {{tier_price:overnight-desert-safari-premium-2-adults|AED 798}} (2 Adults Tent)'],
                    ['label' => 'Duration', 'value' => '16 Hours (2:45 PM to 7:00 AM)'],
                    ['label' => 'Accommodation', 'value' => 'Private Bedouin Tent & Bedding'],
                    ['label' => 'Meals Included', 'value' => 'BBQ Buffet Dinner + Hot Breakfast'],
                ],
                'highlights' => [
                    'Complete Evening Desert Safari: 4x4 Lahbab red dune bashing, sunset stop, sandboarding & camel ride',
                    'Live BBQ buffet dinner, Arabic coffee, dates, henna, and 3 cultural camp performances',
                    'Quiet after-hours desert stargazing and warm campfire once day guests depart',
                    'Private Bedouin tent equipped with clean mattresses, pillows, blankets, and sleeping bags',
                    'Fresh sunrise morning breakfast (eggs, Arabic flatbread, tea, coffee, juice) plus morning views',
                    'Door-to-door 4x4 hotel pickup and next-morning drop-off by 7:00 AM (2, 4, or 6 guest tents)',
                ],
                'comparison' => [
                    ['topic' => 'Private Tent Pricing', 'dunes' => 'Transparent per-tent rates ({{tier_price:overnight-desert-safari-premium-2-adults|AED 798}} for 2 adults + 1 child)', 'others' => 'Inflated per-person glamping rates starting at AED 2,500+'],
                    ['topic' => 'Clean Facilities', 'dunes' => 'Dedicated modern washrooms, fresh linens, and 24/7 camp host', 'others' => 'Unattended basic setups with minimal amenities'],
                    ['topic' => 'Booking Flexibility', 'dunes' => 'Free 24-hour cancellation and pay online or cash on pickup', 'others' => 'Strict non-refundable OTA policies'],
                ],
                'faqs' => [
                    ['q' => 'What is included in the {{tier_price:overnight-desert-safari-premium-2-adults|AED 798}} Overnight Desert Safari package?', 'a' => '{{tier_price:overnight-desert-safari-premium-2-adults|AED 798}} covers 1 private tent for 2 adults (plus 1 child), 4x4 hotel pickup and next-day drop-off, Lahbab dune bashing, full BBQ dinner, 3 live shows, stargazing, bedding, and hot morning breakfast.'],
                    ['q' => 'Are washrooms and clean bedding provided at the overnight camp?', 'a' => 'Yes. The camp has clean separate restroom facilities, fresh mattresses, pillows, warm blankets, and staff on site throughout the night.'],
                    ['q' => 'What time do we return to our Dubai hotel the next morning?', 'a' => 'After sunrise photos and breakfast, our 4x4 departs camp around 6:00 AM and drops you at your hotel between 6:30 AM and 7:00 AM.'],
                    ['q' => 'Is overnight camping suitable for couples and families with kids?', 'a' => 'Yes. We offer 1-tent (2 adults), 2-tent (4 adults), and 3-tent (6 adults) private family packages with optional romantic setups on request.'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I want to book the Overnight Desert Safari Dubai (from {{tier_price:overnight-desert-safari-premium-2-adults|AED 798}} per tent). Please confirm tent availability.',
            ],

            'hotel-pickup' => [
                'slug' => 'hotel-pickup',
                'campaign' => 'evening',
                'tour_slug' => 'evening-desert-safari-dubai',
                'preferred_tier_slug' => 'evening-safari-premium',
                'meta_title' => 'Dubai Evening Desert Safari | Free 4x4 Hotel Pickup Today',
                'meta_description' => 'Free 4x4 pickup from Marina, JBR, Palm Jumeirah, Downtown, Deira & Al Barsha. Same-day booking, pay on pickup.',
                'badge' => 'Free 4x4 Pickup From All Dubai Hotel Zones',
                'h1' => 'Dubai Desert Safari with Free 4x4 Hotel Pickup',
                'subtitle' => 'Staying in Dubai Marina, JBR, Palm Jumeirah, Downtown, Business Bay, Al Barsha, Bur Dubai, or Deira? Our 4x4 Land Cruiser picks you up right outside your hotel lobby with live WhatsApp driver updates.',
                'hero_image' => 'images/dubai-desert-safari-tour-dune-discovery-tourism.avif',
                'quick_facts' => [
                    ['label' => 'Pickup Zones', 'value' => 'Marina, JBR, Palm, Downtown & More'],
                    ['label' => 'Same-Day Seats', 'value' => 'Available Daily Until 1:30 PM'],
                    ['label' => 'Pickup Window', 'value' => '2:30 PM to 3:00 PM at Your Lobby'],
                    ['label' => 'Payment', 'value' => 'Online Card or Cash to Driver'],
                ],
                'highlights' => [
                    'Zero hotel pickup surcharge across Dubai Marina, JBR, Bluewaters, Palm Jumeirah & Umm Suqeim',
                    'Direct lobby pickup across Downtown Dubai, Business Bay, DIFC, Al Barsha, Bur Dubai, Deira & DXB',
                    'Live WhatsApp message with your driver name, 4x4 plate number, and exact arrival ETA',
                    'Travel straight to Lahbab High Red Dunes in a cool 4x4 Land Cruiser or Nissan Patrol',
                    'Full sunset dune bashing, sandboarding, camel ride, live BBQ buffet dinner & 3 shows',
                    'Book Classic ({{tier_price:evening-safari-classic|AED 79}}), Premium upgraded camp ({{tier_price:evening-safari-premium|AED 99}}), or Private 4x4 car ({{tier_price:evening-safari-private-4x4|AED 550}} up to 6 guests)',
                ],
                'comparison' => [
                    ['topic' => 'Hotel Pickup Speed', 'dunes' => 'Direct lobby pickup in a 4x4 with live WhatsApp driver ETA', 'others' => 'Wait outside for a late shared bus with no driver contact'],
                    ['topic' => 'Same-Day Booking', 'dunes' => 'Instant WhatsApp seat confirmation for today or tomorrow', 'others' => '24-hour advance cutoff on third-party booking portals'],
                    ['topic' => 'Luggage Storage', 'dunes' => 'Checking out today? Lock luggage safely in our 4x4 trunk (Private option)', 'others' => 'No luggage allowed on shared bus pickups'],
                ],
                'faqs' => [
                    ['q' => 'Do you pick up from my specific hotel or Airbnb tower in Dubai?', 'a' => 'Yes. Enter your hotel name or tower address during booking or send your location pin on WhatsApp. Your 4x4 captain meets you directly at the lobby entrance.'],
                    ['q' => 'Can I still book a desert safari for today?', 'a' => 'Yes, subject to daily 4x4 seat availability. Book online or message our WhatsApp desk before 1:30 PM for same-day afternoon pickup.'],
                    ['q' => 'Is there any extra charge for pickup from Palm Jumeirah or Bluewaters?', 'a' => 'No. Round-trip 4x4 hotel pickup and return drop-off are 100% included across all Dubai hotel areas.'],
                    ['q' => 'Can we pay in cash (AED) when the driver picks us up?', 'a' => 'Yes. You can book online right now with Cash on Pickup selected and pay your driver directly at pickup.'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I am staying at a Dubai hotel and want to book an Evening Desert Safari with free 4x4 hotel pickup.',
            ],

            // ── Campaign 2: Morning Desert Safari Dubai ──────────────────────
            'morning' => [
                'slug' => 'morning',
                'campaign' => 'morning',
                'tour_slug' => 'morning-desert-safari-dubai',
                'preferred_tier_slug' => 'morning-safari-shared-4x4',
                'meta_title' => 'Morning Desert Safari Dubai | 4h Red Dunes & Sandboarding',
                'meta_description' => '4-hour Morning Desert Safari in Dubai red dunes with 4x4 pickup, dune bashing, sandboarding & camel ride.',
                'badge' => '4-Hour Red Dunes Adventure (Back at Hotel by 11 AM)',
                'h1' => 'Morning Desert Safari Dubai',
                'subtitle' => 'Beat the afternoon heat and keep your whole afternoon free. Enjoy 4x4 Lahbab red dune bashing, sandboarding, and a camel ride in crisp morning desert air with doorstep Dubai hotel pickup.',
                'hero_image' => 'images/dubai-desert-safar-camel-ride-dune-discovery-tourism.avif',
                'quick_facts' => [
                    ['label' => 'Shared 4x4', 'value' => '{{tier_price:morning-safari-shared-4x4|AED 140}} / Person'],
                    ['label' => 'Private 4x4', 'value' => '{{tier_price:morning-safari-private-4x4|AED 600}} / Vehicle (Up to 6 Guests)'],
                    ['label' => 'Duration', 'value' => '4 Hours (7:00 AM to 11:00 AM)'],
                    ['label' => 'Payment', 'value' => 'Pay Online or Cash on Pickup'],
                ],
                'highlights' => [
                    'Choose Shared 4x4 ({{tier_price:morning-safari-shared-4x4|AED 140}}/person) or Private 4x4 Land Cruiser / Nissan Patrol ({{tier_price:morning-safari-private-4x4|AED 600}} up to 6 guests)',
                    '25 to 30 minutes of thrilling 4x4 red dune bashing across fresh, cool Lahbab dunes',
                    'Free sandboarding down tall red dune slopes with photo stops in clear morning light',
                    'Short traditional camel ride experience with chilled bottled water and soft drinks included',
                    'Fast 4-hour schedule returning to your Dubai hotel around 11:00 AM so your afternoon stays free',
                    'Optional morning quad biking or 1000cc dune buggy upgrades available on request',
                ],
                'comparison' => [
                    ['topic' => 'Temperature & Crowds', 'dunes' => 'Cooler morning air and quieter red dunes with crisp blue-sky photos', 'others' => 'Hot midday queues and crowded sunset photo ridges'],
                    ['topic' => 'Clear Pricing', 'dunes' => 'Shared 4x4 at {{tier_price:morning-safari-shared-4x4|AED 140}}/person or Private 4x4 at {{tier_price:morning-safari-private-4x4|AED 600}}/vehicle', 'others' => 'Confusing per-person markups with hidden vehicle charges'],
                    ['topic' => 'Schedule Freedom', 'dunes' => 'Back at your hotel by 11:00 AM for Dubai Mall, beach, or flights', 'others' => 'Ties up your entire evening until 10:00 PM'],
                ],
                'faqs' => [
                    ['q' => 'What is the difference between Shared 4x4 ({{tier_price:morning-safari-shared-4x4|AED 140}}) and Private 4x4 ({{tier_price:morning-safari-private-4x4|AED 600}})?', 'a' => 'Shared 4x4 is {{tier_price:morning-safari-shared-4x4|AED 140}} per person sharing a Land Cruiser or Nissan Patrol with other guests. Private 4x4 is {{tier_price:morning-safari-private-4x4|AED 600}} flat for the whole vehicle (up to 6 guests) with flexible morning pickup time and custom driving pace.'],
                    ['q' => 'Does the Morning Desert Safari include BBQ dinner or camp shows?', 'a' => 'No. Morning Safari focuses purely on high-energy desert activities (4x4 red dune bashing, sandboarding, camel ride, and refreshments) so you are back at your hotel by 11:00 AM.'],
                    ['q' => 'Can we add quad biking or a dune buggy to the Morning Safari?', 'a' => 'Yes. You can add 30-minute or 60-minute self-drive quad biking or dune buggy sessions directly in the booking form or via WhatsApp.'],
                    ['q' => 'Is Morning Desert Safari safe for children and families?', 'a' => 'Yes. Morning temperatures are much cooler for kids, and our licensed drivers adjust dune bashing smoothly. Families with toddlers can choose the Private 4x4 option for total comfort.'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I want to book the Morning Desert Safari Dubai (Shared {{tier_price:morning-safari-shared-4x4|AED 140}}/person or Private 4x4 {{tier_price:morning-safari-private-4x4|AED 600}}/vehicle). Please confirm availability.',
            ],

            'sunrise' => [
                'slug' => 'sunrise',
                'campaign' => 'morning',
                'tour_slug' => 'morning-desert-safari-dubai',
                'preferred_tier_slug' => 'morning-safari-private-4x4',
                'meta_title' => 'Sunrise Desert Safari Dubai | Early Red Dunes 4x4 Tour',
                'meta_description' => 'Catch golden sunrise over untouched Lahbab red dunes with 4x4 dune bashing, sandboarding, camel & hotel pickup.',
                'badge' => 'Early-Morning Golden Hour Over Untouched Red Dunes',
                'h1' => 'Sunrise Desert Safari Dubai',
                'subtitle' => 'Watch the Arabian sun rise over wind-sculpted, untouched Lahbab red dunes before other tours arrive. Includes early 4x4 hotel pickup, golden-hour photography, dune bashing, sandboarding, and camel ride.',
                'hero_image' => 'images/dubai-desert-safari-tour-dune-discovery-tourism.avif',
                'quick_facts' => [
                    ['label' => 'Early Pickup', 'value' => '5:00 AM to 6:30 AM (Seasonal)'],
                    ['label' => 'Duration', 'value' => '4 Hours (Back by Mid-Morning)'],
                    ['label' => 'Shared / Private', 'value' => '{{tier_price:morning-safari-shared-4x4|AED 140}}/pp or {{tier_price:morning-safari-private-4x4|AED 600}}/Private 4x4'],
                    ['label' => 'Cancellation', 'value' => 'Free up to 24 Hours Before'],
                ],
                'highlights' => [
                    'Early 4x4 hotel pickup timed directly to Dubai seasonal sunrise for prime golden light',
                    'Untouched red sand dunes with zero tire tracks for crisp desert sunrise photography',
                    '25 to 30 minutes of 4x4 dune bashing in a modern Land Cruiser or Nissan Patrol',
                    'Free sandboarding down cool morning slopes plus short camel ride experience',
                    'Chilled water and soft drinks included with return drop-off to your hotel before midday',
                    'Book Shared 4x4 ({{tier_price:morning-safari-shared-4x4|AED 140}}/person) or Private 4x4 ({{tier_price:morning-safari-private-4x4|AED 600}}/vehicle up to 6 guests) for custom sunrise pickup',
                ],
                'comparison' => [
                    ['topic' => 'Photo Conditions', 'dunes' => 'Pristine uncrowded dunes and soft golden sunrise light', 'others' => 'Busy sunset ridges packed with dozens of tour vehicles'],
                    ['topic' => 'Weather Comfort', 'dunes' => 'Coolest part of the entire Dubai day, ideal year-round', 'others' => 'Harsh afternoon sun and humid late evenings'],
                    ['topic' => 'Flexible Timing', 'dunes' => 'Private 4x4 lets you match exact seasonal sunrise minutes', 'others' => 'Rigid group departures with long pickup delays'],
                ],
                'faqs' => [
                    ['q' => 'What time is pickup for the Sunrise Desert Safari?', 'a' => 'Pickup adjusts with seasonal sunrise times in Dubai (around 5:00 AM to 5:30 AM in summer and 6:00 AM to 6:30 AM in winter). Your exact pickup time is confirmed on WhatsApp after booking.'],
                    ['q' => 'Should we choose Shared or Private 4x4 for sunrise?', 'a' => 'Private 4x4 ({{tier_price:morning-safari-private-4x4|AED 600}} total for up to 6 guests) is our top choice for sunrise because we pick you up directly with zero stops so you reach the dune ridge before first light.'],
                    ['q' => 'Is breakfast included on the Sunrise Safari?', 'a' => 'Chilled water and soft drinks are included. You will return to your Dubai hotel in time for your hotel breakfast buffet (usually by 9:30 AM to 10:30 AM).'],
                    ['q' => 'Can we cancel for free if our plans change?', 'a' => 'Yes. Enjoy 100% free cancellation up to 24 hours before pickup, and pay online or cash on pickup.'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I want to book the Sunrise Desert Safari Dubai. Please confirm tomorrow or upcoming early pickup time.',
            ],

            'morning-quad' => [
                'slug' => 'morning-quad',
                'campaign' => 'morning',
                'tour_slug' => 'desert-safari-quad-biking-dubai',
                'preferred_tier_slug' => null,
                'meta_title' => 'Morning Quad Biking Desert Safari Dubai | Open Red Dunes',
                'meta_description' => 'Self-drive ATV quad biking on cool morning Lahbab red dunes plus 4x4 dune bashing, sandboarding & hotel pickup.',
                'badge' => 'Cool Morning Self-Drive ATV + Red Dunes 4x4',
                'h1' => 'Morning Quad Biking Desert Safari Dubai',
                'subtitle' => 'Ride an automatic self-drive quad bike across cool, fresh morning red dunes in Lahbab. Combines guided open-desert ATV riding with 4x4 hotel pickup, dune bashing, and sandboarding, back by midday.',
                'hero_image' => 'images/desert-safari-quad-biking-hero.avif',
                'quick_facts' => [
                    ['label' => 'Duration', 'value' => '4 Hours (Back by Midday)'],
                    ['label' => 'Hotel Pickup', 'value' => '7:00 AM to 7:30 AM (4x4 Included)'],
                    ['label' => 'ATV Specs', 'value' => 'Automatic 220cc to 400cc Quads'],
                    ['label' => 'Safety Gear', 'value' => 'Helmet, Goggles & Guide Included'],
                ],
                'highlights' => [
                    'Self-drive ATV quad bike adventure across open morning Lahbab red dunes before afternoon heat',
                    'Guided trail with a desert marshal leading you across real dune ridges (not a tiny fenced pen)',
                    'Includes full safety kit: helmet, goggles, gloves, and beginner-friendly control briefing',
                    'Paired with 4x4 red dune bashing, free sandboarding, short camel ride, and cold drinks',
                    'Doorstep 4x4 pickup and return to your Dubai hotel by late morning so your afternoon stays open',
                    'Direct DET-licensed operator (#1430583) with cash-on-pickup or instant online booking',
                ],
                'comparison' => [
                    ['topic' => 'Morning Riding Air', 'dunes' => 'Cool morning sand with crisp visibility and fresh tracks', 'others' => 'Hot afternoon sun and dusty high-traffic trails'],
                    ['topic' => 'Open Desert vs Ring', 'dunes' => 'True guided open-dune riding with scenic summit photo stops', 'others' => 'Short 15-minute loops inside a fenced camp yard'],
                    ['topic' => 'Transparent Pricing', 'dunes' => 'Direct operator pricing with hotel pickup & safety gear included', 'others' => 'Extra hidden fees for transfers, helmets, or goggles'],
                ],
                'faqs' => [
                    ['q' => 'Can we book a morning-only slot for Quad Biking + Safari?', 'a' => 'Yes. Choose your preferred date and note "Morning Slot (7:00 AM pickup)" in the booking form or confirm directly on WhatsApp for instant morning dispatch.'],
                    ['q' => 'Are the quad bikes easy to ride for first-timers?', 'a' => 'Yes. All quads have automatic transmissions with simple thumb-throttle controls, and our guide briefs you thoroughly before starting.'],
                    ['q' => 'Is Dubai hotel pickup included in the price?', 'a' => 'Yes. Round-trip 4x4 pickup and drop-off from Dubai Marina, JBR, Palm, Downtown, Al Barsha, Bur Dubai, and Deira hotels are included.'],
                    ['q' => 'What time will we get back to our hotel?', 'a' => 'Morning Quad Biking tours run roughly 4 hours, dropping you back at your hotel between 11:00 AM and 11:30 AM.'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I want to book the Morning Quad Biking Desert Safari Dubai (morning slot). Please share pricing and pickup time.',
            ],

            'morning-buggy' => [
                'slug' => 'morning-buggy',
                'campaign' => 'morning',
                'tour_slug' => 'dune-buggy-rental-dubai',
                'preferred_tier_slug' => null,
                'meta_title' => 'Morning Dune Buggy Dubai | 1000cc Can-Am Red Dunes Tour',
                'meta_description' => 'Drive a 1000cc Can-Am or Polaris dune buggy on fresh morning red dunes with guide, gear & pickup. From {{min_price:dune-buggy-rental-dubai|AED 599}}.',
                'badge' => 'Fresh Morning Tracks | 1000cc Can-Am Maverick X3',
                'h1' => 'Morning Dune Buggy Adventure Dubai',
                'subtitle' => 'Hit untouched morning Lahbab red dunes in a 1000cc Can-Am Maverick X3 or Polaris RZR. Cooler morning air, crisp tracks, free 4x4 hotel pickup, safety roll cage, and back at your hotel by late morning.',
                'hero_image' => 'images/dubai-desert-safari-buggy-dune-discovery-tourism.avif',
                'quick_facts' => [
                    ['label' => 'Starting Price', 'value' => 'From {{min_price:dune-buggy-rental-dubai|AED 599}} Per Buggy'],
                    ['label' => 'Fleet Models', 'value' => '1000cc Can-Am X3 & Polaris RZR'],
                    ['label' => 'Morning Pickup', 'value' => '7:00 AM to 8:00 AM (4x4 Included)'],
                    ['label' => 'Seating', 'value' => '1-Seater, 2-Seater & 4-Seater'],
                ],
                'highlights' => [
                    'High-power 1000cc Can-Am Maverick X3 Turbo and Polaris RZR buggies on untouched morning dunes',
                    'Flat per-buggy pricing ({{tier_price:dune-buggy-rental-dubai@classic|AED 599}} / {{tier_price:dune-buggy-rental-dubai@premium|AED 899}} / {{tier_price:dune-buggy-rental-dubai@morning-desert-safari-private|AED 1,299}}) so couples and groups share one rate',
                    'Complimentary 4x4 hotel pickup and return drop-off with zero hidden transfer charges',
                    'Full safety kit included: FIA-style roll cage, 4-point harness, helmet, goggles, and marshal guide',
                    'Free sandboarding break and chilled refreshments included along the open red-dune route',
                    '4-hour morning adventure returning before noon so your rest of the day stays free',
                ],
                'comparison' => [
                    ['topic' => 'Sand & Air Quality', 'dunes' => 'Fresh wind-smoothed morning red dunes and cooler engine/cabin air', 'others' => 'Heavily churned afternoon sand in peak sun heat'],
                    ['topic' => 'Transfer Included', 'dunes' => 'Free 4x4 hotel pickup & return included in every buggy package', 'others' => 'AED 300+ extra pickup fee charged separately'],
                    ['topic' => 'Direct Local Fleet', 'dunes' => 'Book direct from DET-licensed operator #1430583 with instant confirm', 'others' => 'Third-party brokers adding 25%+ commission'],
                ],
                'faqs' => [
                    ['q' => 'Can two or four people share one buggy and switch drivers?', 'a' => 'Yes. Our 2-seater and 4-seater buggies are priced per buggy, and eligible adult guests (16+) can swap driving halfway through the trail.'],
                    ['q' => 'Do you pick up from Dubai Marina, Palm Jumeirah, and Downtown in the morning?', 'a' => 'Yes. Free round-trip 4x4 pickup is included from all Dubai tourist hotel areas, departing between 7:00 AM and 8:00 AM.'],
                    ['q' => 'What is the total time from hotel pickup to return?', 'a' => 'Allow around 3.5 to 4 hours door to door, including 45 minutes transit each way, safety briefing, dune buggy ride, and sandboarding stop.'],
                    ['q' => 'Can I pay cash on pickup for a morning dune buggy?', 'a' => 'Yes. Select Online Checkout or Cash on Pickup with free 24-hour cancellation.'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I want to book a Morning Dune Buggy in Dubai (1000cc Can-Am / Polaris from {{min_price:dune-buggy-rental-dubai|AED 599}}/buggy). Please confirm morning slots.',
            ],

            'half-day' => [
                'slug' => 'half-day',
                'campaign' => 'morning',
                'tour_slug' => 'morning-desert-safari-dubai',
                'preferred_tier_slug' => 'morning-safari-private-4x4',
                'meta_title' => 'Half-Day Morning Desert Safari | Cruise Port & Layover',
                'meta_description' => 'Punctual 4-hour Morning Desert Safari from Port Rashid, Dubai Harbour, DXB & hotels. Guaranteed on-time return.',
                'badge' => '4-Hour Express Safari | Cruise Port & DXB Friendly',
                'h1' => 'Half-Day Morning Desert Safari Dubai',
                'subtitle' => 'Short on time in Dubai? Built for cruise ship passengers (Port Rashid & Dubai Harbour), DXB airport layovers, and tight hotel itineraries. Guaranteed on-time 4x4 return with luggage storage available.',
                'hero_image' => 'images/dubai-desert-safari-dune-bashing-dune-discovery-tourism.avif',
                'quick_facts' => [
                    ['label' => 'Total Time', 'value' => '4 Hours Door-to-Door'],
                    ['label' => 'Pickup Points', 'value' => 'Port Rashid, Dubai Harbour, DXB & Hotels'],
                    ['label' => 'Shared / Private', 'value' => '{{tier_price:morning-safari-shared-4x4|AED 140}}/pp or {{tier_price:morning-safari-private-4x4|AED 600}}/Private 4x4'],
                    ['label' => 'Luggage Storage', 'value' => 'Fits Safely in Private 4x4 Trunk'],
                ],
                'highlights' => [
                    'Punctual 4-hour schedule built around cruise ship boarding times and Emirates / flydubai connections',
                    'Direct 4x4 Land Cruiser or Nissan Patrol pickup from Port Rashid, Dubai Harbour, DXB area, or hotels',
                    'Full Lahbab red dune bashing (25 to 30 min), sandboarding, short camel ride, and refreshments',
                    'Private 4x4 option ({{tier_price:morning-safari-private-4x4|AED 600}} up to 6 guests) lets you pick your exact departure time and store luggage',
                    'Live WhatsApp driver dispatch with real-time ETA so you never wait around at port gates',
                    'DET-licensed Dubai operator (#1430583) rated 5.0 across 495+ verified traveler reviews',
                ],
                'comparison' => [
                    ['topic' => 'Cruise & Flight Timing', 'dunes' => 'Dedicated punctual dispatch timed strictly to your ship or flight', 'others' => 'Delayed shared buses risking missed departures'],
                    ['topic' => 'Luggage Convenience', 'dunes' => 'Spacious 4x4 Land Cruiser / Patrol trunk holds suitcases securely', 'others' => 'No luggage permitted on standard shared coaches'],
                    ['topic' => 'Shore Excursion Value', 'dunes' => 'Private 4x4 for up to 6 guests at {{tier_price:morning-safari-private-4x4|AED 600}} total vs cruise line markup', 'others' => 'Cruise ship desk excursions costing AED 450+ per single person'],
                ],
                'faqs' => [
                    ['q' => 'Do you pick up directly from Port Rashid and Dubai Harbour cruise terminals?', 'a' => 'Yes. Our 4x4 captains pick up directly from the designated cruise terminal pickup points at both Mina Rashid (Port Rashid) and Dubai Harbour with live WhatsApp coordination.'],
                    ['q' => 'Can we bring our suitcases if we have a Dubai airport layover or hotel checkout?', 'a' => 'Yes. Book the Private 4x4 package ({{tier_price:morning-safari-private-4x4|AED 600}} for up to 6 guests) and our Land Cruiser or Nissan Patrol trunk safely stores your luggage throughout the tour.'],
                    ['q' => 'How much time do I need for a DXB layover desert safari?', 'a' => 'We recommend at least a 7-hour layover between landing and your next departure so you have comfortable buffer time for immigration, the 4-hour desert tour, and airport check-in.'],
                    ['q' => 'Can we drop off at a different location (such as Dubai Mall or DXB) after the tour?', 'a' => 'Yes. On Private 4x4 bookings, we can happily drop you off at Dubai Mall, your hotel, cruise terminal, or DXB airport departure terminal.'],
                ],
                'whatsapp_prefill' => 'Hi Dunes Discovery! I need a Half-Day Morning Desert Safari (Cruise Port / DXB Layover / Tight Schedule). Please confirm private or shared 4x4 timing.',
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
