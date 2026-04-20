<?php

namespace App\Services\UploadPipeline;

use App\Models\Upload;

class UploadIntakeStageService
{
    /**
     * @param  list<array{
     *     disk:string,
     *     path:string,
     *     mime:string,
     *     original_name:string,
     *     size:int,
     *     role_key:string,
     *     role_label:string,
     *     source_archive:?string
     * }>  $storedDocuments
     */
    public function createUpload(string $uuid, array $storedDocuments): Upload
    {
        $primaryStoredDocument = $storedDocuments[0];
        $aggregateSize = array_sum(array_map(
            static fn (array $document): int => (int) ($document['size'] ?? 0),
            $storedDocuments
        ));

        return Upload::query()->create([
            'uuid' => $uuid,
            'access_token_hash' => null,
            'access_token_issued_at' => null,
            'source_documents' => $storedDocuments,
            'original_name' => (string) $primaryStoredDocument['original_name'],
            'mime' => (string) $primaryStoredDocument['mime'],
            'size' => $aggregateSize > 0 ? $aggregateSize : (int) $primaryStoredDocument['size'],
            'disk' => (string) $primaryStoredDocument['disk'],
            'path' => (string) $primaryStoredDocument['path'],
            'status' => Upload::STATUS_QUEUED,
            'lifecycle_status' => Upload::LIFECYCLE_UPLOADED,
            'lifecycle_reason' => null,
            'lifecycle_changed_at' => now(),
            'extracted_text' => null,
            'reason' => null,
            'analysis_payload' => null,
            'analysis_version' => null,
            'analysis_confidence' => null,
        ]);
    }
}
