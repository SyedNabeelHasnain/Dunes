<?php

namespace Tests\Feature;

use App\Models\Tour;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Tests\TestCase;

class TourKeywordBackfillTest extends TestCase
{
    use RefreshDatabase;

    public function test_backfill_only_fills_empty_keywords_on_existing_active_targets(): void
    {
        $createTour = fn (string $slug, string $status = 'active') => Tour::create([
            'name' => $slug,
            'slug' => $slug,
            'status' => $status,
        ]);

        $evening = $createTour('evening-desert-safari-dubai');
        $morning = $createTour('morning-desert-safari-dubai');
        $buggy = $createTour('dune-buggy-rental-dubai');
        $inactive = $createTour('overnight-desert-safari-dubai', 'inactive');
        $other = $createTour('another-tour');

        $eveningMetadata = $evening->seoMeta()->create([
            'focus_keyword' => 'editor-chosen evening keyword',
            'secondary_keywords' => [],
            'editorial_status' => 'in_review',
            'review_notes' => 'Awaiting itinerary review',
            'include_in_sitemap' => false,
            'reviewed_by_name' => 'Tour editor',
            'reviewed_at' => now()->subWeek(),
            'search_intent' => 'commercial',
            'canonical_override' => 'https://example.test/editor-selected-url',
            'og_title' => 'Editor-selected social title',
        ]);
        $original = $eveningMetadata->refresh()->getRawOriginal();
        $morning->seoMeta()->create(['secondary_keywords' => ['existing morning keyword']]);

        $migration = require database_path('migrations/2026_12_08_000001_backfill_tour_editorial_keywords.php');
        $migration->up();

        $this->assertSame('editor-chosen evening keyword', $evening->seoMeta->focus_keyword);
        $this->assertContains('Dubai desert safari with BBQ dinner', $evening->seoMeta->secondary_keywords);
        $filledFields = ['secondary_keywords', 'updated_at'];
        $this->assertSame(
            Arr::except($original, $filledFields),
            Arr::except($evening->seoMeta->getRawOriginal(), $filledFields),
        );
        $this->assertSame('morning desert safari Dubai', $morning->seoMeta->focus_keyword);
        $this->assertSame(['existing morning keyword'], $morning->seoMeta->secondary_keywords);
        $this->assertSame('dune buggy rental Dubai', $buggy->seoMeta->focus_keyword);
        $this->assertNull($inactive->seoMeta);
        $this->assertNull($other->seoMeta);
        $this->assertDatabaseMissing('tours', ['slug' => 'desert-safari-quad-biking-dubai']);

        $buggy->seoMeta->update([
            'focus_keyword' => 'later editor choice',
            'secondary_keywords' => ['also updated by editor'],
        ]);
        $before = $buggy->seoMeta->refresh()->getRawOriginal();
        $this->travel(1)->day();
        $migration->up();
        $this->assertSame($before, $buggy->seoMeta()->firstOrFail()->getRawOriginal());
        $this->assertSame(1, $buggy->seoMeta()->count());
    }
}
