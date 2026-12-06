@extends('layouts.app')

@section('title', 'Punto de Venta (POS) — FarmaNet Pro')

@section('content')
@php
    $tieneConvenioActivo = ($selectedConvenio && $selectedConvenio->esta_vigente && $selectedConvenio->porcentaje_descuento > 0) || !empty($esAfiliadoFarmacia);
    $totalUnidadesCarro = collect($cartDetailed)->sum('cantidad');
    $ahorroPotencialAfiliado = (float) ($liquidacion['ahorro_potencial_afiliado'] ?? 0);
    $itemsConDctoAfiliadoCount = (int) ($liquidacion['items_con_dcto_afiliado_count'] ?? 0);
@endphp

<div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">

    <!-- ========================================================================= -->
    <!-- COLUMNA IZQUIERDA (7 cols): BUSCADOR PREDICTIVO + CATÁLOGO DE PRODUCTOS   -->
    <!-- ========================================================================= -->
    <div id="pos-catalog-column" class="xl:col-span-7 space-y-4">

        @if($beautyPromotion->activa || auth()->user()->role === 'administrador')
            <section class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-blue-200 bg-blue-50 p-4" aria-labelledby="beauty-promotion-title">
                <div>
                    <h2 id="beauty-promotion-title" class="font-bold text-blue-950">{{ $twoForOne ? 'Oferta de hoy · 2x1 en belleza' : 'Promoción 2x1 en belleza' }}</h2>
                    @if($beautyPromotion->activa)
                        <p class="mt-1 text-xs text-slate-700">
                            {{ implode(', ', array_map(fn ($day) => \App\Models\BeautyPromotion::DAYS[$day], $beautyPromotion->dias)) }}.
                            Por cada dos unidades del mismo producto, se cobra una.
                        </p>
                    @else
                        <p class="mt-1 text-xs text-slate-700">Promoción pausada.</p>
                    @endif
                </div>
                <div class="flex flex-wrap gap-3 text-xs font-semibold text-blue-800">
                    @if($twoForOne)
                        <a href="{{ route('pos.index', ['tipo' => 'cuidado']) }}" data-pos-async-link="catalog" class="underline">Ver belleza</a>
                    @endif
                    @if(auth()->user()->role === 'administrador')
                        <a href="{{ route('promociones.edit') }}" class="underline">Configurar 2x1</a>
                    @endif
                </div>
            </section>
        @endif

        <!-- Barra Superior: Buscador con Autocompletado en Vivo + Escáner EAN -->
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm space-y-3">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-3">

                <!-- Buscador Predictivo con Sugerencias Instantáneas -->
                <div class="lg:col-span-7 relative" id="search-autocomplete-wrapper">
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                        Buscar productos
                    </label>
                    <form data-pos-async="catalog" action="{{ route('pos.index') }}" method="GET" class="flex gap-1.5" autocomplete="off">
                        <input type="hidden" name="tipo" value="{{ $tipoCatalogo }}">
                        @if(($categoriaFiltro ?? '') !== '')
                            <input type="hidden" name="categoria" value="{{ $categoriaFiltro }}">
                        @endif
                        @if($soloConvenio ?? false)
                            <input type="hidden" name="solo_convenio" value="1">
                        @endif
                        @if($soloAfiliado ?? false)
                            <input type="hidden" name="solo_afiliado" value="1">
                        @endif
                        <div class="relative flex-1">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400 text-xs pointer-events-none">🔍</span>
                            <input type="text"
                                   id="pos-search-input"
                                   name="q"
                                   value="{{ $search }}"
                                   maxlength="100"
                                   autocomplete="off"
                                   placeholder="Nombre, marca, categoría o código de barras"
                                   class="w-full pl-9 pr-8 py-2.5 text-xs rounded-lg border border-slate-300 focus:border-[#1E40AF] focus:ring-2 focus:ring-blue-100 outline-none font-medium text-slate-800">
                            <button type="button"
                                    id="btn-clear-search"
                                    onclick="clearLiveSearch()"
                                    class="{{ $search === '' ? 'hidden' : '' }} absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600 text-xs font-bold"
                                    title="Limpiar búsqueda">
                                ✕
                            </button>
                        </div>
                    </form>

                    <!-- Desplegable de Sugerencias de Autocompletado -->
                    <div id="autocomplete-dropdown"
                         class="hidden absolute left-0 right-0 top-full mt-1.5 z-40 bg-white rounded-xl border border-slate-200 shadow-2xl overflow-hidden">
                        <div class="px-3.5 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between text-[11px]">
                            <span id="autocomplete-header-text" class="font-bold text-slate-600">Sugerencias encontradas</span>
                            <span class="text-slate-400">Elige cantidad y presiona + Agregar</span>
                        </div>
                        <div id="autocomplete-results" class="max-h-80 overflow-y-auto divide-y divide-slate-100"></div>
                    </div>
                </div>

                <!-- Lector de Código de Barras (Modo Global HID USB + Multiplicador N*EAN) -->
                <div class="lg:col-span-5">
                    <div class="flex items-center justify-between mb-1">
                        <label for="pos-barcode-input" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500">
                            Lector Código de Barras (EAN)
                        </label>
                        <span class="text-[10px] font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-full"
                              title="Escucha global activa: puedes escanear directamente o presionar F2">
                            Escáner Activo (F2)
                        </span>
                    </div>
                    <form id="pos-barcode-form" data-pos-async="cart" action="{{ route('pos.add') }}" method="POST" class="flex gap-1.5" onsubmit="return handleBarcodeFormSubmit(event)">
                        @csrf
                        <div class="relative flex-1">
                            <input type="text"
                                   id="pos-barcode-input"
                                   name="codigo_barras"
                                   required
                                   maxlength="30"
                                   autocomplete="off"
                                   placeholder="Código EAN o 3*EAN..."
                                   class="w-full px-3 py-2.5 text-xs rounded-lg border border-slate-300 focus:border-[#1E40AF] focus:ring-2 focus:ring-blue-100 font-mono-code font-bold text-slate-900 outline-none transition">
                        </div>
                        <input type="number"
                               id="pos-barcode-qty"
                               name="cantidad"
                               min="1"
                               max="999"
                               value="1"
                               title="Cantidad de unidades a escanear (o usa 3*EAN)"
                               class="w-14 px-2 py-2.5 text-xs text-center font-mono-code font-bold rounded-lg border border-slate-300 focus:border-[#1E40AF] outline-none">
                        <button type="submit" class="px-3 py-2.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold shrink-0 transition">
                            + EAN
                        </button>
                    </form>
                </div>
            </div>

            <nav class="flex flex-wrap gap-1.5" aria-label="Tipo de producto">
                @foreach(['todos' => 'Todos', 'medicamentos' => 'Medicamentos', 'cuidado' => 'Belleza y cuidado'] as $tipo => $label)
                    <a href="{{ route('pos.index', array_merge(request()->only(['q', 'solo_convenio', 'solo_afiliado']), ['tipo' => $tipo])) }}"
                       data-pos-async-link="catalog"
                       @if($tipoCatalogo === $tipo) aria-current="page" @endif
                       class="px-3 py-1.5 rounded-lg border text-xs font-bold {{ $tipoCatalogo === $tipo ? 'bg-blue-700 border-blue-700 text-white' : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-100' }}">{{ $label }}</a>
                @endforeach
            </nav>
            <div class="pt-2 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2">
                <form id="pos-catalog-filters" data-pos-async="catalog" action="{{ route('pos.index') }}" method="GET" class="flex flex-wrap items-center gap-2 text-xs w-full sm:w-auto">
                    <input type="hidden" name="tipo" value="{{ $tipoCatalogo }}">
                    <input type="hidden" name="q" value="{{ $search }}">
                    <select id="pos-category-select" name="categoria" aria-label="Categoría" onchange="submitCatalogFilters()"
                            class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700">
                        <option value="">📂 Todas las categorías ({{ $categoriasDisponibles->count() ?? 0 }})</option>
                        @foreach($categoriasDisponibles ?? [] as $cat)
                            <option value="{{ $cat }}" {{ ($categoriaFiltro ?? '') === $cat ? 'selected' : '' }}>
                                {{ $cat }}
                            </option>
                        @endforeach
                    </select>

                    @if($convenioAfiliacion)
                        <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-amber-300 bg-amber-50/80 text-amber-950 font-bold text-xs cursor-pointer select-none">
                            <input type="checkbox" id="pos-only-affiliated" name="solo_afiliado" value="1"
                                   {{ ($soloAfiliado ?? false) ? 'checked' : '' }}
                                   onchange="submitCatalogFilters()"
                                   class="rounded border-amber-400 text-amber-700">
                            <span>⭐ Con dcto. Afiliado</span>
                        </label>
                    @endif

                    @if($tieneConvenioActivo)
                        <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-blue-200 bg-blue-50/70 text-[#1E40AF] font-bold text-xs cursor-pointer select-none">
                            <input type="checkbox" id="pos-only-covered" name="solo_convenio" value="1"
                                   {{ ($soloConvenio ?? false) ? 'checked' : '' }}
                                   onchange="submitCatalogFilters()"
                                   class="rounded border-blue-300 text-[#1E40AF]">
                            <span>🏷️ Cubiertos por convenio activo</span>
                        </label>
                    @endif
                </form>

                <span id="catalog-visible-counter" class="text-[11px] font-semibold text-slate-400">
                    Mostrando {{ $medicamentos->count() }} productos
                </span>
            </div>
        </div>

        <!-- Catálogo de Medicamentos con Selector de Cantidad Directa -->
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
            <div id="catalog-grid" class="grid grid-cols-1 md:grid-cols-2 gap-3">
                @foreach($medicamentos as $med)
                    @php
                        $stockVitrina = $med->stock_vitrina;
                        $primerLote = $med->lotes->first();
                        $pctSaludCard = ($selectedConvenio && $selectedConvenio->esta_vigente)
                            ? $selectedConvenio->obtenerPorcentajeParaMedicamento($med)
                            : 0.0;
                        $pctAfiliadoCard = ($convenioAfiliacion && $convenioAfiliacion->esta_vigente)
                            ? $convenioAfiliacion->obtenerPorcentajeParaMedicamento($med)
                            : 0.0;
                        $pctCat = $tieneConvenioActivo
                            ? (!empty($esAfiliadoFarmacia) ? max($pctSaludCard, $pctAfiliadoCard) : $pctSaludCard)
                            : 0.0;
                        $precioConDcto = $pctCat > 0 ? round($med->precio_unitario * (1 - ($pctCat / 100)), 0) : $med->precio_unitario;
                        $precioAfiliadoCard = $pctAfiliadoCard > 0 ? round($med->precio_unitario * (1 - ($pctAfiliadoCard / 100)), 0) : $med->precio_unitario;
                        $esRestringido = $med->tipo_controlado || $med->requiere_receta;
                    @endphp
                    <div class="catalog-card p-3.5 rounded-xl border {{ $esRestringido ? 'border-red-200 bg-red-50/15' : ($pctAfiliadoCard > 0 && !$tieneConvenioActivo ? 'border-amber-200/90 bg-amber-50/10 hover:border-amber-400' : 'border-slate-200 bg-slate-50/40 hover:border-blue-300') }} flex flex-col justify-between gap-3 transition"
                         data-nombre="{{ mb_strtolower($med->nombre_comercial) }}"
                         data-principio="{{ mb_strtolower($med->principio_activo) }}"
                         data-lab="{{ mb_strtolower($med->laboratorio) }}"
                         data-categoria="{{ $med->categoria }}"
                         data-ean="{{ $med->codigo_barras }}"
                         data-cubierto="{{ $pctCat > 0 ? '1' : '0' }}"
                         data-afiliado="{{ $pctAfiliadoCard > 0 ? '1' : '0' }}">

                        <div class="flex items-start justify-between gap-2">
                            <div class="shrink-0 flex flex-col items-center gap-1">
                                @if($foto = $med->imagen_catalogo)
                                    <a href="{{ $foto }}" target="_blank" rel="noopener" class="shrink-0 rounded-lg"
                                       aria-label="Ampliar foto de {{ $med->nombre_comercial }}">
                                        <img src="{{ $foto }}" alt="" width="68" height="68" loading="lazy" decoding="async"
                                             class="w-[68px] h-[68px] rounded-lg border border-slate-200 bg-white object-contain">
                                    </a>
                                    @if(str_contains($foto, '-referencial.webp?'))
                                        <small class="max-w-[68px] text-center text-[10px] leading-tight text-slate-600">Envase referencial</small>
                                    @endif
                                @else
                                    <span class="flex h-[68px] w-[68px] shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-[10px] text-slate-500">Sin foto</span>
                                @endif
                                @if(auth()->user()?->role === 'administrador')
                                    <button type="button"
                                            onclick="openPosImageModal({{ json_encode([
                                                'nombre_comercial' => $med->nombre_comercial,
                                                'codigo_barras' => $med->codigo_barras,
                                                'imagen_url' => $foto,
                                                'action_url' => route('inventario.medications.update_image', $med->id_medicamento),
                                            ]) }})"
                                            class="text-[10px] font-bold text-[#1E40AF] hover:underline">
                                        Cambiar foto
                                    </button>
                                @endif
                            </div>
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="font-bold text-xs text-slate-900">{{ $med->nombre_comercial }}</span>
                                    @if($esRestringido)
                                        <span class="px-2 py-0.5 rounded-full text-[9px] font-bold bg-red-100 text-red-700 border border-red-200 whitespace-nowrap">
                                            🔒 Retenida
                                        </span>
                                    @elseif($med->es_medicamento)
                                        <span class="px-2 py-0.5 rounded-full text-[9px] font-semibold bg-emerald-100 text-emerald-700 whitespace-nowrap">
                                            Venta Libre
                                        </span>
                                    @endif

                                    @if($twoForOne && ! $med->es_medicamento)
                                        <span class="rounded bg-blue-100 px-1.5 py-0.5 text-[10px] font-bold text-blue-900">2x1 hoy</span>
                                    @endif

                                    @if($pctCat > 0)
                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200 whitespace-nowrap">
                                            🏷️ -{{ number_format($pctCat, 0) }}% activo
                                        </span>
                                    @elseif($pctAfiliadoCard > 0)
                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-100 text-amber-900 border border-amber-300 whitespace-nowrap"
                                              title="Producto con descuento para clientes afiliados a la farmacia">
                                            ⭐ Afiliado -{{ number_format($pctAfiliadoCard, 0) }}%
                                        </span>
                                    @elseif($tieneConvenioActivo)
                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-medium bg-slate-200 text-slate-600 whitespace-nowrap">
                                            Sin cobertura
                                        </span>
                                    @endif
                                </div>

                                <div class="text-[11px] text-slate-500 mt-0.5 truncate">
                                    {{ $med->principio_activo }} • <strong>{{ $med->laboratorio }}</strong>
                                </div>
                                <div class="text-[10px] text-slate-400 mt-0.5 flex items-center gap-2">
                                    <span class="font-mono-code">{{ $med->codigo_barras }}</span>
                                    <span>•</span>
                                    <span>{{ $med->categoria }}</span>
                                </div>
                            </div>

                            <!-- Precio -->
                            <div class="text-right shrink-0">
                                @if($pctCat > 0)
                                    <div class="text-[10px] font-mono-code text-slate-400 line-through">
                                        ${{ number_format($med->precio_unitario, 0, ',', '.') }}
                                    </div>
                                    <div class="font-mono-code font-extrabold text-sm text-emerald-700">
                                        ${{ number_format($precioConDcto, 0, ',', '.') }}
                                    </div>
                                @else
                                    <div class="font-mono-code font-extrabold text-sm text-slate-900">
                                        ${{ number_format($med->precio_unitario, 0, ',', '.') }}
                                    </div>
                                    @if($pctAfiliadoCard > 0)
                                        <div class="text-[10px] font-mono-code font-bold text-amber-800 mt-0.5 whitespace-nowrap">
                                            Socio: ${{ number_format($precioAfiliadoCard, 0, ',', '.') }}
                                        </div>
                                    @endif
                                @endif
                            </div>
                        </div>

                        <!-- Pie de Tarjeta: Stock Vitrina + Selector de Cantidad + Botón Agregar -->
                        <div class="pt-2.5 border-t border-slate-200/70 flex items-center justify-between gap-2">
                            <div class="text-[11px]">
                                @if($stockVitrina > 0 && $primerLote)
                                    <span class="text-emerald-700 font-bold">Vitrina: {{ $stockVitrina }} u.</span>
                                    <span class="text-slate-300 mx-1">|</span>
                                    <span class="font-mono-code text-[10px] text-slate-500">{{ $primerLote->lote_codigo }}</span>
                                @else
                                    <span class="text-red-600 font-bold text-[10px]">⚠️ Sin stock vitrina (Bod: {{ $med->stock_bodega }})</span>
                                @endif
                            </div>

                            @if($stockVitrina > 0)
                                <form data-pos-async="cart" action="{{ route('pos.add') }}" method="POST" class="flex items-center gap-1.5 shrink-0">
                                    @csrf
                                    <input type="hidden" name="id_medicamento" value="{{ $med->id_medicamento }}">

                                    <!-- Selector de cantidad [- 1 +] -->
                                    <div class="inline-flex items-center rounded-lg border border-slate-300 bg-white overflow-hidden">
                                        <button type="button"
                                                onclick="stepInputQty(this, -1, {{ $stockVitrina }})"
                                                class="px-2 py-1 text-slate-600 hover:bg-slate-100 font-bold text-xs leading-none">
                                            &minus;
                                        </button>
                                        <input type="number"
                                               name="cantidad"
                                               value="1"
                                               min="1"
                                               max="{{ $stockVitrina }}"
                                               class="w-10 text-center text-xs font-mono-code font-bold text-slate-900 py-1 border-x border-slate-200 outline-none">
                                        <button type="button"
                                                onclick="stepInputQty(this, 1, {{ $stockVitrina }})"
                                                class="px-2 py-1 text-slate-600 hover:bg-slate-100 font-bold text-xs leading-none">
                                            +
                                        </button>
                                    </div>

                                    <button type="submit"
                                            class="px-3 py-1.5 rounded-lg text-[11px] font-bold {{ $esRestringido ? 'bg-red-600 hover:bg-red-700 text-white' : 'bg-[#1E40AF] hover:bg-blue-800 text-white' }} shadow-sm transition whitespace-nowrap">
                                        + Agregar
                                    </button>
                                </form>
                            @else
                                <span class="px-2.5 py-1 rounded-lg bg-slate-200 text-slate-500 text-[10px] font-bold">
                                    Agotado en Vitrina
                                </span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <div id="catalog-empty-msg" class="{{ $medicamentos->isEmpty() ? '' : 'hidden' }} py-12 text-center text-slate-400 text-xs">
                No se encontraron productos con ese criterio.
            </div>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- COLUMNA DERECHA FIJA (5 cols): TICKET / CARRITO DE COMPRAS + COBRO        -->
    <!-- ========================================================================= -->
    <div id="pos-cart-column" class="xl:col-span-5 xl:sticky xl:top-16 space-y-4">

        <div class="bg-white rounded-2xl border border-slate-200 shadow-md overflow-hidden flex flex-col">

            <!-- Cabecera del Ticket / Carrito -->
            <div class="bg-[#0F172A] text-white px-5 py-3.5 flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-lg bg-[#1E40AF] flex items-center justify-center text-sm font-bold">🛒</span>
                    <div>
                        <h2 class="font-bold text-sm leading-tight">Carrito de Dispensación</h2>
                        <p class="text-[11px] text-slate-400">
                            {{ count($cartDetailed) }} producto(s) • {{ $totalUnidadesCarro }} unidad(es)
                        </p>
                    </div>
                </div>

                @if(!empty($cartDetailed))
                    <form data-pos-async="both" action="{{ route('pos.clear') }}" method="POST">
                        @csrf
                        <button type="submit"
                                class="px-2.5 py-1 rounded-lg bg-red-500/20 hover:bg-red-500/30 border border-red-400/30 text-red-200 text-[11px] font-semibold transition">
                            🗑️ Vaciar
                        </button>
                    </form>
                @endif
            </div>

            <!-- Campo Único de RUT en el Carrito (Vacío = Sin Convenio / Particular) -->
            <div class="p-4 bg-slate-50/90 border-b border-slate-200 space-y-2.5">
                <div class="flex items-center justify-between gap-2">
                    <label for="pos-cart-rut-input" class="text-[11px] font-bold uppercase tracking-wider text-slate-600">
                        🪪 RUT del Cliente (Convenio / Afiliación)
                    </label>
                    <span class="text-[10px] font-semibold text-slate-400">
                        Vacío = Sin convenio
                    </span>
                </div>

                <form id="pos-rut-form" data-pos-async="both" action="{{ route('pos.rut') }}" method="POST" class="flex items-center gap-1.5" autocomplete="off">
                    @csrf
                    <div class="relative flex-1">
                        <input type="text"
                               id="pos-cart-rut-input"
                               name="rut"
                               value="{{ $rutActivo }}"
                               maxlength="12"
                               placeholder="Dejar vacío (sin convenio) o ej: 17.456.820-0"
                               oninput="formatPosRutField(this)"
                               class="w-full px-3 py-2 pr-7 rounded-lg border border-slate-300 bg-white focus:border-[#1E40AF] focus:ring-2 focus:ring-blue-100 font-mono-code font-bold text-xs text-slate-900 outline-none">
                        @if($rutActivo !== '')
                            <button type="button"
                                    onclick="clearPosCartRut()"
                                    title="Limpiar RUT y volver a venta sin convenio"
                                    class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-red-600 font-bold text-xs">
                                ✕
                            </button>
                        @endif
                    </div>
                    <button type="submit"
                            class="px-3.5 py-2 rounded-lg bg-[#1E40AF] hover:bg-blue-800 text-white text-xs font-bold shrink-0 shadow-2xs transition">
                        Verificar
                    </button>
                </form>

                @if(!empty($selectedCustomer))
                    <!-- Estado: Cliente Afiliado a la Farmacia -->
                    <div class="p-2.5 rounded-xl bg-emerald-50/90 border border-emerald-200 flex items-center justify-between gap-2 text-xs">
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="px-1.5 py-0.5 rounded bg-emerald-700 text-white text-[9px] font-extrabold uppercase">✓ Afiliado</span>
                                <span class="font-bold text-slate-900 truncate">{{ $selectedCustomer->nombre_completo }}</span>
                            </div>
                            <div class="text-[11px] text-emerald-900 mt-0.5">
                                @if($selectedConvenio && $selectedConvenio->porcentaje_descuento > 0)
                                    Convenio: <strong>{{ $selectedConvenio->nombre_convenio }}</strong> (-{{ number_format($selectedConvenio->porcentaje_descuento, 0) }}%)
                                @else
                                    Descuentos de afiliado activos
                                @endif
                            </div>
                        </div>
                    </div>
                @elseif($rutActivo !== '')
                    <!-- Estado: RUT verificado en Switch Previsional (aún no afiliado a la farmacia) -->
                    <div class="p-2.5 rounded-xl {{ $selectedConvenio ? 'bg-blue-50/90 border-blue-200' : 'bg-white border-slate-200' }} border space-y-2 text-xs">
                        <div class="flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                @if($selectedConvenio && $selectedConvenio->porcentaje_descuento > 0)
                                    <div class="font-bold text-[#1E40AF]">
                                        🏥 {{ $selectedConvenio->nombre_convenio }} (-{{ number_format($selectedConvenio->porcentaje_descuento, 0) }}% aplicado)
                                    </div>
                                    <div class="text-[10px] text-slate-500">Convenio verificado por RUT • No afiliado aún al Club</div>
                                @else
                                    <div class="font-bold text-slate-700">Sin convenio previsional activo para {{ $rutActivo }}</div>
                                    <div class="text-[10px] text-slate-500">Se mantiene tarifa particular mientras no se afilie</div>
                                @endif
                            </div>
                        </div>

                        <details class="group border-t border-slate-200/80 pt-1.5">
                            <summary class="cursor-pointer list-none flex items-center justify-between text-[11px] font-bold text-amber-900 hover:text-[#1E40AF] select-none">
                                <span>
                                    ⭐ + Afiliar este RUT a la farmacia
                                    @if($ahorroPotencialAfiliado > 0)
                                        (ahorraría ${{ number_format($ahorroPotencialAfiliado, 0, ',', '.') }} hoy)
                                    @endif
                                </span>
                                <span class="text-[10px] group-open:rotate-180 transition">&#9662;</span>
                            </summary>
                            <form data-pos-async="both" action="{{ route('pos.enroll') }}" method="POST" class="mt-2 space-y-2">
                                @csrf
                                <input type="hidden" name="rut" value="{{ $rutActivo }}">
                                @if($selectedConvenio)
                                    <input type="hidden" name="id_convenio" value="{{ $selectedConvenio->id_convenio }}">
                                @endif
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                                    <input type="text" name="nombre_completo" required minlength="3" maxlength="80"
                                           placeholder="Nombre completo *"
                                           class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs">
                                    <input type="email" name="email" maxlength="254"
                                           placeholder="Email ofertas (opcional)"
                                           class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs">
                                </div>
                                <label class="flex items-center gap-1.5 text-[10px] text-slate-600 cursor-pointer">
                                    <input type="checkbox" name="acepta_ofertas" value="1" class="rounded border-slate-300 text-[#1E40AF]">
                                    <span>Acepta recibir promociones y descuentos (Opt-in Ley 19.628)</span>
                                </label>
                                <button type="submit" class="w-full py-1.5 px-3 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold text-[11px] transition">
                                    Guardar afiliación y aplicar descuentos
                                </button>
                            </form>
                        </details>
                    </div>
                @elseif($ahorroPotencialAfiliado > 0)
                    <!-- Estado: Sin convenio (RUT vacío), pero hay productos en el carro con descuento de afiliado -->
                    <div class="p-2.5 rounded-xl bg-amber-50/90 border border-amber-300 text-xs space-y-1.5">
                        <div class="text-amber-950 leading-snug">
                            <strong>⭐ Descuento Afiliado disponible:</strong>
                            {{ $itemsConDctoAfiliadoCount }} producto(s) del carro tienen rebaja de socio.
                            Si el cliente desea afiliarse ahorra <strong class="font-mono-code text-emerald-800">${{ number_format($ahorroPotencialAfiliado, 0, ',', '.') }}</strong> en esta compra.
                        </div>
                        <details class="group pt-0.5">
                            <summary class="cursor-pointer list-none inline-flex items-center gap-1 text-[11px] font-extrabold text-[#1E40AF] hover:underline select-none">
                                <span>+ Inscribir cliente ahora</span>
                                <span class="text-[10px] group-open:rotate-180 transition">&#9662;</span>
                            </summary>
                            <form data-pos-async="both" action="{{ route('pos.enroll') }}" method="POST" class="mt-2 space-y-2">
                                @csrf
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                                    <input type="text" name="rut" required minlength="8" maxlength="12"
                                           placeholder="RUT (ej: 17.456.820-0) *"
                                           oninput="formatPosRutField(this)"
                                           class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white font-mono-code font-bold text-xs">
                                    <input type="text" name="nombre_completo" required minlength="3" maxlength="80"
                                           placeholder="Nombre completo *"
                                           class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs">
                                </div>
                                <input type="email" name="email" maxlength="254"
                                       placeholder="Email para ofertas (opcional)"
                                       class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs">
                                <label class="flex items-center gap-1.5 text-[10px] text-slate-700 cursor-pointer">
                                    <input type="checkbox" name="acepta_ofertas" value="1" class="rounded border-slate-300 text-[#1E40AF]">
                                    <span>Autoriza recibir ofertas por correo (Opt-in Ley 19.628)</span>
                                </label>
                                <button type="submit" class="w-full py-1.5 px-3 rounded-lg bg-[#1E40AF] hover:bg-blue-800 text-white font-bold text-[11px] transition">
                                    Afiliar y aplicar ahorro de ${{ number_format($ahorroPotencialAfiliado, 0, ',', '.') }}
                                </button>
                            </form>
                        </details>
                    </div>
                @endif
            </div>

            <!-- Alerta de Bloqueo Sanitario ISP si hay Receta Retenida en el carrito -->
            @if($hasControlledItems && !$allControlledAuthorized)
                <div class="mx-4 mt-3 p-3 rounded-xl bg-red-50 border-2 border-[#EF4444] space-y-2">
                    <div class="flex items-start gap-2.5">
                        <span class="w-6 h-6 rounded-md bg-[#EF4444] text-white flex items-center justify-center text-xs font-bold shrink-0">🔒</span>
                        <div>
                            <h3 class="text-[11px] font-extrabold uppercase text-red-900">
                                Venta Restringida — Requiere Receta Retenida
                            </h3>
                            <p class="text-[11px] text-red-700 leading-snug">
                                El carrito incluye medicamentos controlados. Autorice con PIN del Químico Farmacéutico para habilitar el cobro.
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 pt-1">
                        <button type="button" onclick="document.getElementById('modal-qf-pin').classList.remove('hidden')"
                                class="flex-1 py-1.5 px-3 rounded-lg bg-[#EF4444] hover:bg-red-700 text-white text-[11px] font-bold shadow-sm transition">
                            🔑 Autorizar en Caja (PIN Q.F.)
                        </button>
                        <button type="button" onclick="document.getElementById('modal-cola-isp').classList.remove('hidden')"
                                class="py-1.5 px-2.5 rounded-lg bg-white border border-red-300 hover:bg-red-100 text-red-800 text-[11px] font-semibold transition">
                            📤 Enviar a Q.F.
                        </button>
                    </div>
                </div>
            @endif

            <!-- Lista de Ítems del Carrito (con edición directa de cantidad) -->
            <div id="pos-cart-items-scroll" class="divide-y divide-slate-100 max-h-[380px] overflow-y-auto">
                @forelse($cartDetailed as $item)
                    @php
                        /** @var \App\Models\Medication $med */
                        $med = $item['medicamento'];
                        /** @var \App\Models\Batch|null $lote */
                        $lote = $item['lote_fefo'];
                        $precioLinea = $liquidacion['por_medicamento'][$med->id_medicamento];
                        $cubierto = $precioLinea['cubierto'];
                        $pctLinea = $precioLinea['porcentaje'];
                        $dctoLinea = $precioLinea['descuento'];
                        $promoLinea = $precioLinea['descuento_promocion'];
                        $copagoLinea = $precioLinea['total_copago'];
                        $maxStockItem = max($item['cantidad'], $med->stock_vitrina);
                    @endphp
                    <div class="p-3.5 hover:bg-slate-50/80 transition space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="font-bold text-xs text-slate-900 flex items-center gap-1.5 flex-wrap">
                                    <span>{{ $med->nombre_comercial }}</span>
                                    @if($item['es_controlado'])
                                        @if($item['autorizacion_isp'])
                                            <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-emerald-100 text-emerald-800">
                                                ✓ Visado ({{ $item['autorizacion_isp']->folio_receta }})
                                            </span>
                                        @else
                                            <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-red-100 text-[#EF4444]">
                                                🔒 Receta Retenida
                                            </span>
                                        @endif
                                    @endif
                                </div>
                                <div class="text-[11px] text-slate-400 flex items-center gap-1.5 mt-0.5">
                                    <span>{{ $med->laboratorio }}</span>
                                    @if($lote)
                                        <span>•</span>
                                        <span class="font-mono-code text-[10px] text-blue-700 bg-blue-50 px-1.5 py-0.2 rounded border border-blue-200">
                                            {{ $lote->lote_codigo }}
                                        </span>
                                    @endif
                                </div>
                                @if($promoLinea > 0)
                                    <p class="mt-1 text-[11px] font-bold text-blue-800">2x1 aplicado · Ahorra ${{ number_format($promoLinea, 0, ',', '.') }}</p>
                                @endif
                                @if(($precioLinea['descuento_convenio'] ?? 0) > 0)
                                    <div class="mt-1">
                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">
                                            ✓ -{{ number_format($pctLinea, 0) }}% {{ $precioLinea['origen_descuento'] ?? 'Convenio' }} (Ahorra ${{ number_format($precioLinea['descuento_convenio'], 0, ',', '.') }})
                                        </span>
                                    </div>
                                @elseif(($precioLinea['ahorro_potencial_afiliado'] ?? 0) > 0)
                                    <div class="mt-1">
                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-amber-50 text-amber-900 border border-amber-200 text-[10px] font-semibold">
                                            ⭐ Afiliado -{{ number_format($precioLinea['pct_afiliado'], 0) }}% &rarr; ${{ number_format($precioLinea['copago_afiliado'], 0, ',', '.') }} (ahorra ${{ number_format($precioLinea['ahorro_potencial_afiliado'], 0, ',', '.') }})
                                        </span>
                                    </div>
                                @elseif($tieneConvenioActivo && $med->es_medicamento)
                                    <div class="mt-1">
                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-slate-100 text-slate-500 text-[10px]">
                                            Sin cobertura en convenio actual
                                        </span>
                                    </div>
                                @endif
                            </div>

                            <!-- Botón eliminar ítem -->
                            <form data-pos-async="cart" action="{{ route('pos.remove', $med->id_medicamento) }}" method="POST">
                                @csrf
                                @method('DELETE')
                                <button type="submit"
                                        title="Quitar del carrito"
                                        class="text-slate-400 hover:text-red-600 text-xs font-bold p-1">
                                    ✕
                                </button>
                            </form>
                        </div>

                        <!-- Control de Cantidad en vivo + Subtotal Línea -->
                        <div class="flex items-center justify-between pt-1">
                            <form data-pos-async="cart" action="{{ route('pos.update_qty', $med->id_medicamento) }}" method="POST" class="flex items-center gap-1.5">
                                @csrf
                                @method('PATCH')
                                <span class="text-[11px] text-slate-500">Cant.:</span>
                                <div class="inline-flex items-center rounded-lg border border-slate-300 bg-white overflow-hidden">
                                    <button type="button"
                                            onclick="changeCartItemQty(this, -1, {{ $maxStockItem }})"
                                            class="px-2 py-1 text-slate-600 hover:bg-slate-100 font-bold text-xs leading-none">
                                        &minus;
                                    </button>
                                    <input type="number"
                                           name="cantidad"
                                           value="{{ $item['cantidad'] }}"
                                           min="1"
                                           max="{{ $maxStockItem }}"
                                           onchange="this.form.requestSubmit()"
                                           class="w-11 text-center text-xs font-mono-code font-bold text-slate-900 py-1 border-x border-slate-200 outline-none">
                                    <button type="button"
                                            onclick="changeCartItemQty(this, 1, {{ $maxStockItem }})"
                                            class="px-2 py-1 text-slate-600 hover:bg-slate-100 font-bold text-xs leading-none">
                                        +
                                    </button>
                                </div>
                                <span class="text-[10px] text-slate-400 font-mono-code">
                                    x ${{ number_format($item['precio_unitario'], 0, ',', '.') }}
                                </span>
                            </form>

                            <div class="text-right font-mono-code">
                                @if($dctoLinea > 0)
                                    <span class="text-[10px] text-slate-400 line-through mr-1">
                                        ${{ number_format($precioLinea['subtotal_bruto'], 0, ',', '.') }}
                                    </span>
                                @endif
                                <span class="font-extrabold text-xs text-slate-900">
                                    ${{ number_format($copagoLinea, 0, ',', '.') }}
                                </span>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="py-12 px-6 text-center">
                        <div class="text-3xl mb-2 text-slate-300">🛒</div>
                        <p class="text-xs font-bold text-slate-500">El carrito de compras está vacío</p>
                        <p class="text-[11px] text-slate-400 mt-0.5">
                            Usa el buscador predictivo o selecciona la cantidad en el catálogo izquierdo.
                        </p>
                    </div>
                @endforelse
            </div>

            <!-- Desglose de Cobro y Botón de Pago -->
            <div class="p-5 bg-slate-50 border-t border-slate-200 space-y-3">
                <div class="space-y-1.5 text-xs border-b border-slate-200 pb-3">
                    <div class="flex justify-between text-slate-600">
                        <span>Subtotal Bruto ({{ $totalUnidadesCarro }} u.)</span>
                        <span class="font-mono-code font-semibold">${{ number_format($liquidacion['subtotal'], 0, ',', '.') }}</span>
                    </div>

                    @php $descuentoConvenio = $liquidacion['descuento_total'] - $liquidacion['descuento_promocion']; @endphp
                    @if($descuentoConvenio > 0)
                        <div class="flex justify-between text-emerald-700 font-bold">
                            <span>Bonificación {{ $selectedConvenio?->nombre_convenio ?? ($convenioAfiliacion?->nombre_convenio ?? 'Afiliado') }}</span>
                            <span class="font-mono-code">-${{ number_format($descuentoConvenio, 0, ',', '.') }}</span>
                        </div>
                    @endif
                    @if($liquidacion['descuento_promocion'] > 0)
                        <div class="flex justify-between text-blue-800 font-bold">
                            <span>Promoción 2x1 en belleza</span>
                            <span class="font-mono-code">-${{ number_format($liquidacion['descuento_promocion'], 0, ',', '.') }}</span>
                        </div>
                    @endif

                    <div class="flex justify-between text-slate-400 text-[11px]">
                        <span>IVA Débito Fiscal (19% incluido)</span>
                        <span class="font-mono-code">${{ number_format($liquidacion['iva'], 0, ',', '.') }}</span>
                    </div>
                </div>

                <div class="flex items-center justify-between py-1">
                    <span class="text-sm font-extrabold text-slate-900">TOTAL A PAGAR</span>
                    <span class="text-2xl font-extrabold font-mono-code text-[#1E40AF]">
                        ${{ number_format($liquidacion['total'], 0, ',', '.') }}
                    </span>
                </div>

                @if(empty($cartDetailed))
                    <button type="button" disabled
                            class="w-full py-3 px-4 rounded-xl bg-slate-200 text-slate-400 font-bold text-xs cursor-not-allowed">
                        Cobrar y emitir comprobante
                    </button>
                @elseif($hasControlledItems && !$allControlledAuthorized)
                    <button type="button" onclick="document.getElementById('modal-qf-pin').classList.remove('hidden')"
                            class="w-full py-3 px-4 rounded-xl bg-[#EF4444] hover:bg-red-700 text-white font-bold text-xs shadow-sm transition">
                        🛡️ Autorizar Receta con PIN Q.F. y Cobrar
                    </button>
                @else
                    <form action="{{ route('pos.checkout') }}" method="POST" class="space-y-3">
                        @csrf
                        @include('pos.checkout-document')
                        <button type="submit"
                                class="w-full py-3 px-4 rounded-xl bg-[#10B981] hover:bg-emerald-700 text-white font-bold text-xs shadow-md transition">
                            Cobrar y emitir comprobante
                        </button>
                    </form>
                @endif
            </div>
        </div>

        <!-- Comprobante de Boleta Emitida -->
        @if(session('boleta_emitida'))
            @php /** @var \App\Models\Sale $boleta */ $boleta = session('boleta_emitida'); @endphp
            <div class="bg-emerald-50/90 rounded-xl border border-emerald-300 p-4 shadow-sm text-xs space-y-2">
                <div class="flex items-center justify-between border-b border-emerald-200 pb-2">
                    <span class="font-extrabold text-emerald-900">{{ $boleta->nombre_documento }} {{ $boleta->folio_documento }}</span>
                    <span class="px-2 py-0.5 rounded bg-emerald-200 text-emerald-900 font-bold text-[10px]">EMITIDA</span>
                </div>
                <div class="text-[11px] text-emerald-800 space-y-1">
                    <div><strong>Vendedor:</strong> {{ $boleta->usuario?->nombre_completo }}</div>
                    <div><strong>Convenio:</strong> {{ $boleta->convenio?->nombre_convenio ?? 'Sin convenio' }}</div>
                    <div><strong>Descuento Aplicado:</strong> <span class="font-mono-code">-${{ number_format($boleta->descuento_total, 0, ',', '.') }}</span></div>
                    <div><strong>Total Pagado:</strong> <span class="font-mono-code font-bold">${{ number_format($boleta->total, 0, ',', '.') }}</span></div>
                </div>
                <a class="inline-block rounded-lg bg-emerald-800 px-3 py-2 font-bold text-white"
                   href="{{ $boleta->urlComprobante() }}">Ver e imprimir comprobante</a>
                <a class="inline-block px-2 py-2 font-bold text-blue-800 underline"
                   href="{{ URL::signedRoute('comprobantes.pdf', ['venta' => $boleta]) }}">Descargar PDF</a>
            </div>
        @endif
    </div>

</div>

<!-- Modal de Autorización Q.F. en Mostrador -->
@php
    $reopenQfPinModal = session('open_modal') === 'modal-qf-pin';
    $reopenColaIspModal = session('open_modal') === 'modal-cola-isp';
@endphp
<div id="modal-qf-pin" class="{{ $reopenQfPinModal ? '' : 'hidden' }} fixed inset-0 z-50 bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full max-h-[90vh] border-2 border-[#EF4444] shadow-2xl overflow-y-auto">
        <div class="bg-[#EF4444] text-white px-5 py-4 flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <span class="text-lg">🛡️</span>
                <div>
                    <h3 class="font-extrabold text-sm">Autorización Químico Farmacéutico</h3>
                    <p class="text-[11px] text-red-100">Validación de Receta Retenida — Registro ISP</p>
                </div>
            </div>
            <button type="button" onclick="document.getElementById('modal-qf-pin').classList.add('hidden')" class="text-white font-bold">✕</button>
        </div>

        <form action="{{ route('pos.checkout') }}" method="POST" class="p-5 space-y-3.5 text-xs">
            @csrf
            @if($reopenQfPinModal && session('error'))
                <div data-form-error-banner="1" class="p-3 rounded-xl bg-red-50 border border-red-300 text-red-800 text-xs font-bold flex items-center gap-2">
                    <span>🚨</span>
                    <span>{{ session('error') }}</span>
                </div>
            @endif
            <div>
                <label class="block font-bold text-slate-700 mb-1">Químico Farmacéutico Autorizador</label>
                <select name="autorizacion_isp[qf_user_id]" class="w-full px-3 py-2 rounded-lg border border-slate-300">
                    @foreach($qfUsers as $qf)
                        <option value="{{ $qf->id_usuario }}" {{ (int) old('autorizacion_isp.qf_user_id') === $qf->id_usuario ? 'selected' : '' }}>{{ $qf->nombre_completo }} ({{ $qf->rut }})</option>
                    @endforeach
                </select>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">RUN del Paciente</label>
                    <input type="text" name="autorizacion_isp[rut_paciente]" data-rut-input value="{{ old('autorizacion_isp.rut_paciente', '99.999.999-9') }}" required
                           minlength="11" maxlength="12"
                           placeholder="Ej: 99.999.999-9"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300 font-mono-code">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">RUN del Médico Prescriptor</label>
                    <input type="text" name="autorizacion_isp[rut_medico]" data-rut-input value="{{ old('autorizacion_isp.rut_medico', '9.876.543-2') }}" required
                           minlength="11" maxlength="12"
                           placeholder="Ej: 9.876.543-2"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300 font-mono-code">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Folio Receta Retenida</label>
                    <input type="text" name="autorizacion_isp[folio_receta]" value="{{ old('autorizacion_isp.folio_receta', 'REC-2026-' . rand(8850, 9999)) }}" required
                           minlength="4" maxlength="25"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300 font-mono-code">
                </div>
                <div>
                    <label class="block font-bold text-[#EF4444] mb-1">PIN de Autorización Q.F.</label>
                    <input type="password" name="autorizacion_isp[pin_qf]" required
                           minlength="4" maxlength="6"
                           inputmode="numeric"
                           autocomplete="off"
                           placeholder="••••"
                           oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 6)"
                           class="w-full px-3 py-2 rounded-lg border-2 border-red-300 bg-red-50/40 font-mono-code font-bold text-center">
                </div>
            </div>

            @include('pos.checkout-document')

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-qf-pin').classList.add('hidden')"
                        class="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 font-semibold">
                    Cancelar
                </button>
                <button type="submit" class="px-4 py-2 rounded-lg bg-[#EF4444] hover:bg-red-700 text-white font-bold shadow-md">
                    Autorizar y emitir comprobante
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal para Enviar a la Bandeja del Q.F. -->
<div id="modal-cola-isp" class="{{ $reopenColaIspModal ? '' : 'hidden' }} fixed inset-0 z-50 bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full border border-slate-200 shadow-2xl overflow-hidden">
        <div class="bg-[#0F172A] text-white px-5 py-4 flex items-center justify-between">
            <h3 class="font-bold text-sm">📤 Enviar Receta a Bandeja del Químico Farmacéutico</h3>
            <button type="button" onclick="document.getElementById('modal-cola-isp').classList.add('hidden')" class="text-slate-400 hover:text-white">✕</button>
        </div>

        <form action="{{ route('pos.request_isp') }}" method="POST" class="p-5 space-y-3.5 text-xs">
            @csrf
            @if($reopenColaIspModal && (session('error') || $errors->any()))
                <div data-form-error-banner="1" class="p-3 rounded-xl bg-red-50 border border-red-300 text-red-800 text-xs font-bold flex items-center gap-2">
                    <span>🚨</span>
                    <span>{{ session('error') ?: $errors->first() }}</span>
                </div>
            @endif
            <div>
                <label class="block font-bold text-slate-700 mb-1">Medicamento Controlado en Carro</label>
                <select name="id_medicamento" class="w-full px-3 py-2 rounded-lg border border-slate-300">
                    @foreach($cartDetailed as $item)
                        @if($item['es_controlado'])
                            <option value="{{ $item['medicamento']->id_medicamento }}">
                                {{ $item['medicamento']->nombre_comercial }} (Cant: {{ $item['cantidad'] }})
                            </option>
                        @endif
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Folio Receta Retenida</label>
                <input type="text" name="folio_receta" value="{{ $reopenColaIspModal ? old('folio_receta') : 'REC-2026-' . rand(8850, 9999) }}" required
                       minlength="4" maxlength="25"
                       class="w-full px-3 py-2 rounded-lg border border-slate-300 font-mono-code">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">RUN del Paciente</label>
                    <input type="text" name="rut_paciente" data-rut-input value="{{ $reopenColaIspModal ? old('rut_paciente') : '99.999.999-9' }}" required
                           minlength="11" maxlength="12"
                           placeholder="Ej: 99.999.999-9"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300 font-mono-code">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">RUN del Médico</label>
                    <input type="text" name="rut_medico" data-rut-input value="{{ $reopenColaIspModal ? old('rut_medico') : '9.876.543-2' }}" required
                           minlength="11" maxlength="12"
                           placeholder="Ej: 9.876.543-2"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300 font-mono-code">
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-cola-isp').classList.add('hidden')"
                        class="px-4 py-2 rounded-lg border border-slate-300 text-slate-600">Cancelar</button>
                <button type="submit" class="px-4 py-2 rounded-lg bg-[#1E40AF] text-white font-bold">
                    Enviar a Bandeja Q.F.
                </button>
            </div>
        </form>
    </div>
