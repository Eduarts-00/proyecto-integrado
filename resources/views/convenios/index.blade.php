@extends('layouts.app')

@section('title', 'Convenios y Descuentos de Afiliación — FarmaNet Pro')

@section('content')
@php
    $canManageConvenios = auth()->user()?->hasPermission('convenios.manage') ?? false;
    $categoriasCatalogo = collect($medicamentosCatalogo ?? [])
        ->pluck('categoria')
        ->filter()
        ->unique()
        ->sort()
        ->values();

    $buildConvJson = function (\App\Models\HealthAgreement $c) {
        $meds = $c->medicamentos->sortBy('nombre_comercial')->values();
        $especificos = [];
        foreach ($meds as $m) {
            if ($m->pivot?->porcentaje_especifico !== null) {
                $especificos[(int) $m->id_medicamento] = (float) $m->pivot->porcentaje_especifico;
            }
        }

        return [
            'id_convenio' => $c->id_convenio,
            'nombre_convenio' => $c->nombre_convenio,
            'porcentaje_descuento' => (float) $c->porcentaje_descuento,
            'aplica_todo_catalogo' => $c->aplica_todo_catalogo ? '1' : '0',
            'es_afiliacion_farmacia' => $c->es_afiliacion_farmacia ? '1' : '0',
            'medicamentos_ids' => $meds->pluck('id_medicamento')->map(fn ($v) => (int) $v)->values()->all(),
            'porcentajes_especificos' => $especificos,
            'fecha_inicio' => $c->fecha_inicio?->format('Y-m-d') ?? '',
            'fecha_fin' => $c->fecha_fin?->format('Y-m-d') ?? '',
            'activo' => $c->activo ? '1' : '0',
            'estado_vigencia' => $c->estado_vigencia,
        ];
    };
@endphp

