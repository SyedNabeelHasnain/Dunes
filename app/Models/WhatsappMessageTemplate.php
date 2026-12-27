<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsappMessageTemplate extends Model
{
    protected $table = 'whatsapp_message_templates';

    protected $fillable = [
        'slug',
        'name',
        'category',
        'body_template',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Render template placeholders safely with contextual data.
     *
     * @param  array<string, scalar|null>  $context
     */
    public function renderMessage(array $context): string
    {
        $out = (string) $this->body_template;
        foreach ($context as $key => $value) {
            $out = str_replace('{'.$key.'}', trim((string) ($value ?? '')), $out);
        }

        return trim((string) preg_replace('/\{[a-z0-9_]+\}/i', '', $out));
    }
}
