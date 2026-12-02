<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditIssueEvent extends Model
{
    protected $table = 'audit_issue_events';

    protected $fillable = [
        'audit_issue_id',
        'audit_run_id',
        'issue_fingerprint',
        'event_type',
        'old_status',
        'new_status',
        'actor_id',
        'actor_name',
        'notes',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(AuditIssue::class, 'audit_issue_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
