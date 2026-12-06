<?php

namespace App\Http\Controllers;

use App\Models\BeautyPromotion;
use App\Models\Customer;
use App\Models\HealthAgreement;
use App\Models\IspLog;
use App\Models\Medication;
use App\Models\User;
use App\Services\CustomerLoyaltyService;
use App\Services\InventoryService;
use App\Services\RutValidator;
use App\Services\SaleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * ============================================================================
 * CONTROLADOR DEL PUNTO DE VENTA (POS): SaleController
 * ============================================================================
 * Orquesta la atención de mostrador en tiempo real:
 * - BLOQUE 1 (index): Carga catálogo activo, lotes FEFO en Vitrina, convenios vigentes
 *   y calcula la liquidación del carrito activo en sesión.
 * - BLOQUE 2 (addItem, updateItemQuantity, removeItem, applyHealthDiscount, clearCart):
 *   Operaciones del carrito de compras (incluye soporte de multiplicador de lector láser "3*EAN").
 * - BLOQUE 3 (requestPrescriptionQueue): Envía solicitudes de medicamentos controlados
 *   a la Bandeja de Autorización del Químico Farmacéutico.
 * - BLOQUE 4 (processCheckout): Procesa el pago invocando a SaleService bajo transacción ACID.
 */
class SaleController extends Controller
{
    public function __construct(
        private readonly SaleService $saleService,
        private readonly InventoryService $inventoryService,
        private readonly CustomerLoyaltyService $customerLoyaltyService,
    ) {}

    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $categoriaFiltro = trim((string) $request->query('categoria', ''));
        $tipoCatalogo = $request->query('tipo', 'todos');
        if (! in_array($tipoCatalogo, ['todos', 'medicamentos', 'cuidado'], true)) {
            $tipoCatalogo = 'todos';
        }
        $soloConvenio = (bool) $request->boolean('solo_convenio', false);
        $soloAfiliado = (bool) $request->boolean('solo_afiliado', false);

        $catalogoQuery = Medication::query()->where('activo', true);
        $catalogoPorTipo = (clone $catalogoQuery)->when($tipoCatalogo !== 'todos',
            fn ($query) => $query->where('es_medicamento', $tipoCatalogo === 'medicamentos'));
        $categoriasDisponibles = (clone $catalogoPorTipo)
            ->select('categoria')
            ->distinct()
            ->orderBy('categoria')
            ->pluck('categoria')
            ->filter()
            ->values();

        $medicamentosQuery = (clone $catalogoPorTipo)->with(['lotes' => function ($q) {
            $q->where('activo', true)
                ->where('ubicacion', 'VITRINA')
                ->where('cantidad', '>', 0)
                ->whereDate('fecha_vencimiento', '>', now()->toDateString())
                ->orderBy('fecha_vencimiento', 'asc');
        }])->orderBy('nombre_comercial');

        if ($search !== '') {
            $medicamentosQuery->where(function ($q) use ($search) {
                $q->where('nombre_comercial', 'like', "%{$search}%")
                    ->orWhere('principio_activo', 'like', "%{$search}%")
                    ->orWhere('laboratorio', 'like', "%{$search}%")
                    ->orWhere('categoria', 'like', "%{$search}%")
                    ->orWhere('codigo_barras', 'like', "%{$search}%");
            });
        }

        if ($categoriaFiltro !== '') {
            $medicamentosQuery->where('categoria', $categoriaFiltro);
        }

        $medicamentos = $medicamentosQuery->get();
        $convenioAfiliacion = HealthAgreement::afiliacionFarmacia();

        $cart = session('pos_cart', []);
        $selectedClienteId = session('pos_cliente_id');
        $selectedCustomer = $selectedClienteId
            ? Customer::with('convenio')->where('activo', true)->find($selectedClienteId)
            : null;
        $rutActivo = (string) session('pos_rut_activo', $selectedCustomer?->rut ?? '');
        $rutLookupInfo = session('pos_rut_info');

        $selectedConvenioId = session('pos_convenio_id');
        $selectedConvenio = $selectedConvenioId ? HealthAgreement::with('medicamentos')->find($selectedConvenioId) : null;
        $esAfiliadoFarmacia = $selectedCustomer !== null;

