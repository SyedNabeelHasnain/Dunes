<?php

namespace App\Jobs;

use App\Models\AutoBlogRun;
use App\Services\AutoBlog\AutoBlogPipelineOrchestrator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RunAutoBlogPipelineJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 300;

    public function __construct(
        public int $runId
    ) {}

    public function handle(AutoBlogPipelineOrchestrator $orchestrator): void
    {
        $run = AutoBlogRun::find($this->runId);
        if (! $run || $run->isTerminal()) {
            return;
        }

        $orchestrator->runFull($run);
    }
}
