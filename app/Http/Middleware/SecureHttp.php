<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ============================================================================
 * MIDDLEWARE DE PROTECCIÓN DE TRANSPORTE HTTP: SecureHttp
 * ============================================================================
 * Refuerza la seguridad de red de las respuestas HTTP en local y AWS (ALB/CloudFront):
 * - BLOQUE 1: Redirección forzada a HTTPS (308) cuando APP_URL usa https://,
 *   permitiendo el chequeo interno '/up' para AWS Application Load Balancer.
 * - BLOQUE 2: Cabeceras Content-Security-Policy (con soporte S3/CDN) y blindaje OWASP.
 * - BLOQUE 3: Cabeceras HSTS (Strict-Transport-Security) y control de caché privada.
 */
class SecureHttp
{
    public function handle(Request $request, Closure $next): Response
    {
        // BLOQUE 1: Verificación de protocolo seguro HTTPS (eximiendo health check interno de AWS ALB)
        $url = rtrim((string) config('app.url'), '/');
        $httpsConfigured = parse_url($url, PHP_URL_SCHEME) === 'https';
        $isHealthCheck = $request->is('up') && $request->isMethodSafe();

        if ($httpsConfigured && ! $request->isSecure() && ! $isHealthCheck) {
            $response = $request->isMethodSafe()
                ? redirect()->away($url.$request->getRequestUri(), 308)
                : response('Realice esta operación mediante HTTPS.', 400);
        } else {
            $response = $next($request);
        }

        $imgSources = ["'self'", 'data:', 'blob:'];
        if ($cloudOrigin = $this->resolveCloudAssetOrigin()) {
            $imgSources[] = $cloudOrigin;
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
                'img-src '.implode(' ', array_unique($imgSources)),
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

    /**
     * Obtiene el origen HTTPS de Amazon S3 o CloudFront si está configurado para el catálogo.
     */
    private function resolveCloudAssetOrigin(): ?string
    {
        $awsUrl = trim((string) config('filesystems.disks.s3.url', ''));
        if ($awsUrl !== '') {
            $scheme = parse_url($awsUrl, PHP_URL_SCHEME);
            $host = parse_url($awsUrl, PHP_URL_HOST);
            if ($scheme === 'https' && is_string($host) && $host !== '') {
                return 'https://'.$host;
            }
        }

        $bucket = trim((string) config('filesystems.disks.s3.bucket', ''));
        $region = trim((string) config('filesystems.disks.s3.region', 'us-east-1'));
        if ($bucket !== '' && preg_match('/\A[a-z0-9.\-]+\z/i', $bucket) && preg_match('/\A[a-z0-9\-]+\z/i', $region)) {
            return "https://{$bucket}.s3.{$region}.amazonaws.com";
        }

        return null;
    }
}
