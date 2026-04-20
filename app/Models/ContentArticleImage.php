<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentArticleImage extends Model
{
    protected $fillable = [
        'content_article_id',
        'image_path',
        'alt',
        'eyebrow',
        'company_name',
        'refund_date',
        'caption',
        'sort_order',
    ];

    /**
     * @return BelongsTo<ContentArticle, $this>
     */
    public function article(): BelongsTo
    {
        return $this->belongsTo(ContentArticle::class, 'content_article_id');
    }
}
