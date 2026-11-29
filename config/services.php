<?php

/**
 * ============================================================================
 * CONFIGURACIÓN DE SERVICIOS EXTERNOS (config/services.php)
 * ============================================================================
 */

return [

    // Credenciales opcionales para integraciones externas (Postmark, AWS SES, Slack)
    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
