<?php

namespace Tests\Unit;

use App\Models\GoogleTag;
use App\Services\GoogleTagManagerService;
use Tests\TestCase;

class GoogleTagSnippetParserTest extends TestCase
{
    private function isolatedService(): GoogleTagManagerService
    {
        return new class extends GoogleTagManagerService
        {
            protected function tableExists(): bool
            {
                return false;
            }
        };
    }

    public function test_google_tag_normalizer_type_inference_validator_and_script_url(): void
    {
        $this->assertSame('AW-17859624049', GoogleTag::normalizeTagId('AW-17859624049/AbCdEfGhIj12'));
        $this->assertSame('AW-17859624049', GoogleTag::normalizeTagId('aw 178-596-24049'));
        $this->assertSame('AW-17859624049', GoogleTag::normalizeTagId('178-596-24049', GoogleTag::TYPE_ADS));
        $this->assertSame('G-ABC1234567', GoogleTag::normalizeTagId('  g-abc1234567 '));
        $this->assertSame('GT-WXYZ987654', GoogleTag::normalizeTagId('gt-wxyz987654'));
        $this->assertSame('GTM-ABC1234', GoogleTag::normalizeTagId('gtm-abc1234'));
        $this->assertSame('', GoogleTag::normalizeTagId('   '));

        $this->assertSame(GoogleTag::TYPE_ADS, GoogleTag::inferTagType('AW-17859624049'));
        $this->assertSame(GoogleTag::TYPE_GA4, GoogleTag::inferTagType('G-ABC1234567'));
        $this->assertSame(GoogleTag::TYPE_GOOGLE_TAG, GoogleTag::inferTagType('GT-ABC1234567'));
        $this->assertSame(GoogleTag::TYPE_GTM, GoogleTag::inferTagType('GTM-ABC1234'));

        $this->assertTrue(GoogleTag::isValidTagId('AW-17859624049'));
        $this->assertTrue(GoogleTag::isValidTagId('G-ABC1234567'));
        $this->assertTrue(GoogleTag::isValidTagId('GT-ABC1234567'));
        $this->assertTrue(GoogleTag::isValidTagId('GTM-ABC1234'));
        $this->assertFalse(GoogleTag::isValidTagId('UA-123456-1'));
        $this->assertFalse(GoogleTag::isValidTagId('AW-123'));
        $this->assertFalse(GoogleTag::isValidTagId(''));

        $adsTag = new GoogleTag(['tag_id' => 'AW-17859624049', 'tag_type' => GoogleTag::TYPE_ADS, 'loader_endpoint' => GoogleTag::LOADER_GTAG]);
        $this->assertSame('https://www.googletagmanager.com/gtag/js?id=AW-17859624049', $adsTag->scriptUrl());

        $gtmTag = new GoogleTag(['tag_id' => 'GTM-ABC1234', 'tag_type' => GoogleTag::TYPE_GTM, 'loader_endpoint' => GoogleTag::LOADER_GTM]);
        $this->assertSame('https://sgtm.example.com/gtm.js?id=GTM-ABC1234', $gtmTag->scriptUrl('https://sgtm.example.com/'));
    }

    public function test_parse_google_snippet_extracts_gtag_conversion_and_gtm_snippets(): void
    {
        $service = $this->isolatedService();

        $empty = $service->parseGoogleSnippet('   ');
        $this->assertFalse($empty['found']);

        $garbage = $service->parseGoogleSnippet('<script>console.log("hello world")</script>');
        $this->assertFalse($garbage['found']);

        $gtagSnippet = <<<'HTML'
<script async src="https://www.googletagmanager.com/gtag/js?id=AW-17859624049"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('config', 'AW-17859624049', {'allow_enhanced_conversions': false});
  gtag('config', 'G-ABC1234567');
  gtag('event', 'conversion', {'send_to': 'AW-17859624049/ConvLabel_12345'});
</script>
HTML;
        $parsed = $service->parseGoogleSnippet($gtagSnippet);
        $this->assertTrue($parsed['found']);
        $this->assertSame('AW-17859624049', $parsed['tag_id']);
        $this->assertSame(GoogleTag::TYPE_ADS, $parsed['tag_type']);
        $this->assertSame(GoogleTag::LOADER_GTAG, $parsed['loader_endpoint']);
        $this->assertSame(GoogleTag::INJECTION_HEAD_ASYNC, $parsed['injection_mode']);
        $this->assertFalse($parsed['enhanced_conversions']);
        $this->assertSame('AW-17859624049', $parsed['conversion_ads_id']);
        $this->assertSame('ConvLabel_12345', $parsed['conversion_label']);
        $this->assertContains('G-ABC1234567', $parsed['all_tag_ids']);

        $gtmSnippet = '<script src="https://www.googletagmanager.com/gtm.js?id=GTM-TEST999"></script>';
        $parsedGtm = $service->parseGoogleSnippet($gtmSnippet);
        $this->assertTrue($parsedGtm['found']);
        $this->assertSame('GTM-TEST999', $parsedGtm['tag_id']);
        $this->assertSame(GoogleTag::TYPE_GTM, $parsedGtm['tag_type']);
        $this->assertSame(GoogleTag::LOADER_GTM, $parsedGtm['loader_endpoint']);
        $this->assertSame(GoogleTag::INJECTION_DEFERRED_IDLE, $parsedGtm['injection_mode']);
    }

    public function test_should_load_gtm_is_suppressed_under_direct_gtag_and_enabled_in_hybrid_and_gtm_managed(): void
    {
        $service = $this->isolatedService();

        $directConfig = $service->resolveRuntimeConfig([
            'google_active' => '1',
            'google_tracking_mode' => 'direct_gtag',
            'google_consent_mode' => 'advanced',
            'google_ads_id' => 'AW-17859624049',
            'google_ga4_id' => 'G-ABC1234567',
            'google_gtm_id' => 'GTM-TEST999',
        ]);
        $this->assertTrue($directConfig['should_load_direct_gtag']);
        $this->assertTrue($directConfig['has_valid_gtm']);
        $this->assertFalse($directConfig['should_load_gtm']);
        $this->assertTrue($directConfig['emit_static_gtag_head_script']);

        $hybridConfig = $service->resolveRuntimeConfig([
            'google_active' => '1',
            'google_tracking_mode' => 'hybrid',
            'google_consent_mode' => 'basic',
            'google_ads_id' => 'AW-17859624049',
            'google_gtm_id' => 'GTM-TEST999',
        ]);
        $this->assertTrue($hybridConfig['should_load_direct_gtag']);
        $this->assertTrue($hybridConfig['should_load_gtm']);
        $this->assertFalse($hybridConfig['emit_static_gtag_head_script']);

        $gtmManagedFallback = $service->resolveRuntimeConfig([
            'google_active' => '1',
            'google_tracking_mode' => 'gtm_managed',
            'google_ads_id' => 'AW-17859624049',
            'google_gtm_id' => '',
        ]);
        $this->assertSame('direct_gtag', $gtmManagedFallback['effective_tracking_mode']);
        $this->assertFalse($gtmManagedFallback['should_load_gtm']);

        $disabled = $service->resolveRuntimeConfig([
            'google_active' => '0',
            'google_ads_id' => 'AW-17859624049',
            'google_gtm_id' => 'GTM-TEST999',
        ]);
        $this->assertTrue($disabled['google_explicitly_disabled']);
        $this->assertFalse($disabled['should_load_direct_gtag']);
        $this->assertFalse($disabled['should_load_gtm']);
    }
}
