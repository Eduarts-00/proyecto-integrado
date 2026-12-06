@extends('layouts.app')

@section('title', 'Clientes y Fidelización — FarmaNet Pro')

@section('content')
@php
    $currentUser = auth()->user();
    $isAdmin = $currentUser?->role === 'administrador';
    $canCreate = $currentUser?->hasPermission('clientes.create');
@endphp

<div class="space-y-6">

    <!-- Cabecera del Módulo -->
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Clientes Vinculados y Fidelización (Club FarmaNet)</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Gestión de pacientes afiliados, convenios asociados y consentimiento expreso de promociones (Ley N° 19.628 / Ley N° 21.719).
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            @if($isAdmin)
                <a href="{{ route('convenios.index', ['gestionar_afiliacion' => 1]) }}"
                   class="px-3.5 py-2 rounded-xl border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-950 text-xs font-bold flex items-center gap-1.5 shadow-2xs transition">
                    <span>⭐</span>
                    <span>Productos con Dcto. Afiliado</span>
                </a>
                <button type="button"
                        onclick="document.getElementById('modal-campana-ofertas').classList.remove('hidden')"
                        class="px-4 py-2 rounded-xl border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 text-emerald-900 text-xs font-bold flex items-center gap-1.5 shadow-2xs transition">
                    <span>📣</span>
                    <span>Enviar Ofertas ({{ $suscriptoresOfertasCount }} Opt-in)</span>
                </button>
            @endif

            @if($canCreate)
                <button type="button"
                        onclick="document.getElementById('modal-nuevo-cliente').classList.remove('hidden')"
                        class="px-4 py-2 rounded-xl bg-[#1E40AF] hover:bg-blue-800 text-white text-xs font-bold shadow-sm transition">
                    + Vincular Cliente al Club
                </button>
            @endif
        </div>
    </div>

    <!-- Tarjetas KPI de Fidelización y Protección de Datos -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Clientes Afiliados</span>
                <span class="w-8 h-8 rounded-lg bg-blue-50 text-[#1E40AF] flex items-center justify-center text-sm font-bold">🪪</span>
            </div>
            <div class="text-2xl font-extrabold font-mono-code text-slate-900">{{ number_format($totalAfiliadosActivos, 0, ',', '.') }}</div>
            <p class="text-[11px] text-slate-500 mt-1">Con convenio o membresía Club FarmaNet activa</p>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Suscriptores Ofertas (Opt-in)</span>
                <span class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-700 flex items-center justify-center text-sm font-bold">✉️</span>
            </div>
            <div class="text-2xl font-extrabold font-mono-code text-emerald-700">{{ number_format($suscriptoresOfertasCount, 0, ',', '.') }}</div>
            <p class="text-[11px] text-slate-500 mt-1">Consentimiento expreso verificado (Ley 21.719)</p>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Ahorro Otorgado en Caja</span>
                <span class="w-8 h-8 rounded-lg bg-purple-50 text-purple-700 flex items-center justify-center text-sm font-bold">🏷️</span>
            </div>
            <div class="text-2xl font-extrabold font-mono-code text-slate-900">${{ number_format($ahorroTotalClientes, 0, ',', '.') }}</div>
            <p class="text-[11px] text-slate-500 mt-1">Bonificaciones acumuladas en ventas vinculadas</p>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Productos con Dcto. Afiliado</span>
                <span class="w-8 h-8 rounded-lg bg-amber-50 text-amber-700 flex items-center justify-center text-sm font-bold">⭐</span>
            </div>
            <div class="text-2xl font-extrabold font-mono-code text-amber-700">{{ number_format($productosConDctoClubCount, 0, ',', '.') }}</div>
            <p class="text-[11px] text-slate-500 mt-1">Marcados con rebaja directa para socios en el POS</p>
        </div>
    </div>

    <!-- Barra de Búsqueda y Filtros -->
    <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
        <form action="{{ route('clientes.index') }}" method="GET" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end text-xs">
            <div class="md:col-span-4">
                <label class="block font-bold text-slate-600 mb-1">Buscar por RUT, Nombre, Correo o Alianza</label>
                <input type="text"
                       name="q"
                       value="{{ $search }}"
                       maxlength="100"
                       placeholder="Ej: 17.456.820-0 o Carolina..."
                       class="w-full px-3 py-2 rounded-lg border border-slate-300 focus:border-[#1E40AF] outline-none">
            </div>

            <div class="md:col-span-3">
                <label class="block font-bold text-slate-600 mb-1">Convenio Vinculado</label>
                <select name="id_convenio" class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white">
                    <option value="0">Todos los convenios</option>
                    @foreach($convenios as $conv)
                        <option value="{{ $conv->id_convenio }}" {{ $convenioFiltro === $conv->id_convenio ? 'selected' : '' }}>
                            {{ $conv->nombre_convenio }} ({{ number_format($conv->porcentaje_descuento, 0) }}%)
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="md:col-span-2">
                <label class="block font-bold text-slate-600 mb-1">Suscripción Ofertas</label>
                <select name="ofertas" class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white">
                    <option value="todos" {{ $ofertasFiltro === 'todos' ? 'selected' : '' }}>Todos</option>
                    <option value="opt_in" {{ $ofertasFiltro === 'opt_in' ? 'selected' : '' }}>Con Opt-in activo</option>
                    <option value="sin_opt_in" {{ $ofertasFiltro === 'sin_opt_in' ? 'selected' : '' }}>Sin suscripción</option>
                </select>
            </div>

            <div class="md:col-span-3 flex items-center gap-2">
                <button type="submit" class="flex-1 py-2 px-3 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold transition">
                    Filtrar
                </button>
                <a href="{{ route('clientes.index') }}" class="py-2 px-3 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50 font-semibold">
                    Limpiar
                </a>
            </div>
        </form>
    </div>

    <!-- Tabla Maestra de Clientes Vinculados -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-4 py-3 font-bold">Cliente / Contacto</th>
                        <th class="px-4 py-3 font-bold">RUT</th>
                        <th class="px-4 py-3 font-bold">Convenio y Asociación</th>
                        <th class="px-4 py-3 font-bold">Consentimiento Ofertas</th>
                        <th class="px-4 py-3 font-bold text-right">Compras / Ahorro</th>
                        @if($isAdmin)
                            <th class="px-4 py-3 font-bold text-right">Acciones</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($clientes as $cliente)
                        <tr class="{{ $cliente->activo ? 'hover:bg-slate-50/80' : 'bg-slate-50 opacity-60' }} transition">
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900 flex items-center gap-1.5">
                                    <span>{{ $cliente->nombre_completo }}</span>
                                    @if(! $cliente->activo)
                                        <span class="px-1.5 py-0.5 rounded bg-red-100 text-red-700 text-[9px] font-extrabold">SUSPENDIDO</span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-slate-500 mt-0.5">
                                    {{ $cliente->email ?: 'Sin correo registrado' }}
                                    @if($cliente->telefono)
                                        • {{ $cliente->telefono }}
                                    @endif
                                </div>
                            </td>

                            <td class="px-4 py-3 font-mono-code font-bold text-slate-800 whitespace-nowrap">
                                {{ $cliente->rut }}
                            </td>

                            <td class="px-4 py-3">
                                @if($cliente->convenio && $cliente->convenio->porcentaje_descuento > 0)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-blue-50 text-[#1E40AF] border border-blue-200 font-bold text-[10px]">
                                        🏷️ {{ $cliente->convenio->nombre_convenio }} (-{{ number_format($cliente->convenio->porcentaje_descuento, 0) }}%)
                                    </span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[10px] font-semibold">
                                        Sin convenio activo
                                    </span>
                                @endif
                                @if($cliente->alianza_asociacion)
                                    <div class="text-[10px] text-slate-500 mt-0.5">{{ $cliente->alianza_asociacion }}</div>
                                @endif
                            </td>

                            <td class="px-4 py-3">
                                @if($cliente->puede_recibir_ofertas)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 font-bold text-[10px]">
                                        ✓ Opt-in Autorizado
                                    </span>
                                    @if($cliente->fecha_consentimiento)
                                        <div class="text-[10px] text-slate-400 mt-0.5">
                                            Desde {{ $cliente->fecha_consentimiento->format('d-m-Y') }}
                                        </div>
                                    @endif
                                @else
                                    <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-500 text-[10px]">
                                        No suscrito a ofertas
                                    </span>
                                @endif
                            </td>

                            <td class="px-4 py-3 text-right font-mono-code whitespace-nowrap">
                                <div class="font-bold text-emerald-700">Ahorro ${{ number_format((float) ($cliente->total_ahorrado ?? 0), 0, ',', '.') }}</div>
                                <div class="text-[10px] text-slate-500">
                                    {{ (int) $cliente->ventas_count }} compra(s) registrada(s)
                                </div>
                            </td>

                            @if($isAdmin)
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button type="button"
                                                onclick="openEditarClienteModal({{ json_encode([
                                                    'id_cliente' => $cliente->id_cliente,
                                                    'rut' => $cliente->rut,
                                                    'nombre_completo' => $cliente->nombre_completo,
                                                    'email' => $cliente->email,
                                                    'telefono' => $cliente->telefono,
                                                    'id_convenio' => $cliente->id_convenio,
                                                    'alianza_asociacion' => $cliente->alianza_asociacion,
                                                    'acepta_ofertas' => $cliente->acepta_ofertas,
                                                    'activo' => $cliente->activo,
                                                    'action_url' => route('clientes.update', $cliente->id_cliente),
                                                ]) }})"
                                                class="px-2.5 py-1 rounded-lg border border-slate-300 hover:bg-slate-100 text-slate-700 font-semibold text-[11px] transition">
                                            Editar
                                        </button>

                                        <form action="{{ route('clientes.toggle_status', $cliente->id_cliente) }}" method="POST" class="inline">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit"
                                                    class="px-2.5 py-1 rounded-lg border text-[11px] font-semibold transition {{ $cliente->activo ? 'border-red-200 text-red-700 hover:bg-red-50' : 'border-emerald-300 text-emerald-800 hover:bg-emerald-50' }}">
                                                {{ $cliente->activo ? 'Suspender' : 'Activar' }}
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $isAdmin ? 6 : 5 }}" class="px-6 py-12 text-center text-slate-400">
                                No se encontraron clientes vinculados con los criterios seleccionados.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($clientes->hasPages())
            <div class="px-4 py-3 border-t border-slate-200 bg-slate-50">
                {{ $clientes->links() }}
            </div>
        @endif
    </div>

