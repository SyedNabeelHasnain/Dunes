<?php

namespace App\Console\Commands;

use App\Models\AutoBlogRun;
use App\Services\AutoBlog\AutoBlogPipelineOrchestrator;
use Illuminate\Console\Command;

class RunAutoBlogCommand extends Command
{
    protected $signature = 'blog:auto-generate
        {--scheduled : Run only when automation is enabled and a scheduled Dubai slot is due}
        {--dry-run : Execute full pipeline and keep resulting blog post as draft}
        {--resume= : Resume a specific failed/paused AutoBlogRun ID}
        {--count=1 : Number of posts to generate in manual mode}';

    protected $description = 'Run the Autonomous Intelligent Blog Engine (UAE Trends + Niche Keywords + Quality Gates + DAM + Multi-Language RTL)';

    public function handle(AutoBlogPipelineOrchestrator $orchestrator): int
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        if ($resumeId = $this->option('resume')) {
            $run = AutoBlogRun::find((int) $resumeId);
            if (! $run) {
                $this->error("AutoBlogRun #{$resumeId} not found.");

                return self::FAILURE;
            }
            $run->update(['status' => 'running', 'error_message' => null, 'completed_at' => null]);
            $this->info("Resuming AutoBlogRun #{$run->id} from stage [{$run->current_stage}]...");
            $finished = $orchestrator->runFull($run);
            $this->renderSummary($finished);

            return in_array($finished->status, ['published', 'awaiting_approval', 'dry_run_completed'], true)
                ? self::SUCCESS
                : self::FAILURE;
        }

        if ($this->option('scheduled')) {
            if (! $orchestrator->isDueNow()) {
                $this->line('Autonomous Blog Engine: Not due right now (disabled, outside schedule slot, or daily cap reached).');

                return self::SUCCESS;
            }

            $run = $orchestrator->createRun('scheduled', null);
            $this->info("Started scheduled AutoBlogRun #{$run->id}...");
            $finished = $orchestrator->runFull($run);
            $this->renderSummary($finished);

            return in_array($finished->status, ['published', 'awaiting_approval'], true)
                ? self::SUCCESS
                : self::FAILURE;
        }

        $count = max(1, min(5, (int) $this->option('count')));
        $trigger = $this->option('dry-run') ? 'dry_run' : 'manual';
        $allOk = true;

        for ($i = 1; $i <= $count; $i++) {
            $run = $orchestrator->createRun($trigger, null);
            $this->info("Running {$trigger} AutoBlogRun #{$run->id} ({$i}/{$count})...");
            $finished = $orchestrator->runFull($run);
            $this->renderSummary($finished);
            if (! in_array($finished->status, ['published', 'awaiting_approval', 'dry_run_completed'], true)) {
                $allOk = false;
            }
        }

        return $allOk ? self::SUCCESS : self::FAILURE;
    }

    protected function renderSummary(AutoBlogRun $run): void
    {
        $title = $run->chosen_topic_json['title'] ?? 'N/A';
        $score = $run->overall_quality_score ?? 'N/A';
        $this->line("Run #{$run->id} -> Status: {$run->status} | Stage: {$run->current_stage} | Score: {$score}/100 | Title: {$title}");
        if ($run->error_message) {
            $this->warn('Error: ' . $run->error_message);
        }
    }
}
