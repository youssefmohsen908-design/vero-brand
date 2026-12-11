<?php

/*
 | Storage layout
 |   public  / private      : local disks (single server, or several servers sharing one volume).
 |   s3-public / s3-private : S3-compatible object storage (AWS S3, Cloudflare R2, MinIO, Wasabi, DigitalOcean Spaces ...).
 |
 | Which disk the app really uses is chosen in .env (see config/vero.php):
 |   MEDIA_DISK=public     -> s3-public    product / banner images, served through the CDN (MEDIA_CDN_URL)
 |   RECEIPTS_DISK=private -> s3-private   payment receipts, NEVER public, streamed to staff by the app
 | Use TWO buckets: the images bucket is readable only by the CDN, the receipts bucket by nobody except this app.
 */

$s3 = [
    'driver' => 's3',
    'key' => env('AWS_ACCESS_KEY_ID'),
    'secret' => env('AWS_SECRET_ACCESS_KEY'),
    'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    'endpoint' => env('AWS_ENDPOINT') ?: null,                       // empty for AWS; set for R2 / MinIO / Spaces
    'use_path_style_endpoint' => (bool) env('AWS_USE_PATH_STYLE_ENDPOINT', false),
    'throw' => true,                                                 // a failed upload must raise, never silently return false
    'report' => true,
];

return [
    'default' => env('FILESYSTEM_DISK', 'public'),

    'disks' => [
        'local' => ['driver' => 'local', 'root' => storage_path('app/private'), 'serve' => false, 'throw' => false],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL') . '/storage',
            'visibility' => 'public',
            'throw' => false,
        ],

        'private' => ['driver' => 'local', 'root' => storage_path('app/private'), 'visibility' => 'private', 'throw' => false],

        // Product / banner images. Object keys are random (hashName), so they are cached "forever" by the CDN.
        's3-public' => $s3 + [
            'bucket' => env('MEDIA_BUCKET'),
            'url' => rtrim((string) env('MEDIA_CDN_URL', ''), '/') ?: null,
            'root' => trim((string) env('MEDIA_PREFIX', ''), '/'),
            'options' => ['CacheControl' => 'public, max-age=31536000, immutable'],
        ],

        // Payment receipts: private bucket, encrypted at rest, no public URL at all.
        's3-private' => $s3 + [
            'bucket' => env('RECEIPTS_BUCKET'),
            'root' => trim((string) env('RECEIPTS_PREFIX', ''), '/'),
            'options' => array_filter(['ServerSideEncryption' => env('RECEIPTS_SSE', 'AES256') ?: null, 'CacheControl' => 'private, no-store']),
        ],
    ],

    'links' => [public_path('storage') => storage_path('app/public')],
];
