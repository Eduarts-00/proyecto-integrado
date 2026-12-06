@extends('layouts.app')

@section('title', 'Dashboard Gerencial e Interactivo — FarmaNet Pro')

@section('content')
@php
    $periodoActual = $periodo ?? 'hoy';
    $vendedorActual = (int) ($vendedorFiltro ?? 0);
    $convenioActual = (string) ($convenioFiltro ?? 'todos');
    $desdeActual = (string) ($desdeInput ?? '');
    $hastaActual = (string) ($hastaInput ?? '');

    $periodoTitulos = [
        'hoy' => 'Turno del Día',
        '7dias' => 'Últimos 7 Días',
        'mes' => 'Este Mes ('.ucfirst(now()->translatedFormat('F')).')',
        'todo' => 'Histórico Completo',
        'rango' => $periodoLabel ?? 'Rango Personalizado',
    ];

    $hayFiltrosActivos = $desdeActual !== ''
        || $hastaActual !== ''
        || $vendedorActual > 0
        || ($convenioActual !== '' && $convenioActual !== 'todos');

    $exportQueryParams = array_filter([
        'periodo' => $periodoActual === 'rango' ? 'todo' : $periodoActual,
        'fecha_desde' => $desdeActual,
        'fecha_hasta' => $hastaActual,
        'id_usuario' => $vendedorActual > 0 ? $vendedorActual : null,
        'convenio' => $convenioActual !== 'todos' ? $convenioActual : null,
    ], fn ($v) => $v !== null && $v !== '');
    $kpiLinksPayload = [
        'pos' => ['label' => 'Ir al POS →', 'url' => route('pos.index')],
        'comprobantes' => ['label' => 'Comprobantes →', 'url' => route('comprobantes.index')],
        'inventario' => ['label' => 'Inventario →', 'url' => route('inventario.index')],
        'abastecer' => ['label' => 'Abastecer →', 'url' => route('inventario.index', ['ubicacion' => 'CATALOGO', 'stock' => 'bajo', 'orden' => 'stock_asc']).'#tabla-lotes-fefo'],
        'fefo' => ['label' => 'Controlar FEFO →', 'url' => route('inventario.index', ['ubicacion' => 'TODOS', 'fefo' => 'por_vencer']).'#tabla-lotes-fefo'],
        'isp' => ['label' => 'Bandeja Q.F. →', 'url' => route('autorizaciones.index')],
        'convenios' => ['label' => 'Convenios →', 'url' => route('convenios.index')],
        'afiliados' => ['label' => 'Afiliados →', 'url' => route('clientes.index')],
        'usuarios' => ['label' => 'Usuarios / Logs →', 'url' => route('usuarios.index')],
    ];
@endphp

<style>
    .bi-widget-card {
        transition: transform 0.22s cubic-bezier(0.2, 0.8, 0.2, 1), box-shadow 0.22s ease, border-color 0.2s ease, opacity 0.2s ease;
    }
    .bi-widget-card.is-dragging {
        opacity: 0.45;
        transform: scale(0.97);
        border-style: dashed !important;
    }
    .bi-widget-card.is-drop-target {
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.45), 0 20px 25px -5px rgba(15, 23, 42, 0.12) !important;
        transform: translateY(-2px) scale(1.008);
    }
    .bi-drag-handle {
        cursor: grab;
    }
    .bi-drag-handle:active {
        cursor: grabbing;
    }
</style>

