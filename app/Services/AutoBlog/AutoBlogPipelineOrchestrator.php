<?php

namespace App\Services\AutoBlog;

use App\Http\Controllers\SitemapController;
use App\Models\AutoBlogRun;
use App\Models\AutoBlogRunStep;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\BlogPostFaq;
use App\Models\BlogTag;
use App\Models\Language;
use App\Models\SeoMetadata;
use App\Services\IndexNowService;
use App\Services\NotificationManagementService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class AutoBlogPipelineOrchestrator
{
    public function __construct(
        protected AutoBlogSettingsService $settings,
        protected DubaiTrendDiscoveryService $trendService,
        protected NicheKeywordSelectorService $keywordService,
        protected BlogEditorialGeneratorService $generator,
        protected BlogQualityGateService $qualityGate,
        protected BlogUniquenessService $uniqueness,
        protected BlogUxEnhancerService $uxEnhancer,
        protected StockImageAcquisitionService $stockMedia,
        protected BlogMultiLocaleTranslatorService $translator,
        protected BlogLocaleVerificationService $localeVerifier,
        protected IndexNowService $indexNow
    ) {}

    /**
     * Create a new queued run record ready for step-by-step or full execution.
     */
    public function createRun(string $triggerType = 'manual', ?int $userId = null): AutoBlogRun
    {
        return AutoBlogRun::create([
            'run_uuid' => (string) Str::uuid(),
            'trigger_type' => $triggerType,
            'triggered_by' => $userId,
            'status' => 'running',
            'current_stage' => 'fetching_trends',
            'attempts_count' => 0,
            'max_attempts' => max(1, min(6, (int) $this->settings->get('auto_blog_max_topic_attempts', '4'))),
            'started_at' => now(),
        ]);
    }

    /**
     * Execute the complete pipeline sequentially until reaching a terminal state (CLI / Queue worker).
     */
    public function runFull(AutoBlogRun $run): AutoBlogRun
    {
        $guard = 0;
        while (! $run->isTerminal() && $guard < 40) {
            $run = $this->advanceOneStage($run);
            $guard++;
        }

        if (! $run->isTerminal()) {
            $this->failRun($run, 'Pipeline safety step limit reached.');
        }

        return $run->fresh(['steps', 'blogPost']);
    }

    /**
     * Advance exactly ONE pipeline stage and persist full state (Hostinger 504-proof AJAX runner).
     */
    public function advanceOneStage(AutoBlogRun $run): AutoBlogRun
    {
        $run->refresh();
        if ($run->isTerminal()) {
            return $run;
        }

        if ($run->status === 'queued') {
            $run->update(['status' => 'running', 'started_at' => $run->started_at ?: now()]);
        }

        $stage = $run->current_stage ?: 'fetching_trends';
        $started = microtime(true);

        try {
            match ($stage) {
                'fetching_trends' => $this->stageFetchingTrends($run, $started),
                'selecting_keywords' => $this->stageSelectingKeywords($run, $started),
                'ideating_and_drafting' => $this->stageIdeatingAndDrafting($run, $started),
                'critiquing_draft' => $this->stageCritiquingDraft($run, $started),
                'deduplicating' => $this->stageDeduplicating($run, $started),
                'polishing_ux' => $this->stagePolishingUx($run, $started),
                'acquiring_media' => $this->stageAcquiringMedia($run, $started),
                'final_qa' => $this->stageFinalQa($run, $started),
                'translating' => $this->stageTranslating($run, $started),
                'testing_locales' => $this->stageTestingLocales($run, $started),
                'publishing' => $this->stagePublishing($run, $started),
                default => $this->failRun($run, "Unknown pipeline stage [{$stage}]."),
            };
        } catch (\Throwable $e) {
            Log::error("AutoBlogRun #{$run->id} failed at stage [{$stage}]: " . $e->getMessage(), ['exception' => $e]);
            $this->recordStep($run, $stage, 'failed', $started, null, mb_substr($e->getMessage(), 0, 300));
            $this->failRun($run, "[{$stage}] " . $e->getMessage());
        }

        return $run->fresh(['steps', 'blogPost']);
    }

    /**
     * Determine whether scheduled cron should launch a new run right now (Asia/Dubai schedule slots & daily cap).
     */
    public function isDueNow(): bool
    {
        if (! $this->settings->isEnabled()) {
            return false;
        }

        $tz = (string) $this->settings->get('auto_blog_timezone', 'Asia/Dubai');
        $nowLocal = now($tz);

        // Active weekday guard
        $activeDays = array_filter(array_map('trim', explode(',', strtolower((string) $this->settings->get('auto_blog_active_days', 'mon,tue,wed,thu,fri,sat,sun')))));
        $todayDay = strtolower($nowLocal->format('D'));
        if (! empty($activeDays) && ! in_array($todayDay, $activeDays, true)) {
            return false;
        }

        // Prevent overlapping active runs
        $hasRunning = AutoBlogRun::whereIn('status', ['queued', 'running'])
            ->where('created_at', '>=', now()->subMinutes(45))
            ->exists();
        if ($hasRunning) {
            return false;
        }

        // Daily target cap
        $postsPerDay = max(1, min(5, (int) $this->settings->get('auto_blog_posts_per_day', '1')));
        $todayStartUtc = $nowLocal->copy()->startOfDay()->setTimezone(config('app.timezone', 'UTC'));

        $runsToday = AutoBlogRun::where('trigger_type', 'scheduled')
            ->where('created_at', '>=', $todayStartUtc)
            ->whereIn('status', ['published', 'awaiting_approval', 'running', 'queued'])
            ->count();

        if ($runsToday >= $postsPerDay) {
            return false;
        }

        // Match scheduled HH:MM slots (due if slot time has passed today and fewer runs completed than passed slots)
        $slots = $this->settings->getScheduleTimes();
        sort($slots);
        $currentHm = $nowLocal->format('H:i');
        $dueSlotsCount = 0;
        foreach (array_slice($slots, 0, $postsPerDay) as $slot) {
            if ($currentHm >= $slot) {
                $dueSlotsCount++;
            }
        }

        return $dueSlotsCount > $runsToday;
    }

    /**
     * One-click Human Approval publish for runs waiting in the Approval Queue.
     */
    public function approveAndPublish(AutoBlogRun $run, ?int $approverId = null): BlogPost
    {
        $post = $run->blogPost;
        if (! $post) {
            throw new \RuntimeException('No draft blog post attached to this run.');
        }

        // Final safety check across all active locales before going live
        $verify = $this->localeVerifier->verifyAllActiveLocales($post);
        $run->verification_report_json = $verify;
        if (! $verify['all_passed']) {
            $run->save();
            throw new \RuntimeException('Locale verification failed for: ' . implode(', ', $verify['failed_locales']));
        }

        $this->publishBlogPostAtomically($run, $post, $approverId);

        return $post->fresh();
    }

    protected function stageFetchingTrends(AutoBlogRun $run, float $started): void
    {
        $trends = $this->trendService->selectTopThreeTrends($run, false);
        if (empty($trends)) {
            throw new \RuntimeException('No safe UAE trending topics could be acquired.');
        }

        $run->selected_trends_json = $trends;
        $run->current_stage = 'selecting_keywords';
        $run->save();

        $labels = implode(' | ', array_column($trends, 'keyword'));
        $this->recordStep($run, 'fetching_trends', 'passed', $started, null, 'Selected 3 UAE trends: ' . mb_substr($labels, 0, 240), ['trends' => $trends]);
    }

    protected function stageSelectingKeywords(AutoBlogRun $run, float $started): void
    {
        $keywords = $this->keywordService->selectRandomKeywords(3);
        $run->selected_niche_keywords_json = $keywords;
        $run->current_stage = 'ideating_and_drafting';
        $run->save();

        $labels = implode(' | ', array_column($keywords, 'keyword'));
        $this->recordStep($run, 'selecting_keywords', 'passed', $started, null, 'Sampled 3 CMS niche keywords: ' . mb_substr($labels, 0, 240), ['keywords' => $keywords]);
    }

    protected function stageIdeatingAndDrafting(AutoBlogRun $run, float $started): void
    {
        $nextAttempt = (int) $run->attempts_count + 1;
        if ($nextAttempt > (int) $run->max_attempts) {
            $run->status = 'aborted';
            $run->error_message = "Aborted after {$run->attempts_count} topic attempts failed hard quality/uniqueness checks.";
            $run->completed_at = now();
            $run->save();
            $this->recordStep($run, 'ideating_and_drafting', 'failed', $started, null, $run->error_message);

            return;
        }

        $run->attempts_count = $nextAttempt;
        $run->save();

        // Collect previous rejection reasons so LLM pivots away from failed angles
        $rejectedReasons = $run->steps()
            ->whereIn('status', ['retried', 'failed'])
            ->whereIn('stage_key', ['critiquing_draft', 'deduplicating', 'final_qa'])
            ->pluck('summary')
            ->filter()
            ->values()
            ->all();

        $draft = $this->generator->generateDraft(
            (array) $run->selected_trends_json,
            (array) $run->selected_niche_keywords_json,
            $rejectedReasons,
            $run
        );

        $run->chosen_topic_json = [
            'title' => $draft['title'],
            'slug' => $draft['slug'],
            'focus_keyword' => $draft['focus_keyword'],
            'category_slug' => $draft['category_slug'],
            'topic_angle' => $draft['topic_angle'],
            'attempt' => $nextAttempt,
        ];
        $run->draft_payload_json = $draft;
        $run->current_stage = 'critiquing_draft';
        $run->save();

        $wc = $this->qualityGate->countWords($this->qualityGate->extractProseText((string) ($draft['content_html'] ?? '')));
        $this->recordStep($run, 'ideating_and_drafting', 'passed', $started, null, "Attempt #{$nextAttempt}: Drafted '{$draft['title']}' ({$wc} words).", ['slug' => $draft['slug'], 'word_count' => $wc]);
    }

    protected function stageCritiquingDraft(AutoBlogRun $run, float $started): void
    {
        $draft = (array) $run->draft_payload_json;
        $trends = (array) $run->selected_trends_json;
        $niche = (array) $run->selected_niche_keywords_json;

        $det = $this->qualityGate->evaluateDeterministic($draft, $trends, $niche, false);
        $critique = $this->qualityGate->evaluateEditorialCritique($draft, $trends, $niche, $run);

        $combinedIssues = array_values(array_unique(array_merge($det['errors'], $critique['issues'])));

        // If topic angle is sound but prose had minor issues, run one targeted editorial polish pass immediately
        if ((! $det['passed'] || $critique['verdict'] === 'revise_prose') && $critique['verdict'] !== 'reject_topic') {
            $revised = $this->generator->reviseDraft($draft, $combinedIssues, $trends, $niche, $run);
            $revised = $this->uxEnhancer->enhanceDraft($revised);
            $det = $this->qualityGate->evaluateDeterministic($revised, $trends, $niche, false);
            $critique = $this->qualityGate->evaluateEditorialCritique($revised, $trends, $niche, $run);
            $draft = $revised;
            $run->draft_payload_json = $draft;
        }

        $report = [
            'deterministic' => $det,
            'editorial_critique' => $critique,
            'overall_score' => $critique['overall_score'],
            'passed' => $det['passed'] && $critique['passed'],
        ];
        $run->quality_report_json = $report;

        if (! $report['passed']) {
            $reason = mb_substr(implode(' | ', array_slice(array_merge($det['errors'], $critique['issues']), 0, 3)) ?: $critique['summary'], 0, 280);
            $run->current_stage = 'ideating_and_drafting';
            $run->save();
            $this->recordStep($run, 'critiquing_draft', 'retried', $started, $critique['overall_score'], "Rejected topic/draft (score {$critique['overall_score']}/100): {$reason}", $report);

            return;
        }

        $run->current_stage = 'deduplicating';
        $run->save();
        $this->recordStep($run, 'critiquing_draft', 'passed', $started, $critique['overall_score'], "Approved by human-editor & hard gate ({$critique['overall_score']}/100, {$det['word_count']} words).", $report);
    }

    protected function stageDeduplicating(AutoBlogRun $run, float $started): void
    {
        $draft = (array) $run->draft_payload_json;
        $report = $this->uniqueness->verifyUniqueness($draft, $run);
        $run->uniqueness_report_json = $report;

        if (! $report['is_unique']) {
            $reason = mb_substr(implode(' | ', (array) $report['collisions']), 0, 280);
            $run->current_stage = 'ideating_and_drafting';
            $run->save();
            $this->recordStep($run, 'deduplicating', 'retried', $started, 0, "Duplicate/cannibalization rejected: {$reason}", $report);

            return;
        }

        $run->current_stage = 'polishing_ux';
        $run->save();
        $this->recordStep(
            $run,
            'deduplicating',
            'passed',
            $started,
            100,
            "Verified unique across {$report['existing_blog_count_checked']} existing blog(s) (max title sim {$report['highest_title_similarity']['score']}, body sim {$report['highest_body_similarity']['score']}).",
            $report
        );
    }

    protected function stagePolishingUx(AutoBlogRun $run, float $started): void
    {
        $draft = $this->uxEnhancer->enhanceDraft((array) $run->draft_payload_json);
        $run->draft_payload_json = $draft;
        $run->current_stage = 'acquiring_media';
        $run->save();

        $hasTable = str_contains(strtolower((string) $draft['content_html']), '<table');
        $hasChart = str_contains((string) $draft['content_html'], 'data-editorial-chart="1"');
        $this->recordStep($run, 'polishing_ux', 'passed', $started, null, 'Sanitized HTML, enhanced headings/bullets' . ($hasTable ? ', responsive table' : '') . ($hasChart ? ', accessible CSS chart' : '') . '.');
    }

    protected function stageAcquiringMedia(AutoBlogRun $run, float $started): void
    {
        $draft = (array) $run->draft_payload_json;
        $media = $this->stockMedia->acquireForDraft($draft, $run);

        if (empty($media['featured'])) {
            throw new \RuntimeException('Could not acquire at least 1 featured image from stock providers or DAM fallback.');
        }

        if (! empty($media['inline'])) {
            $draft['content_html'] = $this->uxEnhancer->embedInlineImages((string) $draft['content_html'], $media['inline']);
        }
        $draft['featured_image'] = $media['featured']['file_path'];
        $draft['featured_image_alt'] = $media['featured']['alt_text'];
        $draft['featured_image_caption'] = $media['featured']['caption'];
        $draft['og_image'] = $media['featured']['file_path'];

        $run->draft_payload_json = $draft;
        $run->media_report_json = $media;
        $run->current_stage = 'final_qa';
        $run->save();

        $totalImgs = 1 + count((array) $media['inline']);
        $this->recordStep($run, 'acquiring_media', 'passed', $started, null, "Acquired & registered {$totalImgs} SEO image(s) into CMS DAM (hero via {$media['featured']['provider']}).", $media);
    }

    protected function stageFinalQa(AutoBlogRun $run, float $started): void
    {
        $draft = (array) $run->draft_payload_json;
        $trends = (array) $run->selected_trends_json;
        $niche = (array) $run->selected_niche_keywords_json;

        $finalDet = $this->qualityGate->evaluateDeterministic($draft, $trends, $niche, true);

        // One last clean pass if embedding figures/charts slightly touched anything
        if (! $finalDet['passed']) {
            $draft = $this->uxEnhancer->enhanceDraft($draft);
            $finalDet = $this->qualityGate->evaluateDeterministic($draft, $trends, $niche, true);
        }

        if (! $finalDet['passed']) {
            $reason = mb_substr(implode(' | ', $finalDet['errors']), 0, 280);
            $run->current_stage = 'ideating_and_drafting';
            $run->save();
            $this->recordStep($run, 'final_qa', 'retried', $started, 0, "Final triple-check failed: {$reason}", $finalDet);

            return;
        }

        // Persist verified English draft into BlogPost + FAQs + Tags + SeoMetadata
        $post = $this->persistDraftBlogPost($run, $draft, $finalDet['word_count']);

        $run->blog_post_id = $post->id;
        $run->draft_payload_json = $draft;
        $run->current_stage = 'translating';
        $run->save();

        $this->recordStep($run, 'final_qa', 'passed', $started, $run->overall_quality_score ?? 90, "Final triple-check passed ({$finalDet['word_count']} words, 0 dashes, 0 emojis, 0 cliches). Saved draft BlogPost #{$post->id}.", $finalDet);
    }

    protected function stageTranslating(AutoBlogRun $run, float $started): void
    {
        $post = $run->blogPost;
        if (! $post) {
            throw new \RuntimeException('Missing draft BlogPost before translation stage.');
        }

        $report = $this->translator->translatePostToAllActiveLanguages($post, $run);
        $run->translation_report_json = $report;
        $run->current_stage = 'testing_locales';
        $run->save();

        $translatedCount = collect($report)->where('status', 'translated')->count();
        $failedCount = collect($report)->where('status', 'failed')->count();
        $this->recordStep($run, 'translating', $failedCount === 0 ? 'passed' : 'retried', $started, null, "Translated into {$translatedCount} active language(s)" . ($failedCount > 0 ? " ({$failedCount} failed)" : '.'), $report);
    }

    protected function stageTestingLocales(AutoBlogRun $run, float $started): void
    {
        $post = $run->blogPost;
        if (! $post) {
            throw new \RuntimeException('Missing draft BlogPost before locale testing stage.');
        }

        $verify = $this->localeVerifier->verifyAllActiveLocales($post);

        // Single automatic retry for any failed non-EN locale before failing
        if (! $verify['all_passed']) {
            $retryLocales = array_values(array_diff($verify['failed_locales'], ['en']));
            if (! empty($retryLocales)) {
                $retryTrans = $this->translator->translatePostToAllActiveLanguages($post, $run, $retryLocales);
                $run->translation_report_json = array_merge((array) $run->translation_report_json, $retryTrans);
                $verify = $this->localeVerifier->verifyAllActiveLocales($post->fresh());
            }
        }

        $run->verification_report_json = $verify;
        if (! $verify['all_passed']) {
            $failedStr = implode(', ', $verify['failed_locales']);
            $run->save();
            throw new \RuntimeException("Multi-locale verification failed for [{$failedStr}]. Check verification report.");
        }

        $run->current_stage = 'publishing';
        $run->save();

        $testedCodes = implode(', ', array_keys($verify['locales']));
        $this->recordStep($run, 'testing_locales', 'passed', $started, 100, "All active locales verified & rendered cleanly ({$testedCodes}).", $verify);
    }

    protected function stagePublishing(AutoBlogRun $run, float $started): void
    {
        $post = $run->blogPost;
        if (! $post) {
            throw new \RuntimeException('Missing draft BlogPost at publishing stage.');
        }

        if ($run->trigger_type === 'dry_run') {
            $run->status = 'dry_run_completed';
            $run->completed_at = now();
            $run->save();
            $this->recordStep($run, 'publishing', 'skipped', $started, 100, "Dry-run completed cleanly. Draft BlogPost #{$post->id} kept unpublished for inspection.");

            return;
        }

        $publishMode = (string) $this->settings->get('auto_blog_publish_mode', 'approval_queue');

        if ($publishMode === 'auto') {
            $this->publishBlogPostAtomically($run, $post, $run->triggered_by);
            $this->recordStep($run, 'publishing', 'passed', $started, 100, "Published live as /blog/{$post->slug}, flushed caches, and submitted via IndexNow.");
        } else {
            SeoMetadata::where('entity_type', BlogPost::class)
                ->where('entity_id', $post->id)
                ->update(['editorial_status' => 'in_review']);

            $run->status = 'awaiting_approval';
            $run->completed_at = now();
            $run->save();
            $this->recordStep($run, 'publishing', 'passed', $started, 100, "Ready in Human Approval Queue (Draft BlogPost #{$post->id}).");
            $this->sendAdminNotification($run, $post, false);
        }
    }

    protected function persistDraftBlogPost(AutoBlogRun $run, array $draft, int $wordCount): BlogPost
    {
        return DB::transaction(function () use ($run, $draft, $wordCount) {
            $categoryId = $draft['category_id'] ?: (BlogCategory::where('status', 'active')->value('id') ?: 1);

            $baseSlug = Str::slug((string) ($draft['slug'] ?: $draft['title'])) ?: 'dubai-guide';
            $slug = $baseSlug;
            $suffix = 1;
            while (BlogPost::where('slug', $slug)->when($run->blog_post_id, fn ($q) => $q->where('id', '!=', $run->blog_post_id))->exists()) {
                $slug = $baseSlug . '-' . $suffix++;
            }

            $post = $run->blog_post_id ? BlogPost::find($run->blog_post_id) : new BlogPost();
            if (! $post) {
                $post = new BlogPost();
            }

            $post->slug = $slug;
            $post->category_id = $categoryId;
            $post->author_name = (string) ($draft['author_name'] ?? 'Tariq Al Mansoori');
            $post->author_title = (string) ($draft['author_title'] ?? 'Dubai Travel Specialist');
            $post->author_avatar = 'images/avatar-default.svg';
            $post->featured_image = (string) ($draft['featured_image'] ?? 'images/desert-safari-poster.avif');
            $post->featured_image_alt = (string) ($draft['featured_image_alt'] ?? $draft['title']);
            $post->featured_image_caption = (string) ($draft['featured_image_caption'] ?? '');
            $post->og_image = (string) ($draft['og_image'] ?? $post->featured_image);
            $post->focus_keyword = (string) ($draft['focus_keyword'] ?? '');
            $post->schema_type = 'BlogPosting';
            $post->og_type = 'article';
            $post->read_time = max(3, (int) ceil($wordCount / 200));
            $post->status = 'draft';
            $post->priority = 50;

            $post->setTranslation('title', 'en', (string) $draft['title']);
            $post->setTranslation('subtitle', 'en', (string) ($draft['subtitle'] ?? ''));
            $post->setTranslation('excerpt', 'en', (string) ($draft['excerpt'] ?? ''));
            $post->setTranslation('content', 'en', (string) ($draft['content_html'] ?? ''));
            $post->setTranslation('meta_title', 'en', (string) ($draft['meta_title'] ?? $draft['title']));
            $post->setTranslation('meta_desc', 'en', (string) ($draft['meta_desc'] ?? ($draft['excerpt'] ?? '')));
            $post->setTranslation('meta_keywords', 'en', (string) ($draft['meta_keywords'] ?? ''));
            $post->setTranslation('author_bio', 'en', (string) ($draft['author_bio'] ?? ''));
            $post->setTranslation('ai_summary', 'en', (string) ($draft['ai_summary'] ?? ($draft['excerpt'] ?? '')));
            $post->save();

            // Sync FAQs
            $post->faqs()->delete();
            foreach (array_values((array) ($draft['faqs'] ?? [])) as $idx => $faq) {
                $fModel = new BlogPostFaq([
                    'post_id' => $post->id,
                    'priority' => $idx + 1,
                ]);
                $fModel->setTranslation('question', 'en', (string) $faq['question']);
                $fModel->setTranslation('answer', 'en', (string) $faq['answer']);
                $fModel->save();
            }

            // Sync Tags
            $tagIds = [];
            foreach ((array) ($draft['tags'] ?? []) as $tagName) {
                $tSlug = Str::slug((string) $tagName);
                if ($tSlug === '') {
                    continue;
                }
                $tag = BlogTag::firstOrNew(['slug' => $tSlug]);
                if (! $tag->exists) {
                    $tag->setTranslation('name', 'en', trim((string) $tagName));
                    $tag->save();
                }
                $tagIds[] = $tag->id;
            }
            if (! empty($tagIds)) {
                $post->tags()->sync(array_values(array_unique($tagIds)));
            }

            // Register SEO Governance Metadata
            SeoMetadata::updateOrCreate(
                ['entity_type' => BlogPost::class, 'entity_id' => $post->id],
                [
                    'focus_keyword' => (string) ($draft['focus_keyword'] ?? ''),
                    'secondary_keywords' => array_values((array) ($draft['secondary_keywords'] ?? [])),
                    'search_intent' => 'informational',
                    'og_title' => (string) ($draft['meta_title'] ?? $draft['title']),
                    'og_description' => (string) ($draft['meta_desc'] ?? ($draft['excerpt'] ?? '')),
                    'og_image' => $post->og_image,
                    'include_in_sitemap' => true,
                    'editorial_status' => 'draft',
                    'stale_after_days' => 180,
                    'review_notes' => "Generated by Autonomous Blog Engine Run #{$run->id}",
                ]
            );

            return $post;
        });
    }

    protected function publishBlogPostAtomically(AutoBlogRun $run, BlogPost $post, ?int $approverId = null): void
    {
        DB::transaction(function () use ($run, $post, $approverId) {
            $post->status = 'published';
            $post->published_at = $post->published_at ?: now();
            $post->save();

            SeoMetadata::where('entity_type', BlogPost::class)
                ->where('entity_id', $post->id)
                ->update([
                    'editorial_status' => 'published',
                    'approved_by' => $approverId,
                    'approved_at' => now(),
                ]);

            $this->keywordService->markKeywordsUsed((array) $run->selected_niche_keywords_json);
            $this->trendService->markTrendsUsed((array) $run->selected_trends_json, $run->id);

            $run->status = 'published';
            $run->current_stage = 'publishing';
            $run->completed_at = now();
            $run->save();
        });

        // Flush sitemap & blog sidebar caches across all active locales
        try {
            Cache::forget('sitemap_blogs_xml');
            Cache::forget('sitemap_images_xml');
            Cache::forget('blog_sidebar_categories_counts');
            foreach (Language::getActive() as $lang) {
                Cache::forget('blog_sidebar_categories_counts_v2_' . strtolower((string) $lang->code));
            }
            SitemapController::flushAllSitemapCaches();
        } catch (\Throwable $e) {
            Log::warning('AutoBlog cache flush warning: ' . $e->getMessage());
        }

        // Auto-submit all active localized URLs via IndexNow
        if ($this->settings->get('auto_blog_auto_indexnow', '1') === '1' && $this->indexNow->isEnabled()) {
            try {
                $urls = [];
                foreach (Language::getActive() as $lang) {
                    $code = strtolower((string) $lang->code);
                    $urls[] = url(($code === 'en' ? '' : '/' . $code) . '/blog/' . $post->slug);
                }
                if (method_exists($this->indexNow, 'submitUrls')) {
                    $this->indexNow->submitUrls($urls);
                }
            } catch (\Throwable $e) {
                Log::warning('AutoBlog IndexNow submit skipped: ' . $e->getMessage());
            }
        }

        $this->sendAdminNotification($run, $post, true);
    }

    protected function sendAdminNotification(AutoBlogRun $run, BlogPost $post, bool $isPublished): void
    {
        if ($this->settings->get('auto_blog_notify_admin', '1') !== '1') {
            return;
        }

        $recipient = trim((string) $this->settings->get('auto_blog_notify_email', ''));
        if ($recipient === '') {
            $recipient = trim((string) config('mail.from.address', ''));
        }
        if ($recipient === '' || ! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        try {
            $title = (string) $post->getTranslation('title', 'en', true);
            $score = $run->overall_quality_score ?? 0;
            $statusLabel = $isPublished ? 'Published Live' : 'Ready in Approval Queue';
            $url = $isPublished ? url('/blog/' . $post->slug) : url('/admin/blog-automation/runs/' . $run->id);

            Mail::raw(
                "Autonomous Blog Studio — {$statusLabel}\n\n"
                . "Run #{$run->id}\n"
                . "Title: {$title}\n"
                . "Editor Score: {$score}/100\n"
                . "Link: {$url}\n",
                static function ($msg) use ($recipient, $statusLabel, $title) {
                    $msg->to($recipient)->subject("[Blog Studio] {$statusLabel}: " . mb_substr($title, 0, 70));
                }
            );
        } catch (\Throwable $e) {
            Log::info('AutoBlog admin notification skipped: ' . $e->getMessage());
        }
    }

    protected function recordStep(AutoBlogRun $run, string $stageKey, string $status, float $started, ?int $score, string $summary, ?array $details = null): void
    {
        AutoBlogRunStep::create([
            'run_id' => $run->id,
            'stage_key' => $stageKey,
            'attempt_number' => max(1, (int) $run->attempts_count),
            'status' => $status,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'score' => $score,
            'summary' => mb_substr($summary, 0, 315),
            'details_json' => $details,
            'created_at' => now(),
        ]);
    }

    protected function failRun(AutoBlogRun $run, string $message): void
    {
        $run->status = 'failed';
        $run->error_message = mb_substr($message, 0, 1500);
        $run->completed_at = now();
        $run->save();
    }
}
