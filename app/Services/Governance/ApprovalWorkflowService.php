<?php

namespace App\Services\Governance;

use App\Http\Controllers\SitemapController;
use App\Models\ChangeApproval;
use App\Models\RedirectRule;
use App\Models\SeoTemplate;
use App\Models\Setting;
use App\Models\User;
use App\Services\RedirectManagerService;
use App\Services\Seo\RobotsTxtService;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Handles proposal, peer review, rejection, and transactional execution of
 * high-impact CMS changes (robots.txt, redirects, global SEO, headers, privacy).
 */
class ApprovalWorkflowService
{
    public function __construct(
        protected ConfigAuditService $audit,
    ) {}

    public function propose(
        string $section,
        string $targetKey,
        string $summary,
        array $payload,
        ?array $previousPayload = null,
        ?User $requester = null,
    ): ChangeApproval {
        $approval = ChangeApproval::create([
            'section' => $section,
            'target_key' => $targetKey,
            'summary' => $summary,
            'payload' => $payload,
            'previous_payload' => $previousPayload,
            'status' => 'pending_review',
            'requested_by' => $requester?->id,
        ]);

        $this->audit->log(
            section: $section,
            action: 'proposed',
            settingKey: $targetKey,
            oldValue: $previousPayload,
            newValue: $payload,
            entityType: ChangeApproval::class,
            entityId: $approval->id,
            summary: "Approval requested (#{$approval->id}): {$summary}",
            actor: $requester,
        );

        return $approval;
    }

    public function approveAndApply(ChangeApproval $approval, User $reviewer, ?string $notes = null): ChangeApproval
    {
        if (! $reviewer->hasAnyPermission(['governance.approve', '*'])) {
            throw new InvalidArgumentException('Reviewer lacks approval permission.');
        }

        return DB::transaction(function () use ($approval, $reviewer, $notes) {
            $approval = ChangeApproval::query()->lockForUpdate()->findOrFail($approval->getKey());
            if ($approval->status !== 'pending_review') {
                throw new InvalidArgumentException("Approval #{$approval->id} is not pending review.");
            }

            if ($approval->requested_by !== null && (int) $approval->requested_by === (int) $reviewer->id) {
                throw new InvalidArgumentException('Requesters cannot approve their own change proposal.');
            }

            $payload = is_array($approval->payload) ? $approval->payload : [];
            match ($approval->section) {
                'robots_txt' => $this->applyRobotsTxt($payload),
                'seo_global', 'privacy', 'security', 'tracking' => $this->applySettingsBatch($payload),
                'seo_template' => $this->applySeoTemplate($payload),
                'redirect_rule' => $this->applyRedirectRule($payload),
                default => null,
            };

            $approval->update([
                'status' => 'applied',
                'reviewed_by' => $reviewer->id,
                'review_notes' => $notes,
                'reviewed_at' => now(),
                'applied_at' => now(),
            ]);

            $this->audit->log(
                section: $approval->section,
                action: 'approved',
                settingKey: $approval->target_key,
                oldValue: $approval->previous_payload,
                newValue: $payload,
                entityType: ChangeApproval::class,
                entityId: $approval->id,
                summary: "Approved & applied (#{$approval->id}): {$approval->summary}",
                actor: $reviewer,
            );

            return $approval->fresh();
        });
    }

    public function reject(ChangeApproval $approval, User $reviewer, ?string $notes = null): ChangeApproval
    {
        if (! $reviewer->hasAnyPermission(['governance.approve', '*'])) {
            throw new InvalidArgumentException('Reviewer lacks approval permission.');
        }

        return DB::transaction(function () use ($approval, $reviewer, $notes) {
            $approval = ChangeApproval::query()->lockForUpdate()->findOrFail($approval->getKey());
            if ($approval->status !== 'pending_review') {
                throw new InvalidArgumentException("Approval #{$approval->id} is not pending review.");
            }

            $approval->update([
                'status' => 'rejected',
                'reviewed_by' => $reviewer->id,
                'review_notes' => $notes,
                'reviewed_at' => now(),
            ]);

            $this->audit->log(
                section: $approval->section,
                action: 'rejected',
                settingKey: $approval->target_key,
                oldValue: $approval->previous_payload,
                newValue: $approval->payload,
                entityType: ChangeApproval::class,
                entityId: $approval->id,
                summary: "Rejected change (#{$approval->id}): {$approval->summary}".($notes ? " — {$notes}" : ''),
                actor: $reviewer,
            );

            return $approval->fresh();
        });
    }

