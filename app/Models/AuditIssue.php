<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AuditIssue extends Model
{
    use HasFactory;

    protected $table = 'audit_issues';

    protected $fillable = [
        'audit_run_id',
        'category',
        'subcategory',
        'check_key',
        'issue_fingerprint',
        'title',
        'description',
        'severity',
        'status',
        'verification_type',
        'affected_url',
        'evidence',
        'recommended_action',
        'assigned_to',
        'remediated_by',
        'entity_type',
        'entity_id',
        'remediation_notes',
        'resolved_at',
        'verified_at',
        'verified_by',
        'verification_status',
    ];

    protected $casts = [
        'resolved_at' => 'datetime',
        'verified_at' => 'datetime',
    ];

    public static function makeFingerprint(string $checkKey, ?string $affectedUrl, ?string $title = null): string
    {
        $normUrl = $affectedUrl ? strtolower(rtrim(trim($affectedUrl), '/')) : 'global';

        return hash('sha256', strtolower(trim($checkKey)).'|'.$normUrl.'|'.strtolower(trim((string) $title)));
    }

    public function auditRun(): BelongsTo
    {
        return $this->belongsTo(AuditRun::class, 'audit_run_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(AuditIssueEvent::class, 'audit_issue_id')->latest('id');
    }
}
