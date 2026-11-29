@extends('layouts.app')

@section('title', 'Mi Perfil Institucional — FarmaNet Pro')

@section('content')
@php
    $roleBadgeStyles = [
        'vendedor' => 'bg-blue-50 text-[#1E40AF] border-blue-200',
        'quimico_farmaceutico' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
        'bodeguero' => 'bg-amber-50 text-amber-800 border-amber-200',
        'administrador' => 'bg-purple-50 text-purple-800 border-purple-200',
    ];
@endphp

<div class="space-y-6 max-w-6xl mx-auto">

    <!-- Cabecera Institucional -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-slate-200 pb-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Mi Perfil Institucional y Seguridad de Cuenta</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Credencial sanitaria del funcionario (D.S. N° 466 MINSAL), actualización de contraseña personal y registro individual de accesos.
            </p>
        </div>
        <div class="flex items-center gap-2">
            <span class="px-3 py-1 rounded-lg border text-xs font-bold {{ $roleBadgeStyles[$user->role] ?? 'bg-blue-50 text-blue-800 border-blue-200' }}">
                {{ $user->rol?->nombre_rol ?? $user->role_label }}
            </span>
        </div>
    </div>

    <!-- Sección Principal: Ficha Institucional (Izquierda) + Cambio de Contraseña (Derecha) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

        <!-- 1. Ficha Institucional del Funcionario (5 columnas) -->
        <div class="lg:col-span-5 bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-200 bg-slate-50/70 flex items-center justify-between">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-700">
                    Credencial de Funcionario
                </h2>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">
                    HABILITADO
                </span>
            </div>

            <div class="p-6 space-y-5 text-xs">
                <div class="flex items-center gap-4">
                    <div class="w-12 h-12 rounded-xl bg-[#0F172A] text-white font-extrabold text-lg flex items-center justify-center uppercase shrink-0">
                        {{ substr($user->nombre_completo ?? 'U', 0, 1) }}
                    </div>
                    <div class="min-w-0">
                        <div class="text-sm font-bold text-slate-900 truncate">{{ $user->nombre_completo }}</div>
                        <div class="text-[11px] text-slate-500 font-mono-code mt-0.5">RUN {{ $user->rut }}</div>
                    </div>
                </div>

                <dl class="divide-y divide-slate-100 border-t border-b border-slate-100">
                    <div class="py-2.5 flex items-center justify-between gap-2">
                        <dt class="text-slate-500 font-medium">ID de Registro</dt>
                        <dd class="font-mono-code font-bold text-slate-800">#{{ $user->id_usuario }}</dd>
                    </div>
                    <div class="py-2.5 flex items-center justify-between gap-2">
                        <dt class="text-slate-500 font-medium">Cargo Sanitario / Rol</dt>
                        <dd class="font-semibold text-slate-900 text-right">{{ $user->rol?->nombre_rol ?? $user->role_label }}</dd>
                    </div>
                    <div class="py-2.5 flex items-center justify-between gap-2">
                        <dt class="text-slate-500 font-medium">Correo Institucional</dt>
                        <dd class="font-mono-code text-slate-700 truncate">{{ $user->email }}</dd>
                    </div>
                    <div class="py-2.5 flex items-center justify-between gap-2">
                        <dt class="text-slate-500 font-medium">Cambio Rápido de Turno</dt>
                        <dd class="font-semibold {{ $user->acceso_rapido ? 'text-[#1E40AF]' : 'text-slate-400' }}">
                            {{ $user->acceso_rapido ? 'Habilitado (PIN 4 dígitos)' : 'No asignado' }}
                        </dd>
                    </div>
                    <div class="py-2.5 flex items-center justify-between gap-2">
                        <dt class="text-slate-500 font-medium">Firma Receta Retenida ISP</dt>
                        <dd class="font-semibold {{ $user->pin_qf ? 'text-emerald-700' : 'text-slate-500' }}">
                            {{ $user->pin_qf ? 'Autorizado Director Técnico (D.S. 404/405)' : 'No aplica al cargo' }}
                        </dd>
                    </div>
                </dl>

                <div class="p-3 rounded-lg bg-slate-50 border border-slate-200 text-[11px] text-slate-500 leading-relaxed">
                    Por normativa sanitaria y trazabilidad tributaria (ISP / SII), los datos de identidad legal (RUN, nombre y cargo) son administrados exclusivamente por la Dirección y Administración General.
                </div>
            </div>
        </div>

        <!-- 2. Cambio de Contraseña de Acceso (7 columnas) -->
        <div class="lg:col-span-7 bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-200 bg-slate-50/70 flex items-center justify-between">
                <div>
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800">
                        Cambiar mi Contraseña de Acceso
                    </h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">
                        Actualice su clave personal cuando lo requiera. La operación se sella en la bitácora de auditoría.
                    </p>
                </div>
                <button type="button"
                        onclick="togglePasswordVisibility()"
                        id="btn-toggle-pass"
                        class="px-2.5 py-1 rounded-md border border-slate-300 bg-white hover:bg-slate-50 text-[11px] font-semibold text-slate-600 transition">
                    Mostrar contraseñas
                </button>
            </div>

            <form action="{{ route('perfil.password') }}" method="POST" class="p-6 space-y-4 text-xs">
                @csrf
                @method('PUT')

                <div>
                    <label for="current_password" class="block font-bold text-slate-700 mb-1">
                        Contraseña Actual <span class="text-red-600">*</span>
                    </label>
                    <input type="password"
                           id="current_password"
                           name="current_password"
                           required
                           minlength="4"
                           maxlength="64"
                           autocomplete="current-password"
                           placeholder="Ingrese su contraseña actual para validar identidad"
                           class="password-toggle-input w-full px-3.5 py-2.5 rounded-lg border border-slate-300 focus:border-[#1E40AF] outline-none">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="new_password" class="block font-bold text-slate-700 mb-1">
                            Nueva Contraseña <span class="text-red-600">*</span>
                        </label>
                        <input type="password"
                               id="new_password"
                               name="password"
                               data-strong-password="1"
                               required
                               minlength="8"
                               maxlength="32"
                               autocomplete="new-password"
                               oninput="checkPasswordPolicy()"
                               placeholder="8 a 32 caracteres (mín. 1 mayúscula y 1 número)"
                               class="password-toggle-input w-full px-3.5 py-2.5 rounded-lg border border-slate-300 focus:border-[#1E40AF] outline-none">
                    </div>

                    <div>
                        <label for="password_confirmation" class="block font-bold text-slate-700 mb-1">
                            Confirmar Nueva Contraseña <span class="text-red-600">*</span>
                        </label>
                        <input type="password"
                               id="password_confirmation"
                               name="password_confirmation"
                               required
                               minlength="8"
                               maxlength="32"
                               autocomplete="new-password"
                               oninput="checkPasswordPolicy()"
                               placeholder="Repita la nueva contraseña"
                               class="password-toggle-input w-full px-3.5 py-2.5 rounded-lg border border-slate-300 focus:border-[#1E40AF] outline-none">
                    </div>
                </div>

                <!-- Indicadores de Cumplimiento de Política de Contraseña -->
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">
                        Política de Seguridad de Credenciales
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-[11px]">
                        <div id="rule-length" class="flex items-center gap-1.5 text-slate-500">
                            <span class="font-mono-code font-bold" id="rule-length-icon">•</span>
                            <span>Longitud entre 8 y 32 caracteres</span>
                        </div>
                        <div id="rule-upper" class="flex items-center gap-1.5 text-slate-500">
                            <span class="font-mono-code font-bold" id="rule-upper-icon">•</span>
                            <span>Al menos una letra mayúscula (A-Z)</span>
                        </div>
                        <div id="rule-number" class="flex items-center gap-1.5 text-slate-500">
                            <span class="font-mono-code font-bold" id="rule-number-icon">•</span>
                            <span>Al menos un número (0-9)</span>
                        </div>
                        <div id="rule-match" class="flex items-center gap-1.5 text-slate-500">
                            <span class="font-mono-code font-bold" id="rule-match-icon">•</span>
                            <span>Coincidencia en ambos campos</span>
                        </div>
                    </div>
                </div>

                <div class="pt-2 flex items-center justify-end gap-3 border-t border-slate-100">
                    <button type="submit"
                            class="px-5 py-2.5 rounded-lg bg-[#1E40AF] hover:bg-blue-800 text-white font-bold shadow-sm transition">
                        Actualizar Contraseña
                    </button>
                </div>
            </form>

            @if($user->role === 'quimico_farmaceutico')
                <!-- Bloque Exclusivo Químico Farmacéutico: Gestión Personal de PIN Criptográfico ISP (SoD) -->
                <div class="border-t border-slate-200 bg-emerald-50/40">
                    <div class="px-6 py-3.5 border-b border-emerald-200/70">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-emerald-900">
                            Firma Sanitaria ISP — Actualizar PIN Criptográfico Personal (D.S. 404/405)
                        </h3>
                        <p class="text-[11px] text-emerald-800 mt-0.5">
                            Por Segregación de Funciones (SoD), este PIN es secreto, intransferible y ni siquiera el Administrador puede modificarlo.
                        </p>
                    </div>
                    <form action="{{ route('perfil.pin_qf') }}" method="POST" class="p-6 space-y-4 text-xs">
                        @csrf
                        @method('PUT')
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Contraseña Actual <span class="text-red-600">*</span></label>
                                <input type="password" name="current_password_qf" required minlength="4" maxlength="64"
                                       placeholder="Validar identidad"
                                       class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white outline-none focus:border-emerald-700">
                            </div>
                            <div>
                                <label class="block font-bold text-emerald-900 mb-1">Nuevo PIN Q.F. (4-6 dígitos) <span class="text-red-600">*</span></label>
                                <input type="password" name="pin_qf" required inputmode="numeric" minlength="4" maxlength="6" pattern="^[0-9]{4,6}$"
                                       oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 6)"
                                       placeholder="••••"
                                       class="w-full px-3 py-2 rounded-lg border border-emerald-300 bg-white font-mono-code font-bold text-center outline-none focus:border-emerald-700">
                            </div>
                            <div>
                                <label class="block font-bold text-emerald-900 mb-1">Confirmar PIN Q.F. <span class="text-red-600">*</span></label>
                                <input type="password" name="pin_qf_confirmation" required inputmode="numeric" minlength="4" maxlength="6" pattern="^[0-9]{4,6}$"
                                       oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 6)"
                                       placeholder="••••"
                                       class="w-full px-3 py-2 rounded-lg border border-emerald-300 bg-white font-mono-code font-bold text-center outline-none focus:border-emerald-700">
                            </div>
                        </div>
                        <div class="flex justify-end">
                            <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white font-bold shadow-2xs transition">
                                Actualizar PIN de Firma Sanitaria
                            </button>
                        </div>
                    </form>
                </div>
            @endif
        </div>

    </div>

    <!-- Bitácora Individual del Funcionario -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-6 py-3.5 border-b border-slate-200 bg-slate-50/70 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-700">
                    Registro Individual de Sesiones y Operaciones Recientes
                </h2>
                <p class="text-[11px] text-slate-500">
                    Últimos movimientos auditados bajo su credencial institucional ({{ $user->rut }}).
                </p>
            </div>
            <span class="text-[11px] font-mono-code text-slate-500">
                {{ count($misLogs) }} registro(s)
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-200 text-[10px] font-bold uppercase text-slate-400 bg-slate-50/40 whitespace-nowrap">
                        <th class="py-2.5 px-5">Fecha / Hora</th>
                        <th class="py-2.5 px-5">Ámbito</th>
                        <th class="py-2.5 px-5">Operación Registrada</th>
                        <th class="py-2.5 px-5">Detalle</th>
                        <th class="py-2.5 px-5">Terminal / IP</th>
                    </tr>
                </thead>
                <tbody data-paginate-size="10" data-paginate-label="registros de actividad" class="divide-y divide-slate-100 text-xs">
                    @forelse($misLogs as $doc)
                        @php
                            $evCode = (string) ($doc['evento'] ?? 'EVENTO');
                            $catLabel = $auditService->getCategoryLabel($evCode);
                        @endphp
                        <tr class="hover:bg-slate-50/80">
                            <td class="py-2.5 px-5 font-mono-code text-[11px] text-slate-500 whitespace-nowrap">
                                {{ isset($doc['marca_tiempo']) ? \Carbon\Carbon::parse($doc['marca_tiempo'])->timezone(config('app.timezone', 'America/Santiago'))->format('d-m-Y H:i:s') : '—' }}
                            </td>
                            <td class="py-2.5 px-5 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $catLabel === 'Sesión y Acceso' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : ($catLabel === 'Seguridad' ? 'bg-red-50 text-red-700 border border-red-200' : 'bg-blue-50 text-[#1E40AF] border border-blue-200') }}">
                                    {{ $catLabel }}
                                </span>
                            </td>
                            <td class="py-2.5 px-5 font-semibold text-slate-800 whitespace-nowrap">
                                {{ $auditService->getEventTitle($evCode) }}
                            </td>
                            <td class="py-2.5 px-5 text-[11px] text-slate-600">
                                {{ $auditService->formatEventDetails($doc) }}
                            </td>
                            <td class="py-2.5 px-5 font-mono-code text-[11px] text-slate-500 whitespace-nowrap">
                                {{ $doc['contexto_red']['terminal_id'] ?? 'POS-BOX-01' }} ({{ $doc['contexto_red']['ip_origen'] ?? '127.0.0.1' }})
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-8 text-center text-slate-400 text-xs">
                                No se registran eventos recientes para su cuenta.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

