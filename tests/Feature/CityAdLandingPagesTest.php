<?php

namespace Tests\Feature;

use App\Services\CityAdLandingPageService;
use App\Services\DynamicPricingTokenService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CityAdLandingPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        DynamicPricingTokenService::flushCache();
    }

    public function test_all_ten_city_ad_landing_pages_render_cleanly_with_strict_policy_limits_and_live_prices(): void
    {
        $slugs = CityAdLandingPageService::slugs();
        $this->assertCount(10, $slugs);

        $tokenRegex = '/\{\{\s*(?:min_price|tour_min_price|site_min_price|site_max_price|price_range|tier_price|tier_old_price|tier_guests|tier_name|addon_price|year)/i';

        foreach ($slugs as $slug) {
            $this->assertLessThanOrEqual(15, strlen($slug), "City slug {$slug} exceeds 15-char Display Path limit");

            $cfg = CityAdLandingPageService::find($slug);
            $this->assertNotNull($cfg);
            $this->assertLessThanOrEqual(60, mb_strlen((string) $cfg['meta_title']), "Meta title > 60 chars on /city/{$slug}: {$cfg['meta_title']}");
            $this->assertLessThanOrEqual(130, mb_strlen((string) $cfg['meta_description']), "Meta desc > 130 chars on /city/{$slug}: {$cfg['meta_description']}");

            // Zero emdashes, zero endashes, zero emojis, zero leaked tokens in resolved config
            $encoded = json_encode($cfg, JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsString('—', (string) $encoded, "Em-dash found in /city/{$slug}");
            $this->assertStringNotContainsString('–', (string) $encoded, "En-dash found in /city/{$slug}");
            $this->assertDoesNotMatchRegularExpression('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', (string) $encoded, "Emoji found in /city/{$slug}");
            $this->assertDoesNotMatchRegularExpression($tokenRegex, (string) $encoded, "Raw token found in /city/{$slug}");

            // Hero image exists on disk
            $this->assertFileExists(public_path(ltrim((string) $cfg['hero_image'], '/')));

            // Live HTTP 200 rendering check
            $res = $this->get('/city/'.$slug);
            $res->assertOk();
            $html = $res->getContent();

            $this->assertStringContainsString('<meta name="robots" content="noindex, follow">', $html);
            $this->assertStringContainsString('<link rel="canonical" href="'.url('/'.$cfg['tour_slug']).'">', $html);
            $this->assertStringContainsString("item_category: 'City Tour Ad Landing'", $html);
            $this->assertStringNotContainsString('Ready to Lock In Your Desert Safari Seats', $html);
            $this->assertDoesNotMatchRegularExpression($tokenRegex, $html, "Raw pricing token leaked on /city/{$slug}");
        }

        // Verify live rates on Dubai & Abu Dhabi ad landing pages
        $this->get('/city/dubai-tour')
            ->assertOk()
            ->assertSee('AED 100')
            ->assertSee('AED 400')
            ->assertSee('AED 600')
            ->assertSee('1. Bluewaters Island')
            ->assertSee('17. Jumeirah 3');

        $this->get('/city/abu-dhabi')
            ->assertOk()
            ->assertSee('AED 130')
            ->assertSee('AED 700')
            ->assertSee('3. Sheikh Zayed Grand Mosque')
            ->assertSee('12. Ferrari World Photo Stop')
            ->assertSee('Dress Code');
    }

    public function test_city_ad_landing_pages_reflect_live_price_updates_automatically(): void
    {
        $tierId = DB::table('tiers')->where('slug', 'abu-dhabi-city-tour-private')->value('id');
        DB::table('tour_tiers')->where('tier_id', $tierId)->update(['price' => 725]);
        DynamicPricingTokenService::flushCache();

        $this->get('/city/private-ad')
            ->assertOk()
            ->assertSee('AED 725')
            ->assertDontSee('AED 700');
    }

    public function test_google_ads_conversion_label_validator_catches_human_names_and_strips_aw_prefix(): void
    {
        $this->assertFalse(is_valid_google_ads_conversion_label('Booking'));
        $this->assertFalse(is_valid_google_ads_conversion_label('WhatsApp Inquiry'));
        $this->assertFalse(is_valid_google_ads_conversion_label(''));

        $this->assertTrue(is_valid_google_ads_conversion_label('AbCdEfGhIjKlMnOpQrS'));
        $this->assertSame('AbCdEfGhIjKlMnOpQrS', normalize_google_ads_conversion_label('AW-7927294548/AbCdEfGhIjKlMnOpQrS'));
        $this->assertTrue(is_valid_google_ads_conversion_label('AW-7927294548/AbCdEfGhIjKlMnOpQrS'));
    }
}
