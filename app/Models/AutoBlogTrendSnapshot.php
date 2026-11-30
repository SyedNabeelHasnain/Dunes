<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AutoBlogTrendSnapshot extends Model
{
    use HasFactory;

    protected $table = 'auto_blog_trend_snapshots';

    protected $fillable = [
        'trend_date',
        'geo',
        'source_feed',
        'rank_position',
        'keyword',
        'normalized_key',
        'approx_traffic',
        'traffic_numeric',
        'news_context_json',
        'safety_status',
        'bridge_score',
        'bridge_angle',
        'is_pinned',
        'used_in_run_id',
        'used_at',
    ];

    protected $casts = [
        'rank_position' => 'integer',
        'traffic_numeric' => 'integer',
        'news_context_json' => 'array',
        'bridge_score' => 'integer',
        'is_pinned' => 'boolean',
        'used_at' => 'datetime',
    ];
}
