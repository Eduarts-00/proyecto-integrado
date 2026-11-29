<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ============================================================================
 * MIDDLEWARE DE SANEAMIENTO DE ENTRADAS
 * ============================================================================
 * Limpia etiquetas HTML y conserva las credenciales y tokens tal como se recibieron.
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

        return $next($request);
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
