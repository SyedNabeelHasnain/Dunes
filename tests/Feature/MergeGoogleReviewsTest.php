<?php

namespace Tests\Feature;

use App\Models\Review;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class MergeGoogleReviewsTest extends TestCase
{
    use RefreshDatabase;

    protected string $tempMasterPath;

    protected string $tempExtractedPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempMasterPath = storage_path('framework/testing/test_master_reviews.json');
        $this->tempExtractedPath = storage_path('framework/testing/test_extracted_reviews.json');

        File::ensureDirectoryExists(dirname($this->tempMasterPath));
    }

    protected function tearDown(): void
    {
        if (File::exists($this->tempMasterPath)) {
            File::delete($this->tempMasterPath);
        }
        if (File::exists($this->tempExtractedPath)) {
            File::delete($this->tempExtractedPath);
        }

        parent::tearDown();
    }

    public function test_merge_command_preserves_the_archive_and_does_not_import(): void
    {
        $master = '[{"id":1,"source":"google","reviewer_name":"Archived reviewer"}]';
        $submitted = '[{"source":"google","reviewer_name":"New reviewer","rating":5}]';
        File::put($this->tempMasterPath, $master);
        File::put($this->tempExtractedPath, $submitted);

        $this->artisan('reviews:merge-extracted', [
            '--master-file' => $this->tempMasterPath,
            '--source-file' => $this->tempExtractedPath,
            '--sync-db' => true,
        ])->expectsOutputToContain(Review::PROVIDER_IMPORT_NOTICE)->assertFailed();

        $this->assertSame($master, File::get($this->tempMasterPath));
        $this->assertSame($submitted, File::get($this->tempExtractedPath));
        $this->assertDatabaseCount('reviews', 0);
    }
}
