<?php

namespace Tests\Feature;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\MediaAsset;
use App\Models\RequestLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\Audit\WebsiteAuditService;
use Database\Seeders\AddonSeeder;
use Database\Seeders\BlogSeeder;
use Database\Seeders\CategorySeeder;
use Database\Seeders\TierSeeder;
use Database\Seeders\TourSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuditRun12RemediationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        Schema::disableForeignKeyConstraints();
        $this->seed(CategorySeeder::class);
        $this->seed(TierSeeder::class);
        $this->seed(AddonSeeder::class);
        $this->seed(TourSeeder::class);
        $this->seed(BlogSeeder::class);
        Schema::enableForeignKeyConstraints();
    }

    public function test_blog_detail_renders_successfully_and_caches_plain_array_without_priority_column_in_relation(): void
    {
        $sql = BlogCategory::withCount(['posts' => fn ($q) => $q->where('status', 'published')])->toSql();
        $this->assertStringNotContainsString('priority', strtolower($sql));

        $this->get('/blog/abu-dhabi-shore-excursion-from-dubai-cruise-port-guide')
            ->assertOk()
            ->assertSee('Abu Dhabi', false);

        $this->get('/ar/blog/abu-dhabi-shore-excursion-from-dubai-cruise-port-guide')
            ->assertOk();

        $cached = Cache::get('blog_sidebar_categories_counts_v2_en');
        $this->assertIsArray($cached);
        $this->assertNotEmpty($cached);
        $this->assertArrayHasKey('slug', $cached[0]);
        $this->assertArrayHasKey('name', $cached[0]);
        $this->assertArrayHasKey('posts_count', $cached[0]);
    }

    public function test_well_known_routes_and_legacy_301_redirects_resolve_cleanly(): void
    {
        $trafficResp = $this->get('/.well-known/traffic-advice');
        $trafficResp->assertOk();
        $this->assertStringContainsString('application/trafficadvice+json', (string) $trafficResp->headers->get('Content-Type'));
        $trafficJson = json_decode((string) $trafficResp->getContent(), true);
        $this->assertIsArray($trafficJson);
        $this->assertNotEmpty($trafficJson);

        $assetResp = $this->get('/.well-known/assetlinks.json');
        $assetResp->assertOk();
        $this->assertSame([], json_decode((string) $assetResp->getContent(), true));

        $this->get('/contact-us')
            ->assertStatus(301)
            ->assertRedirect('/contact');

        $this->get('/trips/experience-the-dhow-cruise-in-dubai-marina')
            ->assertStatus(301)
            ->assertRedirect('/dhow-cruise-catamaran-cruise-dinner-dubai');

        $this->get('/togo_trip_destinations/cruise')
            ->assertStatus(301)
            ->assertRedirect('/dhow-cruise-catamaran-cruise-dinner-dubai');
    }

    public function test_audit_run12_forward_migration_seeds_defaults_redirects_alt_text_and_expands_thin_blogs(): void
    {
        DB::table('settings')->whereIn('setting_key', ['site_latitude', 'site_longitude', 'site_hero_poster'])->delete();
        DB::table('redirect_rules')->whereIn('source_path', [
            '/contact-us',
            '/trips/experience-the-dhow-cruise-in-dubai-marina',
            '/togo_trip_destinations/cruise',
        ])->delete();

        $asset = MediaAsset::create([
            'filename' => 'evening-dune-sunset-view.avif',
            'original_name' => 'evening-dune-sunset-view.jpg',
            'file_path' => 'images/evening-dune-sunset-view.avif',
            'public_url' => '/images/evening-dune-sunset-view.avif',
            'mime_type' => 'image/avif',
            'file_size_bytes' => 24500,
            'media_type' => 'image',
            'alt_text' => '',
            'usage_count' => 2,
        ]);

        $targetPost = BlogPost::where('slug', 'dubai-evening-desert-safari-pricing-family-deals')->firstOrFail();
        $targetPost->update(['content' => '<p>Short thin article content placeholder.</p>']);

        $migration = require database_path('migrations/2026_11_29_000001_audit_optimization_content_redirects_and_settings.php');
        $migration->up();

        $this->assertSame('25.2528', DB::table('settings')->where('setting_key', 'site_latitude')->value('setting_value'));
        $this->assertSame('55.2972', DB::table('settings')->where('setting_key', 'site_longitude')->value('setting_value'));
        $this->assertSame('images/desert-safari-poster.avif', DB::table('settings')->where('setting_key', 'site_hero_poster')->value('setting_value'));

        foreach ([
            '/contact-us',
            '/trips/experience-the-dhow-cruise-in-dubai-marina',
            '/togo_trip_destinations/cruise',
        ] as $sourcePath) {
            $this->assertTrue(
                DB::table('redirect_rules')
                    ->where('source_path', $sourcePath)
                    ->where('status_code', 301)
                    ->where('is_active', true)
                    ->exists(),
                "Expected active 301 redirect rule for {$sourcePath}"
            );
        }

        $asset->refresh();
        $this->assertNotEmpty(trim((string) $asset->alt_text));

        $targetPost->refresh();
        $this->assertGreaterThanOrEqual(250, str_word_count(strip_tags((string) $targetPost->content)));

        // Re-running migration up() must stay idempotent without duplicating redirect rows
        $migration->up();
        $this->assertSame(
            1,
            DB::table('redirect_rules')->where('source_path', '/contact-us')->count()
        );
    }

    public function test_full_website_audit_has_zero_targeted_run12_findings(): void
    {
        $migration = require database_path('migrations/2026_11_29_000001_audit_optimization_content_redirects_and_settings.php');
        $migration->up();

        Setting::updateOrCreate(['setting_key' => 'site_name'], ['setting_value' => 'Dunes Discovery Tourism']);
        Setting::updateOrCreate(['setting_key' => 'site_phone'], ['setting_value' => '+971 50 245 6056']);
        Setting::updateOrCreate(['setting_key' => 'site_email'], ['setting_value' => 'info@dunesdiscoverytourism.com']);
        Cache::forget('site_settings_cache');

        // Simulate recurring 404 logs for well-known probes and redirected legacy URLs
        foreach ([
            '/.well-known/traffic-advice' => 78,
            '/.well-known/assetlinks.json' => 34,
            '/contact-us' => 13,
            '/trips/experience-the-dhow-cruise-in-dubai-marina' => 14,
            '/togo_trip_destinations/cruise' => 13,
        ] as $path => $hits) {
            for ($i = 0; $i < min($hits, 12); $i++) {
                RequestLog::create([
                    'entity_type' => 'error_404',
                    'request_method' => 'GET',
                    'request_uri' => $path,
                    'request_timestamp' => now()->subDays(1),
                    'user_agent' => 'AuditTestBot/1.0',
                ]);
            }
        }

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin);

        /** @var WebsiteAuditService $auditService */
        $auditService = app(WebsiteAuditService::class);
        $run = $auditService->runAudit('full');

        $issues = $run->issues()->get();

        $zeroCheckKeys = [
            'ux_public_route_http_error',
            'ux_unresolved_404_spike',
            'a11y_unlabeled_form_controls',
            'a11y_empty_interactive_control',
            'a11y_skipped_heading_level',
            'a11y_dom_missing_img_alt',
            'perf_dom_unsized_images',
            'perf_missing_hero_poster',
            'schema_missing_geo_coordinates',
            'content_thin_blog_post',
        ];

        $remaining = [];
        foreach ($zeroCheckKeys as $checkKey) {
            $matching = $issues->where('check_key', $checkKey);
            if ($matching->count() > 0) {
                $remaining[$checkKey] = $matching->map(fn ($i) => ($i->title ?? '') . ' @ ' . ($i->url ?? ''))->values()->all();
            }
        }

        $this->assertSame([], $remaining, 'Expected 0 targeted Run #12 findings, found: ' . json_encode($remaining));
    }
}
