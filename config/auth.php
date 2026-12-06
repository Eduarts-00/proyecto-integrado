<?php

use App\Models\User;

/**
 * ============================================================================
 * CONFIGURACIÓN DE AUTENTICACIÓN Y GUARDIAS DE SESIÓN (config/auth.php)
 * ============================================================================
 */

return [

    /* ------------------------------------------------------------------------
     * BLOQUE 1: Guardia de Autenticación por Defecto ('web')
     * ------------------------------------------------------------------------ */
    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    /* ------------------------------------------------------------------------
     * BLOQUE 2: Guardias de Sesión Activas
     * Utiliza almacenamiento en sesión vinculado al proveedor Eloquent 'users'.
     * ------------------------------------------------------------------------ */
    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
    ],

    /* ------------------------------------------------------------------------
     * BLOQUE 3: Proveedores de Usuarios (Vinculado a App\Models\User -> tabla 'usuarios')
     * ------------------------------------------------------------------------ */
    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', User::class),
        ],
    ],

    /* ------------------------------------------------------------------------
     * BLOQUE 4: Recuperación yTiempo de Expiración de Contraseñas
     * ------------------------------------------------------------------------ */
    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

];
