<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContentTranslationDraft extends Model
{
    protected $table = 'content_translation_drafts';

    protected $fillable = [
        'entity_type',
        'entity_id',
        'attribute',
        'locale',
        'source_text',
        'translated_text',
        'provider',
        'status',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }
}
