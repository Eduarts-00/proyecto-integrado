<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crear Nueva Contraseña — FarmaNet Pro</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        <script src="https://cdn.tailwindcss.com"></script>
    @endif
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
    </style>
</head>
<body class="min-h-screen flex flex-col lg:flex-row bg-[#F8FAFC] text-[#0F172A]">

    <!-- Panel Izquierdo Institucional -->
    <div class="lg:w-7/12 bg-gradient-to-br from-[#0F172A] via-[#172554] to-[#1E40AF] text-white p-10 lg:p-16 flex flex-col justify-center items-center text-center relative overflow-hidden">
        <div class="max-w-lg z-10">
            <div class="w-16 h-16 rounded-2xl bg-blue-500/20 border border-blue-400/30 flex items-center justify-center mx-auto mb-6 text-2xl font-extrabold text-blue-200 shadow-lg">
                Rx
            </div>
            <h1 class="text-3xl lg:text-4xl font-extrabold tracking-tight mb-3">Definir Nueva Contraseña</h1>
            <p class="text-blue-200/90 text-sm lg:text-base leading-relaxed">
                Establece una clave personal robusta para proteger tus operaciones clínicas, tributarias y sanitarias dentro de FarmaNet Pro.
            </p>
        </div>
    </div>

    <!-- Panel Derecho: Formulario de Nueva Contraseña -->
    <div class="lg:w-5/12 bg-white p-8 lg:p-14 flex flex-col justify-center">
        <div class="max-w-md w-full mx-auto">
            <a href="{{ route('login') }}" class="inline-flex items-center gap-1.5 text-xs font-bold text-[#1E40AF] hover:underline mb-5">
                &larr; Volver a Iniciar Sesión
            </a>

            <div class="flex items-center justify-between gap-2">
                <h2 class="text-2xl font-bold text-slate-900">Nueva Contraseña</h2>
                <button type="button" id="btn-reset-eye" onclick="toggleResetPassEye()"
                        class="text-xs font-bold text-[#1E40AF] hover:underline">
                    Mostrar claves
                </button>
            </div>
            <p class="text-xs text-slate-500 mt-1 mb-6">Completa los requisitos de seguridad para activar tu nueva clave</p>

            @if($errors->any())
                <div class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs font-semibold space-y-1">
                    @foreach($errors->all() as $err)
                        <div>✕ {{ $err }}</div>
                    @endforeach
                </div>
            @endif

            <form action="{{ route('password.update') }}" method="POST" class="space-y-4">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">

                <div>
                    <label for="reset-email" class="block text-xs font-semibold text-slate-700 mb-1.5">Correo Institucional</label>
                    <input type="email"
                           id="reset-email"
                           name="email"
                           value="{{ old('email', $email) }}"
                           required
                           maxlength="120"
                           placeholder="usuario@farmanet.cl"
                           class="w-full px-3.5 py-2.5 text-sm rounded-lg border border-slate-300 bg-slate-50 focus:bg-white focus:border-[#1E40AF] focus:ring-2 focus:ring-blue-500/20 outline-none">
                </div>

                <div>
                    <label for="reset-password" class="block text-xs font-semibold text-slate-700 mb-1.5">Nueva Contraseña</label>
                    <input type="password"
                           id="reset-password"
                           name="password"
                           required
                           minlength="8"
                           maxlength="32"
                           oninput="updateResetChecklist()"
                           placeholder="Mínimo 8 caracteres, 1 mayúscula y 1 número"
                           class="w-full px-3.5 py-2.5 text-sm rounded-lg border border-slate-300 focus:border-[#1E40AF] focus:ring-2 focus:ring-blue-500/20 outline-none">
                </div>

                <div>
                    <label for="reset-password-confirm" class="block text-xs font-semibold text-slate-700 mb-1.5">Confirmar Nueva Contraseña</label>
                    <input type="password"
                           id="reset-password-confirm"
                           name="password_confirmation"
                           required
                           minlength="8"
                           maxlength="32"
                           oninput="updateResetChecklist()"
                           placeholder="Repite exactamente la nueva contraseña"
                           class="w-full px-3.5 py-2.5 text-sm rounded-lg border border-slate-300 focus:border-[#1E40AF] focus:ring-2 focus:ring-blue-500/20 outline-none">
                </div>

                <!-- Lista de verificación interactiva en vivo -->
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-1.5">
                    <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mb-1">Requisitos de Seguridad</div>
                    <div id="rs-rule-len" class="flex items-center gap-1.5 text-slate-500">
                        <span id="rs-rule-len-icon" class="font-mono font-bold">•</span>
                        <span>Entre 8 y 32 caracteres</span>
                    </div>
                    <div id="rs-rule-upper" class="flex items-center gap-1.5 text-slate-500">
                        <span id="rs-rule-upper-icon" class="font-mono font-bold">•</span>
                        <span>Al menos una letra mayúscula (A-Z)</span>
                    </div>
                    <div id="rs-rule-num" class="flex items-center gap-1.5 text-slate-500">
                        <span id="rs-rule-num-icon" class="font-mono font-bold">•</span>
                        <span>Al menos un número (0-9)</span>
                    </div>
                    <div id="rs-rule-match" class="flex items-center gap-1.5 text-slate-500">
                        <span id="rs-rule-match-icon" class="font-mono font-bold">•</span>
                        <span>Ambas claves coinciden y es distinta de farmacia123</span>
                    </div>
                </div>

                <button type="submit"
                        class="w-full py-2.5 px-4 rounded-lg bg-[#1E40AF] hover:bg-blue-800 text-white font-semibold text-sm shadow-sm transition">
                    Guardar Nueva Contraseña
                </button>
            </form>

            <p class="mt-6 text-center text-[11px] text-slate-400">
                FarmaNet Pro © 2026
            </p>
        </div>
    </div>

    <script>
        function toggleResetPassEye() {
            const p1 = document.getElementById('reset-password');
            const p2 = document.getElementById('reset-password-confirm');
            const btn = document.getElementById('btn-reset-eye');
            if (!p1 || !p2) return;
            const show = p1.type === 'password';
            p1.type = show ? 'text' : 'password';
            p2.type = show ? 'text' : 'password';
            if (btn) btn.textContent = show ? 'Ocultar claves' : 'Mostrar claves';
        }

        function updateResetChecklist() {
            const pass = document.getElementById('reset-password')?.value || '';
            const confirm = document.getElementById('reset-password-confirm')?.value || '';

            const checks = [
                { id: 'rs-rule-len', ok: pass.length >= 8 && pass.length <= 32 },
                { id: 'rs-rule-upper', ok: /[A-Z]/.test(pass) },
                { id: 'rs-rule-num', ok: /[0-9]/.test(pass) },
                { id: 'rs-rule-match', ok: pass.length >= 8 && pass === confirm && pass.toLowerCase() !== 'farmacia123' },
            ];

            checks.forEach(c => {
                const row = document.getElementById(c.id);
                const icon = document.getElementById(c.id + '-icon');
                if (row && icon) {
                    row.className = 'flex items-center gap-1.5 ' + (c.ok ? 'text-emerald-700 font-bold' : 'text-slate-500');
                    icon.textContent = c.ok ? '✓' : '•';
                }
            });
        }
    </script>
</body>
</html>
