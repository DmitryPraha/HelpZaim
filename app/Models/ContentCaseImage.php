<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentCaseImage extends Model
{
    protected $fillable = [
        'content_case_id',
        'image_path',
        'alt',
        'eyebrow',
        'company_name',
        'refund_date',
        'caption',
        'sort_order',
    ];

    /**
     * @return BelongsTo<ContentCase, $this>
     */
    public function caseEntry(): BelongsTo
    {
        return $this->belongsTo(ContentCase::class, 'content_case_id');
    }
}