</div>

<script id="pos-catalog-json" type="application/json">@json($catalogoAutocompletado ?? [])</script>
<script>
    let POS_CATALOG = JSON.parse(document.getElementById('pos-catalog-json')?.textContent || '[]');
    const POS_ADD_URL = "{{ route('pos.add') }}";
    const CSRF_TOKEN = "{{ csrf_token() }}";
    window.syncPosCatalogData = function(nextCatalog) {
        if (Array.isArray(nextCatalog)) {
            POS_CATALOG = nextCatalog;
        }
    };

    // Incrementar/disminuir cantidad en las tarjetas del catálogo
    function stepInputQty(btn, delta, maxStock) {
        const input = btn.parentElement.querySelector('input[name="cantidad"]');
        if (!input) return;
        let next = parseInt(input.value || '1', 10) + delta;
        if (next < 1) next = 1;
        if (next > maxStock) next = maxStock;
        input.value = next;
    }

    // Cambiar cantidad directamente en un ítem del carrito y enviar actualización sin recargar
    function changeCartItemQty(btn, delta, maxStock) {
        const form = btn.closest('form');
        const input = form.querySelector('input[name="cantidad"]');
        if (!input) return;
        let next = parseInt(input.value || '1', 10) + delta;
        if (next < 1) next = 1;
        if (next > maxStock) next = maxStock;
        input.value = next;
        form.requestSubmit();
    }

    // Normalizar texto sin tildes para búsqueda predictiva
    function normStr(str) {
        return String(str || '')
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '');
    }

    function fmtClpJs(n) {
        return '$' + Math.round(Number(n || 0)).toLocaleString('es-CL');
    }

    function escapePosHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    // Filtrar tarjetas del catálogo en la página y mostrar sugerencias que empiezan con esas letras
    function filterCatalogInPage() {
        const searchInput = document.getElementById('pos-search-input');
        const clearBtn = document.getElementById('btn-clear-search');
        const catSelect = document.getElementById('pos-category-select');
        const onlyCovCheck = document.getElementById('pos-only-covered');
        const onlyAffCheck = document.getElementById('pos-only-affiliated');
        const rawQuery = (searchInput ? searchInput.value : '').trim();
        const q = normStr(rawQuery);
        const cat = catSelect ? catSelect.value : '';
        const onlyCovered = onlyCovCheck ? onlyCovCheck.checked : false;
        const onlyAffiliated = onlyAffCheck ? onlyAffCheck.checked : false;

        if (clearBtn) {
            clearBtn.classList.toggle('hidden', rawQuery === '');
        }

        let visibleCount = 0;
        document.querySelectorAll('.catalog-card').forEach(card => {
            const nombre = normStr(card.getAttribute('data-nombre'));
            const principio = normStr(card.getAttribute('data-principio'));
            const lab = normStr(card.getAttribute('data-lab'));
            const ean = normStr(card.getAttribute('data-ean'));
            const cardCat = card.getAttribute('data-categoria') || '';
            const cardCubierto = card.getAttribute('data-cubierto') === '1';
            const cardAfiliado = card.getAttribute('data-afiliado') === '1';

            const matchQ = !q || nombre.includes(q) || principio.includes(q) || lab.includes(q) || ean.includes(q) || normStr(cardCat).includes(q);
            const matchCat = !cat || cardCat === cat;
            const matchCov = !onlyCovered || cardCubierto;
            const matchAff = !onlyAffiliated || cardAfiliado;

            if (matchQ && matchCat && matchCov && matchAff) {
                card.classList.remove('hidden');
                visibleCount++;
            } else {
                card.classList.add('hidden');
            }
        });

        const counterEl = document.getElementById('catalog-visible-counter');
        if (counterEl) {
            counterEl.textContent = `Mostrando ${visibleCount} productos`;
        }
        const emptyEl = document.getElementById('catalog-empty-msg');
        if (emptyEl) {
            emptyEl.classList.toggle('hidden', visibleCount > 0);
        }

        renderAutocompleteSuggestions(rawQuery, q);
    }

    function submitCatalogFilters() {
        const form = document.getElementById('pos-catalog-filters');
        form.elements.q.value = document.getElementById('pos-search-input').value.trim();
        form.requestSubmit();
    }

    function renderAutocompleteSuggestions(rawQuery, q) {
        const dropdown = document.getElementById('autocomplete-dropdown');
        const resultsBox = document.getElementById('autocomplete-results');
        const headerText = document.getElementById('autocomplete-header-text');
        if (!dropdown || !resultsBox) return;

        if (!q || q.length < 1) {
            dropdown.classList.add('hidden');
            return;
        }

        // Prioridad 1: Medicamentos cuyo nombre comercial o principio activo COMIENZA con las letras escritas
        const startsWithMatches = [];
        // Prioridad 2: Medicamentos que contienen las letras en cualquier parte o por código EAN
        const containsMatches = [];

        POS_CATALOG.forEach(item => {
            const nNombre = normStr(item.nombre_comercial);
            const nPrincipio = normStr(item.principio_activo);
            const nEan = normStr(item.codigo_barras);

            if (nNombre.startsWith(q) || nPrincipio.startsWith(q)) {
                startsWithMatches.push({ ...item, matchType: 'starts' });
            } else if (nNombre.includes(q) || nPrincipio.includes(q) || nEan.includes(q) || normStr(item.laboratorio).includes(q) || normStr(item.categoria).includes(q)) {
                containsMatches.push({ ...item, matchType: 'contains' });
            }
        });

        const combined = [...startsWithMatches, ...containsMatches].slice(0, 8);

        if (combined.length === 0) {
            headerText.textContent = `Sin coincidencias para "${rawQuery}"`;
            resultsBox.innerHTML = `<div class="p-4 text-center text-xs text-slate-400">No se encontraron medicamentos con ese nombre o principio activo.</div>`;
            dropdown.classList.remove('hidden');
            return;
        }

        headerText.textContent = startsWithMatches.length > 0
            ? `Sugerencias que comienzan con "${rawQuery}" (${combined.length})`
            : `Coincidencias para "${rawQuery}" (${combined.length})`;

        resultsBox.innerHTML = combined.map(m => {
            const safeId = parseInt(m.id_medicamento, 10) || 0;
            const safeStock = parseInt(m.stock_vitrina, 10) || 0;
            const safePct = parseInt(m.pct_convenio, 10) || 0;
            const safePctAfiliado = parseInt(m.pct_afiliado, 10) || 0;
            const safeNombre = escapePosHtml(m.nombre_comercial);
            const safePrincipio = escapePosHtml(m.principio_activo);
            const safeLab = escapePosHtml(m.laboratorio);

            const badgeReceta = m.es_controlado
                ? `<span class="px-1.5 py-0.5 rounded-full text-[9px] font-bold bg-red-100 text-red-700 border border-red-200">🔒 Retenida</span>`
                : `<span class="px-1.5 py-0.5 rounded-full text-[9px] font-semibold bg-emerald-100 text-emerald-700">Venta Libre</span>`;

            const badgeConvenio = safePct > 0
                ? `<span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-emerald-100 text-emerald-800">🏷️ -${safePct}% activo</span>`
                : (safePctAfiliado > 0
                    ? `<span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-100 text-amber-900 border border-amber-300">⭐ Afiliado -${safePctAfiliado}%</span>`
                    : '');

            const precioHtml = safePct > 0
                ? `<div class="text-[10px] font-mono-code text-slate-400 line-through">${fmtClpJs(m.precio_unitario)}</div>
                   <div class="font-mono-code font-extrabold text-xs text-emerald-700">${fmtClpJs(m.precio_con_descuento)}</div>`
                : `<div class="font-mono-code font-extrabold text-xs text-slate-900">${fmtClpJs(m.precio_unitario)}</div>`
                  + (safePctAfiliado > 0 ? `<div class="text-[10px] font-mono-code font-bold text-amber-800">Socio: ${fmtClpJs(m.precio_afiliado)}</div>` : '');

            const actionHtml = safeStock > 0
                ? `<form data-pos-async="cart" action="${escapePosHtml(POS_ADD_URL)}" method="POST" class="flex items-center gap-1.5 shrink-0">
                       <input type="hidden" name="_token" value="${escapePosHtml(document.querySelector('meta[name=csrf-token]')?.content || CSRF_TOKEN)}">
                       <input type="hidden" name="id_medicamento" value="${safeId}">
                       <input type="number" name="cantidad" value="1" min="1" max="${safeStock}"
                              title="Cantidad a agregar"
                              class="w-12 px-1.5 py-1 text-center text-xs font-mono-code font-bold rounded-lg border border-slate-300">
                       <button type="submit" class="px-2.5 py-1.5 rounded-lg ${m.es_controlado ? 'bg-red-600 hover:bg-red-700' : 'bg-[#1E40AF] hover:bg-blue-800'} text-white font-bold text-[11px] whitespace-nowrap">
                           + Agregar
                       </button>
                   </form>`
                : `<span class="px-2 py-1 rounded bg-slate-100 text-slate-400 text-[10px] font-bold">Sin stock vitrina</span>`;

            return `
                <div class="px-3.5 py-2.5 hover:bg-blue-50/50 flex items-center justify-between gap-3 transition">
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span class="font-bold text-xs text-slate-900">${safeNombre}</span>
                            ${badgeReceta}
                            ${badgeConvenio}
                        </div>
                        <div class="text-[11px] text-slate-500 truncate">
                            ${safePrincipio} • <strong>${safeLab}</strong> • <span class="text-emerald-700 font-semibold">Vitrina: ${safeStock} u.</span>
                        </div>
                    </div>
                    <div class="flex items-center gap-3 shrink-0">
                        <div class="text-right">${precioHtml}</div>
                        ${actionHtml}
                    </div>
                </div>
            `;
        }).join('');

        dropdown.classList.remove('hidden');
    }

    function clearLiveSearch() {
        const searchInput = document.getElementById('pos-search-input');
        if (searchInput) {
            searchInput.value = '';
            filterCatalogInPage();
            searchInput.focus();
        }
    }

    // =========================================================================
    // MOTOR DE LECTOR DE CÓDIGO DE BARRAS EAN-13 (MODO KEYBOARD WEDGE HID)
    // =========================================================================
    function playScannerBeep(mode) {
        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            const ctx = new AudioCtx();

            if (mode === 'controlled') {
                // Doble tono de alerta sanitaria para Receta Retenida ISP / Psicotrópico
                [580, 440].forEach((freq, idx) => {
                    const osc = ctx.createOscillator();
                    const gain = ctx.createGain();
                    osc.type = 'sawtooth';
                    osc.frequency.setValueAtTime(freq, ctx.currentTime + idx * 0.13);
                    gain.gain.setValueAtTime(0.14, ctx.currentTime + idx * 0.13);
                    gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + idx * 0.13 + 0.11);
                    osc.connect(gain);
                    gain.connect(ctx.destination);
                    osc.start(ctx.currentTime + idx * 0.13);
                    osc.stop(ctx.currentTime + idx * 0.13 + 0.11);
                });
            } else if (mode === 'error') {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'square';
                osc.frequency.setValueAtTime(220, ctx.currentTime);
                gain.gain.setValueAtTime(0.15, ctx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.25);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start();
                osc.stop(ctx.currentTime + 0.25);
            } else {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(1350, ctx.currentTime);
                gain.gain.setValueAtTime(0.18, ctx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.085);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start();
                osc.stop(ctx.currentTime + 0.085);
            }
        } catch (err) {}
    }

    function parseBarcodeToken(rawInput) {
        const clean = String(rawInput || '').trim();
        let qty = null;
        let term = clean;

        const multMatch = clean.match(/^(\d{1,3})\s*[\*xX]\s*(.+)$/);
        if (multMatch) {
            qty = Math.max(1, parseInt(multMatch[1], 10));
            term = multMatch[2].trim();
        }

        const nTerm = normStr(term);
        const med = POS_CATALOG.find(item =>
            String(item.codigo_barras).toLowerCase() === nTerm ||
            normStr(item.nombre_comercial) === nTerm
        ) || POS_CATALOG.find(item =>
            normStr(item.nombre_comercial).includes(nTerm)
        );

        return { qty, term, med };
    }

    function handleBarcodeFormSubmit(e) {
        const codeInput = document.getElementById('pos-barcode-input');
        const qtyInput = document.getElementById('pos-barcode-qty');
        if (!codeInput) return true;

        const rawVal = codeInput.value.trim();
        if (/^FNP-[0-9]{1,10}$/i.test(rawVal)) {
            e.preventDefault();
            window.location.assign(@json(route('comprobantes.index')) + '?folio=' + encodeURIComponent(rawVal));
            return false;
        }
        const parsed = parseBarcodeToken(rawVal);
        const finalQty = parsed.qty !== null ? parsed.qty : parseInt(qtyInput?.value || '1', 10);

        if (parsed.qty !== null && qtyInput) {
            qtyInput.value = finalQty;
        }

        if (!parsed.med) {
            playScannerBeep('error');
        } else if (parsed.med.es_controlado) {
            playScannerBeep('controlled');
        } else {
            playScannerBeep('ok');
        }

        return true;
    }

    function formatPosRutField(input) {
        const clean = String(input.value || '').replace(/[^0-9kK]/g, '').toUpperCase().slice(0, 9);
        if (clean.length <= 1) {
            input.value = clean;
            return;
        }
        const body = clean.slice(0, -1).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        const dv = clean.slice(-1);
        input.value = `${body}-${dv}`;
    }

    function clearPosCartRut() {
        const input = document.getElementById('pos-cart-rut-input');
        const form = document.getElementById('pos-rut-form');
        if (!input || !form) return;
        input.value = '';
        form.requestSubmit();
    }

    function bindPosInvoiceToggles(root = document) {
        root.querySelectorAll('[data-checkout-document]').forEach(section => {
            if (section.dataset.boundInvoiceToggle === '1') return;
            section.dataset.boundInvoiceToggle = '1';
            const selector = section.querySelector('select');
            const fields = section.querySelector('[data-invoice-fields]');
            if (!selector || !fields) return;
            function updateInvoiceFields() {
                const invoice = selector.value === 'FACTURA';
                fields.disabled = !invoice;
                fields.hidden = !invoice;
            }
            selector.addEventListener('change', updateInvoiceFields);
            window.addEventListener('pageshow', updateInvoiceFields);
            updateInvoiceFields();
        });
    }
    window.bindPosInvoiceToggles = bindPosInvoiceToggles;

    document.addEventListener('DOMContentLoaded', function() {
        bindPosInvoiceToggles(document);
        const searchInput = document.getElementById('pos-search-input');
        const wrapper = document.getElementById('search-autocomplete-wrapper');
        const dropdown = document.getElementById('autocomplete-dropdown');
        const barcodeInput = document.getElementById('pos-barcode-input');
        const barcodeForm = document.getElementById('pos-barcode-form');

        if (searchInput) {
            searchInput.addEventListener('input', filterCatalogInPage);
            searchInput.addEventListener('focus', function() {
                if (searchInput.value.trim().length > 0) {
                    filterCatalogInPage();
                }
            });
        }

        document.addEventListener('click', function(e) {
            if (wrapper && dropdown && !wrapper.contains(e.target)) {
                dropdown.classList.add('hidden');
            }
        });

        // Buffer Global para Pistola Lectora USB en modo Keyboard Wedge (ráfaga < 45ms + Enter) y atajos F2 / F3
        let wedgeBuffer = '';
        let lastKeyTime = 0;

        document.addEventListener('keydown', function(e) {
            // F2: Enfocar directamente el Lector de Código de Barras EAN
            if (e.key === 'F2') {
                e.preventDefault();
                if (barcodeInput) {
                    barcodeInput.focus();
                    barcodeInput.select();
                }
                return;
            }
            // F3: Enfocar directamente el Buscador Predictivo
            if (e.key === 'F3') {
                e.preventDefault();
                if (searchInput) {
                    searchInput.focus();
                    searchInput.select();
                }
                return;
            }

            const activeEl = document.activeElement;
            const isTypingInInput = activeEl && (activeEl.tagName === 'INPUT' || activeEl.tagName === 'TEXTAREA' || activeEl.tagName === 'SELECT');
            if (isTypingInInput) {
                return;
            }

            const now = Date.now();
            if (now - lastKeyTime > 80) {
                wedgeBuffer = '';
            }
            lastKeyTime = now;

            if (e.key === 'Enter' && wedgeBuffer.length >= 6) {
                e.preventDefault();
                const scannedCode = wedgeBuffer;
                wedgeBuffer = '';
                if (barcodeInput && barcodeForm) {
                    barcodeInput.value = scannedCode;
                    barcodeForm.requestSubmit();
                }
            } else if (e.key.length === 1 && !e.ctrlKey && !e.altKey && !e.metaKey) {
                wedgeBuffer += e.key;
            }
        });
    });