<div class="space-y-5">

    <!-- Cabecera Principal -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Convenios de Salud y Descuentos de Afiliación</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Administra los productos con descuento para afiliados de la farmacia y los vademécums institucionales (Fonasa, GES/AUGE, Isapres).
            </p>
        </div>

        @if($canManageConvenios)
            <div class="flex flex-wrap items-center gap-2">
                <form action="{{ route('convenios.sync_official') }}" method="POST">
                    @csrf
                    <button type="submit"
                            title="Consulta en tiempo real datos.gob.cl (MINSAL/ISP D.S. N° 500) y actualiza los petitorios institucionales"
                            class="px-3.5 py-2.5 rounded-xl border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 text-emerald-900 text-xs font-bold shadow-2xs transition flex items-center gap-1.5">
                        <span>🌐</span>
                        <span>Actualizar Convenios Oficiales (Tiempo Real)</span>
                    </button>
                </form>

                <button type="button" onclick="openNuevoConvenioModal()"
                        class="px-4 py-2.5 rounded-xl bg-[#1E40AF] hover:bg-blue-800 text-white text-xs font-bold shadow-sm transition">
                    + Nuevo Convenio
                </button>
            </div>
        @else
            <span class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-slate-100 border border-slate-200 text-slate-600 text-xs font-semibold">
                🔒 Modo Consulta ({{ auth()->user()?->role_label }}) — Edición exclusiva Administrador
            </span>
        @endif
    </div>

    <!-- Filtros de Convenios -->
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
                    Filtrar
                </button>
                @if(($filtroEstado ?? 'todos') !== 'todos' || !empty($fechaDesde) || !empty($fechaHasta))
                    <a href="{{ route('convenios.index') }}" class="px-3 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50">
                        Limpiar
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Tabla Única de Convenios -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-200 text-[11px] font-bold uppercase text-slate-400 bg-slate-50/60">
                        <th class="py-3.5 px-5">Nombre del Convenio</th>
                        <th class="py-3.5 px-4 text-center">Bonificación</th>
                        <th class="py-3.5 px-5">Productos Cubiertos (Vademécum)</th>
                        <th class="py-3.5 px-4 text-center">Vigencia</th>
                        <th class="py-3.5 px-4 text-center">Estado</th>
                        <th class="py-3.5 px-5 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody data-paginate-size="10" data-paginate-label="convenios" class="divide-y divide-slate-100 text-xs">
                    @forelse($convenios as $conv)
                        @php
                            $pct = (float) $conv->porcentaje_descuento;
                            $estadoVigencia = $conv->estado_vigencia;
                            $medsAdheridos = $conv->medicamentos->sortBy('nombre_comercial')->values();
                            $totalMedsConv = $medsAdheridos->count();
                            $limiteInicial = 5;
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
                            $convJsonData = $buildConvJson($conv);
                        @endphp
                        <tr class="hover:bg-slate-50/80 {{ $estadoVigencia !== 'VIGENTE' ? 'bg-slate-50/60 opacity-80' : '' }}">
                            <td class="py-3.5 px-5 align-top">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="font-bold {{ $conv->activo ? 'text-slate-900' : 'text-slate-400 line-through' }}">
                                        {{ $conv->nombre_convenio }}
                                    </span>
                                    @if($conv->es_afiliacion_farmacia)
                                        <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-900 border border-amber-300 text-[9px] font-extrabold uppercase">
                                            ⭐ Propio Farmacia
                                        </span>
                                    @endif
                                </div>
                                @if($conv->ultima_sincronizacion_at)
                                    <div class="text-[10px] text-emerald-700 font-semibold mt-0.5">
                                        🌐 {{ $conv->fuente_datos ?? 'Datos oficiales' }} · {{ $conv->ultima_sincronizacion_at->format('d-m-Y H:i') }}
                                    </div>
                                @elseif($pct > 0)
                                    <div class="text-[11px] text-slate-400 mt-0.5">
                                        Ahorra ${{ number_format($conv->calcularAhorroEjemplo(10000), 0, ',', '.') }} por cada $10.000 cubiertos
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
                                    <span class="text-slate-400 text-[11px]">Tarifa particular sin bonificación</span>
                                @elseif($conv->aplica_todo_catalogo)
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md bg-blue-50 text-[#1E40AF] border border-blue-200 text-[11px] font-semibold">
                                            🌐 Todos los medicamentos
                                        </span>
                                        <button type="button"
                                                onclick="openVerVademecumModal({{ json_encode($convJsonData) }})"
                                                class="text-[11px] font-bold text-[#1E40AF] hover:underline">
                                            Ver precios &rarr;
                                        </button>
                                    </div>
                                @else
                                    <div class="space-y-1.5">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-indigo-50 text-indigo-800 border border-indigo-200 text-[10px] font-bold">
                                                💊 {{ $totalMedsConv }} {{ $conv->es_afiliacion_farmacia ? 'productos' : 'medicamentos' }}
                                            </span>
                                            <button type="button"
                                                    onclick="openVerVademecumModal({{ json_encode($convJsonData) }})"
                                                    class="text-[11px] font-bold text-[#1E40AF] hover:underline">
                                                Ver listado y precios
                                            </button>
                                        </div>

                                        <div class="flex flex-wrap gap-1 items-center">
                                            @forelse($medsAdheridos->take($limiteInicial) as $medItem)
                                                <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200 text-[10px] font-medium">
                                                    {{ $medItem->nombre_comercial }}
                                                </span>
                                            @empty
                                                <span class="text-[10px] text-amber-600 font-semibold">Sin medicamentos asignados</span>
                                            @endforelse

                                            @if($totalMedsConv > $limiteInicial)
                                                <div id="extra-meds-conv-{{ $conv->id_convenio }}" class="hidden contents">
                                                    @foreach($medsAdheridos->slice($limiteInicial) as $medExtra)
                                                        <span class="px-2 py-0.5 rounded-md bg-blue-50/70 text-slate-800 border border-blue-200 text-[10px] font-medium">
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
                                    <span>{{ $conv->fecha_inicio ? $conv->fecha_inicio->format('d-m-Y') : 'Inicio' }}</span>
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
                                        Base particular
                                    </span>
                                @elseif($canManageConvenios)
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <button type="button"
                                                @if($conv->es_afiliacion_farmacia) id="btn-gestionar-productos-afiliacion" @endif
                                                onclick="openEditConvenio({{ json_encode($convJsonData) }}, true)"
                                                class="px-2.5 py-1.5 rounded-lg border border-blue-200 bg-blue-50/70 hover:bg-blue-100 text-[#1E40AF] font-bold text-[11px] transition"
                                                title="Agregar o quitar productos cubiertos">
                                            💊 {{ $conv->es_afiliacion_farmacia ? 'Productos' : 'Medicamentos' }}
                                        </button>

                                        @if(! $conv->es_afiliacion_farmacia)
                                            <form action="{{ route('convenios.sync_official') }}" method="POST" class="inline">
                                                @csrf
                                                <input type="hidden" name="id_convenio" value="{{ $conv->id_convenio }}">
                                                <button type="submit"
                                                        title="Sincronizar este convenio con el registro oficial MINSAL/ISP"
                                                        class="px-2 py-1.5 rounded-lg border border-emerald-200 bg-emerald-50/70 hover:bg-emerald-100 text-emerald-800 font-bold text-[11px] transition">
                                                    🔄
                                                </button>
                                            </form>
                                        @endif

                                        <button type="button"
                                                onclick="openEditConvenio({{ json_encode($convJsonData) }}, false)"
                                                class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-bold text-[11px] transition">
                                            Editar
                                        </button>

                                        <form action="{{ route('convenios.toggle_status', $conv->id_convenio) }}" method="POST" class="inline">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit"
                                                    class="px-2.5 py-1.5 rounded-lg border font-bold text-[11px] transition {{ $conv->activo ? 'border-red-200 bg-red-50/70 hover:bg-red-100 text-red-700' : 'border-emerald-200 bg-emerald-50/70 hover:bg-emerald-100 text-emerald-700' }}">
                                                {{ $conv->activo ? 'Deshabilitar' : 'Habilitar' }}
                                            </button>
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
                                No se encontraron convenios para el filtro seleccionado.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

<!-- ========================================================================= -->
<!-- MODAL DE CONSULTA DE PRODUCTOS Y PRECIOS DEL CONVENIO                     -->
<!-- ========================================================================= -->
<div id="modal-ver-vademecum" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-3xl w-full border border-slate-200 shadow-2xl overflow-hidden max-h-[90vh] flex flex-col">
        <div class="bg-[#0F172A] text-white px-6 py-4 flex items-center justify-between">
            <div>
                <div class="flex items-center gap-2">
                    <h3 id="ver-vad-titulo" class="font-bold text-sm">Productos del Convenio</h3>
                    <span id="ver-vad-pct" class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-500/20 text-emerald-300 border border-emerald-400/30">0%</span>
                </div>
                <p id="ver-vad-subtitulo" class="text-[11px] text-slate-300 mt-0.5">Listado de productos adheridos y copago estimado</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-ver-vademecum').classList.add('hidden')" class="text-slate-300 hover:text-white font-bold">✕</button>
        </div>

        <div class="p-4 bg-slate-50 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
            <div class="relative flex-1">
                <input type="text"
                       id="ver-vad-search"
                       oninput="renderVerVademecumList()"
                       placeholder="🔍 Buscar por nombre comercial, principio activo o laboratorio..."
                       class="w-full px-3.5 py-2 rounded-lg border border-slate-300 bg-white focus:border-[#1E40AF] outline-none">
            </div>
            @if($canManageConvenios)
                <button type="button"
                        id="btn-ver-a-editar-convenio"
                        class="px-3.5 py-2 rounded-lg bg-[#1E40AF] hover:bg-blue-800 text-white font-bold shrink-0 transition">
                    ⚙️ Agregar o Quitar Productos
                </button>
            @endif
        </div>

        <div class="overflow-y-auto flex-1 divide-y divide-slate-100 text-xs" id="ver-vad-lista"></div>

        <div class="px-6 py-3 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-xs">
            <span id="ver-vad-contador" class="text-slate-500 font-semibold">0 productos</span>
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
<!-- MODAL NUEVO CONVENIO                                                      -->
<!-- ========================================================================= -->
<div id="modal-nuevo-convenio" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-3xl w-full border border-slate-200 shadow-2xl overflow-hidden max-h-[92vh] flex flex-col">
        <div class="bg-[#1E40AF] text-white px-6 py-4 flex items-center justify-between">
            <div>
                <h3 class="font-bold text-sm">+ Nuevo Convenio de Salud</h3>
                <p class="text-[11px] text-blue-100">Define bonificación base, vigencia y selecciona los medicamentos cubiertos</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-nuevo-convenio').classList.add('hidden')" class="text-white font-bold">✕</button>
        </div>
        <form action="{{ route('convenios.store') }}" method="POST" class="p-6 space-y-4 text-xs overflow-y-auto flex-1">
            @csrf
            <input type="hidden" name="aplica_todo_catalogo" value="0">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div class="sm:col-span-2">
                    <label class="block font-bold text-slate-700 mb-1">Nombre del Convenio</label>
                    <input type="text" name="nombre_convenio" required placeholder="Ej: Isapre Vida Tres"
                           minlength="3" maxlength="80"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Bonificación Base (%)</label>
                    <input type="number" id="nuevo-pct-convenio" name="porcentaje_descuento" min="0" max="100" step="1" value="35" required
                           oninput="refreshVademecumManager('nuevo')"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300 font-mono-code font-bold">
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
                                class="flex-1 py-1.5 rounded-md font-bold bg-[#1E40AF] text-white transition">Todos</button>
                        <button type="button" data-tab-btn="nuevo-included" onclick="setVademecumTab('nuevo', 'included')"
                                class="flex-1 py-1.5 rounded-md font-bold text-slate-600 hover:text-slate-900 transition">✓ Incluidos</button>
                        <button type="button" data-tab-btn="nuevo-excluded" onclick="setVademecumTab('nuevo', 'excluded')"
                                class="flex-1 py-1.5 rounded-md font-bold text-slate-600 hover:text-slate-900 transition">➕ No incl.</button>
                    </div>
                </div>

                <div class="max-h-64 overflow-y-auto border border-slate-200 rounded-xl bg-white divide-y divide-slate-100">
                    @foreach(($medicamentosCatalogo ?? collect())->where('es_medicamento', true) as $med)
                        <div class="nuevo-med-row flex items-center justify-between px-3.5 py-2 hover:bg-blue-50/40 transition"
                             data-id="{{ $med->id_medicamento }}"
                             data-es-med="1"
                             data-name="{{ strtolower($med->nombre_comercial . ' ' . $med->principio_activo . ' ' . $med->laboratorio . ' ' . $med->codigo_barras) }}"
                             data-category="{{ $med->categoria }}"
                             data-price="{{ (float) $med->precio_unitario }}">
                            <label class="flex items-center gap-2.5 min-w-0 pr-2 flex-1 cursor-pointer">
                                <input type="checkbox" name="medicamentos_ids[]" value="{{ $med->id_medicamento }}" checked
                                       onchange="refreshVademecumManager('nuevo')"
                                       class="nuevo-med-check rounded border-slate-300 text-[#1E40AF] w-4 h-4 shrink-0">
                                <div class="min-w-0">
                                    <div class="font-bold text-slate-800 truncate">{{ $med->nombre_comercial }}</div>
                                    <div class="text-[10px] text-slate-400 truncate">{{ $med->principio_activo }} • {{ $med->laboratorio }}</div>
                                </div>
                            </label>
                            <div class="flex items-center gap-2 shrink-0">
                                <div class="text-right font-mono-code">
                                    <span class="text-[10px] text-slate-400 line-through mr-1">${{ number_format($med->precio_unitario, 0, ',', '.') }}</span>
                                    <span class="nuevo-price-preview font-extrabold text-emerald-700">${{ number_format($med->precio_unitario * 0.65, 0, ',', '.') }}</span>
                                </div>
                                <span class="nuevo-status-pill px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">✓ Incluido</span>
                            </div>
                        </div>
                    @endforeach
                    <div id="nuevo-med-empty" class="hidden py-6 text-center text-slate-400 text-xs">
                        No hay medicamentos que coincidan con el filtro.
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
<!-- MODAL EDITAR CONVENIO Y GESTOR DE PRODUCTOS CON DESCUENTO                 -->
<!-- ========================================================================= -->
<div id="modal-editar-convenio" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-3xl w-full border border-slate-200 shadow-2xl overflow-hidden max-h-[92vh] flex flex-col">
        <div class="bg-[#0F172A] text-white px-6 py-4 flex items-center justify-between">
            <div>
                <h3 id="edit-modal-title" class="font-bold text-sm">Gestionar Convenio y Productos Cubiertos</h3>
                <p id="edit-modal-subtitle" class="text-[11px] text-slate-300">Marca o desmarca productos y define opcionalmente un % específico por ítem</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-editar-convenio').classList.add('hidden')" class="text-white font-bold">✕</button>
        </div>

        <form id="form-editar-convenio" method="POST" class="p-6 space-y-4 text-xs overflow-y-auto flex-1">
            @csrf
            @method('PUT')
            <input type="hidden" name="aplica_todo_catalogo" value="0">
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                <div class="sm:col-span-2">
                    <label class="block font-bold text-slate-700 mb-1">Nombre del Convenio / Programa</label>
                    <input type="text" id="edit-nombre-convenio" name="nombre_convenio" required
                           minlength="3" maxlength="80"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Descuento Base (%)</label>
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

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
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

            <!-- Gestor de Productos con Descuento -->
            <div id="edit-vademecum-box" class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span class="font-bold text-slate-800">🏷️ Productos Adheridos</span>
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

                <!-- Píldoras removibles con 1 clic -->
                <div id="edit-pills-wrapper" class="p-2.5 rounded-lg bg-white border border-slate-200 max-h-24 overflow-y-auto">
                    <div id="edit-selected-pills" class="flex flex-wrap gap-1.5"></div>
                </div>

                <!-- Buscador + Categoría + Pestañas -->
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2">
                    <div class="sm:col-span-5">
                        <input type="text" id="edit-med-search" oninput="refreshVademecumManager('edit')"
                               placeholder="🔍 Buscar producto para agregar o quitar..."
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
                                class="flex-1 py-1.5 rounded-md font-bold bg-[#1E40AF] text-white transition">Todos</button>
                        <button type="button" data-tab-btn="edit-included" onclick="setVademecumTab('edit', 'included')"
                                class="flex-1 py-1.5 rounded-md font-bold text-slate-600 hover:text-slate-900 transition">✓ Con dcto.</button>
                        <button type="button" data-tab-btn="edit-excluded" onclick="setVademecumTab('edit', 'excluded')"
                                class="flex-1 py-1.5 rounded-md font-bold text-slate-600 hover:text-slate-900 transition">➕ Sin dcto.</button>
                    </div>
                </div>

                <!-- Lista Interactiva con % Específico Opcional -->
                <div class="max-h-64 overflow-y-auto border border-slate-200 rounded-xl bg-white divide-y divide-slate-100">
                    @foreach($medicamentosCatalogo ?? [] as $med)
                        <div class="edit-med-row flex items-center justify-between px-3.5 py-2 hover:bg-blue-50/40 transition"
                             data-id="{{ $med->id_medicamento }}"
                             data-es-med="{{ $med->es_medicamento ? '1' : '0' }}"
                             data-title="{{ $med->nombre_comercial }}"
                             data-name="{{ strtolower($med->nombre_comercial . ' ' . $med->principio_activo . ' ' . $med->laboratorio . ' ' . $med->codigo_barras) }}"
                             data-category="{{ $med->categoria }}"
                             data-price="{{ (float) $med->precio_unitario }}">
                            <label class="flex items-center gap-2.5 min-w-0 pr-2 flex-1 cursor-pointer">
                                <input type="checkbox" name="medicamentos_ids[]" value="{{ $med->id_medicamento }}"
                                       onchange="refreshVademecumManager('edit')"
                                       class="edit-med-check rounded border-slate-300 text-[#1E40AF] w-4 h-4 shrink-0">
                                <div class="min-w-0">
                                    <div class="font-bold text-slate-800 truncate flex items-center gap-1.5">
                                        <span>{{ $med->nombre_comercial }}</span>
                                        @if(!$med->es_medicamento)
                                            <span class="px-1.5 py-0.2 rounded bg-pink-50 text-pink-800 border border-pink-200 text-[9px] font-semibold">Cuidado/Belleza</span>
                                        @endif
                                    </div>
                                    <div class="text-[10px] text-slate-400 truncate">
                                        {{ $med->principio_activo }} • {{ $med->laboratorio }}
                                        @if($med->categoria)
                                            • <span class="text-slate-500">{{ $med->categoria }}</span>
                                        @endif
                                    </div>
                                </div>
                            </label>
                            <div class="flex items-center gap-2 shrink-0">
                                <div class="flex items-center gap-1" title="Porcentaje específico para este producto (vacío = usa descuento base)">
                                    <input type="number"
                                           name="porcentajes_especificos[{{ $med->id_medicamento }}]"
                                           min="1" max="100" step="1"
                                           placeholder="Base"
                                           oninput="refreshVademecumManager('edit')"
                                           class="edit-custom-pct w-14 px-1.5 py-1 text-center rounded border border-slate-300 bg-white font-mono-code text-[11px] font-bold text-slate-800">
                                    <span class="text-[10px] text-slate-400 font-bold">%</span>
                                </div>
                                <div class="text-right font-mono-code min-w-[82px]">
                                    <div class="text-[10px] text-slate-400 line-through">${{ number_format($med->precio_unitario, 0, ',', '.') }}</div>
                                    <div class="edit-price-preview font-extrabold text-emerald-700">${{ number_format($med->precio_unitario, 0, ',', '.') }}</div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                    <div id="edit-med-empty" class="hidden py-6 text-center text-slate-400 text-xs">
                        No hay productos que coincidan con el filtro seleccionado.
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                <button type="button" onclick="document.getElementById('modal-editar-convenio').classList.add('hidden')"
                        class="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 font-semibold">Cancelar</button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-[#1E40AF] hover:bg-blue-800 text-white font-bold shadow-sm">
                    Guardar Cambios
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
        'es_medicamento' => (bool) $m->es_medicamento,
        'precio' => (float) $m->precio_unitario,
    ])->values();
