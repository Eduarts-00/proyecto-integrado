<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\HealthAgreement;
use App\Models\IspLog;
use App\Models\Medication;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\ExcelExportService;
use App\Services\InventoryService;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * ============================================================================
 * CONTROLADOR DE INTELIGENCIA DE NEGOCIO Y REPORTES: DashboardController
 * ============================================================================
 * Centraliza la analítica interactiva de gestión farmacéutica y el Centro de
 * Exportación Oficial en Microsoft Excel (.xlsx) y PDF directo (Dompdf) / Acta:
 * - BLOQUE 1 (index): KPIs financieros SII (Neto, IVA 19%, Total), filtros dinámicos
 *   por período/fechas, vendedor y convenio, series temporales (7/14/30 días y por hora)
 *   y desgloses multidimensionales (Productos, Categorías, Vendedores y Convenios).
 * - BLOQUE 2 (resolveDateAndEntityFilters): Normaliza rangos de fechas y filtros activos.
 * - BLOQUE 3 (exportPdf, exportExcel): Genera reportes modulares a medida o integrales
 *   en descarga directa PDF binario (.pdf), vista oficial imprimible y libro Excel (.xlsx).
 */
class DashboardController extends Controller
{
    private const VALID_SECTIONS = ['ventas', 'inventario', 'isp', 'convenios', 'clientes', 'auditoria'];

    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly ExcelExportService $excelExportService,
        private readonly AuditLogService $auditLogService
    ) {}

    public function index(Request $request)
    {
        [$fechaDesde, $fechaHasta, $periodo, $periodoLabel, $desdeInput, $hastaInput] = $this->resolveDateRange($request, 'hoy');

        $vendedorFiltro = max(0, (int) $request->query('id_usuario', 0));
        $convenioFiltro = trim((string) $request->query('convenio', 'todos'));

        $tieneFiltrosExplicitos = $desdeInput !== ''
            || $hastaInput !== ''
            || $vendedorFiltro > 0
            || ($convenioFiltro !== '' && $convenioFiltro !== 'todos');

        $ventasQuery = $this->buildFilteredSalesQuery($fechaDesde, $fechaHasta, $vendedorFiltro, $convenioFiltro);
        $ventasPeriodo = $ventasQuery->get();

        // Si se abre 'hoy' sin filtros manuales y aún no se emiten ventas hoy, mostrar el consolidado reciente
        if ($ventasPeriodo->isEmpty() && $periodo === 'hoy' && ! $tieneFiltrosExplicitos) {
            $ventasPeriodo = Sale::with(['usuario', 'convenio', 'cliente', 'detalles.medicamento', 'detalles.lote'])
                ->latest('fecha_venta')
                ->get();
        }

        $totalVentasDia = (float) $ventasPeriodo->sum('total');
        $subtotalNetoDia = (float) $ventasPeriodo->sum('subtotal');
        $totalIvaDia = (float) $ventasPeriodo->sum('iva');
        $totalDescuentosDia = (float) $ventasPeriodo->sum('descuento_total');
        $boletasEmitidasDia = $ventasPeriodo->count();
        $ticketPromedio = $boletasEmitidasDia > 0 ? round($totalVentasDia / $boletasEmitidasDia, 0) : 0;

        $ventasIds = $ventasPeriodo->pluck('id_venta');
        $detallesPeriodo = $ventasIds->isNotEmpty()
            ? SaleDetail::with('medicamento')->whereIn('id_venta', $ventasIds)->get()
            : collect();

        $unidadesDispensadasDia = (int) $detallesPeriodo->sum('cantidad');
        $ventasConConvenioCount = $ventasPeriodo->whereNotNull('id_convenio')->count();
        $ventasClientesAfiliadosCount = $ventasPeriodo->whereNotNull('id_cliente')->count();
        $pctVentasConvenio = $boletasEmitidasDia > 0 ? round(($ventasConConvenioCount / $boletasEmitidasDia) * 100, 0) : 0;

        // Inventario, Valorización Económica y Quiebres de Stock
        $medicamentos = Medication::where('activo', true)->with('lotes')->get();
        $quiebresStock = $medicamentos->filter(fn (Medication $m) => $m->stock_vitrina <= 0)->values();
        $quiebresCount = $quiebresStock->count();
        $quiebresConBodega = $quiebresStock->filter(fn (Medication $m) => $m->stock_bodega > 0)->values();

        $lotesActivos = Batch::with('medicamento')
            ->where('activo', true)
            ->where('cantidad', '>', 0)
            ->whereDate('fecha_vencimiento', '>', now()->toDateString())
            ->get();

        $stockVitrinaUnidades = 0;
        $stockBodegaUnidades = 0;
        $valorizacionVitrina = 0;
        $valorizacionBodega = 0;

        foreach ($lotesActivos as $la) {
            $precio = (int) round($la->medicamento?->precio_unitario ?? 0);
            $val = $precio * (int) $la->cantidad;
            if ($la->ubicacion === 'VITRINA') {
                $stockVitrinaUnidades += (int) $la->cantidad;
                $valorizacionVitrina += $val;
            } else {
                $stockBodegaUnidades += (int) $la->cantidad;
                $valorizacionBodega += $val;
            }
        }
        $valorizacionTotalInventario = $valorizacionVitrina + $valorizacionBodega;

        // Alertas FEFO (<= 30 días) e indicadores ISP
        $alertasFefo = $this->inventoryService->checkExpiryAlerts(30);
        $lotesProxVencerCount = $alertasFefo->count();
        $valorizacionRiesgoFefo = (int) $alertasFefo->sum(
            fn (Batch $b) => (int) round(($b->medicamento?->precio_unitario ?? 0) * $b->cantidad)
        );

        $ispAutorizadasCount = IspLog::where('estado', 'AUTORIZADO')->count();
        $ispPendientesCount = IspLog::where('estado', 'PENDIENTE')->count();
        $ispRechazadasCount = IspLog::where('estado', 'RECHAZADO')->count();
        $clientesAfiliadosActivosCount = Customer::where('activo', true)->count();

        // Series Temporales Interactivas (30 días + Distribución Horaria)
        $diasLabels = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
        $ventas30DiasQuery = Sale::with('detalles')
            ->whereDate('fecha_venta', '>=', now()->subDays(29)->toDateString());
        if ($vendedorFiltro > 0) {
            $ventas30DiasQuery->where('id_usuario', $vendedorFiltro);
        }
        $this->applyConvenioFilter($ventas30DiasQuery, $convenioFiltro);
        $ventas30Dias = $ventas30DiasQuery->get()->groupBy(fn (Sale $s) => $s->fecha_venta?->toDateString() ?? '');

        $serieDiaria30d = [];
        for ($i = 29; $i >= 0; $i--) {
            $fecha = now()->subDays($i);
            $fechaIso = $fecha->toDateString();
            $grupo = $ventas30Dias->get($fechaIso, collect());
            $monto = (float) $grupo->sum('total');
            $neto = (float) $grupo->sum('subtotal');
            $iva = (float) $grupo->sum('iva');
            $descuento = (float) $grupo->sum('descuento_total');
            $boletas = $grupo->count();
            $unidadesDia = (int) $grupo->sum(fn (Sale $s) => $s->detalles->sum('cantidad'));
            $diaCorto = $diasLabels[$fecha->dayOfWeekIso - 1] ?? $fecha->format('d/m');

            $serieDiaria30d[] = [
                'nombre' => $diaCorto.' '.$fecha->format('d/m'),
                'subtitulo' => $boletas.' boletas • '.$unidadesDia.' u.',
                'fecha_iso' => $fechaIso,
                'label' => $diaCorto,
                'fecha' => $fecha->format('d/m'),
                'monto' => (int) round($monto),
                'ingresos' => (int) round($monto),
                'neto' => (int) round($neto),
                'iva' => (int) round($iva),
                'descuento' => (int) round($descuento),
                'boletas' => $boletas,
                'unidades' => $unidadesDia,
                'ticket' => $boletas > 0 ? (int) round($monto / $boletas) : 0,
                'es_hoy' => $i === 0,
                'filter_type' => 'date',
                'filter_val' => $fechaIso,
            ];
        }

        $tendenciaSemanal = array_slice($serieDiaria30d, -7);

        // Distribución por franja horaria de las ventas del período seleccionado
        $porHoraMap = [];
        for ($h = 8; $h <= 22; $h++) {
            $porHoraMap[$h] = ['monto' => 0.0, 'neto' => 0.0, 'iva' => 0.0, 'boletas' => 0, 'descuento' => 0.0, 'unidades' => 0];
        }
        $unidadesPorVenta = $detallesPeriodo->groupBy('id_venta')->map(fn ($rows) => (int) $rows->sum('cantidad'));
        foreach ($ventasPeriodo as $vp) {
            $h = (int) ($vp->fecha_venta?->format('G') ?? 12);
            $h = min(22, max(8, $h));
            $porHoraMap[$h]['monto'] += (float) $vp->total;
            $porHoraMap[$h]['neto'] += (float) $vp->subtotal;
            $porHoraMap[$h]['iva'] += (float) $vp->iva;
            $porHoraMap[$h]['descuento'] += (float) $vp->descuento_total;
            $porHoraMap[$h]['boletas']++;
            $porHoraMap[$h]['unidades'] += (int) ($unidadesPorVenta[$vp->id_venta] ?? 0);
        }
        $serieHoraria = [];
        foreach ($porHoraMap as $h => $vals) {
            $lbl = str_pad((string) $h, 2, '0', STR_PAD_LEFT).':00';
            $serieHoraria[] = [
                'nombre' => $lbl,
                'subtitulo' => $vals['boletas'].' boletas • '.$vals['unidades'].' u.',
                'fecha_iso' => $lbl,
                'label' => $lbl,
                'fecha' => $lbl,
                'monto' => (int) round($vals['monto']),
                'ingresos' => (int) round($vals['monto']),
                'neto' => (int) round($vals['neto']),
                'iva' => (int) round($vals['iva']),
                'descuento' => (int) round($vals['descuento']),
                'boletas' => $vals['boletas'],
                'unidades' => $vals['unidades'],
                'ticket' => $vals['boletas'] > 0 ? (int) round($vals['monto'] / $vals['boletas']) : 0,
                'es_hoy' => false,
                'filter_type' => 'hour',
                'filter_val' => $lbl,
            ];
        }

        // Desgloses Multidimensionales Unificados (Ventas + Stock en vivo) para el Constructor Libre de Gráficos
        $detallesPorMed = $detallesPeriodo->groupBy('id_medicamento');

        $productosFull = $medicamentos->map(function (Medication $med) use ($detallesPorMed) {
            $rows = $detallesPorMed->get($med->id_medicamento, collect());
            $vendidas = (int) $rows->sum('cantidad');
            $ingresos = (int) round($rows->sum('subtotal_linea'));
            $sVitrina = (int) $med->stock_vitrina;
            $sBodega = (int) $med->stock_bodega;
            $sTotal = $sVitrina + $sBodega;
            $precio = (int) round($med->precio_unitario ?? 0);

            return [
                'id' => (int) $med->id_medicamento,
                'nombre' => $med->nombre_comercial,
                'subtitulo' => ($med->categoria ?: 'General').' • '.($med->laboratorio ?: 'Lab.'),
                'label' => Str::limit($med->nombre_comercial, 14, ''),
                'monto' => $ingresos,
                'ingresos' => $ingresos,
                'unidades' => $vendidas,
                'boletas' => $rows->pluck('id_venta')->unique()->count(),
                'stock_vitrina' => $sVitrina,
                'stock_bodega' => $sBodega,
                'stock_total' => $sTotal,
                'valor_stock' => $sTotal * $precio,
                'badge' => ($med->requiere_receta || $med->tipo_controlado) ? 'ISP' : null,
                'filter_type' => 'keyword',
                'filter_val' => $med->nombre_comercial,
            ];
        })->sortByDesc(fn (array $p) => ($p['monto'] * 1000) + $p['valor_stock'])->values();

        $productosMix = $productosFull->filter(fn (array $p) => $p['unidades'] > 0)->sortByDesc('ingresos')->values();
        if ($productosMix->isEmpty()) {
            $productosMix = $productosFull->take(10)->values();
        }
        $rotacionReal = $productosMix->sortByDesc('unidades')->take(8)->values();

        $categoriasMix = $productosFull
            ->groupBy(fn (array $p) => explode(' • ', $p['subtitulo'])[0] ?: 'General')
            ->map(function ($items, $catName) {
                $ingresos = (int) $items->sum('monto');
                $unidades = (int) $items->sum('unidades');

                return [
                    'nombre' => (string) $catName,
                    'subtitulo' => $items->count().' productos en catálogo',
                    'label' => Str::limit((string) $catName, 14, ''),
                    'monto' => $ingresos,
                    'ingresos' => $ingresos,
                    'unidades' => $unidades,
                    'stock_vitrina' => (int) $items->sum('stock_vitrina'),
                    'stock_bodega' => (int) $items->sum('stock_bodega'),
                    'stock_total' => (int) $items->sum('stock_total'),
                    'valor_stock' => (int) $items->sum('valor_stock'),
                    'productos_count' => $items->count(),
                    'badge' => null,
                    'filter_type' => 'keyword',
                    'filter_val' => (string) $catName,
                ];
            })
            ->sortByDesc(fn (array $c) => ($c['monto'] * 1000) + $c['valor_stock'])
            ->values();

        $laboratoriosMix = $medicamentos
            ->groupBy(fn (Medication $m) => $m->laboratorio ?: 'Genérico')
            ->map(function ($meds, $labName) use ($detallesPorMed) {
                $ingresos = 0;
                $unidades = 0;
                $sVit = 0;
                $sBod = 0;
                $valStock = 0;
                foreach ($meds as $m) {
                    $rows = $detallesPorMed->get($m->id_medicamento, collect());
                    $ingresos += (int) round($rows->sum('subtotal_linea'));
                    $unidades += (int) $rows->sum('cantidad');
                    $v = (int) $m->stock_vitrina;
                    $b = (int) $m->stock_bodega;
                    $sVit += $v;
                    $sBod += $b;
                    $valStock += ($v + $b) * (int) round($m->precio_unitario ?? 0);
                }

                return [
                    'nombre' => (string) $labName,
                    'subtitulo' => $meds->count().' medicamentos registrados',
                    'label' => Str::limit((string) $labName, 14, ''),
                    'monto' => $ingresos,
                    'ingresos' => $ingresos,
                    'unidades' => $unidades,
                    'stock_vitrina' => $sVit,
                    'stock_bodega' => $sBod,
                    'stock_total' => $sVit + $sBod,
                    'valor_stock' => $valStock,
                    'productos_count' => $meds->count(),
                    'badge' => null,
                    'filter_type' => 'keyword',
                    'filter_val' => (string) $labName,
                ];
            })
            ->sortByDesc(fn (array $l) => ($l['monto'] * 1000) + $l['valor_stock'])
            ->values();

        $vendedoresMix = $ventasPeriodo
            ->groupBy('id_usuario')
            ->map(function ($rows) use ($unidadesPorVenta) {
                /** @var Sale $first */
                $first = $rows->first();
                $u = $first->usuario;
                $total = (int) round($rows->sum('total'));
                $neto = (int) round($rows->sum('subtotal'));
                $iva = (int) round($rows->sum('iva'));
                $dcto = (int) round($rows->sum('descuento_total'));
                $count = $rows->count();
                $unids = (int) $rows->sum(fn (Sale $s) => (int) ($unidadesPorVenta[$s->id_venta] ?? 0));
                $ticket = $count > 0 ? (int) round($total / $count) : 0;
                $nombreOp = $u?->nombre_completo ?? 'Mesón POS';

                return [
                    'id' => (int) $first->id_usuario,
                    'nombre' => $nombreOp,
                    'subtitulo' => 'Ticket prom. $'.number_format($ticket, 0, ',', '.'),
                    'label' => explode(' ', $nombreOp)[0] ?? $nombreOp,
                    'monto' => $total,
                    'ingresos' => $total,
                    'neto' => $neto,
                    'iva' => $iva,
                    'descuento' => $dcto,
                    'boletas' => $count,
                    'unidades' => $unids,
                    'ticket' => $ticket,
                    'badge' => $count.' bol.',
                    'filter_type' => 'keyword',
                    'filter_val' => $nombreOp,
                ];
            })
            ->sortByDesc('ingresos')
            ->values();

        $conveniosMix = $ventasPeriodo
            ->groupBy(fn (Sale $s) => $s->convenio?->nombre_convenio ?? 'Particular (Sin convenio)')
            ->map(function ($rows, $convName) use ($unidadesPorVenta) {
                $total = (int) round($rows->sum('total'));
                $neto = (int) round($rows->sum('subtotal'));
                $iva = (int) round($rows->sum('iva'));
                $dcto = (int) round($rows->sum('descuento_total'));
                $count = $rows->count();
                $unids = (int) $rows->sum(fn (Sale $s) => (int) ($unidadesPorVenta[$s->id_venta] ?? 0));
                $ticket = $count > 0 ? (int) round($total / $count) : 0;

                return [
                    'nombre' => (string) $convName,
                    'subtitulo' => $dcto > 0 ? ('Ahorro otorgado: $'.number_format($dcto, 0, ',', '.')) : 'Tarifa normal',
                    'label' => Str::limit((string) $convName, 14, ''),
                    'monto' => $total,
                    'ingresos' => $total,
                    'neto' => $neto,
                    'iva' => $iva,
                    'descuento' => $dcto,
                    'boletas' => $count,
                    'unidades' => $unids,
                    'ticket' => $ticket,
                    'badge' => $count.' vta.',
                    'filter_type' => 'keyword',
                    'filter_val' => str_contains(mb_strtolower((string) $convName), 'particular') ? '__particular__' : (string) $convName,
                ];
            })
            ->sortByDesc('ingresos')
            ->values();

        // Salud Logística de Lotes FEFO por Tramo de Caducidad
        $fefoBuckets = [
            'Crítico (< 20 días)' => ['lotes' => 0, 'unidades' => 0, 'valor_stock' => 0, 'vitrina' => 0, 'bodega' => 0],
            'Alerta Preventiva (20-30d)' => ['lotes' => 0, 'unidades' => 0, 'valor_stock' => 0, 'vitrina' => 0, 'bodega' => 0],
            'Vigente Próximo (31-90d)' => ['lotes' => 0, 'unidades' => 0, 'valor_stock' => 0, 'vitrina' => 0, 'bodega' => 0],
            'Óptimo (> 90 días)' => ['lotes' => 0, 'unidades' => 0, 'valor_stock' => 0, 'vitrina' => 0, 'bodega' => 0],
        ];
        foreach ($lotesActivos as $loteItem) {
            $d = $loteItem->dias_restantes;
            $key = $d < 20
                ? 'Crítico (< 20 días)'
                : ($d <= 30 ? 'Alerta Preventiva (20-30d)' : ($d <= 90 ? 'Vigente Próximo (31-90d)' : 'Óptimo (> 90 días)'));
            $cant = (int) $loteItem->cantidad;
            $val = $cant * (int) round($loteItem->medicamento?->precio_unitario ?? 0);
            $fefoBuckets[$key]['lotes']++;
            $fefoBuckets[$key]['unidades'] += $cant;
            $fefoBuckets[$key]['valor_stock'] += $val;
            if ($loteItem->ubicacion === 'VITRINA') {
                $fefoBuckets[$key]['vitrina'] += $cant;
            } else {
                $fefoBuckets[$key]['bodega'] += $cant;
            }
        }
        $estadoFefoMix = collect($fefoBuckets)->map(fn (array $b, string $k) => [
            'nombre' => $k,
            'subtitulo' => $b['lotes'].' lotes activos',
            'label' => explode(' (', $k)[0],
            'lotes_count' => $b['lotes'],
            'stock_total' => $b['unidades'],
            'stock_vitrina' => $b['vitrina'],
            'stock_bodega' => $b['bodega'],
            'valor_stock' => $b['valor_stock'],
            'unidades' => $b['unidades'],
            'monto' => $b['valor_stock'],
            'ingresos' => $b['valor_stock'],
            'filter_type' => 'none',
            'filter_val' => '',
        ])->values();

        $analyticsPayload = [
            'series' => [
                '7d' => array_values(array_slice($serieDiaria30d, -7)),
                '14d' => array_values(array_slice($serieDiaria30d, -14)),
                '30d' => array_values($serieDiaria30d),
                'horas' => $serieHoraria,
            ],
            'dimensions' => [
                'productos' => $productosFull->take(25)->values()->all(),
                'categorias' => $categoriasMix->values()->all(),
                'laboratorios' => $laboratoriosMix->take(20)->values()->all(),
                'vendedores' => $vendedoresMix->values()->all(),
                'convenios' => $conveniosMix->values()->all(),
                'estado_fefo' => $estadoFefoMix->all(),
            ],
        ];

        // Resumen de Convenios de Salud sincronizado con las ventas del período
        $conveniosResumen = HealthAgreement::withCount(['ventas as transacciones_hoy' => function ($q) use ($ventasIds) {
            $q->whereIn('id_venta', $ventasIds);
        }])
            ->withSum(['ventas as descuentos_hoy' => function ($q) use ($ventasIds) {
                $q->whereIn('id_venta', $ventasIds);
            }], 'descuento_total')
            ->withSum(['ventas as neto_hoy' => function ($q) use ($ventasIds) {
                $q->whereIn('id_venta', $ventasIds);
            }], 'total')
            ->where('porcentaje_descuento', '>', 0)
            ->orderByDesc('neto_hoy')
            ->orderByDesc('transacciones_hoy')
            ->orderByDesc('porcentaje_descuento')
            ->get();

        $ultimasVentas = $ventasPeriodo->take(60);
        $ultimasComprasLotes = Batch::with('medicamento')
            ->where('activo', true)
            ->orderByDesc('id_lote')
            ->take(50)
            ->get();

        $operadoresFiltroList = User::with('rol')->orderBy('nombre_completo')->get();
        $conveniosFiltroList = HealthAgreement::where('porcentaje_descuento', '>', 0)->orderBy('nombre_convenio')->get();

        $totalMedicamentosActivos = $medicamentos->count();
        $totalLotesActivos = $lotesActivos->count();

        $ventaMaximaDia = (int) round($ventasPeriodo->max('total') ?? 0);
        $cajasPorBoleta = $boletasEmitidasDia > 0 ? round($unidadesDispensadasDia / $boletasEmitidasDia, 1) : 0;
        $clientesOptInCount = Customer::where('activo', true)->where('acepta_ofertas', true)->whereNotNull('email')->where('email', '!=', '')->count();
        $topProd = $productosMix->first();
        $topVend = $vendedoresMix->first();

        $analyticsPayload['kpis'] = [
            'recaudacion_sii' => [
                'category' => 'Finanzas y SII',
                'title' => 'Recaudación Caja (SII)',
                'badge' => 'IVA 19% Incluido',
                'badge_tone' => 'emerald',
                'main' => '$'.number_format($totalVentasDia, 0, ',', '.'),
                'main_tone' => 'slate',
                'sub_inline' => '',
                'numeric' => (int) round($totalVentasDia),
                'is_money' => true,
                'foot_left' => 'Neto Afecto: $'.number_format($subtotalNetoDia, 0, ',', '.'),
                'foot_right' => 'IVA Débito: $'.number_format($totalIvaDia, 0, ',', '.'),
                'default_color' => 'blue',
                'default_link' => 'none',
            ],
            'boletas_pos' => [
                'category' => 'Finanzas y SII',
                'title' => 'Boletas y Ticket Promedio',
                'badge' => 'POS Activo',
                'badge_tone' => 'blue',
                'main' => $boletasEmitidasDia.' boletas',
                'main_tone' => 'slate',
                'sub_inline' => '('.number_format($unidadesDispensadasDia, 0, ',', '.').' u. dispensadas)',
                'numeric' => $boletasEmitidasDia,
                'is_money' => false,
                'foot_left' => 'Ticket Promedio: $'.number_format($ticketPromedio, 0, ',', '.'),
                'foot_right' => '',
                'default_color' => 'indigo',
                'default_link' => 'pos',
            ],
            'bonificaciones_socios' => [
                'category' => 'Convenios y Clientes',
                'title' => 'Bonificación Convenios y Afiliados',
                'badge' => $pctVentasConvenio.'% de las ventas',
                'badge_tone' => 'indigo',
                'main' => '-$'.number_format($totalDescuentosDia, 0, ',', '.'),
                'main_tone' => 'emerald',
                'sub_inline' => '⭐ '.$clientesAfiliadosActivosCount.' socios activos',
                'numeric' => (int) round($totalDescuentosDia),
                'is_money' => true,
                'foot_left' => "Ventas con convenio: {$ventasConConvenioCount} de {$boletasEmitidasDia} ({$ventasClientesAfiliadosCount} RUT)",
                'foot_right' => '',
                'default_color' => 'emerald',
                'default_link' => 'afiliados',
            ],
            'valorizacion_inventario' => [
                'category' => 'Inventario y Bodega',
                'title' => 'Valorización de Inventario',
                'badge' => "{$totalMedicamentosActivos} prod. • {$totalLotesActivos} lotes (".number_format($stockVitrinaUnidades + $stockBodegaUnidades, 0, ',', '.').' u.)',
                'badge_tone' => 'slate',
                'main' => '$'.number_format($valorizacionTotalInventario, 0, ',', '.'),
                'main_tone' => 'slate',
                'sub_inline' => '',
                'numeric' => (int) $valorizacionTotalInventario,
                'is_money' => true,
                'foot_left' => 'Vitrina: $'.number_format($valorizacionVitrina, 0, ',', '.')." ({$stockVitrinaUnidades} u.)",
                'foot_right' => 'Bodega: $'.number_format($valorizacionBodega, 0, ',', '.')." ({$stockBodegaUnidades} u.)",
                'default_color' => 'cyan',
                'default_link' => 'none',
            ],
            'quiebres_vitrina' => [
                'category' => 'Inventario y Bodega',
                'title' => 'Quiebres de Stock en Vitrina',
                'badge' => $quiebresCount > 0 ? 'Requiere reposición' : '100% Abastecido',
                'badge_tone' => $quiebresCount > 0 ? 'amber' : 'emerald',
                'main' => $quiebresCount.' productos sin vitrina',
                'main_tone' => 'slate',
                'sub_inline' => '',
                'numeric' => $quiebresCount,
                'is_money' => false,
                'foot_left' => 'Con respaldo en Bodega: '.$quiebresConBodega->count().' disponibles',
                'foot_right' => '',
                'default_color' => 'amber',
                'default_link' => 'abastecer',
            ],
            'riesgo_fefo_isp' => [
                'category' => 'Sanitario FEFO e ISP',
                'title' => 'Vencimientos FEFO e ISP',
                'badge' => 'Riesgo: $'.number_format($valorizacionRiesgoFefo, 0, ',', '.'),
                'badge_tone' => 'red',
                'main' => $lotesProxVencerCount.' lotes ≤ 30d',
                'main_tone' => 'red',
                'sub_inline' => "ISP: {$ispAutorizadasCount} aut. / {$ispPendientesCount} pend.",
                'numeric' => $lotesProxVencerCount,
                'is_money' => false,
                'foot_left' => 'Controlar lotes FEFO',
                'foot_right' => '',
                'default_color' => 'rose',
                'default_link' => 'isp',
            ],
            'ticket_maximo' => [
                'category' => 'Finanzas y SII',
                'title' => 'Ticket Promedio y Mayor Venta',
                'badge' => $cajasPorBoleta.' u. / boleta',
                'badge_tone' => 'blue',
                'main' => '$'.number_format($ticketPromedio, 0, ',', '.'),
                'main_tone' => 'slate',
                'sub_inline' => 'promedio',
                'numeric' => (int) $ticketPromedio,
                'is_money' => true,
                'foot_left' => 'Venta más alta: $'.number_format($ventaMaximaDia, 0, ',', '.'),
                'foot_right' => '',
                'default_color' => 'indigo',
                'default_link' => 'comprobantes',
            ],
            'iva_debito_sii' => [
                'category' => 'Finanzas y SII',
                'title' => 'IVA Débito Fiscal SII (19%)',
                'badge' => 'Tributario SII',
                'badge_tone' => 'emerald',
                'main' => '$'.number_format($totalIvaDia, 0, ',', '.'),
                'main_tone' => 'slate',
                'sub_inline' => '',
                'numeric' => (int) round($totalIvaDia),
                'is_money' => true,
                'foot_left' => 'Base afecta: $'.number_format($subtotalNetoDia, 0, ',', '.'),
                'foot_right' => $boletasEmitidasDia.' doc. emitidos',
                'default_color' => 'blue',
                'default_link' => 'comprobantes',
            ],
            'unidades_dispensadas' => [
                'category' => 'Finanzas y SII',
                'title' => 'Unidades Dispensadas en Caja',
                'badge' => 'Rotación POS',
                'badge_tone' => 'blue',
                'main' => number_format($unidadesDispensadasDia, 0, ',', '.').' u.',
                'main_tone' => 'slate',
                'sub_inline' => 'entregadas',
                'numeric' => $unidadesDispensadasDia,
                'is_money' => false,
                'foot_left' => 'Promedio: '.$cajasPorBoleta.' unidades por boleta',
                'foot_right' => '',
                'default_color' => 'cyan',
                'default_link' => 'pos',
            ],
            'stock_vitrina_detalle' => [
                'category' => 'Inventario y Bodega',
                'title' => 'Capital Disponible en Vitrina',
                'badge' => number_format($stockVitrinaUnidades, 0, ',', '.').' unidades',
                'badge_tone' => 'blue',
                'main' => '$'.number_format($valorizacionVitrina, 0, ',', '.'),
                'main_tone' => 'slate',
                'sub_inline' => '',
                'numeric' => (int) $valorizacionVitrina,
                'is_money' => true,
                'foot_left' => 'Stock listo para dispensación inmediata',
                'foot_right' => '',
                'default_color' => 'blue',
                'default_link' => 'inventario',
            ],
            'stock_bodega_detalle' => [
                'category' => 'Inventario y Bodega',
                'title' => 'Reserva Valorizada en Bodega',
                'badge' => number_format($stockBodegaUnidades, 0, ',', '.').' unidades',
                'badge_tone' => 'slate',
                'main' => '$'.number_format($valorizacionBodega, 0, ',', '.'),
                'main_tone' => 'slate',
                'sub_inline' => '',
                'numeric' => (int) $valorizacionBodega,
                'is_money' => true,
                'foot_left' => 'Respaldo interior para reposición',
                'foot_right' => '',
                'default_color' => 'cyan',
                'default_link' => 'inventario',
            ],
            'producto_lider' => [
                'category' => 'Desempeño Comercial',
                'title' => 'Producto #1 del Período',
                'badge' => 'Mayor rotación',
                'badge_tone' => 'emerald',
                'main' => $topProd ? Str::limit($topProd['nombre'], 22) : 'Sin ventas aún',
                'main_tone' => 'slate',
                'sub_inline' => '',
                'numeric' => (int) ($topProd['monto'] ?? 0),
                'is_money' => true,
                'foot_left' => $topProd ? ($topProd['unidades'].' u. vendidas • $'.number_format($topProd['monto'], 0, ',', '.')) : 'Esperando dispensaciones',
                'foot_right' => '',
                'default_color' => 'emerald',
                'default_link' => 'inventario',
            ],
            'operador_lider' => [
                'category' => 'Desempeño Comercial',
                'title' => 'Operador Líder en Caja POS',
                'badge' => $topVend ? ($topVend['boletas'].' boletas') : 'Turno actual',
                'badge_tone' => 'indigo',
                'main' => $topVend ? Str::limit($topVend['nombre'], 22) : 'Sin ventas aún',
                'main_tone' => 'slate',
                'sub_inline' => '',
                'numeric' => (int) ($topVend['monto'] ?? 0),
                'is_money' => true,
                'foot_left' => $topVend ? ('Recaudado: $'.number_format($topVend['monto'], 0, ',', '.')) : 'Sin transacciones',
                'foot_right' => '',
                'default_color' => 'indigo',
                'default_link' => 'usuarios',
            ],
            'comunidad_afiliados' => [
                'category' => 'Convenios y Clientes',
                'title' => 'Padrón de Socios y Suscripción Opt-In',
                'badge' => $clientesOptInCount.' con Opt-In email',
                'badge_tone' => 'emerald',
                'main' => $clientesAfiliadosActivosCount.' afiliados',
                'main_tone' => 'slate',
                'sub_inline' => '',
                'numeric' => $clientesAfiliadosActivosCount,
                'is_money' => false,
                'foot_left' => $ventasClientesAfiliadosCount.' compras identificadas con RUT en el período',
                'foot_right' => '',
                'default_color' => 'emerald',
                'default_link' => 'afiliados',
            ],
            'bandeja_qf_isp' => [
                'category' => 'Sanitario FEFO e ISP',
                'title' => 'Fiscalización Recetas Retenidas ISP',
                'badge' => 'D.S. 404 / 405',
                'badge_tone' => $ispPendientesCount > 0 ? 'red' : 'emerald',
                'main' => $ispPendientesCount.' pendientes',
                'main_tone' => $ispPendientesCount > 0 ? 'red' : 'emerald',
                'sub_inline' => '',
                'numeric' => $ispAutorizadasCount,
                'is_money' => false,
                'foot_left' => "Autorizadas: {$ispAutorizadasCount} • Rechazadas: {$ispRechazadasCount}",
                'foot_right' => '',
                'default_color' => 'rose',
                'default_link' => 'isp',
            ],
            'nota_libre' => [
                'category' => 'Personalizado',
                'title' => 'Indicador o Recordatorio Personalizado',
                'badge' => 'Personalizado',
                'badge_tone' => 'blue',
                'main' => 'Meta del Turno',
                'main_tone' => 'slate',
                'sub_inline' => '',
                'numeric' => 0,
                'is_money' => false,
                'foot_left' => 'Nota libre editable para el equipo directivo',
                'foot_right' => '',
                'default_color' => 'blue',
                'default_link' => 'none',
            ],
        ];

        return view('dashboard.index', compact(
            'periodo',
            'periodoLabel',
            'desdeInput',
            'hastaInput',
            'vendedorFiltro',
            'convenioFiltro',
            'operadoresFiltroList',
            'conveniosFiltroList',
            'totalVentasDia',
            'subtotalNetoDia',
            'totalIvaDia',
            'totalDescuentosDia',
            'boletasEmitidasDia',
            'ticketPromedio',
            'unidadesDispensadasDia',
            'ventasConConvenioCount',
            'ventasClientesAfiliadosCount',
            'clientesAfiliadosActivosCount',
            'pctVentasConvenio',
            'quiebresStock',
            'quiebresCount',
            'quiebresConBodega',
            'stockVitrinaUnidades',
            'stockBodegaUnidades',
            'valorizacionVitrina',
            'valorizacionBodega',
            'valorizacionTotalInventario',
            'totalMedicamentosActivos',
            'totalLotesActivos',
            'alertasFefo',
            'lotesProxVencerCount',
            'valorizacionRiesgoFefo',
            'ispAutorizadasCount',
            'ispPendientesCount',
            'ispRechazadasCount',
            'tendenciaSemanal',
            'rotacionReal',
            'analyticsPayload',
            'conveniosResumen',
            'ultimasVentas',
            'ultimasComprasLotes'
        ));
    }

    public function exportPdf(Request $request): Response|View
    {
        $dataset = $this->collectExportDataset($request);

        if ($request->boolean('descargar')) {
            $options = new Options;
            $options->setDefaultFont('DejaVu Sans');
            $options->setIsRemoteEnabled(false);
            $options->setIsPhpEnabled(false);
            $options->setIsJavascriptEnabled(false);

            $pdf = new Dompdf($options);
            $pdf->setPaper('A4', 'landscape');
            $pdf->loadHtml(view('dashboard.reporte_dompdf', $dataset)->render(), 'UTF-8');
            $pdf->render();

            $filename = 'FarmaNetPro_Reporte_'.strtoupper($dataset['tipoReporte']).'_'.now()->format('Ymd_His').'.pdf';

            return response($pdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$filename.'"',
                'Cache-Control' => 'private, no-store',
            ]);
        }

        return view('dashboard.reporte_pdf', $dataset);
    }

    public function exportExcel(?Request $request = null): BinaryFileResponse
    {
        $request = $request ?? request();
        $dataset = $this->collectExportDataset($request);

        $tipoReporte = $dataset['tipoReporte'];
        $seccionesActivas = $dataset['seccionesActivas'];
        $emisionStr = 'Establecimiento Farmacéutico Privado Reg. ISP #4421 • '.$dataset['periodoLabel'].$dataset['filtrosExtraLabel'].' • Emitido el '.now()->format('d/m/Y H:i:s');

        $sheets = [];

        // 1. Hoja: Ventas y Boletas
        if (in_array('ventas', $seccionesActivas, true)) {
            $ventasRows = [];
            $sumNeto = 0;
            $sumIva = 0;
            $sumDescuento = 0;
            $sumTotal = 0;

            foreach ($dataset['ventas'] as $v) {
                $detalleTexto = $v->detalles->map(function (SaleDetail $d) {
                    $med = $d->medicamento?->nombre_comercial ?? ($d->nombre_producto ?: 'Producto');
                    $lote = $d->lote?->lote_codigo ? " [Lote: {$d->lote->lote_codigo}]" : '';

                    return "{$d->cantidad}x {$med}{$lote}";
                })->implode(' | ') ?: 'Dispensación general en mesón';

                $vendedorStr = $v->usuario
                    ? "{$v->usuario->nombre_completo} ({$v->usuario->rut})"
                    : 'Mesón POS';

                $clienteStr = $v->cliente
                    ? "{$v->cliente->nombre_completo} ({$v->cliente->rut})"
                    : 'Particular sin RUT';

                $convenioStr = $v->convenio
                    ? "{$v->convenio->nombre_convenio} (".number_format($v->convenio->porcentaje_descuento, 0).'%)'
                    : 'Sin convenio';

                $neto = (int) round($v->subtotal);
                $iva = (int) round($v->iva);
                $descuento = (int) round($v->descuento_total);
                $total = (int) round($v->total);

                $sumNeto += $neto;
                $sumIva += $iva;
                $sumDescuento += $descuento;
                $sumTotal += $total;

                $ventasRows[] = [
                    $v->folio_documento ?? ('#'.$v->id_venta),
                    $v->tipo_documento ?? 'BOLETA',
                    $v->fecha_venta?->format('d-m-Y H:i:s') ?? '-',
                    $vendedorStr,
                    $clienteStr,
                    $detalleTexto,
                    $convenioStr,
                    $neto,
                    $iva,
                    $descuento,
                    $total,
                    $v->estado ?? 'COMPLETADA',
                ];
            }

            $sheets[] = [
                'title' => '1. Ventas y Boletas',
                'header_title' => 'FarmaNet Pro — Libro de Ventas, Boletas y Arqueo Tributario SII (IVA 19%)',
                'subtitle' => $emisionStr,
                'headers' => [
                    'Folio',
                    'Documento',
                    'Fecha y Hora',
                    'Vendedor (RUN)',
                    'Cliente Vinculado',
                    'Productos y Lotes Dispensados',
                    'Convenio Aplicado',
                    'Monto Bruto/Neto (CLP)',
                    'IVA 19% SII (CLP)',
                    'Descuento Convenio (CLP)',
                    'Total Pagado (CLP)',
                    'Estado',
                ],
                'widths' => [14, 12, 20, 26, 26, 46, 26, 18, 18, 22, 18, 14],
                'currency_cols' => [7, 8, 9, 10],
                'rows' => $ventasRows,
                'summary_rows' => [[
                    'TOTAL',
                    count($ventasRows).' doc.',
                    '',
                    '',
                    '',
                    '',
                    'TOTALES CONSOLIDADOS:',
                    $sumNeto,
                    $sumIva,
                    $sumDescuento,
                    $sumTotal,
                    'CONSOLIDADO',
                ]],
            ];
        }

        // 2. Hoja: Inventario y Lotes FEFO
        if (in_array('inventario', $seccionesActivas, true)) {
            $inventarioRows = [];
            $sumUnidadesStock = 0;
            $sumValorizacionStock = 0;

            foreach ($dataset['lotesInventario'] as $lote) {
                $med = $lote->medicamento;
                $precioUnitario = (int) round($med?->precio_unitario ?? 0);
                $cantidad = (int) $lote->cantidad;
                $valorizacion = $precioUnitario * $cantidad;

                if ($lote->activo && $lote->dias_restantes > 0) {
                    $sumUnidadesStock += $cantidad;
                    $sumValorizacionStock += $valorizacion;
                }

                $estadoFefo = match ($lote->semaforo_fefo) {
                    'vencido' => 'VENCIDO (BLOQUEADO)',
                    'critico' => 'CRÍTICO (< 20 DÍAS)',
                    'alerta' => 'ALERTA PREVENTIVA (≤ 30 DÍAS)',
                    default => 'ÓPTIMO (> 30 DÍAS)',
                };

                $inventarioRows[] = [
                    $med?->codigo_barras ?? '-',
                    $med?->nombre_comercial ?? 'N/A',
                    $med?->principio_activo ?? '-',
                    $med?->laboratorio ?? '-',
                    $med?->categoria ?? 'General',
                    ($med?->requiere_receta || $med?->tipo_controlado) ? 'Receta Retenida ISP' : 'Venta Directa',
                    $precioUnitario,
                    $lote->lote_codigo,
                    $lote->ubicacion,
                    $cantidad,
                    $valorizacion,
                    $lote->fecha_vencimiento?->format('d-m-Y') ?? '-',
                    $lote->dias_restantes,
                    $estadoFefo,
                    $lote->activo ? 'HABILITADO' : 'DADO DE BAJA',
                ];
            }

            $sheets[] = [
                'title' => '2. Inventario y Lotes FEFO',
                'header_title' => 'FarmaNet Pro — Catálogo Farmacéutico, Lotes FEFO y Valorización de Stock',
                'subtitle' => $emisionStr,
                'headers' => [
                    'Código Barras',
                    'Producto Comercial',
                    'Principio Activo',
                    'Laboratorio',
                    'Categoría',
                    'Condición ISP',
                    'Precio Unitario (CLP)',
                    'Código Lote',
                    'Ubicación',
                    'Stock Disponible',
                    'Valorización Stock (CLP)',
                    'Fecha Vencimiento',
                    'Días Restantes',
                    'Semáforo FEFO',
                    'Estado Lote',
                ],
                'widths' => [16, 28, 22, 18, 22, 20, 18, 16, 13, 15, 22, 16, 14, 24, 15],
                'currency_cols' => [6, 10],
                'rows' => $inventarioRows,
                'summary_rows' => [[
                    'TOTAL',
                    count($inventarioRows).' lotes',
                    '', '', '', '', '', '',
                    'STOCK VIGENTE:',
                    $sumUnidadesStock,
                    $sumValorizacionStock,
                    '', '', '', '',
                ]],
            ];
        }

        // 3. Hoja: Libro Control ISP
        if (in_array('isp', $seccionesActivas, true)) {
            $ispRows = [];
            foreach ($dataset['registrosIsp'] as $r) {
                $qfStr = $r->quimicoAutorizador
                    ? "{$r->quimicoAutorizador->nombre_completo} ({$r->quimicoAutorizador->rut})"
                    : 'Pendiente / Sin firma Q.F.';
                $vendStr = $r->vendedor
                    ? "{$r->vendedor->nombre_completo} ({$r->vendedor->rut})"
                    : '-';
                $observacion = $r->estado === 'RECHAZADO'
                    ? ('Motivo rechazo: '.($r->motivo_rechazo ?? 'Rechazo sanitario'))
                    : ('Sello SHA-256: '.($r->hash_integridad ? substr($r->hash_integridad, 0, 24).'...' : 'Verificado'));

                $ispRows[] = [
                    $r->folio_receta,
                    ($r->fecha_autorizacion ?? $r->created_at)?->format('d-m-Y H:i:s') ?? '-',
                    $r->medicamento?->nombre_comercial ?? 'N/A',
                    $r->lote?->lote_codigo ?? 'S/L',
                    (int) $r->cantidad,
                    $r->rut_paciente,
                    $r->rut_medico,
                    $qfStr,
                    $vendStr,
                    $r->estado,
                    $observacion,
                ];
            }

            $sheets[] = [
                'title' => '3. Libro Control ISP',
                'header_title' => 'FarmaNet Pro — Libro Oficial de Control ISP (Recetas Retenidas D.S. N° 404/405)',
                'subtitle' => $emisionStr,
                'headers' => [
                    'Folio Receta',
                    'Fecha y Hora',
                    'Medicamento Controlado',
                    'Lote Dispensado',
                    'Cantidad',
                    'RUN Paciente',
                    'RUN Médico Prescriptor',
                    'Q.F. Director Técnico Autorizador',
                    'Vendedor Mesón',
                    'Estado Sanitario',
                    'Respaldo / Sello SHA-256',
                ],
                'widths' => [18, 20, 28, 16, 12, 16, 20, 30, 26, 18, 36],
                'currency_cols' => [],
                'rows' => $ispRows,
            ];
        }

        // 4. Hoja: Convenios de Salud
        if (in_array('convenios', $seccionesActivas, true)) {
            $conveniosRows = [];
            $sumVentasConvenios = 0;
            $sumDescConvenios = 0;
            $sumRecaudadoConvenios = 0;

            foreach ($dataset['convenios'] as $c) {
                $nVentas = (int) $c->ventas_count;
                $desc = (int) round($c->total_descuentos ?? 0);
                $recaudado = (int) round($c->total_recaudado ?? 0);

                $sumVentasConvenios += $nVentas;
                $sumDescConvenios += $desc;
                $sumRecaudadoConvenios += $recaudado;

                $conveniosRows[] = [
                    $c->nombre_convenio,
                    $c->es_afiliacion_farmacia ? 'Afiliación Farmacia' : 'Institucional',
                    number_format($c->porcentaje_descuento, 0).'%',
                    $c->fecha_inicio ? $c->fecha_inicio->format('d-m-Y') : 'Permanente',
                    $c->fecha_fin ? $c->fecha_fin->format('d-m-Y') : 'Indefinido',
                    $c->estado_vigencia,
                    $nVentas,
                    $desc,
                    $recaudado,
                ];
            }

            $sheets[] = [
                'title' => '4. Convenios de Salud',
                'header_title' => 'FarmaNet Pro — Liquidación de Convenios de Salud, Afiliación y Copagos',
                'subtitle' => $emisionStr,
                'headers' => [
                    'Convenio / Programa',
                    'Tipo',
                    '% Base',
                    'Vigencia Desde',
                    'Vigencia Hasta',
                    'Estado Vigencia',
                    'N° Ventas Aplicadas',
                    'Descuentos Otorgados (CLP)',
                    'Total Recaudado Copagos (CLP)',
                ],
                'widths' => [30, 20, 12, 16, 16, 16, 18, 24, 26],
                'currency_cols' => [7, 8],
                'rows' => $conveniosRows,
                'summary_rows' => [[
                    'TOTAL CONVENIOS',
                    count($conveniosRows).' registros',
                    '', '', '',
                    'CONSOLIDADO:',
                    $sumVentasConvenios,
                    $sumDescConvenios,
                    $sumRecaudadoConvenios,
                ]],
            ];
        }

        // 5. Hoja: Bitácora de Auditoría
        if (in_array('auditoria', $seccionesActivas, true)) {
            $tz = config('app.timezone', 'America/Santiago');
            $auditoriaRows = [];
            foreach ($dataset['auditLogs'] as $doc) {
                $eventoCode = (string) ($doc['evento'] ?? 'EVENTO');
                $auditoriaRows[] = [
                    (string) ($doc['_id'] ?? '-'),
                    isset($doc['marca_tiempo']) ? Carbon::parse($doc['marca_tiempo'])->timezone($tz)->format('d-m-Y H:i:s') : '-',
                    $this->auditLogService->getCategoryLabel($eventoCode),
                    str_replace('_', ' ', $eventoCode),
                    (string) ($doc['usuario_qf']['nombre'] ?? 'Sistema'),
                    (string) ($doc['usuario_qf']['rut'] ?? 'N/A'),
                    $this->auditLogService->formatEventDetails($doc),
                    (string) ($doc['contexto_red']['terminal_id'] ?? 'POS-BOX-01'),
                    (string) ($doc['contexto_red']['ip_origen'] ?? '127.0.0.1'),
                    (string) ($doc['hash_bloque'] ?? '-'),
                ];
            }

            $sheets[] = [
                'title' => '5. Bitácora Auditoría Logs',
                'header_title' => 'FarmaNet Pro — Bitácora de Auditoría: Inicios de Sesión y Modificaciones del Sistema',
                'subtitle' => $emisionStr,
                'headers' => [
                    'ID Registro',
                    'Fecha y Hora',
                    'Categoría',
                    'Evento',
                    'Funcionario',
                    'RUN Funcionario',
                    'Detalle de Inicio de Sesión o Modificación',
                    'Terminal',
                    'Dirección IP',
                    'Sello SHA-256',
                ],
                'widths' => [24, 20, 24, 28, 26, 16, 52, 15, 16, 36],
                'currency_cols' => [],
                'rows' => $auditoriaRows,
            ];
        }

        // 6. Hoja: Clientes Afiliados
        if (in_array('clientes', $seccionesActivas, true)) {
            $clientesRows = [];
            $sumAhorroClientes = 0;
            $sumComprasClientes = 0;

            foreach ($dataset['clientes'] as $cli) {
                $ahorro = (int) round($cli->total_ahorrado ?? 0);
                $comprado = (int) round($cli->total_comprado ?? 0);
                $sumAhorroClientes += $ahorro;
                $sumComprasClientes += $comprado;

                $clientesRows[] = [
                    $cli->rut,
                    $cli->nombre_completo,
                    $cli->email ?: 'Sin correo',
                    $cli->telefono ?: '-',
                    $cli->convenio?->nombre_convenio ?? 'Sin convenio',
                    $cli->alianza_asociacion ?: '-',
                    $cli->puede_recibir_ofertas ? 'OPT-IN AUTORIZADO' : 'SIN SUSCRIPCIÓN',
                    (int) $cli->ventas_count,
                    $ahorro,
                    $comprado,
                    $cli->activo ? 'ACTIVO' : 'SUSPENDIDO',
                ];
            }

            $sheets[] = [
                'title' => '6. Clientes Afiliados',
                'header_title' => 'FarmaNet Pro — Padrón de Clientes Afiliados, Consentimiento Opt-in y Ahorro Otorgado',
                'subtitle' => $emisionStr,
                'headers' => [
                    'RUT Cliente',
                    'Nombre Completo',
                    'Correo Electrónico',
                    'Teléfono',
                    'Convenio Asociado',
                    'Alianza / Origen',
                    'Consentimiento Ofertas',
                    'N° Compras',
                    'Ahorro Otorgado (CLP)',
                    'Total Comprado (CLP)',
                    'Estado',
                ],
                'widths' => [16, 28, 28, 16, 24, 24, 22, 13, 22, 22, 14],
                'currency_cols' => [8, 9],
                'rows' => $clientesRows,
                'summary_rows' => [[
                    'TOTAL PADRON',
                    count($clientesRows).' clientes',
                    '', '', '', '', '',
                    '',
                    $sumAhorroClientes,
                    $sumComprasClientes,
                    'CONSOLIDADO',
                ]],
            ];
        }

        $suffix = match ($tipoReporte) {
            'ventas' => 'Libro_Ventas_SII_',
            'inventario' => 'Inventario_FEFO_',
            'isp' => 'Libro_Oficial_ISP_',
            'convenios' => 'Liquidacion_Convenios_',
            'clientes' => 'Padron_Clientes_Afiliados_',
            'auditoria' => 'Bitacora_Auditoria_Logs_',
            'personalizado' => 'Reporte_Personalizado_',
            default => 'Reporte_Integral_Farmacia_',
        };

        $tempFile = $this->excelExportService->generateXlsx($sheets);
        $filename = 'FarmaNetPro_'.$suffix.now()->format('Ymd_His').'.xlsx';

        return response()->download($tempFile, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Centraliza la obtención de datos filtrados tanto para exportación Excel como PDF / Acta.
     *
     * @return array<string, mixed>
     */
    private function collectExportDataset(Request $request): array
    {
        $tipoReporte = (string) $request->query('tipo', 'integral');
        if (! in_array($tipoReporte, ['integral', 'ventas', 'inventario', 'isp', 'convenios', 'clientes', 'auditoria', 'personalizado'], true)) {
            $tipoReporte = 'integral';
        }

        $rawSecciones = $request->query('secciones', []);
        $seccionesLimpias = is_array($rawSecciones)
            ? array_values(array_intersect(array_map('strval', $rawSecciones), self::VALID_SECTIONS))
            : [];

        if (! empty($seccionesLimpias)) {
            $seccionesActivas = $seccionesLimpias;
            if (count($seccionesActivas) < count(self::VALID_SECTIONS) && $tipoReporte === 'integral') {
                $tipoReporte = count($seccionesActivas) === 1 ? $seccionesActivas[0] : 'personalizado';
            }
        } else {
            $seccionesActivas = match ($tipoReporte) {
                'ventas' => ['ventas'],
                'inventario' => ['inventario'],
                'isp' => ['isp'],
                'convenios' => ['convenios'],
                'clientes' => ['clientes'],
                'auditoria' => ['auditoria'],
                default => self::VALID_SECTIONS,
            };
        }

        [$fechaDesde, $fechaHasta, , $periodoLabel] = $this->resolveDateRange($request, 'todo');
        $vendedorFiltro = max(0, (int) $request->query('id_usuario', 0));
        $convenioFiltro = trim((string) $request->query('convenio', 'todos'));
        $ubicacionStock = strtoupper(trim((string) $request->query('ubicacion_stock', 'TODOS')));

        $extraParts = [];
        if ($vendedorFiltro > 0) {
            $nomVend = User::where('id_usuario', $vendedorFiltro)->value('nombre_completo');
            if ($nomVend) {
                $extraParts[] = "Vendedor: {$nomVend}";
            }
        }
        if ($convenioFiltro === 'particular') {
            $extraParts[] = 'Solo Ventas Particulares';
        } elseif ($convenioFiltro === 'con_convenio') {
            $extraParts[] = 'Solo Ventas con Convenio';
        } elseif (ctype_digit($convenioFiltro) && (int) $convenioFiltro > 0) {
            $nomConv = HealthAgreement::where('id_convenio', (int) $convenioFiltro)->value('nombre_convenio');
            if ($nomConv) {
                $extraParts[] = "Convenio: {$nomConv}";
            }
        }
        $filtrosExtraLabel = ! empty($extraParts) ? (' • '.implode(' • ', $extraParts)) : '';

        $ventas = $this->buildFilteredSalesQuery($fechaDesde, $fechaHasta, $vendedorFiltro, $convenioFiltro)->get();

        $resumenFinanciero = [
            'boletas_count' => $ventas->count(),
            'subtotal_neto' => (float) $ventas->sum('subtotal'),
            'iva_total' => (float) $ventas->sum('iva'),
            'descuentos_total' => (float) $ventas->sum('descuento_total'),
            'recaudacion_total' => (float) $ventas->sum('total'),
        ];

        $lotesQuery = Batch::with('medicamento')->orderBy('fecha_vencimiento');
        if (in_array($ubicacionStock, ['VITRINA', 'BODEGA'], true)) {
            $lotesQuery->where('activo', true)->where('ubicacion', $ubicacionStock)->where('cantidad', '>', 0);
        } elseif ($ubicacionStock === 'POR_VENCER') {
            $lotesQuery->where('activo', true)
                ->where('cantidad', '>', 0)
                ->whereDate('fecha_vencimiento', '<=', now()->addDays(30)->toDateString());
        } elseif ($ubicacionStock === 'BAJAS') {
            $lotesQuery->where('activo', false);
        }
        $lotesInventario = $lotesQuery->get();
        $alertasFefo = $this->inventoryService->checkExpiryAlerts(30);

        $ispQuery = IspLog::with(['medicamento', 'lote', 'quimicoAutorizador', 'vendedor'])->latest();
        if ($fechaDesde) {
            $ispQuery->where('created_at', '>=', $fechaDesde);
        }
        if ($fechaHasta) {
            $ispQuery->where('created_at', '<=', $fechaHasta);
        }
        $registrosIsp = $ispQuery->get();

        $ventasIds = $ventas->pluck('id_venta');
        $convenios = HealthAgreement::withCount(['ventas' => function ($q) use ($fechaDesde, $fechaHasta, $ventasIds) {
            if ($fechaDesde || $fechaHasta) {
                $q->whereIn('id_venta', $ventasIds);
            }
        }])
            ->withSum(['ventas as total_descuentos' => function ($q) use ($fechaDesde, $fechaHasta, $ventasIds) {
                if ($fechaDesde || $fechaHasta) {
                    $q->whereIn('id_venta', $ventasIds);
                }
            }], 'descuento_total')
            ->withSum(['ventas as total_recaudado' => function ($q) use ($fechaDesde, $fechaHasta, $ventasIds) {
                if ($fechaDesde || $fechaHasta) {
                    $q->whereIn('id_venta', $ventasIds);
                }
            }], 'total')
            ->orderByDesc('es_afiliacion_farmacia')
            ->orderByDesc('porcentaje_descuento')
            ->get();

        $clientes = Customer::with('convenio')
            ->withCount('ventas')
            ->withSum('ventas as total_ahorrado', 'descuento_total')
            ->withSum('ventas as total_comprado', 'total')
            ->orderByDesc('activo')
            ->orderBy('nombre_completo')
            ->get();

        $auditLogs = $this->auditLogService->getFilteredLogs([
            'fecha_desde' => $fechaDesde ? $fechaDesde->toDateString() : '',
            'fecha_hasta' => $fechaHasta ? $fechaHasta->toDateString() : '',
        ]);
        $auditService = $this->auditLogService;

        return compact(
            'tipoReporte',
            'seccionesActivas',
            'periodoLabel',
            'filtrosExtraLabel',
            'ventas',
            'resumenFinanciero',
            'lotesInventario',
            'alertasFefo',
            'registrosIsp',
            'convenios',
            'clientes',
            'auditLogs',
            'auditService'
        );
    }

    private function buildFilteredSalesQuery(?Carbon $fechaDesde, ?Carbon $fechaHasta, int $vendedorFiltro, string $convenioFiltro)
    {
        $query = Sale::with(['usuario', 'convenio', 'cliente', 'detalles.medicamento', 'detalles.lote'])
            ->latest('fecha_venta');

        if ($fechaDesde) {
            $query->where('fecha_venta', '>=', $fechaDesde);
        }
        if ($fechaHasta) {
            $query->where('fecha_venta', '<=', $fechaHasta);
        }
        if ($vendedorFiltro > 0) {
            $query->where('id_usuario', $vendedorFiltro);
        }
        $this->applyConvenioFilter($query, $convenioFiltro);

        return $query;
    }

    private function applyConvenioFilter($query, string $convenioFiltro): void
    {
        if ($convenioFiltro === 'particular') {
            $query->whereNull('id_convenio');
        } elseif ($convenioFiltro === 'con_convenio') {
            $query->whereNotNull('id_convenio');
        } elseif (ctype_digit($convenioFiltro) && (int) $convenioFiltro > 0) {
            $query->where('id_convenio', (int) $convenioFiltro);
        }
    }

    /**
     * @return array{0: ?Carbon, 1: ?Carbon, 2: string, 3: string, 4: string, 5: string}
     */
    private function resolveDateRange(Request $request, string $defaultPeriodo = 'todo'): array
    {
        $periodo = (string) $request->query('periodo', $defaultPeriodo);
        if (! in_array($periodo, ['hoy', '7dias', '30dias', 'mes', 'todo'], true)) {
            $periodo = $defaultPeriodo;
        }

        $rawDesde = trim((string) $request->query('fecha_desde', ''));
        $rawHasta = trim((string) $request->query('fecha_hasta', ''));

        $isValidDate = function (string $val): bool {
            if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $val, $m)) {
                return false;
            }

            return (int) $m[1] >= 2020 && (int) $m[1] <= 2035 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
        };

        $desdeInput = $isValidDate($rawDesde) ? $rawDesde : '';
        $hastaInput = $isValidDate($rawHasta) ? $rawHasta : '';

        if ($desdeInput !== '' && $hastaInput !== '' && $desdeInput > $hastaInput) {
            [$desdeInput, $hastaInput] = [$hastaInput, $desdeInput];
        }

        if ($desdeInput !== '' || $hastaInput !== '') {
            $desde = $desdeInput !== '' ? Carbon::parse($desdeInput)->startOfDay() : null;
            $hasta = $hastaInput !== '' ? Carbon::parse($hastaInput)->endOfDay() : null;
            $label = 'Rango: '.($desde ? $desde->format('d/m/Y') : 'Inicio').' al '.($hasta ? $hasta->format('d/m/Y') : 'Hoy');

            return [$desde, $hasta, 'rango', $label, $desdeInput, $hastaInput];
        }

        return match ($periodo) {
            'hoy' => [now()->startOfDay(), now()->endOfDay(), 'hoy', 'Turno del Día ('.now()->format('d/m/Y').')', '', ''],
            '7dias' => [now()->subDays(6)->startOfDay(), now()->endOfDay(), '7dias', 'Últimos 7 Días ('.now()->subDays(6)->format('d/m/Y').' al '.now()->format('d/m/Y').')', '', ''],
            '30dias' => [now()->subDays(29)->startOfDay(), now()->endOfDay(), '30dias', 'Últimos 30 Días', '', ''],
            'mes' => [now()->startOfMonth(), now()->endOfDay(), 'mes', 'Mes Actual ('.now()->translatedFormat('F Y').')', '', ''],
            default => [null, null, 'todo', 'Consolidado Histórico General', '', ''],
        };
    }
}
