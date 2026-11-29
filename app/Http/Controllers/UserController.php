<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\ExcelExportService;
use App\Services\RutValidator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * ============================================================================
 * CONTROLADOR DE PERSONAL, PERFILES Y AUDITORÍA: UserController
 * ============================================================================
 * Divide su responsabilidad en 4 bloques funcionales:
 * - BLOQUE 1 (index): Panel administrativo de personal y bitácora forense filtrable.
 * - BLOQUE 2 (showProfile, updateOwnPassword, updateOwnProfile): Módulo "Mi Perfil"
 *   para que cualquier funcionario consulte su credencial y cambie su contraseña.
 * - BLOQUE 3 (store, update, updateRole, toggleStatus, toggleQuickAccess, updateQuickAccessList):
 *   Mantenedor RBAC de usuarios y configuración del panel lateral de cambio rápido por PIN.
 * - BLOQUE 4 (exportLogsExcel, exportLogsCsv, exportLogsPdf, exportLogsJson, resealLogs):
 *   Extracción y exportación de logs de inicios de sesión y modificaciones con sello SHA-256.
 */
class UserController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly ExcelExportService $excelExportService
    ) {}

    public function index(Request $request)
    {
        $usuarios = User::with('rol')->orderBy('id_usuario', 'asc')->get();
        $roles = Role::orderBy('id_rol', 'asc')->get();

        $auditFilters = $this->extractAuditFilters($request);
        $allLogs = $this->auditLogService->getLogs();
        $auditLogs = $this->auditLogService->getFilteredLogs($auditFilters);

        $totalLogsCount = count($allLogs);
        $logsSesionesCount = count(array_filter($allLogs, fn (array $d) => $this->auditLogService->matchesCategory((string) ($d['evento'] ?? ''), 'sesiones')));
        $logsModificacionesCount = count(array_filter($allLogs, fn (array $d) => $this->auditLogService->matchesCategory((string) ($d['evento'] ?? ''), 'modificaciones')));
        $logsSeguridadCount = count(array_filter($allLogs, fn (array $d) => $this->auditLogService->matchesCategory((string) ($d['evento'] ?? ''), 'seguridad')));
        $integrityReport = $this->auditLogService->getIntegrityReport();
        $chainIntegrity = $integrityReport['is_valid'];
        $auditService = $this->auditLogService;

        return view('usuarios.index', compact(
            'usuarios',
            'roles',
            'auditLogs',
            'auditFilters',
            'totalLogsCount',
            'logsSesionesCount',
            'logsModificacionesCount',
            'logsSeguridadCount',
            'chainIntegrity',
            'integrityReport',
            'auditService'
        ));
    }

    /**
     * Muestra el Perfil Institucional del usuario autenticado, formulario para cambiar su contraseña
     * en cualquier momento y su propio historial de inicios de sesión y acciones recientes.
     */
    public function showProfile(Request $request)
    {
        /** @var User $user */
        $user = $request->user()->loadMissing('rol');
        $misLogs = array_slice(
            $this->auditLogService->getFilteredLogs(['usuario' => $user->rut]),
            0,
            20
        );
        $auditService = $this->auditLogService;

        return view('perfil.index', compact('user', 'misLogs', 'auditService'));
    }

    /**
     * Permite a cualquier usuario autenticado cambiar su propia contraseña cuando lo desee,
     * verificando su contraseña actual y registrando el evento en la bitácora de auditoría.
     */
    public function updateOwnPassword(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'current_password' => ['required', 'string', 'min:4', 'max:64'],
            'password' => ['required', 'string', 'min:8', 'max:32', 'confirmed'],
        ], [
            'current_password.required' => 'Debe ingresar su contraseña actual para confirmar el cambio.',
            'password.required' => 'Debe ingresar una nueva contraseña.',
            'password.min' => 'La nueva contraseña debe tener al menos 8 caracteres.',
            'password.max' => 'La nueva contraseña no puede exceder los 32 caracteres.',
            'password.confirmed' => 'La confirmación de la nueva contraseña no coincide.',
        ]);

        if (! Hash::check($data['current_password'], $user->password_hash)) {
            $this->auditLogService->recordSecurityEvent('CAMBIO_CONTRASENA_FALLIDO', [
                'usuario' => $user->nombre_completo,
                'rut' => $user->rut,
                'rol' => $user->role,
                'motivo' => 'Contraseña actual incorrecta en Mi Perfil',
            ], $user);

            return back()
                ->withErrors(['current_password' => 'La contraseña actual ingresada es incorrecta.'])
                ->with('error', 'La contraseña actual ingresada es incorrecta.');
        }

        $user->update([
            'password_hash' => Hash::make($data['password']),
        ]);

        $this->auditLogService->recordSecurityEvent('CAMBIO_CONTRASENA_PERFIL', [
            'usuario' => $user->nombre_completo,
            'rut' => $user->rut,
            'rol' => $user->role,
            'detalle' => 'El funcionario actualizó su contraseña personal desde Mi Perfil',
        ], $user);

        return redirect()->route('perfil.index')
            ->with('success', 'Su contraseña ha sido actualizada correctamente.');
    }

    /**
     * Permite al usuario autenticado actualizar sus datos de perfil (nombre, correo y PIN de cambio rápido).
     */
    public function updateOwnProfile(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'nombre_completo' => ['required', 'string', 'min:3', 'max:80', 'regex:/^[\pL\s\.\-]+$/u'],
            'email' => [
                'required',
                'email',
                'min:5',
                'max:80',
                Rule::unique('usuarios', 'email')->ignore($user->id_usuario, 'id_usuario'),
            ],
            'pin_acceso' => ['nullable', 'string', 'size:4', 'regex:/^[0-9]{4}$/'],
        ], [
            'pin_acceso.size' => 'El PIN de cambio rápido debe tener exactamente 4 dígitos numéricos.',
            'pin_acceso.regex' => 'El PIN de cambio rápido solo debe contener 4 números (0-9).',
        ]);

        $campos = [
            'nombre_completo' => trim($data['nombre_completo']),
            'email' => strtolower(trim($data['email'])),
        ];

        $cambioPin = false;
        if (! empty($data['pin_acceso'])) {
            $campos['pin_acceso'] = Hash::make($data['pin_acceso']);
            $cambioPin = true;
        }

        $user->update($campos);

        $this->auditLogService->recordSecurityEvent('ACTUALIZACION_PERFIL_PROPIO', [
            'usuario' => $user->nombre_completo,
            'rut' => $user->rut,
            'email' => $user->email,
            'rol' => $user->role,
            'detalle' => $cambioPin
                ? 'Actualización de datos de perfil y PIN de acceso rápido'
                : 'Actualización de datos de contacto en Mi Perfil',
        ], $user);

        return redirect()->route('perfil.index')
            ->with('success', 'Los datos de su perfil han sido actualizados correctamente.');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'rut' => ['required', 'string', 'min:8', 'max:15'],
            'nombre_completo' => ['required', 'string', 'min:3', 'max:80', 'regex:/^[\pL\s\.\-]+$/u'],
            'email' => ['required', 'email', 'min:5', 'max:80', 'unique:usuarios,email'],
            'id_rol' => ['required', 'integer', 'min:1', 'max:2147483647', 'exists:roles,id_rol'],
            'password' => ['required', 'string', 'min:8', 'max:32'],
            'pin_qf' => ['nullable', 'string', 'min:4', 'max:6', 'regex:/^[0-9]{4,6}$/'],
            'acceso_rapido' => ['nullable', 'boolean'],
            'pin_acceso' => ['nullable', 'string', 'size:4', 'regex:/^[0-9]{4}$/'],
        ]);

        if (! RutValidator::validate($data['rut'])) {
            return back()->with('error', 'El RUN ingresado no es válido.');
        }

        $formattedRut = RutValidator::format($data['rut']);
        if (User::where('rut', $formattedRut)->exists()) {
            return back()->with('error', 'Ya existe un funcionario registrado con ese RUN.');
        }

        $rolSeleccionado = Role::findOrFail((int) $data['id_rol']);
        $esQuimico = $rolSeleccionado->codigo_rol === 'quimico_farmaceutico';

        if ($esQuimico && empty($data['pin_qf'])) {
            return back()->with('error', 'Debe asignar un PIN de autorización para el perfil de Químico Farmacéutico.');
        }

        $pinAccesoPlain = ! empty($data['pin_acceso']) ? $data['pin_acceso'] : '1234';
        $accesoRapido = isset($data['acceso_rapido']) ? (bool) $data['acceso_rapido'] : false;

        $nuevo = User::create([
            'rut' => $formattedRut,
            'nombre_completo' => trim($data['nombre_completo']),
            'email' => strtolower(trim($data['email'])),
            'id_rol' => (int) $data['id_rol'],
            'password_hash' => Hash::make($data['password']),
            'pin_qf' => ($esQuimico && ! empty($data['pin_qf'])) ? Hash::make($data['pin_qf']) : null,
            'acceso_rapido' => $accesoRapido,
            'pin_acceso' => Hash::make($pinAccesoPlain),
            'activo' => true,
        ]);

        $this->auditLogService->recordSecurityEvent('CREACION_USUARIO_RBAC', [
            'nuevo_usuario_rut' => $nuevo->rut,
            'nombre' => $nuevo->nombre_completo,
            'id_rol' => $nuevo->id_rol,
            'acceso_rapido' => $nuevo->acceso_rapido,
        ], $request->user());

        return redirect()->route('usuarios.index')
            ->with('success', "Usuario '{$nuevo->nombre_completo}' registrado correctamente.");
    }

    public function update(Request $request, int $idUsuario)
    {
        $usuario = User::findOrFail($idUsuario);

        $data = $request->validate([
            'rut' => ['required', 'string', 'min:8', 'max:15'],
            'nombre_completo' => ['required', 'string', 'min:3', 'max:80', 'regex:/^[\pL\s\.\-]+$/u'],
            'email' => [
                'required',
                'email',
                'min:5',
                'max:80',
                Rule::unique('usuarios', 'email')->ignore($usuario->id_usuario, 'id_usuario'),
            ],
            'id_rol' => ['required', 'integer', 'min:1', 'max:2147483647', 'exists:roles,id_rol'],
            'activo' => ['required', 'boolean'],
            'password' => ['nullable', 'string', 'min:8', 'max:32'],
            'pin_qf' => ['nullable', 'string', 'min:4', 'max:6', 'regex:/^[0-9]{4,6}$/'],
            'acceso_rapido' => ['nullable', 'boolean'],
            'pin_acceso' => ['nullable', 'string', 'size:4', 'regex:/^[0-9]{4}$/'],
        ]);

        if (! RutValidator::validate($data['rut'])) {
            return back()->with('error', 'El RUN ingresado no es válido.');
        }

        $formattedRut = RutValidator::format($data['rut']);
        if (User::where('rut', $formattedRut)->where('id_usuario', '!=', $usuario->id_usuario)->exists()) {
            return back()->with('error', 'Ya existe otro funcionario registrado con ese RUN.');
        }

        if ($usuario->id_usuario === $request->user()?->id_usuario && ! (bool) $data['activo']) {
            return back()->with('error', 'No puede deshabilitar su propia cuenta de administrador en uso.');
        }

        $rolSeleccionado = Role::findOrFail((int) $data['id_rol']);
        $esQuimico = $rolSeleccionado->codigo_rol === 'quimico_farmaceutico';

        if ($esQuimico && empty($data['pin_qf']) && empty($usuario->pin_qf)) {
            return back()->with('error', 'Debe asignar un PIN de autorización para el perfil de Químico Farmacéutico.');
        }

        $pinQfActualizado = $usuario->pin_qf;
        if (! $esQuimico) {
            $pinQfActualizado = null;
        } elseif (! empty($data['pin_qf'])) {
            $pinQfActualizado = Hash::make($data['pin_qf']);
        }

        $accesoRapido = $request->has('acceso_rapido')
            ? (bool) $request->boolean('acceso_rapido')
            : $usuario->acceso_rapido;

        if (! (bool) $data['activo']) {
            $accesoRapido = false;
        }

        $pinAccesoActualizado = $usuario->pin_acceso ?: Hash::make('1234');
        if (! empty($data['pin_acceso'])) {
            $pinAccesoActualizado = Hash::make($data['pin_acceso']);
        }

        $camposActualizar = [
            'rut' => $formattedRut,
            'nombre_completo' => trim($data['nombre_completo']),
            'email' => strtolower(trim($data['email'])),
            'id_rol' => (int) $data['id_rol'],
            'activo' => (bool) $data['activo'],
            'pin_qf' => $pinQfActualizado,
            'acceso_rapido' => $accesoRapido,
            'pin_acceso' => $pinAccesoActualizado,
        ];

        if (! empty($data['password'])) {
            $camposActualizar['password_hash'] = Hash::make($data['password']);
        }

        $usuario->update($camposActualizar);
        $usuario->load('rol');

        $this->auditLogService->recordSecurityEvent('ACTUALIZACION_DATOS_PERSONAL', [
            'usuario_afectado' => $usuario->rut,
            'nombre' => $usuario->nombre_completo,
            'email' => $usuario->email,
            'rol' => $usuario->role,
            'activo' => $usuario->activo,
            'acceso_rapido' => $usuario->acceso_rapido,
            'cambio_password' => ! empty($data['password']),
        ], $request->user());

        return redirect()->route('usuarios.index')
            ->with('success', "Datos de '{$usuario->nombre_completo}' actualizados correctamente.");
    }

    public function updateRole(Request $request, int $idUsuario)
    {
        $data = $request->validate([
            'id_rol' => ['required', 'integer', 'min:1', 'max:2147483647', 'exists:roles,id_rol'],
            'activo' => ['required', 'boolean'],
        ]);

        $usuario = User::findOrFail($idUsuario);
        $rolAnterior = $usuario->role;

        $usuario->update([
            'id_rol' => (int) $data['id_rol'],
            'activo' => (bool) $data['activo'],
        ]);

        $usuario->load('rol');

        $this->auditLogService->recordSecurityEvent('MODIFICACION_PRIVILEGIOS_RBAC', [
            'usuario_afectado' => $usuario->rut,
            'rol_anterior' => $rolAnterior,
            'rol_nuevo' => $usuario->role,
            'activo' => $usuario->activo,
        ], $request->user());

        return redirect()->route('usuarios.index')
            ->with('success', "Cargo actualizado para {$usuario->nombre_completo}.");
    }

    public function toggleStatus(Request $request, int $idUsuario)
    {
        $usuario = User::findOrFail($idUsuario);

        if ($usuario->id_usuario === $request->user()?->id_usuario) {
            return back()->with('error', 'No puede deshabilitar su propia cuenta de administrador en uso.');
        }

        $usuario->activo = ! $usuario->activo;
        if (! $usuario->activo) {
            $usuario->acceso_rapido = false;
        }
        $usuario->save();

        $evento = $usuario->activo ? 'REACTIVACION_PERSONAL_FARMACIA' : 'BAJA_PERSONAL_FARMACIA';

        $this->auditLogService->recordSecurityEvent($evento, [
            'usuario_afectado' => $usuario->rut,
            'nombre' => $usuario->nombre_completo,
            'nuevo_estado' => $usuario->activo ? 'ACTIVO' : 'INACTIVO',
        ], $request->user());

        $mensaje = $usuario->activo
            ? "La cuenta de '{$usuario->nombre_completo}' ha sido habilitada nuevamente."
            : "La cuenta de '{$usuario->nombre_completo}' ha sido deshabilitada.";

        return redirect()->route('usuarios.index')->with('success', $mensaje);
    }

    /**
     * Designa o retira a un funcionario del panel de Cambio Rápido de Usuario en el terminal.
     */
    public function toggleQuickAccess(Request $request, int $idUsuario)
    {
        $usuario = User::findOrFail($idUsuario);

        if (! $usuario->activo && ! $usuario->acceso_rapido) {
            return back()->with('error', 'Solo se pueden designar funcionarios con cuenta activa para el cambio rápido de sesión.');
        }

        $usuario->acceso_rapido = ! $usuario->acceso_rapido;
        if ($usuario->acceso_rapido && empty($usuario->pin_acceso)) {
            $usuario->pin_acceso = Hash::make('1234');
        }
        $usuario->save();

        $this->auditLogService->recordSecurityEvent('CONFIGURACION_ACCESO_RAPIDO_TERMINAL', [
            'usuario_afectado' => $usuario->rut,
            'nombre' => $usuario->nombre_completo,
            'designado_en_acceso_rapido' => $usuario->acceso_rapido,
        ], $request->user());

        $msg = $usuario->acceso_rapido
            ? "'{$usuario->nombre_completo}' fue designado en el panel de Cambio Rápido de Usuario (protegido con PIN de 4 dígitos)."
            : "'{$usuario->nombre_completo}' fue retirado del panel de Cambio Rápido de Usuario.";

        return redirect()->route('usuarios.index')->with('success', $msg);
    }

    /**
     * Actualiza masivamente quiénes aparecen en el panel de Cambio Rápido de Usuario y sus PINs de 4 dígitos.
     */
    public function updateQuickAccessList(Request $request)
    {
        $data = $request->validate([
            'usuarios_acceso_ids' => ['nullable', 'array', 'max:20'],
            'usuarios_acceso_ids.*' => ['integer', 'min:1', 'max:2147483647', 'exists:usuarios,id_usuario'],
            'pins_acceso' => ['nullable', 'array'],
            'pins_acceso.*' => ['nullable', 'string', 'size:4', 'regex:/^[0-9]{4}$/'],
        ], [
            'pins_acceso.*.size' => 'Cada PIN de cambio de sesión debe tener exactamente 4 dígitos numéricos.',
            'pins_acceso.*.regex' => 'Cada PIN de cambio de sesión solo debe contener 4 números (0-9).',
        ]);

        $designadosIds = collect($data['usuarios_acceso_ids'] ?? [])->map(fn ($id) => (int) $id)->all();
        $pinsInput = $data['pins_acceso'] ?? [];

        DB::transaction(function () use ($designadosIds, $pinsInput) {
            $usuarios = User::all();
            foreach ($usuarios as $u) {
                $esDesignado = $u->activo && in_array((int) $u->id_usuario, $designadosIds, true);
                $u->acceso_rapido = $esDesignado;

                $nuevoPin = isset($pinsInput[$u->id_usuario]) ? trim((string) $pinsInput[$u->id_usuario]) : '';
                if ($nuevoPin !== '') {
                    $u->pin_acceso = Hash::make($nuevoPin);
                } elseif (empty($u->pin_acceso)) {
                    $u->pin_acceso = Hash::make('1234');
                }

                $u->save();
            }
        });

        $this->auditLogService->recordSecurityEvent('ACTUALIZACION_PANEL_CAMBIO_USUARIO', [
            'total_designados' => count($designadosIds),
            'ids_designados' => $designadosIds,
        ], $request->user());

        return redirect()->route('usuarios.index')
            ->with('success', 'Panel de Cambio Rápido de Usuario y PINs de 4 dígitos actualizados correctamente.');
    }

    /**
     * Extrae y sanitiza los filtros de búsqueda y exportación de la bitácora de auditoría.
     *
     * @return array{categoria: string, usuario: string, q: string, fecha_desde: string, fecha_hasta: string}
     */
    private function extractAuditFilters(Request $request): array
    {
        $categoria = strtolower(trim((string) $request->query('categoria', 'todos')));
        if (! in_array($categoria, ['todos', 'sesiones', 'modificaciones', 'seguridad'], true)) {
            $categoria = 'todos';
        }

        $usuario = substr(trim((string) $request->query('usuario', '')), 0, 80);
        $q = substr(trim((string) $request->query('q', '')), 0, 120);

        $rawDesde = trim((string) $request->query('fecha_desde', ''));
        $rawHasta = trim((string) $request->query('fecha_hasta', ''));

        $fechaDesde = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDesde) && $rawDesde >= '2020-01-01' && $rawDesde <= '2036-12-31')
            ? $rawDesde
            : '';
        $fechaHasta = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawHasta) && $rawHasta >= '2020-01-01' && $rawHasta <= '2036-12-31')
            ? $rawHasta
            : '';

        if ($fechaDesde !== '' && $fechaHasta !== '' && $fechaDesde > $fechaHasta) {
            [$fechaDesde, $fechaHasta] = [$fechaHasta, $fechaDesde];
        }

        return [
            'categoria' => $categoria,
            'usuario' => $usuario,
            'q' => $q,
            'fecha_desde' => $fechaDesde,
            'fecha_hasta' => $fechaHasta,
        ];
    }

    /**
     * Construye una fila tabular uniforme para exportar un documento de log a Excel o CSV.
     *
     * @return array<int, string>
     */
    private function buildLogExportRow(array $doc): array
    {
        $tz = config('app.timezone', 'America/Santiago');
        $fechaHora = isset($doc['marca_tiempo'])
            ? Carbon::parse($doc['marca_tiempo'])->timezone($tz)->format('d-m-Y H:i:s')
            : '-';

        $eventoCode = (string) ($doc['evento'] ?? 'EVENTO');
        $categoriaLabel = $this->auditLogService->getCategoryLabel($eventoCode);
        $eventoNombre = $this->auditLogService->getEventTitle($eventoCode) . ' [' . str_replace('_', ' ', $eventoCode) . ']';
        $funcionario = (string) ($doc['usuario_qf']['nombre'] ?? 'Sistema');
        $rut = (string) ($doc['usuario_qf']['rut'] ?? 'N/A');
        $detalles = $this->auditLogService->formatEventDetails($doc);
        $terminal = (string) ($doc['contexto_red']['terminal_id'] ?? 'POS-BOX-01');
        $ip = (string) ($doc['contexto_red']['ip_origen'] ?? '127.0.0.1');
        $hashBloque = (string) ($doc['hash_bloque'] ?? '-');

        return [
            (string) ($doc['_id'] ?? '-'),
            $fechaHora,
            $categoriaLabel,
            $eventoNombre,
            $funcionario,
            $rut,
            $detalles,
            $terminal,
            $ip,
            $hashBloque,
        ];
    }

    /**
     * Exporta los logs de auditoría en formato Microsoft Excel (.xlsx) con hojas separadas:
     * 1. Bitácora General (según filtros seleccionados)
     * 2. Inicios y Cambios de Sesión (quiénes iniciaron/cerraron sesión o cambiaron turno con PIN)
     * 3. Modificaciones del Sistema (quiénes crearon, editaron o modificaron registros/contraseñas/stock)
     */
    public function exportLogsExcel(Request $request): BinaryFileResponse
    {
        $filters = $this->extractAuditFilters($request);
        $filteredLogs = $this->auditLogService->getFilteredLogs($filters);

        $baseFiltersWithoutCat = $filters;
        $baseFiltersWithoutCat['categoria'] = 'todos';
        $allMatchingContext = $this->auditLogService->getFilteredLogs($baseFiltersWithoutCat);

        $sesionesLogs = array_values(array_filter(
            $allMatchingContext,
            fn (array $doc) => $this->auditLogService->matchesCategory((string) ($doc['evento'] ?? ''), 'sesiones')
        ));

        $modificacionesLogs = array_values(array_filter(
            $allMatchingContext,
            fn (array $doc) => $this->auditLogService->matchesCategory((string) ($doc['evento'] ?? ''), 'modificaciones')
        ));

        $headers = [
            'ID Registro',
            'Fecha y Hora',
            'Categoría',
            'Evento Registrado',
            'Funcionario',
            'RUN Funcionario',
            'Detalle de Inicio de Sesión o Modificación',
            'Terminal',
            'Dirección IP',
            'Sello Criptográfico SHA-256',
        ];
        $widths = [24, 20, 24, 30, 26, 16, 54, 15, 16, 36];

        $generalRows = array_map(fn (array $d) => $this->buildLogExportRow($d), $filteredLogs);
        $sesionesRows = array_map(fn (array $d) => $this->buildLogExportRow($d), $sesionesLogs);
        $modificacionesRows = array_map(fn (array $d) => $this->buildLogExportRow($d), $modificacionesLogs);

        $integridadStr = $this->auditLogService->verifyChainIntegrity()
            ? 'Cadena SHA-256 ÍNTEGRA (Verificada)'
            : 'Revisar integridad de cadena';
        $subtitleStr = 'Establecimiento Farmacéutico FarmaNet Pro • ' . $integridadStr . ' • Emitido el ' . now()->format('d/m/Y H:i:s');

        $sheetGeneral = [
            'title' => '1. Bitácora General Logs',
            'header_title' => 'FarmaNet Pro — Bitácora Forense de Auditoría, Accesos y Modificaciones del Sistema',
            'subtitle' => $subtitleStr,
            'headers' => $headers,
            'widths' => $widths,
            'rows' => $generalRows,
            'summary_rows' => [
                [
                    'TOTAL REGISTROS',
                    count($generalRows) . ' evento(s)',
                    'Filtro: ' . strtoupper($filters['categoria']),
                    '',
                    'Inicios Sesión: ' . count($sesionesRows),
                    'Modificaciones: ' . count($modificacionesRows),
                    $integridadStr,
                    '',
                    '',
                    'AUDITADO',
                ],
            ],
        ];

        $sheetSesiones = [
            'title' => '2. Inicios de Sesión',
            'header_title' => 'FarmaNet Pro — Registro de Inicios de Sesión, Cambios de Turno por PIN y Cierres de Sesión',
            'subtitle' => $subtitleStr,
            'headers' => $headers,
            'widths' => $widths,
            'rows' => $sesionesRows,
            'summary_rows' => [
                [
                    'TOTAL SESIONES',
                    count($sesionesRows) . ' evento(s) de acceso',
                    '',
                    '',
                    '',
                    '',
                    'Trazabilidad de quiénes iniciaron o cambiaron sesión en el sistema',
                    '',
                    '',
                    'AUDITADO',
                ],
            ],
        ];

        $sheetModificaciones = [
            'title' => '3. Modificaciones Sistema',
            'header_title' => 'FarmaNet Pro — Registro de Modificaciones (Usuarios, Contraseñas, Inventario, Convenios e ISP)',
            'subtitle' => $subtitleStr,
            'headers' => $headers,
            'widths' => $widths,
            'rows' => $modificacionesRows,
            'summary_rows' => [
                [
                    'TOTAL MODIFICACIONES',
                    count($modificacionesRows) . ' modificación(es)',
                    '',
                    '',
                    '',
                    '',
                    'Trazabilidad de quiénes crearon, editaron o modificaron registros',
                    '',
                    '',
                    'AUDITADO',
                ],
            ],
        ];

        $sheets = match ($filters['categoria']) {
            'sesiones' => [$sheetSesiones, $sheetGeneral],
            'modificaciones' => [$sheetModificaciones, $sheetGeneral],
            default => [$sheetGeneral, $sheetSesiones, $sheetModificaciones],
        };

        $tempFile = $this->excelExportService->generateXlsx($sheets);
        $filename = 'FarmaNetPro_Auditoria_Logs_' . now()->format('Ymd_His') . '.xlsx';

        return response()->download($tempFile, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Exporta los logs de auditoría filtrados en formato CSV compatible con Excel (UTF-8 con BOM).
     */
    public function exportLogsCsv(Request $request): StreamedResponse
    {
        $filters = $this->extractAuditFilters($request);
        $logs = $this->auditLogService->getFilteredLogs($filters);
        $filename = 'FarmaNetPro_Auditoria_Logs_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($logs) {
            $out = fopen('php://output', 'w');
            // BOM UTF-8 para correcta apertura de tildes y caracteres en Microsoft Excel
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'ID Registro',
                'Fecha y Hora',
                'Categoria',
                'Evento',
                'Funcionario',
                'RUN Funcionario',
                'Detalle de Inicio de Sesion o Modificacion',
                'Terminal',
                'Direccion IP',
                'Hash Bloque SHA-256',
            ], ';');

            foreach ($logs as $doc) {
                fputcsv($out, $this->buildLogExportRow($doc), ';');
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Genera la Vista Oficial de Impresión / Acta PDF de los Logs de Auditoría.
     */
    public function exportLogsPdf(Request $request)
    {
        $filters = $this->extractAuditFilters($request);
        $auditLogs = $this->auditLogService->getFilteredLogs($filters);
        $allLogs = $this->auditLogService->getLogs();

        $sesionesCount = count(array_filter($auditLogs, fn (array $d) => $this->auditLogService->matchesCategory((string) ($d['evento'] ?? ''), 'sesiones')));
        $modificacionesCount = count(array_filter($auditLogs, fn (array $d) => $this->auditLogService->matchesCategory((string) ($d['evento'] ?? ''), 'modificaciones')));
        $seguridadCount = count(array_filter($auditLogs, fn (array $d) => $this->auditLogService->matchesCategory((string) ($d['evento'] ?? ''), 'seguridad')));
        $chainIntegrity = $this->auditLogService->verifyChainIntegrity();
        $auditService = $this->auditLogService;

        return view('usuarios.logs_pdf', compact(
            'auditLogs',
            'allLogs',
            'filters',
            'sesionesCount',
            'modificacionesCount',
            'seguridadCount',
            'chainIntegrity',
            'auditService'
        ));
    }

    /**
     * Exporta los documentos forenses de auditoría en formato JSON estructurado con verificación SHA-256.
     */
    public function exportLogsJson(Request $request)
    {
        $filters = $this->extractAuditFilters($request);
        $logs = $this->auditLogService->getFilteredLogs($filters);
        $filename = 'FarmaNetPro_Auditoria_Logs_' . now()->format('Ymd_His') . '.json';

        $payload = [
            'sistema' => 'FarmaNet Pro — Auditoría Forense y Bitácora de Actividad',
            'emitido_en' => now()->timezone(config('app.timezone', 'America/Santiago'))->toIso8601String(),
            'emitido_por' => [
                'nombre' => $request->user()?->nombre_completo,
                'rut' => $request->user()?->rut,
                'rol' => $request->user()?->role,
            ],
            'integridad_cadena_sha256' => $this->auditLogService->verifyChainIntegrity(),
            'filtros_aplicados' => $filters,
            'total_registros' => count($logs),
            'registros' => $logs,
        ];

        return response()->streamDownload(function () use ($payload) {
            echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }, $filename, [
            'Content-Type' => 'application/json; charset=UTF-8',
        ]);
    }

    /**
     * Normaliza y recertifica la cadena criptográfica SHA-256 de la bitácora de logs.
     */
    public function resealLogs(Request $request)
    {
        $total = $this->auditLogService->resealChain($request->user());

        return redirect()->route('usuarios.index')
            ->with('success', "Bitácora de auditoría normalizada y recertificada correctamente ({$total} registros sellados con SHA-256).");
    }
}
