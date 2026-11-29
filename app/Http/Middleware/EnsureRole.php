<?php

namespace App\Http\Middleware;

use App\Services\AuditLogService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ============================================================================
 * MIDDLEWARE RBAC: EnsureRole (Control de Acceso Basado en Roles)
 * ============================================================================
 * Intercepta las peticiones HTTP antes de llegar al Controlador para verificar:
 * 1. Que exista un usuario autenticado.
 * 2. Que su cuenta siga activa en base de datos (si fue deshabilitado, cierra su sesión).
 * 3. Que el rol del usuario coincida con los roles autorizados en la ruta.
 */
class EnsureRole
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    /**
     * Evalúa el acceso bajo el principio de mínimo privilegio (HU-05 CA-03).
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        // BLOQUE 1: Verificación de sesión activa
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        // BLOQUE 2: Verificación de estado de habilitación del funcionario (baja inmediata si fue deshabilitado)
        if (! $user->activo) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'rut' => 'Su cuenta de acceso se encuentra deshabilitada.',
            ]);
        }

        // BLOQUE 3: Validación del código de rol frente a los roles permitidos en la ruta
        $user->loadMissing('rol');

        if (! in_array($user->role, $roles, true)) {
            // Si el rol no está autorizado, registra el intento bloqueado en la bitácora forense SHA-256
            $this->auditLogService->recordSecurityEvent('ACCESO_NO_AUTORIZADO_RBAC_403', [
                'ruta' => $request->path(),
                'metodo' => $request->method(),
                'rol_actual' => $user->role,
                'roles_requeridos' => implode(',', $roles),
            ], $user);

            if ($request->expectsJson()) {
                return response()->json([
                    'error' => 'Acceso denegado (403 Forbidden). Su rol (' . $user->role_label . ') no tiene privilegios para este módulo.',
                ], 403);
            }

            abort(403, 'Acceso denegado por política RBAC de Mínimo Privilegio.');
        }

        return $next($request);
    }
}
