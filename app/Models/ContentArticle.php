<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContentArticle extends Model
{
    protected $fillable = [
        'title',
        'slug',
        'category',
        'format',
        'cluster_slug',
        'excerpt',
        'intro',
        'machine_date',
        'read_time',
        'proof_gallery_heading',
        'is_published',
        'sort_order',
        'highlights',
        'sections',
        'faq',
        'case_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'machine_date' => 'date',
            'is_published' => 'boolean',
            'highlights' => 'array',
            'sections' => 'array',
            'faq' => 'array',
            'case_snapshot' => 'array',
        ];
    }

    /**
     * @return HasMany<ContentArticleImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(ContentArticleImage::class)->orderBy('sort_order')->orderBy('id');
    }
}
