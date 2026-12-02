<?php

namespace Tests\Feature;

use App\Models\AbExperiment;
use App\Models\AuditIssue;
use App\Models\AuditIssueEvent;
use App\Models\BlogPost;
use App\Models\Booking;
use App\Models\Category;
use App\Models\ConfigAuditLog;
use App\Models\LegalPage;
use App\Models\RedirectRule;
use App\Models\RequestLog;
use App\Models\Review;
use App\Models\SearchLog;
use App\Models\SeoMetadata;
use App\Models\Setting;
use App\Models\Subscriber;
use App\Models\Tier;
use App\Models\Tour;
use App\Models\User;
use App\Models\WebVitalsMetric;
use App\Services\Audit\WebsiteAuditService;
use App\Services\Cro\ExperimentService;
use App\Services\Governance\ApprovalWorkflowService;
use App\Services\ReviewMediaGalleryService;
use App\Services\Security\HtmlSanitizerService;
use App\Services\Security\TotpService;
use App\Services\Seo\SeoResolverService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class EnterprisePlatformComplianceTest extends TestCase
{
    use RefreshDatabase;

    public function test_secret_settings_are_encrypted_at_rest_and_masked_in_admin_ui(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);

        Setting::updateOrCreate(
            ['setting_key' => 'meta_access_token'],
            ['setting_value' => 'EAA_SUPER_SECRET_LIVE_TOKEN_987654']
        );
        Setting::updateOrCreate(
            ['setting_key' => 'deepl_auth_key'],
            ['setting_value' => 'deepl-secret-key-xyz-123:fx']
        );

        $rawMeta = DB::table('settings')->where('setting_key', 'meta_access_token')->value('setting_value');
        $rawDeepl = DB::table('settings')->where('setting_key', 'deepl_auth_key')->value('setting_value');

        $this->assertStringStartsWith('enc::', (string) $rawMeta);
        $this->assertStringStartsWith('enc::', (string) $rawDeepl);
        $this->assertStringNotContainsString('EAA_SUPER_SECRET_LIVE_TOKEN_987654', (string) $rawMeta);

        $svc = app(SettingsService::class);
        $svc->clearCache();
        $this->assertSame('EAA_SUPER_SECRET_LIVE_TOKEN_987654', $svc->get('meta_access_token'));
        $this->assertSame('deepl-secret-key-xyz-123:fx', $svc->get('deepl_auth_key'));

        $resp = $this->actingAs($admin)->get(route('admin.settings.meta'));
        $resp->assertOk();
        $resp->assertDontSee('EAA_SUPER_SECRET_LIVE_TOKEN_987654');
    }

    public function test_rbac_default_deny_blocks_unauthorized_modules_and_spotlight_pii(): void
    {
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'is_active' => true]);

        Booking::create([
            'reference' => 'DDT-PRIV-991',
            'tour_name' => 'Evening Desert Safari',
            'tier_name' => 'Standard',
            'name' => 'Confidential Guest Alpha',
            'email' => 'confidential.alpha@example.com',
            'phone' => '+971509998877',
            'tour_date' => now()->addDays(2)->toDateString(),
            'adults' => 2,
            'subtotal' => 450,
            'addons_total' => 0,
            'total' => 450,
            'status' => 'confirmed',
        ]);

        // Editor lacks bookings.view and governance permissions
        $this->actingAs($editor)->get('/admin/bookings')->assertForbidden();
        $this->actingAs($editor)->get('/admin/governance')->assertForbidden();

        $this->assertTrue(
            ConfigAuditLog::where('section', 'security')->where('action', 'rbac_denied')->exists(),
            'RBAC 403 denial must be recorded in config_audit_logs'
        );

        // Spotlight search must NOT leak booking customer PII to Editor role
        $spotlight = $this->actingAs($editor)->getJson('/admin/api/spotlight?q=Confidential');
        $spotlight->assertOk();
        $this->assertStringNotContainsString('Confidential Guest Alpha', $spotlight->getContent());
        $this->assertStringNotContainsString('DDT-PRIV-991', $spotlight->getContent());
    }

    public function test_totp_mfa_lifecycle_and_hidden_serialization(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_EDITOR, 'is_active' => true]);
        $totp = app(TotpService::class);

        $show = $this->actingAs($staff)->get(route('admin.security.mfa.show'));
        $show->assertOk();

        $secret = session('mfa_pending_secret');
        $this->assertNotEmpty($secret);

        $code = $totp->generateCode($secret);
        $this->assertTrue($totp->verifyCode($secret, $code));

        $this->actingAs($staff)
            ->post(route('admin.security.mfa.enable'), ['code' => $code])
            ->assertRedirect(route('admin.security.mfa.show'));

        $staff->refresh();
        $this->assertTrue($staff->hasTwoFactorEnabled());
        $serialized = $staff->toArray();
        $this->assertArrayNotHasKey('two_factor_secret', $serialized);
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $serialized);

        $this->actingAs($staff)
            ->post(route('admin.security.mfa.disable'), ['current_password' => 'password'])
            ->assertRedirect(route('admin.security.mfa.show'));

        $this->assertFalse($staff->fresh()->hasTwoFactorEnabled());
    }

    public function test_approval_workflow_applies_and_rolls_back_redirect_rules_cleanly(): void
    {
        $requester = User::factory()->create(['role' => User::ROLE_EDITOR, 'is_active' => true]);
        $approver = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $workflow = app(ApprovalWorkflowService::class);

        $req = $workflow->propose(
            section: 'redirect_rule',
            targetKey: '/legacy-safari-promo-2025',
            summary: 'Add legacy safari 301 redirect',
            payload: [
                'source_path' => '/legacy-safari-promo-2025',
                'target_path' => '/evening-desert-safari-dubai',
                'status_code' => 301,
                'is_active' => true,
            ],
            previousPayload: null,
            requester: $requester
        );

        $approved = $workflow->approveAndApply($req, $approver, 'Approved after QA');
        $this->assertSame('applied', $approved->status);
        $this->assertDatabaseHas('redirect_rules', ['source_path' => '/legacy-safari-promo-2025']);

        $rolledBack = $workflow->rollback($approved, $approver, 'Reverting test redirect');
        $this->assertSame('rolled_back', $rolledBack->status);
        $this->assertDatabaseMissing('redirect_rules', ['source_path' => '/legacy-safari-promo-2025']);
    }

    public function test_html_sanitizer_strips_xss_and_blog_jsonld_escapes_script_tags(): void
    {
        $sanitizer = app(HtmlSanitizerService::class);
        $dirty = '<h2>Safe Heading</h2><p>Hello <script>alert(1)</script><img src="/images/a.webp" onerror="alert(2)" alt="ok"><a href="javascript:alert(3)">bad</a><a href="https://dunesdiscoverytourism.com/tours">good</a></p>';
        $clean = $sanitizer->sanitize($dirty);

        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('onerror', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringContainsString('<h2>Safe Heading</h2>', $clean);
        $this->assertStringContainsString('https://dunesdiscoverytourism.com/tours', $clean);

        $post = BlogPost::create([
            'title' => 'Safe Guide </script><script>alert(9)</script>',
            'slug' => 'safe-xss-jsonld-guide',
            'content' => '<p>Intro copy</p><script>window.__xss=1</script><p>Valid desert guide paragraph.</p>',
            'excerpt' => 'Safe excerpt',
            'status' => 'published',
            'published_at' => now()->subHour(),
        ]);

        $response = $this->get('/blog/safe-xss-jsonld-guide');
        $response->assertOk();
        $response->assertDontSee('window.__xss=1', false);
        $response->assertDontSee('</script><script>alert(9)</script>', false);
    }

    public function test_gdpr_dsar_lookup_and_erasure_cover_extended_tables(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $email = 'dsar.guest@example.com';

        Subscriber::create(['email' => $email, 'first_name' => 'DSAR', 'last_name' => 'Guest', 'status' => 'subscribed']);
        DB::table('verified_emails')->insert([
            'email' => $email,
            'verified_at' => now(),
        ]);

        $lookup = $this->actingAs($admin)->getJson(route('admin.settings.privacy.dsar', ['email' => $email]));
        $lookup->assertOk();
        $this->assertGreaterThanOrEqual(1, (int) $lookup->json('records.counts.subscribers'));
        $this->assertGreaterThanOrEqual(1, (int) $lookup->json('records.counts.verified_emails'));

        $this->actingAs($admin)
            ->post(route('admin.settings.privacy.dsar-erase'), ['email' => $email, 'confirm_erase' => '1'])
            ->assertRedirect();

        $this->assertDatabaseMissing('subscribers', ['email' => $email]);
        $this->assertDatabaseMissing('verified_emails', ['email' => $email]);
    }

    public function test_seo_resolver_handles_legal_page_and_canonical_suppresses_hreflang(): void
    {
        $legal = LegalPage::firstOrCreate(
            ['slug' => 'privacy-policy'],
            [
                'title' => 'Privacy Policy',
                'description' => 'Official GDPR and UAE PDPL privacy notice for Dunes Discovery Tourism.',
            ]
        );

        $resolved = app(SeoResolverService::class)->resolve('legal_page', $legal);
        $this->assertStringContainsString('Privacy Policy', $resolved['title']);
        $this->assertNotEmpty($resolved['canonical_url']);

        $tour = Tour::create([
            'name' => 'Canonical Override Safari',
            'slug' => 'canonical-override-safari',
            'short_desc' => 'Desert safari test package.',
            'status' => 'active',
        ]);
        SeoMetadata::create([
            'entity_type' => Tour::class,
            'entity_id' => $tour->id,
            'canonical_override' => 'https://dunesdiscoverytourism.com/evening-desert-safari-dubai',
            'editorial_status' => 'published',
        ]);

        $resolver = app(SeoResolverService::class);
        $tourResolved = $resolver->resolve('tour', $tour->fresh('seoMeta'));
        $this->assertSame('https://dunesdiscoverytourism.com/evening-desert-safari-dubai', $tourResolved['canonical_url']);

        $req = \Illuminate\Http\Request::create('/canonical-override-safari', 'GET');
        $layoutVars = $resolver->applyToLayoutVariables(['seoEntity' => $tour->fresh('seoMeta')], $req);
        $this->assertTrue($layoutVars['hasNonSelfCanonicalOverride']);
    }

    public function test_track_visitor_logs_http_200_ai_crawlers_and_410_gone_recovery(): void
    {
        $botRequest = \Illuminate\Http\Request::create('/robots.txt', 'GET', [], [], [], [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; GPTBot/1.0; +https://openai.com/gptbot)',
        ]);
        $recorded = app(\App\Http\Middleware\TrackVisitor::class)->recordKnownCrawlerHit($botRequest, 200, '20.171.207.1');
        $this->assertTrue($recorded);

        $this->assertTrue(
            RequestLog::where('bot_indicator', true)->where('user_agent', 'like', '%GPTBot%')->exists(),
            'Known AI/search crawler 200 hits must be recorded for CrawlerLogAnalyzerService'
        );

        RedirectRule::create([
            'source_path' => '/retired-2021-tour',
            'target_path' => '',
            'status_code' => 410,
            'is_active' => true,
        ]);

        $gone = $this->get('/retired-2021-tour');
        $gone->assertStatus(410);
        $gone->assertSee('410');
    }

    public function test_publish_scheduled_blogs_command_publishes_due_posts_only(): void
    {
        $due = BlogPost::create([
            'title' => 'Due Scheduled Post',
            'slug' => 'due-scheduled-post',
            'content' => '<p>Ready to go live.</p>',
            'status' => 'scheduled',
            'published_at' => now()->subMinutes(5),
        ]);
        $future = BlogPost::create([
            'title' => 'Future Scheduled Post',
            'slug' => 'future-scheduled-post',
            'content' => '<p>Not yet due.</p>',
            'status' => 'scheduled',
            'published_at' => now()->addDays(2),
        ]);

        $this->artisan('blog:publish-scheduled')->assertExitCode(0);

        $this->assertSame('published', $due->fresh()->status);
        $this->assertSame('scheduled', $future->fresh()->status);
    }

    public function test_backup_database_command_creates_and_verifies_gzip_archive(): void
    {
        $dir = storage_path('app/backups');
        $before = is_dir($dir) ? glob($dir.'/db-backup-*.sql.gz') : [];

        $this->artisan('app:backup-database', ['--verify' => true, '--prune' => 30])
            ->assertExitCode(0);

        $after = is_dir($dir) ? glob($dir.'/db-backup-*.sql.gz') : [];
        $created = array_values(array_diff($after ?: [], $before ?: []));
        $this->assertNotEmpty($created, 'Expected at least one gzipped backup file to be created');

        foreach ($created as $gz) {
            $this->assertFileExists($gz.'.sha256.json');
            @unlink($gz);
            @unlink($gz.'.sha256.json');
        }
    }

    public function test_zero_fake_data_in_social_proof_and_syndication_limit_and_noindex_filter(): void
    {
        // Social proof must return empty array (zero fake customer names) when no real bookings exist
        $proof = $this->getJson('/ajax.php?action=social_proof');
        $proof->assertOk();
        $this->assertSame([], $proof->json('items'));

        $t1 = Tour::create(['name' => 'Public Safari One', 'slug' => 'public-safari-one', 'status' => 'active', 'priority' => 1]);
        $t2 = Tour::create(['name' => 'Public Safari Two', 'slug' => 'public-safari-two', 'status' => 'active', 'priority' => 2]);
        $tNoindex = Tour::create(['name' => 'Hidden Noindex Safari', 'slug' => 'hidden-noindex-safari', 'status' => 'active', 'priority' => 3]);
        SeoMetadata::create([
            'entity_type' => Tour::class,
            'entity_id' => $tNoindex->id,
            'robots_directive' => 'noindex, nofollow',
            'editorial_status' => 'published',
        ]);

        $allResp = $this->getJson('/api/v1/syndication/tours');
        $allResp->assertOk();
        $slugs = collect($allResp->json('tours'))->pluck('slug')->all();
        $this->assertContains('public-safari-one', $slugs);
        $this->assertNotContains('hidden-noindex-safari', $slugs);

        $limited = $this->getJson('/api/v1/syndication/tours?limit=1');
        $limited->assertOk();
        $this->assertCount(1, $limited->json('tours'));
    }

    public function test_video_captions_webvtt_endpoint(): void
    {
        $videos = app(ReviewMediaGalleryService::class)->getCustomerVideoReviews();
        if (empty($videos)) {
            $this->markTestSkipped('No customer video review metadata fixture found.');
        }

        $firstId = (string) $videos[0]['id'];
        $resp = $this->get('/video-captions/'.rawurlencode($firstId).'.vtt');
        $resp->assertOk();
        $this->assertStringContainsString('text/vtt', (string) $resp->headers->get('Content-Type'));
        $this->assertStringStartsWith('WEBVTT', $resp->getContent());
    }

    public function test_search_synonyms_typo_tolerance_filters_and_search_logs(): void
    {
        $cat = Category::create(['name' => 'Desert Adventures', 'slug' => 'desert-adventures', 'priority' => 1]);
        $tier = Tier::create(['name' => 'Standard', 'slug' => 'standard', 'priority' => 1]);

        $quad = Tour::create([
            'name' => 'Quad Biking Lahbab Dubai',
            'slug' => 'quad-biking-lahbab-dubai',
            'category_id' => $cat->id,
            'short_desc' => 'High-power quad biking experience in Lahbab dunes.',
            'status' => 'active',
            'priority' => 1,
        ]);
        $quad->tiers()->attach($tier->id, ['price' => 180, 'old_price' => 240, 'price_type' => 'per_person', 'guest_count' => 1]);

        // Synonym match: "atv" -> "quad"
        $synResp = $this->getJson('/search/live?q=atv');
        $synResp->assertOk();
        $this->assertGreaterThanOrEqual(1, (int) $synResp->json('count'));

        // Typo match: "quadd" -> "quad" (wait: strlen('quadd') === 5, levenshtein('quadd','quad') === 1)
        $typoResp = $this->getJson('/search/live?q=quadd');
        $typoResp->assertOk();
        $this->assertGreaterThanOrEqual(1, (int) $typoResp->json('count'));

        // Zero-result search log recording
        $zeroResp = $this->getJson('/search/live?q=zzzznonexistent999');
        $zeroResp->assertOk();
        $this->assertDatabaseHas('search_logs', [
            'query_normalized' => 'zzzznonexistent999',
            'is_zero_result' => true,
        ]);
    }

    public function test_cro_experiment_is_bot_safe_and_rum_supports_batched_payload_and_bot_filtering(): void
    {
        AbExperiment::create([
            'name' => 'Hero CTA Test',
            'key' => 'hero_cta_test',
            'status' => 'running',
            'target_path' => '/',
            'traffic_allocation' => 100,
            'bot_safe_control' => true,
            'variants' => [
                ['key' => 'control', 'weight' => 10],
                ['key' => 'variant_b', 'weight' => 90],
            ],
        ]);
        ExperimentService::clearCache();

        $botReq = \Illuminate\Http\Request::create('/', 'GET', [], [], [], [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
        ]);
        $assignment = app(ExperimentService::class)->assign('hero_cta_test', $botReq);
        $this->assertTrue($assignment['is_control']);
        $this->assertSame('control', $assignment['variant']);

        // Batched RUM beacon
        $rumResp = $this->postJson('/api/v1/rum/vitals', [
            'page_path' => '/tours',
            'route_name' => 'tours.index',
            'device_type' => 'mobile',
            'source' => 'field',
            'metrics' => [
                ['metric_name' => 'LCP', 'metric_value' => 1950],
                ['metric_name' => 'INP', 'metric_value' => 110],
            ],
        ]);
        $rumResp->assertCreated()->assertJson(['success' => true, 'count' => 2]);
        $this->assertSame(2, WebVitalsMetric::where('source', 'field')->count());

        // Bot UA must be ignored
        $botRum = $this->withHeaders(['User-Agent' => 'Googlebot/2.1'])
            ->postJson('/api/v1/rum/vitals', [
                'page_path' => '/',
                'metric_name' => 'LCP',
                'metric_value' => 9999,
            ]);
        $botRum->assertStatus(202)->assertJson(['ignored' => 'bot']);
    }

    public function test_audit_engine_carry_over_and_single_issue_reverification(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $auditService = app(WebsiteAuditService::class);

        $run1 = $auditService->runAudit('incremental', $admin->id, [
            'probed_pages' => [
                '/' => ['status' => 200, 'html' => '<!doctype html><html lang="en"><head><title>Home</title></head><body><h1>Home</h1></body></html>'],
            ],
        ]);

        $issue = $run1->issues()->first();
        $this->assertNotNull($issue);
        $this->assertNotEmpty($issue->issue_fingerprint);

        // Triage issue as in_progress + assigned_to + notes
        $this->actingAs($admin)->putJson(route('admin.audit.issues.update', $issue->id), [
            'status' => 'in_progress',
            'assigned_to' => $admin->id,
            'remediation_notes' => 'Scheduled for sprint fix',
        ])->assertOk();

        // Run a second audit with the same HTML -> triage state must carry over!
        $run2 = $auditService->runAudit('incremental', $admin->id, [
            'probed_pages' => [
                '/' => ['status' => 200, 'html' => '<!doctype html><html lang="en"><head><title>Home</title></head><body><h1>Home</h1></body></html>'],
            ],
        ]);

        $carried = $run2->issues()->where('issue_fingerprint', $issue->issue_fingerprint)->first();
        $this->assertNotNull($carried);
        $this->assertSame('in_progress', $carried->status);
        $this->assertSame($admin->id, (int) $carried->assigned_to);
        $this->assertSame('Scheduled for sprint fix', $carried->remediation_notes);

        // Single-issue re-verify endpoint
        $verifyResp = $this->actingAs($admin)->postJson(route('admin.audit.issues.verify', $carried->id));
        $verifyResp->assertOk()->assertJson(['success' => true, 'verified' => true]);
        $this->assertNotNull($carried->fresh()->verified_at);
        $this->assertTrue(AuditIssueEvent::where('audit_issue_id', $carried->id)->where('event_type', 'verified')->exists());
    }

    public function test_csp_header_permits_admin_jquery_datatables_and_client_geo_origins(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);

        $resp = $this->actingAs($admin)->get('/admin/whatsapp-leads');
        $resp->assertOk();

        $csp = (string) $resp->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('https://code.jquery.com', $csp);
        $this->assertStringContainsString('https://cdn.datatables.net', $csp);
        $this->assertStringContainsString('https://cdn.jsdelivr.net', $csp);
        $this->assertStringContainsString('https://cdnjs.cloudflare.com', $csp);
        $this->assertStringContainsString('https://fonts.bunny.net', $csp);
        $this->assertStringContainsString('https://nominatim.openstreetmap.org', $csp);
        $this->assertStringContainsString('https://free.freeipapi.com', $csp);
        $this->assertStringContainsString('https://*.doubleclick.net', $csp);
        $this->assertStringContainsString('https://www.google.com', $csp);
        $this->assertStringContainsString('https://www.facebook.com', $csp);
    }

    public function test_homepage_and_experiments_survive_serialized_database_cache_hits(): void
    {
        // Exercise the exact production Laravel 13 database cache path (serializable_classes = false)
        config([
            'cache.default' => 'database',
            'cache.serializable_classes' => false,
        ]);
        \Illuminate\Support\Facades\Cache::store('database')->flush();

        $faq = \App\Models\Faq::create([
            'question' => 'Is hotel pickup included in the Dubai desert safari?',
            'answer' => 'Yes, doorstep 4x4 pickup from Dubai hotels is included.',
            'status' => 'active',
            'priority' => 1,
        ]);
        \App\Models\FaqAssignment::create([
            'faq_id' => $faq->id,
            'entity_type' => 'general',
            'entity_id' => null,
        ]);

        // 1st hit populates serialized DB cache; 2nd hit reads from serialized DB cache
        $this->get('/')->assertOk()->assertSee('Is hotel pickup included in the Dubai desert safari?');
        $this->get('/')->assertOk()->assertSee('Is hotel pickup included in the Dubai desert safari?');

        AbExperiment::create([
            'name' => 'Serialized Cache Experiment',
            'key' => 'serialized_cache_exp',
            'status' => 'running',
            'target_path' => '/',
            'traffic_allocation' => 100,
            'bot_safe_control' => true,
            'variants' => [
                ['key' => 'control', 'weight' => 50],
                ['key' => 'variant_b', 'weight' => 50],
            ],
        ]);
        ExperimentService::clearCache();

        $req = \Illuminate\Http\Request::create('/', 'GET', [], [], [], [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; Googlebot/2.1)',
        ]);
        $first = app(ExperimentService::class)->assign('serialized_cache_exp', $req);
        $second = app(ExperimentService::class)->assign('serialized_cache_exp', $req);
        $this->assertSame('control', $first['variant']);
        $this->assertSame('control', $second['variant']);
        $this->assertTrue($second['is_control']);
    }
}
