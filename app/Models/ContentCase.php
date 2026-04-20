<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContentCase extends Model
{
    protected $fillable = [
        'title',
        'slug',
        'company_brand',
        'company_type',
        'product_type',
        'marker',
        'situation',
        'result',
        'cta',
        'amount_disputed',
        'amount_refunded',
        'extra_fee',
        'net_result',
        'timeline_days',
        'is_published',
        'sort_order',
        'proof_dates',
        'breakdown',
        'what_we_did',
    ];

    protected function casts(): array
    {
        return [
            'amount_disputed' => 'decimal:2',
            'amount_refunded' => 'decimal:2',
            'extra_fee' => 'decimal:2',
            'net_result' => 'decimal:2',
            'timeline_days' => 'integer',
            'is_published' => 'boolean',
            'proof_dates' => 'array',
            'breakdown' => 'array',
            'what_we_did' => 'array',
        ];
    }

    /**
     * @return HasMany<ContentCaseImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(ContentCaseImage::class)->orderBy('sort_order')->orderBy('id');
    }
}
