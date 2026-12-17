<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\Tour;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class SyndicationFeedController extends Controller
{
    public const TOURS_CACHE_KEY = 'feeds_published_tours_rss_xml';

    /**
     * Cache duration: 3600 seconds (1 hour).
     */
    protected int $cacheTtl = 3600;

    /**
     * Generate and serve the public Tours RSS 2.0 / Media RSS XML feed.
     */
    public function toursXml(): Response
    {
        $content = Cache::remember(self::TOURS_CACHE_KEY, $this->cacheTtl, function () {
            return $this->buildToursRssXml();
        });

        return response($content, 200, [
            'Content-Type' => 'application/rss+xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Build the RSS XML string.
     */
    protected function buildToursRssXml(): string
    {
        try {
            $settings = Setting::pluck('setting_value', 'setting_key')->all();
        } catch (\Throwable $e) {
            $settings = [];
        }

        $license = $settings['company_license_number'] ?? ($settings['site_det_license'] ?? '1430583');
        $tours = Tour::forSyndication()->with(['category', 'tiers'])->orderBy('priority', 'asc')->get();

        $now = now()->toRfc2822String();
        $feedUrl = url('/feeds/tours.xml');
        $siteUrl = url('/');

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:dunes="https://dunesdiscoverytourism.com/ns/tours">' . "\n";
        $xml .= "  <channel>\n";
        $xml .= '    <title>' . $this->escape('Dunes Discovery Tourism | Dubai Tours & Desert Safaris Feed') . "</title>\n";
        $xml .= '    <link>' . $this->escape($siteUrl) . "</link>\n";
        $xml .= '    <description>' . $this->escape("Official syndicated catalog of certified Dubai Desert Safaris, Dune Buggy Rentals, City Tours, and Luxury Cruises by Dunes Discovery Tourism LLC (DET License #{$license}).") . "</description>\n";
        $xml .= "    <language>en</language>\n";
        $xml .= "    <lastBuildDate>{$now}</lastBuildDate>\n";
        $xml .= '    <atom:link href="' . $this->escape($feedUrl) . "\" rel=\"self\" type=\"application/rss+xml\" />\n";

        foreach ($tours as $tour) {
            $tourUrl = $this->escape(url('/' . $tour->slug));
            $title = $this->escape($tour->name);
            $startingPrice = $tour->pricedActiveTiers()->min('pivot.price');
            $price = $startingPrice === null ? null : number_format((float) $startingPrice, 2, '.', '');
            $description = array_filter([
                strip_tags(resolve_pricing_tokens((string) $tour->short_desc, $tour)),
                $price === null ? null : "Starting from AED {$price}.",
                filled($tour->duration) ? "Duration: {$tour->duration}." : null,
                filled($tour->pickup_time) ? "Pickup: {$tour->pickup_time}." : null,
                filled($tour->dropoff_time) ? "Drop-off: {$tour->dropoff_time}." : null,
            ]);

            $images = $tour->getImageList();
            $heroImage = $images[0] ?? url('/images/placeholder.webp');

            $pubDate = ($tour->updated_at ?: now())->toRfc2822String();

            $xml .= "    <item>\n";
            $xml .= "      <title>{$title}</title>\n";
            $xml .= "      <link>{$tourUrl}</link>\n";
            $xml .= "      <guid isPermaLink=\"true\">{$tourUrl}</guid>\n";
            $xml .= '      <description>' . $this->escape(implode(' ', $description)) . "</description>\n";
            if ($tour->category !== null) {
                $xml .= '      <category>' . $this->escape($tour->category->name) . "</category>\n";
            }
            $xml .= "      <dc:creator>Dunes Discovery Tourism</dc:creator>\n";
            $xml .= "      <pubDate>{$pubDate}</pubDate>\n";
            if ($price !== null) {
                $xml .= '      <dunes:starting_price currency="AED">' . $price . "</dunes:starting_price>\n";
            }
            foreach (['duration' => $tour->duration, 'pickup_time' => $tour->pickup_time, 'dropoff_time' => $tour->dropoff_time] as $name => $value) {
                if (filled($value)) {
                    $xml .= "      <dunes:{$name}>" . $this->escape($value) . "</dunes:{$name}>\n";
                }
            }
            $xml .= '      <media:content url="' . $this->escape($heroImage) . '" medium="image" />' . "\n";
            $xml .= "    </item>\n";
        }

        $xml .= "  </channel>\n";
        $xml .= "</rss>";

        return $xml;
    }

    /**
     * Escape XML special characters.
     */
    protected function escape(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
