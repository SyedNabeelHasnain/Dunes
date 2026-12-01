<?php

namespace App\Models;

use App\Traits\HasSeoMetadata;
use App\Traits\HasTranslations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    use HasFactory, HasSeoMetadata, HasTranslations;

    public array $translatable = [
        'title',
        'subtitle',
        'meta_title',
        'meta_description',
    ];

    protected $fillable = [
        'slug',
        'name',
        'title',
        'subtitle',
        'meta_title',
        'meta_description',
        'status',
    ];

    protected static function booted(): void
    {
        static::saved(static fn () => \App\Services\Seo\SeoResolverService::flushCache());
        static::deleted(static fn () => \App\Services\Seo\SeoResolverService::flushCache());
    }

    public function sections()
    {
        return $this->hasMany(PageSection::class, 'page_id')->orderBy('order', 'asc');
    }

    public function getSection(string $key): ?PageSection
    {
        return $this->sections->firstWhere('section_key', $key);
    }
}