</div>

<!-- Modal: Inscribir Nuevo Cliente al Club FarmaNet -->
@if($canCreate)
    <div id="modal-nuevo-cliente" class="hidden fixed inset-0 z-50 bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-lg w-full border border-slate-200 shadow-2xl overflow-hidden">
            <div class="bg-[#0F172A] text-white px-5 py-4 flex items-center justify-between">
                <div>
                    <h3 class="font-bold text-sm">Vincular Cliente a Club FarmaNet Pro</h3>
                    <p class="text-[11px] text-slate-400">Registro de convenio de salud y preferencias de contacto</p>
                </div>
                <button type="button" onclick="document.getElementById('modal-nuevo-cliente').classList.add('hidden')" class="text-slate-400 hover:text-white font-bold">✕</button>
            </div>

            <form action="{{ route('clientes.store') }}" method="POST" class="p-5 space-y-3.5 text-xs">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">RUT del Cliente *</label>
                        <input type="text" name="rut" required minlength="8" maxlength="12"
                               placeholder="Ej: 17.456.820-0"
                               oninput="formatClubRut(this)"
                               class="w-full px-3 py-2 rounded-lg border border-slate-300 font-mono-code font-bold">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Nombre Completo *</label>
                        <input type="text" name="nombre_completo" required minlength="3" maxlength="80"
                               placeholder="Ej: Andrea Soto"
                               class="w-full px-3 py-2 rounded-lg border border-slate-300">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Convenio Principal Asociado</label>
                        <select name="id_convenio" class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white font-semibold">
                            @foreach($convenios as $conv)
                                <option value="{{ $conv->id_convenio }}" {{ $conv->nombre_convenio === 'Club FarmaNet Preferente' ? 'selected' : '' }}>
                                    {{ $conv->nombre_convenio }} ({{ number_format($conv->porcentaje_descuento, 0) }}%)
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Asociación / Alianza</label>
                        <input type="text" name="alianza_asociacion" maxlength="80" value="Club FarmaNet"
                               placeholder="Ej: Caja Los Andes / Club FarmaNet"
                               class="w-full px-3 py-2 rounded-lg border border-slate-300">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Correo Electrónico (Opcional)</label>
                        <input type="email" name="email" maxlength="254" placeholder="paciente@correo.cl"
                               class="w-full px-3 py-2 rounded-lg border border-slate-300">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Teléfono Móvil (Opcional)</label>
                        <input type="text" name="telefono" maxlength="30" placeholder="+56 9 ..."
                               class="w-full px-3 py-2 rounded-lg border border-slate-300">
                    </div>
                </div>

                <label class="flex items-start gap-2.5 p-3 rounded-xl bg-blue-50/70 border border-blue-200 cursor-pointer">
                    <input type="checkbox" name="acepta_ofertas" value="1" class="mt-0.5 rounded border-slate-300 text-[#1E40AF]">
                    <span class="text-[11px] text-slate-700 leading-relaxed">
                        <strong>Consentimiento expreso Opt-in (Ley N° 19.628 / Ley N° 21.719):</strong> El cliente autoriza recibir ofertas y campañas promocionales de FarmaNet Pro en su correo electrónico.
                    </span>
                </label>

                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="document.getElementById('modal-nuevo-cliente').classList.add('hidden')"
                            class="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 font-semibold">Cancelar</button>
                    <button type="submit" class="px-4 py-2 rounded-lg bg-[#1E40AF] hover:bg-blue-800 text-white font-bold shadow-sm">
                        Guardar y Vincular Cliente
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif

