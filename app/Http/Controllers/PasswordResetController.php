<?php

namespace App\Http\Controllers;

use App\Mail\PasswordResetMail;
use App\Mail\ReceiptMail;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\RutValidator;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * ============================================================================
 * CENTRO DE RECUPERACIÓN DE ACCESO EN 3 PASOS: PasswordResetController
 * ============================================================================
 * Asistente progresivo de ciberseguridad para recuperación de credenciales (NIST SP 800-63B):
 * - PASO 1 (identifyAccount): Validación cruzada de RUN Profesional + Correo Institucional.
 * - PASO 2 (Verificación fuera de banda o visado administrativo; el PIN de 4 dígitos de cambio
 *   rápido de turno NUNCA permite sobrescribir la contraseña maestra):
 *   A) sendResetLink / verifyEmailCode: Código OTP de 6 dígitos enviado al correo institucional.
 *   B) requestAdminAssistance: Ticket formal de desbloqueo con alerta en vivo al Administrador.
 * - PASO 3 (resetPassword): Creación de nueva clave robusta, cierre de sesiones y auditoría SHA-256.
 */
class PasswordResetController extends Controller
{
    private const DUMMY_BCRYPT_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    public function __construct(private readonly AuditLogService $auditLogService) {}

    public function showForgotForm(Request $request): View
    {
        if ($request->boolean('reiniciar')) {
            $this->clearRecoverySession($request);
        }

        $verifiedUser = $this->resolveVerifiedUser($request);
        if ($verifiedUser) {
            return view('auth.forgot-password', [
                'step' => 3,
                'candidateUser' => $verifiedUser,
                'maskedEmail' => $this->maskEmail($verifiedUser->email),
                'smtpEnabled' => ReceiptMail::deliveryEnabled(),
            ]);
        }

        $candidateUser = $this->resolveCandidateUser($request);
        if ($candidateUser) {
            return view('auth.forgot-password', [
                'step' => 2,
                'candidateUser' => $candidateUser,
                'maskedEmail' => $this->maskEmail($candidateUser->email),
                'smtpEnabled' => ReceiptMail::deliveryEnabled(),
                'activeTab' => (string) session('recovery_tab', 'email'),
                'otpSent' => (bool) $request->session()->get('recovery_otp_sent', false),
            ]);
        }

        return view('auth.forgot-password', [
            'step' => 1,
            'candidateUser' => null,
            'maskedEmail' => '',
            'smtpEnabled' => ReceiptMail::deliveryEnabled(),
        ]);
    }

    /**
     * PASO 1: Valida que el RUN y el correo pertenezcan a la misma cuenta institucional activa.
     */
    public function identifyAccount(Request $request): RedirectResponse
    {
        $throttleKey = 'recovery-identify:'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()->withErrors([
                'rut' => "Demasiados intentos de validación. Espere {$seconds} segundos antes de reintentar.",
            ])->withInput();
        }

        $data = $request->validate([
            'rut' => ['required', 'string', 'min:8', 'max:14'],
            'email' => ['required', 'email', 'max:120'],
        ], [
            'rut.required' => 'Ingrese su RUT profesional.',
            'email.required' => 'Ingrese su correo institucional registrado.',
            'email.email' => 'Ingrese un correo electrónico con formato válido.',
        ]);

        $rutUpper = strtoupper(trim($data['rut']));
        $formattedRut = RutValidator::format($rutUpper);
        $emailLower = strtolower(trim($data['email']));

        $user = User::with('rol')
            ->where('activo', true)
            ->whereIn('rut', array_unique([$formattedRut, $rutUpper]))
            ->whereRaw('LOWER(email) = ?', [$emailLower])
            ->first();

        if (! $user) {
            Hash::check('constant-time-guard', self::DUMMY_BCRYPT_HASH);
            RateLimiter::hit($throttleKey, 300);

            $this->auditLogService->recordSecurityEvent('INTENTO_RECUPERACION_CUENTA_INVALIDA', [
                'rut_ingresado' => Str::limit($formattedRut, 16),
                'email_ingresado' => Str::limit($emailLower, 60),
                'motivo' => 'Combinación RUT/correo no coincide o cuenta inactiva',
            ]);

            return back()
                ->withInput()
                ->withErrors(['rut' => 'No fue posible validar esa combinación de RUT y correo institucional en una cuenta activa.']);
        }

        RateLimiter::clear($throttleKey);
        $this->clearRecoverySession($request);

        $request->session()->put([
            'recovery_candidate_id' => $user->id_usuario,
            'recovery_started_at' => now()->timestamp,
            'recovery_otp_sent' => false,
        ]);