</script>

@if(auth()->user()?->role === 'administrador')
    <!-- Modal Exclusivo Administrador: Cambiar Fotografía de Producto desde POS -->
    <div id="modal-pos-cambiar-imagen" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full border border-slate-200 shadow-2xl overflow-hidden">
            <div class="bg-[#0F172A] text-white px-5 py-4 flex items-center justify-between">
                <div>
                    <h3 class="font-bold text-sm">Cambiar Fotografía del Producto</h3>
                    <p id="pos-img-subtitle" class="text-[11px] text-slate-300 truncate">Catálogo POS</p>
                </div>
                <button type="button" onclick="document.getElementById('modal-pos-cambiar-imagen').classList.add('hidden')" class="text-slate-400 hover:text-white font-bold">✕</button>
            </div>
            <form id="form-pos-cambiar-imagen" method="POST" enctype="multipart/form-data" class="p-5 space-y-4 text-xs">
                @csrf
                <div class="flex items-center gap-4 p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="h-20 w-20 rounded-xl border border-slate-200 bg-white flex items-center justify-center overflow-hidden shrink-0 shadow-2xs">
                        <img id="pos-img-preview" src="" alt="Vista previa" class="hidden h-full w-full object-contain">
                        <span id="pos-img-empty" class="text-[10px] text-slate-400 text-center px-1">Sin foto</span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div id="pos-img-nombre" class="font-bold text-slate-900 text-sm truncate">Producto</div>
                        <div id="pos-img-ean" class="text-[11px] font-mono-code text-slate-500 mt-0.5">EAN</div>
                        <p class="text-[11px] text-slate-500 mt-1">
                            Formatos soportados: <strong>JPG, PNG o WEBP</strong> (máx. 5 MB).
                        </p>
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1.5">Seleccionar Nueva Fotografía</label>
                    <input type="file"
                           id="pos-input-img-file"
                           name="imagen_producto"
                           accept=".webp,.png,.jpg,.jpeg,image/webp,image/png,image/jpeg"
                           onchange="previewPosSelectedImage(this)"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs text-slate-700 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-[#1E40AF] file:text-white hover:file:bg-blue-800 cursor-pointer">
                </div>

                <div id="pos-img-delete-wrapper" class="hidden pt-1">
                    <label class="inline-flex items-center gap-2 text-xs text-red-700 font-semibold cursor-pointer">
                        <input type="checkbox" id="pos-input-img-delete" name="eliminar_imagen" value="1" class="rounded border-slate-300 text-red-600">
                        <span>Eliminar la fotografía actual</span>
                    </label>
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button"
                            onclick="document.getElementById('modal-pos-cambiar-imagen').classList.add('hidden')"
                            class="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 font-semibold">
                        Cancelar
                    </button>
                    <button type="submit"
                            class="px-4 py-2 rounded-lg bg-[#1E40AF] hover:bg-blue-800 text-white font-bold shadow-sm transition">
                        Guardar Fotografía
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif

<script>
    function previewPosSelectedImage(fileInput) {
        const imgEl = document.getElementById('pos-img-preview');
        const emptyEl = document.getElementById('pos-img-empty');
        if (!fileInput || !fileInput.files || !fileInput.files[0] || !imgEl) return;

        const reader = new FileReader();
        reader.onload = function(e) {
            imgEl.src = e.target.result;
            imgEl.classList.remove('hidden');
            if (emptyEl) emptyEl.classList.add('hidden');
        };
        reader.readAsDataURL(fileInput.files[0]);
    }

    function openPosImageModal(prod) {
        const modal = document.getElementById('modal-pos-cambiar-imagen');
        const form = document.getElementById('form-pos-cambiar-imagen');
        if (!modal || !form) return;

        form.action = prod.action_url;
        document.getElementById('pos-img-nombre').textContent = prod.nombre_comercial || '';
        document.getElementById('pos-img-ean').textContent = 'EAN ' + (prod.codigo_barras || '');
        document.getElementById('pos-img-subtitle').textContent = prod.nombre_comercial || '';

        const fileInput = document.getElementById('pos-input-img-file');
        if (fileInput) fileInput.value = '';
        const delCheck = document.getElementById('pos-input-img-delete');
        if (delCheck) delCheck.checked = false;

        const imgEl = document.getElementById('pos-img-preview');
        const emptyEl = document.getElementById('pos-img-empty');
        const delWrapper = document.getElementById('pos-img-delete-wrapper');

        if (prod.imagen_url) {
            imgEl.src = prod.imagen_url;
            imgEl.classList.remove('hidden');
            if (emptyEl) emptyEl.classList.add('hidden');
            if (delWrapper) delWrapper.classList.remove('hidden');
        } else {
            imgEl.src = '';
            imgEl.classList.add('hidden');
            if (emptyEl) emptyEl.classList.remove('hidden');
            if (delWrapper) delWrapper.classList.add('hidden');
        }

        modal.classList.remove('hidden');
    }
</script>
@endsection
