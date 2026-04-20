<?php

namespace App\Models;

use App\Casts\EncryptedNullableJson;
use App\Casts\EncryptedNullableString;
use Illuminate\Database\Eloquent\Model;

class Upload extends Model
{
    public const STATUS_QUEUED = 'queued';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    public const LIFECYCLE_UPLOADED = 'uploaded';
    public const LIFECYCLE_PARSING = 'parsing';
    public const LIFECYCLE_ESTIMATE_READY = 'estimate_ready';
    public const LIFECYCLE_NOTHING_FOUND = 'nothing_found';
    public const LIFECYCLE_ANALYSIS_FAILED = 'analysis_failed';

    public const UPDATED_AT = null;

    protected $fillable = [
        'uuid',
        'access_token_hash',
        'access_token_issued_at',
        'source_documents',
        'original_name',
        'mime',
        'size',
        'disk',
        'path',
        'status',
        'lifecycle_status',
        'lifecycle_reason',
        'lifecycle_changed_at',
        'extracted_text',
        'reason',
        'analysis_payload',
        'analysis_version',
        'analysis_confidence',
        'draft_payload',
    ];

    protected $casts = [
        'size' => 'integer',
        'source_documents' => 'array',
        'lifecycle_changed_at' => 'datetime',
        'extracted_text' => EncryptedNullableString::class,
        'analysis_payload' => EncryptedNullableJson::class,
        'analysis_confidence' => 'float',
        'draft_payload' => EncryptedNullableJson::class,
        'access_token_issued_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function isTerminal(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_FAILED], true);
    }

    /**
     * @return array<int, array{
     *     disk:string,
     *     path:string,
     *     mime:string,
     *     original_name:string,
     *     size:int,
     *     role_key:?string,
     *     role_label:?string,
     *     source_archive:?string
     * }>
     */
    public function sourceDocuments(): array
    {
        $documents = is_array($this->source_documents) ? $this->source_documents : [];

        $normalized = array_values(array_filter(array_map(
            static function (mixed $entry): ?array {
                if (! is_array($entry)) {
                    return null;
                }

                $disk = is_string($entry['disk'] ?? null) ? trim((string) $entry['disk']) : '';
                $path = is_string($entry['path'] ?? null) ? trim((string) $entry['path']) : '';
                $mime = is_string($entry['mime'] ?? null) ? trim((string) $entry['mime']) : '';
                $originalName = is_string($entry['original_name'] ?? null) ? trim((string) $entry['original_name']) : '';
                $size = (int) ($entry['size'] ?? 0);
                $roleKey = is_string($entry['role_key'] ?? null) ? trim((string) $entry['role_key']) : null;
                $roleLabel = is_string($entry['role_label'] ?? null) ? trim((string) $entry['role_label']) : null;
                $sourceArchive = is_string($entry['source_archive'] ?? null) ? trim((string) $entry['source_archive']) : null;

                if ($disk === '' || $path === '') {
                    return null;
                }

                return [
                    'disk' => $disk,
                    'path' => $path,
                    'mime' => $mime,
                    'original_name' => $originalName,
                    'size' => $size,
                    'role_key' => $roleKey !== '' ? $roleKey : null,
                    'role_label' => $roleLabel !== '' ? $roleLabel : null,
                    'source_archive' => $sourceArchive !== '' ? $sourceArchive : null,
                ];
            },
            $documents
        )));

        if ($normalized !== []) {
            return $normalized;
        }

        return [[
            'disk' => (string) ($this->disk ?? ''),
            'path' => (string) ($this->path ?? ''),
            'mime' => (string) ($this->mime ?? ''),
            'original_name' => (string) ($this->original_name ?? ''),
            'size' => (int) ($this->size ?? 0),
            'role_key' => null,
            'role_label' => null,
            'source_archive' => null,
        ]];
    }
}
