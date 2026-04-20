<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContentPageLayout extends Model
{
    protected $fillable = [
        'page_key',
        'page_title',
        'meta_title',
        'meta_description',
        'blocks',
    ];

    protected function casts(): array
    {
        return [
            'blocks' => 'array',
        ];
    }
}