@if($isAdmin)
    <!-- Modal: Editar Cliente (Exclusivo Administrador) -->
    <div id="modal-editar-cliente" class="hidden fixed inset-0 z-50 bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-lg w-full border border-slate-200 shadow-2xl overflow-hidden">
            <div class="bg-[#0F172A] text-white px-5 py-4 flex items-center justify-between">
                <div>
                    <h3 class="font-bold text-sm">Editar Ficha de Cliente Afiliado</h3>
                    <p id="edit-cliente-rut-label" class="text-[11px] text-blue-300 font-mono-code">RUT</p>
                </div>
                <button type="button" onclick="document.getElementById('modal-editar-cliente').classList.add('hidden')" class="text-slate-400 hover:text-white font-bold">✕</button>
            </div>

            <form id="form-editar-cliente" method="POST" class="p-5 space-y-3.5 text-xs">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Nombre Completo *</label>
                        <input type="text" id="edit-cliente-nombre" name="nombre_completo" required minlength="3" maxlength="80"
                               class="w-full px-3 py-2 rounded-lg border border-slate-300">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Estado de Ficha</label>
                        <select id="edit-cliente-activo" name="activo" class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white font-semibold">
                            <option value="1">Activo</option>
                            <option value="0">Suspendido</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Convenio Principal Asociado</label>
                        <select id="edit-cliente-convenio" name="id_convenio" class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white font-semibold">
                            @foreach($convenios as $conv)
                                <option value="{{ $conv->id_convenio }}">
                                    {{ $conv->nombre_convenio }} ({{ number_format($conv->porcentaje_descuento, 0) }}%)
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Asociación / Alianza</label>
                        <input type="text" id="edit-cliente-alianza" name="alianza_asociacion" maxlength="80"
                               class="w-full px-3 py-2 rounded-lg border border-slate-300">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Correo Electrónico</label>
                        <input type="email" id="edit-cliente-email" name="email" maxlength="254"
                               class="w-full px-3 py-2 rounded-lg border border-slate-300">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Teléfono Móvil</label>
                        <input type="text" id="edit-cliente-telefono" name="telefono" maxlength="30"
                               class="w-full px-3 py-2 rounded-lg border border-slate-300">
                    </div>
                </div>

                <label class="flex items-start gap-2.5 p-3 rounded-xl bg-blue-50/70 border border-blue-200 cursor-pointer">
                    <input type="checkbox" id="edit-cliente-ofertas" name="acepta_ofertas" value="1" class="mt-0.5 rounded border-slate-300 text-[#1E40AF]">
                    <span class="text-[11px] text-slate-700 leading-relaxed">
                        <strong>Suscripción comercial Opt-in activa:</strong> Autoriza envío de promociones y descuentos del Club.
                    </span>
                </label>

                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="document.getElementById('modal-editar-cliente').classList.add('hidden')"
                            class="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 font-semibold">Cancelar</button>
                    <button type="submit" class="px-4 py-2 rounded-lg bg-[#1E40AF] hover:bg-blue-800 text-white font-bold shadow-sm">
                        Guardar Cambios
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Emitir Campaña de Ofertas a Suscriptores Opt-in (Exclusivo Administrador) -->
    <div id="modal-campana-ofertas" class="hidden fixed inset-0 z-50 bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-lg w-full border border-slate-200 shadow-2xl overflow-hidden">
            <div class="bg-gradient-to-r from-[#0F172A] to-emerald-800 text-white px-5 py-4 flex items-center justify-between">
                <div>
                    <h3 class="font-bold text-sm">📣 Despachar Campaña de Ofertas Club FarmaNet</h3>
                    <p class="text-[11px] text-emerald-200">Se enviará únicamente a clientes activos con consentimiento Opt-in</p>
                </div>
                <button type="button" onclick="document.getElementById('modal-campana-ofertas').classList.add('hidden')" class="text-emerald-200 hover:text-white font-bold">✕</button>
            </div>

            <form action="{{ route('clientes.offers.send') }}" method="POST" class="p-5 space-y-3.5 text-xs">
                @csrf
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Segmento de Convenio Destinatario</label>
                    <select name="id_convenio_destino" class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white font-semibold">
                        <option value="">Todos los suscriptores Opt-in ({{ $suscriptoresOfertasCount }} clientes)</option>
                        @foreach($convenios as $conv)
                            <option value="{{ $conv->id_convenio }}">Solo afiliados a {{ $conv->nombre_convenio }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Título de la Promoción *</label>
                    <input type="text" name="titulo_oferta" required minlength="5" maxlength="100"
                           value="Fin de Semana 2x1 en Dermocosmética + Descuento Club"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300 font-semibold">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Mensaje de Beneficio para el Afiliado *</label>
                    <textarea name="detalle_oferta" rows="3" required minlength="10" maxlength="600"
                              class="w-full px-3 py-2 rounded-lg border border-slate-300 leading-relaxed">Disfruta 2x1 en toda la línea de cuidado facial, dermocosmética y protección solar presentando tu RUT en caja, además de tus descuentos directos en productos afiliados.</textarea>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Texto de Vigencia</label>
                    <input type="text" name="vigencia_texto" maxlength="80"
                           value="Válido sábado y domingo en sucursal presentando tu RUT"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300">
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="document.getElementById('modal-campana-ofertas').classList.add('hidden')"
                            class="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 font-semibold">Cancelar</button>
                    <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white font-bold shadow-sm">
                        Enviar Campaña Auditada &rarr;
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif

<script>
    function formatClubRut(input) {
        const clean = String(input.value || '').replace(/[^0-9kK]/g, '').toUpperCase().slice(0, 9);
        if (clean.length <= 1) {
            input.value = clean;
            return;
        }
        const body = clean.slice(0, -1).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        const dv = clean.slice(-1);
        input.value = `${body}-${dv}`;
    }

    function openEditarClienteModal(cliente) {
        const modal = document.getElementById('modal-editar-cliente');
        const form = document.getElementById('form-editar-cliente');
        if (!modal || !form) return;

        form.action = cliente.action_url;
        document.getElementById('edit-cliente-rut-label').textContent = 'RUT ' + (cliente.rut || '');
        document.getElementById('edit-cliente-nombre').value = cliente.nombre_completo || '';
        document.getElementById('edit-cliente-email').value = cliente.email || '';
        document.getElementById('edit-cliente-telefono').value = cliente.telefono || '';
        document.getElementById('edit-cliente-alianza').value = cliente.alianza_asociacion || '';
        document.getElementById('edit-cliente-activo').value = cliente.activo ? '1' : '0';
        if (cliente.id_convenio) {
            document.getElementById('edit-cliente-convenio').value = String(cliente.id_convenio);
        }
        document.getElementById('edit-cliente-ofertas').checked = Boolean(cliente.acepta_ofertas);

        modal.classList.remove('hidden');
    }
</script>
@endsection
