<?php

/**
 * ============================================================================
 * CONFIGURACIÓN DE SESIONES Y SEGURIDAD DE COOKIES (config/session.php)
 * ============================================================================
 */

use Illuminate\Support\Str;

return [

    // BLOQUE 1: Motor de almacenamiento de sesiones (base de datos por defecto)
    'driver' => env('SESSION_DRIVER', 'database'),

    // BLOQUE 2: Tiempo de vida de la sesión en minutos (120 min)
    'lifetime' => env('SESSION_LIFETIME', 120),

    'expire_on_close' => env('SESSION_EXPIRE_ON_CLOSE', false),

    // BLOQUE 3: Cifrado y ubicación de sesiones
    'encrypt' => env('SESSION_ENCRYPT', false),

    'files' => storage_path('framework/sessions'),

    'connection' => env('SESSION_CONNECTION'),

    'table' => env('SESSION_TABLE', 'sessions'),

    'store' => env('SESSION_STORE'),

    'lottery' => [2, 100],

    // BLOQUE 4: Parámetros de seguridad de la Cookie de sesión (HttpOnly y SameSite Lax contra CSRF)
    'cookie' => env(
        'SESSION_COOKIE',
        Str::slug(env('APP_NAME', 'laravel'), '_').'_session'
    ),

    'path' => env('SESSION_PATH', '/'),

    'domain' => env('SESSION_DOMAIN'),

    'secure' => env('SESSION_SECURE_COOKIE', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_SCHEME) === 'https'),

    'http_only' => env('SESSION_HTTP_ONLY', true),

    'same_site' => env('SESSION_SAME_SITE', 'lax'),

    'partitioned' => env('SESSION_PARTITIONED_COOKIE', false),

];
