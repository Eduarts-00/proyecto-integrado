<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión — FarmaNet Pro</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        <script src="https://cdn.tailwindcss.com"></script>
    @endif
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/farmanet-feedback.css') }}">
    <script src="{{ asset('js/farmanet-feedback.js') }}" defer></script>
    <script src="{{ asset('js/farmanet-pin.js') }}" defer></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        @keyframes shake-error {
            0%, 100% { transform: translateX(0); }
            20%, 60% { transform: translateX(-4px); }
            40%, 80% { transform: translateX(4px); }
        }
        .animate-shake { animation: shake-error 0.32s ease-in-out; }
    </style>
</head>
<body class="min-h-screen flex flex-col lg:flex-row bg-[#F8FAFC] text-[#0F172A]">

    <!-- Panel Izquierdo Institucional -->
    <div class="lg:w-7/12 bg-gradient-to-br from-[#0F172A] via-[#172554] to-[#1E40AF] text-white p-10 lg:p-16 flex flex-col justify-center items-center text-center relative overflow-hidden">
        <div class="max-w-lg z-10">
            <div class="w-16 h-16 rounded-2xl bg-blue-500/20 border border-blue-400/30 flex items-center justify-center mx-auto mb-6 text-2xl font-extrabold text-blue-200 shadow-lg">
                Rx
            </div>
            <h1 class="text-3xl lg:text-4xl font-extrabold tracking-tight mb-3">FarmaNet Pro</h1>
            <p class="text-blue-200/90 text-sm lg:text-base leading-relaxed mb-10">
                Sistema de Gestión Integral para Farmacia Privada. Dispensación en mostrador, control de inventario por vencimiento y registro sanitario ISP.
            </p>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-left">
                <div class="p-3.5 rounded-xl bg-white/5 border border-white/10 flex items-center gap-3">
                    <span class="text-lg">🔒</span>
                    <div>
                        <div class="text-xs font-bold text-white">Control por Perfil</div>
                        <div class="text-[11px] text-blue-200/70">Accesos según cargo clínico</div>
                    </div>
                </div>
                <div class="p-3.5 rounded-xl bg-white/5 border border-white/10 flex items-center gap-3">
                    <span class="text-lg">📋</span>
                    <div>
                        <div class="text-xs font-bold text-white">Recetas Retenidas</div>
                        <div class="text-[11px] text-blue-200/70">Autorización Q.F. y Libro ISP</div>
                    </div>
                </div>
                <div class="p-3.5 rounded-xl bg-white/5 border border-white/10 flex items-center gap-3">
                    <span class="text-lg">📦</span>
                    <div>
                        <div class="text-xs font-bold text-white">Inventario FEFO</div>
                        <div class="text-[11px] text-blue-200/70">Control de lotes y vencimientos</div>
                    </div>
                </div>
                <div class="p-3.5 rounded-xl bg-white/5 border border-white/10 flex items-center gap-3">
                    <span class="text-lg">📊</span>
                    <div>
                        <div class="text-xs font-bold text-white">Dashboard Gerencial</div>
                        <div class="text-[11px] text-blue-200/70">Indicadores y reportes del día</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Panel Derecho: Credenciales -->
    <div class="lg:w-5/12 bg-white p-8 lg:p-14 flex flex-col justify-center">
        <div class="max-w-md w-full mx-auto">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-2xl font-bold text-slate-900">Iniciar Sesión</h2>
                <x-farmanet-sound-toggle />
            </div>
            <p class="text-xs text-slate-500 mt-1 mb-6">Ingresa tus credenciales institucionales</p>

            @if(session('success') || session('status'))
                <div class="mb-4 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold">
                    ✅ {{ session('success') ?? session('status') }}
                </div>
            @endif

            @if($errors->any())
                <div class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs font-medium">
                    {{ $errors->first() }}
                </div>
            @endif

            <form action="{{ route('login.submit') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">RUT Profesional</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400 text-xs">👤</span>
                        <input type="text" id="login-input-rut" name="rut" value="{{ old('rut') }}" required
                               minlength="11" maxlength="12"
                               autocomplete="off"
                               placeholder="Ej: 12.345.678-5"
                               class="w-full pl-9 pr-3.5 py-2.5 text-sm rounded-lg border {{ $errors->has('rut') ? '!border-red-500 !bg-red-50/50 !text-red-900' : 'border-slate-300' }} focus:border-[#1E40AF] focus:ring-2 focus:ring-blue-500/20 outline-none font-mono">
                    </div>
                    <p id="login-rut-error" class="{{ $errors->has('rut') ? '' : 'hidden' }} mt-1 text-[11px] font-semibold text-red-600">
                        {{ $errors->first('rut') ? '✕ ' . $errors->first('rut') : '' }}
                    </p>
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label for="login-input-password" class="block text-xs font-semibold text-slate-700">Contraseña</label>
                        <a href="{{ route('password.request') }}"
                           onclick="const r = document.getElementById('login-input-rut')?.value?.trim(); if (r) { this.href = '{{ route('password.request') }}?id=' + encodeURIComponent(r); }"
                           class="text-xs font-semibold text-[#1E40AF] hover:text-blue-900 hover:underline transition">
                            ¿Olvidaste tu contraseña?
                        </a>
                    </div>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400 text-xs">🔑</span>
                        <input type="password" id="login-input-password" name="password" required
                               minlength="4" maxlength="32"
                               placeholder="••••••••"
                               class="w-full pl-9 pr-3.5 py-2.5 text-sm rounded-lg border border-slate-300 focus:border-[#1E40AF] focus:ring-2 focus:ring-blue-500/20 outline-none">
                    </div>
                    <p id="login-password-error" class="hidden mt-1 text-[11px] font-semibold text-red-600"></p>
                </div>

                <button type="submit"
                        class="w-full py-2.5 px-4 rounded-lg bg-[#1E40AF] hover:bg-blue-800 text-white font-semibold text-sm shadow-sm transition">
                    Ingresar al Sistema
                </button>
            </form>

            <!-- Selección Rápida de Operador Designado (Protegida con PIN de 4 dígitos) -->
            <div class="mt-8 pt-6 border-t border-slate-200">
                <div class="flex items-center justify-between mb-3">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                        Cambio Rápido de Operador (PIN 4 Dígitos)
                    </p>
                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-500 font-mono text-[10px]">Terminal POS</span>
                </div>

                @php
                    $colorMap = [
                        'vendedor' => 'border-blue-200 bg-blue-50/60 hover:bg-blue-100/80 text-blue-700',
                        'quimico_farmaceutico' => 'border-emerald-200 bg-emerald-50/60 hover:bg-emerald-100/80 text-emerald-700',
                        'bodeguero' => 'border-amber-200 bg-amber-50/60 hover:bg-amber-100/80 text-amber-800',
                        'administrador' => 'border-purple-200 bg-purple-50/60 hover:bg-purple-100/80 text-purple-700',
                    ];
                @endphp

                <div class="space-y-2">
                    @forelse($quickAccessUsers ?? [] as $qUser)
                        <button type="button"
                                onclick="openLoginPinModal({{ json_encode([
                                    'id_usuario' => $qUser->id_usuario,
                                    'nombre_completo' => $qUser->nombre_completo,
                                    'rut' => $qUser->rut,
                                    'role_label' => $qUser->role_label,
                                    'action_url' => route('login.demo', $qUser->id_usuario),
                                ]) }})"
                                class="w-full text-left px-3.5 py-2.5 rounded-lg border text-xs font-semibold flex items-center justify-between transition {{ $colorMap[$qUser->role] ?? 'border-slate-200 bg-slate-50 text-slate-700' }}">
                            <span>{{ $qUser->role_label }} — {{ $qUser->nombre_completo }}</span>
                            <span class="text-[10px] font-normal opacity-80">PIN 4 dígitos →</span>
                        </button>
                    @empty
                        <p class="text-xs text-slate-400 text-center py-2">No hay operadores designados en acceso rápido.</p>
                    @endforelse
                </div>
            </div>

            <p class="mt-6 text-center text-[11px] text-slate-400">
                FarmaNet Pro © 2026
            </p>
        </div>
    </div>

    <!-- Modal de Verificación de PIN de 4 dígitos en Login -->
    <div id="modal-login-pin" class="hidden fixed inset-0 z-50 bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-sm w-full border border-slate-200 shadow-2xl overflow-hidden">
            <div class="bg-[#0F172A] text-white px-5 py-4 flex items-center justify-between">
                <div>
                    <h3 class="font-bold text-sm">Acceso Rápido de Operador</h3>
                    <p class="text-[11px] text-slate-400">Ingrese su PIN de 4 dígitos</p>
                </div>
                <button type="button" onclick="document.getElementById('modal-login-pin').classList.add('hidden')" class="text-slate-400 hover:text-white font-bold">✕</button>
            </div>
            <form id="form-login-pin" method="POST" data-csrf-url="{{ route('login.csrf') }}" class="p-5 space-y-4 text-xs">
                @csrf
                <p data-pin-error role="alert" hidden class="text-sm text-red-700"></p>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 flex items-center gap-3">
                    <div id="login-pin-avatar" class="w-10 h-10 rounded-full bg-[#1E40AF] text-white font-extrabold text-sm flex items-center justify-center uppercase shrink-0">
                        U
                    </div>
                    <div class="min-w-0">
                        <div id="login-pin-nombre" class="font-bold text-slate-900 text-sm truncate">Funcionario</div>
                        <div class="text-[11px] text-slate-500">
                            <span id="login-pin-rol" class="font-semibold text-[#1E40AF]">Cargo</span> •
                            <span id="login-pin-rut" class="font-mono">RUN</span>
                        </div>
                    </div>
                </div>

                <div>
                    <label for="input-login-pin-acceso" class="block font-bold text-slate-700 mb-1.5 text-center">
                        PIN de Seguridad (4 dígitos)
                    </label>
                    <input type="password"
                           id="input-login-pin-acceso"
                           name="pin_acceso"
                           inputmode="numeric"
                           minlength="4"
                           maxlength="4"
                           pattern="^[0-9]{4}$"
                           required
                           autocomplete="off"
                           placeholder="••••"
                           oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 4)"
                           class="w-full px-4 py-3 rounded-xl border-2 border-slate-300 focus:border-[#1E40AF] font-mono font-extrabold text-xl tracking-[0.5em] text-center text-slate-900 outline-none">
                </div>

                <div class="flex justify-end gap-2 pt-1">
                    <button type="button"
                            onclick="document.getElementById('modal-login-pin').classList.add('hidden')"
                            class="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 font-semibold">
                        Cancelar
                    </button>
                    <button type="submit"
                            class="px-4 py-2 rounded-lg bg-[#1E40AF] hover:bg-blue-800 text-white font-bold shadow-sm transition">
                        Ingresar con PIN
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openLoginPinModal(user) {
            const modal = document.getElementById('modal-login-pin');
            const form = document.getElementById('form-login-pin');
            const pinInput = document.getElementById('input-login-pin-acceso');
            if (!modal || !form) return;

            form.action = user.action_url;
            document.getElementById('login-pin-nombre').textContent = user.nombre_completo || '';
            document.getElementById('login-pin-rol').textContent = user.role_label || '';
            document.getElementById('login-pin-rut').textContent = user.rut || '';
            document.getElementById('login-pin-avatar').textContent = (user.nombre_completo || 'U').charAt(0).toUpperCase();

            if (pinInput) {
                pinInput.value = '';
            }
            modal.classList.remove('hidden');
            setTimeout(() => {
                if (pinInput) pinInput.focus();
            }, 60);
        }

        // Formateador en vivo de RUT Chileno (puntos y guion automáticos + validación Módulo 11 en rojo)
        const DEMO_RUT_WHITELIST = ['112223334', '18455120K', '098765432', '98765432', '101112223', '154328765'];

        function calculateRutDv(num) {
            let suma = 0, multiplo = 2, n = parseInt(num, 10);
            while (n > 0) {
                suma += (n % 10) * multiplo;
                n = Math.floor(n / 10);
                multiplo = (multiplo === 7) ? 2 : multiplo + 1;
            }
            const resto = 11 - (suma % 11);
            if (resto === 11) return '0';
            if (resto === 10) return 'K';
            return String(resto);
        }

        function formatRutLive(rawValue) {
            let raw = String(rawValue || '').toUpperCase().replace(/[^0-9K]/g, '');
            if (!raw) return '';
            const endsWithK = raw.endsWith('K') && raw.length >= 2;
            let digitsOnly = raw.replace(/K/g, '');
            if (endsWithK) {
                raw = digitsOnly.slice(0, 8) + 'K';
            } else {
                raw = digitsOnly.slice(0, 9);
            }
            if (raw.length <= 1) return raw;
            const body = raw.slice(0, -1);
            const dv = raw.slice(-1);
            return body.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + '-' + dv;
        }

        function validateLoginRut(value) {
            const clean = String(value || '').toUpperCase().replace(/[^0-9K]/g, '');
            if (!clean) return { valid: false, message: 'Ingrese su RUT profesional (ej: 12.345.678-5).' };
            if (clean.length < 8) return { valid: false, message: 'RUT incompleto: debe tener 7 u 8 dígitos más el verificador.' };
            if (clean.length > 9) return { valid: false, message: 'El RUT excede la cantidad máxima de dígitos.' };
            const body = clean.slice(0, -1), dv = clean.slice(-1);
            if (!/^\d+$/.test(body)) return { valid: false, message: 'Formato de RUT inválido.' };
            const bodyInt = parseInt(body, 10);
            if (bodyInt < 1000000 || bodyInt > 99999999) return { valid: false, message: 'Ingrese un RUT chileno real.' };
            if (DEMO_RUT_WHITELIST.includes(clean)) return { valid: true, message: '' };
            if (calculateRutDv(bodyInt) !== dv) return { valid: false, message: 'RUT inválido: el dígito verificador no corresponde.' };
            return { valid: true, message: '' };
        }

        document.addEventListener('DOMContentLoaded', function() {
            const rutInput = document.getElementById('login-input-rut');
            const rutErr = document.getElementById('login-rut-error');
            const passInput = document.getElementById('login-input-password');
            const passErr = document.getElementById('login-password-error');
            const loginForm = rutInput ? rutInput.closest('form') : null;

            function markRutState(isValid, msg, shake = false) {
                if (!rutInput || !rutErr) return;
                if (!isValid) {
                    rutInput.classList.remove('!border-emerald-500', '!bg-emerald-50/20');
                    rutInput.classList.add('!border-red-500', '!bg-red-50/50', '!text-red-900');
                    rutInput.setAttribute('aria-invalid', 'true');
                    rutErr.textContent = '✕ ' + msg;
                    rutErr.classList.remove('hidden');
                    if (shake) {
                        rutInput.classList.remove('animate-shake');
                        void rutInput.offsetWidth;
                        rutInput.classList.add('animate-shake');
                    }
                } else {
                    rutInput.classList.remove('!border-red-500', '!bg-red-50/50', '!text-red-900', 'animate-shake');
                    rutInput.removeAttribute('aria-invalid');
                    if (rutInput.value.trim() !== '') {
                        rutInput.classList.add('!border-emerald-500', '!bg-emerald-50/20');
                    }
                    rutErr.textContent = '';
                    rutErr.classList.add('hidden');
                }
            }

            if (rutInput) {
                if (rutInput.value) rutInput.value = formatRutLive(rutInput.value);

                rutInput.addEventListener('keydown', function(e) {
                    if (e.key === 'Backspace' && this.selectionStart === this.selectionEnd && this.selectionStart > 0) {
                        const prev = this.value[this.selectionStart - 1];
                        if (prev === '.' || prev === '-') {
                            this.setSelectionRange(this.selectionStart - 1, this.selectionStart - 1);
                        }
                    }
                });

                rutInput.addEventListener('input', function() {
                    const pos = this.selectionStart || 0;
                    const rawBefore = this.value.slice(0, pos).replace(/[^0-9kK]/g, '').length;
                    const formatted = formatRutLive(this.value);
                    this.value = formatted;

                    let newPos = 0, seen = 0;
                    while (newPos < formatted.length && seen < rawBefore) {
                        if (/[0-9K]/i.test(formatted[newPos])) seen++;
                        newPos++;
                    }
                    this.setSelectionRange(newPos, newPos);

                    const cleanLen = formatted.replace(/[^0-9K]/g, '').length;
                    if (cleanLen >= 8) {
                        const check = validateLoginRut(formatted);
                        markRutState(check.valid, check.message, false);
                    } else if (this.getAttribute('aria-invalid') === 'true') {
                        markRutState(false, 'RUT incompleto: debe tener 7 u 8 dígitos más el verificador.', false);
                    } else {
                        this.classList.remove('!border-emerald-500', '!bg-emerald-50/20');
                    }
                });

                rutInput.addEventListener('blur', function() {
                    if (this.value.trim() !== '') {
                        const check = validateLoginRut(this.value);
                        markRutState(check.valid, check.message, false);
                    }
                });
            }

            if (loginForm) {
                loginForm.setAttribute('novalidate', 'novalidate');
                loginForm.addEventListener('submit', function(e) {
                    let ok = true;
                    const check = validateLoginRut(rutInput ? rutInput.value : '');
                    if (!check.valid) {
                        markRutState(false, check.message, true);
                        ok = false;
                    }
                    if (passInput && passInput.value.trim().length < 4) {
                        passInput.classList.add('!border-red-500', '!bg-red-50/50', 'animate-shake');
                        if (passErr) {
                            passErr.textContent = '✕ Ingrese su contraseña (mínimo 4 caracteres).';
                            passErr.classList.remove('hidden');
                        }
                        ok = false;
                    }
                    if (!ok) {
                        e.preventDefault();
                        return false;
                    }
                });
            }
        });
    </script>
    <x-farmanet-feedback :show-intro="true" />
</body>
</html>
