<?php

/**
 * ============================================================================
 * CONFIGURACIÓN GENERAL DE LA APLICACIÓN (config/app.php)
 * ============================================================================
 */

return [

    /* ------------------------------------------------------------------------
     * BLOQUE 1: Nombre e Identificación del Sistema
     * ------------------------------------------------------------------------ */
    'name' => env('APP_NAME', 'Laravel'),

    /* ------------------------------------------------------------------------
     * BLOQUE 2: Entorno de Ejecución (local, testing, production) y Depuración
     * ------------------------------------------------------------------------ */
    'env' => env('APP_ENV', 'production'),

    'debug' => (bool) env('APP_DEBUG', false),

    'url' => env('APP_URL', 'http://localhost'),

    /* ------------------------------------------------------------------------
     * BLOQUE 3: Zona Horaria e Idioma Regional (Chile - America/Santiago)
     * ------------------------------------------------------------------------ */
    'timezone' => env('APP_TIMEZONE', 'UTC'),

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /* ------------------------------------------------------------------------
     * BLOQUE 4: Cifrado Criptográfico (AES-256-CBC) y Llave Maestra APP_KEY
     * ------------------------------------------------------------------------ */
    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    /* ------------------------------------------------------------------------
     * BLOQUE 5: Controlador de Modo de Mantenimiento
     * ------------------------------------------------------------------------ */
    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
