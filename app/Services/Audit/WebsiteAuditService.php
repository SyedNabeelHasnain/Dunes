<?php

namespace App\Services\Audit;

use App\Models\AuditIssue;
use App\Models\AuditIssueEvent;
use App\Models\AuditRun;
use App\Models\BlogPost;
use App\Models\LegalPage;
use App\Models\Page;
use App\Models\Tour;
use App\Models\User;
use App\Models\WikiArticle;
use App\Services\Audit\Checkers\AccessibilityChecker;
use App\Services\Audit\Checkers\AiReadinessChecker;
use App\Services\Audit\Checkers\ContentQualityChecker;
use App\Services\Audit\Checkers\InfrastructureChecker;
use App\Services\Audit\Checkers\PerformanceChecker;
use App\Services\Audit\Checkers\PrivacyChecker;
use App\Services\Audit\Checkers\SecurityChecker;
use App\Services\Audit\Checkers\SeoAuditChecker;
use App\Services\Audit\Checkers\StructuredDataChecker;
use App\Services\Audit\Checkers\TechnicalSeoChecker;
use App\Services\Audit\Checkers\UxChecker;
use App\Services\Http\InternalHttpProbeService;
use App\Support\SchemaCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WebsiteAuditService
{
    public function __construct(
        protected ?InternalHttpProbeService $probeService = null,
    ) {}

    /**
     * Normalized 11-discipline Category Weights (Total = 1.00 / 100%).
     */
    protected const CATEGORY_WEIGHTS = [
        'technical_seo' => 0.14,
        'seo' => 0.14,
        'performance' => 0.14,
        'security' => 0.14,
        'accessibility' => 0.10,
        'structured_data' => 0.08,
        'ai_readiness' => 0.08,
        'privacy' => 0.06,
        'content_quality' => 0.05,
        'ux' => 0.04,
        'infrastructure' => 0.03,
    ];

    protected const SEVERITY_PENALTIES = [
        'critical' => 20,
        'high' => 10,
        'medium' => 5,
        'low' => 2,
        'info' => 0,
    ];

    protected const CHECKERS_BY_CATEGORY = [
        'technical_seo' => TechnicalSeoChecker::class,
        'seo' => SeoAuditChecker::class,
        'performance' => PerformanceChecker::class,
        'security' => SecurityChecker::class,
        'accessibility' => AccessibilityChecker::class,
        'ai_readiness' => AiReadinessChecker::class,
        'structured_data' => StructuredDataChecker::class,
        'content_quality' => ContentQualityChecker::class,
        'privacy' => PrivacyChecker::class,
        'ux' => UxChecker::class,
        'infrastructure' => InfrastructureChecker::class,
    ];

    /**
     * Execute a full, incremental (delta-aware), or single-URL multi-discipline audit,
     * persist issues with fingerprints, carry over triage state, and record audit issue events.
     */
    public function runAudit(string $scanType = 'full', ?int $triggeredBy = null, array $context = []): AuditRun
    {
        $startTime = microtime(true);
        $previousRun = $this->getLatestRun($scanType) ?: $this->getLatestRun();
        $existingRunId = isset($context['existing_run_id']) ? (int) $context['existing_run_id'] : null;

        $probePaths = $this->determineProbePaths($scanType, $context['target_url'] ?? null, $previousRun);
        $probedPages = $context['probed_pages'] ?? $this->probeInternalUrls($probePaths);

        $checkerContext = array_merge($context, [
            'scan_type' => $scanType,
            'probed_pages' => $probedPages,
            'since' => ($scanType === 'incremental' && $previousRun?->created_at) ? $previousRun->created_at : null,
        ]);

        $allIssues = [];
        $checksSummary = [];
        foreach (self::CHECKERS_BY_CATEGORY as $catKey => $checkerClass) {
            $checksSummary[$catKey] = ['executed' => 1, 'failed_findings' => 0, 'status' => 'passed'];
            try {
                $checker = app($checkerClass);
                $results = $checker->run($checkerContext);
                foreach ($results as $issueData) {
                    $allIssues[] = $issueData;
                }
            } catch (\Throwable $e) {
                $checksSummary[$catKey]['status'] = 'error';
                $allIssues[] = [
                    'category' => 'infrastructure',
                    'subcategory' => 'checker_runtime',
                    'check_key' => 'audit_checker_exception',
                    'title' => 'Checker Execution Error: '.class_basename($checkerClass),
                    'description' => 'An internal exception occurred while running this module checker.',
                    'severity' => 'low',
                    'verification_type' => 'automated',
                    'affected_url' => url('/admin/audit'),
                    'evidence' => $e->getMessage(),
                    'recommended_action' => 'Inspect application logs for full stack trace.',
                ];
            }
        }

        // Deduplicate identical findings within same scan using canonical fingerprint
        $deduped = [];
        foreach ($allIssues as $iss) {
            $fp = AuditIssue::makeFingerprint(
                (string) ($iss['check_key'] ?? 'generic_check'),
                $iss['affected_url'] ?? null,
                $iss['title'] ?? ''
            );
            $iss['issue_fingerprint'] = $fp;
            $deduped[$fp] = $iss;
        }
        $allIssues = array_values($deduped);

        $severityCounts = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0];
        $categoryCounts = [];
        foreach (array_keys(self::CATEGORY_WEIGHTS) as $cat) {
            $categoryCounts[$cat] = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0, 'total' => 0];
        }

        foreach ($allIssues as $issue) {
            $sev = strtolower((string) ($issue['severity'] ?? 'info'));
            $cat = strtolower((string) ($issue['category'] ?? 'seo'));

            if (! isset($severityCounts[$sev])) {
                $sev = 'info';
            }
            if (! isset($categoryCounts[$cat])) {
                $categoryCounts[$cat] = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0, 'total' => 0];
            }

            $severityCounts[$sev]++;
            $categoryCounts[$cat][$sev]++;
            $categoryCounts[$cat]['total']++;
            if (isset($checksSummary[$cat])) {
                $checksSummary[$cat]['failed_findings']++;
                $checksSummary[$cat]['status'] = 'findings_detected';
            }
        }

        $categoryScores = [];
        $compositeScore = 0.0;

        foreach (self::CATEGORY_WEIGHTS as $cat => $weight) {
            $crit = $categoryCounts[$cat]['critical'] ?? 0;
            $high = $categoryCounts[$cat]['high'] ?? 0;
            $med = $categoryCounts[$cat]['medium'] ?? 0;
            $low = $categoryCounts[$cat]['low'] ?? 0;

            $penalty = ($crit * self::SEVERITY_PENALTIES['critical'])
                + ($high * self::SEVERITY_PENALTIES['high'])
                + ($med * self::SEVERITY_PENALTIES['medium'])
                + ($low * self::SEVERITY_PENALTIES['low']);

            $score = max(0, 100 - $penalty);
            $categoryScores[$cat] = [
                'label' => $this->getCategoryLabel($cat),
                'score' => $score,
                'weight' => round($weight * 100),
                'counts' => $categoryCounts[$cat],
                'checks' => $checksSummary[$cat] ?? ['executed' => 1, 'failed_findings' => $categoryCounts[$cat]['total'], 'status' => $categoryCounts[$cat]['total'] === 0 ? 'passed' : 'findings_detected'],
            ];

            $compositeScore += $score * $weight;
        }

        $overallScore = (int) round(max(0, min(100, $compositeScore)));
        $durationMs = (int) max(1, round((microtime(true) - $startTime) * 1000));

        // Accurate entity count (ZERO fabricated constants)
        $scannedEntities = count($probedPages)
            + Tour::where('status', 'active')->count()
            + BlogPost::where('status', 'published')->count()
            + (SchemaCache::hasTable('wiki_articles') ? WikiArticle::where('status', 'published')->count() : 0)
            + (SchemaCache::hasTable('pages') ? Page::where('status', 'published')->count() : 0)
            + (SchemaCache::hasTable('legal_pages') ? LegalPage::count() : 0);

        // Load previous run issues by fingerprint to carry over triage state (assigned_to, notes, in_progress/ignored)
        $prevByFp = [];
        $hasFingerprintCol = SchemaCache::hasColumn('audit_issues', 'issue_fingerprint');
        $hasSubcategoryCol = SchemaCache::hasColumn('audit_issues', 'subcategory');
        $hasChecksSummaryCol = SchemaCache::hasColumn('audit_runs', 'checks_summary');
        $hasEventsTable = SchemaCache::hasTable('audit_issue_events');

        if ($previousRun) {
            foreach ($previousRun->issues()->get() as $prevIss) {
                $pfp = ($hasFingerprintCol && ! empty($prevIss->issue_fingerprint))
                    ? (string) $prevIss->issue_fingerprint
                    : AuditIssue::makeFingerprint((string) $prevIss->check_key, $prevIss->affected_url, $prevIss->title);
                $prevByFp[$pfp] = $prevIss;
            }
        }

        $actorName = $triggeredBy ? (User::where('id', $triggeredBy)->value('name') ?: 'Staff') : 'System';

        return DB::transaction(function () use (
            $scanType,
            $overallScore,
            $categoryScores,
            $checksSummary,
            $allIssues,
            $severityCounts,
            $scannedEntities,
            $durationMs,
            $triggeredBy,
            $actorName,
            $previousRun,
            $prevByFp,
            $context,
            $existingRunId,
            $hasFingerprintCol,
            $hasSubcategoryCol,
            $hasChecksSummaryCol,
            $hasEventsTable
        ) {
            $runAttributes = [
                'scan_type' => $scanType,
                'status' => 'completed',
                'health_score' => $overallScore,
                'category_scores' => $categoryScores,
                'total_issues_count' => count($allIssues),
                'critical_count' => $severityCounts['critical'],
                'high_count' => $severityCounts['high'],
                'medium_count' => $severityCounts['medium'],
                'low_count' => $severityCounts['low'],
                'info_count' => $severityCounts['info'],
                'scanned_urls_count' => $scannedEntities,
                'duration_ms' => $durationMs,
                'triggered_by' => $triggeredBy,
                'parent_run_id' => $previousRun?->id,
                'target_url' => $context['target_url'] ?? null,
            ];
            if ($hasChecksSummaryCol) {
                $runAttributes['checks_summary'] = $checksSummary;
            }

            if ($existingRunId && ($queuedRun = AuditRun::find($existingRunId))) {
                $queuedRun->update($runAttributes);
                $run = $queuedRun->fresh();
            } else {
                $run = AuditRun::create($runAttributes);
            }

            $currentFingerprints = [];
            if ($allIssues !== []) {
                $now = now();
                $rows = [];
                $eventQueue = [];

                foreach ($allIssues as $iss) {
                    $fp = (string) ($iss['issue_fingerprint'] ?? AuditIssue::makeFingerprint((string) ($iss['check_key'] ?? 'generic_check'), $iss['affected_url'] ?? null, $iss['title'] ?? ''));
                    $currentFingerprints[$fp] = true;

                    $prevMatch = $prevByFp[$fp] ?? null;
                    $carriedStatus = 'open';
                    $carriedAssignee = null;
                    $carriedNotes = null;
                    $eventType = 'detected';

                    if ($prevMatch) {
                        $carriedAssignee = $prevMatch->assigned_to;
                        $carriedNotes = $prevMatch->remediation_notes;
                        if (in_array($prevMatch->status, ['in_progress', 'ignored'], true)) {
                            $carriedStatus = $prevMatch->status;
                            $eventType = 'carried_over';
                        } elseif ($prevMatch->status === 'resolved') {
                            $carriedStatus = 'open';
                            $eventType = 'reopened';
                        } else {
                            $eventType = 'persisted';
                        }
                    }

                    $row = [
                        'audit_run_id' => $run->id,
                        'category' => $iss['category'] ?? 'seo',
                        'check_key' => $iss['check_key'] ?? 'generic_check',
                        'title' => mb_substr((string) ($iss['title'] ?? 'Audit Notice'), 0, 250),
                        'description' => $iss['description'] ?? null,
                        'severity' => $iss['severity'] ?? 'medium',
                        'status' => $carriedStatus,
                        'verification_type' => $iss['verification_type'] ?? 'automated',
                        'affected_url' => $iss['affected_url'] ?? null,
                        'evidence' => $iss['evidence'] ?? null,
                        'recommended_action' => $iss['recommended_action'] ?? null,
                        'assigned_to' => $carriedAssignee,
                        'remediation_notes' => $carriedNotes,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    if ($hasSubcategoryCol) {
                        $row['subcategory'] = $iss['subcategory'] ?? null;
                    }
                    if ($hasFingerprintCol) {
                        $row['issue_fingerprint'] = $fp;
                    }
                    $rows[] = $row;

                    if ($hasEventsTable && in_array($eventType, ['detected', 'reopened'], true)) {
                        $eventQueue[] = [
                            'audit_run_id' => $run->id,
                            'issue_fingerprint' => $fp,
                            'event_type' => $eventType,
                            'old_status' => $prevMatch?->status,
                            'new_status' => $carriedStatus,
                            'actor_id' => $triggeredBy,
                            'actor_name' => $actorName,
                            'notes' => $eventType === 'reopened'
                                ? "Issue recurred in Audit Run #{$run->id} after previously being marked resolved."
                                : "Newly detected in Audit Run #{$run->id}.",
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }

                foreach (array_chunk($rows, 100) as $chunk) {
                    AuditIssue::insert($chunk);
                }

                if ($hasEventsTable && $eventQueue !== []) {
                    foreach (array_chunk($eventQueue, 100) as $eChunk) {
                        AuditIssueEvent::insert($eChunk);
                    }
                }
            }

            // Record resolution events for previously open issues no longer detected
            if ($hasEventsTable && $prevByFp !== []) {
                $resolvedEvents = [];
                $now = now();
                foreach ($prevByFp as $pfp => $prevIss) {
                    if (! isset($currentFingerprints[$pfp]) && $prevIss->status !== 'resolved') {
                        $resolvedEvents[] = [
                            'audit_issue_id' => $prevIss->id,
                            'audit_run_id' => $run->id,
                            'issue_fingerprint' => $pfp,
                            'event_type' => 'resolved_in_scan',
                            'old_status' => $prevIss->status,
                            'new_status' => 'resolved',
                            'actor_id' => $triggeredBy,
                            'actor_name' => $actorName,
                            'notes' => "Verified resolved automatically in Audit Run #{$run->id}.",
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }
                if ($resolvedEvents !== []) {
                    foreach (array_chunk($resolvedEvents, 100) as $rChunk) {
                        AuditIssueEvent::insert($rChunk);
                    }
                }
            }

            return $run;
        });
    }

    /**
     * Re-verify a single audit issue live by re-running its responsible checker against its target URL.
     */
    public function verifyIssue(AuditIssue $issue, ?int $actorId = null): array
    {
        $checkerClass = self::CHECKERS_BY_CATEGORY[$issue->category] ?? null;
        $targetPath = '/';
        if (! empty($issue->affected_url)) {
            $parsedPath = (string) parse_url($issue->affected_url, PHP_URL_PATH);
            if ($parsedPath !== '') {
                $targetPath = '/'.ltrim($parsedPath, '/');
            }
        }

        $probedPages = $this->probeInternalUrls([$targetPath]);
        $stillPresent = false;
        $latestEvidence = null;

        if ($checkerClass && class_exists($checkerClass)) {
            try {
                $findings = app($checkerClass)->run([
                    'scan_type' => 'single_url',
                    'probed_pages' => $probedPages,
                    'single_url' => $targetPath,
                ]);
                $targetFp = $issue->issue_fingerprint ?: AuditIssue::makeFingerprint((string) $issue->check_key, $issue->affected_url, $issue->title);
                foreach ($findings as $f) {
                    $fp = AuditIssue::makeFingerprint((string) ($f['check_key'] ?? ''), $f['affected_url'] ?? null, $f['title'] ?? '');
                    if ($fp === $targetFp || (($f['check_key'] ?? '') === $issue->check_key && (string) ($f['affected_url'] ?? '') === (string) $issue->affected_url)) {
                        $stillPresent = true;
                        $latestEvidence = (string) ($f['evidence'] ?? $issue->evidence);
                        break;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("verifyIssue checker error for #{$issue->id}: ".$e->getMessage());

                return [
                    'verified' => false,
                    'status' => 'error',
                    'message' => 'Re-verification check encountered an error: '.$e->getMessage(),
                ];
            }
        }

        $oldStatus = $issue->status;
        $newStatus = $stillPresent ? ($issue->status === 'resolved' ? 'open' : $issue->status) : 'resolved';
        $verStatus = $stillPresent ? 'still_failing' : 'verified_fixed';

        $updates = [
            'status' => $newStatus,
            'remediated_by' => $actorId ?? $issue->remediated_by,
            'resolved_at' => $newStatus === 'resolved' ? ($issue->resolved_at ?? now()) : null,
        ];
        if (SchemaCache::hasColumn('audit_issues', 'verified_at')) {
            $updates['verified_at'] = now();
            $updates['verified_by'] = $actorId;
            $updates['verification_status'] = $verStatus;
        }
        if ($stillPresent && $latestEvidence) {
            $updates['evidence'] = $latestEvidence;
        }
        $issue->update($updates);

        if (SchemaCache::hasTable('audit_issue_events')) {
            $actorName = $actorId ? (User::where('id', $actorId)->value('name') ?: 'Staff') : 'System';
            AuditIssueEvent::create([
                'audit_issue_id' => $issue->id,
                'audit_run_id' => $issue->audit_run_id,
                'issue_fingerprint' => $issue->issue_fingerprint ?: AuditIssue::makeFingerprint((string) $issue->check_key, $issue->affected_url, $issue->title),
                'event_type' => 'verified',
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'actor_id' => $actorId,
                'actor_name' => $actorName,
                'notes' => $stillPresent
                    ? 'Live re-verification confirmed finding is still present.'
                    : 'Live re-verification confirmed finding is fixed and auto-resolved.',
                'metadata' => ['verification_status' => $verStatus, 'probed_path' => $targetPath],
            ]);
        }

        return [
            'verified' => true,
            'fixed' => ! $stillPresent,
            'verification_status' => $verStatus,
            'status' => $newStatus,
            'message' => $stillPresent
                ? "Issue #{$issue->id} is still failing live verification on {$targetPath}."
                : "Issue #{$issue->id} verified fixed on {$targetPath} and marked resolved!",
        ];
    }

    /**
     * Evaluate a single URL live via the HTTP kernel (used by Editor Live Audit Drawer and CLI).
     */
    public function auditSingleUrl(string $path, bool $persistRun = false, ?int $triggeredBy = null): array
    {
        $startTime = microtime(true);
        $cleanPath = '/'.ltrim((string) parse_url($path, PHP_URL_PATH), '/');

        $probed = $this->probeInternalUrls([$cleanPath]);
        $probe = $probed[$cleanPath] ?? ['status' => 500, 'html' => ''];

        $issues = [];
        foreach ([
            UxChecker::class,
            AccessibilityChecker::class,
            PerformanceChecker::class,
            StructuredDataChecker::class,
            PrivacyChecker::class,
        ] as $checkerClass) {
            try {
                foreach (app($checkerClass)->run(['probed_pages' => [$cleanPath => $probe], 'single_url' => $cleanPath]) as $iss) {
                    $target = (string) ($iss['affected_url'] ?? '');
                    $targetPath = $target !== '' ? '/'.ltrim((string) parse_url($target, PHP_URL_PATH), '/') : '';
                    if ($target === '' || rtrim($targetPath, '/') === rtrim($cleanPath, '/')) {
                        $issues[] = $iss;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('WebsiteAuditService single-URL checker failed for '.class_basename($checkerClass).': '.$e->getMessage());
            }
        }

        // Additional live single-page DOM metadata check
        $html = (string) ($probe['html'] ?? '');
        if ($html !== '') {
            if (! preg_match('/<title>(.*?)<\/title>/is', $html, $tm) || trim($tm[1]) === '') {
                $issues[] = [
                    'category' => 'seo',
                    'check_key' => 'page_missing_title',
                    'title' => 'Rendered Page Missing <title> Tag',
                    'severity' => 'critical',
                    'affected_url' => url($cleanPath),
                    'evidence' => 'Empty or missing <title> element.',
                    'recommended_action' => 'Configure SEO title on item or Content Type Template.',
                ];
            }
            $descContent = '';
            if (preg_match('/<meta\b[^>]*\bname=["\']description["\'][^>]*>/i', $html, $metaTag)
                && preg_match('/\bcontent=["\']([^"\']*)["\']/i', $metaTag[0], $dm)) {
                $descContent = trim(html_entity_decode($dm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            if (mb_strlen($descContent) < 40) {
                $issues[] = [
                    'category' => 'seo',
                    'check_key' => 'page_short_description',
                    'title' => 'Meta Description Missing or Too Short (< 40 chars)',
                    'severity' => 'medium',
                    'affected_url' => url($cleanPath),
                    'evidence' => 'Extracted length: '.mb_strlen($descContent).' chars.',
                    'recommended_action' => 'Write a compelling 120–155 character meta description.',
                ];
            }
            if (! preg_match('/<link[^>]+rel=["\']canonical["\']/i', $html)) {
                $issues[] = [
                    'category' => 'technical_seo',
                    'check_key' => 'page_missing_canonical',
                    'title' => 'Rendered Page Missing <link rel="canonical">',
                    'severity' => 'high',
                    'affected_url' => url($cleanPath),
                    'evidence' => 'No canonical tag found in rendered HTML head.',
                    'recommended_action' => 'Verify canonical tag output in layout header.',
                ];
            }
        }

        // Deduplicate identical single-page findings
        $deduped = [];
        foreach ($issues as $iss) {
            $fp = AuditIssue::makeFingerprint((string) ($iss['check_key'] ?? 'check'), $iss['affected_url'] ?? url($cleanPath), $iss['title'] ?? '');
            $iss['issue_fingerprint'] = $fp;
            $deduped[$fp] = $iss;
        }
        $issues = array_values($deduped);

        $penalty = 0;
        $severityCounts = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0];
        $categoryCounts = [];
        foreach (array_keys(self::CATEGORY_WEIGHTS) as $cat) {
            $categoryCounts[$cat] = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0, 'total' => 0];
        }
        foreach ($issues as $iss) {
            $sev = strtolower((string) ($iss['severity'] ?? 'info'));
            if (! isset($severityCounts[$sev])) {
                $sev = 'info';
            }
            $cat = strtolower((string) ($iss['category'] ?? 'seo'));
            if (! isset($categoryCounts[$cat])) {
                $categoryCounts[$cat] = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0, 'total' => 0];
            }
            $severityCounts[$sev]++;
            $categoryCounts[$cat][$sev]++;
            $categoryCounts[$cat]['total']++;
            $penalty += self::SEVERITY_PENALTIES[$sev] ?? 0;
        }
        $pageScore = max(0, 100 - $penalty);

        $runId = null;
        if ($persistRun) {
            $durationMs = (int) max(1, round((microtime(true) - $startTime) * 1000));
            $previousRun = $this->getLatestRun('single_url') ?: $this->getLatestRun();
            $categoryScores = [];
            foreach (self::CATEGORY_WEIGHTS as $cat => $weight) {
                $catPen = (($categoryCounts[$cat]['critical'] ?? 0) * self::SEVERITY_PENALTIES['critical'])
                    + (($categoryCounts[$cat]['high'] ?? 0) * self::SEVERITY_PENALTIES['high'])
                    + (($categoryCounts[$cat]['medium'] ?? 0) * self::SEVERITY_PENALTIES['medium'])
                    + (($categoryCounts[$cat]['low'] ?? 0) * self::SEVERITY_PENALTIES['low']);
                $categoryScores[$cat] = [
                    'label' => $this->getCategoryLabel($cat),
                    'score' => max(0, 100 - $catPen),
                    'weight' => round($weight * 100),
                    'counts' => $categoryCounts[$cat],
                ];
            }

            $hasFingerprintCol = SchemaCache::hasColumn('audit_issues', 'issue_fingerprint');
            $run = DB::transaction(function () use (
                $pageScore,
                $categoryScores,
                $issues,
                $severityCounts,
                $durationMs,
                $triggeredBy,
                $previousRun,
                $cleanPath,
                $hasFingerprintCol
            ) {
                $run = AuditRun::create([
                    'scan_type' => 'single_url',
                    'status' => 'completed',
                    'health_score' => $pageScore,
                    'category_scores' => $categoryScores,
                    'total_issues_count' => count($issues),
                    'critical_count' => $severityCounts['critical'],
                    'high_count' => $severityCounts['high'],
                    'medium_count' => $severityCounts['medium'],
                    'low_count' => $severityCounts['low'],
                    'info_count' => $severityCounts['info'],
                    'scanned_urls_count' => 1,
                    'duration_ms' => $durationMs,
                    'triggered_by' => $triggeredBy,
                    'parent_run_id' => $previousRun?->id,
                    'target_url' => $cleanPath,
                ]);

                if ($issues !== []) {
                    $now = now();
                    $rows = [];
                    foreach ($issues as $iss) {
                        $row = [
                            'audit_run_id' => $run->id,
                            'category' => $iss['category'] ?? 'seo',
                            'check_key' => $iss['check_key'] ?? 'generic_check',
                            'title' => mb_substr((string) ($iss['title'] ?? 'Audit Notice'), 0, 250),
                            'description' => $iss['description'] ?? null,
                            'severity' => $iss['severity'] ?? 'medium',
                            'status' => 'open',
                            'verification_type' => $iss['verification_type'] ?? 'automated',
                            'affected_url' => $iss['affected_url'] ?? url($cleanPath),
                            'evidence' => $iss['evidence'] ?? null,
                            'recommended_action' => $iss['recommended_action'] ?? null,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                        if ($hasFingerprintCol) {
                            $row['issue_fingerprint'] = $iss['issue_fingerprint'] ?? AuditIssue::makeFingerprint((string) ($iss['check_key'] ?? 'generic_check'), $iss['affected_url'] ?? url($cleanPath), $iss['title'] ?? '');
                        }
                        $rows[] = $row;
                    }
                    foreach (array_chunk($rows, 100) as $chunk) {
                        AuditIssue::insert($chunk);
                    }
                }

                return $run;
            });
            $runId = $run->id;
        }

        return [
            'url' => url($cleanPath),
            'path' => $cleanPath,
            'http_status' => (int) ($probe['status'] ?? 200),
            'health_score' => $pageScore,
            'issues_count' => count($issues),
            'issues' => $issues,
            'run_id' => $runId,
        ];
    }

    /**
     * Compare current audit run with a baseline previous run to report improvements, regressions, and category deltas.
     */
    public function compareRuns(AuditRun $current, ?AuditRun $previous): ?array
    {
        if (! $previous || $previous->id === $current->id) {
            return null;
        }

        $current->loadMissing('issues');
        $previous->loadMissing('issues');

        $sig = fn (AuditIssue $i): string => (! empty($i->issue_fingerprint))
            ? (string) $i->issue_fingerprint
            : AuditIssue::makeFingerprint((string) $i->check_key, $i->affected_url, $i->title);

        $currMap = $current->issues->keyBy($sig);
        $prevMap = $previous->issues->keyBy($sig);

        $newKeys = array_diff(array_keys($currMap->all()), array_keys($prevMap->all()));
        $resolvedKeys = array_diff(array_keys($prevMap->all()), array_keys($currMap->all()));

        $categoryDeltas = [];
        $currCats = is_array($current->category_scores) ? $current->category_scores : [];
        $prevCats = is_array($previous->category_scores) ? $previous->category_scores : [];
        foreach ($currCats as $catKey => $catData) {
            $currScore = (int) ($catData['score'] ?? 100);
            $prevScore = (int) ($prevCats[$catKey]['score'] ?? $currScore);
            $categoryDeltas[$catKey] = $currScore - $prevScore;
        }

        return [
            'previous_run_id' => $previous->id,
            'previous_scan_type' => $previous->scan_type,
            'previous_score' => $previous->health_score,
            'score_delta' => $current->health_score - $previous->health_score,
            'category_deltas' => $categoryDeltas,
            'new_count' => count($newKeys),
            'resolved_count' => count($resolvedKeys),
            'new_issues' => collect($newKeys)->map(fn ($k) => $currMap->get($k))->filter()->take(15)->values(),
            'resolved_issues' => collect($resolvedKeys)->map(fn ($k) => $prevMap->get($k))->filter()->take(15)->values(),
        ];
    }

    public function getLatestRun(?string $scanType = null): ?AuditRun
    {
        $query = AuditRun::where('status', 'completed');
        if ($scanType !== null) {
            $query->where('scan_type', $scanType);
        }

        return $query->latest('id')->first();
    }

    public function getCategoryLabel(string $category): string
    {
        return match ($category) {
            'technical_seo' => 'Technical SEO & Crawlability',
            'seo' => 'On-Page SEO & Metadata',
            'performance' => 'Performance & Core Web Vitals',
            'security' => 'Security & OWASP Top 10:2025',
            'accessibility' => 'Accessibility (WCAG 2.2 AA)',
            'ai_readiness' => 'AI Readiness & GEO / LLMO',
            'structured_data' => 'Structured Data (Schema.org)',
            'content_quality' => 'Content Quality & E-E-A-T',
            'privacy' => 'Privacy & Consent Compliance',
            'ux' => 'UX & Error Recovery',
            'infrastructure' => 'Infrastructure & Queue Health',
            default => ucwords(str_replace('_', ' ', $category)),
        };
    }

    public function getScoringMethodology(): array
    {
        $weights = [];
        foreach (self::CATEGORY_WEIGHTS as $key => $weight) {
            $weights[] = [
                'key' => $key,
                'label' => $this->getCategoryLabel($key),
                'weight_pct' => (int) round($weight * 100),
            ];
        }

        return [
            'formula' => 'Category Score = max(0, 100 - (20 * Critical) - (10 * High) - (5 * Medium) - (2 * Low))',
            'penalties' => self::SEVERITY_PENALTIES,
            'weights' => $weights,
            'classification_guide' => [
                'automated' => '100% deterministic verification directly against live DOM, HTTP headers, schemas, or database state.',
                'partial_automated' => 'Programmatically detected signals requiring contextual human editorial validation.',
                'manual_review' => 'Architectural or UX/screen-reader guidelines where full sign-off requires human QA.',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    private function determineProbePaths(string $scanType, ?string $targetUrl = null, ?AuditRun $previousRun = null): array
    {
        if ($scanType === 'single_url' && $targetUrl) {
            return ['/'.ltrim((string) parse_url($targetUrl, PHP_URL_PATH), '/')];
        }

        $paths = ['/', '/tours', '/about', '/blog', '/wiki'];

        // Delta-aware incremental probing: prioritize entities modified since the last completed run
        if ($scanType === 'incremental' && $previousRun?->created_at) {
            $since = $previousRun->created_at;
            foreach (Tour::where('status', 'active')->where('updated_at', '>', $since)->limit(5)->pluck('slug') as $slug) {
                $paths[] = '/'.ltrim((string) $slug, '/');
            }
            foreach (BlogPost::where('status', 'published')->where('updated_at', '>', $since)->limit(5)->pluck('slug') as $slug) {
                $paths[] = '/blog/'.ltrim((string) $slug, '/');
            }

            return array_values(array_unique($paths));
        }

        if ($scanType === 'full') {
            $paths[] = '/contact';
            $paths[] = '/faq';
            $paths[] = '/terms-and-conditions';

            $tourLimit = app()->runningUnitTests() ? 2 : 5;
            $blogLimit = app()->runningUnitTests() ? 2 : 5;
            foreach (Tour::where('status', 'active')->orderBy('priority')->limit($tourLimit)->pluck('slug') as $slug) {
                $paths[] = '/'.ltrim((string) $slug, '/');
            }
            foreach (BlogPost::where('status', 'published')->latest('id')->limit($blogLimit)->pluck('slug') as $slug) {
                $paths[] = '/blog/'.ltrim((string) $slug, '/');
            }
            if (! app()->runningUnitTests() && SchemaCache::hasTable('wiki_articles')) {
                foreach (WikiArticle::where('status', 'published')->with('pillar')->latest('id')->limit(2)->get() as $wa) {
                    if ($wa->pillar) {
                        $paths[] = '/wiki/'.ltrim((string) $wa->pillar->slug, '/').'/'.ltrim((string) $wa->slug, '/');
                    }
                }
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * Execute clean internal GET sub-requests without disturbing the outer HTTP request or auth session.
     *
     * @param  list<string>  $paths
     * @return array<string, array{status:int, html:string}>
     */
    private function probeInternalUrls(array $paths): array
    {
        return ($this->probeService ?? app(InternalHttpProbeService::class))->probePaths($paths);
    }
}
