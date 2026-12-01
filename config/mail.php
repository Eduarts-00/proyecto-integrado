<?php

/**
 * ============================================================================
 * CONFIGURACIÓN DE CORREO ELECTRÓNICO (config/mail.php)
 * ============================================================================
 */

return [

    // BLOQUE 1: Transporte de correo predeterminado
    'default' => env('MAIL_MAILER', 'log'),

    'invoice_recipient' => env('MAIL_INVOICE_RECIPIENT'),

    // BLOQUE 2: Servidores de transporte disponibles (SMTP, SES, Sendmail, Log)
    'mailers' => [

        'smtp' => [
            'transport' => 'smtp',
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'scheme' => env('MAIL_SCHEME'),
            'require_tls' => true,
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => 15,
            'local_domain' => env('MAIL_EHLO_DOMAIN'),
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
        ],

    ],

    // BLOQUE 3: Remitente institucional global
    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'notificaciones@farmanet.cl'),
        'name' => env('MAIL_FROM_NAME', 'FarmaNet Pro'),
    ],

];
