<?php

namespace Tests\Unit;

use App\Services\MetaCapiService;
use App\Services\ReviewMediaGalleryService;
use App\Services\VisitorTrackerService;
use PHPUnit\Framework\TestCase;

class AttributionAndMediaHelpersTest extends TestCase
{
    public function test_visitor_tracker_determines_channels_accurately(): void
    {
        $this->assertSame('Google Ads', VisitorTrackerService::determineChannel(null, null, 'Cj0KCQiA123'));
        $this->assertSame('Google Ads', VisitorTrackerService::determineChannel('google', 'cpc'));
        $this->assertSame('Google Ads', VisitorTrackerService::determineChannel(null, null, null, null, 'https://syndicatedsearch.goog/afs'));
        $this->assertSame('Meta Ads', VisitorTrackerService::determineChannel(null, null, null, 'IwAR123456789'));
        $this->assertSame('Meta Ads', VisitorTrackerService::determineChannel('instagram', 'paid'));
        $this->assertSame('TikTok Ads', VisitorTrackerService::determineChannel('tiktok', 'cpc'));
        $this->assertSame('Bing Ads', VisitorTrackerService::determineChannel('bing', 'ppc'));
        $this->assertSame('Social', VisitorTrackerService::determineChannel('instagram', 'social'));
        $this->assertSame('Social', VisitorTrackerService::determineChannel(null, null, null, null, 'https://www.youtube.com/watch?v=123'));
        $this->assertSame('Organic Search', VisitorTrackerService::determineChannel(null, null, null, null, 'https://www.google.ae/search?q=dubai+safari'));
        $this->assertSame('Email', VisitorTrackerService::determineChannel('newsletter', 'email'));
        $this->assertSame('Referral', VisitorTrackerService::determineChannel(null, null, null, null, 'https://www.tripadvisor.com/Attraction'));
        $this->assertSame('Direct', VisitorTrackerService::determineChannel('Direct', 'None', null, null, 'https://dunesdiscoverytourism.com/tours'));
        $this->assertSame('Direct', VisitorTrackerService::determineChannel(null, null, null, null, null));
    }

    public function test_meta_capi_resolve_fbc_preserves_valid_cookie_or_synthesizes_from_fbclid(): void
    {
        $existing = 'fb.1.1700000000000.AbCdEfGhIj12345';
        $this->assertSame($existing, MetaCapiService::resolveFbc($existing, 'IgnoredClickId999'));

        $synthesized = MetaCapiService::resolveFbc(null, 'IwAR2ValidClickId_12345');
        $this->assertNotNull($synthesized);
        $this->assertMatchesRegularExpression('/^fb\.1\.\d{13}\.IwAR2ValidClickId_12345$/', $synthesized);

        // Malformed cookie falls back to valid fbclid
        $fallback = MetaCapiService::resolveFbc('not-a-valid-fbc', 'ValidFbclidToken99');
        $this->assertNotNull($fallback);
        $this->assertStringEndsWith('.ValidFbclidToken99', $fallback);

        // Too-short or unsafe fbclid returns null
        $this->assertNull(MetaCapiService::resolveFbc(null, 'short'));
        $this->assertNull(MetaCapiService::resolveFbc(null, 'invalid click id with spaces!'));
        $this->assertNull(MetaCapiService::resolveFbc(null, null));
    }

    public function test_review_media_gallery_deduces_activity_categories(): void
    {
        $gallery = new ReviewMediaGalleryService;

        $this->assertSame('buggy_quad', $gallery->deduceCategory('Rode the 1000cc Can-Am buggy over dunes', 'Thrilling Ride'));
        $this->assertSame('camp_bbq', $gallery->deduceCategory('Delicious BBQ dinner and Tanoura fire show', 'Camp Night'));
        $this->assertSame('sunset_camels', $gallery->deduceCategory('Amazing sunset photos with camel ride and falcon', 'Golden Hour'));
        $this->assertSame('city_landmarks', $gallery->deduceCategory('Visited Burj Khalifa and Sheikh Zayed Grand Mosque', 'City Sightseeing'));
        $this->assertSame('marina_cruise', $gallery->deduceCategory('Relaxing yacht dhow cruise at Dubai Marina', 'Waterfront Evening'));
        $this->assertSame('red_dunes', $gallery->deduceCategory('Unforgettable Lahbab red dunes adventure with driver', 'Best Day Ever'));
    }
}
