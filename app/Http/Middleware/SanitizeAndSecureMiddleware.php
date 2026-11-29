<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ============================================================================
 * MIDDLEWARE DE SEGURIDAD HTTP: SanitizeAndSecureMiddleware
 * ============================================================================
 * Se ejecuta en cada petición web para cumplir dos objetivos de seguridad OWASP:
 * 1. Entrada: Limpiar etiquetas HTML/JS maliciosas (strip_tags) previniendo ataques XSS.
 * 2. Salida: Inyectar cabeceras de blindaje HTTP (nosniff, SAMEORIGIN, Referrer-Policy).
 */
class SanitizeAndSecureMiddleware
{
    /**
     * BLOQUE 1: Lista blanca de exclusión.
     * Las contraseñas, PINs y tokens CSRF no deben pasar por strip_tags para no alterar
     * caracteres especiales válidos que el usuario haya escrito en su clave.
     *
     * @var array<int, string>
     */
    private const EXCLUDED_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'pin_qf',
        'pin_acceso',
        'pins_acceso',
        '_token',
        '_method',
    ];

    /**
     * BLOQUE 2: Interceptor de petición y respuesta.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // 1. Sanitiza recursivamente todos los inputs recibidos del formulario o query string
        $sanitized = $this->sanitizeArray($request->all());
        $request->merge($sanitized);

        // 2. Continúa hacia el controlador y obtiene la respuesta generada
        $response = $next($request);

        // 3. Agrega cabeceras de seguridad recomendadas por OWASP contra secuestro de clics e interpretación errónea de tipos MIME
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');

        return $response;
    }

    /**
     * BLOQUE 3: Limpieza recursiva de arreglos de entrada (elimina bytes nulos y etiquetas HTML).
     *
     * @param  array<string|int, mixed>  $data
     * @return array<string|int, mixed>
     */
    private function sanitizeArray(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array($key, self::EXCLUDED_KEYS, true)) {
                continue;
            }

            if (is_array($value)) {
                $data[$key] = $this->sanitizeArray($value);
            } elseif (is_string($value)) {
                $clean = str_replace("\0", '', $value);
                $data[$key] = trim(strip_tags($clean));
            }
        }

        return $data;
    }
}
