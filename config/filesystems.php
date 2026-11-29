<?php

/**
 * ============================================================================
 * CONFIGURACIÓN DE DISCOS DE ALMACENAMIENTO (config/filesystems.php)
 * ============================================================================
 * El disco 'local' (storage/app) se utiliza para resguardar la colección
 * documental de auditoría forense (mongodb_audit_logs.json).
 */

return [

    // BLOQUE 1: Disco de almacenamiento predeterminado
    'default' => env('FILESYSTEM_DISK', 'local'),

    // BLOQUE 2: Definición de discos locales y en la nube (S3)
    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app'),
            'throw' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'throw' => false,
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
        ],

    ],

    // BLOQUE 3: Enlaces simbólicos públicos
    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
