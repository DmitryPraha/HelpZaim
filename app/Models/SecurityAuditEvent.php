<?php

namespace App\Models;

use App\Casts\EncryptedNullableJson;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecurityAuditEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'upload_id',
        'action',
        'outcome',
        'route_name',
        'http_method',
        'ip_address',
        'user_agent_hash',
        'session_hash',
        'context',
    ];

    protected $casts = [
        'context' => EncryptedNullableJson::class,
        'created_at' => 'datetime',
    ];

    public function upload(): BelongsTo
    {
        return $this->belongsTo(Upload::class);
    }
}
