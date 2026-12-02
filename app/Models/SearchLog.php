<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SearchLog extends Model
{
    protected $table = 'search_logs';

    protected $fillable = [
        'query_normalized',
        'raw_query',
        'scope',
        'locale',
        'results_count',
        'is_zero_result',
        'client_ip_hash',
        'searched_at',
    ];

    protected function casts(): array
    {
        return [
            'results_count' => 'integer',
            'is_zero_result' => 'boolean',
            'searched_at' => 'datetime',
        ];
    }
}