        if ($soloConvenio && ($selectedConvenio || $esAfiliadoFarmacia)) {
            $medicamentos = $medicamentos->filter(function (Medication $m) use ($selectedConvenio, $esAfiliadoFarmacia, $convenioAfiliacion) {
                $pctSalud = $selectedConvenio ? $selectedConvenio->obtenerPorcentajeParaMedicamento($m) : 0.0;
                $pctClub = ($esAfiliadoFarmacia && $convenioAfiliacion) ? $convenioAfiliacion->obtenerPorcentajeParaMedicamento($m) : 0.0;

                return max($pctSalud, $pctClub) > 0;
            })->values();
        }

        if ($soloAfiliado && $convenioAfiliacion) {
            $medicamentos = $medicamentos->filter(fn (Medication $m) => $convenioAfiliacion->cubreMedicamento($m))->values();
        }

        $beautyPromotion = BeautyPromotion::current();
        $twoForOne = $beautyPromotion->activeOn();
        $hasControlledItems = false;
        $cartDetailed = [];

        foreach ($cart as $idMed => $row) {
            $med = Medication::find($idMed);
            if (! $med) {
                continue;
            }
            $fefoBatch = $this->inventoryService->getFefoBatch($med->id_medicamento, 'VITRINA');
            $qty = (int) $row['cantidad'];
            $isControlled = $med->tipo_controlado || $med->requiere_receta;
            if ($isControlled) {
                $hasControlledItems = true;
            }

            // Verifica si existe una autorización ISP aprobada para este medicamento hoy sin usar
            $authorizedIsp = null;
            if ($isControlled) {
                $authorizedIsp = IspLog::where('id_medicamento', $med->id_medicamento)
                    ->where('estado', 'AUTORIZADO')
                    ->whereNull('id_venta')
                    ->latest('id_registro')
                    ->first();
            }

            $cartDetailed[] = [
                'medicamento' => $med,
                'lote_fefo' => $fefoBatch,
                'cantidad' => $qty,
                'precio_unitario' => $med->precio_unitario,
                'es_controlado' => $isControlled,
                'autorizacion_isp' => $authorizedIsp,
            ];
        }

        $allControlledAuthorized = true;
        foreach ($cartDetailed as $item) {
            if ($item['es_controlado'] && ! $item['autorizacion_isp']) {
                $allControlledAuthorized = false;
                break;
            }
        }

        $liquidacion = $this->saleService->calculateCartCopay(
            $cartDetailed,
            $selectedConvenio,
            $twoForOne,
            $esAfiliadoFarmacia,
            $convenioAfiliacion
        );
        $pendientesIspHoy = IspLog::with(['medicamento', 'vendedor'])
            ->where('estado', 'PENDIENTE')
            ->latest('id_registro')
            ->take(5)
            ->get();

        $autorizadasDisponibles = IspLog::with(['medicamento', 'quimicoAutorizador'])
            ->where('estado', 'AUTORIZADO')
            ->whereNull('id_venta')
            ->latest('id_registro')
            ->get();

        $qfUsers = User::whereHas('rol', fn ($q) => $q->where('codigo_rol', 'quimico_farmaceutico'))->get();

