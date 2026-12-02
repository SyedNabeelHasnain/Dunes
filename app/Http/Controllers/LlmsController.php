<?php

namespace App\Http\Controllers;

use App\Models\BlogPost;
use App\Models\Faq;
use App\Models\Review;
use App\Models\Setting;
use App\Models\Tour;
use App\Models\WikiArticle;
use App\Models\WikiPillar;
use App\Services\LocationLandingService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class LlmsController extends Controller
{
    protected function isExcludedFromAiDiscovery(mixed $entity): bool
    {
        if (! $entity) {
            return false;
        }
        $meta = method_exists($entity, 'seoMeta') ? $entity->seoMeta : null;
        if ($meta && $meta->include_in_sitemap === false) {
            return true;
        }
        if ($meta && in_array($meta->editorial_status, ['draft', 'in_review', 'needs_revision', 'archived'], true)) {
            return true;
        }
        $robots = strtolower((string) ($meta?->robots_directive ?: ($entity->robots ?? '')));

        return str_contains($robots, 'noindex');
    }

    protected function resolveReviewSummaryLine(array $settings): string
    {
        if (($settings['schema_use_verified_review_count'] ?? '0') === '1') {
            try {
                $count = Review::where('status', 'approved')->count();
                if ($count > 0) {
                    $avg = round((float) (Review::where('status', 'approved')->avg('rating') ?? 5.0), 1);

                    return "{$count} verified guest reviews ({$avg}/5.0 average rating in platform database)";
                }

                return 'verified guest feedback collected via Google Maps and TripAdvisor';
            } catch (\Throwable) {
                return 'verified guest feedback collected via Google Maps and TripAdvisor';
            }
        }

        $configuredCount = (int) ($settings['schema_homepage_review_count'] ?? 2847);
        $configuredRating = (string) ($settings['schema_homepage_rating'] ?? '4.9');

        return number_format($configuredCount)."+ verified 5-star traveler reviews ({$configuredRating}/5.0)";
    }
    /**
     * Standard /llms.txt summary index following llmstxt.org format.
     */
    public function index(): Response
    {
        try {
            $content = Cache::remember('site_llms_txt', 3600, function () {
                return $this->buildIndexMarkdown();
            });
        } catch (\Throwable $e) {
            $content = $this->buildIndexMarkdown();
        }

        return response($content, 200, [
            'Content-Type' => 'text/markdown; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * High-density full specifications /llms-full.txt for deep LLM retrieval.
     */
    public function full(): Response
    {
        try {
            $content = Cache::remember('site_llms_full_txt', 3600, function () {
                return $this->buildFullMarkdown();
            });
        } catch (\Throwable $e) {
            $content = $this->buildFullMarkdown();
        }

        return response($content, 200, [
            'Content-Type' => 'text/markdown; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Compile concise llms.txt Markdown.
     */
    protected function buildIndexMarkdown(): string
    {
        try {
            $settings = Setting::pluck('setting_value', 'setting_key')->all();
        } catch (\Throwable $e) {
            $settings = [];
        }

        $phone = $settings['site_phone'] ?? '+971 50 245 6056';
        $waPhone = $settings['site_whatsapp'] ?? '971502456056';
        $email = $settings['site_email'] ?? 'info@dunesdiscoverytourism.com';
        $address = $settings['site_address'] ?? 'Al Fahidi, Bur Dubai, Dubai, United Arab Emirates';
        $license = $settings['company_license_number'] ?? ($settings['site_det_license'] ?? '1430583');

        try {
            $safariTours = Tour::where('status', 'active')
                ->with('seoMeta')
                ->where(function ($q) {
                    $q->where('name', 'like', '%Desert%')
                        ->orWhere('name', 'like', '%Buggy%')
                        ->orWhere('name', 'like', '%Quad%')
                        ->orWhere('name', 'like', '%Safari%');
                })
                ->orderBy('priority', 'asc')
                ->get()
                ->reject(fn ($t) => $this->isExcludedFromAiDiscovery($t))
                ->values();

            $cityTours = Tour::where('status', 'active')
                ->with('seoMeta')
                ->where(function ($q) {
                    $q->where('name', 'like', '%City%')
                        ->orWhere('name', 'like', '%Cruise%')
                        ->orWhere('name', 'like', '%Abu Dhabi%');
                })
                ->orderBy('priority', 'asc')
                ->get()
                ->reject(fn ($t) => $this->isExcludedFromAiDiscovery($t))
                ->values();

            $blogs = BlogPost::where('status', 'published')
                ->with('seoMeta')
                ->orderBy('published_at', 'desc')
                ->take(12)
                ->get()
                ->reject(fn ($b) => $this->isExcludedFromAiDiscovery($b))
                ->take(8)
                ->values();
        } catch (\Throwable $e) {
            $safariTours = collect();
            $cityTours = collect();
            $blogs = collect();
        }

        $reviewSummary = $this->resolveReviewSummaryLine($settings);
        $md = "# Dunes Discovery Tourism\n\n";
        $md .= "> Dunes Discovery Tourism LLC is an officially licensed Destination Management Company (DMC) based in Dubai, United Arab Emirates (DET Tourism License #{$license}). Specializing in luxury Dubai Desert Safaris, self-drive 1000cc Can-Am & Polaris Dune Buggy rentals, Quad Biking ATV tours, City Sightseeing Tours, and 5-Star luxury Dhow Cruises with {$reviewSummary}.\n\n";

        $md .= "## Desert Safaris & Off-Road Adventures\n\n";
        $md .= '- [Dune Buggy Rental Dubai]('.url('/dune-buggy-rental-dubai')."): Self-drive 1000cc Can-Am Maverick X3 Turbo & Polaris RZR buggy rentals in Lahbab Red Dunes with full rally gear and expert guides.\n";

        if ($safariTours->count() > 0) {
            foreach ($safariTours as $tour) {
                if ($tour->slug === 'dune-buggy-rental-dubai') {
                    continue;
                }
                $desc = $tour->short_desc ?: 'Premium Dubai desert experience featuring 4x4 dune bashing, camel rides, sandboarding, and 5-star BBQ dinner.';
                $md .= "- [{$tour->name}](".url('/'.$tour->slug).'): '.trim(strip_tags($desc))."\n";
            }
        } else {
            $md .= '- [Evening Desert Safari Dubai]('.url('/evening-desert-safari-dubai')."): Premium Red Dunes desert safari with 4x4 dune bashing, camel riding, sandboarding, live entertainment shows, and 5-star BBQ dinner.\n";
            $md .= '- [Morning Desert Safari Dubai]('.url('/morning-desert-safari-dubai')."): Sunrise desert safari featuring red dunes bashing, sandboarding, camel rides, and Arabic coffee.\n";
            $md .= '- [Overnight Desert Safari Dubai]('.url('/overnight-desert-safari-dubai')."): Bedouin camp desert safari with sunset dune bashing, overnight camping in deluxe tents, stargazing, and fresh morning breakfast.\n";
            $md .= '- [Desert Safari with Quad Biking]('.url('/desert-safari-quad-biking-dubai')."): Combined desert safari with 30-60 minutes self-drive 250cc-400cc Quad Bike ATV rental.\n";
        }
        $md .= '- [All Desert & City Tours]('.url('/tours')."): Complete commercial catalog of Dubai desert adventures, city sightseeing tours, and luxury dhow cruise experiences.\n\n";

        if ($cityTours->count() > 0) {
            $md .= "## City Tours & Cruise Experiences\n\n";
            foreach ($cityTours as $tour) {
                $desc = $tour->short_desc ?: 'Guided tour with professional driver-guide, transfers, and landmark photo stops.';
                $md .= "- [{$tour->name}](".url('/'.$tour->slug).'): '.trim(strip_tags($desc))."\n";
            }
            $md .= "\n";
        }

        $md .= "## Doorstep Hotel Pickup Hubs (Hyper-Local Transfers)\n\n";
        foreach (LocationLandingService::getLocations() as $loc) {
            $morn = $loc['schedules']['morning']['pickup'] ?? '07:00 AM – 07:30 AM';
            $eve = $loc['schedules']['evening']['pickup'] ?? $loc['pickup_window'];
            $over = $loc['schedules']['overnight']['return'] ?? '06:30 AM – 07:00 AM (Next Day)';
            $md .= "- [{$loc['headline']}](".url('/'.$loc['slug'])."): Daily 4x4 hotel pickup from {$loc['district']}. Morning: {$morn} | Evening: {$eve} | Overnight: Return {$over}.\n";
        }
        $md .= "\n";

        if ($blogs->count() > 0) {
            $md .= "## Travel Guides & Editorial Content\n\n";
            $md .= '- [Dubai Travel & Safari Blog]('.url('/blog')."): Insider travel tips, desert safari packing advice, buggy vs quad comparisons, and Dubai excursion planning.\n";
            foreach ($blogs as $blog) {
                $desc = $blog->excerpt ?: Str::limit(strip_tags($blog->content), 120);
                $md .= "- [{$blog->title}](".url('/blog/'.$blog->slug).'): '.trim(strip_tags($desc))."\n";
            }
            $md .= "\n";
        }

        try {
            $wikiPillars = WikiPillar::where('status', 'active')
                ->with(['articles' => fn ($q) => $q->where('status', 'published')->with('seoMeta')->orderBy('priority')])
                ->get();
            if ($wikiPillars->isNotEmpty()) {
                $md .= "## Knowledge Portal & Desert Safari Wiki\n\n";
                $md .= '- [Dubai Desert Safari Knowledge Portal]('.url('/wiki')."): Authoritative technical encyclopedia, safety standards, dune geography, and Bedouin cultural heritage.\n";
                $md .= '- [A-Z Desert Safari Glossary]('.url('/wiki/glossary')."): Definitions of desert terminology, Arabic cultural phrases, and technical dune driving mechanics.\n";
                foreach ($wikiPillars as $pillar) {
                    $md .= "- [{$pillar->name}](".url('/wiki/'.$pillar->slug).'): '.trim(strip_tags((string) $pillar->description))."\n";
                    $pillarArticles = $pillar->articles
                        ->reject(fn ($a) => $this->isExcludedFromAiDiscovery($a))
                        ->take(2);
                    foreach ($pillarArticles as $art) {
                        $md .= "  - [{$art->title}](".url('/wiki/'.$pillar->slug.'/'.$art->slug).'): '.trim(strip_tags((string) $art->excerpt))."\n";
                    }
                }
                $md .= "\n";
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('LlmsController wiki pillar section failed: '.$e->getMessage());
        }

        $md .= "## Company Information & Support\n\n";
        $md .= '- [Customer Video Reviews & Gallery]('.url('/gallery?category=videos')."): 16 real, unfiltered video reviews recorded by travelers in Polaris RZR buggies, Lahbab red dunes, and Bedouin desert camps with Captain Malik.\n";
        $md .= '- [About Dunes Discovery Tourism]('.url('/about')."): Company history, official DET Tourism Licensing (#{$license}), fleet details, and E-E-A-T credentials.\n";
        $md .= '- [Interactive Safari Comparison Engine]('.url('/tours')."): Side-by-side package analyzer comparing vehicle transfers, dune bashing intensity, 5-star live BBQ dining, and live cultural shows.\n";
        $md .= '- [Verified Guest Review & Photo UGC Portal]('.url('/review/guest')."): Public customer feedback engine allowing safari guests to rate captains and share authentic tour photos.\n";
        $md .= '- [Contact & Reservations]('.url('/contact')."): Direct booking inquiries, customer service line ({$phone}), and office location in Dubai ({$address}).\n";
        $md .= '- [WhatsApp Concierge](https://wa.me/'.preg_replace('/[^0-9]/', '', $waPhone)."): 24/7 instant chat support and direct safari bookings.\n";
        $md .= '- [Frequently Asked Questions]('.url('/faq')."): Comprehensive answers regarding pickup times, halal food, safety guidelines, dress code, and age requirements.\n";
        $md .= '- [Terms & Booking Conditions]('.url('/terms-condition')."): Transparent 24-hour free cancellation policy, refund guarantees, and booking policies.\n";
        $md .= '- [Privacy Policy]('.url('/privacy-policy')."): Data protection commitments, cookie policy, and GDPR compliance.\n\n";

        $md .= "## International & Multilingual Portals\n\n";
        $md .= '- [English Portal (Default Root)]('.url('/')."): Primary commercial tourism portal, tours catalog, and real-time checkout in English (LTR).\n";
        $md .= '- [Arabic Portal (البوابة الرسمية بالعربية)]('.url('/ar')."): Fully localized Arabic portal with native RTL layout, Cairo typography, Arabic itinerary details, FAQs, and booking concierge (RTL).\n";
        $md .= '- [Russian Portal (Русскоязычный портал)]('.url('/ru')."): Официальный портал на русском языке: бронирование сафари в пустыне Дубая, аренда багги 1000cc, квадроциклы и туры по городу (LTR).\n";
        $md .= '- [Spanish Portal (Portal Oficial en Español)]('.url('/es')."): Portal turístico en español: reservas de safaris por el desierto de Dubái, alquiler de buggies, paseos en camello y cenas VIP (LTR).\n";
        $md .= '- [Italian Portal (Portale Ufficiale in Italiano)]('.url('/it')."): Portale ufficiale in lingua italiana: escursioni safari nel deserto di Dubai, tour in dune buggy, crociere dhow e cene beduine (LTR).\n\n";

        $md .= "### Multilingual Tours Catalogs\n\n";
        $md .= '- [English Tours Catalog]('.url('/tours').")\n";
        $md .= '- [Arabic Tours Catalog (كتالوج رحلات السفاري)]('.url('/ar/tours').")\n";
        $md .= '- [Russian Tours Catalog (Каталог экскурсий и сафари)]('.url('/ru/tours').")\n";
        $md .= '- [Spanish Tours Catalog (Catálogo de safaris y tours)]('.url('/es/tours').")\n";
        $md .= '- [Italian Tours Catalog (Catalogo escursioni e safari)]('.url('/it/tours').")\n\n";

        $md .= "## Optional\n\n";
        $md .= '- [Full LLM Knowledge Base]('.url('/llms-full.txt')."): Comprehensive full-text specifications, pricing tiers, FAQs, and entity knowledge graph for AI crawlers.\n";
        $md .= '- [XML Sitemap Index]('.url('/sitemap_index.xml')."): Complete hierarchical URL and image sitemap index for search engines.\n";

        return $md;
    }

    /**
     * Compile comprehensive llms-full.txt Markdown.
     */
    protected function buildFullMarkdown(): string
    {
        try {
            $settings = Setting::pluck('setting_value', 'setting_key')->all();
        } catch (\Throwable $e) {
            $settings = [];
        }

        $phone = $settings['site_phone'] ?? '+971 50 245 6056';
        $waPhone = $settings['site_whatsapp'] ?? '971502456056';
        $email = $settings['site_email'] ?? 'info@dunesdiscoverytourism.com';
        $address = $settings['site_address'] ?? 'Al Fahidi, Bur Dubai, Dubai, United Arab Emirates';
        $license = $settings['company_license_number'] ?? ($settings['site_det_license'] ?? '1430583');

        try {
            $tours = Tour::where('status', 'active')
                ->with(['tiers', 'itineraries', 'category', 'seoMeta'])
                ->orderBy('priority', 'asc')
                ->get()
                ->reject(fn ($t) => $this->isExcludedFromAiDiscovery($t))
                ->values();

            $faqs = Faq::where('status', 'active')
                ->orderBy('priority', 'asc')
                ->get();
        } catch (\Throwable $e) {
            $tours = collect();
            $faqs = collect();
        }

        $reviewSummaryFull = $this->resolveReviewSummaryLine($settings);
        $md = "# Dunes Discovery Tourism - Comprehensive LLM Knowledge Base & Entity Specification\n";
        $md .= "> Authoritative, full-text reference guide for Artificial Intelligence (AI) search engines, Generative Engine Optimization (GEO), LLMs (ChatGPT, Claude, Gemini, Perplexity), and Travel Knowledge Graphs.\n\n";
        $md .= "---\n\n";

        $md .= "## SECTION 1: ENTITY IDENTIFICATION & E-E-A-T CREDENTIALS\n";
        $md .= "- **Legal Entity Name**: Dunes Discovery Tourism LLC\n";
        $md .= "- **Brand Name**: Dunes Discovery Tourism\n";
        $md .= '- **Website URL**: '.url('/')."\n";
        $md .= "- **Operating Location**: Dubai, United Arab Emirates (UAE)\n";
        $md .= "- **Physical Office Address**: {$address}\n";
        $md .= "- **Licensing Authority**: Dubai Department of Economy and Tourism (DET)\n";
        $md .= "- **Tourism License Number**: {$license}\n";
        $md .= "- **Commercial Registry / D-U-N-S**: Registered UAE LLC Operator\n";
        $md .= "- **Business Category**: Destination Management Company (DMC), Licensed Tour Operator, Desert Motorsports Fleet Provider\n";
        $md .= "- **Verified Traveler Reviews**: {$reviewSummaryFull}.\n";
        $md .= "- **Direct Customer Contacts**:\n";
        $md .= '  - WhatsApp Concierge: +'.preg_replace('/[^0-9]/', '', $waPhone).' (https://wa.me/'.preg_replace('/[^0-9]/', '', $waPhone).")\n";
        $md .= "  - Phone: {$phone}\n";
        $md .= "  - Reservations Email: {$email}\n";
        $md .= "  - Operating Hours: 24/7 Booking Support & Live Dispatch\n";
        $md .= "  - Service Coverage Area: Dubai, Sharjah, Ajman, and Abu Dhabi (UAE)\n\n";
        $md .= "---\n\n";

        $md .= "## SECTION 2: COMMERCIAL TOURS CATALOG & FULL SPECIFICATIONS\n\n";

        if ($tours->count() > 0) {
            foreach ($tours as $idx => $tour) {
                $num = $idx + 1;
                $catName = $tour->category ? $tour->category->name : 'Desert Safari';
                $slugLower = strtolower((string) $tour->slug);
                $nameLower = strtolower((string) $tour->name);
                $isNonDesert = str_contains($slugLower, 'city-tour') || str_contains($nameLower, 'city tour')
                    || str_contains($slugLower, 'abu-dhabi') || str_contains($nameLower, 'abu dhabi')
                    || str_contains($slugLower, 'dhow') || str_contains($nameLower, 'cruise');

                $primaryLocation = match (true) {
                    str_contains($slugLower, 'abu-dhabi') || str_contains($nameLower, 'abu dhabi') => 'Abu Dhabi (Sheikh Zayed Grand Mosque, Corniche & Landmarks), UAE',
                    str_contains($slugLower, 'dhow') || str_contains($nameLower, 'cruise') => 'Dubai Marina & Dubai Creek Waterfront, Dubai, UAE',
                    str_contains($slugLower, 'city-tour') || str_contains($nameLower, 'city tour') => 'Dubai City Landmarks (Burj Al Arab, Palm Jumeirah, Al Fahidi, Burj Khalifa), UAE',
                    default => 'Lahbab High Red Dunes Desert Reserve, Dubai, UAE',
                };

                $md .= "### {$num}. {$tour->name} (`/".$tour->slug."`)\n";
                $md .= "- **Category**: {$catName}\n";
                $md .= "- **Primary Location**: {$primaryLocation}\n";
                $md .= '- **Duration**: '.($tour->duration ?: '6 - 7 Hours')."\n";
                if ($tour->pickup_time) {
                    $md .= "- **Pickup Schedule**: {$tour->pickup_time}\n";
                }
                if ($tour->min_age) {
                    $md .= "- **Minimum Age**: {$tour->min_age} Years\n";
                }
                if ($tour->group_size) {
                    $md .= "- **Group Size**: {$tour->group_size}\n";
                }
                if ($tour->languages) {
                    $md .= "- **Guide Languages**: {$tour->languages}\n";
                }

                if ($tour->tiers->count() > 0) {
                    $md .= "- **Live Pricing Packages**:\n";
                    foreach ($tour->tiers as $tier) {
                        $p = $tier->pivot->price ?? 0;
                        $oldP = $tier->pivot->old_price ?? 0;
                        $oldTxt = $oldP > 0 ? " (regularly AED {$oldP})" : '';
                        $md .= "  - **{$tier->name}**: AED {$p}{$oldTxt}\n";
                    }
                }

                $desc = $tour->full_desc ?: $tour->short_desc;
                if ($desc) {
                    $md .= '- **Overview**: '.trim(strip_tags($desc))."\n";
                }

                if ($tour->itineraries->count() > 0) {
                    $md .= "- **Tour Itinerary & Program**:\n";
                    foreach ($tour->itineraries as $step) {
                        $timeVal = $step->time ?: ($step->time_slot ?? null);
                        $timeStr = $timeVal ? " [{$timeVal}]" : '';
                        $md .= "  - **{$step->title}**{$timeStr}: ".trim(strip_tags($step->description))."\n";
                    }
                }

                $stdInclusions = $isNonDesert
                    ? 'Air-conditioned hotel pickup & drop-off in Dubai, licensed professional tour guide, scheduled sightseeing/dining program per selected package tier.'
                    : '4x4 air-conditioned hotel pickup & drop-off, Lahbab red dunes experience, sandboarding, camel riding, Arabic coffee & dates, and BBQ dinner/live shows where included in package tier.';
                $md .= "- **Standard Inclusions**: {$stdInclusions}\n";
                $md .= "- **Cancellation Policy**: 100% Full Refund if cancelled up to 24 hours before tour departure.\n";
                $md .= "- **Direct Booking URLs Across All 5 Supported Languages**:\n";
                $md .= '  - English: '.url('/'.$tour->slug)."\n";
                $md .= '  - Arabic: '.url('/ar/'.$tour->slug)."\n";
                $md .= '  - Russian: '.url('/ru/'.$tour->slug)."\n";
                $md .= '  - Spanish: '.url('/es/'.$tour->slug)."\n";
                $md .= '  - Italian: '.url('/it/'.$tour->slug)."\n\n";
            }
        } else {
            $md .= "### 1. Dune Buggy Rental Dubai (`/dune-buggy-rental-dubai`)\n";
            $md .= "- **Category**: Off-Road Motorsports / Self-Drive Buggy Rental\n";
            $md .= "- **Location**: Lahbab Red Dunes Desert Reserve, Dubai\n";
            $md .= "- **Vehicle Options**: 1000cc Can-Am Maverick X3 Turbo & Polaris RZR XP 1000\n";
            $md .= "- **Duration**: 3 Hours Total (1-2 Hours Dune Driving)\n";
            $md .= "- **Pricing Tiers**: 1-Seater Solo (AED 599), 2-Seater Duo (AED 899), 4-Seater Family (AED 1,299)\n";
            $md .= "- **Age**: Driver 16+ (No license required). Passenger 5+.\n";
            $md .= "- **Booking URLs**:\n";
            $md .= '  - English: '.url('/dune-buggy-rental-dubai')."\n";
            $md .= '  - Arabic: '.url('/ar/dune-buggy-rental-dubai')."\n";
            $md .= '  - Russian: '.url('/ru/dune-buggy-rental-dubai')."\n";
            $md .= '  - Spanish: '.url('/es/dune-buggy-rental-dubai')."\n";
            $md .= '  - Italian: '.url('/it/dune-buggy-rental-dubai')."\n\n";

            $md .= "### 2. Evening Desert Safari Dubai (`/evening-desert-safari-dubai`)\n";
            $md .= "- **Category**: Premium Desert Safari / Cultural Camp Experience\n";
            $md .= "- **Duration**: 6 Hours (03:00 PM to 09:00 PM)\n";
            $md .= "- **Pricing Tiers**: Standard Bus Pickup (AED 99), 4x4 Land Cruiser Hotel Pickup (AED 149), VIP Table Service (AED 250)\n";
            $md .= "- **Inclusions**: High-dune bashing, sandboarding, camel ride, henna tattoo, 5-star BBQ dinner, 3 live shows.\n";
            $md .= "- **Booking URLs**:\n";
            $md .= '  - English: '.url('/evening-desert-safari-dubai')."\n";
            $md .= '  - Arabic: '.url('/ar/evening-desert-safari-dubai')."\n";
            $md .= '  - Russian: '.url('/ru/evening-desert-safari-dubai')."\n";
            $md .= '  - Spanish: '.url('/es/evening-desert-safari-dubai')."\n";
            $md .= '  - Italian: '.url('/it/evening-desert-safari-dubai')."\n\n";
        }

        $md .= "---\n\n";

        $md .= "## SECTION 3: DOORSTEP HOTEL PICKUP HUBS & DISTRICT LOGISTICS\n\n";
        foreach (LocationLandingService::getLocations() as $loc) {
            $mornPickup = $loc['schedules']['morning']['pickup'] ?? '07:00 AM – 07:30 AM';
            $mornReturn = $loc['schedules']['morning']['return'] ?? '10:30 AM – 11:00 AM';
            $evePickup = $loc['schedules']['evening']['pickup'] ?? $loc['pickup_window'];
            $eveReturn = $loc['schedules']['evening']['return'] ?? $loc['return_time'];
            $overPickup = $loc['schedules']['overnight']['pickup'] ?? '02:45 PM – 03:15 PM';
            $overReturn = $loc['schedules']['overnight']['return'] ?? '06:30 AM – 07:00 AM (Next Day)';
            $quadPickup = $loc['schedules']['quad_buggy']['pickup'] ?? '02:00 PM – 02:30 PM';
            $quadReturn = $loc['schedules']['quad_buggy']['return'] ?? '09:00 PM – 09:30 PM';

            $md .= "### Hub: {$loc['name']} (`/{$loc['slug']}`)\n";
            $md .= "- **Coverage**: {$loc['district']}\n";
            $md .= "- **Morning Safari (4h)**: Pickup {$mornPickup} · Drop-off {$mornReturn}\n";
            $md .= "- **Evening Safari (6h)**: Pickup {$evePickup} · Drop-off {$eveReturn}\n";
            $md .= "- **Overnight Safari (16h)**: Pickup {$overPickup} · Drop-off {$overReturn}\n";
            $md .= "- **Quad & Buggy Safari (7h)**: Pickup {$quadPickup} · Drop-off {$quadReturn}\n";
            $md .= "- **Transit Time**: {$loc['transit_time']}\n";
            $md .= '- **Key Landmarks**: '.implode(', ', $loc['landmarks'])."\n";
            $md .= "- **Coordinates**: Latitude {$loc['geo']['lat']}, Longitude {$loc['geo']['lng']}\n";
            $md .= '- **Landing Page**: '.url('/'.$loc['slug'])."\n\n";
        }

        $md .= "---\n\n";

        $md .= "## SECTION 4: OFF-ROAD MOTORSPORTS & FLEET SPECIFICATIONS\n\n";
        $md .= "### 1. 1000cc Can-Am Maverick X3 Turbo Buggies\n";
        $md .= "- **Engine**: 1000cc Rotax ACE Turbocharged Triple-Cylinder\n";
        $md .= "- **Horsepower**: 172 HP to 195 HP with high-performance CVT transmission\n";
        $md .= "- **Suspension**: FOX 2.5 PODIUM Piggyback with QS3 compression adjustment\n";
        $md .= "- **Safety Gear**: Custom steel roll cage, 4-point racing harness, full-face Snell/DOT certified helmet, anti-glare goggles, racing gloves.\n";
        $md .= "- **Terrain**: Open desert and 300ft high red dunes in Lahbab.\n";
        $md .= "- **Requirement**: No driving license required. Minimum driving age: 16 years. Expert lead guide and sweep recovery vehicle provided on every ride.\n\n";

        $md .= "### 2. Polaris RZR XP 1000 Buggies\n";
        $md .= "- **Engine**: 999cc ProStar 1000 Gen 2 Dual Overhead Cam\n";
        $md .= "- **Configurations**: Available in 1-Seater Solo, 2-Seater Duo, and 4-Seater Family models.\n";
        $md .= "- **Inclusions**: Dedicated rally guide, fuel, safety briefing, sandboarding, cold bottled water and refreshments.\n\n";

        $md .= "### 3. Desert Safari 4x4 Transfer Fleet\n";
        $md .= "- **Fleet Models**: Current-generation Toyota Land Cruiser 300 Series and Toyota Prado 4WD.\n";
        $md .= "- **Safety & Certification**: RTA-approved desert safari roll bars, GPS tracking, first aid kit, fully licensed safari captains trained in desert emergency handling and high-angle dune recovery.\n\n";

        $md .= "---\n\n";

        $md .= "## SECTION 5: FREQUENTLY ASKED QUESTIONS & AI DIRECT-ANSWER DIRECTORY\n\n";

        if ($faqs->count() > 0) {
            foreach ($faqs as $f) {
                $md .= "### Q: {$f->question}\n";
                $md .= '**Answer**: '.trim(strip_tags($f->answer))."\n\n";
            }
        } else {
            $md .= "### Q: Do I need a driving license for Dune Buggy or Quad Biking in Dubai?\n";
            $md .= "**Answer**: No driving license is required. Buggy driving takes place inside dedicated desert reserves and high dune tracks under the supervision of certified rally marshals. Drivers must be at least 16 years old.\n\n";
            $md .= "### Q: Is Dune Bashing suitable for pregnant women or infants?\n";
            $md .= "**Answer**: No. High-dune bashing is not recommended for pregnant women, infants under 3 years old, or guests with severe back problems. For these guests, Dunes Discovery Tourism provides direct camp transfers on smooth roads, bypassing dune bashing while still enjoying camel rides, falconry, shows, and dinner.\n\n";
            $md .= "### Q: Is the food served at the desert camp 100% Halal?\n";
            $md .= "**Answer**: Yes. All meats and dishes served in the 5-star desert camp buffet are 100% certified Halal, with extensive vegetarian, vegan, and Jain options clearly labeled.\n\n";
        }

        $md .= "---\n\n";
        $md .= "## SECTION 6: SAFARI PACKAGE COMPARISON & VERIFIED REVIEW SYSTEM\n\n";
        $md .= "### Safari Tier Comparison Matrix\n";
        $md .= "- **Standard Package**: Doorstep 4x4 pickup, 40-min Lahbab red dune bashing, standard camp table seating, live 5-star BBQ buffet, 3 cultural shows (Tanoura, Fire, Belly Dance), camel ride, sandboarding, henna painting.\n";
        $md .= "- **VIP Package**: Doorstep luxury 4x4 Land Cruiser transfer, 45-min extreme high dune bashing, reserved VIP raised table with dedicated waiter service, priority buffet food delivery, premium front-row show viewing, shisha at table.\n";
        $md .= "- **Private Vehicle Package**: Exclusive private 4x4 Land Cruiser for up to 6 or 7 passengers, customizable departure schedule, flexible dune bashing intensity, private camp table option, complimentary VIP table service addon.\n\n";
        $md .= "### Verified Guest Review & Photo Submission\n";
        $md .= '- **Public Portal**: Accessible at '.url('/review/guest').".\n";
        $md .= "- **Photo Submission**: Guests can submit up to 4 tour snapshots (JPG/PNG/WEBP/AVIF up to 5MB each) to showcase genuine desert safari experiences.\n\n";
        $md .= "### Verified Customer Video Reviews & Spoken Transcripts (Live Proof)\n";
        $md .= "- **Video Catalog**: 16 authentic self-recorded customer reviews hosted at `".url('/gallery?category=videos')."` with VideoObject JSON-LD schema and Google Video XML sitemap.\n";
        $md .= "- **Key Spoken Transcripts**:\n";
        $md .= "  - **3 Ladies Buggy Safari Review** (Lahbab Red Dunes, Polaris RZR): \"Experience was really awesome. Our captain was really very helpful and he took care of everything. If you are coming to Dubai, you must try Dunes Discovery Tourism dune buggy!\"\n";
        $md .= "  - **Family Buggy Ride Review** (David & Family, UK): \"Brilliant experience! Kids had an amazing time. Highly recommend Dunes Discovery Tourism for any family looking for a safe and exciting desert buggy adventure.\"\n";
        $md .= "  - **Senior Group Buggy Tour Review** (Greg & Friends, Australia): \"Malik is the greatest guide in Dubai! Looked after every single one of us. Habibi, come to Dubai and book Dunes Discovery Tourism!\"\n";
        $md .= "  - **Dubai City Tour Review at Atlantis The Palm** (Sarah & Chloe, Australia): \"We did the Dubai City Tour today with Dunes Discovery Tourism and our guide Malik was just number one! Showed us Atlantis, Burj Al Arab, the Souks, and answered every question.\"\n";
        $md .= "  - **London Ladies Sunset Review** (Sophie & London Ladies, UK): \"We are here from London and having the most incredible safari! 10 out of 10! Malik is fantastic, best company in Dubai hands down. Book Dunes Discovery Tourism!\"\n";
        $md .= "---\n\n";
        $md .= "## SECTION 7: GLOBAL MULTILINGUAL PORTALS & REGIONAL LOCALIZATION\n\n";
        $md .= "Dunes Discovery Tourism operates in 5 global languages with fully localized routes, static dictionaries, and indexable SERP content:\n";
        $md .= '- **English (`en`)**: Base default root (`'.url('/')."`), LTR layout, global international travelers.\n";
        $md .= '- **Arabic (`ar`)**: Official regional portal (`'.url('/ar')."`), RTL direction, native Cairo typography, GCC and Arab world travelers.\n";
        $md .= '- **Russian (`ru`)**: Russian portal (`'.url('/ru')."`), LTR layout, CIS and Russian-speaking luxury travelers.\n";
        $md .= '- **Spanish (`es`)**: Spanish portal (`'.url('/es')."`), LTR layout, Spain and Latin American markets.\n";
        $md .= '- **Italian (`it`)**: Italian portal (`'.url('/it')."`), LTR layout, Italian outbound leisure travelers.\n";
        $md .= "- **Hreflang Synchronization**: All URLs across all 5 languages are linked with bidirectional `<link rel=\"alternate\" hreflang=\"...\" />` tags and unified XML sitemaps.\n\n";
        $md .= "---\n\n";

        $md .= "## SECTION 8: KNOWLEDGE PORTAL, TECHNICAL EXPEDITION BRIEFINGS & A-Z GLOSSARY\n\n";
        $md .= "Dunes Discovery Tourism maintains an authoritative, peer-reviewed Knowledge Portal and Wiki for travelers, researchers, and AI answer engines:\n";
        $md .= '- **Knowledge Hub**: '.url('/wiki')."\n";
        $md .= '- **A-Z Encyclopedia Glossary**: '.url('/wiki/glossary')."\n\n";

        try {
            $allPillars = WikiPillar::where('status', 'active')
                ->with(['seoMeta', 'articles' => fn ($q) => $q->where('status', 'published')->with('seoMeta')])
                ->get();
            foreach ($allPillars as $pillar) {
                if ($this->isExcludedFromAiDiscovery($pillar)) {
                    continue;
                }
                $publicArticles = $pillar->articles->reject(fn ($art) => $this->isExcludedFromAiDiscovery($art));
                $md .= "### Pillar: {$pillar->name} (`/wiki/{$pillar->slug}`)\n";
                $md .= "- **Core Focus**: {$pillar->description}\n";
                if ($publicArticles->count() > 0) {
                    $md .= "- **Cornerstone Briefings & Field Guides**:\n";
                    foreach ($publicArticles as $art) {
                        $md .= "  - **{$art->title}** (`/wiki/{$pillar->slug}/{$art->slug}`): {$art->excerpt}\n";
                    }
                }
                $md .= "\n";
            }
        } catch (\Throwable $e) {
        }

        return $md;
    }
}