<div class="space-y-6">

    <!-- ========================================================================= -->
    <!-- 1. BARRA DE COMANDO EJECUTIVA + FILTROS Y EXPORTACIÓN BAJO DEMANDA        -->
    <!-- ========================================================================= -->
    <div class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-[#0F172A] via-[#132347] to-[#1E3A8A] text-white p-5 shadow-lg">
        <div class="pointer-events-none absolute -right-12 -top-12 w-56 h-56 rounded-full bg-blue-400/15 blur-2xl"></div>
        <div class="pointer-events-none absolute left-1/3 -bottom-16 w-64 h-40 rounded-full bg-emerald-400/10 blur-2xl"></div>

        <div class="relative flex flex-col xl:flex-row xl:items-center justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <span class="inline-flex items-center justify-center w-8 h-8 rounded-xl bg-white/10 border border-white/15 text-base shadow-inner">📊</span>
                    <h1 class="text-xl font-extrabold tracking-tight">Dashboard Gerencial y Control Sanitario</h1>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-blue-500/25 text-blue-100 border border-blue-300/30">
                        {{ $periodoTitulos[$periodoActual] ?? 'En vivo' }}
                    </span>
                    @if($hayFiltrosActivos)
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-400/20 text-amber-200 border border-amber-300/30">
                            Vista filtrada
                        </span>
                    @endif
                    <span id="layout-saved-toast" class="hidden px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/25 text-emerald-200 border border-emerald-400/30">
                        ✓ Diseño guardado
                    </span>
                </div>
                <p class="text-xs text-slate-300 mt-1">
                    Arqueo tributario SII (IVA 19%), valorización de inventario FEFO, liquidación de convenios, auditoría ISP y lienzo BI interactivo • {{ now()->translatedFormat('l, d \d\e F \d\e Y') }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <!-- Selector Rápido de Período -->
                <div class="inline-flex rounded-xl bg-slate-950/45 border border-white/10 p-1 text-xs backdrop-blur">
                    @foreach(['hoy' => 'Hoy', '7dias' => '7 Días', 'mes' => 'Este Mes', 'todo' => 'Histórico'] as $key => $label)
                        <a href="{{ route('dashboard.index', array_filter(['periodo' => $key, 'id_usuario' => $vendedorActual ?: null, 'convenio' => $convenioActual !== 'todos' ? $convenioActual : null])) }}"
                           class="px-3 py-1.5 rounded-lg font-bold transition {{ $periodoActual === $key ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-300 hover:text-white' }}">
                            {{ $label }}
                        </a>
                    @endforeach
                </div>

                <!-- Filtrar Datos -->
                <button type="button"
                        onclick="document.getElementById('dash-filter-drawer').classList.toggle('hidden')"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border text-xs font-bold transition {{ $hayFiltrosActivos ? 'bg-amber-400 text-slate-950 border-amber-300' : 'bg-white/10 hover:bg-white/20 text-white border-white/15' }}">
                    <span>🔍</span>
                    <span>Filtrar</span>
                </button>

                <!-- Crear Nuevo Gráfico -->
                <button type="button"
                        onclick="openWidgetStudioModal(-1)"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-blue-500 hover:bg-blue-400 text-white text-xs font-extrabold shadow-sm transition">
                    <span>✨</span>
                    <span>Crear Mi Propio Gráfico</span>
                </button>

                <!-- Abrir Modal de Exportación Bajo Demanda -->
                <button type="button"
                        onclick="openExportModal()"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 text-xs font-extrabold shadow-sm transition">
                    <span>📤</span>
                    <span>Exportar (PDF / Excel)</span>
                </button>
            </div>
        </div>

        <!-- Gaveta Plegable de Filtros Globales -->
        <form id="dash-filter-drawer" method="GET" action="{{ route('dashboard.index') }}"
              class="{{ $hayFiltrosActivos ? '' : 'hidden' }} relative mt-4 pt-4 border-t border-white/15">
            <input type="hidden" name="periodo" value="{{ $periodoActual === 'rango' ? 'todo' : $periodoActual }}">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end text-xs">
                <div class="lg:col-span-2">
                    <label for="dash-desde" class="block text-[10px] font-bold uppercase tracking-wide text-blue-200 mb-1">Fecha Desde</label>
                    <input type="date" id="dash-desde" name="fecha_desde" value="{{ $desdeActual }}"
                           min="2020-01-01" max="{{ now()->toDateString() }}"
                           class="w-full px-2.5 py-2 rounded-xl bg-slate-900/80 border border-white/20 font-mono-code text-white outline-none focus:border-blue-400">
                </div>
                <div class="lg:col-span-2">
                    <label for="dash-hasta" class="block text-[10px] font-bold uppercase tracking-wide text-blue-200 mb-1">Fecha Hasta</label>
                    <input type="date" id="dash-hasta" name="fecha_hasta" value="{{ $hastaActual }}"
                           min="2020-01-01" max="{{ now()->toDateString() }}"
                           class="w-full px-2.5 py-2 rounded-xl bg-slate-900/80 border border-white/20 font-mono-code text-white outline-none focus:border-blue-400">
                </div>
                <div class="lg:col-span-3">
                    <label for="dash-vendedor" class="block text-[10px] font-bold uppercase tracking-wide text-blue-200 mb-1">Vendedor / Operador POS</label>
                    <select id="dash-vendedor" name="id_usuario" class="w-full px-2.5 py-2 rounded-xl bg-slate-900/80 border border-white/20 font-semibold text-white outline-none focus:border-blue-400">
                        <option value="0">Todos los operadores</option>
                        @foreach($operadoresFiltroList as $op)
                            <option value="{{ $op->id_usuario }}" {{ $vendedorActual === (int) $op->id_usuario ? 'selected' : '' }}>
                                {{ $op->nombre_completo }} ({{ $op->role_label }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-3">
                    <label for="dash-convenio" class="block text-[10px] font-bold uppercase tracking-wide text-blue-200 mb-1">Convenio / Modalidad</label>
                    <select id="dash-convenio" name="convenio" class="w-full px-2.5 py-2 rounded-xl bg-slate-900/80 border border-white/20 font-semibold text-white outline-none focus:border-blue-400">
                        <option value="todos" {{ $convenioActual === 'todos' ? 'selected' : '' }}>Todas las ventas</option>
                        <option value="con_convenio" {{ $convenioActual === 'con_convenio' ? 'selected' : '' }}>Solo con Convenio / Club</option>
                        <option value="particular" {{ $convenioActual === 'particular' ? 'selected' : '' }}>Solo ventas Particulares</option>
                        @foreach($conveniosFiltroList as $cf)
                            <option value="{{ $cf->id_convenio }}" {{ $convenioActual === (string) $cf->id_convenio ? 'selected' : '' }}>
                                {{ $cf->es_afiliacion_farmacia ? '⭐ ' : '' }}{{ $cf->nombre_convenio }} (-{{ number_format($cf->porcentaje_descuento, 0) }}%)
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-2 flex items-center gap-2">
                    <button type="submit" class="flex-1 px-3 py-2 rounded-xl bg-white text-slate-900 hover:bg-blue-50 font-extrabold transition">
                        Aplicar
                    </button>
                    @if($hayFiltrosActivos)
                        <a href="{{ route('dashboard.index', ['periodo' => $periodoActual === 'rango' ? 'hoy' : $periodoActual]) }}"
                           class="px-3 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-white font-semibold border border-white/20 transition">
                            Limpiar
                        </a>
                    @endif
                </div>
            </div>
        </form>
    </div>

    <!-- ========================================================================= -->
    <!-- 2. TARJETAS DE INDICADORES KPI PERSONALIZABLES (MOVER, EDITAR, QUITAR)    -->
    <!-- ========================================================================= -->
    <div class="space-y-2.5">
        <div class="flex flex-wrap items-center justify-between gap-2 px-1">
            <div class="flex items-center gap-2 text-xs text-slate-500">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-slate-200/80 text-slate-800 font-bold text-[11px]">
                    ⠿ Indicadores Clave Personalizables
                </span>
                <span class="hidden md:inline text-[11px] text-slate-500">• Arrástralos de lugar, edítalos con <strong>✏️</strong>, quita los que no uses con <strong>✕</strong> o añade nuevos.</span>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" id="btn-reset-kpis" onclick="resetKpiCards()"
                        class="hidden px-3 py-1 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-[11px] font-bold text-slate-600 transition">
                    ↺ Restaurar indicadores
                </button>
                <button type="button" onclick="openKpiStudioModal(-1)"
                        class="px-3 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-emerald-800 text-[11px] font-extrabold transition">
                    + Añadir indicador
                </button>
            </div>
        </div>

        <div id="kpi-canvas-grid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-4">
            <!-- Respaldo inicial SSR (hidratado en vivo por el motor interactivo de KPIs) -->
            <div class="lg:col-span-4 relative overflow-hidden bg-white rounded-2xl border border-slate-200 p-5 shadow-2xs flex flex-col justify-between">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Recaudación Caja (SII)</span>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">IVA 19% Incluido</span>
                </div>
                <div class="text-2xl font-extrabold text-slate-900 font-mono-code">${{ number_format($totalVentasDia, 0, ',', '.') }}</div>
                <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-500">
                    <span>Neto Afecto: <strong class="font-mono-code text-slate-800">${{ number_format($subtotalNetoDia, 0, ',', '.') }}</strong></span>
                    <span>IVA Débito: <strong class="font-mono-code text-slate-800">${{ number_format($totalIvaDia, 0, ',', '.') }}</strong></span>
                </div>
            </div>
            <div class="lg:col-span-4 relative overflow-hidden bg-white rounded-2xl border border-slate-200 p-5 shadow-2xs flex flex-col justify-between">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Valorización de Inventario</span>
                </div>
                <div class="text-2xl font-extrabold text-slate-900 font-mono-code">${{ number_format($valorizacionTotalInventario, 0, ',', '.') }}</div>
            </div>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- 3. LIENZO INTERACTIVO DRAG & DROP DE GRÁFICOS PERSONALIZABLES             -->
    <!-- ========================================================================= -->
    <script id="dashboard-analytics-json" type="application/json">@json($analyticsPayload)</script>

    <div class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2 px-1">
            <div class="flex items-center gap-2 text-xs text-slate-500">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-slate-200/80 text-slate-800 font-bold text-[11px]">
                    ⠿ Arrastra los gráficos para moverlos de lugar
                </span>
                <span class="hidden md:inline text-[11px] text-slate-500">• Ajusta su tamaño con <strong>↔</strong>, personalízalos en <strong>✏️ Editar</strong> o descárgalos en <strong>⬇️</strong>.</span>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" id="btn-reset-canvas" onclick="resetCanvasLayout()"
                        class="hidden px-3 py-1 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-[11px] font-bold text-slate-600 transition">
                    ↺ Restaurar lienzo original
                </button>
                <button type="button" onclick="openWidgetStudioModal(-1)"
                        class="px-3 py-1 rounded-lg bg-blue-50 hover:bg-blue-100 border border-blue-200 text-[#1E40AF] text-[11px] font-extrabold transition">
                    + Añadir tarjeta gráfica
                </button>
            </div>
        </div>

        <!-- Grid Bento de 12 Columnas con Drag & Drop en Vivo -->
        <div id="bi-canvas-grid" class="grid grid-cols-1 lg:grid-cols-12 gap-5"></div>
    </div>

    <!-- ========================================================================= -->
    <!-- 4. ALERTAS SANITARIAS FEFO & QUIEBRES + LIQUIDACIÓN DE CONVENIOS (VISIBLE)-->
    <!-- ========================================================================= -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

        <!-- Alertas Activas FEFO y Reposición Urgente de Quiebres -->
        <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200 p-5 shadow-2xs space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-sm font-bold text-slate-900">Alertas Sanitarias FEFO (&le; 30 días)</h2>
                    <p class="text-[11px] text-slate-400">Pincha una alerta para ir directo al lote por vencer</p>
                </div>
                <a href="{{ route('inventario.index', ['ubicacion' => 'TODOS', 'fefo' => 'por_vencer']) }}#tabla-lotes-fefo"
                   class="text-[11px] font-bold text-[#1E40AF] hover:underline">
                    Ver todos los por vencer &rarr;
                </a>
            </div>

            <div class="space-y-2 max-h-64 overflow-y-auto pr-1">
                @forelse($alertasFefo as $alerta)
                    @php
                        $dias = $alerta->dias_restantes;
                        $isCrit = $dias < 20;
                        $valRiesgo = (int) round(($alerta->medicamento?->precio_unitario ?? 0) * $alerta->cantidad);
@endphp
                    <a href="{{ route('inventario.index', ['ubicacion' => $alerta->ubicacion, 'fefo' => 'por_vencer', 'q' => $alerta->lote_codigo]) }}#tabla-lotes-fefo"
                       class="block p-3 rounded-xl border transition {{ $isCrit ? 'bg-red-50/50 hover:bg-red-100/70 border-red-200 hover:border-red-300' : 'bg-amber-50/60 hover:bg-amber-100/70 border-amber-200 hover:border-amber-300' }} flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-slate-900 truncate">{{ $alerta->medicamento?->nombre_comercial }}</div>
                            <div class="text-[11px] font-mono-code text-slate-500">
                                {{ $alerta->lote_codigo }} • {{ $alerta->ubicacion }} ({{ $alerta->cantidad }} u. • ${{ number_format($valRiesgo, 0, ',', '.') }})
                            </div>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold shrink-0 {{ $isCrit ? 'bg-red-100 text-[#EF4444]' : 'bg-amber-100 text-amber-800' }}">
                            {{ $dias }}d &rarr;
                        </span>
                    </a>
                @empty
                    <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold">
                        Sin lotes en riesgo crítico de vencimiento (&le; 30 días).
                    </div>
                @endforelse
            </div>

            @if($quiebresConBodega->isNotEmpty())
                <div class="pt-3 border-t border-slate-100">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-xs font-bold text-amber-900">Reposición Urgente: Sin Vitrina pero con Bodega</span>
                        <a href="{{ route('inventario.index', ['ubicacion' => 'CATALOGO', 'stock' => 'bajo', 'orden' => 'stock_asc']) }}#tabla-lotes-fefo" class="text-[11px] font-bold text-[#1E40AF] hover:underline">
                            Ver todos con poco stock &rarr;
                        </a>
                    </div>
                    <div class="space-y-1.5">
                        @foreach($quiebresConBodega->take(4) as $qb)
                            <a href="{{ route('inventario.index', ['ubicacion' => 'BODEGA', 'q' => $qb->nombre_comercial, 'reponer_med' => $qb->id_medicamento]) }}#tabla-lotes-fefo"
                               class="block px-3 py-2 rounded-lg bg-amber-50/70 hover:bg-amber-100/80 border border-amber-200 flex items-center justify-between text-xs transition">
                                <span class="font-semibold text-slate-800 truncate">{{ $qb->nombre_comercial }}</span>
                                <span class="font-mono-code text-[11px] font-bold text-amber-800 shrink-0">
                                    Vitrina: 0 u. | Bodega: {{ $qb->stock_bodega }} u. &rarr;
                                </span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <!-- Liquidación por Convenio de Salud y Afiliación -->
        <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 p-5 shadow-2xs flex flex-col justify-between">
            <div>
                <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">Liquidación por Convenio de Salud y Afiliación</h2>
                        <p class="text-[11px] text-slate-400">Bonificaciones otorgadas y montos recaudados por institución o programa</p>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <a href="{{ route('dashboard.export.pdf', array_merge(['tipo' => 'convenios', 'descargar' => 1], $exportQueryParams)) }}"
                           class="px-2.5 py-1 rounded-lg border border-red-200 bg-red-50 hover:bg-red-100 text-red-700 text-[11px] font-bold transition">
                            ⬇️ PDF (.pdf)
                        </a>
                        <a href="{{ route('dashboard.export.excel', array_merge(['tipo' => 'convenios'], $exportQueryParams)) }}"
                           class="px-2.5 py-1 rounded-lg border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-[11px] font-bold transition">
                            ⬇️ Excel (.xlsx)
                        </a>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 text-[10px] font-bold uppercase text-slate-400">
                                <th class="py-2.5 px-3">Convenio / Institución</th>
                                <th class="py-2.5 px-3 text-center">Cobertura</th>
                                <th class="py-2.5 px-3 text-center">Estado</th>
                                <th class="py-2.5 px-3 text-center">Boletas</th>
                                <th class="py-2.5 px-3 text-right">Bonificaciones</th>
                                <th class="py-2.5 px-3 text-right">Recaudado Copagos</th>
                            </tr>
                        </thead>
                        <tbody data-paginate-size="7" data-paginate-label="convenios" class="divide-y divide-slate-100 text-xs">
                            @foreach($conveniosResumen as $c)
                                <tr class="hover:bg-slate-50/80">
                                    <td class="py-2.5 px-3 font-semibold text-slate-800">
                                        {{ $c->es_afiliacion_farmacia ? '⭐ ' : '' }}{{ $c->nombre_convenio }}
                                    </td>
                                    <td class="py-2.5 px-3 text-center">
                                        <span class="px-2 py-0.5 rounded bg-blue-50 text-blue-700 font-bold text-[10px]">
                                            {{ number_format($c->porcentaje_descuento, 0) }}%
                                        </span>
                                    </td>
                                    <td class="py-2.5 px-3 text-center">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $c->esta_vigente ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">
                                            {{ $c->estado_vigencia }}
                                        </span>
                                    </td>
                                    <td class="py-2.5 px-3 text-center font-mono-code font-bold text-slate-700">
                                        {{ (int) $c->transacciones_hoy }}
                                    </td>
                                    <td class="py-2.5 px-3 text-right font-mono-code font-semibold text-emerald-700">
                                        -${{ number_format($c->descuentos_hoy ?? 0, 0, ',', '.') }}
                                    </td>
                                    <td class="py-2.5 px-3 text-right font-mono-code font-bold text-slate-900">
                                        ${{ number_format($c->neto_hoy ?? 0, 0, ',', '.') }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-500">
                <span>Total de convenios y programas configurados: <strong>{{ $conveniosResumen->count() }}</strong></span>
                <a href="{{ route('convenios.index') }}" class="text-[#1E40AF] font-bold hover:underline">Administrar Convenios y Vademécum &rarr;</a>
            </div>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- 5. ARQUEO DE CAJA — ÚLTIMAS BOLETAS EMITIDAS EN POS (COMPLETO Y VISIBLE)  -->
    <!-- ========================================================================= -->
    <div id="seccion-arqueo-pos" class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-sm font-bold text-slate-900">Arqueo de Caja — Últimas Boletas Emitidas en POS</h2>
                    <span id="ventas-active-chip" class="hidden inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-[#1E40AF]">
                        <span id="ventas-active-chip-text"></span>
                        <button type="button" onclick="clearInteractiveTableFilter()" class="hover:text-red-700 font-extrabold">✕</button>
                    </span>
                </div>
                <p class="text-[11px] text-slate-500">Trazabilidad completa por boleta, vendedor, cliente afiliado, lote FEFO dispensado, convenio aplicado e IVA 19% SII.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('dashboard.export.pdf', array_merge(['tipo' => 'ventas', 'descargar' => 1], $exportQueryParams)) }}"
                   class="px-3 py-1.5 rounded-lg border border-red-200 bg-red-50 hover:bg-red-100 text-red-700 text-[11px] font-bold transition">
                    ⬇️ PDF (.pdf)
                </a>
                <a href="{{ route('dashboard.export.excel', array_merge(['tipo' => 'ventas'], $exportQueryParams)) }}"
                   class="px-3 py-1.5 rounded-lg border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-[11px] font-bold transition">
                    ⬇️ Excel (.xlsx)
                </a>
                <a href="{{ route('dashboard.export.pdf', array_merge(['tipo' => 'ventas'], $exportQueryParams)) }}" target="_blank"
                   class="px-3 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 text-[11px] font-bold transition">
                    🖨️ Imprimir Arqueo
                </a>
            </div>
        </div>

        <div class="px-5 py-2.5 bg-slate-50/80 border-b border-slate-200/80 flex flex-col md:flex-row md:items-center justify-between gap-2.5 text-xs">
            <div class="flex flex-wrap items-center gap-2 flex-1">
                <input type="search" id="ventas-search-input" oninput="filterAndSortVentasTable()"
                       placeholder="🔍 Buscar folio, producto, lote, cliente o vendedor..."
                       class="w-full sm:w-72 px-3 py-1.5 rounded-xl border border-slate-300 bg-white text-xs text-slate-800 focus:border-[#1E40AF] outline-none">
                <div class="inline-flex rounded-xl border border-slate-200 bg-white p-0.5 text-[11px] font-semibold">
                    <button type="button" data-vtab="all" onclick="setVentasQuickTab('all')" class="vtab-btn px-2.5 py-1 rounded-lg bg-slate-900 text-white transition">Todas</button>
                    <button type="button" data-vtab="convenio" onclick="setVentasQuickTab('convenio')" class="vtab-btn px-2.5 py-1 rounded-lg text-slate-600 hover:text-slate-900 transition">Con Convenio</button>
                    <button type="button" data-vtab="afiliado" onclick="setVentasQuickTab('afiliado')" class="vtab-btn px-2.5 py-1 rounded-lg text-slate-600 hover:text-slate-900 transition">⭐ Socio RUT</button>
                    <button type="button" data-vtab="particular" onclick="setVentasQuickTab('particular')" class="vtab-btn px-2.5 py-1 rounded-lg text-slate-600 hover:text-slate-900 transition">Particulares</button>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <select id="ventas-sort-select" onchange="filterAndSortVentasTable()" class="px-2.5 py-1.5 rounded-xl border border-slate-300 bg-white text-[11px] font-semibold text-slate-700 outline-none">
                    <option value="recent">Más recientes</option>
                    <option value="total_desc">Mayor monto</option>
                    <option value="total_asc">Menor monto</option>
                    <option value="dcto_desc">Mayor bonificación</option>
                </select>
                <select id="ventas-limit-select" onchange="filterAndSortVentasTable()" class="px-2 py-1.5 rounded-xl border border-slate-300 bg-white text-[11px] font-semibold text-slate-700 outline-none">
                    <option value="10">Mostrar 10</option>
                    <option value="25">Mostrar 25</option>
                    <option value="999">Ver todas</option>
                </select>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-200 text-[10px] font-bold uppercase text-slate-400 bg-slate-50/70 whitespace-nowrap">
                        <th class="py-3 px-4">Boleta</th>
                        <th class="py-3 px-4">Fecha / Hora</th>
                        <th class="py-3 px-4">Vendedor</th>
                        <th class="py-3 px-4">Medicamentos y Lotes FEFO Dispensados</th>
                        <th class="py-3 px-4">Convenio / Cliente</th>
                        <th class="py-3 px-4 text-right">Neto</th>
                        <th class="py-3 px-4 text-right">IVA (19%)</th>
                        <th class="py-3 px-4 text-right">Bonificación</th>
                        <th class="py-3 px-4 text-right">Total Pagado</th>
                    </tr>
                </thead>
                <tbody id="ventas-pos-tbody" class="divide-y divide-slate-100 text-xs">
                    @forelse($ultimasVentas as $idxV => $v)
                        @php
                            $itemsStr = $v->detalles->map(function ($d) {
                                $medName = $d->medicamento?->nombre_comercial ?? ($d->nombre_producto ?: 'Medicamento');
                                $loteCod = $d->lote?->lote_codigo ? " [{$d->lote->lote_codigo}]" : '';
                                return "{$d->cantidad}x {$medName}{$loteCod}";
                            })->implode(' • ');
                            $metaExtraStr = $v->detalles->map(fn ($d) => ($d->medicamento?->categoria ?? '').' '.($d->medicamento?->laboratorio ?? ''))->unique()->implode(' ');
                            $convName = $v->convenio?->nombre_convenio ?? 'Particular (Sin convenio)';
                            $cliStr = $v->cliente ? "{$v->cliente->nombre_completo} {$v->cliente->rut}" : '';
                            $searchBlob = mb_strtolower(trim("{$v->folio_documento} {$v->id_venta} ".($v->usuario?->nombre_completo ?? 'Mesón POS')." {$itemsStr} {$metaExtraStr} {$convName} {$cliStr}"));
@endphp
                        <tr class="venta-pos-row hover:bg-slate-50/80"
                            data-idx="{{ $idxV }}"
                            data-date="{{ $v->fecha_venta?->toDateString() }}"
                            data-hour="{{ $v->fecha_venta ? $v->fecha_venta->format('H').':00' : '' }}"
                            data-total="{{ (int) round($v->total) }}"
                            data-dcto="{{ (int) round($v->descuento_total) }}"
                            data-has-conv="{{ $v->id_convenio ? '1' : '0' }}"
                            data-has-cli="{{ $v->id_cliente ? '1' : '0' }}"
                            data-search="{{ $searchBlob }}">
                            <td class="py-3 px-4 font-mono-code font-bold text-slate-900 whitespace-nowrap">
                                <a class="text-blue-800 underline" href="{{ $v->urlComprobante() }}">{{ $v->folio_documento }}</a>
                            </td>
                            <td class="py-3 px-4 font-mono-code text-[11px] text-slate-500 whitespace-nowrap">{{ $v->fecha_venta?->format('d-m-Y H:i') }}</td>
                            <td class="py-3 px-4 text-slate-700 font-medium whitespace-nowrap">{{ $v->usuario?->nombre_completo ?? 'Mesón POS' }}</td>
                            <td class="py-3 px-4 text-[11px] text-slate-600 max-w-md truncate" title="{{ $itemsStr }}">
                                {{ $itemsStr ?: 'Dispensación en mesón' }}
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                @if($v->convenio)
                                    <span class="px-2 py-0.5 rounded bg-blue-50 text-[#1E40AF] font-bold text-[10px] border border-blue-200">
                                        {{ $v->convenio->nombre_convenio }} ({{ number_format($v->convenio->porcentaje_descuento, 0) }}%)
                                    </span>
                                @else
                                    <span class="text-[11px] text-slate-400">Particular</span>
                                @endif
                                @if($v->cliente)
                                    <div class="text-[10px] text-slate-500 font-mono-code mt-0.5">
                                        ⭐ {{ $v->cliente->rut }} • {{ \Illuminate\Support\Str::limit($v->cliente->nombre_completo, 20) }}
                                    </div>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-right font-mono-code text-slate-600 whitespace-nowrap">${{ number_format($v->subtotal, 0, ',', '.') }}</td>
                            <td class="py-3 px-4 text-right font-mono-code text-slate-600 whitespace-nowrap">${{ number_format($v->iva, 0, ',', '.') }}</td>
                            <td class="py-3 px-4 text-right font-mono-code font-semibold text-emerald-700 whitespace-nowrap">-${{ number_format($v->descuento_total, 0, ',', '.') }}</td>
                            <td class="py-3 px-4 text-right font-mono-code font-extrabold text-slate-900 whitespace-nowrap">${{ number_format($v->total, 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-8 text-center text-slate-400 text-xs">No hay boletas registradas en este período.</td>
                        </tr>
                    @endforelse
                    <tr id="ventas-empty-dynamic" class="hidden">
                        <td colspan="9" class="py-8 text-center text-slate-400 text-xs">Ninguna boleta coincide con el filtro activo.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="px-5 py-2.5 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-600">
            <span id="ventas-counter-label">Mostrando boletas recientes</span>
            <span id="ventas-sum-label" class="font-mono-code font-bold text-slate-900"></span>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- 6. ÚLTIMAS COMPRAS Y ABASTECIMIENTO DE INVENTARIO (9 COLUMNAS COMPLETAS)  -->
    <!-- ========================================================================= -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-bold text-slate-900">Últimas Compras y Abastecimiento de Inventario (Ingresos de Lotes y Catálogo)</h2>
                <p class="text-[11px] text-slate-500">Registro en tiempo real de adquisiciones de medicamentos y nuevas remesas ingresadas a Bodega o Vitrina.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('inventario.index', ['ubicacion' => 'BODEGA']) }}"
                   class="px-3 py-1.5 rounded-lg border border-blue-200 bg-blue-50 hover:bg-blue-100 text-[#1E40AF] text-[11px] font-bold transition">
                    + Ingresar Lote / Compra
                </a>
                <a href="{{ route('dashboard.export.pdf', ['tipo' => 'inventario', 'descargar' => 1]) }}"
                   class="px-3 py-1.5 rounded-lg border border-red-200 bg-red-50 hover:bg-red-100 text-red-700 text-[11px] font-bold transition">
                    ⬇️ PDF (.pdf)
                </a>
                <a href="{{ route('dashboard.export.excel', ['tipo' => 'inventario']) }}"
                   class="px-3 py-1.5 rounded-lg border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-[11px] font-bold transition">
                    ⬇️ Excel (.xlsx)
                </a>
            </div>
        </div>

        <div class="px-5 py-2.5 bg-slate-50/80 border-b border-slate-200/80 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 text-xs">
            <input type="search" id="compras-search-input" oninput="filterComprasTable()"
                   placeholder="🔍 Buscar código de lote, medicamento, principio activo o laboratorio..."
                   class="w-full sm:w-80 px-3 py-1.5 rounded-xl border border-slate-300 bg-white text-xs outline-none focus:border-[#1E40AF]">
            <div class="flex items-center gap-2">
                <div class="inline-flex rounded-xl border border-slate-200 bg-white p-0.5 text-[11px] font-semibold">
                    <button type="button" data-ctab="ALL" onclick="setComprasLoc('ALL')" class="ctab-btn px-2.5 py-1 rounded-lg bg-slate-900 text-white transition">Todas</button>
                    <button type="button" data-ctab="VITRINA" onclick="setComprasLoc('VITRINA')" class="ctab-btn px-2.5 py-1 rounded-lg text-slate-600 hover:text-slate-900 transition">Vitrina</button>
                    <button type="button" data-ctab="BODEGA" onclick="setComprasLoc('BODEGA')" class="ctab-btn px-2.5 py-1 rounded-lg text-slate-600 hover:text-slate-900 transition">Bodega</button>
                </div>
                <select id="compras-limit-select" onchange="filterComprasTable()" class="px-2 py-1.5 rounded-xl border border-slate-300 bg-white text-[11px] font-semibold text-slate-700 outline-none">
                    <option value="10">Mostrar 10</option>
                    <option value="25">Mostrar 25</option>
                    <option value="999">Ver todos</option>
                </select>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-200 text-[10px] font-bold uppercase text-slate-400 bg-slate-50/70 whitespace-nowrap">
                        <th class="py-3 px-4">Código Lote</th>
                        <th class="py-3 px-4">Fecha Ingreso</th>
                        <th class="py-3 px-4">Medicamento / Principio Activo</th>
                        <th class="py-3 px-4">Laboratorio</th>
                        <th class="py-3 px-4 text-center">Ubicación</th>
                        <th class="py-3 px-4 text-center">Unidades</th>
                        <th class="py-3 px-4 text-right">Precio Unit.</th>
                        <th class="py-3 px-4 text-right">Valorización Lote</th>
                        <th class="py-3 px-4 text-center">Vencimiento FEFO</th>
                    </tr>
                </thead>
                <tbody id="compras-lotes-tbody" class="divide-y divide-slate-100 text-xs">
                    @forelse($ultimasComprasLotes ?? [] as $loteCompra)
                        @php
                            $medCompra = $loteCompra->medicamento;
                            $precioU = (int) round($medCompra?->precio_unitario ?? 0);
                            $valLote = $precioU * (int) $loteCompra->cantidad;
                            $compraSearch = mb_strtolower(trim("{$loteCompra->lote_codigo} ".($medCompra?->nombre_comercial ?? '').' '.($medCompra?->principio_activo ?? '').' '.($medCompra?->laboratorio ?? '')));
@endphp
                        <tr class="compra-lote-row hover:bg-slate-50/80"
                            data-loc="{{ $loteCompra->ubicacion }}"
                            data-search="{{ $compraSearch }}">
                            <td class="py-3 px-4 font-mono-code font-bold text-slate-800 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded bg-slate-100 border border-slate-200">{{ $loteCompra->lote_codigo }}</span>
                            </td>
                            <td class="py-3 px-4 font-mono-code text-[11px] text-slate-500 whitespace-nowrap">
                                {{ $loteCompra->fecha_ingreso?->format('d-m-Y') ?? now()->format('d-m-Y') }}
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-bold text-slate-900">{{ $medCompra?->nombre_comercial ?? 'Medicamento' }}</div>
                                <div class="text-[11px] text-slate-400">{{ $medCompra?->principio_activo }}</div>
                            </td>
                            <td class="py-3 px-4 text-slate-600 whitespace-nowrap">{{ $medCompra?->laboratorio }}</td>
                            <td class="py-3 px-4 text-center whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $loteCompra->ubicacion === 'VITRINA' ? 'bg-blue-50 text-blue-700 border border-blue-200' : 'bg-slate-100 text-slate-700 border border-slate-300' }}">
                                    {{ $loteCompra->ubicacion }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-center font-mono-code font-bold text-slate-900 whitespace-nowrap">
                                {{ number_format($loteCompra->cantidad, 0, ',', '.') }} u.
                            </td>
                            <td class="py-3 px-4 text-right font-mono-code text-slate-600 whitespace-nowrap">
                                ${{ number_format($precioU, 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-4 text-right font-mono-code font-extrabold text-emerald-700 whitespace-nowrap">
                                ${{ number_format($valLote, 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-4 text-center font-mono-code text-[11px] text-slate-600 whitespace-nowrap">
                                {{ $loteCompra->fecha_vencimiento?->format('d-m-Y') }} ({{ $loteCompra->dias_restantes }}d)
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-8 text-center text-slate-400 text-xs">No hay registros de abastecimiento recientes.</td>
                        </tr>
                    @endforelse
                    <tr id="compras-empty-dynamic" class="hidden">
                        <td colspan="9" class="py-8 text-center text-slate-400 text-xs">Ningún lote coincide con la búsqueda.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

</div>

<!-- ============================================================================= -->
<!-- MODAL 1: EDITOR VISUAL Y CREADOR INTERACTIVO DE GRÁFICOS (CON PREVIEW VIVO)   -->
<!-- ============================================================================= -->
<div id="modal-widget-studio" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-5xl max-h-[92vh] overflow-hidden flex flex-col">
        <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
            <div>
                <h3 id="studio-modal-heading" class="text-sm font-extrabold">✨ Editor Visual de Gráfico</h3>
                <p class="text-[11px] text-slate-300">Personaliza datos, cruza métricas, cambia el estilo visual y mira el resultado al instante.</p>
            </div>
            <button type="button" onclick="closeWidgetStudioModal()" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold">✕</button>
        </div>

        <div class="p-6 overflow-y-auto grid grid-cols-1 lg:grid-cols-12 gap-6 flex-1">
            <div class="lg:col-span-6 space-y-4 text-xs">
                <div>
                    <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mb-1.5">Ideas rápidas en 1 clic</label>
                    <div class="flex flex-wrap gap-1.5">
                        <button type="button" onclick="applyStudioPreset('ingresos_dcto')" class="px-2.5 py-1 rounded-lg bg-blue-50 hover:bg-blue-100 text-[#1E40AF] font-bold border border-blue-200 transition">💰 Ingresos vs. Descuentos</button>
                        <button type="button" onclick="applyStudioPreset('demanda_stock')" class="px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-800 font-bold border border-indigo-200 transition">📦 Vendidas vs. Vitrina</button>
                        <button type="button" onclick="applyStudioPreset('radar_cat')" class="px-2.5 py-1 rounded-lg bg-violet-50 hover:bg-violet-100 text-violet-800 font-bold border border-violet-200 transition">🕸️ Radar Categorías</button>
                        <button type="button" onclick="applyStudioPreset('bloques_lab')" class="px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-bold border border-emerald-200 transition">🧩 Mapa Laboratorios</button>
                    </div>
                </div>

                <div>
                    <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1.5">1. Tipo de Visualización</label>
                    <div class="grid grid-cols-3 gap-2">
                        @foreach([
                            ['k' => 'columns', 'i' => '📊', 'n' => 'Columnas'],
                            ['k' => 'area', 'i' => '📈', 'n' => 'Curva Suave'],
                            ['k' => 'bars', 'i' => '📉', 'n' => 'Ranking Barras'],
                            ['k' => 'donut', 'i' => '🍩', 'n' => 'Anillo'],
                            ['k' => 'radar', 'i' => '🕸️', 'n' => 'Radar Estrella'],
                            ['k' => 'treemap', 'i' => '🧩', 'n' => 'Mapa Bloques'],
                        ] as $tp)
                            <button type="button" data-stype="{{ $tp['k'] }}" onclick="selectStudioType('{{ $tp['k'] }}')"
                                    class="studio-type-btn p-2.5 rounded-xl border text-left transition flex items-center gap-2">
                                <span class="text-base">{{ $tp['i'] }}</span>
                                <span class="font-bold text-[11px]">{{ $tp['n'] }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">2. ¿Qué información analizar? (Eje)</label>
                        <select id="st-source" onchange="onStudioSourceChange()" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white font-bold text-slate-800 outline-none focus:border-[#1E40AF]">
                            <option value="series:7d">📅 Evolución Diaria — Últimos 7 Días</option>
                            <option value="series:14d">📅 Evolución Diaria — Últimos 14 Días</option>
                            <option value="series:30d">📅 Evolución Mensual — Últimos 30 Días</option>
                            <option value="series:horas">🕒 Actividad por Hora POS (08:00 a 22:00)</option>
                            <option value="dim:productos">💊 Medicamentos y Productos</option>
                            <option value="dim:categorias">📂 Categorías Terapéuticas</option>
                            <option value="dim:laboratorios">🏭 Laboratorios Farmacéuticos</option>
                            <option value="dim:vendedores">👤 Vendedores / Operadores POS</option>
                            <option value="dim:convenios">🏥 Convenios de Salud vs. Particular</option>
                            <option value="dim:estado_fefo">⏳ Salud de Lotes y Vencimientos FEFO</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">3. Métrica Principal</label>
                        <select id="st-metric1" onchange="updateStudioPreview()" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white font-semibold text-slate-800 outline-none focus:border-[#1E40AF]"></select>
                    </div>

                    <div>
                        <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">4. Comparar con (Opcional)</label>
                        <select id="st-metric2" onchange="updateStudioPreview()" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white font-semibold text-slate-700 outline-none focus:border-[#1E40AF]"></select>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    <div class="col-span-2 sm:col-span-3">
                        <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">Título Personalizado (Opcional)</label>
                        <input type="text" id="st-title" oninput="updateStudioPreview()" maxlength="80"
                               placeholder="Dejar vacío para título inteligente automático..."
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-slate-800 outline-none focus:border-[#1E40AF]">
                    </div>

                    <div>
                        <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">Orden</label>
                        <select id="st-sort" onchange="updateStudioPreview()" class="w-full px-2.5 py-2 rounded-xl border border-slate-300 bg-white font-semibold">
                            <option value="natural">Cronológico / Natural</option>
                            <option value="desc">Mayor a menor ↓</option>
                            <option value="asc">Menor a mayor ↑</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">Elementos</label>
                        <select id="st-limit" onchange="updateStudioPreview()" class="w-full px-2.5 py-2 rounded-xl border border-slate-300 bg-white font-semibold">
                            <option value="5">Top 5</option>
                            <option value="6">Top 6</option>
                            <option value="8" selected>Top 8</option>
                            <option value="12">Top 12</option>
                            <option value="25">Hasta 25</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">Ancho en Pantalla</label>
                        <select id="st-span" onchange="updateStudioPreview()" class="w-full px-2.5 py-2 rounded-xl border border-slate-300 bg-white font-semibold">
                            <option value="4">1/3 Compacto</option>
                            <option value="6" selected>1/2 Medio</option>
                            <option value="8">2/3 Amplio</option>
                            <option value="12">100% Completo</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                    <div>
                        <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1.5">Paleta de Color</label>
                        <div class="flex items-center gap-2">
                            @foreach([
                                ['k' => 'ocean', 'c' => '#2563EB', 't' => 'Océano'],
                                ['k' => 'emerald', 'c' => '#10B981', 't' => 'Esmeralda'],
                                ['k' => 'violet', 'c' => '#7C3AED', 't' => 'Violeta'],
                                ['k' => 'amber', 'c' => '#F59E0B', 't' => 'Ámbar'],
                                ['k' => 'rose', 'c' => '#E11D48', 't' => 'Coral'],
                                ['k' => 'multi', 'c' => 'conic-gradient(#2563EB,#10B981,#F59E0B,#E11D48,#7C3AED)', 't' => 'Multicolor'],
                            ] as $sw)
                                <button type="button" data-spal="{{ $sw['k'] }}" onclick="selectStudioPalette('{{ $sw['k'] }}')"
                                        title="{{ $sw['t'] }}"
                                        class="studio-pal-btn w-7 h-7 rounded-full border-2 border-white shadow-sm ring-2 ring-transparent transition"
                                        style="background: {{ $sw['c'] }}"></button>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1.5">Estilo de Tarjeta</label>
                        <div class="inline-flex rounded-xl border border-slate-200 bg-slate-50 p-0.5 text-[11px] font-bold">
                            <button type="button" data-stheme="light" onclick="selectStudioTheme('light')" class="studio-theme-btn px-3 py-1 rounded-lg transition">☀️ Clara</button>
                            <button type="button" data-stheme="dark" onclick="selectStudioTheme('dark')" class="studio-theme-btn px-3 py-1 rounded-lg transition">🌙 Midnight</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-6 flex flex-col justify-between bg-slate-100/80 rounded-2xl border border-slate-200/90 p-5">
                <div class="flex items-center justify-between mb-3">
                    <span class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500">Vista Previa Interactiva en Vivo</span>
                    <span class="text-[10px] font-semibold text-blue-700">Así se verá en tu lienzo</span>
                </div>
                <div id="studio-live-card-holder" class="my-auto"></div>
                <p class="text-[11px] text-slate-400 mt-3 text-center">Una vez guardado, podrás arrastrarlo libremente a cualquier posición.</p>
            </div>
        </div>

        <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-between">
            <button type="button" onclick="closeWidgetStudioModal()" class="px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-xs font-bold text-slate-700">
                Cancelar
            </button>
            <button type="button" onclick="saveStudioWidget()" class="px-5 py-2 rounded-xl bg-[#1E40AF] hover:bg-blue-900 text-white text-xs font-extrabold shadow-sm transition">
                💾 Guardar en mi Dashboard
            </button>
        </div>
    </div>
</div>

<!-- ============================================================================= -->
<!-- MODAL 2: CENTRO DE EXPORTACIÓN OFICIAL BAJO DEMANDA (PDF DIRECTO Y EXCEL)     -->
<!-- ============================================================================= -->
<div id="modal-export-center" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-3xl overflow-hidden">
        <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
            <div>
                <div class="flex items-center gap-2">
                    <h2 class="text-sm font-extrabold">Centro de Exportación Oficial y Reportes Reglamentarios</h2>
                    <span id="exp-selected-badge" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/20 text-emerald-200 border border-emerald-400/30">
                        6 módulos
                    </span>
                </div>
                <p class="text-[11px] text-slate-300 mt-0.5">Descarga instantánea en PDF directo (.pdf) o libro Microsoft Excel (.xlsx) • Res. ISP #4421</p>
            </div>
            <button type="button" onclick="closeExportModal()" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold">✕</button>
        </div>

        <form id="export-center-form" method="GET" action="{{ route('dashboard.export.excel') }}" class="p-6 space-y-5 text-xs">
            <input type="hidden" id="exp-tipo-hidden" name="tipo" value="integral">
            <input type="hidden" id="exp-descargar-flag" name="descargar" value="" disabled>
            <input type="hidden" name="id_usuario" value="{{ $vendedorActual }}">
            <input type="hidden" name="convenio" value="{{ $convenioActual }}">

            <div>
                <div class="flex items-center justify-between mb-2">
                    <label class="text-[11px] font-extrabold uppercase tracking-wider text-slate-600">1. Elige qué módulos incluir en el archivo</label>
                    <button type="button" onclick="toggleAllExportModules(true)" class="text-[11px] font-bold text-[#1E40AF] hover:underline">✓ Marcar todos</button>
                </div>

                @php
                    $modulosCards = [
                        ['key' => 'ventas', 'icon' => '💰', 'title' => 'Ventas y SII', 'meta' => $boletasEmitidasDia.' boletas • IVA 19%'],
                        ['key' => 'inventario', 'icon' => '📦', 'title' => 'Inventario FEFO', 'meta' => $totalLotesActivos.' lotes activos'],
                        ['key' => 'isp', 'icon' => '🧪', 'title' => 'Libro Control ISP', 'meta' => ($ispAutorizadasCount + $ispPendientesCount).' recetas D.S. 404'],
                        ['key' => 'convenios', 'icon' => '🏥', 'title' => 'Convenios Salud', 'meta' => $conveniosResumen->count().' programas'],
                        ['key' => 'clientes', 'icon' => '⭐', 'title' => 'Clientes Afiliados', 'meta' => $clientesAfiliadosActivosCount.' socios'],
                        ['key' => 'auditoria', 'icon' => '🛡️', 'title' => 'Auditoría Logs', 'meta' => 'Sesiones y SHA-256'],
                    ];
@endphp

                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                    @foreach($modulosCards as $mc)
                        <div class="exp-module-card group relative rounded-xl border border-blue-300 bg-blue-50/50 p-3 transition cursor-pointer select-none"
                             onclick="toggleModuleCard('{{ $mc['key'] }}', event)">
                            <div class="flex items-center justify-between gap-1 mb-1">
                                <span class="text-base leading-none">{{ $mc['icon'] }}</span>
                                <div class="flex items-center gap-1.5">
                                    <button type="button"
                                            onclick="soloExportModule('{{ $mc['key'] }}', event)"
                                            class="opacity-0 group-hover:opacity-100 px-1.5 py-0.5 rounded bg-white border border-slate-200 text-[9px] font-bold text-slate-600 hover:text-[#1E40AF] transition">
                                        Solo este
                                    </button>
                                    <input type="checkbox" name="secciones[]" value="{{ $mc['key'] }}" checked
                                           onchange="syncExportModulesUI()"
                                           onclick="event.stopPropagation()"
                                           class="exp-sec-check rounded text-[#1E40AF] focus:ring-0 w-4 h-4 cursor-pointer">
                                </div>
                            </div>
                            <div class="font-bold text-slate-900 text-xs">{{ $mc['title'] }}</div>
                            <div class="text-[10px] text-slate-500 mt-0.5">{{ $mc['meta'] }}</div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-slate-100">
                <div>
                    <label for="exp-periodo" class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">2. Período a Exportar</label>
                    <select id="exp-periodo" name="periodo" onchange="onExportPeriodoChange()"
                            class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white font-semibold text-slate-800 outline-none focus:border-[#1E40AF]">
                        <option value="todo" {{ $periodoActual === 'todo' ? 'selected' : '' }}>Histórico Completo</option>
                        <option value="hoy" {{ $periodoActual === 'hoy' ? 'selected' : '' }}>Turno de Hoy</option>
                        <option value="7dias" {{ $periodoActual === '7dias' ? 'selected' : '' }}>Últimos 7 Días</option>
                        <option value="mes" {{ $periodoActual === 'mes' ? 'selected' : '' }}>Este Mes ({{ ucfirst(now()->translatedFormat('F')) }})</option>
                        <option value="rango" {{ ($desdeActual !== '' || $hastaActual !== '') ? 'selected' : '' }}>📅 Elegir fechas exactas...</option>
                    </select>
                </div>

                <div id="exp-stock-scope-wrap">
                    <label for="exp-ubicacion-stock" class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">Filtro Hoja Inventario</label>
                    <select id="exp-ubicacion-stock" name="ubicacion_stock"
                            class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white font-semibold text-slate-800 outline-none focus:border-[#1E40AF]">
                        <option value="TODOS">Todo el stock (Vitrina + Bodega)</option>
                        <option value="VITRINA">Solo stock en Vitrina</option>
                        <option value="BODEGA">Solo stock en Bodega</option>
                        <option value="POR_VENCER">Solo lotes por vencer (&le; 30d)</option>
                        <option value="BAJAS">Solo mermas / dados de baja</option>
                    </select>
                </div>

                <div id="exp-custom-dates" class="{{ ($desdeActual !== '' || $hastaActual !== '') ? 'grid' : 'hidden' }} sm:col-span-2 grid-cols-2 gap-3">
                    <div>
                        <label for="exp-desde" class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Fecha Desde</label>
                        <input type="date" id="exp-desde" name="fecha_desde" value="{{ $desdeActual }}" min="2020-01-01" max="{{ now()->toDateString() }}"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white font-mono-code">
                    </div>
                    <div>
                        <label for="exp-hasta" class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Fecha Hasta</label>
                        <input type="date" id="exp-hasta" name="fecha_hasta" value="{{ $hastaActual }}" min="2020-01-01" max="{{ now()->toDateString() }}"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white font-mono-code">
                    </div>
                </div>
            </div>

            <div class="pt-4 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2">
                <button type="submit"
                        onclick="prepareExportSubmit('{{ route('dashboard.export.pdf') }}', false, true)"
                        class="px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-bold transition">
                    🖨️ Abrir Acta Imprimible
                </button>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="submit"
                            onclick="prepareExportSubmit('{{ route('dashboard.export.pdf') }}', true, false)"
                            class="px-5 py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white font-extrabold shadow-sm transition">
                        ⬇️ PDF Directo (.pdf)
                    </button>
                    <button type="submit"
                            onclick="prepareExportSubmit('{{ route('dashboard.export.excel') }}', false, false)"
                            class="px-5 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-extrabold shadow-sm transition">
                        ⬇️ Excel (.xlsx)
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ============================================================================= -->
<!-- MODAL 3: EDITOR Y CREADOR DE TARJETAS DE INDICADORES KPI                      -->
<!-- ============================================================================= -->
<div id="modal-kpi-studio" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-4xl max-h-[92vh] overflow-hidden flex flex-col">
        <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
            <div>
                <h3 id="kpi-modal-heading" class="text-sm font-extrabold">✨ Configurar Tarjeta de Indicador</h3>
                <p class="text-[11px] text-slate-300">Elige entre métricas reales de la farmacia, define una meta con barra de avance o escribe un recordatorio propio.</p>
            </div>
            <button type="button" onclick="closeKpiStudioModal()" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold">✕</button>
        </div>

        <div class="p-6 overflow-y-auto grid grid-cols-1 lg:grid-cols-12 gap-6 flex-1">
            <div class="lg:col-span-7 space-y-4 text-xs">
                <div>
                    <label for="ks-key" class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">1. ¿Qué información quieres mostrar?</label>
                    <select id="ks-key" onchange="onKpiKeyChange()" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white font-bold text-slate-800 outline-none focus:border-[#1E40AF]"></select>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="sm:col-span-2">
                        <label for="ks-title" class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">2. Título Personalizado (Opcional)</label>
                        <input type="text" id="ks-title" oninput="updateKpiStudioPreview()" maxlength="60"
                               placeholder="Automático según indicador elegido..."
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-slate-800 outline-none focus:border-[#1E40AF]">
                    </div>

                    <!-- Campos exclusivos para Indicador / Recordatorio Libre -->
                    <div id="ks-free-fields" class="hidden sm:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-3 p-3 rounded-xl bg-blue-50/60 border border-blue-200">
                        <div>
                            <label for="ks-custom-main" class="block text-[10px] font-bold uppercase text-blue-900 mb-1">Valor o Cifra Principal</label>
                            <input type="text" id="ks-custom-main" oninput="updateKpiStudioPreview()" maxlength="40"
                                   placeholder="Ej: $500.000 o 10:00 hrs"
                                   class="w-full px-2.5 py-1.5 rounded-lg border border-blue-300 bg-white font-bold text-slate-900 outline-none">
                        </div>
                        <div>
                            <label for="ks-custom-badge" class="block text-[10px] font-bold uppercase text-blue-900 mb-1">Etiqueta Superior</label>
                            <input type="text" id="ks-custom-badge" oninput="updateKpiStudioPreview()" maxlength="28"
                                   placeholder="Ej: Meta Turno / Aviso"
                                   class="w-full px-2.5 py-1.5 rounded-lg border border-blue-300 bg-white text-slate-800 outline-none">
                        </div>
                    </div>

                    <div>
                        <label for="ks-goal" class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">3. Meta Numérica Opcional (Avance %)</label>
                        <input type="number" id="ks-goal" oninput="updateKpiStudioPreview()" min="0" step="1"
                               placeholder="Ej: 250000 (vacío = sin barra)"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white font-mono-code text-slate-800 outline-none focus:border-[#1E40AF]">
                    </div>

                    <div>
                        <label for="ks-link" class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">4. Enlace Rápido al Pie</label>
                        <select id="ks-link" onchange="updateKpiStudioPreview()" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white font-semibold text-slate-800 outline-none focus:border-[#1E40AF]">
                            <option value="auto">Automático del indicador</option>
                            <option value="none">Sin enlace</option>
                            <option value="pos">Ir al Punto de Venta (POS) →</option>
                            <option value="comprobantes">Ver Boletas y Facturas →</option>
                            <option value="inventario">Ir a Inventario General →</option>
                            <option value="abastecer">Abastecer Poco Stock →</option>
                            <option value="fefo">Controlar Lotes FEFO →</option>
                            <option value="isp">Bandeja Q.F. / ISP →</option>
                            <option value="convenios">Ir a Convenios →</option>
                            <option value="afiliados">Ir a Clientes Afiliados →</option>
                            <option value="usuarios">Ir a Usuarios y Logs →</option>
                        </select>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="ks-note" class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">5. Nota Inferior Personalizada (Opcional)</label>
                        <input type="text" id="ks-note" oninput="updateKpiStudioPreview()" maxlength="90"
                               placeholder="Dejar vacío para mostrar el desglose automático en tiempo real..."
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-slate-800 outline-none focus:border-[#1E40AF]">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-1">
                    <div>
                        <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1.5">Color Acento</label>
                        <div class="flex items-center gap-1.5">
                            @foreach([
                                ['k' => 'blue', 'c' => '#2563EB'],
                                ['k' => 'indigo', 'c' => '#6366F1'],
                                ['k' => 'emerald', 'c' => '#10B981'],
                                ['k' => 'cyan', 'c' => '#0891B2'],
                                ['k' => 'amber', 'c' => '#F59E0B'],
                                ['k' => 'rose', 'c' => '#E11D48'],
                            ] as $kc)
                                <button type="button" data-kcol="{{ $kc['k'] }}" onclick="selectKpiColor('{{ $kc['k'] }}')"
                                        class="kpi-col-btn w-6 h-6 rounded-full border-2 border-white shadow-sm transition"
                                        style="background: {{ $kc['c'] }}"></button>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1.5">Estilo</label>
                        <div class="inline-flex rounded-xl border border-slate-200 bg-slate-50 p-0.5 text-[11px] font-bold">
                            <button type="button" data-ktheme="light" onclick="selectKpiTheme('light')" class="kpi-theme-btn px-2.5 py-1 rounded-lg transition">☀️ Clara</button>
                            <button type="button" data-ktheme="dark" onclick="selectKpiTheme('dark')" class="kpi-theme-btn px-2.5 py-1 rounded-lg transition">🌙 Oscura</button>
                        </div>
                    </div>

                    <div>
                        <label for="ks-span" class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">Tamaño</label>
                        <select id="ks-span" onchange="updateKpiStudioPreview()" class="w-full px-2.5 py-1.5 rounded-xl border border-slate-300 bg-white font-semibold">
                            <option value="3">1/4 Compacta</option>
                            <option value="4" selected>1/3 Estándar</option>
                            <option value="6">1/2 Amplia</option>
                            <option value="12">100% Completa</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-5 flex flex-col justify-between bg-slate-100/80 rounded-2xl border border-slate-200 p-5">
                <span class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500">Vista Previa en Vivo</span>
                <div id="kpi-live-preview-holder" class="my-auto py-4"></div>
                <p class="text-[11px] text-slate-400 text-center">Puedes reordenar esta tarjeta arrastrándola una vez guardada.</p>
            </div>
        </div>

        <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-between">
            <button type="button" onclick="closeKpiStudioModal()" class="px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-xs font-bold text-slate-700">
                Cancelar
            </button>
            <button type="button" onclick="saveKpiStudioCard()" class="px-5 py-2 rounded-xl bg-[#1E40AF] hover:bg-blue-900 text-white text-xs font-extrabold shadow-sm transition">
                💾 Guardar Indicador
            </button>
        </div>
    </div>
</div>

<script>
    (() => {
        const STORAGE_KEY = 'farmanet_bi_canvas_v4';
        const rawPayload = document.getElementById('dashboard-analytics-json')?.textContent || '{}';
        let analytics = { series: {}, dimensions: {} };
        try {
            analytics = JSON.parse(rawPayload);
        } catch {
            analytics = { series: {}, dimensions: {} };
        }

        const clpFmt = new Intl.NumberFormat('es-CL');
        const fmtMoney = (n) => '$' + clpFmt.format(Math.round(Number(n) || 0));
        const fmtNum = (n) => clpFmt.format(Math.round(Number(n) || 0));
        const escHtml = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

        const SOURCES_META = {
            'series:7d': { label: 'Últimos 7 Días', metrics: ['monto', 'neto', 'iva', 'descuento', 'boletas', 'unidades', 'ticket'], defaultSort: 'natural' },
            'series:14d': { label: 'Últimos 14 Días', metrics: ['monto', 'neto', 'iva', 'descuento', 'boletas', 'unidades', 'ticket'], defaultSort: 'natural' },
            'series:30d': { label: 'Últimos 30 Días', metrics: ['monto', 'neto', 'iva', 'descuento', 'boletas', 'unidades', 'ticket'], defaultSort: 'natural' },
            'series:horas': { label: 'Horario POS (08-22h)', metrics: ['monto', 'neto', 'iva', 'descuento', 'boletas', 'unidades', 'ticket'], defaultSort: 'natural' },
            'dim:productos': { label: 'Medicamentos y Productos', metrics: ['unidades', 'monto', 'boletas', 'stock_vitrina', 'stock_bodega', 'stock_total', 'valor_stock'], defaultSort: 'desc' },
            'dim:categorias': { label: 'Categorías Terapéuticas', metrics: ['monto', 'unidades', 'valor_stock', 'stock_total', 'stock_vitrina', 'stock_bodega', 'productos_count'], defaultSort: 'desc' },
            'dim:laboratorios': { label: 'Laboratorios', metrics: ['monto', 'unidades', 'valor_stock', 'stock_total', 'productos_count'], defaultSort: 'desc' },
            'dim:vendedores': { label: 'Operadores POS', metrics: ['monto', 'neto', 'descuento', 'boletas', 'unidades', 'ticket'], defaultSort: 'desc' },
            'dim:convenios': { label: 'Convenios vs. Particular', metrics: ['monto', 'descuento', 'boletas', 'unidades', 'ticket'], defaultSort: 'desc' },
            'dim:estado_fefo': { label: 'Semáforo Lotes FEFO', metrics: ['valor_stock', 'stock_total', 'stock_vitrina', 'stock_bodega', 'lotes_count'], defaultSort: 'natural' },
        };

        const METRICS_META = {
            monto: { label: 'Ingresos Recaudados ($)', short: 'Ingresos', isMoney: true, suffix: '' },
            neto: { label: 'Monto Neto SII ($)', short: 'Neto SII', isMoney: true, suffix: '' },
            iva: { label: 'IVA Débito 19% ($)', short: 'IVA 19%', isMoney: true, suffix: '' },
            descuento: { label: 'Bonificaciones / Ahorro ($)', short: 'Bonificación', isMoney: true, suffix: '' },
            ticket: { label: 'Ticket Promedio ($)', short: 'Ticket Prom.', isMoney: true, suffix: '' },
            valor_stock: { label: 'Valorización Stock ($)', short: 'Valor Stock', isMoney: true, suffix: '' },
            unidades: { label: 'Unidades Dispensadas (u.)', short: 'Unidades', isMoney: false, suffix: ' u.' },
            boletas: { label: 'Cantidad de Boletas (#)', short: 'Boletas', isMoney: false, suffix: ' bol.' },
            stock_total: { label: 'Stock Total (u.)', short: 'Stock Total', isMoney: false, suffix: ' u.' },
            stock_vitrina: { label: 'Stock en Vitrina (u.)', short: 'Vitrina', isMoney: false, suffix: ' u.' },
            stock_bodega: { label: 'Stock en Bodega (u.)', short: 'Bodega', isMoney: false, suffix: ' u.' },
            productos_count: { label: 'N° Productos (#)', short: 'Productos', isMoney: false, suffix: ' prod.' },
            lotes_count: { label: 'N° Lotes (#)', short: 'Lotes', isMoney: false, suffix: ' lotes' },
        };

        const PALETTES = {
            ocean: { p1: '#2563EB', p1End: '#06B6D4', p2: '#10B981', series: ['#2563EB', '#0EA5E9', '#06B6D4', '#3B82F6', '#6366F1', '#14B8A6', '#1E40AF', '#64748B'] },
            emerald: { p1: '#10B981', p1End: '#14B8A6', p2: '#3B82F6', series: ['#10B981', '#059669', '#14B8A6', '#0EA5E9', '#2563EB', '#84CC16', '#047857', '#64748B'] },
            violet: { p1: '#7C3AED', p1End: '#EC4899', p2: '#06B6D4', series: ['#7C3AED', '#8B5CF6', '#EC4899', '#6366F1', '#3B82F6', '#14B8A6', '#A855F7', '#64748B'] },
            amber: { p1: '#F59E0B', p1End: '#EA580C', p2: '#2563EB', series: ['#F59E0B', '#EA580C', '#EF4444', '#10B981', '#3B82F6', '#8B5CF6', '#D97706', '#64748B'] },
            rose: { p1: '#E11D48', p1End: '#FB7185', p2: '#0EA5E9', series: ['#E11D48', '#F43F5E', '#FB923C', '#8B5CF6', '#0EA5E9', '#10B981', '#BE123C', '#64748B'] },
            multi: { p1: '#2563EB', p1End: '#7C3AED', p2: '#10B981', series: ['#2563EB', '#10B981', '#F59E0B', '#7C3AED', '#E11D48', '#06B6D4', '#84CC16', '#64748B'] },
        };

        function formatMetric(metricKey, val, compact = false) {
            const m = METRICS_META[metricKey] || { isMoney: false, suffix: '' };
            const n = Number(val) || 0;
            if (m.isMoney) {
                if (compact && Math.abs(n) >= 1000000) return '$' + (n / 1000000).toFixed(1) + 'M';
                if (compact && Math.abs(n) >= 1000) return '$' + Math.round(n / 1000) + 'k';
                return fmtMoney(n);
            }
            if (compact && Math.abs(n) >= 1000) return (n / 1000).toFixed(1) + 'k';
            return fmtNum(n) + (compact ? '' : m.suffix);
        }

        function getRowsForWidget(w) {
            const [kind, key] = String(w.source || 'series:7d').split(':');
            const raw = kind === 'series'
                ? [...(analytics.series?.[key] || [])]
                : [...(analytics.dimensions?.[key] || [])];
            const m1 = w.metric1 || 'monto';
            if (w.sort === 'desc') raw.sort((a, b) => (Number(b[m1]) || 0) - (Number(a[m1]) || 0));
            else if (w.sort === 'asc') raw.sort((a, b) => (Number(a[m1]) || 0) - (Number(b[m1]) || 0));
            const lim = Number(w.limit) || 8;
            return kind === 'series' ? raw : raw.slice(0, lim);
        }

        function resolveWidgetTitle(w) {
            if (w.title && w.title.trim() !== '') return w.title.trim();
            const src = SOURCES_META[w.source]?.label || 'Análisis';
            const m1 = METRICS_META[w.metric1]?.short || w.metric1;
            const m2 = w.metric2 ? (' vs. ' + (METRICS_META[w.metric2]?.short || w.metric2)) : '';
            return `${m1}${m2} • ${src}`;
        }

        function smoothSvgPath(points) {
            if (points.length === 0) return '';
            if (points.length === 1) return `M ${points[0].x.toFixed(1)} ${points[0].y.toFixed(1)}`;
            let d = `M ${points[0].x.toFixed(1)} ${points[0].y.toFixed(1)}`;
            for (let i = 0; i < points.length - 1; i++) {
                const p0 = points[i - 1] || points[i];
                const p1 = points[i];
                const p2 = points[i + 1];
                const p3 = points[i + 2] || p2;
                const cp1x = p1.x + (p2.x - p0.x) / 6;
                const cp1y = p1.y + (p2.y - p0.y) / 6;
                const cp2x = p2.x - (p3.x - p1.x) / 6;
                const cp2y = p2.y - (p3.y - p1.y) / 6;
                d += ` C ${cp1x.toFixed(1)} ${cp1y.toFixed(1)}, ${cp2x.toFixed(1)} ${cp2y.toFixed(1)}, ${p2.x.toFixed(1)} ${p2.y.toFixed(1)}`;
            }
            return d;
        }

        // =========================================================================
        // 5 GRÁFICOS INICIALES COMPLETOS (CONSERVANDO EVOLUCIÓN 7D + PARETO ROTACIÓN)
        // =========================================================================
        const DEFAULT_WIDGETS = [
            {
                id: 'w-evolucion',
                source: 'series:7d',
                metric1: 'monto',
                metric2: 'descuento',
                type: 'columns',
                sort: 'natural',
                limit: 14,
                palette: 'ocean',
                theme: 'dark',
                span: 6,
                title: 'Evolución de Ingresos y Bonificaciones — Últimos 7 Días',
            },
            {
                id: 'w-pareto',
                source: 'dim:productos',
                metric1: 'unidades',
                metric2: 'monto',
                type: 'bars',
                sort: 'desc',
                limit: 8,
                palette: 'ocean',
                theme: 'light',
                span: 6,
                title: 'Ranking Pareto — Medicamentos de Mayor Rotación',
            },
            {
                id: 'w-convenios',
                source: 'dim:convenios',
                metric1: 'monto',
                metric2: '',
                type: 'donut',
                sort: 'desc',
                limit: 6,
                palette: 'multi',
                theme: 'light',
                span: 4,
                title: 'Participación por Convenio y Particular',
            },
            {
                id: 'w-radar',
                source: 'dim:categorias',
                metric1: 'monto',
                metric2: 'valor_stock',
                type: 'radar',
                sort: 'desc',
                limit: 6,
                palette: 'violet',
                theme: 'light',
                span: 4,
                title: 'Radar por Categoría Terapéutica',
            },
            {
                id: 'w-horario',
                source: 'series:horas',
                metric1: 'monto',
                metric2: '',
                type: 'area',
                sort: 'natural',
                limit: 15,
                palette: 'emerald',
                theme: 'light',
                span: 4,
                title: 'Curva Horaria de Atención POS (08-22h)',
            },
        ];

        let widgets = [];
        let hasSavedCustomization = false;

        function loadWidgets() {
            try {
                const raw = localStorage.getItem(STORAGE_KEY);
                if (raw !== null) {
                    const parsed = JSON.parse(raw);
                    if (Array.isArray(parsed)) {
                        widgets = parsed;
                        hasSavedCustomization = true;
                        return;
                    }
                }
            } catch {}
            widgets = JSON.parse(JSON.stringify(DEFAULT_WIDGETS));
            hasSavedCustomization = false;
        }

        function saveWidgets(showToast = true) {
            try {
                localStorage.setItem(STORAGE_KEY, JSON.stringify(widgets));
                hasSavedCustomization = true;
            } catch {}
            document.getElementById('btn-reset-canvas')?.classList.toggle('hidden', !hasSavedCustomization);
            if (showToast) {
                const pill = document.getElementById('layout-saved-toast');
                if (pill) {
                    pill.classList.remove('hidden');
                    clearTimeout(window.__toastTimer);
                    window.__toastTimer = setTimeout(() => pill.classList.add('hidden'), 2000);
                }
            }
        }

        window.resetCanvasLayout = function() {
            try { localStorage.removeItem(STORAGE_KEY); } catch {}
            widgets = JSON.parse(JSON.stringify(DEFAULT_WIDGETS));
            hasSavedCustomization = false;
            document.getElementById('btn-reset-canvas')?.classList.add('hidden');
            renderCanvas();
        };

        // =========================================================================
        // RENDERIZADOR DE LOS 6 TIPOS DE GRÁFICOS
        // =========================================================================
        function renderChartGraphic(w, domKey) {
            const rows = getRowsForWidget(w);
            const pal = PALETTES[w.palette] || PALETTES.ocean;
            const isDark = w.theme === 'dark';
            const gridStroke = isDark ? 'rgba(255,255,255,0.09)' : '#f1f5f9';
            const axisStroke = isDark ? 'rgba(255,255,255,0.18)' : '#e2e8f0';
            const labelFill = isDark ? '#94a3b8' : '#64748b';
            const valFill = isDark ? '#f8fafc' : '#1e293b';
            const m1 = w.metric1 || 'monto';
            const m2 = w.metric2 || '';
            const safeUid = domKey.replace(/[^a-zA-Z0-9]/g, '');

            if (rows.length === 0) {
                return `<div class="h-52 flex items-center justify-center text-xs text-slate-400">Sin datos en este período.</div>`;
            }

            const vals1 = rows.map(r => Math.max(0, Number(r[m1]) || 0));
            const vals2 = m2 ? rows.map(r => Math.max(0, Number(r[m2]) || 0)) : [];
            const max1 = Math.max(...vals1, 1);
            const max2 = m2 ? Math.max(...vals2, 1) : 1;
            const sameScale = m2 && (METRICS_META[m1]?.isMoney === METRICS_META[m2]?.isMoney);
            const sharedMax = sameScale ? Math.max(max1, max2, 1) : max1;

            // 1. COLUMNAS CON DEGRADADO
            if (w.type === 'columns') {
                const W = 580, H = 215, padL = 14, padR = 14, padT = 24, padB = 32;
                const plotW = W - padL - padR, plotH = H - padT - padB;
                const slotW = plotW / rows.length;
                const step = rows.length > 18 ? 4 : (rows.length > 10 ? 2 : 1);

                return `
                    <svg data-svg-key="${escHtml(domKey)}" viewBox="0 0 ${W} ${H}" class="w-full h-52 select-none">
                        <defs>
                            <linearGradient id="colG_${safeUid}" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="${pal.p1}"/>
                                <stop offset="100%" stop-color="${pal.p1End}"/>
                            </linearGradient>
                        </defs>
                        <line x1="${padL}" y1="${padT}" x2="${W - padR}" y2="${padT}" stroke="${gridStroke}" stroke-dasharray="3,3"/>
                        <line x1="${padL}" y1="${padT + plotH / 2}" x2="${W - padR}" y2="${padT + plotH / 2}" stroke="${gridStroke}" stroke-dasharray="3,3"/>
                        <line x1="${padL}" y1="${padT + plotH}" x2="${W - padR}" y2="${padT + plotH}" stroke="${axisStroke}"/>
                        ${rows.map((r, i) => {
                            const v1 = vals1[i];
                            const h1 = v1 > 0 ? Math.max(5, (v1 / sharedMax) * plotH) : 2;
                            const cx = padL + i * slotW + slotW / 2;
                            const bw = m2 ? Math.min(15, Math.max(4, slotW * 0.34)) : Math.min(30, Math.max(6, slotW * 0.56));
                            const x1 = m2 ? cx - bw - 1.5 : cx - bw / 2;
                            const y1 = padT + plotH - h1;

                            let bar2 = '';
                            if (m2) {
                                const v2 = vals2[i];
                                const h2 = v2 > 0 ? Math.max(5, (v2 / (sameScale ? sharedMax : max2)) * plotH) : 2;
                                bar2 = `<rect x="${(cx + 1.5).toFixed(1)}" y="${(padT + plotH - h2).toFixed(1)}" width="${bw.toFixed(1)}" height="${h2.toFixed(1)}" rx="4" fill="${pal.p2}" opacity="0.9"/>`;
                            }
                            const extraBol = r.boletas !== undefined ? ` (${r.boletas} bol.)` : '';
                            const tip = `${r.nombre}: ${formatMetric(m1, v1)}${extraBol}` + (m2 ? ` • ${METRICS_META[m2]?.short}: ${formatMetric(m2, vals2[i])}` : '');
                            const showTop = rows.length <= 9 || v1 === max1 || i === rows.length - 1;
                            const showLbl = i % step === 0 || i === rows.length - 1;

                            return `
                                <g class="cursor-pointer hover:opacity-85"
                                   onmouseenter='setWidgetTip(${JSON.stringify(domKey)}, ${JSON.stringify(tip)})'
                                   onclick='filterSalesFromChart(${JSON.stringify(r.filter_type || "none")}, ${JSON.stringify(r.filter_val || "")}, ${JSON.stringify(r.nombre)})'>
                                    <rect x="${(padL + i * slotW).toFixed(1)}" y="${padT}" width="${slotW.toFixed(1)}" height="${plotH}" fill="transparent"/>
                                    <rect x="${x1.toFixed(1)}" y="${y1.toFixed(1)}" width="${bw.toFixed(1)}" height="${h1.toFixed(1)}" rx="4.5" fill="${r.es_hoy ? '#10B981' : `url(#colG_${safeUid})`}"/>
                                    ${bar2}
                                    ${showTop && v1 > 0 ? `<text x="${cx.toFixed(1)}" y="${Math.max(12, y1 - 5).toFixed(1)}" text-anchor="middle" font-size="9.5" font-weight="bold" fill="${valFill}">${escHtml(formatMetric(m1, v1, true))}</text>` : ''}
                                    ${showLbl ? `<text x="${cx.toFixed(1)}" y="${H - 10}" text-anchor="middle" font-size="9.5" font-weight="600" fill="${labelFill}">${escHtml(String(r.label || r.nombre).slice(0, 9))}</text>` : ''}
                                </g>
                            `;
                        }).join('')}
                    </svg>
                `;
            }

            // 2. CURVA SUAVE BEZIER
            if (w.type === 'area') {
                const W = 580, H = 215, padX = 24, padT = 22, padB = 30;
                const plotW = W - padX * 2, plotH = H - padT - padB;
                const step = rows.length > 18 ? 4 : (rows.length > 10 ? 2 : 1);

                const pts1 = rows.map((r, i) => ({
                    x: rows.length > 1 ? padX + (i / (rows.length - 1)) * plotW : W / 2,
                    y: padT + plotH - (vals1[i] / sharedMax) * plotH,
                    r, i,
                }));
                const curve1 = smoothSvgPath(pts1);
                const areaPath = `${curve1} L ${pts1[pts1.length - 1].x.toFixed(1)} ${padT + plotH} L ${pts1[0].x.toFixed(1)} ${padT + plotH} Z`;

                let curve2Svg = '';
                if (m2) {
                    const denom2 = sameScale ? sharedMax : max2;
                    const pts2 = rows.map((_, i) => ({
                        x: rows.length > 1 ? padX + (i / (rows.length - 1)) * plotW : W / 2,
                        y: padT + plotH - (vals2[i] / denom2) * plotH,
                    }));
                    curve2Svg = `<path d="${smoothSvgPath(pts2)}" fill="none" stroke="${pal.p2}" stroke-width="2.4" stroke-dasharray="5,4" stroke-linecap="round"/>`;
                }

                return `
                    <svg data-svg-key="${escHtml(domKey)}" viewBox="0 0 ${W} ${H}" class="w-full h-52 select-none">
                        <defs>
                            <linearGradient id="arG_${safeUid}" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="${pal.p1}" stop-opacity="${isDark ? '0.45' : '0.30'}"/>
                                <stop offset="100%" stop-color="${pal.p1End}" stop-opacity="0.01"/>
                            </linearGradient>
                        </defs>
                        <line x1="${padX}" y1="${padT}" x2="${W - padX}" y2="${padT}" stroke="${gridStroke}" stroke-dasharray="3,3"/>
                        <line x1="${padX}" y1="${padT + plotH / 2}" x2="${W - padX}" y2="${padT + plotH / 2}" stroke="${gridStroke}" stroke-dasharray="3,3"/>
                        <line x1="${padX}" y1="${padT + plotH}" x2="${W - padX}" y2="${padT + plotH}" stroke="${axisStroke}"/>
                        <path d="${areaPath}" fill="url(#arG_${safeUid})"/>
                        <path d="${curve1}" fill="none" stroke="${pal.p1}" stroke-width="3" stroke-linecap="round"/>
                        ${curve2Svg}
                        ${pts1.map(p => {
                            const tip = `${p.r.nombre}: ${formatMetric(m1, vals1[p.i])}` + (m2 ? ` • ${METRICS_META[m2]?.short}: ${formatMetric(m2, vals2[p.i])}` : '');
                            const showLbl = p.i % step === 0 || p.i === rows.length - 1;
                            return `
                                <g class="cursor-pointer"
                                   onmouseenter='setWidgetTip(${JSON.stringify(domKey)}, ${JSON.stringify(tip)})'
                                   onclick='filterSalesFromChart(${JSON.stringify(p.r.filter_type || "none")}, ${JSON.stringify(p.r.filter_val || "")}, ${JSON.stringify(p.r.nombre)})'>
                                    <circle cx="${p.x.toFixed(1)}" cy="${p.y.toFixed(1)}" r="13" fill="transparent"/>
                                    <circle cx="${p.x.toFixed(1)}" cy="${p.y.toFixed(1)}" r="4.2" fill="${isDark ? '#0f172a' : '#ffffff'}" stroke="${pal.p1}" stroke-width="2.5"/>
                                    ${showLbl ? `<text x="${p.x.toFixed(1)}" y="${H - 9}" text-anchor="middle" font-size="9.5" font-weight="600" fill="${labelFill}">${escHtml(String(p.r.label || p.r.nombre).slice(0, 9))}</text>` : ''}
                                </g>
                            `;
                        }).join('')}
                    </svg>
                `;
            }

            // 3. RANKING BARRAS HORIZONTALES PARETO (CON BADGE ISP + INGRESOS Y UNIDADES)
            if (w.type === 'bars') {
                const sumAll = vals1.reduce((a, b) => a + b, 0) || 1;
                return `
                    <div class="space-y-2 max-h-52 overflow-y-auto pr-1">
                        ${rows.map((r, i) => {
                            const v1 = vals1[i];
                            const p1Pct = Math.max(5, Math.round((v1 / sharedMax) * 100));
                            const share = Math.round((v1 / sumAll) * 100);
                            const v2 = m2 ? vals2[i] : 0;
                            const isIsp = r.badge === 'ISP';
                            const tip = `${r.nombre}: ${formatMetric(m1, v1)}` + (m2 ? ` • ${METRICS_META[m2]?.short}: ${formatMetric(m2, v2)}` : ` (${share}%)`);

                            return `
                                <div class="px-2.5 py-1.5 rounded-xl transition cursor-pointer ${isDark ? 'hover:bg-white/5' : 'hover:bg-slate-50'}"
                                     onmouseenter='setWidgetTip(${JSON.stringify(domKey)}, ${JSON.stringify(tip)})'
                                     onclick='filterSalesFromChart(${JSON.stringify(r.filter_type || "none")}, ${JSON.stringify(r.filter_val || "")}, ${JSON.stringify(r.nombre)})'>
                                    <div class="flex items-center justify-between gap-2 text-xs mb-1">
                                        <div class="flex items-center gap-2 min-w-0">
                                            <span class="w-5 h-5 rounded-md ${isDark ? 'bg-white/10 text-slate-200' : 'bg-slate-100 text-slate-700'} font-mono-code font-bold text-[10px] flex items-center justify-center shrink-0">#${i + 1}</span>
                                            <span class="font-bold ${isDark ? 'text-slate-100' : 'text-slate-800'} truncate">${escHtml(r.nombre)}</span>
                                            ${isIsp ? '<span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-red-50 text-red-700 border border-red-200 shrink-0">ISP</span>' : ''}
                                        </div>
                                        <div class="font-mono-code text-[11px] shrink-0 flex items-center gap-2">
                                            ${m2 ? `<span class="opacity-70">${escHtml(formatMetric(m2, v2))}</span>` : ''}
                                            <strong style="color:${isDark ? '#93c5fd' : (isIsp ? '#dc2626' : pal.p1)}">${escHtml(formatMetric(m1, v1))}</strong>
                                        </div>
                                    </div>
                                    <div class="w-full ${isDark ? 'bg-white/10' : 'bg-slate-100'} h-2 rounded-full overflow-hidden">
                                        <div class="h-full rounded-full" style="width:${p1Pct}%; background: ${isIsp ? '#dc2626' : `linear-gradient(90deg, ${pal.p1}, ${pal.p1End})`}"></div>
                                    </div>
                                </div>
                            `;
                        }).join('')}
                    </div>
                `;
            }

            // 4. ANILLO INTERACTIVO
            if (w.type === 'donut') {
                const slices = rows.slice(0, 7);
                const total = slices.reduce((a, r) => a + Math.max(0, Number(r[m1]) || 0), 0) || 1;
                const R = 62, C = 2 * Math.PI * R;
                let off = 0;

                const arcs = slices.map((r, i) => {
                    const v = Math.max(0, Number(r[m1]) || 0);
                    const len = (v / total) * C;
                    const cur = -off;
                    off += len;
                    const col = pal.series[i % pal.series.length];
                    const pct = Math.round((v / total) * 100);
                    const tip = `${r.nombre}: ${formatMetric(m1, v)} (${pct}%)`;
                    return `<circle cx="84" cy="84" r="${R}" fill="transparent" stroke="${col}" stroke-width="22"
                                stroke-dasharray="${len.toFixed(2)} ${(C - len).toFixed(2)}" stroke-dashoffset="${cur.toFixed(2)}"
                                class="cursor-pointer hover:opacity-80 transition"
                                onmouseenter='setWidgetTip(${JSON.stringify(domKey)}, ${JSON.stringify(tip)})'
                                onclick='filterSalesFromChart(${JSON.stringify(r.filter_type || "none")}, ${JSON.stringify(r.filter_val || "")}, ${JSON.stringify(r.nombre)})'/>`;
                }).join('');

                return `
                    <div class="grid grid-cols-12 gap-3 items-center h-52">
                        <div class="col-span-5 flex justify-center">
                            <div class="relative w-36 h-36">
                                <svg data-svg-key="${escHtml(domKey)}" viewBox="0 0 168 168" class="w-full h-full -rotate-90">
                                    <circle cx="84" cy="84" r="${R}" fill="transparent" stroke="${isDark ? 'rgba(255,255,255,0.08)' : '#f1f5f9'}" stroke-width="22"/>
                                    ${arcs}
                                </svg>
                                <div class="absolute inset-0 flex flex-col items-center justify-center text-center pointer-events-none px-2">
                                    <span class="text-[9px] font-bold uppercase opacity-50">${escHtml(METRICS_META[m1]?.short || 'Total')}</span>
                                    <span class="text-xs font-extrabold font-mono-code">${escHtml(formatMetric(m1, total, true))}</span>
                                </div>
                            </div>
                        </div>
                        <div class="col-span-7 space-y-1 max-h-48 overflow-y-auto pr-1">
                            ${slices.map((r, i) => {
                                const v = Math.max(0, Number(r[m1]) || 0);
                                const pct = Math.round((v / total) * 100);
                                const col = pal.series[i % pal.series.length];
                                return `
                                    <div onclick='filterSalesFromChart(${JSON.stringify(r.filter_type || "none")}, ${JSON.stringify(r.filter_val || "")}, ${JSON.stringify(r.nombre)})'
                                         class="flex items-center justify-between gap-1.5 px-2 py-1 rounded-lg cursor-pointer text-[11px] transition ${isDark ? 'hover:bg-white/10' : 'hover:bg-slate-50'}">
                                        <div class="flex items-center gap-1.5 min-w-0">
                                            <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background:${col}"></span>
                                            <span class="font-semibold truncate">${escHtml(r.nombre)}</span>
                                        </div>
                                        <strong class="font-mono-code shrink-0">${pct}%</strong>
                                    </div>
                                `;
                            }).join('')}
                        </div>
                    </div>
                `;
            }

            // 5. RADAR ESTRELLA
            if (w.type === 'radar') {
                const rRows = rows.slice(0, 7);
                if (rRows.length < 3) return renderChartGraphic({ ...w, type: 'columns' }, domKey);
                const N = rRows.length, CX = 175, CY = 106, RMAX = 72;
                const rv1 = rRows.map(r => Math.max(0, Number(r[m1]) || 0));
                const rM1 = Math.max(...rv1, 1);
                const rv2 = m2 ? rRows.map(r => Math.max(0, Number(r[m2]) || 0)) : [];
                const rM2 = m2 ? Math.max(...rv2, 1) : 1;
                const ang = (i) => (-Math.PI / 2) + (i * 2 * Math.PI / N);

                const web = [0.33, 0.66, 1].map(lv => {
                    const pts = rRows.map((_, i) => `${(CX + Math.cos(ang(i)) * RMAX * lv).toFixed(1)},${(CY + Math.sin(ang(i)) * RMAX * lv).toFixed(1)}`).join(' ');
                    return `<polygon points="${pts}" fill="none" stroke="${axisStroke}" stroke-width="1"/>`;
                }).join('');

                const spokes = rRows.map((r, i) => {
                    const a = ang(i);
                    return `
                        <line x1="${CX}" y1="${CY}" x2="${(CX + Math.cos(a) * RMAX).toFixed(1)}" y2="${(CY + Math.sin(a) * RMAX).toFixed(1)}" stroke="${gridStroke}"/>
                        <text x="${(CX + Math.cos(a) * (RMAX + 18)).toFixed(1)}" y="${(CY + Math.sin(a) * (RMAX + 13) + 3).toFixed(1)}" text-anchor="middle" font-size="9" font-weight="bold" fill="${labelFill}">${escHtml(String(r.label || r.nombre).slice(0, 11))}</text>
                    `;
                }).join('');

                const poly1 = rRows.map((_, i) => {
                    const rad = Math.max(6, (rv1[i] / rM1) * RMAX);
                    return `${(CX + Math.cos(ang(i)) * rad).toFixed(1)},${(CY + Math.sin(ang(i)) * rad).toFixed(1)}`;
                }).join(' ');

                const poly2 = m2 ? `<polygon points="${rRows.map((_, i) => {
                    const rad = Math.max(6, (rv2[i] / rM2) * RMAX);
                    return `${(CX + Math.cos(ang(i)) * rad).toFixed(1)},${(CY + Math.sin(ang(i)) * rad).toFixed(1)}`;
                }).join(' ')}" fill="${pal.p2}" fill-opacity="0.16" stroke="${pal.p2}" stroke-width="2" stroke-dasharray="4,3"/>` : '';

                return `
                    <svg data-svg-key="${escHtml(domKey)}" viewBox="0 0 350 212" class="w-full h-52 select-none">
                        ${web}
                        ${spokes}
                        <polygon points="${poly1}" fill="${pal.p1}" fill-opacity="0.26" stroke="${pal.p1}" stroke-width="2.4"/>
                        ${poly2}
                        ${rRows.map((r, i) => {
                            const rad = Math.max(6, (rv1[i] / rM1) * RMAX);
                            const x = CX + Math.cos(ang(i)) * rad, y = CY + Math.sin(ang(i)) * rad;
                            const tip = `${r.nombre}: ${formatMetric(m1, rv1[i])}` + (m2 ? ` • ${METRICS_META[m2]?.short}: ${formatMetric(m2, rv2[i])}` : '');
                            return `<circle cx="${x.toFixed(1)}" cy="${y.toFixed(1)}" r="4.2" fill="#fff" stroke="${pal.p1}" stroke-width="2.2" class="cursor-pointer"
                                        onmouseenter='setWidgetTip(${JSON.stringify(domKey)}, ${JSON.stringify(tip)})'
                                        onclick='filterSalesFromChart(${JSON.stringify(r.filter_type || "none")}, ${JSON.stringify(r.filter_val || "")}, ${JSON.stringify(r.nombre)})'/>`;
                        }).join('')}
                    </svg>
                `;
            }

            // 6. MAPA DE BLOQUES PROPORCIONALES
            const tiles = rows.slice(0, 6);
            const sumTiles = tiles.reduce((a, r) => a + Math.max(0, Number(r[m1]) || 0), 0) || 1;
            return `
                <div class="grid grid-cols-6 gap-2 h-52">
                    ${tiles.map((r, i) => {
                        const v = Math.max(0, Number(r[m1]) || 0);
                        const pct = Math.round((v / sumTiles) * 100);
                        const col = pal.series[i % pal.series.length];
                        const colSpan = i === 0 ? 'col-span-3 row-span-2' : (i === 1 ? 'col-span-3' : 'col-span-2');
                        const tip = `${r.nombre}: ${formatMetric(m1, v)} (${pct}%)`;
                        return `
                            <div onclick='filterSalesFromChart(${JSON.stringify(r.filter_type || "none")}, ${JSON.stringify(r.filter_val || "")}, ${JSON.stringify(r.nombre)})'
                                 onmouseenter='setWidgetTip(${JSON.stringify(domKey)}, ${JSON.stringify(tip)})'
                                 class="${colSpan} rounded-xl p-3 text-white flex flex-col justify-between cursor-pointer hover:brightness-110 transition shadow-xs overflow-hidden"
                                 style="background: linear-gradient(135deg, ${col}, ${col}dd)">
                                <div class="flex items-start justify-between gap-1">
                                    <span class="text-[11px] font-extrabold leading-tight line-clamp-2">${escHtml(r.nombre)}</span>
                                    <span class="px-1.5 py-0.5 rounded bg-black/20 text-[9px] font-mono-code font-bold shrink-0">${pct}%</span>
                                </div>
                                <div class="font-mono-code font-extrabold text-sm truncate mt-1">${escHtml(formatMetric(m1, v, true))}</div>
                            </div>
                        `;
                    }).join('')}
                </div>
            `;
        }

        // =========================================================================
        // LIENZO DRAG & DROP CON ANIMACIÓN FLIP
        // =========================================================================
        let dragSrcIndex = null;

        function getSpanClass(span) {
            const n = Number(span) || 6;
            if (n <= 4) return 'lg:col-span-4';
            if (n <= 6) return 'lg:col-span-6';
            if (n <= 8) return 'lg:col-span-8';
            return 'lg:col-span-12';
        }

        function spanLabel(span) {
            const n = Number(span) || 6;
            if (n <= 4) return '1/3';
            if (n <= 6) return '1/2';
            if (n <= 8) return '2/3';
            return '100%';
        }

        function renderCanvas() {
            const grid = document.getElementById('bi-canvas-grid');
            if (!grid) return;

            if (widgets.length === 0) {
                grid.innerHTML = `
                    <div class="lg:col-span-12 bg-white rounded-2xl border-2 border-dashed border-slate-300 p-8 text-center space-y-3">
                        <div class="text-sm font-bold text-slate-700">Quitaste todos los gráficos del lienzo</div>
                        <p class="text-xs text-slate-500">Puedes crear únicamente los gráficos que te interesen o restaurar el panel predeterminado.</p>
                        <div class="flex items-center justify-center gap-2 pt-1">
                            <button type="button" onclick="openWidgetStudioModal(-1)" class="px-4 py-2 rounded-xl bg-[#1E40AF] hover:bg-blue-900 text-white text-xs font-extrabold transition">✨ Crear Mi Propio Gráfico</button>
                            <button type="button" onclick="resetCanvasLayout()" class="px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold transition">↺ Restaurar predeterminados</button>
                        </div>
                    </div>
                `;
                return;
            }

            grid.innerHTML = widgets.map((w, idx) => {
                const isDark = w.theme === 'dark';
                const pal = PALETTES[w.palette] || PALETTES.ocean;
                const rows = getRowsForWidget(w);
                const m1 = w.metric1 || 'monto';
                const vals = rows.map(r => Number(r[m1]) || 0);
                const sum = vals.reduce((a, b) => a + b, 0);
                const avg = rows.length ? sum / rows.length : 0;
                const kpiShown = m1 === 'ticket' ? avg : sum;

                const cardShell = isDark
                    ? 'bg-gradient-to-br from-[#0F172A] via-[#131F3A] to-[#1E293B] text-white border-slate-800 shadow-lg'
                    : 'bg-white text-slate-900 border-slate-200/90 shadow-2xs hover:shadow-md';

                return `
                    <div class="bi-widget-card ${getSpanClass(w.span)} ${cardShell} rounded-2xl border p-5 flex flex-col justify-between relative"
                         draggable="true"
                         data-widget-index="${idx}"
                         data-widget-id="${escHtml(w.id)}">

                        <div>
                            <div class="flex items-start justify-between gap-2 mb-3">
                                <div class="flex items-start gap-2.5 min-w-0">
                                    <div class="bi-drag-handle mt-0.5 px-1.5 py-1 rounded-lg ${isDark ? 'bg-white/10 text-slate-300 hover:bg-white/20' : 'bg-slate-100 text-slate-400 hover:text-slate-700 hover:bg-slate-200'} text-xs font-bold select-none shrink-0"
                                         title="Arrastra desde aquí para mover este gráfico">
                                        ⠿
                                    </div>
                                    <div class="min-w-0">
                                        <h3 class="text-sm font-extrabold truncate">${escHtml(resolveWidgetTitle(w))}</h3>
                                        <div class="flex flex-wrap items-center gap-x-2.5 gap-y-0.5 text-[11px] ${isDark ? 'text-slate-300' : 'text-slate-500'} mt-0.5">
                                            <span class="inline-flex items-center gap-1">
                                                <span class="w-2 h-2 rounded-full" style="background:${pal.p1}"></span>
                                                <span>Total: <strong class="font-mono-code ${isDark ? 'text-white' : 'text-slate-900'}">${escHtml(formatMetric(m1, kpiShown))}</strong></span>
                                            </span>
                                            <span>• Prom.: <strong class="font-mono-code ${isDark ? 'text-slate-200' : 'text-slate-700'}">${escHtml(formatMetric(m1, avg))}</strong></span>
                                            ${w.metric2 ? `
                                                <span class="inline-flex items-center gap-1">
                                                    • <span class="w-2 h-2 rounded-full" style="background:${pal.p2}"></span>
                                                    <span>${escHtml(METRICS_META[w.metric2]?.short || w.metric2)}</span>
                                                </span>
                                            ` : ''}
                                        </div>
                                    </div>
                                </div>

                                <div class="flex items-center gap-1 shrink-0" draggable="false">
                                    <button type="button" onclick="cycleWidgetSpan(${idx})"
                                            class="px-2 py-1 rounded-lg text-[10px] font-mono-code font-bold ${isDark ? 'bg-white/10 hover:bg-white/20 text-slate-200' : 'bg-slate-100 hover:bg-slate-200 text-slate-600'} transition"
                                            title="Cambiar ancho (1/3 • 1/2 • 2/3 • 100%)">
                                        ↔ ${spanLabel(w.span)}
                                    </button>
                                    <button type="button" onclick="openWidgetStudioModal(${idx})"
                                            class="px-2.5 py-1 rounded-lg text-[11px] font-bold ${isDark ? 'bg-blue-500/25 hover:bg-blue-500/40 text-blue-200 border border-blue-400/30' : 'bg-blue-50 hover:bg-blue-100 text-[#1E40AF] border border-blue-200'} transition"
                                            title="Editar datos, tipo, colores y métricas">
                                        ✏️ Editar
                                    </button>

                                    <div class="relative">
                                        <button type="button" onclick="toggleWidgetExportMenu(${idx}, event)"
                                                class="px-2 py-1 rounded-lg text-[11px] font-bold ${isDark ? 'bg-white/10 hover:bg-white/20 text-slate-200' : 'bg-slate-100 hover:bg-slate-200 text-slate-700'} transition"
                                                title="Exportar o duplicar este gráfico">
                                            ⬇️
                                        </button>
                                        <div id="wmenu-${idx}" class="w-export-menu hidden absolute right-0 mt-1.5 w-48 rounded-xl bg-white text-slate-800 border border-slate-200 shadow-xl z-30 py-1 text-xs font-semibold">
                                            <button type="button" onclick="exportSingleWidgetPng(${idx})" class="w-full px-3.5 py-2 text-left hover:bg-slate-50 flex items-center gap-2">📸 Imagen PNG</button>
                                            <button type="button" onclick="exportSingleWidgetCsv(${idx})" class="w-full px-3.5 py-2 text-left hover:bg-slate-50 flex items-center gap-2">📊 Datos Excel (.csv)</button>
                                            <button type="button" onclick="printSingleWidgetPdf(${idx})" class="w-full px-3.5 py-2 text-left hover:bg-slate-50 flex items-center gap-2">📄 Imprimir / PDF</button>
                                            <div class="my-1 border-t border-slate-100"></div>
                                            <button type="button" onclick="duplicateWidget(${idx})" class="w-full px-3.5 py-2 text-left hover:bg-slate-50 flex items-center gap-2">⧉ Duplicar gráfico</button>
                                            <button type="button" onclick="deleteWidget(${idx})" class="w-full px-3.5 py-2 text-left hover:bg-red-50 text-red-600 flex items-center gap-2">🗑️ Eliminar gráfico</button>
                                        </div>
                                    </div>

                                    <button type="button" onclick="deleteWidget(${idx})"
                                            class="w-7 h-7 rounded-lg inline-flex items-center justify-center text-[11px] font-bold ${isDark ? 'bg-white/10 hover:bg-red-500/30 text-slate-300 hover:text-red-200' : 'bg-slate-100 hover:bg-red-50 text-slate-400 hover:text-red-600 border border-transparent hover:border-red-200'} transition"
                                            title="Eliminar este gráfico del panel">
                                        ✕
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="my-1">
                            ${renderChartGraphic(w, w.id)}
                        </div>

                        <div class="mt-2 pt-2 border-t ${isDark ? 'border-white/10 text-slate-400' : 'border-slate-100 text-slate-400'} flex items-center justify-between text-[11px]">
                            <span id="wtip-${escHtml(w.id)}" class="truncate">Pasa el cursor para inspeccionar • Clic para filtrar boletas</span>
                            <span class="font-mono-code text-[10px] shrink-0 ml-2">${rows.length} reg.</span>
                        </div>
                    </div>
                `;
            }).join('');

            bindDragAndDropEvents();
        }

        function bindDragAndDropEvents() {
            const grid = document.getElementById('bi-canvas-grid');
            if (!grid) return;
            const cards = [...grid.querySelectorAll('.bi-widget-card')];

            cards.forEach(card => {
                card.addEventListener('dragstart', (e) => {
                    if (e.target.closest('button, a, input, select')) {
                        e.preventDefault();
                        return;
                    }
                    dragSrcIndex = Number(card.dataset.widgetIndex);
                    card.classList.add('is-dragging');
                    if (e.dataTransfer) {
                        e.dataTransfer.effectAllowed = 'move';
                        e.dataTransfer.setData('text/plain', String(dragSrcIndex));
                    }
                });

                card.addEventListener('dragend', () => {
                    dragSrcIndex = null;
                    cards.forEach(c => c.classList.remove('is-dragging', 'is-drop-target'));
                });

                card.addEventListener('dragover', (e) => {
                    e.preventDefault();
                    if (dragSrcIndex === null) return;
                    const targetIdx = Number(card.dataset.widgetIndex);
                    if (targetIdx !== dragSrcIndex) card.classList.add('is-drop-target');
                });

                card.addEventListener('dragleave', () => card.classList.remove('is-drop-target'));

                card.addEventListener('drop', (e) => {
                    e.preventDefault();
                    card.classList.remove('is-drop-target');
                    const targetIdx = Number(card.dataset.widgetIndex);
                    if (dragSrcIndex === null || dragSrcIndex === targetIdx) return;

                    const firstRects = {};
                    grid.querySelectorAll('.bi-widget-card').forEach(el => {
                        firstRects[el.dataset.widgetId] = el.getBoundingClientRect();
                    });

                    const [moved] = widgets.splice(dragSrcIndex, 1);
                    widgets.splice(targetIdx, 0, moved);
                    dragSrcIndex = null;

                    saveWidgets(true);
                    renderCanvas();

                    grid.querySelectorAll('.bi-widget-card').forEach(el => {
                        const prev = firstRects[el.dataset.widgetId];
                        if (!prev) return;
                        const next = el.getBoundingClientRect();
                        const dx = prev.left - next.left;
                        const dy = prev.top - next.top;
                        if (Math.abs(dx) > 1 || Math.abs(dy) > 1) {
                            el.style.transition = 'none';
                            el.style.transform = `translate(${dx}px, ${dy}px)`;
                            requestAnimationFrame(() => {
                                el.style.transition = 'transform 0.28s cubic-bezier(0.2, 0.8, 0.2, 1)';
                                el.style.transform = '';
                            });
                        }
                    });
                });
            });
        }

        window.setWidgetTip = function(domKey, text) {
            const el = document.getElementById('wtip-' + domKey);
            if (el) {
                el.textContent = '📌 ' + text;
                el.classList.remove('text-slate-400');
            }
        };

        window.cycleWidgetSpan = function(idx) {
            if (!widgets[idx]) return;
            const order = [4, 6, 8, 12];
            const cur = order.indexOf(Number(widgets[idx].span) || 6);
            widgets[idx].span = order[(cur + 1) % order.length];
            saveWidgets(true);
            renderCanvas();
        };

        window.toggleWidgetExportMenu = function(idx, ev) {
            if (ev) ev.stopPropagation();
            document.querySelectorAll('.w-export-menu').forEach((m, i) => {
                if (i !== idx) m.classList.add('hidden');
            });
            document.getElementById('wmenu-' + idx)?.classList.toggle('hidden');
        };

        document.addEventListener('click', () => {
            document.querySelectorAll('.w-export-menu').forEach(m => m.classList.add('hidden'));
        });

        window.duplicateWidget = function(idx) {
            const orig = widgets[idx];
            if (!orig) return;
            widgets.splice(idx + 1, 0, { ...orig, id: 'w-' + Date.now() });
            saveWidgets(true);
            renderCanvas();
        };

        window.deleteWidget = function(idx) {
            if (idx < 0 || idx >= widgets.length) return;
            widgets.splice(idx, 1);
            saveWidgets(true);
            renderCanvas();
        };

        // =========================================================================
        // MODAL STUDIO DE EDICIÓN / CREACIÓN CON VISTA PREVIA
        // =========================================================================
        let editingIndex = -1;
        let studioDraft = { type: 'columns', source: 'series:7d', metric1: 'monto', metric2: '', sort: 'natural', limit: 8, span: 6, palette: 'ocean', theme: 'light', title: '' };

        window.openWidgetStudioModal = function(idx) {
            editingIndex = idx;
            const heading = document.getElementById('studio-modal-heading');
            if (idx >= 0 && widgets[idx]) {
                studioDraft = { ...widgets[idx] };
                if (heading) heading.textContent = '✏️ Editar Gráfico Seleccionado';
            } else {
                studioDraft = { id: 'w-' + Date.now(), type: 'columns', source: 'dim:categorias', metric1: 'monto', metric2: 'valor_stock', sort: 'desc', limit: 8, span: 6, palette: 'ocean', theme: 'light', title: '' };
                if (heading) heading.textContent = '✨ Crear Mi Propio Gráfico';
            }

            document.getElementById('st-source').value = studioDraft.source;
            document.getElementById('st-title').value = studioDraft.title || '';
            document.getElementById('st-sort').value = studioDraft.sort || 'natural';
            document.getElementById('st-limit').value = String(studioDraft.limit || 8);
            document.getElementById('st-span').value = String(studioDraft.span || 6);

            populateStudioMetrics(studioDraft.metric1, studioDraft.metric2);
            syncStudioButtons();
            window.updateStudioPreview();
            document.getElementById('modal-widget-studio')?.classList.remove('hidden');
        };

        window.closeWidgetStudioModal = function() {
            document.getElementById('modal-widget-studio')?.classList.add('hidden');
        };

        function populateStudioMetrics(preferredM1, preferredM2) {
            const src = document.getElementById('st-source')?.value || 'series:7d';
            const meta = SOURCES_META[src] || SOURCES_META['series:7d'];
            const s1 = document.getElementById('st-metric1');
            const s2 = document.getElementById('st-metric2');
            if (!s1 || !s2) return;

            s1.innerHTML = meta.metrics.map(m => `<option value="${m}">${escHtml(METRICS_META[m]?.label || m)}</option>`).join('');
            s1.value = meta.metrics.includes(preferredM1) ? preferredM1 : meta.metrics[0];

            s2.innerHTML = `<option value="">— Sin 2ª métrica —</option>` +
                meta.metrics.map(m => `<option value="${m}">${escHtml(METRICS_META[m]?.label || m)}</option>`).join('');
            s2.value = (preferredM2 && meta.metrics.includes(preferredM2) && preferredM2 !== s1.value) ? preferredM2 : '';
        }

        window.onStudioSourceChange = function() {
            const src = document.getElementById('st-source')?.value || 'series:7d';
            const meta = SOURCES_META[src] || SOURCES_META['series:7d'];
            document.getElementById('st-sort').value = meta.defaultSort;
            populateStudioMetrics(document.getElementById('st-metric1')?.value, document.getElementById('st-metric2')?.value);
            window.updateStudioPreview();
        };

        function syncStudioButtons() {
            document.querySelectorAll('.studio-type-btn').forEach(b => {
                const active = b.dataset.stype === studioDraft.type;
                b.className = 'studio-type-btn p-2.5 rounded-xl border text-left transition flex items-center gap-2 ' +
                    (active ? 'border-blue-500 bg-blue-50 text-[#1E40AF] ring-2 ring-blue-200' : 'border-slate-200 bg-white hover:bg-slate-50 text-slate-700');
            });
            document.querySelectorAll('.studio-pal-btn').forEach(b => {
                const active = b.dataset.spal === studioDraft.palette;
                b.className = 'studio-pal-btn w-7 h-7 rounded-full border-2 border-white shadow-sm transition ' +
                    (active ? 'ring-2 ring-slate-900 scale-110' : 'opacity-75 hover:opacity-100');
            });
            document.querySelectorAll('.studio-theme-btn').forEach(b => {
                const active = b.dataset.stheme === studioDraft.theme;
                b.className = 'studio-theme-btn px-3 py-1 rounded-lg transition ' +
                    (active ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900');
            });
        }

        window.selectStudioType = function(t) { studioDraft.type = t; syncStudioButtons(); window.updateStudioPreview(); };
        window.selectStudioPalette = function(p) { studioDraft.palette = p; syncStudioButtons(); window.updateStudioPreview(); };
        window.selectStudioTheme = function(th) { studioDraft.theme = th; syncStudioButtons(); window.updateStudioPreview(); };

        window.applyStudioPreset = function(preset) {
            if (preset === 'ingresos_dcto') {
                document.getElementById('st-source').value = 'series:14d';
                populateStudioMetrics('monto', 'descuento');
                studioDraft.type = 'area'; studioDraft.palette = 'ocean'; studioDraft.theme = 'dark';
                document.getElementById('st-title').value = 'Evolución 14 Días: Ingresos vs. Bonificaciones';
            } else if (preset === 'demanda_stock') {
                document.getElementById('st-source').value = 'dim:productos';
                populateStudioMetrics('unidades', 'stock_vitrina');
                studioDraft.type = 'bars'; studioDraft.palette = 'violet'; studioDraft.theme = 'light';
                document.getElementById('st-sort').value = 'desc';
                document.getElementById('st-title').value = 'Rotación de Cajas vs. Stock en Vitrina';
            } else if (preset === 'radar_cat') {
                document.getElementById('st-source').value = 'dim:categorias';
                populateStudioMetrics('monto', 'valor_stock');
                studioDraft.type = 'radar'; studioDraft.palette = 'emerald'; studioDraft.theme = 'light';
                document.getElementById('st-title').value = 'Radar Categorías: Ventas vs. Capital en Stock';
            } else if (preset === 'bloques_lab') {
                document.getElementById('st-source').value = 'dim:laboratorios';
                populateStudioMetrics('valor_stock', '');
                studioDraft.type = 'treemap'; studioDraft.palette = 'amber'; studioDraft.theme = 'light';
                document.getElementById('st-title').value = 'Mapa de Capital por Laboratorio';
            }
            syncStudioButtons();
            window.updateStudioPreview();
        };

        window.updateStudioPreview = function() {
            studioDraft.source = document.getElementById('st-source')?.value || 'series:7d';
            studioDraft.metric1 = document.getElementById('st-metric1')?.value || 'monto';
            studioDraft.metric2 = document.getElementById('st-metric2')?.value || '';
            if (studioDraft.metric2 === studioDraft.metric1) studioDraft.metric2 = '';
            studioDraft.title = document.getElementById('st-title')?.value || '';
            studioDraft.sort = document.getElementById('st-sort')?.value || 'natural';
            studioDraft.limit = Number(document.getElementById('st-limit')?.value || 8);
            studioDraft.span = Number(document.getElementById('st-span')?.value || 6);

            const holder = document.getElementById('studio-live-card-holder');
            if (!holder) return;
            const isDark = studioDraft.theme === 'dark';
            holder.innerHTML = `
                <div class="${isDark ? 'bg-slate-900 text-white border-slate-800' : 'bg-white text-slate-900 border-slate-200'} rounded-2xl border p-5 shadow-md">
                    <div class="text-sm font-extrabold mb-3">${escHtml(resolveWidgetTitle(studioDraft))}</div>
                    ${renderChartGraphic(studioDraft, 'studio-prev')}
                    <div id="wtip-studio-prev" class="mt-2 pt-2 border-t ${isDark ? 'border-white/10 text-slate-400' : 'border-slate-100 text-slate-400'} text-[11px] truncate">
                        Vista previa interactiva en tiempo real
                    </div>
                </div>
            `;
        };

        window.saveStudioWidget = function() {
            window.updateStudioPreview();
            if (editingIndex >= 0 && widgets[editingIndex]) {
                widgets[editingIndex] = { ...studioDraft };
            } else {
                widgets.unshift({ ...studioDraft, id: 'w-' + Date.now() });
            }
            saveWidgets(true);
            renderCanvas();
            window.closeWidgetStudioModal();
        };

        // =========================================================================
        // EXPORTACIÓN INDIVIDUAL POR GRÁFICO
        // =========================================================================
        window.exportSingleWidgetCsv = function(idx) {
            const w = widgets[idx];
            if (!w) return;
            const rows = getRowsForWidget(w);
            const headers = ['Elemento', METRICS_META[w.metric1]?.label || w.metric1];
            if (w.metric2) headers.push(METRICS_META[w.metric2]?.label || w.metric2);

            const lines = [
                headers.join(';'),
                ...rows.map(r => {
                    const c = ['"' + String(r.nombre || '').replace(/"/g, '""') + '"', Number(r[w.metric1]) || 0];
                    if (w.metric2) c.push(Number(r[w.metric2]) || 0);
                    return c.join(';');
                }),
            ];
            const blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = 'FarmaNet_' + resolveWidgetTitle(w).replace(/[^a-zA-Z0-9]/g, '_') + '.csv';
            document.body.appendChild(a);
            a.click();
            a.remove();
        };

        window.exportSingleWidgetPng = function(idx) {
            const w = widgets[idx];
            if (!w) return;
            let svgEl = document.querySelector(`svg[data-svg-key="${w.id}"]`);
            if (!svgEl) {
                const tmp = document.createElement('div');
                tmp.innerHTML = renderChartGraphic({ ...w, type: 'columns' }, 'png-tmp');
                svgEl = tmp.querySelector('svg');
            }
            if (!svgEl) return;

            const vb = (svgEl.getAttribute('viewBox') || '0 0 580 215').split(' ').map(Number);
            const sw = vb[2] || 580, sh = vb[3] || 215, scale = 2;
            const canvas = document.createElement('canvas');
            canvas.width = sw * scale;
            canvas.height = (sh + 52) * scale;
            const ctx = canvas.getContext('2d');
            if (!ctx) return;

            const clone = svgEl.cloneNode(true);
            clone.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
            clone.setAttribute('width', String(sw));
            clone.setAttribute('height', String(sh));

            const img = new Image();
            img.onload = () => {
                ctx.scale(scale, scale);
                ctx.fillStyle = w.theme === 'dark' ? '#0f172a' : '#ffffff';
                ctx.fillRect(0, 0, sw, sh + 52);
                ctx.fillStyle = w.theme === 'dark' ? '#f8fafc' : '#0f172a';
                ctx.font = 'bold 14px sans-serif';
                ctx.fillText(resolveWidgetTitle(w), 18, 28);
                ctx.drawImage(img, 0, 42, sw, sh);

                const a = document.createElement('a');
                a.href = canvas.toDataURL('image/png');
                a.download = 'FarmaNet_Grafico_' + Date.now() + '.png';
                document.body.appendChild(a);
                a.click();
                a.remove();
            };
            img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(new XMLSerializer().serializeToString(clone));
        };

        window.printSingleWidgetPdf = function(idx) {
            const w = widgets[idx];
            if (!w) return;
            const rows = getRowsForWidget(w);
            const m1 = w.metric1, m2 = w.metric2;
            const svgMarkup = renderChartGraphic({ ...w, theme: 'light', type: (w.type === 'bars' || w.type === 'treemap') ? 'columns' : w.type }, 'print-single');

            const win = window.open('', '_blank');
            if (!win) return;
            win.document.write(`<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>${escHtml(resolveWidgetTitle(w))}</title>
                <style>
                    body { font-family: sans-serif; color: #0f172a; padding: 28px; max-width: 900px; margin: 0 auto; }
                    h1 { font-size: 18px; margin: 0 0 4px 0; color: #1e40af; }
                    .meta { font-size: 11px; color: #64748b; margin-bottom: 18px; border-bottom: 2px solid #1e40af; padding-bottom: 8px; }
                    .chart-box { border: 1px solid #cbd5e1; border-radius: 12px; padding: 16px; margin-bottom: 18px; }
                    table { width: 100%; border-collapse: collapse; font-size: 11px; }
                    th { background: #0f172a; color: #fff; padding: 7px 9px; text-align: left; }
                    td { border: 1px solid #cbd5e1; padding: 6px 9px; }
                    .r { text-align: right; font-family: monospace; }
                </style></head><body>
                <h1>FarmaNet Pro — ${escHtml(resolveWidgetTitle(w))}</h1>
                <div class="meta">Reporte Analítico Personalizado • Emitido: ${new Date().toLocaleString('es-CL')}</div>
                <div class="chart-box">${svgMarkup}</div>
                <table><thead><tr><th>#</th><th>Elemento</th><th class="r">${escHtml(METRICS_META[m1]?.label || m1)}</th>${m2 ? `<th class="r">${escHtml(METRICS_META[m2]?.label || m2)}</th>` : ''}</tr></thead>
                <tbody>${rows.map((r, i) => `<tr><td>${i + 1}</td><td>${escHtml(r.nombre)}</td><td class="r"><strong>${escHtml(formatMetric(m1, r[m1]))}</strong></td>${m2 ? `<td class="r">${escHtml(formatMetric(m2, r[m2]))}</td>` : ''}</tr>`).join('')}</tbody></table>
                <script>window.onload = () => setTimeout(() => window.print(), 250);<\/script>
                </body></html>`);
            win.document.close();
        };

        // =========================================================================
        // MODAL DE EXPORTACIÓN OFICIAL BAJO DEMANDA
        // =========================================================================
        const ALL_SECTIONS = ['ventas', 'inventario', 'isp', 'convenios', 'clientes', 'auditoria'];

        window.openExportModal = () => document.getElementById('modal-export-center')?.classList.remove('hidden');
        window.closeExportModal = () => document.getElementById('modal-export-center')?.classList.add('hidden');

        window.toggleModuleCard = function(key, ev) {
            if (ev && (ev.target.tagName === 'INPUT' || ev.target.tagName === 'BUTTON')) return;
            const chk = document.querySelector(`.exp-sec-check[value="${key}"]`);
            if (!chk) return;
            chk.checked = !chk.checked;
            window.syncExportModulesUI();
        };

        window.soloExportModule = function(key, ev) {
            if (ev) ev.stopPropagation();
            document.querySelectorAll('.exp-sec-check').forEach(c => { c.checked = (c.value === key); });
            window.syncExportModulesUI();
        };

        window.toggleAllExportModules = function(state) {
            document.querySelectorAll('.exp-sec-check').forEach(c => { c.checked = state; });
            window.syncExportModulesUI();
        };

        window.syncExportModulesUI = function() {
            const checks = [...document.querySelectorAll('.exp-sec-check')];
            let activeKeys = checks.filter(c => c.checked).map(c => c.value);
            if (activeKeys.length === 0 && checks[0]) {
                checks[0].checked = true;
                activeKeys = [checks[0].value];
            }

            checks.forEach(chk => {
                const card = chk.closest('.exp-module-card');
                if (!card) return;
                card.className = chk.checked
                    ? 'exp-module-card group relative rounded-xl border border-blue-300 bg-blue-50/60 p-3 transition cursor-pointer select-none shadow-2xs'
                    : 'exp-module-card group relative rounded-xl border border-slate-200 bg-slate-50/50 opacity-70 hover:opacity-100 p-3 transition cursor-pointer select-none';
            });

            document.getElementById('exp-stock-scope-wrap')?.classList.toggle('hidden', !activeKeys.includes('inventario'));

            const tipoHidden = document.getElementById('exp-tipo-hidden');
            if (tipoHidden) {
                tipoHidden.value = activeKeys.length === ALL_SECTIONS.length
                    ? 'integral'
                    : (activeKeys.length === 1 ? activeKeys[0] : 'personalizado');
            }

            const badge = document.getElementById('exp-selected-badge');
            if (badge) badge.textContent = `${activeKeys.length} módulo(s)`;
        };

        window.onExportPeriodoChange = function() {
            const sel = document.getElementById('exp-periodo');
            const box = document.getElementById('exp-custom-dates');
            if (!sel || !box) return;
            if (sel.value === 'rango') {
                box.classList.remove('hidden');
                box.classList.add('grid');
            } else {
                box.classList.add('hidden');
                box.classList.remove('grid');
            }
        };

        window.prepareExportSubmit = function(url, directPdf, newTab) {
            const form = document.getElementById('export-center-form');
            const dlFlag = document.getElementById('exp-descargar-flag');
            if (!form) return;
            form.action = url;
            if (dlFlag) {
                dlFlag.disabled = !directPdf;
                dlFlag.value = directPdf ? '1' : '';
            }
            if (newTab) form.target = '_blank';
            else form.removeAttribute('target');
        };

        // =========================================================================
        // FILTRADO EN VIVO DE BOLETAS Y COMPRAS CONECTADO A LOS GRÁFICOS
        // =========================================================================
        const tableState = { quickTab: 'all', chartDate: null, chartHour: null, chartKeyword: null, comprasLoc: 'ALL' };

        window.filterSalesFromChart = function(filterType, filterVal, label) {
            if (!filterType || filterType === 'none' || !filterVal) return;

            if (filterType === 'date') {
                if (tableState.chartDate === filterVal) return window.clearInteractiveTableFilter();
                tableState.chartDate = filterVal; tableState.chartHour = null; tableState.chartKeyword = null;
            } else if (filterType === 'hour') {
                if (tableState.chartHour === filterVal) return window.clearInteractiveTableFilter();
                tableState.chartHour = filterVal; tableState.chartDate = null; tableState.chartKeyword = null;
            } else if (filterType === 'keyword') {
                const kw = String(filterVal).toLowerCase();
                if (tableState.chartKeyword === kw) return window.clearInteractiveTableFilter();
                tableState.chartKeyword = kw; tableState.chartDate = null; tableState.chartHour = null;
            }

            // Al venir desde un gráfico, volver siempre a la pestaña "Todas" y limpiar búsqueda previa para no ocultar resultados
            tableState.quickTab = 'all';
            document.querySelectorAll('.vtab-btn').forEach(b => {
                b.className = 'vtab-btn px-2.5 py-1 rounded-lg transition ' +
                    (b.dataset.vtab === 'all' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900');
            });
            const searchInput = document.getElementById('ventas-search-input');
            if (searchInput) searchInput.value = '';

            const chip = document.getElementById('ventas-active-chip');
            const txt = document.getElementById('ventas-active-chip-text');
            if (chip && txt) {
                txt.textContent = '📌 ' + label;
                chip.classList.remove('hidden');
            }
            window.filterAndSortVentasTable();
            document.getElementById('seccion-arqueo-pos')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        };

        window.clearInteractiveTableFilter = function() {
            tableState.chartDate = null; tableState.chartHour = null; tableState.chartKeyword = null;
            document.getElementById('ventas-active-chip')?.classList.add('hidden');
            window.filterAndSortVentasTable();
        };

        window.setVentasQuickTab = function(tab) {
            tableState.quickTab = tab;
            document.querySelectorAll('.vtab-btn').forEach(b => {
                b.className = 'vtab-btn px-2.5 py-1 rounded-lg transition ' +
                    (b.dataset.vtab === tab ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900');
            });
            window.filterAndSortVentasTable();
        };

        window.filterAndSortVentasTable = function() {
            const tbody = document.getElementById('ventas-pos-tbody');
            if (!tbody) return;
            const rows = [...tbody.querySelectorAll('.venta-pos-row')];
            if (rows.length === 0) return;

            const q = (document.getElementById('ventas-search-input')?.value || '').trim().toLowerCase();
            const sortMode = document.getElementById('ventas-sort-select')?.value || 'recent';
            const limit = Number(document.getElementById('ventas-limit-select')?.value || 10);

            rows.sort((a, b) => {
                if (sortMode === 'total_desc') return Number(b.dataset.total) - Number(a.dataset.total);
                if (sortMode === 'total_asc') return Number(a.dataset.total) - Number(b.dataset.total);
                if (sortMode === 'dcto_desc') return Number(b.dataset.dcto) - Number(a.dataset.dcto);
                return Number(a.dataset.idx) - Number(b.dataset.idx);
            });

            let matched = 0, shown = 0, sum = 0;
            rows.forEach(row => {
                tbody.appendChild(row);
                let ok = true;
                if (q && !(row.dataset.search || '').includes(q)) ok = false;
                if (ok && tableState.quickTab === 'convenio' && row.dataset.hasConv !== '1') ok = false;
                if (ok && tableState.quickTab === 'afiliado' && row.dataset.hasCli !== '1') ok = false;
                if (ok && tableState.quickTab === 'particular' && row.dataset.hasConv !== '0') ok = false;
                if (ok && tableState.chartDate && row.dataset.date !== tableState.chartDate) ok = false;
                if (ok && tableState.chartHour && row.dataset.hour !== tableState.chartHour) ok = false;
                if (ok && tableState.chartKeyword) {
                    if (tableState.chartKeyword === '__particular__') {
                        if (row.dataset.hasConv !== '0') ok = false;
                    } else if (!(row.dataset.search || '').includes(tableState.chartKeyword)) {
                        ok = false;
                    }
                }

                if (ok) {
                    matched++;
                    sum += Number(row.dataset.total) || 0;
                    row.classList.toggle('hidden', shown >= limit);
                    if (shown < limit) shown++;
                } else {
                    row.classList.add('hidden');
                }
            });

            const emptyDyn = document.getElementById('ventas-empty-dynamic');
            if (emptyDyn) {
                tbody.appendChild(emptyDyn);
                if (matched === 0 && tableState.chartDate) {
                    const td = emptyDyn.querySelector('td');
                    if (td) {
                        const urlDia = `{{ route('dashboard.index') }}?fecha_desde=${encodeURIComponent(tableState.chartDate)}&fecha_hasta=${encodeURIComponent(tableState.chartDate)}`;
                        td.innerHTML = `No hay boletas de ese día cargadas en el período actual. <a href="${urlDia}" class="ml-1 font-bold text-[#1E40AF] underline">Cargar boletas del ${escHtml(tableState.chartDate)} &rarr;</a>`;
                    }
                } else if (matched === 0) {
                    const td = emptyDyn.querySelector('td');
                    if (td) td.textContent = 'Ninguna boleta coincide con el filtro activo.';
                }
                emptyDyn.classList.toggle('hidden', matched > 0);
            }
            const cEl = document.getElementById('ventas-counter-label');
            const sEl = document.getElementById('ventas-sum-label');
            if (cEl) cEl.textContent = `Mostrando ${shown} de ${matched} boleta(s)`;
            if (sEl) sEl.textContent = `Total filtrado: ${fmtMoney(sum)}`;
        };

        window.setComprasLoc = function(loc) {
            tableState.comprasLoc = loc;
            document.querySelectorAll('.ctab-btn').forEach(b => {
                b.className = 'ctab-btn px-2.5 py-1 rounded-lg transition ' +
                    (b.dataset.ctab === loc ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900');
            });
            window.filterComprasTable();
        };

        window.filterComprasTable = function() {
            const tbody = document.getElementById('compras-lotes-tbody');
            if (!tbody) return;
            const rows = [...tbody.querySelectorAll('.compra-lote-row')];
            const q = (document.getElementById('compras-search-input')?.value || '').trim().toLowerCase();
            const limit = Number(document.getElementById('compras-limit-select')?.value || 10);

            let matched = 0, shown = 0;
            rows.forEach(row => {
                let ok = true;
                if (q && !(row.dataset.search || '').includes(q)) ok = false;
                if (ok && tableState.comprasLoc !== 'ALL' && row.dataset.loc !== tableState.comprasLoc) ok = false;
                if (ok) {
                    matched++;
                    row.classList.toggle('hidden', shown >= limit);
                    if (shown < limit) shown++;
                } else {
                    row.classList.add('hidden');
                }
            });
            document.getElementById('compras-empty-dynamic')?.classList.toggle('hidden', matched > 0);
        };

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                window.closeWidgetStudioModal();
                window.closeExportModal();
                window.closeKpiStudioModal();
            }
        });

        // =========================================================================
        // MOTOR INTERACTIVO DE TARJETAS KPI (MOVER, EDITAR, AÑADIR Y QUITAR)
        // =========================================================================
        const KPI_STORAGE_KEY = 'farmanet_kpi_cards_v1';
        const KPI_LINKS = @json($kpiLinksPayload);

        const KPI_GRADIENTS = {
            blue: 'from-blue-600 to-cyan-500',
            indigo: 'from-indigo-600 to-violet-500',
            emerald: 'from-emerald-500 to-teal-400',
            cyan: 'from-cyan-600 to-sky-400',
            amber: 'from-amber-500 to-orange-400',
            rose: 'from-rose-600 to-red-400',
        };

        const KPI_BADGE_STYLES = {
            emerald: 'bg-emerald-50 text-emerald-700 border-emerald-200',
            blue: 'bg-blue-50 text-[#1E40AF] border-blue-200',
            indigo: 'bg-indigo-50 text-indigo-700 border-indigo-200',
            slate: 'bg-slate-100 text-slate-700 border-slate-200',
            amber: 'bg-amber-50 text-amber-800 border-amber-200',
            red: 'bg-red-50 text-red-700 border-red-200',
        };

        const DEFAULT_KPIS = [
            { id: 'k-1', key: 'recaudacion_sii', title: '', color: 'blue', theme: 'light', span: 4, goal: 0, link: 'auto', note: '', customMain: '', customBadge: '' },
            { id: 'k-2', key: 'boletas_pos', title: '', color: 'indigo', theme: 'light', span: 4, goal: 0, link: 'auto', note: '', customMain: '', customBadge: '' },
            { id: 'k-3', key: 'bonificaciones_socios', title: '', color: 'emerald', theme: 'light', span: 4, goal: 0, link: 'auto', note: '', customMain: '', customBadge: '' },
            { id: 'k-4', key: 'valorizacion_inventario', title: '', color: 'cyan', theme: 'light', span: 4, goal: 0, link: 'auto', note: '', customMain: '', customBadge: '' },
            { id: 'k-5', key: 'quiebres_vitrina', title: '', color: 'amber', theme: 'light', span: 4, goal: 0, link: 'auto', note: '', customMain: '', customBadge: '' },
            { id: 'k-6', key: 'riesgo_fefo_isp', title: '', color: 'rose', theme: 'light', span: 4, goal: 0, link: 'auto', note: '', customMain: '', customBadge: '' },
        ];

        let kpiCards = [];
        let hasCustomKpis = false;
        let kpiDragSrcIndex = null;

        function loadKpiCards() {
            try {
                const raw = localStorage.getItem(KPI_STORAGE_KEY);
                if (raw !== null) {
                    const parsed = JSON.parse(raw);
                    if (Array.isArray(parsed)) {
                        kpiCards = parsed;
                        hasCustomKpis = true;
                        return;
                    }
                }
            } catch {}
            kpiCards = JSON.parse(JSON.stringify(DEFAULT_KPIS));
            hasCustomKpis = false;
        }

        function saveKpiCards() {
            try {
                localStorage.setItem(KPI_STORAGE_KEY, JSON.stringify(kpiCards));
                hasCustomKpis = true;
            } catch {}
            document.getElementById('btn-reset-kpis')?.classList.toggle('hidden', !hasCustomKpis);
            const pill = document.getElementById('layout-saved-toast');
            if (pill) {
                pill.classList.remove('hidden');
                clearTimeout(window.__toastTimer);
                window.__toastTimer = setTimeout(() => pill.classList.add('hidden'), 2000);
            }
        }

        window.resetKpiCards = function() {
            try { localStorage.removeItem(KPI_STORAGE_KEY); } catch {}
            kpiCards = JSON.parse(JSON.stringify(DEFAULT_KPIS));
            hasCustomKpis = false;
            document.getElementById('btn-reset-kpis')?.classList.add('hidden');
            renderKpiCanvas();
        };

        function getKpiSpanClass(span) {
            const n = Number(span) || 4;
            if (n <= 3) return 'lg:col-span-3';
            if (n <= 4) return 'lg:col-span-4';
            if (n <= 6) return 'lg:col-span-6';
            return 'lg:col-span-12';
        }

        function kpiSpanLabel(span) {
            const n = Number(span) || 4;
            if (n <= 3) return '1/4';
            if (n <= 4) return '1/3';
            if (n <= 6) return '1/2';
            return '100%';
        }

        function buildSingleKpiHtml(k, idx, isPreview = false) {
            const catalog = analytics.kpis || {};
            const data = catalog[k.key] || catalog.recaudacion_sii || { title: 'Indicador', badge: '', badge_tone: 'blue', main: '0', main_tone: 'slate', sub_inline: '', numeric: 0, is_money: false, foot_left: '', foot_right: '', default_link: 'none' };
            const isDark = k.theme === 'dark';
            const grad = KPI_GRADIENTS[k.color] || KPI_GRADIENTS.blue;
            const title = (k.title && k.title.trim() !== '') ? k.title.trim() : data.title;
            const mainVal = (k.key === 'nota_libre' && k.customMain) ? k.customMain : data.main;
            const badgeTxt = (k.key === 'nota_libre' && k.customBadge) ? k.customBadge : data.badge;
            const badgeCls = isDark
                ? 'bg-white/10 text-slate-200 border-white/15'
                : (KPI_BADGE_STYLES[data.badge_tone] || KPI_BADGE_STYLES.slate);

            const mainColor = isDark
                ? 'text-white'
                : (data.main_tone === 'emerald' ? 'text-emerald-700' : (data.main_tone === 'red' ? 'text-red-600' : 'text-slate-900'));

            const linkKey = (!k.link || k.link === 'auto') ? (data.default_link || 'none') : k.link;
            const linkObj = KPI_LINKS[linkKey] || null;
            const footLeft = (k.note && k.note.trim() !== '') ? k.note.trim() : (data.foot_left || '');

            // Barra de progreso opcional si el usuario definió una meta numérica
            const goalNum = Number(k.goal) || 0;
            let goalHtml = '';
            if (goalNum > 0) {
                const curNum = Math.max(0, Number(data.numeric) || 0);
                const pct = Math.min(100, Math.round((curNum / goalNum) * 100));
                const goalFormatted = data.is_money ? fmtMoney(goalNum) : fmtNum(goalNum);
                goalHtml = `
                    <div class="mt-2.5">
                        <div class="flex items-center justify-between text-[10px] mb-1 ${isDark ? 'text-slate-300' : 'text-slate-500'}">
                            <span>Meta: <strong class="font-mono-code">${escHtml(goalFormatted)}</strong></span>
                            <strong class="font-mono-code ${pct >= 100 ? 'text-emerald-500' : ''}">${pct}%</strong>
                        </div>
                        <div class="w-full ${isDark ? 'bg-white/10' : 'bg-slate-100'} h-1.5 rounded-full overflow-hidden">
                            <div class="h-full rounded-full bg-gradient-to-r ${grad}" style="width:${pct}%"></div>
                        </div>
                    </div>
                `;
            }

            // Enlaces especiales dobles en tarjetas originales cuando están en modo automático
            let rightActionHtml = '';
            if (linkKey === 'afiliados' && (!k.link || k.link === 'auto') && k.key === 'bonificaciones_socios') {
                rightActionHtml = `
                    <div class="flex items-center gap-1.5 shrink-0">
                        <a href="${escHtml(KPI_LINKS.convenios.url)}" class="${isDark ? 'text-blue-300' : 'text-[#1E40AF]'} font-bold hover:underline">Convenios</a>
                        <span class="opacity-40">•</span>
                        <a href="${escHtml(KPI_LINKS.afiliados.url)}" class="${isDark ? 'text-blue-300' : 'text-[#1E40AF]'} font-bold hover:underline">Afiliados →</a>
                    </div>
                `;
            } else if (linkKey === 'isp' && (!k.link || k.link === 'auto') && k.key === 'riesgo_fefo_isp') {
                rightActionHtml = `<a href="${escHtml(KPI_LINKS.isp.url)}" class="${isDark ? 'text-blue-300' : 'text-[#1E40AF]'} font-bold hover:underline shrink-0">Bandeja Q.F. →</a>`;
            } else if (linkObj) {
                rightActionHtml = `<a href="${escHtml(linkObj.url)}" class="${isDark ? 'text-blue-300' : 'text-[#1E40AF]'} font-bold hover:underline shrink-0">${escHtml(linkObj.label)}</a>`;
            } else if (data.foot_right && (!k.note || k.note.trim() === '')) {
                rightActionHtml = `<span class="font-semibold ${isDark ? 'text-slate-300' : 'text-slate-700'}">${escHtml(data.foot_right)}</span>`;
            }

            const leftFootHtml = (k.key === 'riesgo_fefo_isp' && (!k.note || k.note.trim() === ''))
                ? `<a href="${escHtml(KPI_LINKS.fefo.url)}" class="${isDark ? 'text-rose-300' : 'text-red-700'} font-bold hover:underline">Controlar lotes FEFO →</a>`
                : `<span class="truncate">${escHtml(footLeft)}</span>`;

            const shellCls = isDark
                ? 'bg-gradient-to-br from-[#0F172A] via-[#131F3A] to-[#1E293B] text-white border-slate-800 shadow-md'
                : 'bg-white text-slate-900 border-slate-200 hover:shadow-md shadow-2xs';

            return `
                <div class="bi-widget-card group ${isPreview ? '' : getKpiSpanClass(k.span)} relative overflow-hidden ${shellCls} rounded-2xl border p-5 transition flex flex-col justify-between"
                     ${isPreview ? '' : `draggable="true" data-kpi-index="${idx}" data-kpi-id="${escHtml(k.id)}"`}>
                    <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r ${grad}"></div>

                    <div>
                        <div class="flex items-start justify-between gap-2 mb-2">
                            <div class="flex items-center gap-1.5 min-w-0">
                                ${!isPreview ? `<span class="bi-drag-handle text-xs px-1 py-0.5 rounded ${isDark ? 'text-slate-400 hover:bg-white/10 hover:text-white' : 'text-slate-300 hover:bg-slate-100 hover:text-slate-700'} select-none" title="Arrastrar indicador">⠿</span>` : ''}
                                <span class="text-xs font-bold uppercase tracking-wider ${isDark ? 'text-slate-300' : 'text-slate-500'} truncate">${escHtml(title)}</span>
                            </div>

                            <div class="flex items-center gap-1 shrink-0" draggable="false">
                                ${badgeTxt ? `<span class="px-2 py-0.5 rounded-full text-[10px] font-bold border ${badgeCls}">${escHtml(badgeTxt)}</span>` : ''}
                                ${!isPreview ? `
                                    <div class="flex items-center gap-0.5 opacity-75 group-hover:opacity-100 transition">
                                        <button type="button" onclick="cycleKpiSpan(${idx})" title="Cambiar tamaño (${kpiSpanLabel(k.span)})"
                                                class="w-6 h-6 rounded-md text-[10px] font-bold ${isDark ? 'hover:bg-white/15 text-slate-300' : 'hover:bg-slate-100 text-slate-400 hover:text-slate-700'}">↔</button>
                                        <button type="button" onclick="openKpiStudioModal(${idx})" title="Editar indicador"
                                                class="w-6 h-6 rounded-md text-[10px] ${isDark ? 'hover:bg-white/15 text-slate-300' : 'hover:bg-blue-50 text-slate-400 hover:text-[#1E40AF]'}">✏️</button>
                                        <button type="button" onclick="deleteKpiCard(${idx})" title="Quitar este indicador"
                                                class="w-6 h-6 rounded-md text-[10px] font-bold ${isDark ? 'hover:bg-red-500/30 text-slate-400 hover:text-red-200' : 'hover:bg-red-50 text-slate-400 hover:text-red-600'}">✕</button>
                                    </div>
                                ` : ''}
                            </div>
                        </div>

                        <div class="flex items-baseline justify-between gap-2 flex-wrap">
                            <div class="text-2xl font-extrabold ${mainColor} font-mono-code">${escHtml(mainVal)}</div>
                            ${data.sub_inline && k.key !== 'nota_libre' ? `<span class="text-xs font-semibold ${isDark ? 'text-slate-300' : 'text-slate-500'}">${escHtml(data.sub_inline)}</span>` : ''}
                        </div>

                        ${goalHtml}
                    </div>

                    <div class="mt-3 pt-2.5 border-t ${isDark ? 'border-white/10 text-slate-300' : 'border-slate-100 text-slate-500'} flex items-center justify-between gap-2 text-[11px]">
                        ${leftFootHtml}
                        ${rightActionHtml}
                    </div>
                </div>
            `;
        }

        function renderKpiCanvas() {
            const grid = document.getElementById('kpi-canvas-grid');
            if (!grid) return;

            if (kpiCards.length === 0) {
                grid.innerHTML = `
                    <div class="lg:col-span-12 bg-white rounded-2xl border-2 border-dashed border-slate-300 p-5 flex flex-wrap items-center justify-between gap-3">
                        <span class="text-xs font-semibold text-slate-500">Ocultaste todas las tarjetas de indicadores superiores.</span>
                        <div class="flex items-center gap-2">
                            <button type="button" onclick="openKpiStudioModal(-1)" class="px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold">+ Añadir indicador</button>
                            <button type="button" onclick="resetKpiCards()" class="px-3.5 py-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700">↺ Restaurar originales</button>
                        </div>
                    </div>
                `;
                return;
            }

            grid.innerHTML = kpiCards.map((k, idx) => buildSingleKpiHtml(k, idx, false)).join('');

            // Activar Drag & Drop con deslizamiento suave FLIP entre tarjetas KPI
            const cards = [...grid.querySelectorAll('[data-kpi-index]')];
            cards.forEach(card => {
                card.addEventListener('dragstart', (e) => {
                    if (e.target.closest('button, a, input, select')) {
                        e.preventDefault();
                        return;
                    }
                    kpiDragSrcIndex = Number(card.dataset.kpiIndex);
                    card.classList.add('is-dragging');
                    if (e.dataTransfer) {
                        e.dataTransfer.effectAllowed = 'move';
                        e.dataTransfer.setData('text/plain', String(kpiDragSrcIndex));
                    }
                });
                card.addEventListener('dragend', () => {
                    kpiDragSrcIndex = null;
                    cards.forEach(c => c.classList.remove('is-dragging', 'is-drop-target'));
                });
                card.addEventListener('dragover', (e) => {
                    e.preventDefault();
                    if (kpiDragSrcIndex === null) return;
                    if (Number(card.dataset.kpiIndex) !== kpiDragSrcIndex) card.classList.add('is-drop-target');
                });
                card.addEventListener('dragleave', () => card.classList.remove('is-drop-target'));
                card.addEventListener('drop', (e) => {
                    e.preventDefault();
                    card.classList.remove('is-drop-target');
                    const targetIdx = Number(card.dataset.kpiIndex);
                    if (kpiDragSrcIndex === null || kpiDragSrcIndex === targetIdx) return;

                    const firstRects = {};
                    grid.querySelectorAll('[data-kpi-id]').forEach(el => { firstRects[el.dataset.kpiId] = el.getBoundingClientRect(); });

                    const [moved] = kpiCards.splice(kpiDragSrcIndex, 1);
                    kpiCards.splice(targetIdx, 0, moved);
                    kpiDragSrcIndex = null;

                    saveKpiCards();
                    renderKpiCanvas();

                    grid.querySelectorAll('[data-kpi-id]').forEach(el => {
                        const prev = firstRects[el.dataset.kpiId];
                        if (!prev) return;
                        const next = el.getBoundingClientRect();
                        const dx = prev.left - next.left, dy = prev.top - next.top;
                        if (Math.abs(dx) > 1 || Math.abs(dy) > 1) {
                            el.style.transition = 'none';
                            el.style.transform = `translate(${dx}px, ${dy}px)`;
                            requestAnimationFrame(() => {
                                el.style.transition = 'transform 0.25s cubic-bezier(0.2, 0.8, 0.2, 1)';
                                el.style.transform = '';
                            });
                        }
                    });
                });
            });
        }

        window.cycleKpiSpan = function(idx) {
            if (!kpiCards[idx]) return;
            const sizes = [3, 4, 6, 12];
            const cur = sizes.indexOf(Number(kpiCards[idx].span) || 4);
            kpiCards[idx].span = sizes[(cur + 1) % sizes.length];
            saveKpiCards();
            renderKpiCanvas();
        };

        window.deleteKpiCard = function(idx) {
            if (idx < 0 || idx >= kpiCards.length) return;
            kpiCards.splice(idx, 1);
            saveKpiCards();
            renderKpiCanvas();
        };

        // Modal Editor de Tarjetas KPI
        let editingKpiIndex = -1;
        let kpiDraft = { id: '', key: 'recaudacion_sii', title: '', color: 'blue', theme: 'light', span: 4, goal: 0, link: 'auto', note: '', customMain: '', customBadge: '' };

        function populateKpiSelectOptions() {
            const sel = document.getElementById('ks-key');
            if (!sel || sel.options.length > 0) return;
            const catalog = analytics.kpis || {};
            const groups = {};
            Object.entries(catalog).forEach(([k, info]) => {
                const g = info.category || 'Otros';
                if (!groups[g]) groups[g] = [];
                groups[g].push({ k, title: info.title });
            });
            sel.innerHTML = Object.entries(groups).map(([gName, items]) =>
                `<optgroup label="${escHtml(gName)}">${items.map(it => `<option value="${escHtml(it.k)}">${escHtml(it.title)}</option>`).join('')}</optgroup>`
            ).join('');
        }

        function syncKpiStudioButtons() {
            document.querySelectorAll('.kpi-col-btn').forEach(b => {
                const active = b.dataset.kcol === kpiDraft.color;
                b.className = 'kpi-col-btn w-6 h-6 rounded-full border-2 border-white shadow-sm transition ' +
                    (active ? 'ring-2 ring-slate-900 scale-110' : 'opacity-70 hover:opacity-100');
            });
            document.querySelectorAll('.kpi-theme-btn').forEach(b => {
                const active = b.dataset.ktheme === kpiDraft.theme;
                b.className = 'kpi-theme-btn px-2.5 py-1 rounded-lg transition ' +
                    (active ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900');
            });
        }

        window.openKpiStudioModal = function(idx) {
            populateKpiSelectOptions();
            editingKpiIndex = idx;
            const heading = document.getElementById('kpi-modal-heading');
            if (idx >= 0 && kpiCards[idx]) {
                kpiDraft = { ...kpiCards[idx] };
                if (heading) heading.textContent = '✏️ Editar Tarjeta de Indicador';
            } else {
                kpiDraft = { id: 'k-' + Date.now(), key: 'producto_lider', title: '', color: 'emerald', theme: 'light', span: 4, goal: 0, link: 'auto', note: '', customMain: '$500.000', customBadge: 'Meta Turno' };
                if (heading) heading.textContent = '➕ Añadir Nuevo Indicador Importante';
            }

            document.getElementById('ks-key').value = kpiDraft.key;
            document.getElementById('ks-title').value = kpiDraft.title || '';
            document.getElementById('ks-goal').value = kpiDraft.goal > 0 ? String(kpiDraft.goal) : '';
            document.getElementById('ks-link').value = kpiDraft.link || 'auto';
            document.getElementById('ks-note').value = kpiDraft.note || '';
            document.getElementById('ks-span').value = String(kpiDraft.span || 4);
            document.getElementById('ks-custom-main').value = kpiDraft.customMain || '';
            document.getElementById('ks-custom-badge').value = kpiDraft.customBadge || '';

            document.getElementById('ks-free-fields')?.classList.toggle('hidden', kpiDraft.key !== 'nota_libre');
            syncKpiStudioButtons();
            window.updateKpiStudioPreview();
            document.getElementById('modal-kpi-studio')?.classList.remove('hidden');
        };

        window.closeKpiStudioModal = () => document.getElementById('modal-kpi-studio')?.classList.add('hidden');

        window.onKpiKeyChange = function() {
            const newKey = document.getElementById('ks-key')?.value || 'recaudacion_sii';
            kpiDraft.key = newKey;
            const info = analytics.kpis?.[newKey];
            if (info?.default_color) kpiDraft.color = info.default_color;
            document.getElementById('ks-free-fields')?.classList.toggle('hidden', newKey !== 'nota_libre');
            syncKpiStudioButtons();
            window.updateKpiStudioPreview();
        };

        window.selectKpiColor = function(c) { kpiDraft.color = c; syncKpiStudioButtons(); window.updateKpiStudioPreview(); };
        window.selectKpiTheme = function(th) { kpiDraft.theme = th; syncKpiStudioButtons(); window.updateKpiStudioPreview(); };

        window.updateKpiStudioPreview = function() {
            kpiDraft.key = document.getElementById('ks-key')?.value || 'recaudacion_sii';
            kpiDraft.title = document.getElementById('ks-title')?.value || '';
            kpiDraft.goal = Math.max(0, Number(document.getElementById('ks-goal')?.value || 0));
            kpiDraft.link = document.getElementById('ks-link')?.value || 'auto';
            kpiDraft.note = document.getElementById('ks-note')?.value || '';
            kpiDraft.span = Number(document.getElementById('ks-span')?.value || 4);
            kpiDraft.customMain = document.getElementById('ks-custom-main')?.value || '';
            kpiDraft.customBadge = document.getElementById('ks-custom-badge')?.value || '';

            const holder = document.getElementById('kpi-live-preview-holder');
            if (holder) holder.innerHTML = buildSingleKpiHtml(kpiDraft, 0, true);
        };

        window.saveKpiStudioCard = function() {
            window.updateKpiStudioPreview();
            if (editingKpiIndex >= 0 && kpiCards[editingKpiIndex]) {
                kpiCards[editingKpiIndex] = { ...kpiDraft };
            } else {
                kpiCards.push({ ...kpiDraft, id: 'k-' + Date.now() });
            }
            saveKpiCards();
            renderKpiCanvas();
            window.closeKpiStudioModal();
        };

        loadKpiCards();
        document.getElementById('btn-reset-kpis')?.classList.toggle('hidden', !hasCustomKpis);
        renderKpiCanvas();

        loadWidgets();
        document.getElementById('btn-reset-canvas')?.classList.toggle('hidden', !hasSavedCustomization);
        renderCanvas();
        window.syncExportModulesUI();
        window.filterAndSortVentasTable();
        window.filterComprasTable();
    })();
</script>
@endsection
