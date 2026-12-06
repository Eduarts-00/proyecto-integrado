<?php

namespace App\Http\Controllers;

use App\Mail\CustomerOfferMail;
use App\Models\Customer;
use App\Models\HealthAgreement;
use App\Models\Sale;
use App\Services\AuditLogService;
use App\Services\CustomerLoyaltyService;
use App\Services\RutValidator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

/**
 * ============================================================================
 * CONTROLADOR DE CLIENTES Y FIDELIZACIÓN: CustomerController
 * ============================================================================
 * Gestiona el padrón de pacientes/clientes vinculados a Club FarmaNet Pro:
 * - BLOQUE 1 (index): Listado filtrable con indicadores de ahorro, puntos y Opt-in.
 * - BLOQUE 2 (store, update, toggleStatus): Alta e historial de consentimiento
 *   expreso conforme a la Ley N° 19.628 y Ley N° 21.719.
 * - BLOQUE 3 (sendOfferCampaign): Despacho auditado de promociones exclusivamente
 *   a suscriptores activos con consentimiento verificado.
 */
class CustomerController extends Controller
{
    public function __construct(
        private readonly CustomerLoyaltyService $customerLoyaltyService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(Request $request): View
    {
        $search = substr(trim((string) $request->query('q', '')), 0, 100);
        $convenioFiltro = max(0, (int) $request->query('id_convenio', 0));
        $ofertasFiltro = strtolower(trim((string) $request->query('ofertas', 'todos')));
        if (! in_array($ofertasFiltro, ['todos', 'opt_in', 'sin_opt_in'], true)) {
            $ofertasFiltro = 'todos';
        }
        $estadoFiltro = strtolower(trim((string) $request->query('estado', 'activos')));
        if (! in_array($estadoFiltro, ['activos', 'inactivos', 'todos'], true)) {
            $estadoFiltro = 'activos';
        }

        $query = Customer::query()
            ->with('convenio')
            ->withCount('ventas')
            ->withSum('ventas as total_ahorrado', 'descuento_total')
            ->withSum('ventas as total_comprado', 'total')
            ->orderByDesc('activo')
            ->orderBy('nombre_completo');

        if ($estadoFiltro === 'activos') {
            $query->where('activo', true);
        } elseif ($estadoFiltro === 'inactivos') {
            $query->where('activo', false);
        }

        if ($convenioFiltro > 0) {
            $query->where('id_convenio', $convenioFiltro);
        }

        if ($ofertasFiltro === 'opt_in') {
            $query->where('acepta_ofertas', true)->whereNotNull('email');
        } elseif ($ofertasFiltro === 'sin_opt_in') {
            $query->where(function ($q) {
                $q->where('acepta_ofertas', false)->orWhereNull('email');
            });
        }

        if ($search !== '') {
            $cleanRut = RutValidator::format($search);
            $query->where(function ($q) use ($search, $cleanRut) {
                $q->where('nombre_completo', 'like', "%{$search}%")
                    ->orWhere('rut', 'like', "%{$search}%")
                    ->orWhere('rut', $cleanRut)
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('alianza_asociacion', 'like', "%{$search}%");
            });
        }

        $clientes = $query->paginate(20)->withQueryString();
        $convenios = HealthAgreement::vigentes()->orderByDesc('porcentaje_descuento')->get();

        $totalAfiliadosActivos = Customer::where('activo', true)->count();
        $suscriptoresOfertasCount = Customer::where('activo', true)
            ->where('acepta_ofertas', true)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->count();
        $productosConDctoClubCount = HealthAgreement::afiliacionFarmacia()?->medicamentos->count() ?? 0;
        $ahorroTotalClientes = (float) Sale::whereNotNull('id_cliente')->sum('descuento_total');

        return view('clientes.index', compact(
            'clientes',
            'convenios',
            'search',
            'convenioFiltro',
            'ofertasFiltro',
            'estadoFiltro',
            'totalAfiliadosActivos',
            'suscriptoresOfertasCount',
            'productosConDctoClubCount',
            'ahorroTotalClientes',
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        if (! $request->user()?->hasPermission('clientes.create')) {
            abort(403, 'No posee permisos para inscribir clientes en el programa de fidelización.');
        }

        $data = $request->validate([
            'rut' => ['required', 'string', 'min:8', 'max:15'],
            'nombre_completo' => ['required', 'string', 'min:3', 'max:80', 'regex:/^[\pL\s\.\-]+$/u'],
            'email' => ['nullable', 'email:rfc', 'max:254'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'id_convenio' => ['nullable', 'integer', 'min:1', 'exists:convenios_salud,id_convenio'],
            'alianza_asociacion' => ['nullable', 'string', 'max:80'],
            'acepta_ofertas' => ['nullable', 'boolean'],
        ], [
            'nombre_completo.regex' => 'El nombre completo solo debe contener letras, espacios, puntos o guiones.',
        ]);

        if (! RutValidator::validate($data['rut'])) {
            return back()->withInput()->with('error', 'El RUT ingresado no cumple la validación matemática Módulo 11.');
        }

        $formattedRut = RutValidator::format($data['rut']);
        if (Customer::where('rut', $formattedRut)->exists()) {
            return back()->withInput()->with('error', "Ya existe un cliente registrado con el RUT {$formattedRut}.");
        }

        $emailClean = ! empty($data['email']) ? strtolower(trim((string) $data['email'])) : null;
        if ($emailClean && Customer::whereRaw('LOWER(email) = ?', [$emailClean])->exists()) {
            return back()->withInput()->with('error', "El correo electrónico {$emailClean} ya está registrado en otro cliente.");
        }

        try {
            $customer = $this->customerLoyaltyService->enrollOrUpdate([
                ...$data,
                'acepta_ofertas' => $request->boolean('acepta_ofertas'),
            ], $request->user(), 'MODULO_CLIENTES');

            return redirect()->route('clientes.index')
                ->with('success', "Cliente '{$customer->nombre_completo}' ({$customer->rut}) vinculado exitosamente a Club FarmaNet.");
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function update(Request $request, int $idCliente): RedirectResponse
    {
        if (! $request->user()?->hasPermission('clientes.manage')) {
            abort(403, 'Solo el Administrador General puede editar fichas maestras de clientes.');
        }

        $customer = Customer::findOrFail($idCliente);

        $data = $request->validate([
            'nombre_completo' => ['required', 'string', 'min:3', 'max:80', 'regex:/^[\pL\s\.\-]+$/u'],
            'email' => ['nullable', 'email:rfc', 'max:254'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'id_convenio' => ['nullable', 'integer', 'min:1', 'exists:convenios_salud,id_convenio'],
            'alianza_asociacion' => ['nullable', 'string', 'max:80'],
            'acepta_ofertas' => ['nullable', 'boolean'],
            'activo' => ['required', 'boolean'],
        ]);

        $emailClean = ! empty($data['email']) ? strtolower(trim((string) $data['email'])) : null;
        if ($emailClean && Customer::where('id_cliente', '!=', $customer->id_cliente)->whereRaw('LOWER(email) = ?', [$emailClean])->exists()) {
            return back()->withInput()->with('error', "El correo electrónico {$emailClean} ya pertenece a otro cliente registrado.");
        }

        $updated = $this->customerLoyaltyService->enrollOrUpdate([
            ...$data,
            'rut' => $customer->rut,
            'acepta_ofertas' => $request->boolean('acepta_ofertas'),
            'activo' => $request->boolean('activo'),
        ], $request->user(), 'ADMIN');

        return redirect()->route('clientes.index')
            ->with('success', "Ficha y preferencias de '{$updated->nombre_completo}' actualizadas correctamente.");
    }

    public function toggleStatus(Request $request, int $idCliente): RedirectResponse
    {
        if (! $request->user()?->hasPermission('clientes.manage')) {
            abort(403, 'Solo el Administrador General puede habilitar o dar de baja fichas de clientes.');
        }

        $customer = Customer::findOrFail($idCliente);
        $customer->activo = ! $customer->activo;
        $customer->save();

        $this->auditLogService->recordSecurityEvent('ESTADO_CLIENTE_FIDELIZACION', [
            'rut_cliente' => $customer->rut,
            'nombre' => $customer->nombre_completo,
            'activo' => $customer->activo,
        ], $request->user());

        $msg = $customer->activo
            ? "Ficha de '{$customer->nombre_completo}' rehabilitada en Club FarmaNet."
            : "Ficha de '{$customer->nombre_completo}' suspendida.";

        return redirect()->route('clientes.index')->with('success', $msg);
    }

    /**
     * Envía una campaña de ofertas exclusivamente a clientes activos que otorgaron
     * consentimiento expreso Opt-in y poseen dirección de correo válida.
     */
    public function sendOfferCampaign(Request $request): RedirectResponse
    {
        if (! $request->user()?->hasPermission('clientes.offers')) {
            abort(403, 'Solo el Administrador General está autorizado para emitir campañas promocionales.');
        }

        $data = $request->validate([
            'titulo_oferta' => ['required', 'string', 'min:5', 'max:100'],
            'detalle_oferta' => ['required', 'string', 'min:10', 'max:600'],
            'vigencia_texto' => ['nullable', 'string', 'max:80'],
            'id_convenio_destino' => ['nullable', 'integer', 'min:1', 'exists:convenios_salud,id_convenio'],
        ]);

        $destinatariosQuery = Customer::with('convenio')
            ->where('activo', true)
            ->where('acepta_ofertas', true)
            ->whereNotNull('email')
            ->where('email', '!=', '');

        if (! empty($data['id_convenio_destino'])) {
            $destinatariosQuery->where('id_convenio', (int) $data['id_convenio_destino']);
        }

        $destinatarios = $destinatariosQuery->get()->filter(fn (Customer $c) => $c->puede_recibir_ofertas)->values();

        if ($destinatarios->isEmpty()) {
            return redirect()->route('clientes.index')
                ->with('warning', 'No existen clientes activos con consentimiento Opt-in y correo válido para el segmento seleccionado.');
        }

        $enviados = 0;
        $fallidos = 0;

        foreach ($destinatarios as $cliente) {
            try {
                Mail::to($cliente->email)->send(new CustomerOfferMail(
                    $cliente,
                    trim($data['titulo_oferta']),
                    trim($data['detalle_oferta']),
                    ! empty($data['vigencia_texto']) ? trim($data['vigencia_texto']) : null,
                ));
                $enviados++;
            } catch (Throwable) {
                $fallidos++;
            }
        }

        $this->auditLogService->recordSecurityEvent('ENVIO_CAMPANA_OFERTAS_CLUB', [
            'titulo_oferta' => trim($data['titulo_oferta']),
            'destinatarios_opt_in' => $enviados,
            'fallidos' => $fallidos,
            'id_convenio_segmento' => $data['id_convenio_destino'] ?? 'TODOS_OPT_IN',
        ], $request->user());

        if ($enviados === 0 && $fallidos > 0) {
            return redirect()->route('clientes.index')
                ->with('error', 'No se pudo despachar la campaña promocional. Verifique la configuración SMTP/SES del servidor.');
        }

        return redirect()->route('clientes.index')
            ->with('success', "Campaña '{$data['titulo_oferta']}' enviada exitosamente a {$enviados} afiliado(s) con consentimiento Opt-in verificado.");
    }
}