        return redirect()->route('password.request');
    }

    /**
     * PASO 2A (Envío): Despacha un código OTP de 6 dígitos (y enlace de respaldo) al correo registrado.
     */
    public function sendResetLink(Request $request): RedirectResponse
    {
        $user = $this->resolveCandidateUser($request);

        // Soporte directo si se invoca enviando identificador (RUT o correo)
        if (! $user && $request->filled('identificador')) {
            $raw = trim((string) $request->input('identificador'));
            $rutUpper = strtoupper($raw);
            $formattedRut = RutValidator::format($rutUpper);
            $emailLower = strtolower($raw);

            $user = User::with('rol')
                ->where('activo', true)
                ->where(function ($q) use ($formattedRut, $rutUpper, $emailLower) {
                    $q->whereIn('rut', array_unique([$formattedRut, $rutUpper]))
                        ->orWhereRaw('LOWER(email) = ?', [$emailLower]);
                })
                ->first();

            if (! $user) {
                Hash::check('constant-time-guard', self::DUMMY_BCRYPT_HASH);

                return back()->with('status', 'Si los datos corresponden a una cuenta activa, se ha enviado el código de seguridad a su correo registrado.');
            }

            $request->session()->put([
                'recovery_candidate_id' => $user->id_usuario,
                'recovery_started_at' => now()->timestamp,
            ]);
        }

        if (! $user || empty($user->email)) {
            return redirect()->route('password.request')
                ->withErrors(['rut' => 'Identifique primero su cuenta institucional.']);
        }

        $targetEmail = strtolower(trim($user->email));
        $existing = DB::table('password_reset_tokens')->whereRaw('LOWER(email) = ?', [$targetEmail])->first();
        if ($existing && $existing->created_at && Carbon::parse($existing->created_at)->diffInSeconds(now()) < 45) {
            $request->session()->put('recovery_otp_sent', true);

            return back()
                ->with('recovery_tab', 'email')
                ->with('status', 'Ya enviamos un código recientemente. Revisa tu bandeja o espera 45 segundos para reenviar.');
        }

        $otpCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $urlToken = Str::random(64);
        $compositeHash = Hash::make($otpCode).'|'.Hash::make($urlToken);

        DB::table('password_reset_tokens')->whereRaw('LOWER(email) = ?', [$targetEmail])->delete();
        DB::table('password_reset_tokens')->insert([
            'email' => $targetEmail,
            'token' => $compositeHash,
            'created_at' => now(),
        ]);

        $resetUrl = route('password.reset', ['token' => $urlToken, 'email' => $targetEmail]);

        try {
            Mail::to($targetEmail)->send(new PasswordResetMail(
                user: $user,
                otpCode: $otpCode,
                resetUrl: $resetUrl,
                expireMinutes: 15,
                ipSolicitante: (string) ($request->ip() ?? '127.0.0.1')
            ));
        } catch (TransportExceptionInterface) {
            return back()
                ->with('recovery_tab', 'email')
                ->withErrors(['codigo_otp' => 'No se pudo conectar con el servidor de correo institucional. Solicite el restablecimiento asistido a Administración General.']);
        }

        RateLimiter::clear('recovery-otp:'.$user->id_usuario.':'.$request->ip());
        $request->session()->put('recovery_otp_sent', true);

        $this->auditLogService->recordSecurityEvent('SOLICITUD_RECUPERACION_CLAVE', [
            'usuario' => $user->nombre_completo,
            'rut' => $user->rut,
            'metodo' => 'Código OTP 6 dígitos al correo',
        ], $user);

        return back()
            ->with('recovery_tab', 'email')
            ->with('status', 'Código de verificación de 6 dígitos enviado a '.$this->maskEmail($targetEmail).' (válido por 15 minutos).');
    }

    /**
     * PASO 2B (Verificación): Valida el código OTP de 6 dígitos enviado al correo.
     */
    public function verifyEmailCode(Request $request): RedirectResponse
    {
        $user = $this->resolveCandidateUser($request);
        if (! $user) {
            return redirect()->route('password.request')
                ->withErrors(['rut' => 'La sesión de recuperación expiró. Identifíquese nuevamente.']);
        }

        $emailLower = strtolower(trim($user->email));
        $throttleKey = 'recovery-otp:'.$user->id_usuario.':'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            DB::table('password_reset_tokens')->whereRaw('LOWER(email) = ?', [$emailLower])->delete();
            $request->session()->put('recovery_otp_sent', false);

            return back()
                ->with('recovery_tab', 'email')
                ->withErrors(['codigo_otp' => 'Código invalidado tras superar 5 intentos fallidos. Solicite un nuevo código al correo o envíe una solicitud a Administración.']);
        }

        $data = $request->validate([
            'codigo_otp' => ['required', 'string', 'size:6', 'regex:/^[0-9]{6}$/'],
        ], [
            'codigo_otp.required' => 'Ingrese los 6 dígitos del código recibido.',
            'codigo_otp.size' => 'El código de verificación debe tener 6 dígitos.',
            'codigo_otp.regex' => 'El código solo debe contener números.',
        ]);

        $record = DB::table('password_reset_tokens')->whereRaw('LOWER(email) = ?', [$emailLower])->first();

        $expired = ! $record || ! $record->created_at || Carbon::parse($record->created_at)->addMinutes(15)->isPast();
        $otpHash = $record ? explode('|', (string) $record->token)[0] : '';
        $valid = ! $expired && $otpHash !== '' && Hash::check($data['codigo_otp'], $otpHash);

        if (! $valid) {
            RateLimiter::hit($throttleKey, 900);
            $attempts = RateLimiter::attempts($throttleKey);

            if ($attempts >= 5) {
                DB::table('password_reset_tokens')->whereRaw('LOWER(email) = ?', [$emailLower])->delete();
                $request->session()->put('recovery_otp_sent', false);

                $this->auditLogService->recordSecurityEvent('RECUPERACION_CLAVE_BLOQUEADA_INTENTOS', [
                    'usuario' => $user->nombre_completo,
                    'rut' => $user->rut,
                    'metodo' => 'Código OTP 6 dígitos (invalidado tras 5 fallos)',
                ], $user);

                return back()
                    ->with('recovery_tab', 'email')
                    ->withErrors(['codigo_otp' => 'Por seguridad, el código fue anulado tras 5 intentos fallidos. Solicite un código nuevo o pida autorización a Administración.']);
            }

            $restantes = max(1, 5 - $attempts);
            $this->auditLogService->recordSecurityEvent('RESTABLECIMIENTO_CLAVE_TOKEN_INVALIDO', [
                'usuario' => $user->nombre_completo,
                'rut' => $user->rut,
                'motivo' => $expired ? 'Código OTP expirado o no generado' : "Código OTP incorrecto (restan {$restantes} intentos)",
            ], $user);

            return back()
                ->with('recovery_tab', 'email')
                ->withErrors(['codigo_otp' => $record
                    ? "El código de 6 dígitos es incorrecto o expiró (intentos restantes: {$restantes})."
                    : 'Primero presione "Enviar código" para recibir su clave de 6 dígitos en el correo.',
                ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->migrate(true);
        $request->session()->put([
            'recovery_verified_id' => $user->id_usuario,
            'recovery_verified_until' => now()->addMinutes(15)->timestamp,
        ]);

        return redirect()->route('password.request');
    }

    /**
     * PASO 2C: Registra una solicitud formal de restablecimiento que notifica en vivo al Administrador.
     */
    public function requestAdminAssistance(Request $request): RedirectResponse
    {
        $user = $this->resolveCandidateUser($request);
        if (! $user) {
            return redirect()->route('password.request')
                ->withErrors(['rut' => 'La sesión expiró. Ingrese nuevamente su RUT y correo institucional.']);
        }

        $data = $request->validate([
            'motivo_solicitud' => ['nullable', 'string', 'max:110'],
        ]);

        $motivo = trim((string) ($data['motivo_solicitud'] ?? '')) ?: 'Olvido de contraseña en inicio de turno';

        $user->update([
            'solicitud_clave_at' => now(),
            'motivo_solicitud_clave' => $motivo,
        ]);

        $this->auditLogService->recordSecurityEvent('SOLICITUD_DESBLOQUEO_ADMIN', [
            'usuario' => $user->nombre_completo,
            'rut' => $user->rut,
            'rol' => $user->role,
            'motivo' => $motivo,
        ], $user);

        return back()
            ->with('recovery_tab', 'admin')
            ->with('admin_ticket_sent', true)
            ->with('status', 'Solicitud enviada a Administración. El Administrador General ya cuenta con la notificación en su panel para autorizar tu acceso.');
    }

    public function showResetForm(Request $request, string $token): View
    {
        $email = strtolower(trim((string) $request->query('email', '')));

        return view('auth.reset-password', [
            'token' => $token,
            'email' => $email,
        ]);
    }

    /**
     * PASO 3: Guarda la nueva contraseña personal (vía asistente verificado o enlace de correo).
     */
    public function resetPassword(Request $request): RedirectResponse
    {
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
        ];

        $verifiedSessionUser = $this->resolveVerifiedUser($request);

        if (! $verifiedSessionUser) {
            $request->merge(['email' => strtolower(trim((string) $request->input('email', '')))]);
            $rules['token'] = ['required', 'string', 'min:32', 'max:128'];
            $rules['email'] = ['required', 'email', 'max:120'];
        }

        $data = $request->validate($rules, [
            'password.required' => 'Ingrese su nueva contraseña.',
            'password.min' => 'La nueva contraseña debe tener al menos 8 caracteres.',
            'password.max' => 'La nueva contraseña no puede exceder los 32 caracteres.',
            'password.regex' => 'La contraseña debe incluir al menos una letra mayúscula (A-Z) y un número (0-9).',
            'password.confirmed' => 'La confirmación de la contraseña no coincide.',
        ]);

        if (strtolower(trim($data['password'])) === strtolower(User::DEFAULT_TEMP_PASSWORD)) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['password' => 'Por seguridad, elija una contraseña personal distinta de la clave temporal inicial (farmacia123).']);
        }

        if ($verifiedSessionUser) {
            $user = $verifiedSessionUser;
            $emailLower = strtolower(trim($user->email));
        } else {
            $emailLower = $data['email'];
            $expireMinutes = (int) config('auth.passwords.users.expire', 60);

            $user = User::with('rol')
                ->where('activo', true)
                ->whereRaw('LOWER(email) = ?', [$emailLower])
                ->first();

            $tokenRecord = DB::table('password_reset_tokens')
                ->whereRaw('LOWER(email) = ?', [$emailLower])
                ->first();

            $isExpired = ! $tokenRecord
                || ! $tokenRecord->created_at
                || Carbon::parse($tokenRecord->created_at)->addMinutes($expireMinutes)->isPast();

            $storedParts = $tokenRecord ? explode('|', (string) $tokenRecord->token) : [];
            $urlHash = $storedParts[1] ?? ($storedParts[0] ?? '');
            $tokenMatches = $urlHash !== '' && Hash::check($data['token'], $urlHash);

            if (! $user || $isExpired || ! $tokenMatches) {
                $this->auditLogService->recordSecurityEvent('RESTABLECIMIENTO_CLAVE_TOKEN_INVALIDO', [
                    'email' => $emailLower,
                    'motivo' => $isExpired ? 'Enlace expirado o inexistente' : 'Firma de token inválida',
                ], $user);

                return back()
                    ->withInput($request->only('email'))
                    ->withErrors(['email' => 'El enlace de recuperación es inválido o ha expirado. Inicie una nueva verificación.']);
            }
        }

        $user->password_hash = Hash::make($data['password']);
        $user->solicitud_clave_at = null;
        $user->motivo_solicitud_clave = null;
        $user->setRememberToken(Str::random(60));
        $user->save();

        DB::table('password_reset_tokens')->whereRaw('LOWER(email) = ?', [$emailLower])->delete();
        DB::table('sessions')->where('user_id', $user->id_usuario)->delete();
        $this->clearRecoverySession($request);

        $this->auditLogService->recordSecurityEvent('RESTABLECIMIENTO_CLAVE_EXITOSO', [
            'usuario' => $user->nombre_completo,
            'rut' => $user->rut,
            'rol' => $user->role,
            'detalle' => 'Contraseña personal actualizada exitosamente tras verificación de identidad',
        ], $user);

        return redirect()->route('login')
            ->with('success', 'Tu contraseña ha sido actualizada correctamente. Ya puedes iniciar sesión.');
    }

    private function resolveCandidateUser(Request $request): ?User
    {
        $id = (int) $request->session()->get('recovery_candidate_id', 0);
        $startedAt = (int) $request->session()->get('recovery_started_at', 0);

        if ($id <= 0 || $startedAt <= 0 || (now()->timestamp - $startedAt) > 900) {
            return null;
        }

        return User::with('rol')->where('activo', true)->find($id);
    }

    private function resolveVerifiedUser(Request $request): ?User
    {
        $id = (int) $request->session()->get('recovery_verified_id', 0);
        $until = (int) $request->session()->get('recovery_verified_until', 0);

        if ($id <= 0 || $until <= now()->timestamp) {
            return null;
        }

        return User::with('rol')->where('activo', true)->find($id);
    }

    private function clearRecoverySession(Request $request): void
    {
        $request->session()->forget([
            'recovery_candidate_id',
            'recovery_started_at',
            'recovery_verified_id',
            'recovery_verified_until',
            'recovery_otp_sent',
        ]);
    }

    private function maskEmail(?string $email): string
    {
        $clean = trim((string) $email);
        if (! str_contains($clean, '@')) {
            return 'correo registrado';
        }

        [$local, $domain] = explode('@', $clean, 2);
        if (mb_strlen($local) <= 2) {
            return mb_substr($local, 0, 1).'•••@'.$domain;
        }

        return mb_substr($local, 0, 1).'••••'.mb_substr($local, -1).'@'.$domain;
    }
}
