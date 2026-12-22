<?php

$persistentRoot = env('PERSISTENT_STORAGE_DIR', dirname(base_path()) . DIRECTORY_SEPARATOR . 'arms_storage');
$persistentPublic = $persistentRoot . DIRECTORY_SEPARATOR . 'public';
$persistentPrivate = $persistentRoot . DIRECTORY_SEPARATOR . 'private';

if (!file_exists($persistentPublic)) {
    @mkdir($persistentPublic, 0755, true);
}
if (!file_exists($persistentPrivate)) {
    @mkdir($persistentPrivate, 0755, true);
}

$effectivePublicPath = is_dir($persistentPublic) ? $persistentPublic : storage_path('app/public');
$effectivePrivatePath = is_dir($persistentPrivate) ? $persistentPrivate : storage_path('app/private');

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
            'root' => $effectivePrivatePath,
            // Off: private uploads are only ever served by the app's own
            // controllers, which check who is asking. Laravel's built-in
            // /storage/{path} route for this disk is not needed.
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => $effectivePublicPath,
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
        public_path('storage') => $effectivePublicPath,
    ],

];

