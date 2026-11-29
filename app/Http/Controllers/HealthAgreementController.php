<?php

namespace App\Http\Controllers;

use App\Models\HealthAgreement;
use App\Models\Medication;
use App\Services\AuditLogService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * ============================================================================
 * CONTROLADOR DE CONVENIOS DE SALUD: HealthAgreementController
 * ============================================================================
 * Administra los convenios institucionales (Fonasa, GES/AUGE, Isapres) y sus
 * petitorios/vademécums de medicamentos adheridos:
 * - BLOQUE 1 (index): Consulta y filtrado de convenios por estado de vigencia y fechas.
 * - BLOQUE 2 (store, update): Alta y edición de convenios sincronizando su tabla pivote
 *   de medicamentos cubiertos ('convenio_medicamento') y registrando auditoría.
 * - BLOQUE 3 (toggleStatus, destroy): Habilitación o suspensión de convenios.
 */
class HealthAgreementController extends Controller
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    public function index(Request $request)
    {
        $filtroEstado = (string) $request->query('estado', 'todos');
        $rawDesde = trim((string) $request->query('desde', ''));
        $rawHasta = trim((string) $request->query('hasta', ''));

        $fechaDesde = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDesde) && $rawDesde >= '2020-01-01' && $rawDesde <= '2035-12-31'
            ? $rawDesde
            : null;
        $fechaHasta = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawHasta) && $rawHasta >= '2020-01-01' && $rawHasta <= '2035-12-31'
            ? $rawHasta
            : null;

        if ($fechaDesde && $fechaHasta && $fechaDesde > $fechaHasta) {
            [$fechaDesde, $fechaHasta] = [$fechaHasta, $fechaDesde];
        }

        $query = HealthAgreement::with('medicamentos')->orderBy('id_convenio', 'asc');
        $hoy = Carbon::today()->toDateString();

        if ($filtroEstado === 'vigentes') {
            $query->vigentes();
        } elseif ($filtroEstado === 'vencidos') {
            $query->where('activo', true)
                ->whereNotNull('fecha_fin')
                ->whereDate('fecha_fin', '<', $hoy);
        } elseif ($filtroEstado === 'programados') {
            $query->where('activo', true)
                ->whereNotNull('fecha_inicio')
                ->whereDate('fecha_inicio', '>', $hoy);
        } elseif ($filtroEstado === 'deshabilitados') {
            $query->where('activo', false);
        }

        if (! empty($fechaDesde)) {
            $query->where(function ($q) use ($fechaDesde) {
                $q->whereNull('fecha_fin')
                    ->orWhereDate('fecha_fin', '>=', $fechaDesde);
            });
        }

        if (! empty($fechaHasta)) {
            $query->where(function ($q) use ($fechaHasta) {
                $q->whereNull('fecha_inicio')
                    ->orWhereDate('fecha_inicio', '<=', $fechaHasta);
            });
        }

        $convenios = $query->get();
        $medicamentosCatalogo = Medication::where('activo', true)->orderBy('nombre_comercial')->get();

        return view('convenios.index', compact(
            'convenios',
            'medicamentosCatalogo',
            'filtroEstado',
            'fechaDesde',
            'fechaHasta'
        ));
    }

    public function store(Request $request)
    {
        if (! $request->user()?->hasPermission('convenios.manage')) {
            abort(403, 'Solo el Administrador General está facultado para agregar nuevos convenios de salud.');
        }

        $maxDate = now()->addYears(5)->toDateString();
        $data = $request->validate([
            'nombre_convenio' => ['required', 'string', 'min:3', 'max:80'],
            'porcentaje_descuento' => ['required', 'numeric', 'min:0', 'max:100'],
            'aplica_todo_catalogo' => ['nullable', 'boolean'],
            'medicamentos_ids' => ['nullable', 'array', 'max:500'],
            'medicamentos_ids.*' => ['integer', 'min:1', 'max:2147483647', 'exists:medicamentos,id_medicamento'],
            'fecha_inicio' => ['nullable', 'date', 'date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before_or_equal:' . $maxDate],
            'fecha_fin' => ['nullable', 'date', 'date_format:Y-m-d', 'after_or_equal:fecha_inicio', 'before_or_equal:' . $maxDate],
        ]);

        $aplicaTodo = isset($data['aplica_todo_catalogo']) ? (bool) $data['aplica_todo_catalogo'] : true;

        $convenio = HealthAgreement::create([
            'nombre_convenio' => trim($data['nombre_convenio']),
            'porcentaje_descuento' => (float) $data['porcentaje_descuento'],
            'aplica_todo_catalogo' => $aplicaTodo,
            'fecha_inicio' => $data['fecha_inicio'] ?? null,
            'fecha_fin' => $data['fecha_fin'] ?? null,
            'activo' => true,
        ]);

        if (! $aplicaTodo && ! empty($data['medicamentos_ids'])) {
            $syncData = [];
            foreach ($data['medicamentos_ids'] as $idMed) {
                $syncData[(int) $idMed] = ['activo' => true];
            }
            $convenio->medicamentos()->sync($syncData);
        }

        $this->auditLogService->recordSecurityEvent('CREACION_CONVENIO_SALUD', [
            'id_convenio' => $convenio->id_convenio,
            'nombre_convenio' => $convenio->nombre_convenio,
            'porcentaje_descuento' => $convenio->porcentaje_descuento,
            'aplica_todo_catalogo' => $convenio->aplica_todo_catalogo,
            'medicamentos_vademecum_count' => $aplicaTodo ? 'TODO_EL_CATALOGO' : count($data['medicamentos_ids'] ?? []),
            'fecha_inicio' => $convenio->fecha_inicio?->toDateString(),
            'fecha_fin' => $convenio->fecha_fin?->toDateString(),
        ], $request->user());

        return redirect()->route('convenios.index')
            ->with('success', "Convenio '{$data['nombre_convenio']}' registrado exitosamente con su cobertura de vademécum.");
    }

    public function update(Request $request, int $idConvenio)
    {
        if (! $request->user()?->hasPermission('convenios.manage')) {
            abort(403, 'Solo el Administrador General está facultado para editar convenios de salud.');
        }

        $maxDate = now()->addYears(5)->toDateString();
        $data = $request->validate([
            'nombre_convenio' => ['required', 'string', 'min:3', 'max:80'],
            'porcentaje_descuento' => ['required', 'numeric', 'min:0', 'max:100'],
            'aplica_todo_catalogo' => ['nullable', 'boolean'],
            'medicamentos_ids' => ['nullable', 'array', 'max:500'],
            'medicamentos_ids.*' => ['integer', 'min:1', 'max:2147483647', 'exists:medicamentos,id_medicamento'],
            'fecha_inicio' => ['nullable', 'date', 'date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before_or_equal:' . $maxDate],
            'fecha_fin' => ['nullable', 'date', 'date_format:Y-m-d', 'after_or_equal:fecha_inicio', 'before_or_equal:' . $maxDate],
            'activo' => ['nullable', 'boolean'],
        ]);

        $convenio = HealthAgreement::findOrFail($idConvenio);
        $aplicaTodo = isset($data['aplica_todo_catalogo'])
            ? (bool) $data['aplica_todo_catalogo']
            : $convenio->aplica_todo_catalogo;

        $convenio->update([
            'nombre_convenio' => trim($data['nombre_convenio']),
            'porcentaje_descuento' => (float) $data['porcentaje_descuento'],
            'aplica_todo_catalogo' => $aplicaTodo,
            'fecha_inicio' => $data['fecha_inicio'] ?? null,
            'fecha_fin' => $data['fecha_fin'] ?? null,
            'activo' => isset($data['activo']) ? (bool) $data['activo'] : $convenio->activo,
        ]);

        if ($request->has('aplica_todo_catalogo') || $request->has('medicamentos_ids')) {
            if ($aplicaTodo) {
                $convenio->medicamentos()->detach();
            } else {
                $syncData = [];
                foreach ($data['medicamentos_ids'] ?? [] as $idMed) {
                    $syncData[(int) $idMed] = ['activo' => true];
                }
                $convenio->medicamentos()->sync($syncData);
            }
        }

        $this->auditLogService->recordSecurityEvent('ACTUALIZACION_CONVENIO_SALUD', [
            'id_convenio' => $convenio->id_convenio,
            'nombre_convenio' => $convenio->nombre_convenio,
            'porcentaje_descuento' => $convenio->porcentaje_descuento,
            'aplica_todo_catalogo' => $convenio->aplica_todo_catalogo,
            'fecha_inicio' => $convenio->fecha_inicio?->toDateString(),
            'fecha_fin' => $convenio->fecha_fin?->toDateString(),
            'activo' => $convenio->activo,
        ], $request->user());

        return redirect()->route('convenios.index')
            ->with('success', "Convenio '{$convenio->nombre_convenio}' y su vademécum de medicamentos actualizados.");
    }

    public function toggleStatus(Request $request, int $idConvenio)
    {
        if (! $request->user()?->hasPermission('convenios.manage')) {
            abort(403, 'Solo el Administrador General está facultado para modificar el estado de convenios de salud.');
        }

        $convenio = HealthAgreement::findOrFail($idConvenio);
        $convenio->activo = ! $convenio->activo;
        $convenio->save();

        $evento = $convenio->activo ? 'HABILITACION_CONVENIO_SALUD' : 'DESHABILITACION_CONVENIO_SALUD';

        $this->auditLogService->recordSecurityEvent($evento, [
            'id_convenio' => $convenio->id_convenio,
            'nombre_convenio' => $convenio->nombre_convenio,
            'activo' => $convenio->activo,
        ], $request->user());

        $msg = $convenio->activo
            ? "Convenio '{$convenio->nombre_convenio}' habilitado para su uso en el Punto de Venta."
            : "Convenio '{$convenio->nombre_convenio}' deshabilitado.";

        return redirect()->route('convenios.index')->with('success', $msg);
    }

    public function destroy(Request $request, int $idConvenio)
    {
        if (! $request->user()?->hasPermission('convenios.manage')) {
            abort(403, 'Solo el Administrador General está facultado para deshabilitar convenios de salud.');
        }

        $convenio = HealthAgreement::findOrFail($idConvenio);
        $convenio->update(['activo' => false]);

        $this->auditLogService->recordSecurityEvent('DESHABILITACION_CONVENIO_SALUD', [
            'id_convenio' => $idConvenio,
            'nombre_convenio' => $convenio->nombre_convenio,
            'activo' => false,
        ], $request->user());

        return redirect()->route('convenios.index')
            ->with('success', "Convenio '{$convenio->nombre_convenio}' deshabilitado.");
    }
}
