<?php

namespace App\Http\Middleware;

use App\Services\AuditLogService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ============================================================================
 * MIDDLEWARE DE SANEAMIENTO DE ENTRADAS Y PROTECCIÓN ANTI-IDOR EN URLS
 * ============================================================================
 * 1. Limpia etiquetas HTML (anti-XSS) preservando credenciales y tokens.
 * 2. Valida que los parámetros numéricos de ruta estén dentro de rangos enteros
 *    válidos (1..2147483647) y bloquea intentos de manipular IDs de usuario en
 *    la URL (vulnerabilidad OWASP IDOR / BOLA).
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
     * Parámetros numéricos de ruta que identifican recursos internos.
     *
     * @var array<int, string>
     */
    private const NUMERIC_ROUTE_PARAMS = [
        'idUsuario',
        'idMedicamento',
        'idLote',
        'idConvenio',
        'idCliente',
        'idRegistro',
        'venta',
    ];

    /**
     * BLOQUE 2: Interceptor de petición y respuesta.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // 1. Validar que los parámetros numéricos en la URL sean enteros positivos válidos (sin desbordamiento ni alteración)
        $route = $request->route();
        if ($route) {
            foreach (self::NUMERIC_ROUTE_PARAMS as $paramName) {
                $rawVal = $route->parameter($paramName);
                if ($rawVal !== null) {
                    $strVal = (string) $rawVal;
                    if (! ctype_digit($strVal) || (int) $strVal < 1 || (float) $strVal > 2147483647) {
                        $esRutaPerfil = $request->is('perfil*') && $request->user() !== null;
                        try {
                            app(AuditLogService::class)->recordSecurityEvent(
                                $esRutaPerfil ? 'BLOQUEO_IDOR_PERFIL_AJENO' : 'BLOQUEO_IDOR_MANIPULACION_URL',
                                [
                                    'parametro' => $paramName,
                                    'valor_alterado' => substr($strVal, 0, 40),
                                    'ruta' => $request->path(),
                                ],
                                $request->user()
                            );
                        } catch (\Throwable) {
                        }

                        if ($request->expectsJson()) {
                            return response()->json([
                                'error' => $esRutaPerfil
                                    ? 'Bloqueo de Seguridad Anti-IDOR: No tiene permiso para acceder a otro perfil.'
                                    : 'Identificador de recurso en URL inválido o fuera de rango.',
                            ], $esRutaPerfil ? 403 : 400);
                        }

                        if ($esRutaPerfil) {
                            return redirect()->route('perfil.index')
                                ->with('error', 'Bloqueo de Seguridad Anti-IDOR: Identificador de perfil inválido o alterado en la URL. El intento fue registrado en la Bitácora de Auditoría.');
                        }

                        return redirect()->route('login')->with('error', 'Bloqueo de Seguridad: Identificador de URL inválido o alterado.');
                    }
                }
            }
        }

        // 2. Sanitiza recursivamente los inputs escalares/arreglos sin contaminar bolsas de archivos subidos
        $sanitized = $this->sanitizeArray($request->input());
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