<script>
    function togglePasswordVisibility() {
        const inputs = document.querySelectorAll('.password-toggle-input');
        const btn = document.getElementById('btn-toggle-pass');
        if (!inputs.length) return;

        const isHidden = inputs[0].type === 'password';
        inputs.forEach(input => {
            input.type = isHidden ? 'text' : 'password';
        });
        if (btn) {
            btn.textContent = isHidden ? 'Ocultar contraseñas' : 'Mostrar contraseñas';
        }
    }

    function checkPasswordPolicy() {
        const pass = document.getElementById('new_password')?.value || '';
        const confirm = document.getElementById('password_confirmation')?.value || '';

        const rules = [
            { id: 'rule-length', icon: 'rule-length-icon', ok: pass.length >= 8 && pass.length <= 32 },
            { id: 'rule-upper', icon: 'rule-upper-icon', ok: /[A-Z]/.test(pass) },
            { id: 'rule-number', icon: 'rule-number-icon', ok: /[0-9]/.test(pass) },
            { id: 'rule-match', icon: 'rule-match-icon', ok: pass.length >= 8 && pass === confirm && pass.toLowerCase() !== 'farmacia123' },
        ];

        rules.forEach(r => {
            const el = document.getElementById(r.id);
            const icon = document.getElementById(r.icon);
            if (el && icon) {
                el.className = 'flex items-center gap-1.5 ' + (r.ok ? 'text-emerald-700 font-semibold' : 'text-slate-500');
                icon.textContent = r.ok ? '✓' : '•';
            }
        });
    }
</script>
@endsection
