<?php

namespace Tests\Feature;

use App\Models\Tour;
use App\Services\AdLandingPageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SafariAdLandingAndTiersTest extends TestCase
{
    use RefreshDatabase;

    protected function seedEveningAndMorningTours(): array
    {
        $evening = Tour::create([
            'slug' => 'evening-desert-safari-dubai',
            'name' => 'Evening Desert Safari Dubai',
            'status' => 'active',
            'min_price' => 79,
            'priority' => 1,
        ]);

        $morning = Tour::create([
            'slug' => 'morning-desert-safari-dubai',
            'name' => 'Morning Desert Safari Dubai',
            'status' => 'active',
            'min_price' => 140,
            'priority' => 2,
        ]);

        $overnight = Tour::create([
            'slug' => 'overnight-desert-safari-dubai',
            'name' => 'Overnight Desert Safari Dubai',
            'status' => 'active',
            'min_price' => 798,
            'priority' => 3,
        ]);

        $quad = Tour::create([
            'slug' => 'desert-safari-quad-biking-dubai',
            'name' => 'Desert Safari with Quad Biking Dubai',
            'status' => 'active',
            'min_price' => 199,
            'priority' => 4,
        ]);

        $buggy = Tour::create([
            'slug' => 'dune-buggy-rental-dubai',
            'name' => 'Dune Buggy Rental Dubai',
            'status' => 'active',
            'min_price' => 599,
            'priority' => 8,
        ]);

        $legacyBuggyTierId = DB::table('tiers')->insertGetId([
            'slug' => 'morning-desert-safari-private',
            'name' => json_encode(['en' => 'Private']),
            'display_name' => json_encode(['en' => 'Private']),
            'description' => json_encode(['en' => 'Land Cruiser / Nissan Patrol - Latest Model']),
            'status' => 'active',
            'priority' => 99,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tour_tiers')->insert([
            'tour_id' => $buggy->id,
            'tier_id' => $legacyBuggyTierId,
            'price' => 1299,
            'old_price' => 1500,
            'price_type' => 'per buggy',
        ]);

        $migration = require database_path('migrations/2026_12_16_000002_update_evening_and_morning_safari_package_tiers.php');
        $migration->up();

        return [$evening->fresh('tiers'), $morning->fresh('tiers'), $overnight, $quad, $buggy->fresh('tiers')];
    }

    public function test_evening_and_morning_tier_migration_sets_exact_prices_without_affecting_buggy(): void
    {
        [$evening, $morning, , , $buggy] = $this->seedEveningAndMorningTours();

        // Evening: Classic 79 (not popular), Premium 99 (popular), Private 4x4 550 (per vehicle, up to 6)
        $this->assertCount(3, $evening->tiers);
        $classic = $evening->tiers->firstWhere('slug', 'evening-safari-classic');
        $premium = $evening->tiers->firstWhere('slug', 'evening-safari-premium');
        $eveningPrivate = $evening->tiers->firstWhere('slug', 'evening-safari-private-4x4');

        $this->assertNotNull($classic);
        $this->assertEquals(79.0, (float) $classic->pivot->price);
        $this->assertFalse((bool) $classic->is_popular);

        $this->assertNotNull($premium);
        $this->assertEquals(99.0, (float) $premium->pivot->price);
        $this->assertTrue((bool) $premium->is_popular);
        $this->assertStringContainsString('Upgraded camp and seating', (string) $premium->description);

        $this->assertNotNull($eveningPrivate);
        $this->assertEquals(550.0, (float) $eveningPrivate->pivot->price);
        $this->assertSame('per vehicle', $eveningPrivate->pivot->price_type);
        $this->assertEquals(6, (int) $eveningPrivate->pivot->guest_count);

        // Morning: Shared 4x4 140 (per person), Private 4x4 600 (per vehicle, up to 6)
        $this->assertCount(2, $morning->tiers);
        $morningShared = $morning->tiers->firstWhere('slug', 'morning-safari-shared-4x4');
        $morningPrivate = $morning->tiers->firstWhere('slug', 'morning-safari-private-4x4');

        $this->assertNotNull($morningShared);
        $this->assertEquals(140.0, (float) $morningShared->pivot->price);
        $this->assertSame('per person', $morningShared->pivot->price_type);

        $this->assertNotNull($morningPrivate);
        $this->assertEquals(600.0, (float) $morningPrivate->pivot->price);
        $this->assertSame('per vehicle', $morningPrivate->pivot->price_type);
        $this->assertEquals(6, (int) $morningPrivate->pivot->guest_count);

        // Buggy remains completely untouched
        $this->assertCount(1, $buggy->tiers);
        $this->assertEquals(1299.0, (float) $buggy->tiers->first()->pivot->price);
    }

    public function test_morning_tour_page_renders_morning_comparison_matrix_without_bbq_dinner(): void
    {
        $this->seedEveningAndMorningTours();

        $res = $this->get('/morning-desert-safari-dubai');
        $res->assertOk();
        $html = $res->getContent();

        $this->assertStringContainsString('AED 140', $html);
        $this->assertStringContainsString('AED 600', $html);
        $this->assertStringContainsString('Shared 4x4', $html);
        $this->assertStringContainsString('Private 4x4', $html);
        $this->assertStringNotContainsString('BBQ Buffet Dinner', $html);
    }

    public function test_all_twelve_dedicated_safari_ad_landing_pages_render_cleanly_with_noindex_and_no_emdash_or_emoji(): void
    {
        $this->seedEveningAndMorningTours();

        $slugs = AdLandingPageService::slugs();
        $this->assertCount(12, $slugs);

        foreach ($slugs as $slug) {
            $this->assertLessThanOrEqual(15, strlen($slug), "Slug {$slug} exceeds 15-char Google Ads Display Path limit");

            $cfg = AdLandingPageService::find($slug);
            $this->assertNotNull($cfg);
            $this->assertLessThanOrEqual(60, mb_strlen((string) $cfg['meta_title']));
            $this->assertLessThanOrEqual(130, mb_strlen((string) $cfg['meta_description']));

            $res = $this->get('/safari/'.$slug);
            $res->assertOk();
            $html = $res->getContent();

            $this->assertStringContainsString('noindex, follow', $html);
            $this->assertStringContainsString('<h1', $html);
            $res->assertSee((string) $cfg['h1']);
            $this->assertFileExists(public_path((string) $cfg['hero_image']));
            $this->assertStringContainsString('data-action="whatsapp"', $html);
            $this->assertStringNotContainsString('—', (string) $cfg['h1'].' '.$cfg['subtitle'].' '.$cfg['meta_title'].' '.$cfg['meta_description']);
            $this->assertStringNotContainsString('★', (string) $cfg['h1'].' '.$cfg['subtitle'].' '.$cfg['meta_title'].' '.$cfg['meta_description']);
        }

        // Verify live updated prices appear on key landing pages
        $this->get('/safari/private-vip')->assertOk()->assertSee('AED 550')->assertSee('Private 4x4');
        $this->get('/safari/morning')->assertOk()->assertSee('AED 140')->assertSee('AED 600');

        // Unknown slug returns 404
        $this->get('/safari/non-existent-offer-xyz')->assertNotFound();
    }
}
