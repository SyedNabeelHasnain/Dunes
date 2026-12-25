<?php

namespace Tests\Unit;

use App\Models\RedirectRule;
use App\Services\RedirectManagerService;
use App\Services\Seo\SeoResolverService;
use App\Services\SettingsService;
use App\Services\TourSlugResolver;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Mockery;
use Tests\TestCase;

class SeoRoutingAndRedirectPolicyTest extends TestCase
{
    public function test_tour_slug_resolver_maps_legacy_aliases_and_copy_of_prefixes(): void
    {
        $this->assertSame('evening-desert-safari-dubai', TourSlugResolver::canonical('desert-safari'));
        $this->assertSame('evening-desert-safari-dubai', TourSlugResolver::canonical('luxury-vip-desert-safari-dubai'));
        $this->assertSame('morning-desert-safari-dubai', TourSlugResolver::canonical('morning-desert-safari'));
        $this->assertSame('dhow-cruise-catamaran-cruise-dinner-dubai', TourSlugResolver::canonical('dhow-cruise-dubai'));
        $this->assertSame('dune-buggy-rental-dubai', TourSlugResolver::canonical('buggy-tour-dubai'));
        $this->assertSame('dubai-city-tour', TourSlugResolver::canonical('copy-of-any-cloned-page'));
        $this->assertSame('evening-desert-safari-dubai', TourSlugResolver::canonical('evening-desert-safari-dubai'));
        $this->assertSame('unknown-custom-slug', TourSlugResolver::canonical('unknown-custom-slug'));
    }

    public function test_redirect_rule_normalize_path_standardizes_slashes_case_and_full_urls(): void
    {
        $this->assertSame('/', RedirectRule::normalizePath(''));
        $this->assertSame('/', RedirectRule::normalizePath('   /   '));
        $this->assertSame('/tours/evening', RedirectRule::normalizePath('Tours/Evening/'));
        $this->assertSame('/desert-safari', RedirectRule::normalizePath('https://dunesdiscoverytourism.com/Desert-Safari/?utm_source=ads'));
        $this->assertSame('/', RedirectRule::normalizePath('https://dunesdiscoverytourism.com'));
    }

    public function test_redirect_manager_detects_self_loops_multi_hop_loops_chains_410_and_external_targets(): void
    {
        config(['app.url' => 'https://dunesdiscoverytourism.com']);
        $manager = new RedirectManagerService;

        $ruleA = new RedirectRule(['source_path' => '/old-a', 'target_path' => '/mid-b', 'status_code' => 301]);
        $ruleA->id = 1;
        $ruleB = new RedirectRule(['source_path' => '/mid-b', 'target_path' => '/final-c', 'status_code' => 301]);
        $ruleB->id = 2;
        $ruleLoop = new RedirectRule(['source_path' => '/loop-b', 'target_path' => '/loop-a', 'status_code' => 301]);
        $ruleLoop->id = 3;

        $preloaded = collect([
            '/old-a' => $ruleA,
            '/mid-b' => $ruleB,
            '/loop-b' => $ruleLoop,
        ]);

        // Self-referencing loop
        $self = $manager->detectLoopOrChain('/same-path/', '/same-path', null, 301, $preloaded);
        $this->assertTrue($self['is_loop']);
        $this->assertFalse($self['is_chain']);

        // 2-hop loop
        $loop = $manager->detectLoopOrChain('/loop-a', '/loop-b', null, 301, $preloaded);
        $this->assertTrue($loop['is_loop']);

        // 3-hop chain resolves final target
        $chain = $manager->detectLoopOrChain('/entry', '/old-a', null, 301, $preloaded);
        $this->assertFalse($chain['is_loop']);
        $this->assertTrue($chain['is_chain']);
        $this->assertSame('/final-c', $chain['final_target']);

        // Ignoring existing rule ID breaks false chain
        $ignored = $manager->detectLoopOrChain('/entry', '/mid-b', 2, 301, $preloaded);
        $this->assertFalse($ignored['is_loop']);
        $this->assertFalse($ignored['is_chain']);

        // 410 Gone terminates immediately
        $gone = $manager->detectLoopOrChain('/retired', null, null, 410, $preloaded);
        $this->assertFalse($gone['is_loop']);
        $this->assertFalse($gone['is_chain']);
        $this->assertSame('', $gone['final_target']);

        // External target returns clean external redirect
        $external = $manager->detectLoopOrChain('/partner', 'https://partner.example.org/offer', null, 301, $preloaded);
        $this->assertFalse($external['is_loop']);
        $this->assertFalse($external['is_chain']);
        $this->assertSame('https://partner.example.org/offer', $external['final_target']);
    }

    public function test_seo_resolver_query_param_robots_policy_handles_pagination_and_tracking_params(): void
    {
        $settingsMock = Mockery::mock(SettingsService::class);
        $resolver = new SeoResolverService($settingsMock);
        $base = 'index, follow, max-image-preview:large';

        // Clean URL with no query string keeps base robots
        $cleanReq = Request::create('/tours', 'GET');
        $this->assertSame($base, $resolver->applyQueryParamRobotsPolicy($base, $cleanReq, ['seo_index_tracking_params' => '0']));

        // Arbitrary filter param forces noindex, follow
        $filteredReq = Request::create('/tours?category=desert-safari', 'GET');
        $this->assertSame('noindex, follow', $resolver->applyQueryParamRobotsPolicy($base, $filteredReq, ['seo_index_tracking_params' => '0']));

        // Pure UTM/gclid params: noindex by default, indexable only when explicitly toggled
        $utmReq = Request::create('/tours?utm_source=google&gclid=abc123', 'GET');
        $this->assertSame('noindex, follow', $resolver->applyQueryParamRobotsPolicy($base, $utmReq, ['seo_index_tracking_params' => '0']));
        $this->assertSame($base, $resolver->applyQueryParamRobotsPolicy($base, $utmReq, ['seo_index_tracking_params' => '1']));

        // Mixed tracking + non-tracking param remains noindex even when tracking toggle is enabled
        $mixedReq = Request::create('/tours?utm_source=google&sort=price', 'GET');
        $this->assertSame('noindex, follow', $resolver->applyQueryParamRobotsPolicy($base, $mixedReq, ['seo_index_tracking_params' => '1']));

        // Clean blog pagination (?page=2) on blog.index route stays indexable
        $blogPageReq = Request::create('/blog?page=2', 'GET');
        $blogRoute = (new Route(['GET'], '/blog', []))->name('blog.index');
        $blogPageReq->setRouteResolver(fn () => $blogRoute);
        $this->assertSame($base, $resolver->applyQueryParamRobotsPolicy($base, $blogPageReq, ['seo_index_tracking_params' => '0']));
    }
}
