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

    public function failed(\Throwable $exception): void
    {
        \Illuminate\Support\Facades\Log::error('RunAutoBlogPipelineJob failed', [
            'run_id' => $this->runId,
            'error' => $exception->getMessage(),
        ]);

        try {
            $run = AutoBlogRun::find($this->runId);
            if ($run && ! $run->isTerminal()) {
                $run->update([
                    'status' => 'failed',
                    'error_message' => \Illuminate\Support\Str::limit($exception->getMessage(), 500),
                    'completed_at' => now(),
                ]);
            }
        } catch (\Throwable) {
            // Best-effort status persistence
        }
    }
}
