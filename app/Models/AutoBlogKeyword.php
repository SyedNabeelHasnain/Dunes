<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AutoBlogKeyword extends Model
{
    use HasFactory;

    protected $table = 'auto_blog_keywords';

    protected $fillable = [
        'keyword',
        'cluster',
        'target_tour_slug',
        'priority_weight',
        'usage_count',
        'last_used_at',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'priority_weight' => 'integer',
        'usage_count' => 'integer',
        'last_used_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public const CLUSTERS = [
        'desert_safari' => 'Desert Safari & Camps',
        'quad_buggy' => 'Quad Bike & Dune Buggy',
        'city_tours' => 'Dubai City Sightseeing',
        'abu_dhabi' => 'Abu Dhabi Day Trips',
        'dhow_cruise' => 'Marina & Creek Cruises',
        'family_vip' => 'Families, Cruise & VIP',
        'seasonal_dubai' => 'Seasonal & Dubai Events',
    ];
}
