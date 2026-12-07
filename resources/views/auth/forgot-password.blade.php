<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Centro de Recuperación de Cuenta — FarmaNet Pro</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        <script src="https://cdn.tailwindcss.com"></script>
    @endif
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        .font-mono-code { font-family: 'JetBrains Mono', monospace; }
        .otp-digit-box {
            width: 100%;
            min-width: 0;
            max-width: 3.1rem;
            padding: 0;
            box-sizing: border-box;
        }
    </style>
</head>
<body class="min-h-screen bg-[#F1F5F9] text-[#0F172A] flex flex-col justify-between py-8 px-4">

    @php
        $pasoActual = (int) ($step ?? 1);
        $tabRaw = (string) ($activeTab ?? 'email');
        $tabActiva = in_array($tabRaw, ['email', 'admin'], true) ? $tabRaw : 'email';
    @endphp

    <!-- Barra Superior Minimalista -->
    <div class="max-w-lg w-full mx-auto flex items-center justify-between mb-4">
        <div class="flex items-center gap-2.5">
            <div class="w-9 h-9 rounded-xl bg-[#0F172A] text-white font-extrabold text-sm flex items-center justify-center shadow-sm">
                Rx
            </div>
            <div>
                <div class="text-sm font-extrabold text-slate-900 leading-tight">FarmaNet Pro</div>
                <div class="text-[11px] text-slate-500">Centro de Seguridad de Cuentas</div>
            </div>
        </div>

        <a href="{{ route('login') }}"
           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-bold text-slate-700 shadow-2xs transition">
            &larr; Volver al Login
        </a>
    </div>

    <!-- Tarjeta Principal del Asistente en 3 Pasos -->
    <main class="max-w-lg w-full mx-auto my-auto">
        <div class="bg-white rounded-2xl border border-slate-200/90 shadow-xl overflow-hidden">

            <!-- Stepper Visual de Progreso (3 Pasos) -->
            <div class="bg-slate-900 text-white px-6 py-5">
                <div class="grid grid-cols-3 gap-2 relative">
                    @foreach([1 => 'Identificación', 2 => 'Verificación', 3 => 'Nueva Clave'] as $num => $lbl)
                        @php
                            $completado = $pasoActual > $num;
                            $activo = $pasoActual === $num;
                        @endphp
                        <div class="flex items-center gap-2">
                            <span class="w-6 h-6 rounded-full text-[11px] font-extrabold flex items-center justify-center shrink-0 transition
                                {{ $completado ? 'bg-emerald-500 text-slate-950' : ($activo ? 'bg-blue-500 text-white ring-4 ring-blue-500/25' : 'bg-slate-800 text-slate-400 border border-slate-700') }}">
                                {{ $completado ? '✓' : $num }}
                            </span>
                            <span class="text-xs font-bold truncate {{ $activo ? 'text-white' : ($completado ? 'text-emerald-300' : 'text-slate-400') }}">
                                {{ $lbl }}
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="p-6 sm:p-7">
                {{-- Alertas de estado o error --}}
                @if(session('status'))
                    <div class="mb-5 p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs font-semibold leading-relaxed">
                        ✅ {{ session('status') }}
                    </div>
                @endif

                @if($errors->any())
                    <div class="mb-5 p-3.5 rounded-xl bg-red-50 border border-red-200 text-red-800 text-xs font-semibold space-y-1">
                        @foreach($errors->all() as $err)
                            <div>✕ {{ $err }}</div>
                        @endforeach
                    </div>
                @endif

                {{-- ============================================================= --}}
                {{-- PASO 1: IDENTIFICACIÓN CRUZADA (RUT + CORREO INSTITUCIONAL)   --}}
                {{-- ============================================================= --}}
                @if($pasoActual === 1)
                    <div class="mb-5">
                        <h1 class="text-lg font-extrabold text-slate-900">Recuperar acceso a tu cuenta</h1>
                        <p class="text-xs text-slate-500 mt-1">
                            Confirma tu RUT profesional y tu correo institucional registrado para continuar con la verificación de identidad.
                        </p>
                    </div>

                    <form action="{{ route('password.identify') }}" method="POST" class="space-y-4">
                        @csrf
                        <div>
                            <label for="rec-rut" class="block text-xs font-bold text-slate-700 mb-1.5">RUT Profesional</label>
                            <input type="text"
                                   id="rec-rut"
                                   name="rut"
                                   value="{{ old('rut', request('id', '')) }}"
                                   required
                                   minlength="9"
                                   maxlength="12"
                                   autocomplete="off"
                                   placeholder="Ej: 12.345.678-5"
                                   class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-300 focus:border-[#1E40AF] focus:ring-2 focus:ring-blue-500/20 outline-none font-mono-code">
                        </div>

                        <div>
                            <label for="rec-email" class="block text-xs font-bold text-slate-700 mb-1.5">Correo Institucional Registrado</label>
                            <input type="email"
                                   id="rec-email"
                                   name="email"
                                   value="{{ old('email') }}"
                                   required
                                   maxlength="120"
                                   autocomplete="off"
                                   placeholder="nombre.apellido@farmanet.cl"
                                   class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-300 focus:border-[#1E40AF] focus:ring-2 focus:ring-blue-500/20 outline-none">
                        </div>

                        <button type="submit"
                                class="w-full py-2.5 px-4 rounded-xl bg-[#1E40AF] hover:bg-blue-900 text-white font-bold text-sm shadow-sm transition">
                            Continuar a Verificación &rarr;
                        </button>
                    </form>
                @endif

                {{-- ============================================================= --}}
                {{-- PASO 2: VERIFICACIÓN SEGURA (CÓDIGO OTP CORREO / ADMIN)       --}}
                {{-- ============================================================= --}}
                @if($pasoActual === 2 && $candidateUser)
                    <!-- Tarjeta Resumen del Funcionario Identificado -->
                    <div class="mb-5 p-3.5 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-full bg-[#1E40AF] text-white font-extrabold text-sm flex items-center justify-center uppercase shrink-0">
                                {{ mb_substr($candidateUser->nombre_completo, 0, 1) }}
                            </div>
                            <div class="min-w-0">
                                <div class="text-xs font-extrabold text-slate-900 truncate">{{ $candidateUser->nombre_completo }}</div>
                                <div class="text-[11px] text-slate-500 truncate">
                                    {{ $candidateUser->role_label }} • <span class="font-mono-code">{{ $candidateUser->rut }}</span>
                                </div>
                            </div>
                        </div>
                        <a href="{{ route('password.request', ['reiniciar' => 1]) }}"
                           class="text-[11px] font-bold text-slate-500 hover:text-[#1E40AF] shrink-0">
                            Cambiar
                        </a>
                    </div>

                    <!-- Selector de Método de Verificación (Solo canales fuera de banda o visados) -->
                    <div class="mb-5">
                        <label class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-400 mb-2">
                            Método de verificación de identidad
                        </label>
                        <div class="grid grid-cols-2 gap-1.5 p-1 rounded-xl bg-slate-100 border border-slate-200 text-xs font-bold">
                            <button type="button" data-rtab="email" onclick="switchRecoveryTab('email')"
                                    class="rtab-btn py-2.5 px-3 rounded-lg transition text-center">
                                ✉️ Código al Correo
                            </button>
                            <button type="button" data-rtab="admin" onclick="switchRecoveryTab('admin')"
                                    class="rtab-btn py-2.5 px-3 rounded-lg transition text-center">
                                🛡️ Solicitar a Admin
                            </button>
                        </div>
                    </div>

                    <!-- OPCIÓN A: Código OTP de 6 dígitos al Correo Institucional -->
                    <div id="rpanel-email" class="rpanel space-y-4">
                        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 flex flex-wrap items-center justify-between gap-2.5">
                            <div class="text-xs min-w-0">
                                <span class="text-slate-500 block text-[11px]">Correo institucional verificado:</span>
                                <strong class="font-mono-code text-slate-800 truncate block">{{ $maskedEmail }}</strong>
                            </div>
                            <form action="{{ route('password.email') }}" method="POST" class="shrink-0">
                                @csrf
                                <button type="submit"
                                        class="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold shadow-sm transition">
                                    {{ !empty($otpSent) ? 'Reenviar código' : 'Enviar código (6 dígitos)' }}
                                </button>
                            </form>
                        </div>

                        <form id="form-verify-otp" action="{{ route('password.verify_code') }}" method="POST" class="space-y-4">
                            @csrf
                            <input type="hidden" id="otp-hidden-full" name="codigo_otp" value="">

                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-2.5 text-center">
                                    Ingresa el código de 6 dígitos enviado a tu correo
                                </label>
                                <div class="grid grid-cols-6 gap-2 sm:gap-2.5 max-w-[336px] mx-auto py-1">
                                    @for($i = 0; $i < 6; $i++)
                                        <input type="text"
                                               inputmode="numeric"
                                               pattern="[0-9]*"
                                               size="1"
                                               maxlength="1"
                                               data-otp-box="{{ $i }}"
                                               autocomplete="one-time-code"
                                               aria-label="Dígito {{ $i + 1 }} del código"
                                               class="otp-digit-box w-full min-w-0 h-12 sm:h-14 rounded-xl border-2 border-slate-300 bg-white focus:border-[#1E40AF] focus:ring-4 focus:ring-blue-500/15 text-center font-mono-code text-xl font-extrabold text-slate-900 outline-none transition">
                                    @endfor
                                </div>
                                <p class="text-[11px] text-slate-400 text-center mt-2">
                                    Vigencia de 15 minutos • Máximo 5 intentos antes de anularse
                                </p>
                            </div>

                            <button type="submit"
                                    class="w-full py-2.5 px-4 rounded-xl bg-[#1E40AF] hover:bg-blue-900 text-white font-bold text-sm shadow-sm transition">
                                Validar Código y Continuar &rarr;
                            </button>
                        </form>

                        <div class="pt-2 border-t border-slate-100 text-center">
                            <button type="button" onclick="switchRecoveryTab('admin')"
                                    class="text-xs font-semibold text-slate-500 hover:text-[#1E40AF] transition">
                                ¿Sin acceso a tu correo en este turno? <span class="underline font-bold">Solicitar autorización a Administración</span>
                            </button>
                        </div>
                    </div>

                    <!-- OPCIÓN B: Solicitud Formal al Administrador General -->
                    <div id="rpanel-admin" class="rpanel hidden space-y-4">
                        @if($candidateUser->solicitud_clave_at || session('admin_ticket_sent'))
                            <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs space-y-1.5">
                                <div class="font-extrabold text-sm text-emerald-800">✓ Solicitud Activa en Bandeja de Administración</div>
                                <p class="leading-relaxed">
                                    Administración General ya tiene una alerta activa en su barra superior para autorizar tu acceso. Una vez aprobada, podrás ingresar con la credencial temporal de un solo uso y el sistema te exigirá definir tu nueva contraseña personal.
                                </p>
                            </div>
                        @else
                            <p class="text-xs text-slate-600 leading-relaxed">
                                Si no puedes acceder a tu bandeja de correo institucional desde el mesón, envía una solicitud auditada para que <strong>Administración General</strong> verifique tu identidad y habilite una clave temporal con cambio obligatorio.
                            </p>

                            <form action="{{ route('password.request_admin') }}" method="POST" class="space-y-3.5">
                                @csrf
                                <div>
                                    <label for="motivo-admin" class="block text-xs font-bold text-slate-700 mb-1.5">Motivo de la solicitud</label>
                                    <select id="motivo-admin" name="motivo_solicitud"
                                            class="w-full px-3.5 py-2.5 text-xs font-semibold rounded-xl border border-slate-300 bg-white text-slate-800 outline-none focus:border-[#1E40AF]">
                                        <option value="Olvido de contraseña sin acceso a correo en turno">Olvidé mi contraseña y no tengo acceso a mi correo en turno</option>
                                        <option value="Bloqueo de acceso en terminal de farmacia">Bloqueo de acceso en terminal de farmacia</option>
                                        <option value="Reasignación de credencial solicitada por funcionario">Solicito reasignación presencial de credencial</option>
                                    </select>
                                </div>

                                <button type="submit"
                                        class="w-full py-2.5 px-4 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-sm shadow-sm transition">
                                    Enviar Solicitud a Administración
                                </button>
                            </form>
                        @endif
                    </div>

                    <div class="mt-5 pt-3.5 border-t border-slate-100 flex items-start gap-2 text-[11px] text-slate-400 leading-relaxed">
                        <span class="shrink-0 mt-0.5">🔒</span>
                        <span>Por política de seguridad, el PIN de 4 dígitos de cambio rápido en mesón no permite modificar ni restablecer contraseñas.</span>
                    </div>
                @endif

                {{-- ============================================================= --}}
                {{-- PASO 3: CREAR NUEVA CONTRASEÑA PERSONAL CON MEDIDOR DE FUERZA --}}
                {{-- ============================================================= --}}
                @if($pasoActual === 3 && $candidateUser)
                    <div class="mb-4 p-3 rounded-xl bg-emerald-50 border border-emerald-200 flex items-center justify-between text-xs text-emerald-900">
                        <span>✓ Identidad verificada: <strong>{{ $candidateUser->nombre_completo }}</strong></span>
                        <span class="font-mono-code text-[11px] text-emerald-700">{{ $candidateUser->rut }}</span>
                    </div>

                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <h1 class="text-lg font-extrabold text-slate-900">Crea tu nueva contraseña</h1>
                            <p class="text-xs text-slate-500">Tu clave anterior y sesiones abiertas quedarán invalidadas.</p>
                        </div>
                        <button type="button" id="btn-wiz-eye" onclick="toggleWizardPassEye()"
                                class="text-xs font-bold text-[#1E40AF] hover:underline shrink-0">
                            Mostrar
                        </button>
                    </div>

                    <form action="{{ route('password.update') }}" method="POST" class="space-y-4">
                        @csrf
                        <div>
                            <label for="wiz-pass" class="block text-xs font-bold text-slate-700 mb-1.5">Nueva Contraseña</label>
                            <input type="password"
                                   id="wiz-pass"
                                   name="password"
                                   required
                                   minlength="8"
                                   maxlength="32"
                                   oninput="evaluateWizardStrength()"
                                   placeholder="Mínimo 8 caracteres, 1 mayúscula y 1 número"
                                   class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-300 focus:border-[#1E40AF] focus:ring-2 focus:ring-blue-500/20 outline-none">

                            <!-- Medidor Visual de Fortaleza -->
                            <div class="mt-2">
                                <div class="grid grid-cols-4 gap-1.5 h-1.5">
                                    <div id="str-bar-1" class="rounded-full bg-slate-200 transition-all"></div>
                                    <div id="str-bar-2" class="rounded-full bg-slate-200 transition-all"></div>
                                    <div id="str-bar-3" class="rounded-full bg-slate-200 transition-all"></div>
                                    <div id="str-bar-4" class="rounded-full bg-slate-200 transition-all"></div>
                                </div>
                                <div id="str-label" class="text-[11px] font-semibold text-slate-400 mt-1">Nivel de seguridad: Pendiente</div>
                            </div>
                        </div>

                        <div>
                            <label for="wiz-pass-confirm" class="block text-xs font-bold text-slate-700 mb-1.5">Confirmar Nueva Contraseña</label>
                            <input type="password"
                                   id="wiz-pass-confirm"
                                   name="password_confirmation"
                                   required
                                   minlength="8"
                                   maxlength="32"
                                   oninput="evaluateWizardStrength()"
                                   placeholder="Repite exactamente tu nueva contraseña"
                                   class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-300 focus:border-[#1E40AF] focus:ring-2 focus:ring-blue-500/20 outline-none">
                        </div>

                        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-1.5">
                            <div id="wz-r1" class="flex items-center gap-2 text-slate-500"><span class="wz-ic font-mono-code font-bold">•</span><span>Entre 8 y 32 caracteres</span></div>
                            <div id="wz-r2" class="flex items-center gap-2 text-slate-500"><span class="wz-ic font-mono-code font-bold">•</span><span>Al menos una letra mayúscula (A-Z)</span></div>
                            <div id="wz-r3" class="flex items-center gap-2 text-slate-500"><span class="wz-ic font-mono-code font-bold">•</span><span>Al menos un número (0-9)</span></div>
                            <div id="wz-r4" class="flex items-center gap-2 text-slate-500"><span class="wz-ic font-mono-code font-bold">•</span><span>Coincide con la confirmación y no es clave temporal</span></div>
                        </div>

                        <button type="submit"
                                class="w-full py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-sm shadow-sm transition">
                            Guardar y Activar Nueva Contraseña
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </main>

    <footer class="max-w-lg w-full mx-auto text-center text-[11px] text-slate-400 mt-4">
        FarmaNet Pro © 2026 • Auditoría Criptográfica SHA-256
    </footer>

    <script>
        // Formateador en vivo del campo RUT en Paso 1
        document.getElementById('rec-rut')?.addEventListener('input', function () {
            let raw = String(this.value || '').toUpperCase().replace(/[^0-9K]/g, '');
            if (!raw) { this.value = ''; return; }
            const endsK = raw.endsWith('K') && raw.length >= 2;
            const digits = raw.replace(/K/g, '');
            raw = endsK ? (digits.slice(0, 8) + 'K') : digits.slice(0, 9);
            if (raw.length <= 1) { this.value = raw; return; }
            this.value = raw.slice(0, -1).replace(/\B(?=(\d{3})+(?!\d))/g, '.') + '-' + raw.slice(-1);
        });

        // Pestañas del Paso 2
        function switchRecoveryTab(tab) {
            document.querySelectorAll('.rpanel').forEach(p => p.classList.add('hidden'));
            document.getElementById('rpanel-' + tab)?.classList.remove('hidden');
            document.querySelectorAll('.rtab-btn').forEach(b => {
                const active = b.dataset.rtab === tab;
                b.className = 'rtab-btn py-2.5 px-3 rounded-lg transition text-center ' +
                    (active ? 'bg-white text-[#1E40AF] shadow-2xs' : 'text-slate-600 hover:text-slate-900');
            });
            if (tab === 'email') document.querySelector('[data-otp-box="0"]')?.focus();
        }

        // Inicializar casillas de dígitos individuales con auto-avance y soporte de pegado
        function bindSegmentedDigits(boxSelector, hiddenId, formId) {
            const boxes = [...document.querySelectorAll(boxSelector)];
            const hidden = document.getElementById(hiddenId);
            const form = document.getElementById(formId);
            if (!boxes.length || !hidden) return;

            const syncHidden = () => {
                hidden.value = boxes.map(b => b.value.replace(/[^0-9]/g, '')).join('');
            };

            boxes.forEach((box, idx) => {
                box.addEventListener('input', (e) => {
                    const digit = box.value.replace(/[^0-9]/g, '').slice(-1);
                    box.value = digit;
                    syncHidden();
                    if (digit && boxes[idx + 1]) {
                        boxes[idx + 1].focus();
                    }
                });

                box.addEventListener('keydown', (e) => {
                    if (e.key === 'Backspace' && !box.value && boxes[idx - 1]) {
                        boxes[idx - 1].focus();
                    }
                });

                box.addEventListener('paste', (e) => {
                    e.preventDefault();
                    const pasted = (e.clipboardData?.getData('text') || '').replace(/[^0-9]/g, '').slice(0, boxes.length);
                    [...pasted].forEach((ch, i) => { if (boxes[i]) boxes[i].value = ch; });
                    syncHidden();
                    const nextIdx = Math.min(pasted.length, boxes.length - 1);
                    boxes[nextIdx]?.focus();
                });
            });

            form?.addEventListener('submit', syncHidden);
        }

        function toggleWizardPassEye() {
            const p1 = document.getElementById('wiz-pass');
            const p2 = document.getElementById('wiz-pass-confirm');
            const btn = document.getElementById('btn-wiz-eye');
            if (!p1 || !p2) return;
            const show = p1.type === 'password';
            p1.type = show ? 'text' : 'password';
            p2.type = show ? 'text' : 'password';
            if (btn) btn.textContent = show ? 'Ocultar' : 'Mostrar';
        }

        function evaluateWizardStrength() {
            const p = document.getElementById('wiz-pass')?.value || '';
            const c = document.getElementById('wiz-pass-confirm')?.value || '';

            const r1 = p.length >= 8 && p.length <= 32;
            const r2 = /[A-Z]/.test(p);
            const r3 = /[0-9]/.test(p);
            const r4 = r1 && p === c && p.toLowerCase() !== 'farmacia123';

            [['wz-r1', r1], ['wz-r2', r2], ['wz-r3', r3], ['wz-r4', r4]].forEach(([id, ok]) => {
                const el = document.getElementById(id);
                if (!el) return;
                el.className = 'flex items-center gap-2 ' + (ok ? 'text-emerald-700 font-bold' : 'text-slate-500');
                const ic = el.querySelector('.wz-ic');
                if (ic) ic.textContent = ok ? '✓' : '•';
            });

            let score = 0;
            if (r1) score++;
            if (r2) score++;
            if (r3) score++;
            if (p.length >= 11 || /[^A-Za-z0-9]/.test(p)) score++;

            const colors = ['bg-slate-200', 'bg-red-500', 'bg-amber-500', 'bg-blue-600', 'bg-emerald-500'];
            const labels = ['Pendiente', 'Débil', 'Aceptable', 'Fuerte', 'Óptima'];
            for (let i = 1; i <= 4; i++) {
                const bar = document.getElementById('str-bar-' + i);
                if (bar) bar.className = 'rounded-full transition-all ' + (i <= score ? colors[score] : 'bg-slate-200');
            }
            const lbl = document.getElementById('str-label');
            if (lbl) lbl.textContent = 'Nivel de seguridad: ' + labels[score];
        }

        document.addEventListener('DOMContentLoaded', () => {
            if ({{ $pasoActual }} === 2) {
                switchRecoveryTab(@json($tabActiva));
                bindSegmentedDigits('.otp-digit-box', 'otp-hidden-full', 'form-verify-otp');
            }
        });
    </script>
</body>
</html>
