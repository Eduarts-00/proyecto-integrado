<?php

namespace App\Http\Controllers;

use App\Models\HealthAgreement;
use App\Models\Medication;
use App\Services\AuditLogService;
use App\Services\OfficialVademecumSyncService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * ============================================================================
 * CONTROLADOR DE CONVENIOS Y AFILIACIÓN: HealthAgreementController
 * ============================================================================
 * Administra tanto el programa propio de afiliación de la farmacia (Club FarmaNet)
 * como los convenios institucionales (Fonasa, GES/AUGE, Isapres, Cajas):
 * - BLOQUE 1 (index): Consulta y filtrado de convenios y productos con descuento.
 * - BLOQUE 2 (store, update): Gestión de convenios y adición/retiro de productos
 *   con soporte de porcentaje específico por ítem.
 * - BLOQUE 3 (syncOfficial): Sincronización en tiempo real contra datos abiertos
 *   oficiales del Gobierno de Chile (datos.gob.cl · MINSAL/ISP D.S. N° 500).
 * - BLOQUE 4 (toggleStatus, destroy): Habilitación o suspensión de convenios.
 */
class HealthAgreementController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly OfficialVademecumSyncService $officialSyncService,
    ) {}

    public function index(Request $request)
    {
        $filtroEstado = (string) $request->query('estado', 'todos');
        $rawDesde = trim((string) $request->query('desde', ''));
        $rawHasta = trim((string) $request->query('hasta', ''));
        $abrirGestionAfiliacion = $request->boolean('gestionar_afiliacion', false);

        $fechaDesde = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDesde) && $rawDesde >= '2020-01-01' && $rawDesde <= '2035-12-31'
            ? $rawDesde
            : null;
        $fechaHasta = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawHasta) && $rawHasta >= '2020-01-01' && $rawHasta <= '2035-12-31'
            ? $rawHasta
            : null;

        if ($fechaDesde && $fechaHasta && $fechaDesde > $fechaHasta) {
            [$fechaDesde, $fechaHasta] = [$fechaHasta, $fechaDesde];
        }

        $query = HealthAgreement::with('medicamentos')
            ->orderByDesc('es_afiliacion_farmacia')
            ->orderBy('id_convenio', 'asc');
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
        $medicamentosCatalogo = Medication::where('activo', true)
            ->orderByDesc('es_medicamento')
            ->orderBy('nombre_comercial')
            ->get();

        return view('convenios.index', compact(
            'convenios',
            'medicamentosCatalogo',
            'filtroEstado',
            'fechaDesde',
            'fechaHasta',
            'abrirGestionAfiliacion'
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
            'porcentajes_especificos' => ['nullable', 'array', 'max:500'],
            'porcentajes_especificos.*' => ['nullable', 'numeric', 'min:1', 'max:100'],
            'fecha_inicio' => ['nullable', 'date', 'date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before_or_equal:'.$maxDate],
            'fecha_fin' => ['nullable', 'date', 'date_format:Y-m-d', 'after_or_equal:fecha_inicio', 'before_or_equal:'.$maxDate],
        ]);

        $nombreNormalizado = (string) preg_replace('/\s+/u', ' ', trim($data['nombre_convenio']));
        if (HealthAgreement::whereRaw('LOWER(nombre_convenio) = ?', [mb_strtolower($nombreNormalizado)])->exists()) {
            return back()
                ->withInput()
                ->withErrors(['nombre_convenio' => "Ya existe un convenio registrado con el nombre '{$nombreNormalizado}'."])
                ->with('error', "Ya existe un convenio registrado con el nombre '{$nombreNormalizado}'.");
        }

        $aplicaTodo = isset($data['aplica_todo_catalogo']) ? (bool) $data['aplica_todo_catalogo'] : true;

        $convenio = HealthAgreement::create([
            'nombre_convenio' => $nombreNormalizado,
            'porcentaje_descuento' => (float) $data['porcentaje_descuento'],
            'aplica_todo_catalogo' => $aplicaTodo,
            'es_afiliacion_farmacia' => false,
            'fuente_datos' => 'Configuración Administrativa',
            'fecha_inicio' => $data['fecha_inicio'] ?? null,
            'fecha_fin' => $data['fecha_fin'] ?? null,
            'activo' => true,
        ]);

        if (! $aplicaTodo && ! empty($data['medicamentos_ids'])) {
            $syncData = $this->buildPivotSyncArray(
                $data['medicamentos_ids'],
                $data['porcentajes_especificos'] ?? [],
                false
            );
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
            'porcentajes_especificos' => ['nullable', 'array', 'max:500'],
            'porcentajes_especificos.*' => ['nullable', 'numeric', 'min:1', 'max:100'],
            'fecha_inicio' => ['nullable', 'date', 'date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before_or_equal:'.$maxDate],
            'fecha_fin' => ['nullable', 'date', 'date_format:Y-m-d', 'after_or_equal:fecha_inicio', 'before_or_equal:'.$maxDate],
            'activo' => ['nullable', 'boolean'],
        ]);

        $convenio = HealthAgreement::findOrFail($idConvenio);
        $nombreNormalizado = (string) preg_replace('/\s+/u', ' ', trim($data['nombre_convenio']));
        if (HealthAgreement::where('id_convenio', '!=', $convenio->id_convenio)
            ->whereRaw('LOWER(nombre_convenio) = ?', [mb_strtolower($nombreNormalizado)])
            ->exists()) {
            return back()
                ->withInput()
                ->withErrors(['nombre_convenio' => "Ya existe otro convenio con el nombre '{$nombreNormalizado}'."])
                ->with('error', "Ya existe otro convenio con el nombre '{$nombreNormalizado}'.");
        }

        $aplicaTodo = isset($data['aplica_todo_catalogo'])
            ? (bool) $data['aplica_todo_catalogo']
            : $convenio->aplica_todo_catalogo;

        $convenio->update([
            'nombre_convenio' => $nombreNormalizado,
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
                $syncData = $this->buildPivotSyncArray(
                    $data['medicamentos_ids'] ?? [],
                    $data['porcentajes_especificos'] ?? [],
                    (bool) $convenio->es_afiliacion_farmacia
                );
                $convenio->medicamentos()->sync($syncData);
            }
        }

        $this->auditLogService->recordSecurityEvent('ACTUALIZACION_CONVENIO_SALUD', [
            'id_convenio' => $convenio->id_convenio,
            'nombre_convenio' => $convenio->nombre_convenio,
            'porcentaje_descuento' => $convenio->porcentaje_descuento,
            'aplica_todo_catalogo' => $convenio->aplica_todo_catalogo,
            'productos_adheridos' => $aplicaTodo ? 'TODO_EL_CATALOGO' : count($data['medicamentos_ids'] ?? []),
            'activo' => $convenio->activo,
        ], $request->user());

        return redirect()->route('convenios.index')
            ->with('success', "Cobertura y productos de '{$convenio->nombre_convenio}' actualizados correctamente.");
    }

    /**
     * Sincroniza los convenios institucionales en tiempo real consultando el registro
     * oficial de Datos Abiertos del Gobierno de Chile (datos.gob.cl · MINSAL/ISP D.S. 500).
     */
    public function syncOfficial(Request $request): RedirectResponse
    {
        if (! $request->user()?->hasPermission('convenios.manage')) {
            abort(403, 'Solo el Administrador General puede sincronizar convenios con registros oficiales.');
        }

        $data = $request->validate([
            'id_convenio' => ['nullable', 'integer', 'min:1', 'exists:convenios_salud,id_convenio'],
        ]);

        $onlyId = ! empty($data['id_convenio']) ? (int) $data['id_convenio'] : null;
        $resultado = $this->officialSyncService->syncOfficialAgreements($onlyId, $request->user());

        $modoLabel = $resultado['modo'] === 'TIEMPO_REAL'
            ? 'Conexión en tiempo real exitosa'
            : 'Actualizado con catálogo normativo local';

        return redirect()->route('convenios.index')->with(
            'success',
            "{$modoLabel}: {$resultado['convenios_actualizados']} convenio(s) sincronizado(s) desde {$resultado['fuente']} ({$resultado['principios_oficiales_count']} principios activos verificados)."
        );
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

    /**
     * Construye el arreglo de sincronización pivote filtrando productos válidos y su porcentaje específico opcional.
     *
     * @param  array<int, int|string>  $medicamentosIds
     * @param  array<int|string, mixed>  $porcentajesEspecificos
     * @return array<int, array{activo: bool, porcentaje_especifico: ?float}>
     */
    private function buildPivotSyncArray(array $medicamentosIds, array $porcentajesEspecificos, bool $allowNonMedications): array
    {
        $cleanIds = array_values(array_unique(array_map('intval', $medicamentosIds)));
        if (empty($cleanIds)) {
            return [];
        }

        $validIdsQuery = Medication::whereIn('id_medicamento', $cleanIds);
        if (! $allowNonMedications) {
            $validIdsQuery->where('es_medicamento', true);
        }
        $allowedSet = array_flip($validIdsQuery->pluck('id_medicamento')->map(fn ($v) => (int) $v)->all());

        $syncData = [];
        foreach ($cleanIds as $idMed) {
            if (! isset($allowedSet[$idMed])) {
                continue;
            }
            $rawPct = $porcentajesEspecificos[$idMed] ?? null;
            $pctEspecifico = ($rawPct !== null && $rawPct !== '' && is_numeric($rawPct))
                ? min(100.0, max(1.0, round((float) $rawPct, 2)))
                : null;

            $syncData[$idMed] = [
                'activo' => true,
                'porcentaje_especifico' => $pctEspecifico,
            ];
        }

        return $syncData;
    }
}
