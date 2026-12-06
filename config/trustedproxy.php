<?php

/**
 * ============================================================================
 * CONFIGURACIÓN DE PROXIES DE CONFIANZA (config/trustedproxy.php)
 * ============================================================================
 * Define los balanceadores de carga (ej. AWS Application Load Balancer / CloudFront)
 * autorizados para reenviar cabeceras X-Forwarded-Proto, X-Forwarded-Port y X-Forwarded-For.
 * Acepta '*' (cuando la instancia EC2 reside en subred privada protegida por Security Group)
 * o una lista separada por comas de IPs / bloques CIDR (ej. "10.0.0.0/16").
 */
$rawProxies = trim((string) env('TRUSTED_PROXIES', ''));

if ($rawProxies === '*' || $rawProxies === '**') {
    $parsedProxies = $rawProxies;
} else {
    $parsedProxies = array_values(array_filter(
        array_map('trim', explode(',', $rawProxies)),
        fn (string $proxy) => filter_var(explode('/', $proxy, 2)[0], FILTER_VALIDATE_IP) !== false
    ));
}

return [
    'proxies' => $parsedProxies,
];