        $tieneConvActivo = ($selectedConvenio && $selectedConvenio->esta_vigente && $selectedConvenio->porcentaje_descuento > 0) || $esAfiliadoFarmacia;
        $catalogoAutocompletado = Medication::where('activo', true)
            ->with(['lotes' => function ($q) {
                $q->where('activo', true)
                    ->where('ubicacion', 'VITRINA')
                    ->where('cantidad', '>', 0)
                    ->whereDate('fecha_vencimiento', '>', now()->toDateString())
                    ->orderBy('fecha_vencimiento', 'asc');
            }])
            ->orderBy('nombre_comercial')
            ->get()
            ->map(function (Medication $m) use ($tieneConvActivo, $selectedConvenio, $esAfiliadoFarmacia, $convenioAfiliacion) {
                $pctSalud = ($selectedConvenio && $selectedConvenio->esta_vigente) ? $selectedConvenio->obtenerPorcentajeParaMedicamento($m) : 0.0;
                $pctClub = ($convenioAfiliacion && $convenioAfiliacion->esta_vigente) ? $convenioAfiliacion->obtenerPorcentajeParaMedicamento($m) : 0.0;
                $pctEfectivo = $tieneConvActivo
                    ? ($esAfiliadoFarmacia ? max($pctSalud, $pctClub) : $pctSalud)
                    : 0.0;
                $precioFinal = $pctEfectivo > 0 ? round($m->precio_unitario * (1 - ($pctEfectivo / 100)), 0) : $m->precio_unitario;
                $precioAfiliado = $pctClub > 0 ? round($m->precio_unitario * (1 - ($pctClub / 100)), 0) : $m->precio_unitario;

                return [
                    'id_medicamento' => $m->id_medicamento,
                    'codigo_barras' => $m->codigo_barras,
                    'nombre_comercial' => $m->nombre_comercial,
                    'principio_activo' => $m->principio_activo,
                    'laboratorio' => $m->laboratorio,
                    'categoria' => $m->categoria ?: 'General',
                    'precio_unitario' => (int) round($m->precio_unitario),
                    'precio_con_descuento' => (int) round($precioFinal),
                    'pct_convenio' => (int) round($pctEfectivo),
                    'pct_afiliado' => (int) round($pctClub),
                    'precio_afiliado' => (int) round($precioAfiliado),
                    'stock_vitrina' => (int) $m->stock_vitrina,
                    'stock_bodega' => (int) $m->stock_bodega,
                    'es_controlado' => (bool) ($m->tipo_controlado || $m->requiere_receta),
                    'lote_codigo' => $m->lotes->first()?->lote_codigo ?? '',
                ];
            })
            ->values();

