<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ============================================================================
 * MIDDLEWARE DE PROTECCIÓN DE TRANSPORTE HTTP: SecureHttp
 * ============================================================================
 * Refuerza la seguridad de red de las respuestas HTTP:
 * - BLOQUE 1: Redirección forzada a HTTPS (308) cuando APP_URL está configurada con https.
 * - BLOQUE 2: Cabeceras de política de seguridad de contenido (CSP) y blindaje OWASP.
 * - BLOQUE 3: Cabeceras HSTS (Strict-Transport-Security) y control de caché privada.
 */
class SecureHttp
{
    public function handle(Request $request, Closure $next): Response
    {
        // BLOQUE 1: Verificación de protocolo seguro HTTPS
        $url = rtrim((string) config('app.url'), '/');
        $httpsConfigured = parse_url($url, PHP_URL_SCHEME) === 'https';

        if ($httpsConfigured && ! $request->isSecure()) {
            $response = $request->isMethodSafe()
                ? redirect()->away($url . $request->getRequestUri(), 308)
                : response('Realice esta operación mediante HTTPS.', 400);
        } else {
            $response = $next($request);
        }

        $response->headers->add([
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
            'X-Permitted-Cross-Domain-Policies' => 'none',
            'Content-Security-Policy' => implode('; ', [
                "default-src 'self'",
                "base-uri 'self'",
                "form-action 'self'",
                "frame-ancestors 'self'",
                "object-src 'none'",
                "script-src 'self' 'unsafe-inline' https://cdn.tailwindcss.com",
                "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://fonts.bunny.net",
                "font-src 'self' https://fonts.gstatic.com https://fonts.bunny.net",
                "img-src 'self' data: blob:",
            ]),
        ]);

        if ($request->isSecure() && $httpsConfigured) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        if ($request->hasSession()) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }
}
