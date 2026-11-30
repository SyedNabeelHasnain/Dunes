<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AutoBlogRunStep extends Model
{
    use HasFactory;

    protected $table = 'auto_blog_run_steps';

    public $timestamps = false;

    protected $fillable = [
        'run_id',
        'stage_key',
        'attempt_number',
        'status',
        'duration_ms',
        'score',
        'summary',
        'details_json',
        'created_at',
    ];

    protected $casts = [
        'attempt_number' => 'integer',
        'duration_ms' => 'integer',
        'score' => 'integer',
        'details_json' => 'array',
        'created_at' => 'datetime',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(AutoBlogRun::class, 'run_id');
    }
}
