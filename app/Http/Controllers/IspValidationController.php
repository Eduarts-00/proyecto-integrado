<?php

namespace App\Http\Controllers;

use App\Models\IspLog;
use App\Services\AuditLogService;
use App\Services\RutValidator;
use App\Services\SaleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * ============================================================================
 * CONTROLADOR DE FISCALIZACIÓN SANITARIA ISP: IspValidationController
 * ============================================================================
 * Gestiona la Bandeja del Químico Farmacéutico (Director Técnico) para el control
 * de psicotrópicos y estupefacientes (D.S. N° 404/405 MINSAL):
 * - BLOQUE 1 (index, listPending): Bandeja de solicitudes pendientes e historial del Libro ISP.
 * - BLOQUE 2 (authorizePrescription): Valida RUN paciente/médico (Módulo 11) y el PIN
 *   criptográfico del Q.F., descuenta stock FEFO, emite la boleta y sella con SHA-256.
 * - BLOQUE 3 (rejectPrescription): Rechaza sanitariamente una receta dejando constancia del motivo.
 */
class IspValidationController extends Controller
{
    public function __construct(
        private readonly SaleService $saleService,
        private readonly AuditLogService $auditLogService
    ) {}

    public function index(Request $request)
    {
        $pendientes = IspLog::with(['medicamento', 'lote', 'vendedor'])
            ->where('estado', 'PENDIENTE')
            ->orderBy('created_at', 'asc')
            ->get();

        $autorizadasHoyCount = IspLog::where('estado', 'AUTORIZADO')
            ->whereDate('fecha_autorizacion', now()->toDateString())
            ->count();

        $historialIsp = IspLog::with(['medicamento', 'lote', 'vendedor', 'quimicoAutorizador', 'venta'])
            ->whereIn('estado', ['AUTORIZADO', 'RECHAZADO'])
            ->latest('updated_at')
            ->take(60)
            ->get();

        $rawSelectedId = $request->query('id_registro');
        $selectedValidation = null;

        if ($rawSelectedId !== null && $rawSelectedId !== '') {
            if (ctype_digit((string) $rawSelectedId) && (int) $rawSelectedId > 0) {
                $selectedValidation = IspLog::with(['medicamento', 'lote', 'vendedor'])
                    ->where('estado', 'PENDIENTE')
                    ->find((int) $rawSelectedId);
            }

            // Si alguien manipuló ?id_registro= en la URL apuntando a un ID inexistente o ya procesado, volver al primero pendiente
            if (! $selectedValidation) {
                $selectedValidation = $pendientes->first();
            }
        } else {
            $selectedValidation = $pendientes->first();
        }

        return view('autorizaciones.index', compact(
            'pendientes',
            'autorizadasHoyCount',
            'historialIsp',
            'selectedValidation'
        ));
    }

    public function listPending()
    {
        $pendientes = IspLog::with(['medicamento', 'lote', 'vendedor'])
            ->where('estado', 'PENDIENTE')
            ->orderBy('created_at', 'asc')
            ->get();

        return response()->json(['data' => $pendientes]);
    }

