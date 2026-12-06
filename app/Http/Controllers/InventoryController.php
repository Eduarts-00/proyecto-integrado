<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Medication;
use App\Services\AuditLogService;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * ============================================================================
 * CONTROLADOR DE LOGÍSTICA E INVENTARIO FEFO: InventoryController
 * ============================================================================
 * Gestiona el abastecimiento y control sanitario de stock:
 * - BLOQUE 1 (index, getFefoList): Visualización y filtrado de lotes por ubicación
 *   (Vitrina, Bodega, Bajas, Catálogo), estado FEFO y alertas de poco stock.
 * - BLOQUE 2 (registerBatch, transferToDisplay, transferToStorage): Ingreso de nuevas
 *   remesas físicas y traspasos entre Bodega y Vitrina auditados en la bitácora.
 * - BLOQUE 3 (toggleBatchStatus): Baja sanitaria por caducidad o merma (exclusivo Q.F. - D.S. 466).
 * - BLOQUE 4 (storeMedication, updateMedication, togglePrescriptionRestriction):
 *   Mantenedor del catálogo farmacéutico y condición de Receta Retenida ISP.
 */
class InventoryController extends Controller
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly AuditLogService $auditLogService
    ) {}

    public function index(Request $request)
    {
        $ubicacion = strtoupper((string) $request->query('ubicacion', 'VITRINA'));
        if (! in_array($ubicacion, ['VITRINA', 'BODEGA', 'TODOS', 'BAJAS', 'CATALOGO'], true)) {
            $ubicacion = 'VITRINA';
        }
        $search = substr(trim((string) $request->query('q', '')), 0, 120);
        $fefo = strtolower(trim((string) $request->query('fefo', '')));
        if (! in_array($fefo, ['', 'por_vencer', 'critico', 'alerta', 'optimo'], true)) {
            $fefo = '';
        }

        $stockFilter = strtolower(trim((string) $request->query('stock', '')));
        if (! in_array($stockFilter, ['', 'bajo', 'optimo'], true)) {
            $stockFilter = '';
        }

        $orden = strtolower(trim((string) $request->query('orden', '')));
        if (! in_array($orden, ['', 'fefo_asc', 'stock_asc', 'stock_desc', 'nombre_asc', 'precio_desc', 'categoria_asc'], true)) {
            $orden = '';
        }

        $tipoProducto = strtolower(trim((string) $request->query('tipo', 'todos')));
        if (! in_array($tipoProducto, ['todos', 'medicamentos', 'cuidado'], true)) {
            $tipoProducto = 'todos';
        }

        $categoriaFiltro = substr(trim((string) $request->query('categoria', '')), 0, 60);

        $reponerMedId = max(0, (int) $request->query('reponer_med', 0));

        $query = Batch::with('medicamento')
            ->where('cantidad', '>', 0);

        if ($ubicacion === 'BAJAS') {
            $query->where(function ($q) {
                $q->where('activo', false)
                    ->orWhereDate('fecha_vencimiento', '<=', now()->toDateString());
            })->orderByDesc('fecha_baja')->orderBy('fecha_vencimiento', 'asc');
        } else {
            $query->where('activo', true);

            if ($orden === 'stock_asc') {
                $query->orderBy('cantidad', 'asc')->orderBy('fecha_vencimiento', 'asc');
            } elseif ($orden === 'stock_desc') {
                $query->orderBy('cantidad', 'desc')->orderBy('fecha_vencimiento', 'asc');
            } else {
                $query->orderBy('fecha_vencimiento', 'asc')->orderBy('id_lote', 'asc');
            }

            if (in_array($ubicacion, ['VITRINA', 'BODEGA'], true)) {
                $query->where('ubicacion', $ubicacion);
            }
        }

        $lotes = $query->get();

        if ($orden === 'nombre_asc') {
            $lotes = $lotes->sortBy(fn (Batch $b) => strtolower((string) $b->medicamento?->nombre_comercial))->values();
        } elseif ($orden === 'precio_desc') {
            $lotes = $lotes->sortByDesc(fn (Batch $b) => (float) ($b->medicamento?->precio_unitario ?? 0))->values();
        } elseif ($orden === 'categoria_asc') {
            $lotes = $lotes->sortBy([
                fn (Batch $a, Batch $b) => ((bool) ($b->medicamento?->es_medicamento ?? true)) <=> ((bool) ($a->medicamento?->es_medicamento ?? true)),
                fn (Batch $a, Batch $b) => strtolower((string) ($a->medicamento?->categoria ?? '')) <=> strtolower((string) ($b->medicamento?->categoria ?? '')),
                fn (Batch $a, Batch $b) => strtolower((string) ($a->medicamento?->nombre_comercial ?? '')) <=> strtolower((string) ($b->medicamento?->nombre_comercial ?? '')),
            ])->values();
        }

        $bajasCount = Batch::where('cantidad', '>', 0)
            ->where(function ($q) {
                $q->where('activo', false)
                    ->orWhereDate('fecha_vencimiento', '<=', now()->toDateString());
            })->count();

        $alertasFefo = $this->inventoryService->checkExpiryAlerts(30);
        $alertasStockBajo = $this->inventoryService->checkLowStockAlerts();

        $lotesBodega = Batch::with('medicamento')
            ->where('activo', true)
            ->where('ubicacion', 'BODEGA')
            ->where('cantidad', '>', 0)
            ->orderBy('fecha_vencimiento', 'asc')
            ->get();

        $lotesVitrina = Batch::with('medicamento')
            ->where('activo', true)
            ->where('ubicacion', 'VITRINA')
            ->where('cantidad', '>', 0)
            ->orderBy('fecha_vencimiento', 'asc')
            ->get();

        $medicamentos = Medication::with('lotes')->where('activo', true)->orderBy('nombre_comercial')->get();
        $medicamentosCatalogo = Medication::with('lotes')->orderByDesc('activo')->orderBy('nombre_comercial')->get();

        if ($orden === 'stock_asc') {
            $medicamentosCatalogo = $medicamentosCatalogo->sortBy([
                fn (Medication $a, Medication $b) => $a->stock_vitrina <=> $b->stock_vitrina,
                fn (Medication $a, Medication $b) => $a->stock_total <=> $b->stock_total,
            ])->values();
        } elseif ($orden === 'stock_desc') {
            $medicamentosCatalogo = $medicamentosCatalogo->sortBy([
                fn (Medication $a, Medication $b) => $b->stock_total <=> $a->stock_total,
                fn (Medication $a, Medication $b) => $b->stock_vitrina <=> $a->stock_vitrina,
            ])->values();
        } elseif ($orden === 'precio_desc') {
            $medicamentosCatalogo = $medicamentosCatalogo->sortByDesc(fn (Medication $m) => (float) $m->precio_unitario)->values();
        } elseif ($orden === 'categoria_asc') {
            $medicamentosCatalogo = $medicamentosCatalogo->sortBy([
                fn (Medication $a, Medication $b) => ((bool) $b->es_medicamento) <=> ((bool) $a->es_medicamento),
                fn (Medication $a, Medication $b) => strtolower((string) $a->categoria) <=> strtolower((string) $b->categoria),
                fn (Medication $a, Medication $b) => strtolower((string) $a->nombre_comercial) <=> strtolower((string) $b->nombre_comercial),
            ])->values();
        }

        // Agrupación de categorías separando Medicamentos vs Productos que no son medicamentos (Cuidado Personal)
        $categoriasMedicamentos = $medicamentosCatalogo
            ->filter(fn (Medication $m) => (bool) $m->es_medicamento)
            ->pluck('categoria')
            ->filter()
            ->unique()
            ->sort()
            ->values();

        $categoriasNoMedicamentos = $medicamentosCatalogo
            ->filter(fn (Medication $m) => ! $m->es_medicamento)
            ->pluck('categoria')
            ->filter()
            ->unique()
            ->sort()
            ->values();

        return view('inventario.index', compact(
            'lotes',
            'ubicacion',
            'search',
            'fefo',
            'stockFilter',
            'orden',
            'tipoProducto',
            'categoriaFiltro',
            'categoriasMedicamentos',
            'categoriasNoMedicamentos',
            'reponerMedId',
            'bajasCount',
            'alertasFefo',
            'alertasStockBajo',
            'lotesBodega',
            'lotesVitrina',
            'medicamentos',
            'medicamentosCatalogo'
        ));
    }

    public function getFefoList()
    {
        $lotes = Batch::with('medicamento')
            ->where('cantidad', '>', 0)
            ->orderBy('fecha_vencimiento', 'asc')
            ->get();

        return response()->json(['data' => $lotes]);
    }

    /**
     * Registra una nueva remesa física de lote delegando a la Capa de Servicio Transaccional (HU-04).
     */
    public function registerBatch(Request $request)
    {
        if (! $request->user()->hasPermission('Can_Manage_Stock')) {
            abort(403, 'Solo el perfil Bodeguero puede registrar nuevas remesas.');
        }

        $data = $request->validate([
            'id_medicamento' => ['required', 'integer', 'min:1', 'max:2147483647', 'exists:medicamentos,id_medicamento'],
            'lote_codigo' => ['required', 'string', 'min:4', 'max:20', 'regex:/^[A-Za-z0-9\-_]+$/'],
            'ubicacion' => ['required', 'in:BODEGA,VITRINA'],
            'cantidad' => ['required', 'integer', 'min:1', 'max:'.InventoryService::MAX_CANTIDAD_LOTE],
            'fecha_vencimiento' => ['required', 'date', 'date_format:Y-m-d', 'after:today', 'before_or_equal:'.now()->addYears(10)->toDateString()],
        ]);

        try {
            $batch = $this->inventoryService->registerBatch($data);
            $batch->loadMissing('medicamento');

            $this->auditLogService->recordSecurityEvent('INGRESO_REMESA_LOTE', [
                'id_lote' => $batch->id_lote,
                'lote_codigo' => $batch->lote_codigo,
                'medicamento' => $batch->medicamento?->nombre_comercial,
                'ubicacion' => $batch->ubicacion,
                'cantidad' => $batch->cantidad,
                'fecha_vencimiento' => $batch->fecha_vencimiento?->toDateString(),
            ], $request->user());

            if ($request->expectsJson()) {
                return response()->json(['data' => $batch], 201);
            }

            return redirect()->route('inventario.index', ['ubicacion' => $data['ubicacion']])
                ->with('success', "Remesa {$batch->lote_codigo} registrada correctamente en {$batch->ubicacion} bajo ordenamiento FEFO.");
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Traspasa unidades desde Bodega hacia Vitrina priorizando el lote FEFO (Escenario B).
     */
    public function transferToDisplay(Request $request)
    {
        if (! $request->user()->hasPermission('Can_Manage_Stock')) {
            abort(403, 'Solo el perfil Bodeguero está facultado para traspasar lotes a Vitrina.');
        }

        $data = $request->validate([
            'id_lote' => ['required', 'integer', 'min:1', 'max:2147483647', 'exists:inventario_lotes,id_lote'],
            'cantidad' => ['required', 'integer', 'min:1', 'max:'.InventoryService::MAX_CANTIDAD_LOTE],
        ]);

        try {
            $loteVitrina = $this->inventoryService->transferToDisplay(
                (int) $data['id_lote'],
                (int) $data['cantidad']
            );
            $loteVitrina->loadMissing('medicamento');

            $this->auditLogService->recordSecurityEvent('TRASPASO_BODEGA_A_VITRINA', [
                'id_lote_bodega' => (int) $data['id_lote'],
                'lote_codigo' => $loteVitrina->lote_codigo,
                'medicamento' => $loteVitrina->medicamento?->nombre_comercial,
                'cantidad_traspasada' => (int) $data['cantidad'],
            ], $request->user());

            return redirect()->route('inventario.index', ['ubicacion' => 'VITRINA'])
                ->with('success', "Traspaso FEFO completado: {$data['cantidad']} unidades del lote {$loteVitrina->lote_codigo} disponibles en Vitrina.");
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Retira o devuelve unidades desde Vitrina hacia Bodega.
     */
    public function transferToStorage(Request $request)
    {
        $user = $request->user();
        if (! $user || (! $user->hasPermission('Can_Manage_Stock') && ! $user->hasPermission('Can_Manage_Medications'))) {
            abort(403, 'Solo Bodega, Químico Farmacéutico o Administración pueden retirar medicamentos de Vitrina hacia Bodega.');
        }

        $data = $request->validate([
            'id_lote' => ['required', 'integer', 'min:1', 'max:2147483647', 'exists:inventario_lotes,id_lote'],
            'cantidad' => ['required', 'integer', 'min:1', 'max:'.InventoryService::MAX_CANTIDAD_LOTE],
            'motivo' => ['nullable', 'string', 'max:150'],
        ]);

        try {
            $loteOrigen = Batch::with('medicamento')->findOrFail((int) $data['id_lote']);
            $loteBodega = $this->inventoryService->transferToStorage(
                (int) $data['id_lote'],
                (int) $data['cantidad']
            );

            $motivo = ! empty($data['motivo']) ? trim($data['motivo']) : 'Retiro / devolución interna a Bodega';

            $this->auditLogService->recordSecurityEvent('RETIRO_VITRINA_A_BODEGA', [
                'id_lote_origen' => $loteOrigen->id_lote,
                'lote_codigo' => $loteBodega->lote_codigo,
                'medicamento' => $loteOrigen->medicamento?->nombre_comercial,
                'cantidad_retirada' => (int) $data['cantidad'],
                'motivo' => $motivo,
            ], $user);

            return redirect()->route('inventario.index', ['ubicacion' => 'VITRINA'])
                ->with('success', "Retiro completado: {$data['cantidad']} u. de {$loteOrigen->medicamento?->nombre_comercial} (Lote {$loteBodega->lote_codigo}) traspasadas desde Vitrina hacia Bodega.");
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Da de baja sanitaria un lote o lo rehabilita a través de la Capa de Servicio.
     * Exclusivo del Químico Farmacéutico (Director Técnico ISP - D.S. N° 466).
     */
    public function toggleBatchStatus(Request $request, int $idLote)
    {
        $user = $request->user();
        if (! $user || $user->role !== 'quimico_farmaceutico') {
            abort(403, 'Por normativa sanitaria ISP (D.S. N° 466), solo el Químico Farmacéutico está facultado para dar de baja o rehabilitar medicamentos.');
        }

        $request->validate([
            'motivo_baja' => ['nullable', 'string', 'max:150'],
        ]);

        $lote = $this->inventoryService->toggleBatchStatus(
            $idLote,
            $request->has('motivo_baja') ? (string) $request->input('motivo_baja') : null
        );

        $evento = $lote->activo ? 'HABILITACION_LOTE_INVENTARIO' : 'BAJA_SANITARIA_POR_CADUCIDAD';

        $this->auditLogService->recordSecurityEvent($evento, [
            'id_lote' => $lote->id_lote,
            'lote_codigo' => $lote->lote_codigo,
            'medicamento' => $lote->medicamento?->nombre_comercial,
            'ubicacion_origen' => $lote->ubicacion,
            'motivo_baja' => $lote->motivo_baja,
            'activo' => $lote->activo,
        ], $user);

        $msg = $lote->activo
            ? "Lote {$lote->lote_codigo} ({$lote->medicamento?->nombre_comercial}) rehabilitado y devuelto a {$lote->ubicacion}."
            : "Lote {$lote->lote_codigo} ({$lote->medicamento?->nombre_comercial}) retirado de {$lote->ubicacion} y movido a 'Bajas y Caducados' ({$lote->motivo_baja}).";

        return back()->with('success', $msg);
    }

    /**
     * Registra un nuevo medicamento adquirido en el catálogo delegando en InventoryService.
     */
    public function storeMedication(Request $request)
    {
        if (! $request->user()?->hasPermission('Can_Manage_Medications')) {
            abort(403, 'No tiene permisos para registrar nuevos medicamentos en el catálogo.');
        }

        $request->merge([
            'codigo_barras' => trim((string) $request->input('codigo_barras', '')),
            'nombre_comercial' => (string) preg_replace('/\s+/u', ' ', trim((string) $request->input('nombre_comercial', ''))),
        ]);

        $data = $request->validate([
            'codigo_barras' => ['required', 'string', 'min:6', 'max:14', 'regex:/^[A-Za-z0-9\-]+$/', 'unique:medicamentos,codigo_barras'],
            'nombre_comercial' => ['required', 'string', 'min:3', 'max:60'],
            'principio_activo' => ['required', 'string', 'min:3', 'max:60'],
            'laboratorio' => ['required', 'string', 'min:2', 'max:50'],
            'categoria' => ['nullable', 'string', 'min:2', 'max:50'],
            'es_medicamento' => ['sometimes', 'boolean'],
            'precio_unitario' => ['required', 'numeric', 'min:1', 'max:'.InventoryService::MAX_PRECIO_UNITARIO],
            'stock_minimo' => ['nullable', 'integer', 'min:1', 'max:500'],
            'condicion_receta' => ['required', 'in:venta_libre,receta_retenida'],
            'cantidad_inicial' => ['nullable', 'integer', 'min:0', 'max:'.InventoryService::MAX_CANTIDAD_LOTE],
            'lote_codigo' => ['nullable', 'string', 'min:4', 'max:20', 'regex:/^[A-Za-z0-9\-_]+$/'],
            'ubicacion_inicial' => ['nullable', 'in:BODEGA,VITRINA'],
            'fecha_vencimiento' => ['nullable', 'date', 'date_format:Y-m-d', 'after:today', 'before_or_equal:'.now()->addYears(10)->toDateString()],
            'imagen_producto' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        if (Medication::whereRaw('LOWER(nombre_comercial) = ?', [mb_strtolower($data['nombre_comercial'])])->exists()) {
            return back()
                ->withInput()
                ->withErrors(['nombre_comercial' => "Ya existe un producto en el catálogo con el nombre '{$data['nombre_comercial']}'."])
                ->with('error', "Ya existe un producto en el catálogo con el nombre '{$data['nombre_comercial']}'.");
        }

        try {
            $medicamento = $this->inventoryService->createMedicationWithInitialBatch($data);
            if ($request->user()?->role === 'administrador' && $request->hasFile('imagen_producto')) {
                $medicamento->saveCatalogImage($request->file('imagen_producto'));
            }
            $esRestringido = $medicamento->requiere_receta || $medicamento->tipo_controlado;
            $cantidadInicial = (int) ($data['cantidad_inicial'] ?? 0);

            $this->auditLogService->recordSecurityEvent('ADQUISICION_NUEVO_MEDICAMENTO', [
                'id_medicamento' => $medicamento->id_medicamento,
                'nombre_comercial' => $medicamento->nombre_comercial,
                'receta_retenida' => $esRestringido,
                'cantidad_inicial' => $cantidadInicial,
            ], $request->user());

            $tipoMsg = $esRestringido ? 'con Receta Retenida (Controlado ISP)' : 'de Venta Directa';

            return redirect()->route('inventario.index', ['ubicacion' => 'CATALOGO'])
                ->with('success', "Medicamento '{$medicamento->nombre_comercial}' ({$tipoMsg}) añadido exitosamente al catálogo.");
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Actualiza los datos de un medicamento y su condición de receta restringida a través de InventoryService.
     */
    public function updateMedication(Request $request, int $idMedicamento)
    {
        if (! $request->user()?->hasPermission('Can_Manage_Medications')) {
            abort(403, 'No tiene permisos para editar medicamentos del catálogo.');
        }

        $request->merge([
            'nombre_comercial' => (string) preg_replace('/\s+/u', ' ', trim((string) $request->input('nombre_comercial', ''))),
        ]);

        $data = $request->validate([
            'nombre_comercial' => ['required', 'string', 'min:3', 'max:60'],
            'principio_activo' => ['required', 'string', 'min:3', 'max:60'],
            'laboratorio' => ['required', 'string', 'min:2', 'max:50'],
            'categoria' => ['nullable', 'string', 'min:2', 'max:50'],
            'precio_unitario' => ['required', 'numeric', 'min:1', 'max:'.InventoryService::MAX_PRECIO_UNITARIO],
            'stock_minimo' => ['nullable', 'integer', 'min:1', 'max:500'],
            'condicion_receta' => ['required', 'in:venta_libre,receta_retenida'],
            'activo' => ['required', 'boolean'],
            'imagen_producto' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'eliminar_imagen' => ['nullable', 'boolean'],
        ]);

        if (Medication::where('id_medicamento', '!=', $idMedicamento)
            ->whereRaw('LOWER(nombre_comercial) = ?', [mb_strtolower($data['nombre_comercial'])])
            ->exists()) {
            return back()
                ->withInput()
                ->withErrors(['nombre_comercial' => "Ya existe otro producto en el catálogo con el nombre '{$data['nombre_comercial']}'."])
                ->with('error', "Ya existe otro producto en el catálogo con el nombre '{$data['nombre_comercial']}'.");
        }

        if (! (bool) $data['activo'] && $request->user()?->role !== 'quimico_farmaceutico') {
            abort(403, 'Por normativa sanitaria ISP, solo el Químico Farmacéutico está facultado para dar de baja medicamentos.');
        }

        // Segregación de Funciones (SoD): El Administrador puede editar datos comerciales (precio, foto, stock mínimo),
        // pero no puede alterar la condición sanitaria de Receta Retenida ISP (exclusivo del Químico Farmacéutico).
        if ($request->user()?->role !== 'quimico_farmaceutico') {
            $medActual = Medication::findOrFail($idMedicamento);
            $eraRestringido = (bool) ($medActual->requiere_receta || $medActual->tipo_controlado);
            $data['condicion_receta'] = $eraRestringido ? 'receta_retenida' : 'venta_libre';
        }

        try {
            $medicamento = $this->inventoryService->updateMedication($idMedicamento, $data);

            if ($request->user()?->role === 'administrador') {
                if ($request->boolean('eliminar_imagen')) {
                    $medicamento->removeCatalogImage();
                }
                if ($request->hasFile('imagen_producto')) {
                    $medicamento->saveCatalogImage($request->file('imagen_producto'));
                }
            }

            $esRestringido = $medicamento->requiere_receta || $medicamento->tipo_controlado;

            $this->auditLogService->recordSecurityEvent('ACTUALIZACION_MEDICAMENTO_CATALOGO', [
                'id_medicamento' => $medicamento->id_medicamento,
                'nombre_comercial' => $medicamento->nombre_comercial,
                'receta_retenida' => $esRestringido,
                'activo' => $medicamento->activo,
            ], $request->user());

            return redirect()->route('inventario.index', ['ubicacion' => 'CATALOGO'])
                ->with('success', "Medicamento '{$medicamento->nombre_comercial}' actualizado correctamente.");
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Cambia rápidamente si un medicamento requiere Receta Retenida (Controlado ISP) o es de Venta Libre.
     * Exclusivo del Químico Farmacéutico (Director Técnico ISP - D.S. N° 404/466).
     */
    public function togglePrescriptionRestriction(Request $request, int $idMedicamento)
    {
        if ($request->user()?->role !== 'quimico_farmaceutico') {
            abort(403, 'Por normativa sanitaria ISP (D.S. N° 404/466), solo el Químico Farmacéutico (Director Técnico) está facultado para modificar la condición de Receta Retenida de un medicamento.');
        }

        try {
            $medicamento = $this->inventoryService->togglePrescriptionRestriction($idMedicamento);
        } catch (RuntimeException $e) {
            if ($e->getCode() !== 422) {
                throw $e;
            }

            return back()->with('error', $e->getMessage());
        }
        $nuevoEstadoControlado = (bool) ($medicamento->requiere_receta || $medicamento->tipo_controlado);

        $this->auditLogService->recordSecurityEvent('CAMBIO_RESTRICCION_RECETA_ISP', [
            'id_medicamento' => $medicamento->id_medicamento,
            'nombre_comercial' => $medicamento->nombre_comercial,
            'requiere_receta_retenida' => $nuevoEstadoControlado,
        ], $request->user());

        $msg = $nuevoEstadoControlado
            ? "'{$medicamento->nombre_comercial}' ahora exige Receta Retenida y autorización del Químico Farmacéutico para su venta."
            : "'{$medicamento->nombre_comercial}' cambió a condición de Venta Directa (sin bloqueo de receta retenida).";

        return back()->with('success', $msg);
    }

    /**
     * Permite exclusivamente al Administrador General subir, cambiar o eliminar la fotografía
     * de un producto del catálogo farmacéutico o de cuidado personal.
     */
    public function updateMedicationImage(Request $request, int $idMedicamento)
    {
        if ($request->user()?->role !== 'administrador') {
            abort(403, 'Solo el Administrador General está facultado para modificar las fotografías del catálogo.');
        }

        $medicamento = Medication::findOrFail($idMedicamento);

        $request->validate([
            'imagen_producto' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'eliminar_imagen' => ['nullable', 'boolean'],
        ], [
            'imagen_producto.mimes' => 'La fotografía debe estar en formato JPG, JPEG, PNG o WEBP.',
            'imagen_producto.max' => 'La fotografía no debe superar los 5 MB.',
        ]);

        if (! $request->boolean('eliminar_imagen') && ! $request->hasFile('imagen_producto')) {
            return back()->with('error', 'Seleccione un archivo de imagen (JPG, PNG o WEBP) para actualizar la fotografía.');
        }

        if ($request->boolean('eliminar_imagen')) {
            $medicamento->removeCatalogImage();
            $accionDetalle = 'Eliminación de fotografía del catálogo';
            $mensaje = "Fotografía de '{$medicamento->nombre_comercial}' eliminada del catálogo.";
        } else {
            $medicamento->saveCatalogImage($request->file('imagen_producto'));
            $accionDetalle = 'Reemplazo de fotografía en el catálogo';
            $mensaje = "Fotografía de '{$medicamento->nombre_comercial}' actualizada correctamente.";
        }

        $this->auditLogService->recordSecurityEvent('ACTUALIZACION_IMAGEN_PRODUCTO', [
            'id_medicamento' => $medicamento->id_medicamento,
            'nombre_comercial' => $medicamento->nombre_comercial,
            'codigo_barras' => $medicamento->codigo_barras,
            'detalle' => $accionDetalle,
        ], $request->user());

        return back()->with('success', $mensaje);
    }
}
