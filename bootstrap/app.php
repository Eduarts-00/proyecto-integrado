<?php

use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\SanitizeAndSecureMiddleware;
use App\Http\Middleware\SecureHttp;
use App\Services\AuditLogService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * ============================================================================
 * ARCHIVO DE ARRANQUE DEL NÚCLEO (bootstrap/app.php) — FARMANET PRO
 * ============================================================================
 * Configura los 3 pilares de inicialización de la aplicación:
 * - BLOQUE 1 (withRouting): Archivos de rutas web, comandos de consola y chequeo de salud.
 * - BLOQUE 2 (withMiddleware): Sanitización global anti-XSS y alias 'role' para RBAC.
 * - BLOQUE 3 (withExceptions): Blindaje de errores de base de datos para no exponer SQL.
 */
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->append(SecureHttp::class);
        $middleware->trustProxies(
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_AWS_ELB,
        );
        $middleware->web(append: [
            SanitizeAndSecureMiddleware::class,
        ]);

        $middleware->alias([
            'role' => EnsureRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->dontFlash(['pin_qf', 'pin_acceso', 'pins_acceso', 'autorizacion_isp']);
        // Blindaje de Base de Datos: Jamás exponer consultas SQL, SQLSTATE ni estructura de tablas al Frontend
        $exceptions->render(function (QueryException|PDOException $e, Request $request) {
            Log::error('Excepción de base de datos interceptada por capa de seguridad', [
                'code' => $e->getCode(),
                'url' => $request->fullUrl(),
                'user_id' => $request->user()?->id_usuario,
            ]);

            try {
                app(AuditLogService::class)->recordSecurityEvent('BLOQUEO_EXCEPCION_INTEGRIDAD_BD', [
                    'ruta' => $request->path(),
                    'metodo' => $request->method(),
                    'codigo_sql' => (string) $e->getCode(),
                ], $request->user());
            } catch (Throwable) {
                // Continuar de forma segura si la bitácora no está disponible
            }

            $mensajeSeguro = 'Operación rechazada por validación de integridad y rango de datos. Verifique que los valores ingresados sean válidos.';

            if ($request->expectsJson()) {
                return response()->json([
                    'error' => $mensajeSeguro,
                ], 422);
            }

            return back()->withInput($request->except(['password', 'password_confirmation', 'current_password', 'pin_qf', 'pin_acceso', 'pins_acceso', 'autorizacion_isp']))
                ->with('error', $mensajeSeguro);
        });

        $exceptions->render(function (InvalidSignatureException $e, Request $request) {
            try {
                app(AuditLogService::class)->recordSecurityEvent('BLOQUEO_IDOR_MANIPULACION_URL', [
                    'ruta' => $request->path(),
                    'metodo' => $request->method(),
                    'detalle' => 'Firma criptográfica HMAC-SHA256 de URL inválida o identificador alterado manualmente',
                ], $request->user());
            } catch (Throwable) {
            }

            return null;
        });

        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() === 419 && $request->routeIs('login.demo') && ! $request->expectsJson()) {
                return redirect()->route('login')->withErrors([
                    'pin_acceso' => 'La sesión se renovó. Selecciona el operador e ingresa su PIN nuevamente.',
                ]);
            }
        });

        $exceptions->render(function (NotFoundHttpException|MethodNotAllowedHttpException $e, Request $request) {
            if (! $request->expectsJson()) {
                return redirect()->route('login');
            }
        });
    })->create();