    /**
     * Aprueba la receta retenida validando el PIN criptográfico del Q.F., descuenta stock FEFO,
     * emite la boleta y sella el registro inmutable SHA-256 en el Libro ISP y MongoDB (CP-04).
     */
    public function authorizePrescription(Request $request, int $idRegistro)
    {
        $data = $request->validate([
            'rut_paciente' => ['required', 'string', 'min:8', 'max:15'],
            'rut_medico' => ['required', 'string', 'min:8', 'max:15'],
            'folio_receta' => ['required', 'string', 'min:4', 'max:30', 'regex:/^[A-Za-z0-9\-_]+$/'],
            'pin_qf' => ['required', 'string', 'min:4', 'max:10'],
        ]);

        $user = $request->user();
        if ($user->role !== 'quimico_farmaceutico') {
            abort(403, 'Solo el Químico Farmacéutico titular o delegado puede autorizar recetas retenidas.');
        }

        if (! RutValidator::validate($data['rut_paciente']) || ! RutValidator::validate($data['rut_medico'])) {
            $msg = 'El RUN del paciente o del médico prescriptor no cumple con la validación Módulo 11.';
            if ($request->expectsJson()) {
                return response()->json(['error' => $msg], 422);
            }

            return back()->withInput($request->except('pin_qf'))->with('error', $msg);
        }

        if (! $user->pin_qf || ! Hash::check($data['pin_qf'], $user->pin_qf)) {
            $this->auditLogService->recordSecurityEvent('FIRMA_QF_PIN_INVALIDO', [
                'id_registro' => $idRegistro,
                'folio_receta' => $data['folio_receta'],
            ], $user);

            if ($request->expectsJson()) {
                return response()->json(['error' => 'PIN criptográfico del Químico Farmacéutico inválido.'], 403);
            }

            return back()->with('error', 'PIN criptográfico inválido. Transacción bloqueada y reportada a auditoría.');
        }

        try {
            [$venta, $registro] = DB::transaction(function () use ($idRegistro, $data, $user) {
                $registro = IspLog::with(['medicamento', 'vendedor'])
                    ->where('id_registro', $idRegistro)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($registro->estado !== 'PENDIENTE') {
                    throw new RuntimeException('Esta solicitud ya fue procesada anteriormente.', 409);
                }

                $folioNormalizado = strtoupper(trim($data['folio_receta']));
                if (IspLog::where('id_registro', '!=', $registro->id_registro)
                    ->whereRaw('UPPER(folio_receta) = ?', [$folioNormalizado])
                    ->whereIn('estado', ['PENDIENTE', 'AUTORIZADO'])
                    ->lockForUpdate()
                    ->exists()) {
                    throw new RuntimeException("El folio de receta {$folioNormalizado} ya está registrado en otra operación del Libro Control ISP.", 422);
                }

                $registro->update([
                    'rut_paciente' => RutValidator::format($data['rut_paciente']),
                    'rut_medico' => RutValidator::format($data['rut_medico']),
                    'folio_receta' => $folioNormalizado,
                    'id_qf_autorizador' => $user->id_usuario,
                    'estado' => 'AUTORIZADO',
                    'fecha_autorizacion' => now(),
                ]);

                $vendedor = $registro->vendedor ?? $user;
                $venta = $this->saleService->executeTransaction(
                    [
                        [
                            'id_medicamento' => $registro->id_medicamento,
                            'cantidad' => $registro->cantidad ?: 1,
                        ],
                    ],
                    $vendedor,
                    null,
                    [
                        'id_registro' => $registro->id_registro,
                    ]
                );

                return [$venta, $registro->fresh()];
            });

            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'AUTORIZADO',
                    'venta' => $venta,
                    'registro_isp' => $registro,
                ], 200);
            }

            return redirect()->route('autorizaciones.index')->with(
                'success',
                "Receta Folio {$registro->folio_receta} autorizada correctamente. Boleta #{$venta->id_venta} emitida y registrada en el Libro Oficial ISP."
            )->with('ui_chime', 'sale');
        } catch (RuntimeException $e) {
            if ($request->expectsJson()) {
                return response()->json(['error' => $e->getMessage()], $e->getCode() ?: 422);
            }

            return back()->with('error', $e->getMessage());
        }
    }

    public function rejectPrescription(Request $request, int $idRegistro)
    {
        $user = $request->user();
        if (! $user || $user->role !== 'quimico_farmaceutico') {
            abort(403, 'Solo el Químico Farmacéutico titular o delegado puede rechazar recetas retenidas.');
        }

        $data = $request->validate([
            'motivo_rechazo' => ['required', 'string', 'min:4', 'max:120'],
        ]);

        $registro = IspLog::with('medicamento')->findOrFail($idRegistro);

        $registro->update([
            'id_qf_autorizador' => $user->id_usuario,
            'estado' => 'RECHAZADO',
            'motivo_rechazo' => $data['motivo_rechazo'],
            'fecha_autorizacion' => now(),
        ]);

        $this->auditLogService->recordSecurityEvent('RECHAZO_RECETA_ISP', [
            'id_registro' => $registro->id_registro,
            'folio_receta' => $registro->folio_receta,
            'medicamento' => $registro->medicamento?->nombre_comercial,
            'motivo' => $data['motivo_rechazo'],
        ], $user);

        return redirect()->route('autorizaciones.index')
            ->with('warning', "Receta Folio {$registro->folio_receta} fue RECHAZADA sanitariamente.");
    }
}
