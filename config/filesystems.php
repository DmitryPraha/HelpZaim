<?php

$privateUploadsDriver = env('PRIVATE_UPLOADS_DRIVER', 'local');
$privateGeneratedDriver = env('PRIVATE_GENERATED_DRIVER', 'local');

$buildPrivateDisk = static function (
    string $driver,
    string $localRoot,
    string $prefixEnv,
    string $bucketEnv
): array {
    $base = [
        'driver' => $driver,
        'throw' => false,
        'report' => false,
        'visibility' => 'private',
    ];

    if ($driver === 'local') {
        return array_merge($base, [
            'root' => $localRoot,
        ]);
    }

    return array_merge($base, [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION'),
        'bucket' => env($bucketEnv, env('AWS_BUCKET')),
        'url' => env('AWS_URL'),
        'endpoint' => env('AWS_ENDPOINT'),
        'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
        'root' => trim((string) env($prefixEnv, ''), '/'),
        'options' => [
            'ServerSideEncryption' => env('S3_SERVER_SIDE_ENCRYPTION', 'AES256'),
        ],
    ]);
};

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        'private_uploads' => $buildPrivateDisk(
            $privateUploadsDriver,
            storage_path('app/private/uploads'),
            'PRIVATE_UPLOADS_PREFIX',
            'PRIVATE_UPLOADS_BUCKET'
        ),

        'private_generated' => $buildPrivateDisk(
            $privateGeneratedDriver,
            storage_path('app/private/generated'),
            'PRIVATE_GENERATED_PREFIX',
            'PRIVATE_GENERATED_BUCKET'
        ),

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
