<?php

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
    | Agency document/media disk
    |--------------------------------------------------------------------------
    |
    | `documents` local remains the default. Set to `r2` ONLY after private
    | R2 credentials + connectivity are verified. Existing rows keep their
    | `storage_disk`; SecureFileStore maps logical `documents` to this disk.
    |
    */
    'agency_documents_disk' => env('AGENCY_DOCUMENTS_DISK', 'documents'),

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

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        /*
        | Private document vault. Lives OUTSIDE the web root, is never
        | symlinked into public/, and is only reachable through the
        | authenticated, policy-checked document endpoints.
        */
        'documents' => [
            'driver' => 'local',
            'root' => storage_path('app/private/documents'),
            'serve' => false,
            'visibility' => 'private',
            'throw' => false,
            'report' => false,
        ],

        /*
        | Quarantine — isolated holding disk for uploads that FAILED or
        | could not complete malware scanning. Same guarantees as the vault
        | disk: outside the web root, never symlinked, never web-served.
        */
        'quarantine' => [
            'driver' => 'local',
            'root' => storage_path('app/private/quarantine'),
            'serve' => false,
            'visibility' => 'private',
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

        /*
        |--------------------------------------------------------------------------
        | Cloudflare R2 (S3-compatible, PRIVATE)
        |--------------------------------------------------------------------------
        |
        | Private agency file storage in Cloudflare R2. One private bucket;
        | tenant isolation via `agency/{agency_id}/...` object prefixes.
        | NEVER published; downloads go through authenticated Laravel endpoints.
        | NOT default; optional via `AGENCY_DOCUMENTS_DISK=r2`, preserving local
        | `documents` when not configured. Production uploads are NOT switched
        | to R2 until R2 credentials + connectivity are verified. SecureFileStore
        | remains required. Requires `league/flysystem-aws-s3-v3`.
        | Secrets are server-side only, never in frontend / repo / logs.
        |
        */
        'r2' => [
            'driver' => 's3',
            'key' => env('R2_ACCESS_KEY_ID'),
            'secret' => env('R2_SECRET_ACCESS_KEY'),
            'region' => env('R2_REGION', 'auto'),
            'bucket' => env('R2_BUCKET'),
            // R2_ACCOUNT_ID can derive endpoint; explicit R2_ENDPOINT wins. Never invent.
            'endpoint' => env('R2_ENDPOINT', env('R2_ACCOUNT_ID') ? 'https://' . env('R2_ACCOUNT_ID') . '.r2.cloudflarestorage.com' : null),
            'url' => env('R2_URL'), // optional; keep bucket PRIVATE; not a permanent public URL
            'root' => env('R2_ROOT', ''),
            'use_path_style_endpoint' => env('R2_USE_PATH_STYLE_ENDPOINT', true),
            'visibility' => 'private',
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