        return view('pos.index', compact(
            'medicamentos',
            'catalogoAutocompletado',
            'convenioAfiliacion',
            'cartDetailed',
            'selectedConvenio',
            'selectedCustomer',
            'esAfiliadoFarmacia',
            'rutActivo',
            'rutLookupInfo',
            'liquidacion',
            'hasControlledItems',
            'allControlledAuthorized',
            'pendientesIspHoy',
            'autorizadasDisponibles',
            'qfUsers',
            'search',
            'categoriasDisponibles',
            'categoriaFiltro',
            'tipoCatalogo',
            'beautyPromotion',
            'twoForOne',
            'soloConvenio',
            'soloAfiliado'
        ));
    }

    public function addItem(Request $request)
    {
        $data = $request->validate([
            'id_medicamento' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'codigo_barras' => ['nullable', 'string', 'max:60'],
            'cantidad' => ['nullable', 'integer', 'min:1', 'max:9999'],
        ]);

        $med = null;
        $cantidadMultiplicador = null;
        if (! empty($data['id_medicamento'])) {
            $med = Medication::where('activo', true)->find($data['id_medicamento']);
        } elseif (! empty($data['codigo_barras'])) {
            $term = trim($data['codigo_barras']);
            // Soporte para multiplicador de pistola láser farmacéutica (ej: "3*780000100104" o "5x780000100104")
            if (preg_match('/^(\d{1,3})\s*[\*xX]\s*(.+)$/', $term, $matches)) {
                $cantidadMultiplicador = min(999, max(1, (int) $matches[1]));
                $term = trim($matches[2]);
            }
            $med = Medication::where('activo', true)
                ->where(function ($q) use ($term) {
                    $q->where('codigo_barras', $term)
                        ->orWhere('nombre_comercial', 'like', "%{$term}%");
                })
                ->first();
        }

        if (! $med) {
            return back()->with('error', 'Medicamento no encontrado en el catálogo.');
        }

        $cantidadAgregar = $cantidadMultiplicador ?? (int) ($data['cantidad'] ?? 1);
        $cart = session('pos_cart', []);
        $cantidadActual = isset($cart[$med->id_medicamento]) ? (int) $cart[$med->id_medicamento]['cantidad'] : 0;
        $nuevaCantidad = $cantidadActual + $cantidadAgregar;

        if ($med->stock_vitrina < $nuevaCantidad) {
            return back()->with('error', "Stock insuficiente en Vitrina para {$med->nombre_comercial} (Disponible: {$med->stock_vitrina}). Solicite traspaso FEFO desde Bodega.");
        }

        $cart[$med->id_medicamento] = [
            'id_medicamento' => $med->id_medicamento,
            'cantidad' => $nuevaCantidad,
        ];

        session(['pos_cart' => $cart]);

        $msg = "{$cantidadAgregar} u. de {$med->nombre_comercial} agregada(s) al carro (Total: {$nuevaCantidad} u.).";
        if ($med->tipo_controlado || $med->requiere_receta) {
            return $this->redirectToPos($request)->with('warning', "ALERTA ISP: {$med->nombre_comercial} es un medicamento controlado. El cobro ha sido bloqueado hasta contar con Autorización del Químico Farmacéutico.");
        }

        return $this->redirectToPos($request)->with('success', $msg);
    }

    public function updateItemQuantity(Request $request, int $idMedicamento)
    {
        $data = $request->validate([
            'cantidad' => ['required', 'integer', 'min:0', 'max:9999'],
        ]);

        $nuevaCantidad = (int) $data['cantidad'];
        $cart = session('pos_cart', []);

        if ($nuevaCantidad <= 0) {
            unset($cart[$idMedicamento]);
            session(['pos_cart' => $cart]);

            return $this->redirectToPos($request)->with('success', 'Medicamento retirado del carro.');
        }

        $med = Medication::where('activo', true)->find($idMedicamento);
        if (! $med) {
            return back()->with('error', 'Medicamento no encontrado.');
        }

        if ($med->stock_vitrina < $nuevaCantidad) {
            return back()->with('error', "Stock insuficiente en Vitrina para {$med->nombre_comercial} (Máximo disponible: {$med->stock_vitrina} u.).");
        }

        $cart[$idMedicamento] = [
            'id_medicamento' => $idMedicamento,
            'cantidad' => $nuevaCantidad,
        ];
        session(['pos_cart' => $cart]);

        return $this->redirectToPos($request);
    }

    public function removeItem(Request $request, int $idMedicamento)
    {
        $cart = session('pos_cart', []);
        unset($cart[$idMedicamento]);
        session(['pos_cart' => $cart]);

        return $this->redirectToPos($request)->with('success', 'Ítem retirado del carro.');
    }

    public function applyHealthDiscount(Request $request)
    {
        $request->validate([
            'id_convenio' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
        ]);
        $idConvenio = $request->input('id_convenio');
        session(['pos_convenio_id' => $idConvenio ?: null]);

        return $this->redirectToPos($request)->with('success', 'Convenio de salud actualizado en tiempo real.');
    }

    public function clearCart(Request $request)
    {
        session()->forget(['pos_cart', 'pos_convenio_id', 'pos_cliente_id', 'pos_rut_activo', 'pos_rut_info']);

        return $this->redirectToPos($request)->with('success', 'Carro de compras vaciado.');
    }

    /**
     * Verifica el RUT directamente en el carrito (o deja en blanco para venta particular sin convenio).
     */
    public function verifyOrClearRut(Request $request): RedirectResponse
    {
        $request->validate([
            'rut' => ['nullable', 'string', 'max:15'],
        ]);

        $rawRut = trim((string) $request->input('rut', ''));

        // Campo vacío = Venta Particular sin convenio
        if ($rawRut === '') {
            session()->forget(['pos_convenio_id', 'pos_cliente_id', 'pos_rut_activo', 'pos_rut_info']);

            return $this->redirectToPos($request)
                ->with('success', 'Venta particular activa (sin convenio).');
        }

        try {
            $lookup = $this->customerLoyaltyService->lookupByRut($rawRut);
        } catch (RuntimeException $e) {
            return $this->redirectToPos($request)
                ->with('error', $e->getMessage());
        }

        if ($lookup['status'] === 'afiliado' && ! empty($lookup['customer'])) {
            $convenioId = $lookup['convenio']['id_convenio']
                ?? HealthAgreement::afiliacionFarmacia()?->id_convenio;

            session([
                'pos_cliente_id' => (int) $lookup['customer']['id_cliente'],
                'pos_convenio_id' => $convenioId,
                'pos_rut_activo' => $lookup['rut'],
                'pos_rut_info' => $lookup,
            ]);

            $nombreConv = $lookup['convenio']['nombre_convenio'] ?? 'Club FarmaNet';

            return $this->redirectToPos($request)
                ->with('success', "Cliente afiliado verificado: {$lookup['customer']['nombre_completo']} ({$nombreConv}).");
        }

        if ($lookup['status'] === 'padron_externo' && ! empty($lookup['convenio'])) {
            session([
                'pos_cliente_id' => null,
                'pos_convenio_id' => (int) $lookup['convenio']['id_convenio'],
                'pos_rut_activo' => $lookup['rut'],
                'pos_rut_info' => $lookup,
            ]);

            return $this->redirectToPos($request)
                ->with('success', "RUT {$lookup['rut']}: convenio {$lookup['convenio']['nombre_convenio']} (-".number_format((float) $lookup['convenio']['porcentaje_descuento'], 0).'%) aplicado.');
        }

        session([
            'pos_cliente_id' => null,
            'pos_convenio_id' => null,
            'pos_rut_activo' => $lookup['rut'],
            'pos_rut_info' => $lookup,
        ]);

        return $this->redirectToPos($request)
            ->with('warning', "RUT {$lookup['rut']} sin convenio activo. Si el cliente desea unirse a la farmacia, puede afiliarlo desde el carrito.");
    }

    /**
     * Inscribe directamente al cliente en el programa de afiliación de la farmacia desde el carrito POS
     * y aplica de inmediato los descuentos de afiliado y su convenio.
     */
    public function enrollCustomerInPos(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'rut' => ['required', 'string', 'min:8', 'max:15'],
            'nombre_completo' => ['required', 'string', 'min:3', 'max:80', 'regex:/^[\pL\s\.\-]+$/u'],
            'email' => ['nullable', 'email:rfc', 'max:254'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'id_convenio' => ['nullable', 'integer', 'min:1', 'exists:convenios_salud,id_convenio'],
            'alianza_asociacion' => ['nullable', 'string', 'max:80'],
            'acepta_ofertas' => ['nullable', 'boolean'],
        ], [
            'nombre_completo.required' => 'Ingrese el nombre completo del cliente para afiliarlo.',
            'nombre_completo.regex' => 'El nombre solo debe contener letras y espacios.',
            'email.email' => 'Ingrese una dirección de correo válida.',
        ]);

        if (! RutValidator::validate($data['rut'])) {
            return $this->redirectToPos($request)->with('error', 'El RUT del cliente no es válido (Módulo 11).');
        }

        $formattedRut = RutValidator::format($data['rut']);
        if (Customer::where('rut', $formattedRut)->exists()) {
            return $this->redirectToPos($request)
                ->with('error', "El RUT {$formattedRut} ya se encuentra afiliado. Ingréselo en el verificador superior para aplicar su convenio.");
        }

        try {
            $convenioPrevio = session('pos_convenio_id');
            $customer = $this->customerLoyaltyService->enrollOrUpdate([
                ...$data,
                'id_convenio' => $data['id_convenio'] ?? $convenioPrevio,
                'acepta_ofertas' => $request->boolean('acepta_ofertas'),
            ], $request->user(), 'POS');

            $convenioId = ($customer->convenio && $customer->convenio->esta_vigente)
                ? $customer->convenio->id_convenio
                : HealthAgreement::afiliacionFarmacia()?->id_convenio;

            $lookup = $this->customerLoyaltyService->lookupByRut($customer->rut);

            session([
                'pos_cliente_id' => $customer->id_cliente,
                'pos_convenio_id' => $convenioId,
                'pos_rut_activo' => $customer->rut,
                'pos_rut_info' => $lookup,
            ]);

            return $this->redirectToPos($request)
                ->with('success', "{$customer->nombre_completo} ({$customer->rut}) afiliado(a) a la farmacia y descuentos aplicados.");
        } catch (RuntimeException $e) {
            return $this->redirectToPos($request)->with('error', $e->getMessage());
        }
    }

    /**
     * Redirige al POS conservando los filtros activos de catálogo cuando la operación proviene
     * del motor asíncrono del frontend (X-Farmanet-Async), sin alterar redirecciones estándar.
     */
    private function redirectToPos(Request $request): RedirectResponse
    {
        if (! $request->hasHeader('X-Farmanet-Async')) {
            return redirect()->route('pos.index');
        }

        $currentUrl = (string) $request->header('X-Current-Url', '');
        $queryString = (string) parse_url($currentUrl, PHP_URL_QUERY);
        parse_str($queryString, $parsedQuery);

        $allowedParams = array_intersect_key($parsedQuery, array_flip(['tipo', 'categoria', 'q', 'solo_convenio', 'solo_afiliado']));
        $cleanParams = array_filter($allowedParams, fn ($v) => is_string($v) && $v !== '');

        return redirect()->route('pos.index', $cleanParams);
    }

    /**
     * Envía una solicitud de validación de receta retenida a la Bandeja en vivo del Q.F. (Pantalla 4).
     */
    public function requestPrescriptionQueue(Request $request)
    {
        session()->flash('open_modal', 'modal-cola-isp');

        $data = $request->validate([
            'id_medicamento' => ['required', 'integer', 'min:1', 'max:2147483647', 'exists:medicamentos,id_medicamento'],
            'rut_paciente' => ['required', 'string', 'min:8', 'max:12'],
            'rut_medico' => ['required', 'string', 'min:8', 'max:12'],
            'folio_receta' => ['required', 'string', 'min:4', 'max:30', 'regex:/^[A-Za-z0-9\-_]+$/'],
        ]);

        if (! RutValidator::validate($data['rut_paciente']) || ! RutValidator::validate($data['rut_medico'])) {
            $badField = ! RutValidator::validate($data['rut_paciente']) ? 'rut_paciente' : 'rut_medico';

            return back()
                ->withInput()
                ->with('open_modal', 'modal-cola-isp')
                ->with('error_field', $badField)
                ->with('error', 'El RUN del paciente o del médico prescriptor no es válido (Módulo 11).');
        }

        $folioNormalizado = strtoupper(trim($data['folio_receta']));
        if (IspLog::whereRaw('UPPER(folio_receta) = ?', [$folioNormalizado])
            ->whereIn('estado', ['PENDIENTE', 'AUTORIZADO'])
            ->exists()) {
            return back()
                ->withInput()
                ->with('open_modal', 'modal-cola-isp')
                ->with('error_field', 'folio_receta')
                ->with('error', "El folio de receta {$folioNormalizado} ya existe como pendiente o autorizado en el Libro Control ISP.");
        }

        session()->forget('open_modal');

        $med = Medication::findOrFail($data['id_medicamento']);
        $loteFefo = $this->inventoryService->getFefoBatch($med->id_medicamento, 'VITRINA');
        $cart = session('pos_cart', []);
        $cantidad = isset($cart[$med->id_medicamento]) ? (int) $cart[$med->id_medicamento]['cantidad'] : 1;

        IspLog::create([
            'id_medicamento' => $med->id_medicamento,
            'id_lote' => $loteFefo?->id_lote,
            'id_vendedor' => Auth::id(),
            'cantidad' => $cantidad,
            'folio_receta' => $folioNormalizado,
            'rut_paciente' => RutValidator::format($data['rut_paciente']),
            'rut_medico' => RutValidator::format($data['rut_medico']),
            'estado' => 'PENDIENTE',
        ]);

        return redirect()->route('pos.index')->with(
            'success',
            "Solicitud enviada a la Bandeja de Autorización Q.F. para {$med->nombre_comercial} (Folio {$data['folio_receta']})."
        );
    }

    /**
     * Procesa el cobro y emite el comprobante con descuento de stock FEFO y bloqueo ACID.
     */
    public function processCheckout(Request $request)
    {
        try {
            $documento = $request->validate([
                'tipo_documento' => ['sometimes', 'required', 'in:BOLETA,FACTURA'],
                'receptor' => ['exclude_unless:tipo_documento,FACTURA', 'required', 'array:rut,razon_social,giro,direccion,comuna'],
                'receptor.rut' => ['exclude_unless:tipo_documento,FACTURA', 'required', 'string', 'regex:/^[0-9.]{1,10}-[0-9Kk]$/'],
                'receptor.razon_social' => ['exclude_unless:tipo_documento,FACTURA', 'required', 'string', 'max:100'],
                'receptor.giro' => ['exclude_unless:tipo_documento,FACTURA', 'required', 'string', 'max:100'],
                'receptor.direccion' => ['exclude_unless:tipo_documento,FACTURA', 'required', 'string', 'max:120'],
                'receptor.comuna' => ['exclude_unless:tipo_documento,FACTURA', 'required', 'string', 'max:60'],
            ], [
                'receptor.required' => 'Completa los datos del receptor de la factura.',
                'receptor.rut.regex' => 'Ingresa el RUT con guion y dígito verificador.',
            ]);

            $receptorFactura = $documento['receptor'] ?? null;
            if ($receptorFactura) {
                [$numero, $dv] = explode('-', str_replace('.', '', strtoupper($receptorFactura['rut'])));
                if ((int) $numero < 1 || strlen($numero) > 8 || RutValidator::calculateDv((int) $numero) !== $dv) {
                    throw ValidationException::withMessages(['receptor.rut' => 'El RUT del receptor es inválido.']);
                }
                $receptorFactura['rut'] = RutValidator::format($receptorFactura['rut']);
            }
        } catch (ValidationException $exception) {
            if ($request->has('autorizacion_isp') && ! $request->expectsJson()) {
                $request->session()->flash('open_modal', 'modal-qf-pin');
            }

            throw $exception;
        }

        try {
            $items = $request->input('items');
            if (! is_array($items) || empty($items)) {
                $cart = session('pos_cart', []);
                $items = array_values($cart);
            }

            $idConvenio = $request->input('id_convenio', session('pos_convenio_id'));
            $idCliente = $request->input('id_cliente', session('pos_cliente_id'));
            $rawAutorizacion = $request->input('autorizacion_isp');
            $autorizacionIsp = is_array($rawAutorizacion) && ! empty($rawAutorizacion) ? $rawAutorizacion : null;

            $venta = $this->saleService->executeTransaction(
                $items,
                $request->user(),
                $idConvenio ? (int) $idConvenio : null,
                $autorizacionIsp,
                $receptorFactura,
                $idCliente ? (int) $idCliente : null,
            );

            session()->forget(['pos_cart', 'pos_convenio_id', 'pos_cliente_id', 'pos_rut_activo', 'pos_rut_info']);

            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'ok',
                    'message' => "{$venta->nombre_documento} emitida exitosamente.",
                    'venta' => $venta,
                    'comprobante_url' => $venta->urlComprobante(),
                ], 200);
            }

            return redirect()->route('pos.index')
                ->with('success', "{$venta->nombre_documento} {$venta->folio_documento} emitida por $".number_format($venta->total, 0, ',', '.').'.')
                ->with('boleta_emitida', $venta)
                ->with('ui_chime', 'sale');
        } catch (RuntimeException $e) {
            $status = in_array($e->getCode(), [401, 403, 409, 422], true) ? $e->getCode() : 422;

            if ($request->expectsJson()) {
                return response()->json([
                    'error' => $e->getMessage(),
                ], $status);
            }

            $redirect = redirect()->route('pos.index')
                ->withInput($request->except('autorizacion_isp.pin_qf'))
                ->with('error', $e->getMessage());

            if ($request->has('autorizacion_isp')) {
                $redirect->with('open_modal', 'modal-qf-pin');
            }

            return $redirect;
        } catch (\Exception $e) {
            Log::error('Fallo en transacción transaccional POS', [
                'user' => Auth::id(),
                'error' => $e->getMessage(),
            ]);

            if ($request->expectsJson()) {
                return response()->json(['error' => 'Error interno procesando la venta. Notifique a soporte.'], 500);
            }

            return redirect()->route('pos.index')->with('error', 'Error interno procesando la venta. Notifique a soporte.');
        }
    }
}
