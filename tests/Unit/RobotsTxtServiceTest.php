<?php

namespace Tests\Unit;

use App\Services\Seo\RobotsTxtService;
use Tests\TestCase;

class RobotsTxtServiceTest extends TestCase
{
    private RobotsTxtService $service;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://dunesdiscoverytourism.com']);
        $this->service = new RobotsTxtService;
    }

    public function test_get_bot_states_parses_allow_disallow_and_inherit(): void
    {
        $content = <<<'TXT'
User-agent: *
Allow: /
Disallow: /admin/

User-agent: GPTBot
User-agent: ClaudeBot
Disallow: / # block AI training scrapers

User-agent: PerplexityBot
Allow: /
Disallow: /admin/
TXT;

        $states = $this->service->getBotStates($content);

        $this->assertSame('disallow', $states['GPTBot']);
        $this->assertSame('disallow', $states['ClaudeBot']);
        $this->assertSame('allow', $states['PerplexityBot']);
        $this->assertSame('inherit', $states['Googlebot']);
        $this->assertSame('inherit', $states['OAI-SearchBot']);
    }

    public function test_compile_emits_single_canonical_sitemap_and_strips_legacy_duplicate_while_keeping_partner_sitemaps(): void
    {
        $previous = <<<'TXT'
User-agent: *
Allow: /
Disallow: /admin/

User-agent: ClaudeBot
Disallow: /

Sitemap: https://dunesdiscoverytourism.com/sitemap_index.xml
Sitemap: https://dunesdiscoverytourism.com/sitemap.xml
Sitemap: https://partner.example.com/custom-sitemap.xml
TXT;

        $compiled = $this->service->compileFromBotPolicies(
            ['OAI-SearchBot' => 'allow'],
            "Disallow: /private-preview/\nDisallow: /search\nDisallow: /thankyou",
            $previous
        );

        $this->assertStringContainsString('Sitemap: https://dunesdiscoverytourism.com/sitemap_index.xml', $compiled);
        $this->assertStringNotContainsString('Sitemap: https://dunesdiscoverytourism.com/sitemap.xml', $compiled);
        $this->assertSame(1, substr_count($compiled, 'Sitemap: https://dunesdiscoverytourism.com/sitemap_index.xml'));
        $this->assertStringContainsString('Sitemap: https://partner.example.com/custom-sitemap.xml', $compiled);

        // Custom disallow kept; noindex pages stripped from custom disallows
        $this->assertStringContainsString('Disallow: /private-preview/', $compiled);
        $this->assertStringNotContainsString('Disallow: /search', $compiled);
        $this->assertStringNotContainsString('Disallow: /thankyou', $compiled);

        // Previous bot states preserved + newly specified bot emitted
        $this->assertStringContainsString("User-agent: ClaudeBot\nDisallow: /", $compiled);
        $this->assertStringContainsString("User-agent: OAI-SearchBot\nAllow: /", $compiled);

        $this->assertSame([], $this->service->validateContent($compiled));
    }

    public function test_validate_content_blocks_dangerous_rules_and_missing_protections(): void
    {
        $this->assertNotEmpty($this->service->validateContent(''));

        $blocksAll = "User-agent: *\nDisallow: /\nDisallow: /admin/\nSitemap: https://dunesdiscoverytourism.com/sitemap_index.xml";
        $errorsBlockAll = $this->service->validateContent($blocksAll);
        $this->assertNotEmpty($errorsBlockAll);
        $this->assertStringContainsString('blocks the entire website', implode(' ', $errorsBlockAll));

        $disallowsNoindex = "User-agent: *\nAllow: /\nDisallow: /admin/\nDisallow: /search\nDisallow: /thankyou\nSitemap: https://dunesdiscoverytourism.com/sitemap_index.xml";
        $errorsNoindex = $this->service->validateContent($disallowsNoindex);
        $this->assertCount(2, $errorsNoindex);

        $missingAdminAndSitemap = "User-agent: *\nAllow: /";
        $errorsMissing = $this->service->validateContent($missingAdminAndSitemap);
        $this->assertCount(2, $errorsMissing);
    }
}