    /**
     * Redact sensitive secret keys before rendering approval payloads in UI or logs.
     */
    public static function redactPayload(?array $payload): array
    {
        if (! is_array($payload)) {
            return [];
        }

        $out = [];
        foreach ($payload as $k => $v) {
            if (is_string($k) && SettingsService::isSecretKey($k)) {
                $out[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $out[$k] = self::redactPayload($v);
            } else {
                $out[$k] = $v;
            }
        }

        return $out;
    }

    /**
     * Roll back a previously applied approval to its captured previous_payload snapshot.
     */
    public function rollback(ChangeApproval $approval, User $reviewer, ?string $notes = null): ChangeApproval
    {
        if (! $reviewer->hasAnyPermission(['governance.approve', '*'])) {
            throw new InvalidArgumentException('Reviewer lacks approval permission to roll back changes.');
        }

        return DB::transaction(function () use ($approval, $reviewer, $notes) {
            $approval = ChangeApproval::query()->lockForUpdate()->findOrFail($approval->getKey());
            if ($approval->status !== 'applied') {
                throw new InvalidArgumentException("Only applied approvals can be rolled back (status is '{$approval->status}').");
            }

            $previous = is_array($approval->previous_payload) ? $approval->previous_payload : [];
            $isNewRedirectRollback = $approval->section === 'redirect_rule'
                && $previous === []
                && ! empty($approval->payload['source_path']);

            if ($previous === [] && ! $isNewRedirectRollback) {
                throw new InvalidArgumentException("Approval #{$approval->id} has no captured previous snapshot to restore.");
            }

            if ($isNewRedirectRollback) {
                $source = RedirectRule::normalizePath((string) $approval->payload['source_path']);
                RedirectRule::where('source_path', $source)->delete();
                app(RedirectManagerService::class)->flushCache();
            } else {
                match ($approval->section) {
                    'robots_txt' => $this->applyRobotsTxt($previous),
                    'seo_global', 'privacy', 'security', 'tracking' => $this->applySettingsBatch($previous),
                    'seo_template' => $this->applySeoTemplate($previous),
                    'redirect_rule' => $this->applyRedirectRule($previous),
                    default => throw new InvalidArgumentException("Rollback not supported for section '{$approval->section}'."),
                };
            }

            $approval->update([
                'status' => 'rolled_back',
                'reviewed_by' => $reviewer->id,
                'review_notes' => trim(($approval->review_notes ? $approval->review_notes.' | ' : '').'Rolled back'.($notes ? ": {$notes}" : '')),
                'reviewed_at' => now(),
            ]);

            $this->audit->log(
                section: $approval->section,
                action: 'rolled_back',
                settingKey: $approval->target_key,
                oldValue: $approval->payload,
                newValue: $previous,
                entityType: ChangeApproval::class,
                entityId: $approval->id,
                summary: "Rolled back applied change (#{$approval->id}): {$approval->summary}",
                actor: $reviewer,
            );

            return $approval->fresh();
        });
    }

    private function applyRobotsTxt(array $payload): void
    {
        if (array_key_exists('robots_txt_content', $payload)) {
            app(RobotsTxtService::class)->persistContent((string) $payload['robots_txt_content']);
        }
        if (array_key_exists('robots_ai_policy', $payload)) {
            Setting::setVal('robots_ai_policy', json_encode($payload['robots_ai_policy']));
        }
        Cache::forget('site_settings_cache');
        app(SettingsService::class)->clearCache();
    }

    private function applySettingsBatch(array $payload): void
    {
        foreach ($payload as $key => $val) {
            if ($key === '_group') {
                continue;
            }
            Setting::setVal((string) $key, is_array($val) ? json_encode($val) : (string) $val);
        }
        Cache::forget('site_settings_cache');
        Cache::forget('site_home_cache');
        Cache::forget('site_llms_txt');
        Cache::forget('site_llms_full_txt');
        SitemapController::flushAllSitemapCaches();
        app(SettingsService::class)->clearCache();
    }

    private function applySeoTemplate(array $payload): void
    {
        $contentType = (string) ($payload['content_type'] ?? '');
        if ($contentType === '') {
            return;
        }

        SeoTemplate::updateOrCreate(
            ['content_type' => $contentType],
            collect($payload)->except('content_type')->all()
        );
        SitemapController::flushAllSitemapCaches();
    }

    private function applyRedirectRule(array $payload): void
    {
        $source = RedirectRule::normalizePath((string) ($payload['source_path'] ?? ''));
        $statusCode = (int) ($payload['status_code'] ?? 301);
        $target = $statusCode === 410 ? '' : trim((string) ($payload['target_path'] ?? ''));

        if ($statusCode !== 410 && $target !== '') {
            if (! str_starts_with($target, '/') && ! filter_var($target, FILTER_VALIDATE_URL)) {
                throw new InvalidArgumentException('Invalid redirect target URL.');
            }
            $loopCheck = app(RedirectManagerService::class)->detectLoopOrChain($source, $target, null, $statusCode);
            if (! empty($loopCheck['is_loop'])) {
                throw new InvalidArgumentException((string) ($loopCheck['message'] ?? 'Redirect rule creates a loop.'));
            }
        }

        RedirectRule::updateOrCreate(
            ['source_path' => $source],
            [
                'target_path' => $target,
                'status_code' => $statusCode,
                'is_active' => true,
                'notes' => $payload['notes'] ?? null,
                'source_type' => $payload['source_type'] ?? 'approved',
                'created_by' => $payload['created_by'] ?? null,
            ]
        );

        app(RedirectManagerService::class)->flushCache();
    }
}
