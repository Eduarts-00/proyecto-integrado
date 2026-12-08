<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditLogService;
use App\Services\RutValidator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * ============================================================================
 * CONTROLADOR DE AUTENTICACIÓN: AuthController
 * ============================================================================
 * Gestiona el ciclo de vida de la sesión de los funcionarios:
 * - BLOQUE 1 (showLogin): Renderiza el acceso institucional y la nómina de cambio rápido.
 * - BLOQUE 2 (login): Autenticación formal por RUN/Correo y Contraseña (Bcrypt).
 * - BLOQUE 3 (quickLogin): Cambio rápido de operador en terminal validado con PIN de 4 dígitos.
 * - BLOQUE 4 (validateMFA): Verificación de PIN criptográfico del Químico Farmacéutico.
 * - BLOQUE 5 (logout / redirectByRole): Cierre seguro de sesión y enrutamiento por cargo.
 */
class AuthController extends Controller
{
    /**
     * Hash Bcrypt señuelo para mantener tiempo constante ante usuarios inexistentes (NIST SP 800-63B).
     */
    private const DUMMY_BCRYPT_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    public function __construct(private readonly AuditLogService $auditLogService) {}

    public function showLogin(): View
    {
        $quickAccessUsers = User::with('rol')
            ->where('activo', true)
            ->where('acceso_rapido', true)
            ->orderBy('id_usuario', 'asc')
            ->get();

        $demoUsers = $quickAccessUsers->keyBy(fn (User $u) => $u->role);

        return view('auth.login', compact('demoUsers', 'quickAccessUsers'));
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'rut' => ['required', 'string', 'min:3', 'max:80'],
            'password' => ['required', 'string', 'min:4', 'max:64'],
        ]);

        $rawIdentifier = trim($credentials['rut']);
        $rutUpper = strtoupper($rawIdentifier);
        $formattedRut = RutValidator::format($rutUpper);
        $emailLower = strtolower($rawIdentifier);

        $user = User::with('rol')
            ->whereIn('rut', array_unique([$formattedRut, $rutUpper]))
            ->orWhereRaw('LOWER(email) = ?', [$emailLower])
            ->first();

        $passwordHash = $user?->password_hash ?: self::DUMMY_BCRYPT_HASH;
        $passwordValid = Hash::check($credentials['password'], $passwordHash);

        if (! $user || ! $user->activo || ! $passwordValid) {
            $this->auditLogService->recordSecurityEvent('LOGIN_FALLIDO', [
                'rut_intentado' => $credentials['rut'],
            ], $user);

            return back()->withErrors([
                'rut' => 'Credenciales institucionales inválidas o cuenta inactiva.',
            ])->onlyInput('rut');
        }

        if (Auth::check() && Auth::id() !== $user->getAuthIdentifier()) {
            $request->session()->invalidate();
        }

        if (Auth::check() && Auth::id() !== $user->getAuthIdentifier()) {
            $request->session()->invalidate();
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        $this->auditLogService->recordSecurityEvent('LOGIN_EXITOSO', [
            'rol' => $user->role,
        ], $user);

        return $this->redirectByRole($user)->with('ui_chime', 'login');
    }

    /**
     * Cambio Rápido de Operador / Turno validado con PIN de 4 dígitos.
     * Acepta tanto el ID del usuario designado por el Administrador como el código de rol.
     */
    public function quickLogin(Request $request, string $role): RedirectResponse
    {
        $data = $request->validate([
            'pin_acceso' => ['required', 'string', 'size:4', 'regex:/^[0-9]{4}$/'],
        ], [
            'pin_acceso.required' => 'Debe ingresar el PIN de 4 dígitos para cambiar de sesión.',
            'pin_acceso.size' => 'El PIN de cambio de sesión debe tener exactamente 4 dígitos.',
            'pin_acceso.regex' => 'El PIN de cambio de sesión solo debe contener 4 números.',
        ]);

        $query = User::with('rol')
            ->where('activo', true)
            ->where('acceso_rapido', true);

        if (ctype_digit($role)) {
            $user = $query->where('id_usuario', (int) $role)->first();
        } else {
            $user = $query->whereHas('rol', fn ($q) => $q->where('codigo_rol', $role))->first();
        }

        if (! $user) {
            return back()->with('error', 'El funcionario seleccionado no está designado en el panel de cambio rápido de sesión.');
        }

        $pinInput = $data['pin_acceso'];
        $pinValido = ($user->pin_acceso && Hash::check($pinInput, $user->pin_acceso))
            || ($user->pin_qf && Hash::check($pinInput, $user->pin_qf));

        if (! $pinValido) {
            $this->auditLogService->recordSecurityEvent('CAMBIO_SESION_PIN_INVALIDO', [
                'usuario_destino' => $user->nombre_completo,
                'rut_destino' => $user->rut,
                'rol_destino' => $user->role,
            ], Auth::user() ?? $user);

            if (! Auth::check()) {
                return back()->withErrors([
                    'rut' => "PIN de 4 dígitos incorrecto para acceder como {$user->nombre_completo}.",
                ]);
            }

            return back()->with('error', "PIN de 4 dígitos incorrecto para cambiar a la sesión de {$user->nombre_completo}.");
        }

        if (Auth::check() && Auth::id() !== $user->getAuthIdentifier()) {
            $request->session()->invalidate();
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        $this->auditLogService->recordSecurityEvent('CAMBIO_SESION_TURNO_PIN', [
            'rol' => $user->role,
            'usuario' => $user->nombre_completo,
            'rut' => $user->rut,
        ], $user);

        return $this->redirectByRole($user)
            ->with('ui_chime', 'login')
            ->with('success', "Sesión iniciada como {$user->nombre_completo} ({$user->role_label}).");
    }

    /**
     * Bloquea cualquier intento de cambiar de perfil/sesión escribiendo GET /login/demo/{id}
     * directamente en la barra de direcciones del navegador sin autenticación por PIN.
     */
    public function blockDirectDemoUrlNavigation(Request $request, string $role)
    {
        $currentUser = $request->user();

        if ($currentUser) {
            $this->auditLogService->recordSecurityEvent('BLOQUEO_IDOR_PERFIL_AJENO', [
                'usuario_autenticado' => $currentUser->nombre_completo,
                'id_autenticado' => $currentUser->id_usuario,
                'objetivo_url' => substr($role, 0, 50),
                'url_intentada' => $request->path(),
                'detalle' => 'Intento bloqueado de cambiar de sesión/perfil modificando directamente la URL GET /login/demo/...',
            ], $currentUser);

            if ($request->expectsJson()) {
                return response()->json([
                    'error' => 'Bloqueo de Seguridad Anti-IDOR: No es posible cambiar de perfil mediante manipulación directa de la URL.',
                ], 403);
            }

            return redirect()->route('perfil.index')
                ->with('error', 'Bloqueo de Seguridad Anti-IDOR: No está permitido cambiar de perfil o sesión mediante la URL. El intento fue registrado en la Bitácora de Auditoría.');
        }

        return redirect()->route('login')
            ->with('error', 'Para iniciar o cambiar de sesión debe autenticarse con sus credenciales o PIN de seguridad.');
    }

    public function validateMFA(Request $request)
    {
        $data = $request->validate([
            'pin_qf' => ['required', 'string', 'min:4', 'max:10'],
            'qf_user_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $qfCandidates = User::with('rol')
            ->whereHas('rol', fn ($q) => $q->where('codigo_rol', 'quimico_farmaceutico'))
            ->where('activo', true)
            ->when(! empty($data['qf_user_id']), fn ($q) => $q->where('id_usuario', (int) $data['qf_user_id']))
            ->get();

        $qf = $qfCandidates->first(fn (User $candidate) => $candidate->pin_qf && Hash::check($data['pin_qf'], $candidate->pin_qf));

        if (! $qf) {
            $this->auditLogService->recordSecurityEvent('MFA_PIN_QF_FALLIDO', [
                'intento' => 'PIN Q.F. rechazado',
            ], Auth::user());

            return response()->json(['valid' => false, 'message' => 'PIN criptográfico Q.F. inválido.'], 403);
        }

        return response()->json([
            'valid' => true,
            'qf_user_id' => $qf->id_usuario,
            'qf_nombre' => $qf->nombre_completo,
        ]);
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if ($user) {
            $this->auditLogService->recordSecurityEvent('CIERRE_SESION', [
                'rol' => $user->role,
            ], $user);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function redirectByRole(User $user): RedirectResponse
    {
        return match ($user->role) {
            'administrador' => redirect()->route('dashboard.index'),
            'quimico_farmaceutico' => redirect()->route('autorizaciones.index'),
            'bodeguero' => redirect()->route('inventario.index'),
            default => redirect()->route('pos.index'),
        };
    }
}
