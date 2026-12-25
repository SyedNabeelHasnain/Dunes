<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerMatchExport extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'exported_by',
        'exported_by_name',
        'export_format',
        'column_template',
        'filters_json',
        'raw_records_scanned',
        'duplicates_merged',
        'excluded_count',
        'exported_count',
        'email_count',
        'phone_count',
        'both_count',
        'filename',
        'created_at',
    ];

    protected $casts = [
        'filters_json' => 'array',
        'raw_records_scanned' => 'integer',
        'duplicates_merged' => 'integer',
        'excluded_count' => 'integer',
        'exported_count' => 'integer',
        'email_count' => 'integer',
        'phone_count' => 'integer',
        'both_count' => 'integer',
        'created_at' => 'datetime',
    ];
}
