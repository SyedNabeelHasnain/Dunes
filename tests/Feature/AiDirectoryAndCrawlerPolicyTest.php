<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Faq;
use App\Models\Setting;
use App\Models\Tier;
use App\Models\Tour;
use App\Models\User;
use App\Services\Seo\RobotsTxtService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiDirectoryAndCrawlerPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_builder_preserves_training_preferences_and_unmanaged_groups(): void
    {
        $stored = "User-agent: *\nAllow: /\nDisallow: /admin/\n\n"
            ."User-agent: ClaudeBot\nDisallow: /\n\n"
            ."User-agent: __usage_ai-training\nDisallow: /\n\n"
            ."User-agent: CustomBot\nDisallow: /gallery\n\n"
            ."User-agent: PerplexityBot\nAllow: /\nDisallow: /test-path\nCrawl-delay: 5\n\n"
            ."Sitemap: https://example.com/partner.xml";
        Setting::setVal('robots_txt_content', $stored);
        $states = app(RobotsTxtService::class)->getBotStates($stored);
        $this->assertSame('inherit', $states['GPTBot']);
        $this->assertSame('disallow', $states['ClaudeBot']);

        $admin = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($admin)->post(route('admin.settings.robots.update'), [
            'mode' => 'builder', 'bots' => ['Claude-SearchBot' => 'allow'],
        ])->assertSessionHasNoErrors();

        $policy = $this->get('/robots.txt')->assertOk()->getContent();
        $this->assertStringNotContainsString('User-agent: GPTBot', $policy);
        $this->assertStringContainsString("User-agent: ClaudeBot\nDisallow: /", $policy);
        $this->assertStringContainsString("User-agent: __usage_ai-training\nDisallow: /", $policy);
        $this->assertStringContainsString("User-agent: CustomBot\nDisallow: /gallery", $policy);
        $this->assertStringContainsString("User-agent: Claude-SearchBot\nAllow: /\nDisallow: /admin/", $policy);
        $this->assertStringContainsString('Disallow: /test-path', $policy);
        $this->assertStringContainsString('Crawl-delay: 5', $policy);
        $this->assertStringContainsString('Sitemap: https://example.com/partner.xml', $policy);
    }

    public function test_directory_uses_published_tier_prices_and_omits_unavailable_offers(): void
    {
        Tour::query()->update(['status' => 'inactive']);
        $category = Category::create(['name' => 'Guided Trips', 'slug' => 'directory-test-trips', 'status' => 'active']);
        $tour = Tour::create([
            'name' => 'Directory test tour', 'slug' => 'directory-test-trip', 'category_id' => $category->id,
            'short_desc' => 'Trip description from the catalog.', 'full_desc' => 'Published trip details.',
            'status' => 'active',
        ]);
        $active = Tier::create(['name' => 'Published option', 'slug' => 'directory-test-active', 'status' => 'active']);
        $inactive = Tier::create(['name' => 'Retired option', 'slug' => 'directory-test-retired', 'status' => 'inactive']);
        $tour->tiers()->attach($active->id, ['price' => 321, 'price_type' => 'per person']);
        $tour->tiers()->attach($inactive->id, ['price' => 654]);
        Setting::setVal('company_license_number', 'PUBLIC-CATALOG-ID');

        $body = $this->get('/llms-full.txt')->assertOk()->getContent();
        $this->assertStringContainsString('PUBLIC-CATALOG-ID', $body);
        $this->assertStringContainsString('Published option: AED 321', $body);
        $this->assertStringNotContainsString('Retired option', $body);
        $this->assertStringNotContainsString('100% Full Refund if cancelled', $body);

        $tour->update(['status' => 'inactive']);
        foreach (['/llms.txt', '/llms-full.txt'] as $path) {
            $response = $this->get($path)->assertOk();
            $response->assertDontSee('Directory test tour')->assertDontSee('1-Seater Solo (AED 599)')->assertDontSee('16 authentic self-recorded');
        }
    }

    public function test_admin_faq_edits_refresh_the_cached_directory(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $this->get('/llms-full.txt')->assertOk();
        $fields = [
            'question' => 'Directory FAQ fixture', 'answer' => 'First catalog response.',
            'priority' => 1, 'status' => 'active', 'assignment_type' => 'general',
        ];
        $this->post(route('admin.faqs.store'), $fields)->assertSessionHasNoErrors()->assertRedirect();
        $this->get('/llms-full.txt')->assertOk()->assertSee('First catalog response.');
        $faq = Faq::latest('id')->firstOrFail();
        $this->put(route('admin.faqs.update', $faq), [...$fields, 'answer' => 'Updated catalog response.'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->get('/llms-full.txt')->assertOk()->assertSee('Updated catalog response.')->assertDontSee('First catalog response.');
        $this->post(route('admin.faqs.toggle-status', $faq))->assertOk();
        $this->get('/llms-full.txt')->assertOk()->assertDontSee('Updated catalog response.');
        $this->post(route('admin.faqs.toggle-status', $faq))->assertOk();
        $this->get('/llms-full.txt')->assertOk()->assertSee('Updated catalog response.');
        $this->delete(route('admin.faqs.destroy', $faq))->assertRedirect();
        $this->get('/llms-full.txt')->assertOk()->assertDontSee('Updated catalog response.');
    }
}
