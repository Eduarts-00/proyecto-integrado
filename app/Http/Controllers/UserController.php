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
     * Incluye protección Anti-IDOR contra manipulación de parámetros de identidad en la URL.
     */
    public function showProfile(Request $request)
    {
        /** @var User $user */
        $user = $request->user()->loadMissing('rol');

        if ($idorResponse = $this->guardAgainstProfileIdor($request, $user, isMutation: false)) {
            return $idorResponse;
        }

        $misLogs = array_slice(
            $this->auditLogService->getFilteredLogs(['usuario' => $user->rut]),
            0,
            60
        );
        $auditService = $this->auditLogService;

        return view('perfil.index', compact('user', 'misLogs', 'auditService'));
    }

    /**
     * Intercepta cualquier intento de acceder a /perfil/{idUsuario} cambiando el número en la barra de direcciones (Anti-IDOR).
     * Ejemplo: si el usuario 1 cambia la URL a /perfil/2, bloquea el acceso, audita el incidente y lo mantiene en su propio perfil.
     */
    public function showProfileById(Request $request, int $idUsuario)
    {
        /** @var User $user */
        $user = $request->user();

        if ($idUsuario !== (int) $user->id_usuario) {
            return $this->denyProfileIdor(
                $request,
                $user,
                'idUsuario',
                (string) $idUsuario,
                "Intento bloqueado: el usuario #{$user->id_usuario} intentó cambiar el número de la URL a /perfil/{$idUsuario}"
            );
        }

        if ($idorResponse = $this->guardAgainstProfileIdor($request, $user, isMutation: false)) {
            return $idorResponse;
        }

        return redirect()->route('perfil.index');
    }

    /**
     * Intercepta cualquier intento de manipulación de ruta no numérica, negativa, por RUT, correo,
     * rol o subruta bajo /perfil/{...}, /perfiles/{...} o /usuario/{...} (ej. /perfil/10.111.222-3,
     * /perfil/administrador, /perfil/-2, PUT /perfil/2), bloqueando y sellando el evento en auditoría.
     */
    public function blockProfileUrlTampering(Request $request, ?string $segmentoIdor = null)
    {
        /** @var User $user */
        $user = $request->user();
        $valorSegmento = trim((string) ($segmentoIdor ?? ''));

        // Si el funcionario escribió su propio RUT exacto en GET /perfil/{su_rut}, normalizar a la URL canónica sin IDs
        if (
            $request->isMethod('GET')
            && $request->is('perfil/*')
            && $valorSegmento !== ''
            && ! str_contains($valorSegmento, '/')
            && RutValidator::format(strtoupper($valorSegmento)) === $user->rut
        ) {
            return redirect()->route('perfil.index');
        }

        return $this->denyProfileIdor(
            $request,
            $user,
            'ruta_perfil',
            $valorSegmento !== '' ? $valorSegmento : $request->path(),
            "Intento bloqueado de manipulación de ruta de perfil ({$request->method()} /{$request->path()})"
        );
    }

    /**
     * Bloquea intentos de navegación GET directa a /usuarios/{id_o_rut} en la barra de direcciones
     * para impedir enumeración o salto entre fichas de personal mediante modificación de URL.
     */
    public function blockDirectUserUrlAccess(Request $request, string $segmentoIdor)
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('rol');

        if ($user->role !== 'administrador') {
            return $this->denyProfileIdor(
                $request,
                $user,
                'ruta_usuarios',
                $segmentoIdor,
                "Intento bloqueado: funcionario sin rol administrador intentó consultar GET /{$request->path()}"
            );
        }

        return redirect()->route('usuarios.index');
    }

    /**
     * Guardia centralizada Anti-IDOR (OWASP A01:2021) para todas las operaciones de Mi Perfil:
     * bloquea arreglos (?id_usuario[]=2), conversiones numéricas laxas (?id=1abc), identificadores
     * ajenos (ID, RUT, correo) o parámetros de escalamiento de privilegios (rol, id_rol, activo)
     * inyectados tanto en la query string de la URL como en el cuerpo de formularios PUT/POST.
     */
    private function guardAgainstProfileIdor(
        Request $request,
        User $user,
        bool $isMutation = false,
        bool $allowOwnEmailInBody = false
    ) {
        $sources = $isMutation
            ? array_replace($request->request->all(), $request->query->all())
            : $request->query->all();

        $hasRedundantOwnParam = false;

        // 1. Parámetros de identificador de usuario: deben ser escalares numéricos puros e idénticos al ID en sesión
        foreach (['id', 'id_usuario', 'user_id', 'usuario_id', 'uid', 'user', 'usuario', 'perfil'] as $idKey) {
            if (array_key_exists($idKey, $sources)) {
                $raw = $sources[$idKey];
                $clean = is_scalar($raw) ? trim((string) $raw) : '';

                if ($isMutation || $clean === '' || ! ctype_digit($clean) || (int) $clean !== (int) $user->id_usuario) {
                    return $this->denyProfileIdor(
                        $request,
                        $user,
                        $idKey,
                        is_scalar($raw) ? (string) $raw : json_encode($raw),
                        "Intento bloqueado de inyectar parámetro '{$idKey}' en {$request->method()} /{$request->path()}"
                    );
                }

                $hasRedundantOwnParam = true;
            }
        }

        // 2. Parámetros de identidad legal (RUT / RUN): inmutables en formularios y prohibidos hacia terceros en URL
        foreach (['rut', 'run'] as $rutKey) {
            if (array_key_exists($rutKey, $sources)) {
                $raw = $sources[$rutKey];
                $formatted = is_scalar($raw) ? RutValidator::format(strtoupper(trim((string) $raw))) : '';

                if ($isMutation || $formatted === '' || strcasecmp($formatted, (string) $user->rut) !== 0) {
                    return $this->denyProfileIdor(
                        $request,
                        $user,
                        $rutKey,
                        is_scalar($raw) ? (string) $raw : json_encode($raw),
                        "Intento bloqueado de manipular '{$rutKey}' en {$request->method()} /{$request->path()}"
                    );
                }

                $hasRedundantOwnParam = true;
            }
        }

        // 3. Parámetros de correo en la URL (?email=otro@...) o en endpoints donde el correo no es editable
        foreach (['email', 'correo'] as $mailKey) {
            $inQuery = $request->query->has($mailKey);
            $inBody = ! $allowOwnEmailInBody && array_key_exists($mailKey, $sources);

            if ($inQuery || $inBody) {
                $raw = $inQuery ? $request->query($mailKey) : $sources[$mailKey];
                $cleanMail = is_scalar($raw) ? strtolower(trim((string) $raw)) : '';

                if ($isMutation || $cleanMail === '' || $cleanMail !== strtolower((string) $user->email)) {
                    return $this->denyProfileIdor(
                        $request,
                        $user,
                        $mailKey,
                        is_scalar($raw) ? (string) $raw : json_encode($raw),
                        "Intento bloqueado de referenciar correo ajeno '{$mailKey}' en {$request->method()} /{$request->path()}"
                    );
                }

                $hasRedundantOwnParam = true;
            }
        }

        // 4. Parámetros de escalamiento de rol o estado de cuenta en Mi Perfil
        foreach (['rol', 'role', 'id_rol', 'activo'] as $privKey) {
            if (array_key_exists($privKey, $sources)) {
                $raw = $sources[$privKey];

                return $this->denyProfileIdor(
                    $request,
                    $user,
                    $privKey,
                    is_scalar($raw) ? (string) $raw : json_encode($raw),
                    "Intento bloqueado de inyectar parámetro de privilegio '{$privKey}' en Mi Perfil"
                );
            }
        }

        // Si en GET /perfil agregó su propio ?id=1, limpiar la barra de direcciones redirigiendo a /perfil canónico
        if (! $isMutation && $hasRedundantOwnParam) {
            return redirect()->route('perfil.index');
        }

        return null;
    }

    private function denyProfileIdor(
        Request $request,
        User $user,
        string $parametro,
        string $valorObjetivo,
        string $detalle
    ) {
        $objetivoSanitizado = trim($valorObjetivo);
        if (str_contains($objetivoSanitizado, '@')) {
            [$localPart, $domainPart] = explode('@', $objetivoSanitizado, 2);
            $objetivoSanitizado = mb_substr($localPart, 0, 1).'•••@'.$domainPart;
        }

        $this->auditLogService->recordSecurityEvent('BLOQUEO_IDOR_PERFIL_AJENO', [
            'usuario_autenticado' => $user->nombre_completo,
            'id_autenticado' => $user->id_usuario,
            'parametro_manipulado' => $parametro,
            'id_objetivo_url' => mb_substr($objetivoSanitizado, 0, 80),
            'metodo_http' => $request->method(),
            'url_intentada' => '/'.mb_substr(ltrim($request->path(), '/'), 0, 160),
            'detalle' => $detalle,
        ], $user);

        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Bloqueo de Seguridad Anti-IDOR: No tiene permiso para acceder ni modificar el perfil de otro usuario.',
            ], 403);
        }

        return redirect()->route('perfil.index')
            ->with('error', 'Bloqueo de Seguridad Anti-IDOR: No está permitido consultar ni modificar otro perfil alterando la URL o los parámetros de identidad. El intento fue sellado en la Bitácora de Auditoría.');
    }

    /**
     * Permite a cualquier usuario autenticado cambiar su propia contraseña cuando lo desee,
     * verificando su contraseña actual y registrando el evento en la bitácora de auditoría.
     */
    public function updateOwnPassword(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        if ($idorResponse = $this->guardAgainstProfileIdor($request, $user, isMutation: true)) {
            return $idorResponse;
        }

        $data = $request->validate([
            'current_password' => ['required', 'string', 'min:4', 'max:64'],
            'password' => [
                'required',
                'string',
                'min:8',
                'max:32',
                'regex:/[A-Z]/',
                'regex:/[0-9]/',
                'confirmed',
            ],
        ], [
            'current_password.required' => 'Debe ingresar su contraseña actual para confirmar el cambio.',
            'password.required' => 'Debe ingresar una nueva contraseña.',
            'password.min' => 'La nueva contraseña debe tener al menos 8 caracteres.',
            'password.max' => 'La nueva contraseña no puede exceder los 32 caracteres.',
            'password.regex' => 'La contraseña debe incluir obligatoriamente al menos una letra mayúscula (A-Z) y un número (0-9).',
            'password.confirmed' => 'La confirmación de la nueva contraseña no coincide.',
        ]);

        if (strtolower(trim($data['password'])) === strtolower(User::DEFAULT_TEMP_PASSWORD)) {
            return back()
                ->withErrors(['password' => 'La nueva contraseña no puede ser igual a la clave temporal inicial (farmacia123).'])
                ->with('error', 'Elija una contraseña personal distinta de la clave temporal inicial.');
        }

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
     * Completa la actualización obligatoria de contraseña en el primer ingreso del funcionario
     * cuando su cuenta tiene asignadas las claves temporales automáticas (farmacia123 / PIN Q.F. 1234).
     */
    public function completeFirstLoginPassword(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        if ($idorResponse = $this->guardAgainstProfileIdor($request, $user, isMutation: true)) {
            return $idorResponse;
        }
        $esQuimico = $user->role === 'quimico_farmaceutico';

        $rules = [
            'password' => [
                'required',
                'string',
                'min:8',
                'max:32',
                'regex:/[A-Z]/',
                'regex:/[0-9]/',
                'confirmed',
            ],
            'pin_acceso' => ['nullable', 'string', 'size:4', 'regex:/^[0-9]{4}$/'],
        ];

        if ($esQuimico) {
            $rules['pin_qf'] = ['required', 'string', 'min:4', 'max:6', 'regex:/^[0-9]{4,6}$/', 'not_in:1234'];
        }

        $data = $request->validate($rules, [
            'password.required' => 'Debe configurar su nueva contraseña personal.',
            'password.min' => 'La contraseña debe tener mínimo 8 caracteres.',
            'password.max' => 'La contraseña debe tener máximo 32 caracteres.',
            'password.regex' => 'La contraseña debe contener obligatoriamente al menos una letra mayúscula (A-Z) y un número (0-9).',
            'password.confirmed' => 'La confirmación de la contraseña no coincide.',
            'pin_acceso.size' => 'El PIN de cambio rápido debe tener exactamente 4 dígitos numéricos.',
            'pin_acceso.regex' => 'El PIN de cambio rápido solo debe contener 4 números.',
            'pin_qf.required' => 'Como Químico Farmacéutico, debe definir su PIN personal de firma sanitaria ISP.',
            'pin_qf.regex' => 'El PIN del Químico Farmacéutico debe tener entre 4 y 6 dígitos numéricos.',
            'pin_qf.not_in' => 'Por seguridad sanitaria ISP, su nuevo PIN Q.F. no puede seguir siendo el PIN temporal 1234.',
        ]);

        if (strtolower(trim($data['password'])) === strtolower(User::DEFAULT_TEMP_PASSWORD)) {
            return back()
                ->withInput()
                ->withErrors(['password' => 'Debe elegir una contraseña distinta de la clave inicial automática (farmacia123).'])
                ->with('error', 'Debe elegir una contraseña distinta de la clave inicial automática (farmacia123).');
        }

        $camposActualizar = [
            'password_hash' => Hash::make($data['password']),
        ];

        if (! empty($data['pin_acceso'])) {
            $camposActualizar['pin_acceso'] = Hash::make($data['pin_acceso']);
        }

        if ($esQuimico && ! empty($data['pin_qf'])) {
            $camposActualizar['pin_qf'] = Hash::make($data['pin_qf']);
        }

        $user->update($camposActualizar);

        $this->auditLogService->recordSecurityEvent('ACTIVACION_PRIMER_INGRESO_CLAVE', [
            'usuario' => $user->nombre_completo,
            'rut' => $user->rut,
            'rol' => $user->role,
            'detalle' => $esQuimico
                ? 'Primer ingreso completado: actualizó contraseña temporal (farmacia123) y PIN sanitario Q.F. inicial (1234)'
                : 'Primer ingreso completado: actualizó contraseña temporal inicial (farmacia123)',
        ], $user);

        return back()->with('success', '¡Contraseña actualizada! Su cuenta personal ya se encuentra activada con sus nuevas credenciales de seguridad.');
    }

    /**
     * Permite al usuario autenticado actualizar sus datos de perfil (nombre, correo y PIN de cambio rápido).
     */
    public function updateOwnProfile(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        if ($idorResponse = $this->guardAgainstProfileIdor($request, $user, isMutation: true, allowOwnEmailInBody: true)) {
            return $idorResponse;
        }

        $request->merge([
            'email' => strtolower(trim((string) $request->input('email', ''))),
            'nombre_completo' => (string) preg_replace('/\s+/u', ' ', trim((string) $request->input('nombre_completo', ''))),
        ]);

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

    /**
     * Permite exclusivamente al Químico Farmacéutico actualizar su propio PIN criptográfico
     * de firma sanitaria ISP (D.S. 404/405) desde Mi Perfil, validando su contraseña actual.
     */
    public function updateOwnQfPin(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        if ($idorResponse = $this->guardAgainstProfileIdor($request, $user, isMutation: true)) {
            return $idorResponse;
        }

        if ($user->role !== 'quimico_farmaceutico') {
            abort(403, 'Solo el Químico Farmacéutico titular o de turno posee PIN de firma sanitaria ISP.');
        }

        $data = $request->validate([
            'current_password_qf' => ['required', 'string', 'min:4', 'max:64'],
            'pin_qf' => ['required', 'string', 'min:4', 'max:6', 'regex:/^[0-9]{4,6}$/', 'confirmed'],
        ], [
            'current_password_qf.required' => 'Debe ingresar su contraseña actual para autorizar el cambio de PIN sanitario.',
            'pin_qf.required' => 'Debe ingresar su nuevo PIN de firma sanitaria ISP.',
            'pin_qf.regex' => 'El PIN sanitario Q.F. debe contener entre 4 y 6 dígitos numéricos.',
            'pin_qf.confirmed' => 'La confirmación del PIN sanitario no coincide.',
        ]);

        if (! Hash::check($data['current_password_qf'], $user->password_hash)) {
            $this->auditLogService->recordSecurityEvent('CAMBIO_PIN_QF_FALLIDO', [
                'usuario' => $user->nombre_completo,
                'rut' => $user->rut,
                'motivo' => 'Contraseña actual incorrecta al intentar cambiar PIN Q.F.',
            ], $user);

            return back()
                ->withErrors(['current_password_qf' => 'La contraseña actual ingresada es incorrecta.'])
                ->with('error', 'La contraseña actual ingresada es incorrecta.');
        }

        $user->update([
            'pin_qf' => Hash::make($data['pin_qf']),
        ]);

        $this->auditLogService->recordSecurityEvent('ACTUALIZACION_PIN_FIRMA_QF', [
            'usuario' => $user->nombre_completo,
            'rut' => $user->rut,
            'detalle' => 'El Químico Farmacéutico actualizó su PIN criptográfico personal de firma sanitaria ISP',
        ], $user);

        return redirect()->route('perfil.index')
            ->with('success', 'Su PIN criptográfico de firma sanitaria ISP ha sido actualizado correctamente.');
    }

    public function store(Request $request)
    {
        session()->flash('open_modal', 'modal-nuevo-usuario');

        $request->merge([
            'email' => strtolower(trim((string) $request->input('email', ''))),
            'nombre_completo' => (string) preg_replace('/\s+/u', ' ', trim((string) $request->input('nombre_completo', ''))),
        ]);

        $data = $request->validate([
            'rut' => ['required', 'string', 'min:8', 'max:12'],
            'nombre_completo' => ['required', 'string', 'min:3', 'max:80', 'regex:/^[\pL\s\.\-]+$/u'],
            'email' => ['required', 'email', 'min:5', 'max:80', 'unique:usuarios,email'],
            'id_rol' => ['required', 'integer', 'min:1', 'max:2147483647', 'exists:roles,id_rol'],
            'password' => ['nullable', 'string', 'min:8', 'max:32'],
            'pin_qf' => ['nullable', 'string', 'min:4', 'max:6', 'regex:/^[0-9]{4,6}$/'],
            'acceso_rapido' => ['nullable', 'boolean'],
            'pin_acceso' => ['nullable', 'string', 'size:4', 'regex:/^[0-9]{4}$/'],
        ]);

        if (! RutValidator::validate($data['rut'])) {
            return back()
                ->withInput()
                ->with('open_modal', 'modal-nuevo-usuario')
                ->with('error_field', 'rut')
                ->with('error', 'El RUN ingresado no es válido (verifique los dígitos y el dígito verificador).');
        }

        $formattedRut = RutValidator::format($data['rut']);
        if (User::where('rut', $formattedRut)->exists()) {
            return back()
                ->withInput()
                ->with('open_modal', 'modal-nuevo-usuario')
                ->with('error_field', 'rut')
                ->with('error', 'Ya existe un funcionario registrado con ese RUN.');
        }

        $rolSeleccionado = Role::findOrFail((int) $data['id_rol']);
        $esQuimico = $rolSeleccionado->codigo_rol === 'quimico_farmaceutico';

        session()->forget('open_modal');

        // Asignación automática de credenciales iniciales simples para primer ingreso:
        // Contraseña temporal: "farmacia123" | PIN Cambio Rápido: "1234" | PIN Q.F.: "1234"
        $passwordPlain = ! empty($data['password']) ? $data['password'] : User::DEFAULT_TEMP_PASSWORD;
        $pinAccesoPlain = ! empty($data['pin_acceso']) ? $data['pin_acceso'] : User::DEFAULT_TEMP_PIN;
        $pinQfPlain = $esQuimico ? (! empty($data['pin_qf']) ? $data['pin_qf'] : User::DEFAULT_TEMP_PIN) : null;
        $accesoRapido = isset($data['acceso_rapido']) ? (bool) $data['acceso_rapido'] : false;

        $nuevo = User::create([
            'rut' => $formattedRut,
            'nombre_completo' => trim($data['nombre_completo']),
            'email' => strtolower(trim($data['email'])),
            'id_rol' => (int) $data['id_rol'],
            'password_hash' => Hash::make($passwordPlain),
            'pin_qf' => $pinQfPlain ? Hash::make($pinQfPlain) : null,
            'acceso_rapido' => $accesoRapido,
            'pin_acceso' => Hash::make($pinAccesoPlain),
            'activo' => true,
        ]);

        $this->auditLogService->recordSecurityEvent('CREACION_USUARIO_RBAC', [
            'nuevo_usuario_rut' => $nuevo->rut,
            'nombre' => $nuevo->nombre_completo,
            'id_rol' => $nuevo->id_rol,
            'acceso_rapido' => $nuevo->acceso_rapido,
            'clave_inicial_temporal' => true,
        ], $request->user());

        $credencialesInfo = 'Clave temporal: '.User::DEFAULT_TEMP_PASSWORD.' | PIN turno: '.User::DEFAULT_TEMP_PIN
            .($esQuimico ? ' | PIN Q.F. inicial: '.User::DEFAULT_TEMP_PIN : '');

        return redirect()->route('usuarios.index')
            ->with('success', "Usuario '{$nuevo->nombre_completo}' creado con éxito ({$credencialesInfo}). Al ingresar por primera vez deberá actualizar su contraseña.");
    }

    public function update(Request $request, int $idUsuario)
    {
        $usuario = User::findOrFail($idUsuario);
        session()->flash('open_modal', 'modal-editar-usuario');
        session()->flash('edit_user_id', $usuario->id_usuario);

        $request->merge([
            'email' => strtolower(trim((string) $request->input('email', ''))),
            'nombre_completo' => (string) preg_replace('/\s+/u', ' ', trim((string) $request->input('nombre_completo', ''))),
        ]);

        $data = $request->validate([
            'rut' => ['required', 'string', 'min:8', 'max:12'],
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
            return back()
                ->withInput()
                ->with('open_modal', 'modal-editar-usuario')
                ->with('edit_user_id', $usuario->id_usuario)
                ->with('error_field', 'rut')
                ->with('error', 'El RUN ingresado no es válido (verifique los dígitos y el dígito verificador).');
        }

        $formattedRut = RutValidator::format($data['rut']);
        if (User::where('rut', $formattedRut)->where('id_usuario', '!=', $usuario->id_usuario)->exists()) {
            return back()
                ->withInput()
                ->with('open_modal', 'modal-editar-usuario')
                ->with('edit_user_id', $usuario->id_usuario)
                ->with('error_field', 'rut')
                ->with('error', 'Ya existe otro funcionario registrado con ese RUN.');
        }

        if ($usuario->id_usuario === $request->user()?->id_usuario && ! (bool) $data['activo']) {
            return back()
                ->withInput()
                ->with('open_modal', 'modal-editar-usuario')
                ->with('edit_user_id', $usuario->id_usuario)
                ->with('error_field', 'activo')
                ->with('error', 'No puede deshabilitar su propia cuenta de administrador en uso.');
        }

        if ($usuario->id_usuario === $request->user()?->id_usuario && (int) $data['id_rol'] !== (int) $usuario->id_rol) {
            return back()
                ->withInput()
                ->with('open_modal', 'modal-editar-usuario')
                ->with('edit_user_id', $usuario->id_usuario)
                ->with('error_field', 'id_rol')
                ->with('error', 'Por seguridad operacional, no puede modificar el rol de su propia cuenta de Administrador en sesión.');
        }

        $rolSeleccionado = Role::findOrFail((int) $data['id_rol']);
        $esQuimico = $rolSeleccionado->codigo_rol === 'quimico_farmaceutico';

        if ($esQuimico && empty($data['pin_qf']) && empty($usuario->pin_qf)) {
            return back()
                ->withInput()
                ->with('open_modal', 'modal-editar-usuario')
                ->with('edit_user_id', $usuario->id_usuario)
                ->with('error_field', 'pin_qf')
                ->with('error', 'Debe asignar un PIN de autorización inicial para el perfil de Químico Farmacéutico.');
        }

        // Segregación de Funciones (SoD): Si el Q.F. ya tiene un PIN criptográfico activo, el Administrador no puede sobrescribirlo para evitar suplantación de firma sanitaria
        if ($esQuimico && ! empty($usuario->pin_qf) && ! empty($data['pin_qf']) && $request->user()?->id_usuario !== $usuario->id_usuario) {
            $this->auditLogService->recordSecurityEvent('BLOQUEO_SOD_MODIFICACION_PIN_QF', [
                'qf_afectado' => $usuario->rut,
                'nombre_qf' => $usuario->nombre_completo,
                'detalle' => 'Intento bloqueado: El Administrador no puede sobrescribir el PIN sanitario activo de un Q.F.',
            ], $request->user());

            return back()
                ->withInput()
                ->with('open_modal', 'modal-editar-usuario')
                ->with('edit_user_id', $usuario->id_usuario)
                ->with('error_field', 'pin_qf')
                ->with('error', 'Por segregación de funciones (SoD) y validez de firma sanitaria ISP, el Administrador no puede sobrescribir el PIN criptográfico activo de un Químico Farmacéutico. El profesional debe actualizarlo desde su propio perfil.');
        }

        session()->forget(['open_modal', 'edit_user_id']);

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

    /**
     * Contingencia Administrativa: Restablece la contraseña de un funcionario a la clave
     * temporal inicial ('farmacia123') para que el sistema le exija definir una nueva clave
     * secreta apenas inicie sesión (sin alterar el PIN sanitario Q.F. por Separación de Funciones).
     */
    public function resetTemporaryPassword(Request $request, int $idUsuario)
    {
        $usuario = User::with('rol')->findOrFail($idUsuario);

        if ((int) $usuario->id_usuario === (int) $request->user()?->id_usuario) {
            return back()->with('error', 'Para cambiar su propia contraseña actual utilice la sección Mi Perfil.');
        }

        $usuario->update([
            'password_hash' => Hash::make(User::DEFAULT_TEMP_PASSWORD),
            'solicitud_clave_at' => null,
            'motivo_solicitud_clave' => null,
        ]);

        if (! empty($usuario->email)) {
            DB::table('password_reset_tokens')
                ->whereRaw('LOWER(email) = ?', [strtolower($usuario->email)])
                ->delete();
        }
        DB::table('sessions')->where('user_id', $usuario->id_usuario)->delete();

        $this->auditLogService->recordSecurityEvent('RESTABLECIMIENTO_CLAVE_POR_ADMIN', [
            'usuario_afectado' => $usuario->rut,
            'nombre' => $usuario->nombre_completo,
            'rol' => $usuario->role,
            'detalle' => 'Clave restablecida a temporal obligando cambio en próximo inicio de sesión',
        ], $request->user());

        return redirect()->route('usuarios.index')
            ->with('success', "Solicitud aprobada: La contraseña de '{$usuario->nombre_completo}' quedó restablecida temporalmente a '".User::DEFAULT_TEMP_PASSWORD."'. Al iniciar sesión deberá definir su nueva clave secreta.");
    }

    public function dismissPasswordRequest(Request $request, int $idUsuario)
    {
        $usuario = User::findOrFail($idUsuario);
        $usuario->update([
            'solicitud_clave_at' => null,
            'motivo_solicitud_clave' => null,
        ]);

        return redirect()->route('usuarios.index')
            ->with('success', "Solicitud de recuperación de '{$usuario->nombre_completo}' descartada.");
    }

    public function updateRole(Request $request, int $idUsuario)
    {
        $data = $request->validate([
            'id_rol' => ['required', 'integer', 'min:1', 'max:2147483647', 'exists:roles,id_rol'],
            'activo' => ['required', 'boolean'],
        ]);

        $usuario = User::findOrFail($idUsuario);

        if ($usuario->id_usuario === $request->user()?->id_usuario && (int) $data['id_rol'] !== (int) $usuario->id_rol) {
            return back()->with('error', 'Por seguridad operacional, no puede degradar ni cambiar su propio rol de Administrador.');
        }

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
        $eventoNombre = $this->auditLogService->getEventTitle($eventoCode).' ['.str_replace('_', ' ', $eventoCode).']';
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
        $subtitleStr = 'Establecimiento Farmacéutico FarmaNet Pro • '.$integridadStr.' • Emitido el '.now()->format('d/m/Y H:i:s');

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
                    count($generalRows).' evento(s)',
                    'Filtro: '.strtoupper($filters['categoria']),
                    '',
                    'Inicios Sesión: '.count($sesionesRows),
                    'Modificaciones: '.count($modificacionesRows),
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
                    count($sesionesRows).' evento(s) de acceso',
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
                    count($modificacionesRows).' modificación(es)',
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
        $filename = 'FarmaNetPro_Auditoria_Logs_'.now()->format('Ymd_His').'.xlsx';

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
        $filename = 'FarmaNetPro_Auditoria_Logs_'.now()->format('Ymd_His').'.csv';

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
                $safeRow = array_map(fn (string $cell) => $this->sanitizeCsvCell($cell), $this->buildLogExportRow($doc));
                fputcsv($out, $safeRow, ';');
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Previene inyección de fórmulas en hojas de cálculo (OWASP CSV Formula Injection)
     * neutralizando celdas que inicien con operadores ejecutables (=, +, -, @, Tab, CR).
     */
    private function sanitizeCsvCell(string $value): string
    {
        if ($value === '' || $value === '-') {
            return $value;
        }

        $firstChar = $value[0];
        if (in_array($firstChar, ['=', '+', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        if ($firstChar === '-' && ! is_numeric($value)) {
            return "'".$value;
        }

        return $value;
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
        $filename = 'FarmaNetPro_Auditoria_Logs_'.now()->format('Ymd_His').'.json';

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
