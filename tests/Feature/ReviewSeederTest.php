<?php

namespace Tests\Feature;

use App\Models\Review;
use Database\Seeders\ReviewSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_review_seeder_omits_archived_provider_content_and_preserves_existing_reviews(): void
    {
        $historical = Review::create([
            'source' => 'google', 'reviewer_name' => 'Existing archived review', 'rating' => 5,
            'status' => 'approved',
        ]);

        $this->seed(ReviewSeeder::class);

        $this->assertDatabaseCount('reviews', 1);
        $this->assertSame('Existing archived review', $historical->fresh()->reviewer_name);
    }
}
