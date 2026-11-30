<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AutoBlogRun extends Model
{
    use HasFactory;

    protected $table = 'auto_blog_runs';

    public const STAGES = [
        'fetching_trends',
        'selecting_keywords',
        'ideating_and_drafting',
        'critiquing_draft',
        'deduplicating',
        'polishing_ux',
        'acquiring_media',
        'final_qa',
        'translating',
        'testing_locales',
        'publishing',
    ];

    protected $fillable = [
        'run_uuid',
        'trigger_type',
        'triggered_by',
        'status',
        'current_stage',
        'attempts_count',
        'max_attempts',
        'selected_trends_json',
        'selected_niche_keywords_json',
        'chosen_topic_json',
        'draft_payload_json',
        'quality_report_json',
        'uniqueness_report_json',
        'media_report_json',
        'translation_report_json',
        'verification_report_json',
        'blog_post_id',
        'llm_provider',
        'llm_model',
        'prompt_tokens',
        'completion_tokens',
        'estimated_cost_usd',
        'error_message',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'attempts_count' => 'integer',
        'max_attempts' => 'integer',
        'selected_trends_json' => 'array',
        'selected_niche_keywords_json' => 'array',
        'chosen_topic_json' => 'array',
        'draft_payload_json' => 'array',
        'quality_report_json' => 'array',
        'uniqueness_report_json' => 'array',
        'media_report_json' => 'array',
        'translation_report_json' => 'array',
        'verification_report_json' => 'array',
        'prompt_tokens' => 'integer',
        'completion_tokens' => 'integer',
        'estimated_cost_usd' => 'float',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function steps(): HasMany
    {
        return $this->hasMany(AutoBlogRunStep::class, 'run_id')->orderBy('id');
    }

    public function blogPost(): BelongsTo
    {
        return $this->belongsTo(BlogPost::class, 'blog_post_id');
    }

    public function triggerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, ['published', 'awaiting_approval', 'dry_run_completed', 'failed', 'aborted'], true);
    }

    public function getOverallQualityScoreAttribute(): ?int
    {
        $score = $this->quality_report_json['overall_score'] ?? null;

        return is_numeric($score) ? (int) round((float) $score) : null;
    }
}
