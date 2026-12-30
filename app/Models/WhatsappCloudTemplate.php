<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappCloudTemplate extends Model
{
    public const VALID_CATEGORIES = ['UTILITY', 'MARKETING', 'AUTHENTICATION'];

    public const VALID_HEADER_FORMATS = ['NONE', 'TEXT', 'IMAGE', 'DOCUMENT', 'VIDEO'];

    protected $table = 'whatsapp_cloud_templates';

    protected $fillable = [
        'account_id',
        'meta_template_id',
        'name',
        'language',
        'category',
        'status',
        'header_format',
        'header_text',
        'body_text',
        'footer_text',
        'buttons_json',
        'components_json',
        'variable_examples_json',
        'rejected_reason',
        'is_active',
        'last_synced_at',
    ];

    protected $casts = [
        'account_id' => 'integer',
        'buttons_json' => 'array',
        'components_json' => 'array',
        'variable_examples_json' => 'array',
        'is_active' => 'boolean',
        'last_synced_at' => 'datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(WhatsappBusinessAccount::class, 'account_id');
    }

    public function isApproved(): bool
    {
        return strtoupper((string) $this->status) === 'APPROVED';
    }

    /**
     * Extract ordered numeric placeholder indices (`{{1}}`, `{{2}}`, ...) from `body_text`.
     *
     * @return list<int>
     */
    public function bodyVariableIndices(): array
    {
        preg_match_all('/\{\{(\d+)\}\}/', (string) $this->body_text, $matches);
        if (empty($matches[1])) {
            return [];
        }

        $indices = array_values(array_unique(array_map('intval', $matches[1])));
        sort($indices);

        return $indices;
    }

    /**
     * Render a human-readable preview of this template with supplied positional values.
     *
     * @param  array<int|string, string>  $params
     */
    public function renderPreview(array $params = []): string
    {
        $text = (string) $this->body_text;
        foreach ($params as $index => $val) {
            $text = str_replace('{{'.$index.'}}', trim((string) $val), $text);
        }

        return trim($text);
    }
}
