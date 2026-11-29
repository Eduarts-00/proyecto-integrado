@extends('layouts.app')

@section('title', 'Gestión de Convenios de Salud — FarmaNet Pro')

@section('content')
@php
    $canManageConvenios = auth()->user()?->hasPermission('convenios.manage') ?? false;
    $categoriasCatalogo = collect($medicamentosCatalogo ?? [])
        ->pluck('categoria')
        ->filter()
        ->unique()
        ->sort()
        ->values();
@endphp

<div class="space-y-5">

    <!-- Cabecera Pantalla 3 -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Gestión de Convenios de Salud y Vademécum</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Administración de convenios institucionales, porcentajes de bonificación, vigencia y asignación de medicamentos adheridos.
            </p>
        </div>

        @if($canManageConvenios)
            <button type="button" onclick="openNuevoConvenioModal()"
                    class="px-4 py-2.5 rounded-lg bg-[#1E40AF] hover:bg-blue-800 text-white text-xs font-bold shadow-sm transition">
                + Nuevo Convenio
            </button>
        @else
            <span class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-slate-100 border border-slate-200 text-slate-600 text-xs font-semibold">
                🔒 Modo Consulta ({{ auth()->user()?->role_label }}) — Edición exclusiva Administrador
            </span>
        @endif
    </div>

    <!-- Barra de Filtros por Estado y Fechas de Vigencia -->
    <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
        <form action="{{ route('convenios.index') }}" method="GET" class="flex flex-wrap items-end gap-3 text-xs">
            <div>
                <label class="block font-bold text-slate-600 mb-1">Estado de Vigencia</label>
                <select name="estado" class="px-3 py-2 rounded-lg border border-slate-300 bg-white">
                    <option value="todos" {{ ($filtroEstado ?? 'todos') === 'todos' ? 'selected' : '' }}>Todos los convenios</option>
                    <option value="vigentes" {{ ($filtroEstado ?? '') === 'vigentes' ? 'selected' : '' }}>Solo vigentes hoy</option>
                    <option value="programados" {{ ($filtroEstado ?? '') === 'programados' ? 'selected' : '' }}>Programados</option>
                    <option value="vencidos" {{ ($filtroEstado ?? '') === 'vencidos' ? 'selected' : '' }}>Vencidos por fecha</option>
                    <option value="deshabilitados" {{ ($filtroEstado ?? '') === 'deshabilitados' ? 'selected' : '' }}>Deshabilitados</option>
                </select>
            </div>
            <div>
                <label class="block font-bold text-slate-600 mb-1">Vigentes desde</label>
                <input type="date" name="desde" value="{{ $fechaDesde ?? '' }}"
                       min="2020-01-01" max="{{ now()->addYears(5)->toDateString() }}"
                       class="px-3 py-1.5 rounded-lg border border-slate-300 font-mono-code">
            </div>
            <div>
                <label class="block font-bold text-slate-600 mb-1">Vigentes hasta</label>
                <input type="date" name="hasta" value="{{ $fechaHasta ?? '' }}"
                       min="2020-01-01" max="{{ now()->addYears(5)->toDateString() }}"
                       class="px-3 py-1.5 rounded-lg border border-slate-300 font-mono-code">
            </div>
            <div class="flex items-center gap-2">
                <button type="submit" class="px-4 py-2 rounded-lg bg-[#1E40AF] hover:bg-blue-800 text-white font-bold transition">
                    Filtrar por Fechas
                </button>
                @if(($filtroEstado ?? 'todos') !== 'todos' || !empty($fechaDesde) || !empty($fechaHasta))
                    <a href="{{ route('convenios.index') }}" class="px-3 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50">
                        Limpiar
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Tabla de Convenios -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-200 text-[11px] font-bold uppercase text-slate-400 bg-slate-50/60">
                        <th class="py-3.5 px-5">Nombre del Convenio</th>
                        <th class="py-3.5 px-4 text-center">Bonificación (%)</th>
                        <th class="py-3.5 px-5">Medicamentos Cubiertos (Vademécum)</th>
                        <th class="py-3.5 px-4 text-center">Período de Vigencia</th>
                        <th class="py-3.5 px-4 text-center">Estado</th>
                        <th class="py-3.5 px-5 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody data-paginate-size="10" data-paginate-label="convenios de salud" class="divide-y divide-slate-100 text-xs">
                    @forelse($convenios as $conv)
                        @php
                            $pct = (float) $conv->porcentaje_descuento;
                            $estadoVigencia = $conv->estado_vigencia;
                            $medsAdheridos = $conv->medicamentos->sortBy('nombre_comercial')->values();
                            $totalMedsConv = $medsAdheridos->count();
                            $limiteInicial = 6;
                            $badgeClass = match (true) {
                                $pct >= 80 => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                $pct >= 40 => 'bg-blue-50 text-blue-700 border-blue-200',
                                $pct > 0 => 'bg-amber-50 text-amber-700 border-amber-200',
                                default => 'bg-slate-100 text-slate-500 border-slate-200',
                            };
                            $estadoBadgeClass = match ($estadoVigencia) {
                                'VIGENTE' => 'bg-emerald-100 text-emerald-800',
                                'PROGRAMADO' => 'bg-blue-100 text-blue-800',
                                'VENCIDO' => 'bg-amber-100 text-amber-800',
                                default => 'bg-red-100 text-red-700',
                            };
                            $convJsonData = [
                                'id_convenio' => $conv->id_convenio,
                                'nombre_convenio' => $conv->nombre_convenio,
                                'porcentaje_descuento' => $pct,
                                'aplica_todo_catalogo' => $conv->aplica_todo_catalogo ? '1' : '0',
                                'medicamentos_ids' => $medsAdheridos->pluck('id_medicamento')->values()->all(),
                                'fecha_inicio' => $conv->fecha_inicio?->format('Y-m-d') ?? '',
                                'fecha_fin' => $conv->fecha_fin?->format('Y-m-d') ?? '',
                                'activo' => $conv->activo ? '1' : '0',
                                'estado_vigencia' => $estadoVigencia,
                            ];
                        @endphp
                        <tr class="hover:bg-slate-50/80 {{ $estadoVigencia !== 'VIGENTE' ? 'bg-slate-50/60 opacity-80' : '' }}">
                            <td class="py-3.5 px-5 align-top">
                                <div class="font-bold {{ $conv->activo ? 'text-slate-900' : 'text-slate-400 line-through' }}">
                                    {{ $conv->nombre_convenio }}
                                </div>
                                @if($pct > 0)
                                    <div class="text-[11px] text-slate-400 mt-0.5">
                                        Ej. en $10.000 cubiertos &rarr; <span class="text-emerald-700 font-semibold">ahorra ${{ number_format($conv->calcularAhorroEjemplo(10000), 0, ',', '.') }}</span>
                                    </div>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-center align-top">
                                <span class="inline-block px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $badgeClass }}">
                                    {{ number_format($pct, 0) }}%
                                </span>
                            </td>
                            <td class="py-3.5 px-5 max-w-lg align-top">
                                @if($pct <= 0)
                                    <span class="text-slate-400 text-[11px]">Venta particular sin bonificación</span>
                                @elseif($conv->aplica_todo_catalogo)
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md bg-blue-50 text-[#1E40AF] border border-blue-200 text-[11px] font-semibold">
                                            🌐 Todo el catálogo ({{ count($medicamentosCatalogo ?? []) }} productos)
                                        </span>
                                        <button type="button"
                                                onclick="openVerVademecumModal({{ json_encode($convJsonData) }})"
                                                class="text-[11px] font-bold text-[#1E40AF] hover:underline">
                                            Ver productos y precios &rarr;
                                        </button>
                                    </div>
                                @else
                                    <div class="space-y-1.5">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-indigo-50 text-indigo-800 border border-indigo-200 text-[10px] font-bold">
                                                💊 {{ $totalMedsConv }} medicamentos cubiertos
                                            </span>
                                            <button type="button"
                                                    onclick="openVerVademecumModal({{ json_encode($convJsonData) }})"
                                                    class="text-[11px] font-bold text-[#1E40AF] hover:underline">
                                                🔍 Ver listado y precios
                                            </button>
                                            @if($canManageConvenios)
                                                <span class="text-slate-300">|</span>
                                                <button type="button"
                                                        onclick="openEditConvenio({{ json_encode($convJsonData) }}, true)"
                                                        class="text-[11px] font-bold text-emerald-700 hover:underline">
                                                    + Agregar / Quitar
                                                </button>
                                            @endif
                                        </div>

                                        <!-- Primeros 6 medicamentos visibles -->
                                        <div class="flex flex-wrap gap-1 items-center">
                                            @forelse($medsAdheridos->take($limiteInicial) as $medItem)
                                                <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200 text-[10px] font-medium"
                                                      title="{{ $medItem->principio_activo }} ({{ $medItem->laboratorio }}) — Normal: ${{ number_format($medItem->precio_unitario, 0, ',', '.') }}">
                                                    {{ $medItem->nombre_comercial }}
                                                </span>
                                            @empty
                                                <span class="text-[10px] text-amber-600 font-semibold">Sin medicamentos asignados aún</span>
                                            @endforelse

                                            {{-- Resto de medicamentos desplegables con el botón "Ver más" --}}
                                            @if($totalMedsConv > $limiteInicial)
                                                <div id="extra-meds-conv-{{ $conv->id_convenio }}" class="hidden contents">
                                                    @foreach($medsAdheridos->slice($limiteInicial) as $medExtra)
                                                        <span class="px-2 py-0.5 rounded-md bg-blue-50/70 text-slate-800 border border-blue-200 text-[10px] font-medium"
                                                              title="{{ $medExtra->principio_activo }} ({{ $medExtra->laboratorio }}) — Normal: ${{ number_format($medExtra->precio_unitario, 0, ',', '.') }}">
                                                            {{ $medExtra->nombre_comercial }}
                                                        </span>
                                                    @endforeach
                                                </div>
                                                <button type="button"
                                                        id="btn-toggle-meds-conv-{{ $conv->id_convenio }}"
                                                        onclick="toggleInlineConvenioMeds({{ $conv->id_convenio }}, {{ $totalMedsConv - $limiteInicial }})"
                                                        class="px-2 py-0.5 rounded-md bg-[#1E40AF]/10 hover:bg-[#1E40AF]/20 text-[#1E40AF] border border-blue-300 text-[10px] font-extrabold transition cursor-pointer">
                                                    +{{ $totalMedsConv - $limiteInicial }} ver más &#9662;
                                                </button>
                                            @endif
                                        </div>
                                    </div>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-center font-mono-code text-[11px] text-slate-600 whitespace-nowrap align-top">
                                @if(! $conv->fecha_inicio && ! $conv->fecha_fin)
                                    <span class="text-slate-400 font-sans">Permanente</span>
                                @else
                                    <span>{{ $conv->fecha_inicio ? $conv->fecha_inicio->format('d-m-Y') : 'Desde inicio' }}</span>
                                    <span class="text-slate-400 mx-1">&rarr;</span>
                                    <span>{{ $conv->fecha_fin ? $conv->fecha_fin->format('d-m-Y') : 'Indefinido' }}</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-center align-top">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold {{ $estadoBadgeClass }}">
                                    {{ $estadoVigencia }}
                                </span>
                            </td>
                            <td class="py-3.5 px-5 text-right whitespace-nowrap align-top">
                                @if($pct <= 0)
                                    <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-400 text-[10px] font-semibold">
                                        Tarifa base
                                    </span>
                                @elseif($canManageConvenios)
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <button type="button"
                                                onclick="openEditConvenio({{ json_encode($convJsonData) }}, true)"
                                                class="px-2.5 py-1.5 rounded-lg border border-blue-200 bg-blue-50/70 hover:bg-blue-100 text-[#1E40AF] font-bold text-[11px] transition"
                                                title="Agregar o quitar medicamentos de este convenio">
                                            💊 Medicamentos
                                        </button>
                                        <button type="button"
                                                onclick="openEditConvenio({{ json_encode($convJsonData) }}, false)"
                                                class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-bold text-[11px] transition">
                                            Editar
                                        </button>
                                        <form action="{{ route('convenios.toggle_status', $conv->id_convenio) }}" method="POST" class="inline">
                                            @csrf
                                            @method('PATCH')
                                            @if($conv->activo)
                                                <button type="submit"
                                                        class="px-2.5 py-1.5 rounded-lg border border-red-200 bg-red-50/70 hover:bg-red-100 text-red-700 font-bold text-[11px] transition">
                                                    Deshabilitar
                                                </button>
                                            @else
                                                <button type="submit"
                                                        class="px-2.5 py-1.5 rounded-lg border border-emerald-200 bg-emerald-50/70 hover:bg-emerald-100 text-emerald-700 font-bold text-[11px] transition">
                                                    Habilitar
                                                </button>
                                            @endif
                                        </form>
                                    </div>
                                @else
                                    <button type="button"
                                            onclick="openVerVademecumModal({{ json_encode($convJsonData) }})"
                                            class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-blue-50 text-[#1E40AF] font-bold text-[11px] transition">
                                        Ver Vademécum
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-slate-400 text-xs">
                                No se encontraron convenios para el rango de fechas o estado seleccionado.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

<!-- ========================================================================= -->
<!-- MODAL DE CONSULTA RÁPIDA DE MEDICAMENTOS Y PRECIOS DEL CONVENIO           -->
<!-- ========================================================================= -->
<div id="modal-ver-vademecum" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-3xl w-full border border-slate-200 shadow-2xl overflow-hidden max-h-[90vh] flex flex-col">
        <div class="bg-[#0F172A] text-white px-6 py-4 flex items-center justify-between">
            <div>
                <div class="flex items-center gap-2">
                    <h3 id="ver-vad-titulo" class="font-bold text-sm">Vademécum del Convenio</h3>
                    <span id="ver-vad-pct" class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-500/20 text-emerald-300 border border-emerald-400/30">0%</span>
                </div>
                <p id="ver-vad-subtitulo" class="text-[11px] text-slate-300 mt-0.5">Listado de medicamentos adheridos y simulación de copago</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-ver-vademecum').classList.add('hidden')" class="text-slate-300 hover:text-white font-bold">✕</button>
        </div>

        <div class="p-4 bg-slate-50 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
            <div class="relative flex-1">
                <input type="text"
                       id="ver-vad-search"
                       oninput="renderVerVademecumList()"
                       placeholder="🔍 Buscar medicamento en este convenio por nombre, principio activo o laboratorio..."
                       class="w-full px-3.5 py-2 rounded-lg border border-slate-300 bg-white focus:border-[#1E40AF] outline-none">
            </div>
            @if($canManageConvenios)
                <button type="button"
                        id="btn-ver-a-editar-convenio"
                        class="px-3.5 py-2 rounded-lg bg-[#1E40AF] hover:bg-blue-800 text-white font-bold shrink-0 transition">
                    ⚙️ Agregar o Quitar Medicamentos
                </button>
            @endif
        </div>

        <div class="overflow-y-auto flex-1 divide-y divide-slate-100 text-xs" id="ver-vad-lista"></div>

        <div class="px-6 py-3 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-xs">
            <span id="ver-vad-contador" class="text-slate-500 font-semibold">0 medicamentos</span>
            <button type="button"
                    onclick="document.getElementById('modal-ver-vademecum').classList.add('hidden')"
                    class="px-4 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 font-bold">
                Cerrar
            </button>
        </div>
    </div>
</div>

@if($canManageConvenios)
<!-- ========================================================================= -->
<!-- MODAL NUEVO CONVENIO (CON GESTOR INTERACTIVO DE MEDICAMENTOS)             -->
<!-- ========================================================================= -->
<div id="modal-nuevo-convenio" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-3xl w-full border border-slate-200 shadow-2xl overflow-hidden max-h-[92vh] flex flex-col">
        <div class="bg-[#1E40AF] text-white px-6 py-4 flex items-center justify-between">
            <div>
                <h3 class="font-bold text-sm">+ Nuevo Convenio de Salud</h3>
                <p class="text-[11px] text-blue-100">Configura porcentaje de descuento, vigencia y selecciona fácilmente los medicamentos incluidos</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-nuevo-convenio').classList.add('hidden')" class="text-white font-bold">✕</button>
        </div>
        <form action="{{ route('convenios.store') }}" method="POST" class="p-6 space-y-4 text-xs overflow-y-auto flex-1">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                <div class="sm:col-span-2">
                    <label class="block font-bold text-slate-700 mb-1">Nombre del Convenio</label>
                    <input type="text" name="nombre_convenio" required placeholder="Ej: Isapre Vida Tres"
                           minlength="3" maxlength="80"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Bonificación (%)</label>
                    <input type="number" id="nuevo-pct-convenio" name="porcentaje_descuento" min="0" max="100" step="1" value="35" required
                           oninput="refreshVademecumManager('nuevo')"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300 font-mono-code font-bold">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Cobertura</label>
                    <select id="nuevo-aplica-todo" name="aplica_todo_catalogo" onchange="toggleVademecumBox('nuevo')"
                            class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white font-semibold text-slate-800">
                        <option value="0" selected>💊 Vademécum específico</option>
                        <option value="1">🌐 Todo el catálogo</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Fecha de Inicio</label>
                    <input type="date" name="fecha_inicio" value="{{ now()->toDateString() }}"
                           min="2020-01-01" max="{{ now()->addYears(5)->toDateString() }}"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300 font-mono-code">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Fecha de Término</label>
                    <input type="date" name="fecha_fin" value="{{ now()->addYear()->toDateString() }}"
                           min="{{ now()->toDateString() }}" max="{{ now()->addYears(5)->toDateString() }}"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300 font-mono-code">
                </div>
            </div>

            <!-- Gestor Inteligente de Medicamentos del Convenio (Nuevo) -->
            <div id="nuevo-vademecum-box" class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span class="font-bold text-slate-800">💊 Medicamentos en este Convenio</span>
                        <span id="nuevo-selected-badge" class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-[#1E40AF] text-white">0 seleccionados</span>
                    </div>
                    <div class="flex items-center gap-2 text-[11px]">
                        <button type="button" onclick="bulkSelectVisibleMeds('nuevo', true)" class="px-2.5 py-1 rounded-md bg-blue-50 hover:bg-blue-100 text-[#1E40AF] border border-blue-200 font-bold transition">
                            + Agregar visibles
                        </button>
                        <button type="button" onclick="bulkSelectVisibleMeds('nuevo', false)" class="px-2.5 py-1 rounded-md bg-white hover:bg-red-50 text-slate-600 hover:text-red-700 border border-slate-300 font-semibold transition">
                            ✕ Quitar visibles
                        </button>
                    </div>
                </div>

                <!-- Buscador + Filtro por Categoría + Pestañas (Todos / En convenio / No incluidos) -->
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2">
                    <div class="sm:col-span-5">
                        <input type="text" id="nuevo-med-search" oninput="refreshVademecumManager('nuevo')"
                               placeholder="🔍 Buscar medicamento, principio activo o lab..."
                               class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white outline-none focus:border-[#1E40AF]">
                    </div>
                    <div class="sm:col-span-3">
                        <select id="nuevo-med-category" onchange="refreshVademecumManager('nuevo')"
                                class="w-full px-2.5 py-2 rounded-lg border border-slate-300 bg-white text-slate-700">
                            <option value="">Todas las categorías</option>
                            @foreach($categoriasCatalogo as $cat)
                                <option value="{{ $cat }}">{{ $cat }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-4 flex rounded-lg border border-slate-300 bg-white p-0.5 text-[11px]">
                        <button type="button" data-tab-btn="nuevo-all" onclick="setVademecumTab('nuevo', 'all')"
                                class="flex-1 py-1.5 rounded-md font-bold bg-[#1E40AF] text-white transition">
                            Todos
                        </button>
                        <button type="button" data-tab-btn="nuevo-included" onclick="setVademecumTab('nuevo', 'included')"
                                class="flex-1 py-1.5 rounded-md font-bold text-slate-600 hover:text-slate-900 transition">
                            ✓ Incluidos
                        </button>
                        <button type="button" data-tab-btn="nuevo-excluded" onclick="setVademecumTab('nuevo', 'excluded')"
                                class="flex-1 py-1.5 rounded-md font-bold text-slate-600 hover:text-slate-900 transition">
                            ➕ No incl.
                        </button>
                    </div>
                </div>

                <!-- Lista Interactiva de Medicamentos -->
                <div class="max-h-64 overflow-y-auto border border-slate-200 rounded-xl bg-white divide-y divide-slate-100">
                    @foreach($medicamentosCatalogo ?? [] as $med)
                        <label class="nuevo-med-row flex items-center justify-between px-3.5 py-2 hover:bg-blue-50/40 cursor-pointer transition"
                               data-id="{{ $med->id_medicamento }}"
                               data-name="{{ strtolower($med->nombre_comercial . ' ' . $med->principio_activo . ' ' . $med->laboratorio . ' ' . $med->codigo_barras) }}"
                               data-category="{{ $med->categoria }}"
                               data-price="{{ (float) $med->precio_unitario }}">
                            <div class="flex items-center gap-2.5 min-w-0 pr-2">
                                <input type="checkbox" name="medicamentos_ids[]" value="{{ $med->id_medicamento }}" checked
                                       onchange="refreshVademecumManager('nuevo')"
                                       class="nuevo-med-check rounded border-slate-300 text-[#1E40AF] w-4 h-4 shrink-0">
                                <div class="min-w-0">
                                    <div class="font-bold text-slate-800 truncate">{{ $med->nombre_comercial }}</div>
                                    <div class="text-[10px] text-slate-400 truncate">
                                        {{ $med->principio_activo }} • {{ $med->laboratorio }}
                                        @if($med->categoria)
                                            • <span class="text-slate-500">{{ $med->categoria }}</span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                            <div class="flex items-center gap-2.5 shrink-0">
                                <div class="text-right font-mono-code">
                                    <span class="text-[10px] text-slate-400 line-through mr-1">${{ number_format($med->precio_unitario, 0, ',', '.') }}</span>
                                    <span class="nuevo-price-preview font-extrabold text-emerald-700">${{ number_format($med->precio_unitario * 0.65, 0, ',', '.') }}</span>
                                </div>
                                <span class="nuevo-status-pill px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">
                                    ✓ Incluido
                                </span>
                            </div>
                        </label>
                    @endforeach
                    <div id="nuevo-med-empty" class="hidden py-6 text-center text-slate-400 text-xs">
                        No hay medicamentos que coincidan con el filtro seleccionado.
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                <button type="button" onclick="document.getElementById('modal-nuevo-convenio').classList.add('hidden')"
                        class="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 font-semibold">Cancelar</button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-[#1E40AF] hover:bg-blue-800 text-white font-bold shadow-sm">
                    Guardar Convenio
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL EDITAR CONVENIO Y AGREGAR / QUITAR MEDICAMENTOS DEL VADEMÉCUM       -->
<!-- ========================================================================= -->
<div id="modal-editar-convenio" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-3xl w-full border border-slate-200 shadow-2xl overflow-hidden max-h-[92vh] flex flex-col">
        <div class="bg-[#0F172A] text-white px-6 py-4 flex items-center justify-between">
            <div>
                <h3 id="edit-modal-title" class="font-bold text-sm">Editar Convenio y Medicamentos Cubiertos</h3>
                <p class="text-[11px] text-slate-300">Agrega o quita medicamentos del convenio usando el buscador, categorías o pestañas</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-editar-convenio').classList.add('hidden')" class="text-white font-bold">✕</button>
        </div>
        <form id="form-editar-convenio" method="POST" class="p-6 space-y-4 text-xs overflow-y-auto flex-1">
            @csrf
            @method('PUT')
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                <div class="sm:col-span-2">
                    <label class="block font-bold text-slate-700 mb-1">Nombre del Convenio</label>
                    <input type="text" id="edit-nombre-convenio" name="nombre_convenio" required
                           minlength="3" maxlength="80"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Bonificación (%)</label>
                    <input type="number" id="edit-pct-convenio" name="porcentaje_descuento" min="0" max="100" step="1" required
                           oninput="refreshVademecumManager('edit')"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300 font-mono-code font-bold">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Estado</label>
                    <select id="edit-activo-convenio" name="activo"
                            class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white font-semibold">
                        <option value="1">Activo</option>
                        <option value="0">Deshabilitado</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Cobertura de Productos</label>
                    <select id="edit-aplica-todo" name="aplica_todo_catalogo" onchange="toggleVademecumBox('edit')"
                            class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white font-semibold text-slate-800">
                        <option value="0">💊 Selección de medicamentos específicos</option>
                        <option value="1">🌐 Todos los medicamentos de la farmacia</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Fecha de Inicio</label>
                    <input type="date" id="edit-fecha-inicio" name="fecha_inicio"
                           min="2020-01-01" max="{{ now()->addYears(5)->toDateString() }}"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300 font-mono-code">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Fecha de Término</label>
                    <input type="date" id="edit-fecha-fin" name="fecha_fin"
                           min="2020-01-01" max="{{ now()->addYears(5)->toDateString() }}"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300 font-mono-code">
                </div>
            </div>

            <!-- Gestor Inteligente de Medicamentos del Convenio (Editar) -->
            <div id="edit-vademecum-box" class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span class="font-bold text-slate-800">💊 Medicamentos Cubiertos por este Convenio</span>
                        <span id="edit-selected-badge" class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-[#1E40AF] text-white">0 seleccionados</span>
                    </div>
                    <div class="flex items-center gap-2 text-[11px]">
                        <button type="button" onclick="bulkSelectVisibleMeds('edit', true)" class="px-2.5 py-1 rounded-md bg-blue-50 hover:bg-blue-100 text-[#1E40AF] border border-blue-200 font-bold transition">
                            + Agregar visibles
                        </button>
                        <button type="button" onclick="bulkSelectVisibleMeds('edit', false)" class="px-2.5 py-1 rounded-md bg-white hover:bg-red-50 text-slate-600 hover:text-red-700 border border-slate-300 font-semibold transition">
                            ✕ Quitar visibles
                        </button>
                    </div>
                </div>

                <!-- Píldoras de acceso rápido de medicamentos actualmente incluidos (1 clic en ✕ para quitar) -->
                <div id="edit-pills-wrapper" class="p-2.5 rounded-lg bg-white border border-slate-200 max-h-24 overflow-y-auto">
                    <div id="edit-selected-pills" class="flex flex-wrap gap-1.5"></div>
                </div>

                <!-- Buscador + Filtro por Categoría + Pestañas (Todos / En convenio / No incluidos) -->
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2">
                    <div class="sm:col-span-5">
                        <input type="text" id="edit-med-search" oninput="refreshVademecumManager('edit')"
                               placeholder="🔍 Buscar medicamento para agregar o quitar..."
                               class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white outline-none focus:border-[#1E40AF]">
                    </div>
                    <div class="sm:col-span-3">
                        <select id="edit-med-category" onchange="refreshVademecumManager('edit')"
                                class="w-full px-2.5 py-2 rounded-lg border border-slate-300 bg-white text-slate-700">
                            <option value="">Todas las categorías</option>
                            @foreach($categoriasCatalogo as $cat)
                                <option value="{{ $cat }}">{{ $cat }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-4 flex rounded-lg border border-slate-300 bg-white p-0.5 text-[11px]">
                        <button type="button" data-tab-btn="edit-all" onclick="setVademecumTab('edit', 'all')"
                                class="flex-1 py-1.5 rounded-md font-bold bg-[#1E40AF] text-white transition">
                            Todos
                        </button>
                        <button type="button" data-tab-btn="edit-included" onclick="setVademecumTab('edit', 'included')"
                                class="flex-1 py-1.5 rounded-md font-bold text-slate-600 hover:text-slate-900 transition">
                            ✓ En convenio
                        </button>
                        <button type="button" data-tab-btn="edit-excluded" onclick="setVademecumTab('edit', 'excluded')"
                                class="flex-1 py-1.5 rounded-md font-bold text-slate-600 hover:text-slate-900 transition">
                            ➕ No incl.
                        </button>
                    </div>
                </div>

                <!-- Lista Interactiva de Medicamentos -->
                <div class="max-h-64 overflow-y-auto border border-slate-200 rounded-xl bg-white divide-y divide-slate-100">
                    @foreach($medicamentosCatalogo ?? [] as $med)
                        <label class="edit-med-row flex items-center justify-between px-3.5 py-2 hover:bg-blue-50/40 cursor-pointer transition"
                               data-id="{{ $med->id_medicamento }}"
                               data-title="{{ $med->nombre_comercial }}"
                               data-name="{{ strtolower($med->nombre_comercial . ' ' . $med->principio_activo . ' ' . $med->laboratorio . ' ' . $med->codigo_barras) }}"
                               data-category="{{ $med->categoria }}"
                               data-price="{{ (float) $med->precio_unitario }}">
                            <div class="flex items-center gap-2.5 min-w-0 pr-2">
                                <input type="checkbox" name="medicamentos_ids[]" value="{{ $med->id_medicamento }}"
                                       onchange="refreshVademecumManager('edit')"
                                       class="edit-med-check rounded border-slate-300 text-[#1E40AF] w-4 h-4 shrink-0">
                                <div class="min-w-0">
                                    <div class="font-bold text-slate-800 truncate">{{ $med->nombre_comercial }}</div>
                                    <div class="text-[10px] text-slate-400 truncate">
                                        {{ $med->principio_activo }} • {{ $med->laboratorio }}
                                        @if($med->categoria)
                                            • <span class="text-slate-500">{{ $med->categoria }}</span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                            <div class="flex items-center gap-2.5 shrink-0">
                                <div class="text-right font-mono-code">
                                    <span class="text-[10px] text-slate-400 line-through mr-1">${{ number_format($med->precio_unitario, 0, ',', '.') }}</span>
                                    <span class="edit-price-preview font-extrabold text-emerald-700">${{ number_format($med->precio_unitario, 0, ',', '.') }}</span>
                                </div>
                                <span class="edit-status-pill px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-500">
                                    + Agregar
                                </span>
                            </div>
                        </label>
                    @endforeach
                    <div id="edit-med-empty" class="hidden py-6 text-center text-slate-400 text-xs">
                        No hay medicamentos que coincidan con el filtro seleccionado.
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                <button type="button" onclick="document.getElementById('modal-editar-convenio').classList.add('hidden')"
                        class="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 font-semibold">Cancelar</button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-[#1E40AF] hover:bg-blue-800 text-white font-bold shadow-sm">
                    Guardar Cambios del Convenio
                </button>
            </div>
        </form>
    </div>
</div>
@endif

@php
    $catalogoJs = collect($medicamentosCatalogo ?? [])->map(fn ($m) => [
        'id' => (int) $m->id_medicamento,
        'nombre' => $m->nombre_comercial,
        'principio' => $m->principio_activo,
        'laboratorio' => $m->laboratorio,
        'categoria' => $m->categoria ?? 'General',
        'precio' => (float) $m->precio_unitario,
    ])->values();
@endphp

<script>
    const CATALOGO_CONVENIOS = @json($catalogoJs);
    const vademecumTabs = { nuevo: 'all', edit: 'all' };
    let currentViewedConvenio = null;

    function formatClpConv(val) {
        return '$' + Math.round(Number(val || 0)).toLocaleString('es-CL');
    }

    // Desplegar o contraer "+X ver más" directamente en la fila de la tabla de convenios
    function toggleInlineConvenioMeds(idConvenio, extraCount) {
        const box = document.getElementById('extra-meds-conv-' + idConvenio);
        const btn = document.getElementById('btn-toggle-meds-conv-' + idConvenio);
        if (!box || !btn) return;

        const isHidden = box.classList.contains('hidden');
        if (isHidden) {
            box.classList.remove('hidden');
            btn.innerHTML = '&#9652; Mostrar menos';
        } else {
            box.classList.add('hidden');
            btn.innerHTML = `+${extraCount} ver más &#9662;`;
        }
    }

    // Abrir modal de consulta detallada del Vademécum y precios con descuento
    function openVerVademecumModal(conv) {
        currentViewedConvenio = conv;
        const modal = document.getElementById('modal-ver-vademecum');
        if (!modal) return;

        document.getElementById('ver-vad-titulo').textContent = conv.nombre_convenio || 'Convenio';
        document.getElementById('ver-vad-pct').textContent = `-${Math.round(conv.porcentaje_descuento || 0)}% bonificación`;
        document.getElementById('ver-vad-subtitulo').textContent = conv.aplica_todo_catalogo === '1'
            ? 'Cobertura universal sobre todos los productos del catálogo de la farmacia'
            : 'Medicamentos adheridos al petitorio de este convenio';

        const searchInput = document.getElementById('ver-vad-search');
        if (searchInput) searchInput.value = '';

        const btnEdit = document.getElementById('btn-ver-a-editar-convenio');
        if (btnEdit) {
            btnEdit.onclick = function() {
                modal.classList.add('hidden');
                openEditConvenio(conv, true);
            };
        }

        renderVerVademecumList();
        modal.classList.remove('hidden');
    }

    function renderVerVademecumList() {
        if (!currentViewedConvenio) return;
        const listEl = document.getElementById('ver-vad-lista');
        const counterEl = document.getElementById('ver-vad-contador');
        const q = (document.getElementById('ver-vad-search')?.value || '').trim().toLowerCase();
        const pct = Number(currentViewedConvenio.porcentaje_descuento || 0);
        const aplicaTodo = currentViewedConvenio.aplica_todo_catalogo === '1';
        const idsSet = new Set((currentViewedConvenio.medicamentos_ids || []).map(Number));

        const items = CATALOGO_CONVENIOS.filter(m => {
            const included = aplicaTodo || idsSet.has(m.id);
            if (!included) return false;
            if (!q) return true;
            return (m.nombre + ' ' + m.principio + ' ' + m.laboratorio + ' ' + m.categoria).toLowerCase().includes(q);
        });

        if (counterEl) {
            counterEl.textContent = `Mostrando ${items.length} medicamento(s) cubierto(s)`;
        }

        if (items.length === 0) {
            listEl.innerHTML = `<div class="py-10 text-center text-slate-400">No se encontraron medicamentos cubiertos con ese criterio.</div>`;
            return;
        }

        listEl.innerHTML = items.map(m => {
            const dcto = Math.round(m.precio * (pct / 100));
            const copago = Math.max(0, m.precio - dcto);
            return `
                <div class="px-6 py-2.5 hover:bg-slate-50 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="font-bold text-slate-900">${m.nombre}</div>
                        <div class="text-[11px] text-slate-500">${m.principio} • <strong>${m.laboratorio}</strong> • ${m.categoria}</div>
                    </div>
                    <div class="text-right font-mono-code shrink-0">
                        <div class="text-[10px] text-slate-400 line-through">${formatClpConv(m.precio)}</div>
                        <div class="font-extrabold text-emerald-700">${formatClpConv(copago)} <span class="text-[10px] font-sans font-bold text-emerald-600">(Ahorra ${formatClpConv(dcto)})</span></div>
                    </div>
                </div>
            `;
        }).join('');
    }

    function toggleVademecumBox(prefix) {
        const selectEl = document.getElementById(prefix + '-aplica-todo');
        const boxEl = document.getElementById(prefix + '-vademecum-box');
        if (!selectEl || !boxEl) return;
        if (selectEl.value === '1') {
            boxEl.classList.add('hidden');
        } else {
            boxEl.classList.remove('hidden');
            refreshVademecumManager(prefix);
        }
    }

    function setVademecumTab(prefix, tab) {
        vademecumTabs[prefix] = tab;
        ['all', 'included', 'excluded'].forEach(t => {
            const btn = document.querySelector(`[data-tab-btn="${prefix}-${t}"]`);
            if (!btn) return;
            if (t === tab) {
                btn.className = 'flex-1 py-1.5 rounded-md font-bold bg-[#1E40AF] text-white transition';
            } else {
                btn.className = 'flex-1 py-1.5 rounded-md font-bold text-slate-600 hover:text-slate-900 transition';
            }
        });
        refreshVademecumManager(prefix);
    }

    function bulkSelectVisibleMeds(prefix, checked) {
        document.querySelectorAll('.' + prefix + '-med-row').forEach(row => {
            if (!row.classList.contains('hidden')) {
                const cb = row.querySelector('.' + prefix + '-med-check');
                if (cb) cb.checked = checked;
            }
        });
        refreshVademecumManager(prefix);
    }

    function uncheckSingleMedication(prefix, medId) {
        const row = document.querySelector(`.${prefix}-med-row[data-id="${medId}"]`);
        if (!row) return;
        const cb = row.querySelector('.' + prefix + '-med-check');
        if (cb) {
            cb.checked = false;
            refreshVademecumManager(prefix);
        }
    }

    function refreshVademecumManager(prefix) {
        const q = (document.getElementById(prefix + '-med-search')?.value || '').trim().toLowerCase();
        const cat = document.getElementById(prefix + '-med-category')?.value || '';
        const pct = Math.min(100, Math.max(0, Number(document.getElementById(prefix + '-pct-convenio')?.value || 0)));
        const activeTab = vademecumTabs[prefix] || 'all';

        let totalSelected = 0;
        let visibleCount = 0;
        const selectedPills = [];

        document.querySelectorAll('.' + prefix + '-med-row').forEach(row => {
            const cb = row.querySelector('.' + prefix + '-med-check');
            const isChecked = cb ? cb.checked : false;
            const price = Number(row.getAttribute('data-price') || 0);
            const medId = row.getAttribute('data-id');
            const medTitle = row.getAttribute('data-title') || '';

            if (isChecked) {
                totalSelected++;
                if (medTitle) {
                    selectedPills.push({ id: medId, title: medTitle });
                }
            }

            // Actualizar vista previa de precio con descuento y etiqueta de estado
            const priceEl = row.querySelector('.' + prefix + '-price-preview');
            if (priceEl) {
                const discounted = Math.max(0, Math.round(price * (1 - pct / 100)));
                priceEl.textContent = formatClpConv(discounted);
            }

            const pillEl = row.querySelector('.' + prefix + '-status-pill');
            if (pillEl) {
                if (isChecked) {
                    pillEl.textContent = '✓ En convenio';
                    pillEl.className = prefix + '-status-pill px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800';
                    row.classList.add('bg-emerald-50/25');
                } else {
                    pillEl.textContent = '+ Agregar';
                    pillEl.className = prefix + '-status-pill px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-500';
                    row.classList.remove('bg-emerald-50/25');
                }
            }

            const rowName = row.getAttribute('data-name') || '';
            const rowCat = row.getAttribute('data-category') || '';
            const matchQ = !q || rowName.includes(q);
            const matchCat = !cat || rowCat === cat;
            const matchTab = activeTab === 'all'
                || (activeTab === 'included' && isChecked)
                || (activeTab === 'excluded' && !isChecked);

            if (matchQ && matchCat && matchTab) {
                row.classList.remove('hidden');
                visibleCount++;
            } else {
                row.classList.add('hidden');
            }
        });

        const badgeEl = document.getElementById(prefix + '-selected-badge');
        if (badgeEl) {
            badgeEl.textContent = `${totalSelected} medicamento(s) en convenio`;
        }

        const emptyEl = document.getElementById(prefix + '-med-empty');
        if (emptyEl) {
            emptyEl.classList.toggle('hidden', visibleCount > 0);
        }

        // Renderizar píldoras removibles en el modal de edición
        if (prefix === 'edit') {
            const pillsBox = document.getElementById('edit-selected-pills');
            const pillsWrap = document.getElementById('edit-pills-wrapper');
            if (pillsBox && pillsWrap) {
                if (selectedPills.length === 0) {
                    pillsBox.innerHTML = `<span class="text-[11px] text-amber-700 font-semibold">Ningún medicamento seleccionado. Marca los medicamentos en la lista inferior para incluirlos en este convenio.</span>`;
                } else {
                    pillsBox.innerHTML = selectedPills.map(p => `
                        <button type="button"
                                onclick="uncheckSingleMedication('edit', '${p.id}')"
                                title="Haz clic para quitar ${p.title} de este convenio"
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-blue-50 hover:bg-red-50 text-[#1E40AF] hover:text-red-700 border border-blue-200 hover:border-red-300 text-[10px] font-bold transition">
                            <span>${p.title}</span>
                            <span>✕</span>
                        </button>
                    `).join('');
                }
            }
        }
    }

    function openNuevoConvenioModal() {
        const modal = document.getElementById('modal-nuevo-convenio');
        if (!modal) return;
        const search = document.getElementById('nuevo-med-search');
        if (search) search.value = '';
        const cat = document.getElementById('nuevo-med-category');
        if (cat) cat.value = '';
        setVademecumTab('nuevo', 'all');
        refreshVademecumManager('nuevo');
        modal.classList.remove('hidden');
    }

    function openEditConvenio(conv, focusMeds = false) {
        document.getElementById('form-editar-convenio').action = '/convenios/' + conv.id_convenio;
        document.getElementById('edit-nombre-convenio').value = conv.nombre_convenio || '';
        document.getElementById('edit-pct-convenio').value = conv.porcentaje_descuento ?? 0;
        document.getElementById('edit-fecha-inicio').value = conv.fecha_inicio || '';
        document.getElementById('edit-fecha-fin').value = conv.fecha_fin || '';
        document.getElementById('edit-activo-convenio').value = String(conv.activo ?? '1');
        document.getElementById('edit-aplica-todo').value = String(conv.aplica_todo_catalogo ?? '0');

        const selectedIds = (conv.medicamentos_ids || []).map(Number);
        document.querySelectorAll('.edit-med-check').forEach(cb => {
            cb.checked = selectedIds.includes(Number(cb.value));
        });

        const search = document.getElementById('edit-med-search');
        if (search) search.value = '';
        const cat = document.getElementById('edit-med-category');
        if (cat) cat.value = '';

        setVademecumTab('edit', 'all');
        toggleVademecumBox('edit');
        document.getElementById('modal-editar-convenio').classList.remove('hidden');

        if (focusMeds && search) {
            setTimeout(() => search.focus(), 80);
        }
    }
</script>
@endsection
