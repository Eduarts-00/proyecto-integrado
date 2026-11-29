<?php

/**
 * ============================================================================
 * CONFIGURACIÓN DE PROXIES DE CONFIANZA (config/trustedproxy.php)
 * ============================================================================
 * Define la lista de direcciones IP de balanceadores de carga o proxies inversos
 * autorizados para reenviar cabeceras X-Forwarded-Proto / X-Forwarded-For.
 */

return [
    'proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))),
        fn (string $proxy) => filter_var(explode('/', $proxy, 2)[0], FILTER_VALIDATE_IP) !== false)),
];
