<?php

/**
 * ============================================================================
 * CONFIGURACIÓN DE DISCOS DE ALMACENAMIENTO (config/filesystems.php)
 * ============================================================================
 * Soporta almacenamiento local para desarrollo y Amazon S3 / EFS en despliegues
 * AWS sin alterar el código de dominio (CATALOG_DISK y AUDIT_LOG_DISK).
 */

return [

    // BLOQUE 1: Discos predeterminados para archivos generales, catálogo y auditoría
    'default' => env('FILESYSTEM_DISK', 'local'),

    'catalog_disk' => env('CATALOG_DISK', 'catalog_local'),

    'audit_disk' => env('AUDIT_LOG_DISK', 'local'),

    // BLOQUE 2: Definición de discos locales y en la nube (Amazon S3)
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

        'catalog_local' => [
            'driver' => 'local',
            'root' => public_path('catalogo/fotos'),
            'url' => env('APP_URL').'/catalogo/fotos',
            'visibility' => 'public',
            'throw' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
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
