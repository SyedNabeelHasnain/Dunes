<?php

namespace App\Console\Commands;

use App\Models\Review;
use Illuminate\Console\Command;

class MergeGoogleReviewsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'reviews:merge-extracted
                            {--source-file= : Path to newly extracted Google reviews JSON or CSV}
                            {--master-file= : Path to master seed reviews.json}
                            {--sync-db : Also persist and upsert records into the reviews database table}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Report why extracted Google review imports are disabled.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->error(Review::PROVIDER_IMPORT_NOTICE);

        return Command::FAILURE;
    }
}
