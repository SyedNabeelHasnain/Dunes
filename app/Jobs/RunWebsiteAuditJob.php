<?php

namespace App\Jobs;

use App\Models\AuditRun;
use App\Services\Audit\WebsiteAuditService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class RunWebsiteAuditJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 240;

    public function __construct(
        public string $scanType = 'full',
        public ?int $triggeredBy = null,
        public array $context = [],
        public ?int $pendingRunId = null,
    ) {}

    public function handle(WebsiteAuditService $auditService): void
    {
        $auditService->runAudit($this->scanType, $this->triggeredBy, array_merge($this->context, [
            'existing_run_id' => $this->pendingRunId,
        ]));
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('RunWebsiteAuditJob failed: '.$exception->getMessage());
        if ($this->pendingRunId) {
            try {
                AuditRun::where('id', $this->pendingRunId)->update([
                    'status' => 'failed',
                    'summary_notes' => 'Queued audit failed: '.mb_substr($exception->getMessage(), 0, 450),
                ]);
            } catch (\Throwable $e) {
                Log::warning('RunWebsiteAuditJob failed to persist failed status', ['run_id' => $this->pendingRunId, 'error' => $e->getMessage()]);
            }
        }
    }
}
