<?php

return [
    'uploads' => [
        'original_file_ttl_hours' => env('UPLOAD_ORIGINAL_FILE_TTL_HOURS', 24),
        'abandoned_payload_ttl_hours' => env('UPLOAD_ABANDONED_PAYLOAD_TTL_HOURS', 168),
    ],
    'packages' => [
        'generated_artifact_ttl_hours' => env('PACKAGE_GENERATED_ARTIFACT_TTL_HOURS', 72),
    ],
];
