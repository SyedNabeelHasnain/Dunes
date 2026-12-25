<?php

namespace App\Jobs;

use App\Models\AutoBlogRun;
use App\Services\AutoBlog\AutoBlogPipelineOrchestrator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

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
        Log::error('RunAutoBlogPipelineJob failed', [
            'run_id' => $this->runId,
            'error' => $exception->getMessage(),
        ]);

        try {
            $run = AutoBlogRun::find($this->runId);
            if ($run && ! $run->isTerminal()) {
                $run->update([
                    'status' => 'failed',
                    'error_message' => Str::limit($exception->getMessage(), 500),
                    'completed_at' => now(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('RunAutoBlogPipelineJob failed to persist failed status', ['run_id' => $this->runId, 'error' => $e->getMessage()]);
        }
    }
}