@endphp

<script>
    const CATALOGO_CONVENIOS = @json($catalogoJs);
    const vademecumTabs = { nuevo: 'all', edit: 'all' };
    let currentViewedConvenio = null;
    let currentEditAllowsNonMeds = false;

    function formatClpConv(val) {
        return '$' + Math.round(Number(val || 0)).toLocaleString('es-CL');
    }

    function escapeConvHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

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

    function openVerVademecumModal(conv) {
        currentViewedConvenio = conv;
        const modal = document.getElementById('modal-ver-vademecum');
        if (!modal) return;

        document.getElementById('ver-vad-titulo').textContent = conv.nombre_convenio || 'Convenio';
        document.getElementById('ver-vad-pct').textContent = `Base -${Math.round(conv.porcentaje_descuento || 0)}%`;
        document.getElementById('ver-vad-subtitulo').textContent = conv.es_afiliacion_farmacia === '1'
            ? 'Productos con descuento para clientes afiliados a la farmacia'
            : (conv.aplica_todo_catalogo === '1'
                ? 'Cobertura universal sobre medicamentos del catálogo'
                : 'Medicamentos adheridos al vademécum de este convenio');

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
        const basePct = Number(currentViewedConvenio.porcentaje_descuento || 0);
        const aplicaTodo = currentViewedConvenio.aplica_todo_catalogo === '1';
        const esAfiliacion = currentViewedConvenio.es_afiliacion_farmacia === '1';
        const idsSet = new Set((currentViewedConvenio.medicamentos_ids || []).map(Number));
        const customPcts = currentViewedConvenio.porcentajes_especificos || {};

        const items = CATALOGO_CONVENIOS.filter(m => {
            if (!esAfiliacion && !m.es_medicamento) return false;
            const included = aplicaTodo || idsSet.has(m.id);
            if (!included) return false;
            if (!q) return true;
            return (m.nombre + ' ' + m.principio + ' ' + m.laboratorio + ' ' + m.categoria).toLowerCase().includes(q);
        });

        if (counterEl) {
            counterEl.textContent = `Mostrando ${items.length} producto(s) con descuento`;
        }

        if (items.length === 0) {
            listEl.innerHTML = `<div class="py-10 text-center text-slate-400">No se encontraron productos cubiertos con ese criterio.</div>`;
            return;
        }

        listEl.innerHTML = items.map(m => {
            const pctItem = customPcts[m.id] !== undefined ? Number(customPcts[m.id]) : basePct;
            const dcto = Math.round(m.precio * (pctItem / 100));
            const copago = Math.max(0, m.precio - dcto);
            return `
                <div class="px-6 py-2.5 hover:bg-slate-50 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="font-bold text-slate-900">${escapeConvHtml(m.nombre)} <span class="text-[10px] font-bold text-emerald-700">(-${Math.round(pctItem)}%)</span></div>
                        <div class="text-[11px] text-slate-500">${escapeConvHtml(m.principio)} • <strong>${escapeConvHtml(m.laboratorio)}</strong> • ${escapeConvHtml(m.categoria)}</div>
                    </div>
                    <div class="text-right font-mono-code shrink-0">
                        <div class="text-[10px] text-slate-400 line-through">${formatClpConv(m.precio)}</div>
                        <div class="font-extrabold text-emerald-700">${formatClpConv(copago)} <span class="text-[10px] font-sans font-bold text-emerald-600">(Ahorra ${formatClpConv(dcto)})</span></div>
                    </div>
                </div>
            `;
        }).join('');
    }

    function setVademecumTab(prefix, tab) {
        vademecumTabs[prefix] = tab;
        ['all', 'included', 'excluded'].forEach(t => {
            const btn = document.querySelector(`[data-tab-btn="${prefix}-${t}"]`);
            if (!btn) return;
            btn.className = t === tab
                ? 'flex-1 py-1.5 rounded-md font-bold bg-[#1E40AF] text-white transition'
                : 'flex-1 py-1.5 rounded-md font-bold text-slate-600 hover:text-slate-900 transition';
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
        const basePct = Math.min(100, Math.max(0, Number(document.getElementById(prefix + '-pct-convenio')?.value || 0)));
        const activeTab = vademecumTabs[prefix] || 'all';

        let totalSelected = 0;
        let visibleCount = 0;
        const selectedPills = [];

        document.querySelectorAll('.' + prefix + '-med-row').forEach(row => {
            const esMed = row.getAttribute('data-es-med') === '1';
            const allowedByType = prefix === 'edit' ? (currentEditAllowsNonMeds || esMed) : esMed;
            const cb = row.querySelector('.' + prefix + '-med-check');
            const customPctInput = row.querySelector('.edit-custom-pct');

            if (!allowedByType) {
                if (cb) cb.checked = false;
                if (customPctInput) customPctInput.disabled = true;
                row.classList.add('hidden');
                return;
            }

            const isChecked = cb ? cb.checked : false;
            const price = Number(row.getAttribute('data-price') || 0);
            const medId = row.getAttribute('data-id');
            const medTitle = row.getAttribute('data-title') || '';

            let effectivePct = basePct;
            if (customPctInput) {
                customPctInput.disabled = !isChecked;
                customPctInput.placeholder = `${Math.round(basePct)}`;
                const rawCustom = customPctInput.value.trim();
                if (rawCustom !== '' && !Number.isNaN(Number(rawCustom))) {
                    effectivePct = Math.min(100, Math.max(1, Number(rawCustom)));
                }
            }

            if (isChecked) {
                totalSelected++;
                if (medTitle) {
                    selectedPills.push({ id: medId, title: medTitle, pct: Math.round(effectivePct) });
                }
                row.classList.add('bg-emerald-50/25');
            } else {
                row.classList.remove('bg-emerald-50/25');
            }

            const priceEl = row.querySelector('.' + prefix + '-price-preview');
            if (priceEl) {
                const discounted = Math.max(0, Math.round(price * (1 - effectivePct / 100)));
                priceEl.textContent = formatClpConv(discounted);
            }

            const pillEl = row.querySelector('.' + prefix + '-status-pill');
            if (pillEl) {
                pillEl.textContent = isChecked ? '✓ Incluido' : '+ Agregar';
                pillEl.className = isChecked
                    ? prefix + '-status-pill px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800'
                    : prefix + '-status-pill px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-500';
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
            badgeEl.textContent = `${totalSelected} producto(s) seleccionado(s)`;
        }

        const emptyEl = document.getElementById(prefix + '-med-empty');
        if (emptyEl) {
            emptyEl.classList.toggle('hidden', visibleCount > 0);
        }

        if (prefix === 'edit') {
            const pillsBox = document.getElementById('edit-selected-pills');
            if (pillsBox) {
                if (selectedPills.length === 0) {
                    pillsBox.innerHTML = `<span class="text-[11px] text-amber-700 font-semibold">Ningún producto seleccionado. Marca productos abajo para aplicarles descuento.</span>`;
                } else {
                    pillsBox.innerHTML = selectedPills.map(p => `
                        <button type="button"
                                onclick="uncheckSingleMedication('edit', '${escapeConvHtml(p.id)}')"
                                title="Quitar ${escapeConvHtml(p.title)}"
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-blue-50 hover:bg-red-50 text-[#1E40AF] hover:text-red-700 border border-blue-200 hover:border-red-300 text-[10px] font-bold transition">
                            <span>${escapeConvHtml(p.title)} (-${p.pct}%)</span>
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

    function openEditConvenio(conv, focusProducts = false) {
        currentEditAllowsNonMeds = conv.es_afiliacion_farmacia === '1';

        document.getElementById('form-editar-convenio').action = '/convenios/' + conv.id_convenio;
        document.getElementById('edit-nombre-convenio').value = conv.nombre_convenio || '';
        document.getElementById('edit-pct-convenio').value = conv.porcentaje_descuento ?? 0;
        document.getElementById('edit-fecha-inicio').value = conv.fecha_inicio || '';
        document.getElementById('edit-fecha-fin').value = conv.fecha_fin || '';
        document.getElementById('edit-activo-convenio').value = String(conv.activo ?? '1');

        document.getElementById('edit-modal-title').textContent = currentEditAllowsNonMeds
            ? '⭐ Configurar Productos con Descuento de Afiliación'
            : '💊 Editar Convenio y Vademécum de Medicamentos';

        const selectAllLegacy = conv.aplica_todo_catalogo === '1' && (conv.medicamentos_ids || []).length === 0;
        const selectedIds = new Set((conv.medicamentos_ids || []).map(Number));
        const customPcts = conv.porcentajes_especificos || {};

        document.querySelectorAll('.edit-med-row').forEach(row => {
            const id = Number(row.getAttribute('data-id'));
            const esMed = row.getAttribute('data-es-med') === '1';
            const cb = row.querySelector('.edit-med-check');
            const pctInp = row.querySelector('.edit-custom-pct');
            if (cb) {
                cb.checked = selectAllLegacy ? (currentEditAllowsNonMeds || esMed) : selectedIds.has(id);
            }
            if (pctInp) {
                pctInp.value = customPcts[id] !== undefined ? String(Math.round(Number(customPcts[id]))) : '';
            }
        });

        const search = document.getElementById('edit-med-search');
        if (search) search.value = '';
        const cat = document.getElementById('edit-med-category');
        if (cat) cat.value = '';

        setVademecumTab('edit', 'all');
        document.getElementById('modal-editar-convenio').classList.remove('hidden');

        if (focusProducts && search) {
            setTimeout(() => search.focus(), 80);
        }
    }

    @if($canManageConvenios && !empty($abrirGestionAfiliacion))
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('btn-gestionar-productos-afiliacion')?.click();
        });
    @endif
</script>
@endsection
