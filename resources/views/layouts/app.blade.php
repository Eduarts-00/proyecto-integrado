<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'FarmaNet Pro — Sistema de Gestión Farmacéutica')</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        <script src="https://cdn.tailwindcss.com"></script>
    @endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/farmanet-feedback.css') }}">
    <script src="{{ asset('js/farmanet-feedback.js') }}" defer></script>
    <script src="{{ asset('js/farmanet-pin.js') }}" defer></script>
    <script src="{{ asset('js/farmanet-ux.js') }}" defer></script>
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #F8FAFC; color: #0F172A; }
        .font-mono-code { font-family: 'JetBrains Mono', monospace; }
        @keyframes pulse-fast {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.45; }
        }
        .animate-pulse-badge { animation: pulse-fast 1.6s infinite; }
        @keyframes shake-error {
            0%, 100% { transform: translateX(0); }
            20%, 60% { transform: translateX(-4px); }
            40%, 80% { transform: translateX(4px); }
        }
        .animate-shake { animation: shake-error 0.32s ease-in-out; }
        @media (min-width: 1024px) {
            #sidebar-menu {
                transition: width 0.22s cubic-bezier(0.2, 0.8, 0.2, 1), opacity 0.18s ease, border-width 0.2s ease;
            }
            #sidebar-menu > div {
                min-width: 16rem;
            }
            html.sidebar-is-collapsed #sidebar-menu {
                width: 0 !important;
                min-width: 0 !important;
                opacity: 0;
                overflow: hidden !important;
                border-right-width: 0 !important;
                pointer-events: none;
            }
            html:not(.sidebar-is-collapsed) .sidebar-collapsed-only {
                display: none;
            }
        }
    </style>
    <script>
        try {
            if (localStorage.getItem('farmanet:sidebar-collapsed') === '1') {
                document.documentElement.classList.add('sidebar-is-collapsed');
            }
        } catch {}
    </script>
</head>
<body class="min-h-screen flex flex-col lg:flex-row bg-[#F8FAFC] text-[#0F172A]">

    <!-- Barra Superior para Dispositivos Móviles -->
    <div class="lg:hidden bg-[#0F172A] text-white px-4 py-3 flex items-center justify-between border-b border-slate-800">
        <div class="flex items-center gap-2.5">
            <span class="w-8 h-8 rounded-lg bg-[#1E40AF] flex items-center justify-center font-bold text-sm">Rx</span>
            <div>
                <div class="font-bold text-sm leading-tight">FarmaNet Pro</div>
                <div class="text-[11px] text-slate-400">{{ $currentUser?->nombre_completo }} ({{ $currentUser?->role_label }})</div>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('perfil.index') }}" class="px-2.5 py-1.5 rounded-lg bg-slate-800 border border-slate-700 text-slate-200 text-xs font-semibold">
                👤 Mi Perfil
            </a>
            <form action="{{ route('logout') }}" method="POST">
                @csrf
                <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-red-500/20 border border-red-400/30 text-red-200 text-xs font-semibold">
                    ↪ Salir
                </button>
            </form>
            <button onclick="document.getElementById('sidebar-menu').classList.toggle('hidden')" class="p-2 rounded-lg bg-slate-800 text-slate-200 text-xs">
                ☰ Menú
            </button>
        </div>
    </div>

    <!-- Barra Lateral de Navegación (Menú Principal) -->
    <aside id="sidebar-menu" class="hidden lg:flex flex-col w-full lg:w-64 lg:sticky lg:top-0 lg:h-screen bg-[#0F172A] text-white shrink-0 justify-between border-r border-slate-800 overflow-y-auto">
        <div>
            <!-- Encabezado Institucional de Marca + Botón Ocultar Panel -->
            <div class="p-5 flex items-center justify-between gap-2 border-b border-slate-800/80">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-lg bg-[#1E40AF] flex items-center justify-center font-extrabold text-white shadow-inner shrink-0">
                        Rx
                    </div>
                    <div class="min-w-0">
                        <h1 class="font-bold text-sm tracking-tight text-white truncate">FarmaNet Pro</h1>
                        <p class="text-[11px] text-slate-400 truncate">Sistema de Farmacia</p>
                    </div>
                </div>
                <button type="button"
                        onclick="toggleDesktopSidebar()"
                        title="Esconder panel lateral (Alt + B)"
                        class="hidden lg:inline-flex items-center justify-center w-7 h-7 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white border border-slate-700 text-xs font-bold transition shrink-0">
                    «
                </button>
            </div>

            <!-- Perfil Activo (con acceso directo a Mi Perfil y Cerrar Sesión bien distribuidos) -->
            <div class="p-3.5 mx-3 my-3 rounded-xl bg-slate-800/60 border border-slate-700/60">
                <div class="flex items-center gap-3">
                    <a href="{{ route('perfil.index') }}"
                       title="Mi Perfil y Seguridad"
                       class="w-10 h-10 rounded-full bg-[#1E40AF] hover:bg-blue-700 flex items-center justify-center font-bold text-xs text-white uppercase shrink-0 transition shadow-inner">
                        {{ substr($currentUser?->nombre_completo ?? 'U', 0, 1) }}
                    </a>
                    <div class="overflow-hidden flex-1 min-w-0">
                        <a href="{{ route('perfil.index') }}" class="font-semibold text-xs text-white hover:text-blue-300 truncate block transition">
                            {{ $currentUser?->nombre_completo }}
                        </a>
                        <p class="text-[10px] text-slate-400 font-mono-code truncate">{{ $currentUser?->rut }}</p>
                        <span class="inline-block mt-1 text-[10px] font-semibold px-2 py-0.5 rounded-md border whitespace-nowrap {{ $badgeColors[$role] ?? 'bg-blue-600/30 text-blue-200' }}">
                            {{ $currentUser?->role_label }}
                        </span>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-slate-700/60 grid grid-cols-2 gap-2">
                    <a href="{{ route('perfil.index') }}"
                       title="Configuración de perfil y cambio de contraseña"
                       class="w-full py-1.5 px-2.5 rounded-lg text-[11px] font-semibold text-center whitespace-nowrap flex items-center justify-center gap-1 transition {{ request()->routeIs('perfil.*') ? 'bg-[#1E40AF] text-white border border-blue-400/40 shadow-2xs' : 'bg-slate-700/70 hover:bg-slate-700 text-slate-200 border border-slate-600' }}">
                        <span>Mi Perfil</span>
                    </a>
                    <form action="{{ route('logout') }}" method="POST" class="w-full">
                        @csrf
                        <button type="submit"
                                title="Cerrar sesión actual"
                                class="w-full py-1.5 px-2.5 rounded-lg bg-red-500/15 hover:bg-red-500/30 text-red-300 border border-red-500/30 text-[11px] font-semibold text-center whitespace-nowrap flex items-center justify-center gap-1 transition">
                            <span>↪ Salir</span>
                        </button>
                    </form>
                </div>
            </div>

            <!-- Navegación -->
            <div class="px-3 py-2">
                <p class="px-3 text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-2">Módulos</p>
                <nav class="space-y-1">
                    @if($role === 'administrador')
                        <a href="{{ route('dashboard.index') }}"
                           class="flex items-center justify-between px-3 py-2.5 rounded-lg text-xs font-medium transition {{ request()->routeIs('dashboard.*') ? 'bg-[#1E40AF] text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                            <span class="flex items-center gap-2.5">📊 Dashboard</span>
                        </a>
                    @endif

                    @if(in_array($role, ['vendedor', 'quimico_farmaceutico', 'administrador'], true))
                        <a href="{{ route('pos.index') }}"
                           class="flex items-center justify-between px-3 py-2.5 rounded-lg text-xs font-medium transition {{ request()->routeIs('pos.*') ? 'bg-[#1E40AF] text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                            <span class="flex items-center gap-2.5">🛒 Punto de Venta</span>
                        </a>
                        <a href="{{ route('comprobantes.index') }}"
                           class="flex items-center justify-between px-3 py-2.5 rounded-lg text-xs font-medium transition {{ request()->routeIs('comprobantes.*') ? 'bg-[#1E40AF] text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                            <span>🧾 Boletas y facturas</span>
                        </a>
                    @endif

                    @if(in_array($role, ['quimico_farmaceutico', 'administrador'], true))
                        <a href="{{ route('autorizaciones.index') }}"
                           class="flex items-center justify-between px-3 py-2.5 rounded-lg text-xs font-medium transition {{ request()->routeIs('autorizaciones.*') ? 'bg-[#1E40AF] text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                            <span class="flex items-center gap-2.5">🛡️ Autorización</span>
                            @if($pendingIspCount > 0)
                                <span class="px-1.5 py-0.5 text-[10px] font-bold rounded-full bg-[#EF4444] text-white animate-pulse-badge">
                                    {{ $pendingIspCount }}
                                </span>
                            @endif
                        </a>
                    @endif

                    @if(in_array($role, ['bodeguero', 'quimico_farmaceutico', 'vendedor', 'administrador'], true))
                        <a href="{{ route('inventario.index') }}"
                           class="flex items-center justify-between px-3 py-2.5 rounded-lg text-xs font-medium transition {{ request()->routeIs('inventario.*') ? 'bg-[#1E40AF] text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                            <span class="flex items-center gap-2.5">📦 Inventario</span>
                            @if($lowStockCountLayout > 0)
                                <span class="px-1.5 py-0.5 text-[10px] font-bold rounded-full bg-amber-500 text-slate-950 animate-pulse-badge"
                                      title="{{ $lowStockCountLayout }} medicamento(s) en alerta de control de stock">
                                    {{ $lowStockCountLayout }}
                                </span>
                            @endif
                        </a>
                    @endif

                    @if(in_array($role, ['vendedor', 'quimico_farmaceutico', 'administrador'], true))
                        <a href="{{ route('convenios.index') }}"
                           class="flex items-center justify-between px-3 py-2.5 rounded-lg text-xs font-medium transition {{ request()->routeIs('convenios.*') ? 'bg-[#1E40AF] text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                            <span class="flex items-center gap-2.5">🏥 Convenios</span>
                        </a>
                        <a href="{{ route('clientes.index') }}"
                           class="flex items-center justify-between px-3 py-2.5 rounded-lg text-xs font-medium transition {{ request()->routeIs('clientes.*') ? 'bg-[#1E40AF] text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                            <span class="flex items-center gap-2.5">🪪 Clientes y Club</span>
                        </a>
                    @endif

                    @if($role === 'administrador')
                        <a href="{{ route('usuarios.index') }}"
                           class="flex items-center justify-between px-3 py-2.5 rounded-lg text-xs font-medium transition {{ request()->routeIs('usuarios.*') ? 'bg-[#1E40AF] text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                            <span class="flex items-center gap-2.5">👥 Usuarios</span>
                            @if(($pendingPasswordRequestsCount ?? 0) > 0)
                                <span class="px-1.5 py-0.5 text-[10px] font-bold rounded-full bg-amber-400 text-slate-950 animate-pulse-badge"
                                      title="{{ $pendingPasswordRequestsCount }} solicitud(es) de restablecimiento de contraseña">
                                    {{ $pendingPasswordRequestsCount }}
                                </span>
                            @endif
                        </a>
                    @endif
                </nav>
            </div>
        </div>

        <!-- Cambio Rápido de Usuario (Protegido por PIN de 4 dígitos y Configurable por Admin) -->
        <div class="p-4 border-t border-slate-800 text-xs space-y-3">
            <div class="bg-slate-900/90 p-2.5 rounded-lg border border-slate-800">
                <div class="flex items-center justify-between mb-2">
                    <p class="text-[10px] font-semibold uppercase text-slate-400">Cambiar Usuario (PIN)</p>
                    @if($role === 'administrador')
                        <a href="{{ route('usuarios.index', ['config_acceso' => 1]) }}"
                           class="text-[10px] font-bold text-blue-400 hover:text-blue-300 hover:underline"
                           title="Designar qué usuarios aparecen aquí y configurar sus PINs">
                            Editar
                        </a>
                    @endif
                </div>
                <div class="space-y-1 max-h-40 overflow-y-auto pr-0.5">
                    @php
                        $roleActiveColors = [
                            'vendedor' => 'bg-blue-600 text-white font-semibold',
                            'quimico_farmaceutico' => 'bg-emerald-600 text-white font-semibold',
                            'bodeguero' => 'bg-amber-600 text-white font-semibold',
                            'administrador' => 'bg-purple-600 text-white font-semibold',
                        ];
                    @endphp
                    @forelse($quickSwitchUsers as $qUser)
                        @php
                            $isCurrent = $currentUser && $currentUser->id_usuario === $qUser->id_usuario;
                            $qRole = $qUser->role;
                        @endphp
                        <button type="button"
                                onclick="openQuickSwitchPinModal({{ json_encode([
                                    'id_usuario' => $qUser->id_usuario,
                                    'nombre_completo' => $qUser->nombre_completo,
                                    'rut' => $qUser->rut,
                                    'role_label' => $qUser->role_label,
                                    'action_url' => route('login.demo', $qUser->id_usuario),
                                ]) }})"
                                class="w-full text-left px-2.5 py-1.5 rounded text-[10px] flex items-center justify-between gap-1.5 transition {{ $isCurrent ? ($roleActiveColors[$qRole] ?? 'bg-blue-600 text-white font-semibold') : 'bg-slate-800 text-slate-300 hover:bg-slate-700' }}">
                            <span class="truncate">{{ $qUser->nombre_completo }}</span>
                            <span class="text-[9px] opacity-80 shrink-0">{{ $qUser->role_label }}</span>
                        </button>
                    @empty
                        <p class="text-[10px] text-slate-500 py-1">Sin operadores designados.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </aside>

    <!-- Contenedor Principal -->
    <div class="flex-1 flex flex-col min-w-0">
        <!-- Barra de Estado Superior (Fija arriba con Alertas Globales de Recetas ISP, Control de Stock, FEFO y Cerrar Sesión) -->
        <header class="sticky top-0 z-30 bg-white/95 backdrop-blur border-b border-slate-200 px-6 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
            <div class="flex items-center gap-3">
                <button type="button"
                        id="btn-header-sidebar-toggle"
                        onclick="toggleDesktopSidebar()"
                        title="Mostrar o esconder el panel lateral (Alt + B)"
                        class="hidden lg:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 font-semibold text-xs transition shadow-2xs">
                    <span>☰</span>
                    <span class="sidebar-collapsed-only font-bold text-[#1E40AF]">Menú</span>
                </button>
                <span class="inline-flex items-center gap-1.5 text-emerald-600 font-medium">
                    <span class="w-2 h-2 rounded-full bg-[#10B981]"></span>
                    Sistema en línea
                </span>
                <span class="text-slate-300">|</span>
                <span id="live-clock" class="font-mono-code text-slate-500">{{ now()->format('H:i:s') }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                {{-- 1. Alerta Superior de Control de Stock (Igual que la alerta de Receta Retenida del Q.F.) --}}
                @if($lowStockCountLayout > 0 && in_array($role, ['bodeguero', 'quimico_farmaceutico', 'administrador', 'vendedor'], true))
                    <div class="relative" id="top-stock-alert-wrapper">
                        <div class="inline-flex items-center rounded-full bg-amber-50 border border-amber-300 shadow-2xs overflow-hidden">
                            <a href="{{ route('inventario.index', ['ubicacion' => 'CATALOGO', 'stock' => 'bajo', 'orden' => 'stock_asc']) }}#tabla-lotes-fefo"
                               class="inline-flex items-center gap-1.5 pl-2.5 pr-2 py-1 text-amber-900 hover:bg-amber-100/80 font-bold text-[11px] animate-pulse-badge transition"
                               title="Ir a los {{ $lowStockCountLayout }} medicamentos con poco stock o agotados en vitrina">
                                <span>📉 {{ $lowStockCountLayout }} Control de Stock (Poco Stock)</span>
                            </a>
                            <button type="button"
                                    onclick="document.getElementById('top-stock-alert-dropdown').classList.toggle('hidden')"
                                    class="px-2 py-1 border-l border-amber-300 bg-amber-100/60 hover:bg-amber-200 text-amber-900 font-bold text-[10px] transition"
                                    title="Desplegar lista rápida de medicamentos con poco stock">
                                ▼
                            </button>
                        </div>

                        <!-- Desplegable Rápido Superior de Control de Stock (Permite pinchar cualquier medicamento directo desde arriba) -->
                        <div id="top-stock-alert-dropdown"
                             class="hidden absolute right-0 mt-2 w-80 sm:w-96 bg-white rounded-2xl border border-slate-200 shadow-2xl z-50 overflow-hidden">
                            <div class="bg-slate-900 text-white px-4 py-3 flex items-center justify-between">
                                <div>
                                    <div class="font-bold text-xs">📉 Alertas de Control de Stock ({{ $lowStockCountLayout }})</div>
                                    <div class="text-[10px] text-slate-300">
                                        @if($currentUser?->hasPermission('Can_Manage_Stock'))
                                            Pincha un medicamento para añadirle más stock
                                        @else
                                            Pincha un medicamento para consultarlo en Inventario
                                        @endif
                                    </div>
                                </div>
                                <button type="button"
                                        onclick="document.getElementById('top-stock-alert-dropdown').classList.add('hidden')"
                                        class="text-slate-400 hover:text-white font-bold text-xs">✕</button>
                            </div>
                            <div class="max-h-72 overflow-y-auto divide-y divide-slate-100">
                                @foreach($lowStockAlertsLayout->take(8) as $medTop)
                                    @php
                                        $vTop = $medTop->stock_vitrina;
                                        $bTop = $medTop->stock_bodega;
                                    @endphp
                                    <a href="{{ route('inventario.index', ['ubicacion' => 'CATALOGO', 'q' => $medTop->nombre_comercial, 'reponer_med' => $medTop->id_medicamento]) }}#tabla-lotes-fefo"
                                       class="px-4 py-2.5 hover:bg-amber-50/70 transition flex items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <div class="font-bold text-slate-900 text-xs truncate">{{ $medTop->nombre_comercial }}</div>
                                            <div class="text-[10px] text-slate-500 font-mono-code truncate">
                                                {{ $medTop->laboratorio }} • EAN {{ $medTop->codigo_barras }}
                                            </div>
                                        </div>
                                        <div class="text-right shrink-0">
                                            <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-extrabold {{ $vTop <= 0 ? 'bg-red-100 text-red-700 border border-red-200' : 'bg-amber-100 text-amber-800 border border-amber-300' }}">
                                                {{ $vTop <= 0 ? '🚨 0 en Vitrina' : '📉 ' . $vTop . ' u. en Vitrina' }}
                                            </span>
                                            <div class="text-[10px] text-slate-500 font-mono-code mt-0.5">
                                                Bodega: {{ $bTop }} u. &rarr;
                                            </div>
                                        </div>
                                    </a>
                                @endforeach
                            </div>
                            <div class="px-4 py-2.5 bg-slate-50 border-t border-slate-200 flex items-center justify-between">
                                <a href="{{ route('inventario.index', ['ubicacion' => 'CATALOGO', 'stock' => 'bajo', 'orden' => 'stock_asc']) }}#tabla-lotes-fefo"
                                   class="text-[11px] font-bold text-[#1E40AF] hover:underline">
                                    Ver todos ordenados por menor stock &rarr;
                                </a>
                                <span class="text-[10px] text-slate-400">{{ $currentUser?->role_label }}</span>
                            </div>
                        </div>
                    </div>
                @endif

                {{-- 2. Alerta Superior de Lotes Próximos a Vencer (FEFO <= 30 días) --}}
                @if($fefoAlertsCountLayout > 0 && in_array($role, ['bodeguero', 'quimico_farmaceutico', 'administrador'], true))
                    <a href="{{ route('inventario.index', ['ubicacion' => 'TODOS', 'fefo' => 'por_vencer']) }}#tabla-lotes-fefo"
                       class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-orange-50 hover:bg-orange-100 border border-orange-300 text-orange-800 font-bold text-[11px] transition"
                       title="Ver los {{ $fefoAlertsCountLayout }} lotes próximos a vencer (≤ 30 días)">
                        ⏳ {{ $fefoAlertsCountLayout }} Lote(s) FEFO &le; 30d
                    </a>
                @endif

                {{-- 3. Alerta Superior de Recetas Retenidas Pendientes (Q. Farmacéutico y Administrador) --}}
                @if($pendingIspCount > 0 && in_array($role, ['quimico_farmaceutico', 'administrador'], true))
                    <a href="{{ route('autorizaciones.index') }}" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-red-50 border border-red-200 text-[#EF4444] font-semibold text-[11px] animate-pulse-badge">
                        ⚠️ {{ $pendingIspCount }} Receta(s) Pendiente(s)
                    </a>
                @endif

                {{-- 4. Alerta Superior de Solicitudes de Recuperación de Clave (Solo Administrador) --}}
                @if(($pendingPasswordRequestsCount ?? 0) > 0 && $role === 'administrador')
                    <a href="{{ route('usuarios.index') }}#solicitudes-recuperacion"
                       class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-indigo-50 hover:bg-indigo-100 border border-indigo-300 text-indigo-900 font-bold text-[11px] animate-pulse-badge transition"
                       title="Revisar solicitudes de recuperación de contraseña del personal">
                        🔑 {{ $pendingPasswordRequestsCount }} Solicitud(es) de Clave
                    </a>
                @endif

                {{-- 5. Alerta Superior si un Log de Auditoría fue alterado manualmente (Solo Administrador) --}}
                @if(!$auditIntegrityLayout && $role === 'administrador')
                    <a href="{{ route('usuarios.index') }}#bitacora-auditoria-logs"
                       class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-red-600 text-white font-bold text-[11px] animate-pulse-badge shadow-sm"
                       title="Se detectó una alteración manual en el archivo de logs de auditoría">
                        🚨 Alerta: Bitácora de Logs Alterada
                    </a>
                @endif

                <x-farmanet-sound-toggle />

                <form action="{{ route('logout') }}" method="POST" class="inline">
                    @csrf
                    <button type="submit"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-red-200 bg-red-50/80 hover:bg-red-100 text-red-700 font-bold text-xs transition shadow-sm">
                        <span>↪</span>
                        <span>Cerrar Sesión</span>
                    </button>
                </form>
            </div>
        </header>

        <!-- Alertas y Notificaciones de Estado de la Sesión -->
        <div id="global-flash-alerts" class="px-6 pt-4 space-y-2">
            @if(session('success'))
                <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs font-medium flex items-center justify-between">
                    <span>✅ {{ session('success') }}</span>
                    <button onclick="this.parentElement.remove()" class="text-emerald-600 hover:text-emerald-900 font-bold">✕</button>
                </div>
            @endif
            @if(session('warning'))
                <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-300 text-amber-900 text-xs font-semibold flex items-center justify-between">
                    <span>⚠️ {{ session('warning') }}</span>
                    <button onclick="this.parentElement.remove()" class="text-amber-700 hover:text-amber-900 font-bold">✕</button>
                </div>
            @endif
            @if(session('error'))
                <div class="p-3.5 rounded-xl bg-red-50 border border-red-200 text-red-900 text-xs font-semibold flex items-center justify-between">
                    <span>🚨 {{ session('error') }}</span>
                    <button onclick="this.parentElement.remove()" class="text-red-600 hover:text-red-900 font-bold">✕</button>
                </div>
            @endif
            @if($errors->any())
                <div class="p-3.5 rounded-xl bg-red-50 border border-red-200 text-red-900 text-xs">
                    <p class="font-bold mb-1">Verifique los datos ingresados:</p>
                    <ul class="list-disc list-inside space-y-0.5">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>

        <!-- Contenido de la Vista -->
        <main class="flex-1 p-6">
            @yield('content')
        </main>
    </div>

    <!-- Pila Flotante de Notificaciones Rápidas (visible sin subir al inicio) -->
    <div id="farmanet-toast-stack" aria-live="polite" class="fixed bottom-5 right-5 z-50 flex flex-col gap-2 max-w-sm w-full pointer-events-none px-4 sm:px-0"></div>

    <!-- Modal de Cambio Rápido de Sesión con PIN de 4 Dígitos -->
    <div id="modal-cambio-sesion-pin" class="hidden fixed inset-0 z-50 bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-sm w-full border border-slate-200 shadow-2xl overflow-hidden">
            <div class="bg-[#0F172A] text-white px-5 py-4 flex items-center justify-between">
                <div>
                    <h3 class="font-bold text-sm">Cambio de Sesión / Turno</h3>
                    <p class="text-[11px] text-slate-400">Verificación de seguridad con PIN de 4 dígitos</p>
                </div>
                <button type="button" onclick="document.getElementById('modal-cambio-sesion-pin').classList.add('hidden')" class="text-slate-400 hover:text-white font-bold">✕</button>
            </div>
            <form id="form-cambio-sesion-pin" method="POST" data-csrf-url="{{ route('login.csrf') }}" class="p-5 space-y-4 text-xs">
                @csrf
                <p data-pin-error role="alert" hidden class="text-sm text-red-700"></p>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 flex items-center gap-3">
                    <div id="switch-pin-avatar" class="w-10 h-10 rounded-full bg-[#1E40AF] text-white font-extrabold text-sm flex items-center justify-center uppercase shrink-0">
                        U
                    </div>
                    <div class="min-w-0">
                        <div id="switch-pin-nombre" class="font-bold text-slate-900 text-sm truncate">Funcionario</div>
                        <div class="text-[11px] text-slate-500">
                            <span id="switch-pin-rol" class="font-semibold text-[#1E40AF]">Cargo</span> •
                            <span id="switch-pin-rut" class="font-mono-code">RUN</span>
                        </div>
                    </div>
                </div>

                <div>
                    <label for="input-switch-pin-acceso" class="block font-bold text-slate-700 mb-1.5 text-center">
                        Ingrese su PIN de 4 dígitos
                    </label>
                    <input type="password"
                           id="input-switch-pin-acceso"
                           name="pin_acceso"
                           inputmode="numeric"
                           minlength="4"
                           maxlength="4"
                           pattern="^[0-9]{4}$"
                           required
                           autocomplete="off"
                           placeholder="••••"
                           oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 4)"
                           class="w-full px-4 py-3 rounded-xl border-2 border-slate-300 focus:border-[#1E40AF] font-mono-code font-extrabold text-xl tracking-[0.5em] text-center text-slate-900 outline-none">
                </div>

                <div class="flex justify-end gap-2 pt-1">
                    <button type="button"
                            onclick="document.getElementById('modal-cambio-sesion-pin').classList.add('hidden')"
                            class="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 font-semibold">
                        Cancelar
                    </button>
                    <button type="submit"
                            class="px-4 py-2 rounded-lg bg-[#1E40AF] hover:bg-blue-800 text-white font-bold shadow-sm transition">
                        Confirmar Cambio
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Cartel Obligatorio de Primer Ingreso cuando el usuario tiene las claves iniciales automáticas (farmacia123 / PIN Q.F. 1234) --}}
    @if($currentUser && ($currentUser->requiere_cambio_clave || $currentUser->tiene_pin_qf_temporal))
        <div id="modal-primer-ingreso-seguridad" class="fixed inset-0 z-50 bg-slate-900/80 backdrop-blur-md flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-lg w-full border-2 border-[#1E40AF] shadow-2xl overflow-hidden max-h-[94vh] flex flex-col">
                <div class="bg-gradient-to-r from-[#0F172A] to-[#1E40AF] text-white px-6 py-4 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <span class="w-10 h-10 rounded-xl bg-white/15 border border-white/25 flex items-center justify-center text-lg font-bold shrink-0">🔐</span>
                        <div>
                            <h3 class="font-extrabold text-sm">Primer Ingreso — Actualice sus Credenciales de Seguridad</h3>
                            <p class="text-[11px] text-blue-200">
                                {{ $currentUser->nombre_completo }} ({{ $currentUser->role_label }} • RUN {{ $currentUser->rut }})
                            </p>
                        </div>
                    </div>
                </div>

                <form id="form-primer-ingreso-seguridad" action="{{ route('perfil.first_login_password') }}" method="POST" class="p-6 space-y-4 text-xs overflow-y-auto">
                    @csrf
                    @method('PUT')

                    <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-300 text-amber-950 space-y-1">
                        <div class="font-bold text-xs flex items-center gap-1.5">
                            <span>⚠️</span>
                            <span>Se detectó el uso de claves iniciales automáticas</span>
                        </div>
                        <p class="text-[11px] text-amber-800 leading-relaxed">
                            Para proteger su cuenta institucional, reemplace la clave temporal (<code class="font-mono-code font-bold">farmacia123</code>{{ $role === 'quimico_farmaceutico' ? ' y el PIN Q.F. inicial 1234' : '' }}) por una contraseña personal segura antes de continuar.
                        </p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label for="first-login-password" class="block font-bold text-slate-700 mb-1">
                                Nueva Contraseña Personal <span class="text-red-600">*</span>
                            </label>
                            <input type="password"
                                   id="first-login-password"
                                   name="password"
                                   data-strong-password="1"
                                   required
                                   minlength="8"
                                   maxlength="32"
                                   autocomplete="new-password"
                                   oninput="updateFirstLoginChecklist()"
                                   placeholder="Ej: FarmaSegura2026"
                                   class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 focus:border-[#1E40AF] outline-none">
                        </div>
                        <div>
                            <label for="first-login-password-confirm" class="block font-bold text-slate-700 mb-1">
                                Confirmar Nueva Contraseña <span class="text-red-600">*</span>
                            </label>
                            <input type="password"
                                   id="first-login-password-confirm"
                                   name="password_confirmation"
                                   required
                                   minlength="8"
                                   maxlength="32"
                                   autocomplete="new-password"
                                   oninput="updateFirstLoginChecklist()"
                                   placeholder="Repita la contraseña"
                                   class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 focus:border-[#1E40AF] outline-none">
                        </div>
                    </div>

                    <!-- Requisitos obligatorios en tiempo real -->
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Requisitos Obligatorios de Contraseña</span>
                            <button type="button" onclick="toggleFirstLoginPassVisibility()" id="btn-first-login-eye" class="text-[11px] font-bold text-[#1E40AF] hover:underline">
                                Mostrar claves
                            </button>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 text-[11px]">
                            <div id="fl-rule-len" class="flex items-center gap-1.5 text-slate-500">
                                <span id="fl-rule-len-icon" class="font-mono-code font-bold">•</span>
                                <span>Entre 8 y 32 caracteres</span>
                            </div>
                            <div id="fl-rule-upper" class="flex items-center gap-1.5 text-slate-500">
                                <span id="fl-rule-upper-icon" class="font-mono-code font-bold">•</span>
                                <span>Mínimo 1 letra mayúscula (A-Z)</span>
                            </div>
                            <div id="fl-rule-num" class="flex items-center gap-1.5 text-slate-500">
                                <span id="fl-rule-num-icon" class="font-mono-code font-bold">•</span>
                                <span>Mínimo 1 número (0-9)</span>
                            </div>
                            <div id="fl-rule-match" class="flex items-center gap-1.5 text-slate-500">
                                <span id="fl-rule-match-icon" class="font-mono-code font-bold">•</span>
                                <span>Coinciden y distinta de farmacia123</span>
                            </div>
                        </div>
                    </div>

                    @if($role === 'quimico_farmaceutico')
                        <div class="p-3.5 rounded-xl bg-emerald-50/80 border border-emerald-300 space-y-1.5">
                            <label for="first-login-pin-qf" class="block font-bold text-emerald-950">
                                🔑 Nuevo PIN del Químico Farmacéutico (Recetas Retenidas ISP) <span class="text-red-600">*</span>
                            </label>
                            <input type="password"
                                   id="first-login-pin-qf"
                                   name="pin_qf"
                                   data-not-default-pin="1"
                                   required
                                   inputmode="numeric"
                                   minlength="4"
                                   maxlength="6"
                                   pattern="^[0-9]{4,6}$"
                                   oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 6)"
                                   placeholder="4 a 6 números (distinto de 1234)"
                                   class="w-full px-3.5 py-2 rounded-lg border border-emerald-400 bg-white font-mono-code font-bold text-center text-sm outline-none focus:border-emerald-700">
                            <p class="text-[11px] text-emerald-800">
                                Reemplace el PIN inicial automático (<code class="font-mono-code font-bold">1234</code>) por su PIN secreto personal de 4 a 6 dígitos para autorizar recetas retenidas.
                            </p>
                        </div>
                    @endif

                    <div class="p-3 rounded-xl bg-blue-50/60 border border-blue-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                        <div>
                            <label for="first-login-pin-acceso" class="font-bold text-slate-800 block">PIN de Cambio Rápido de Turno (4 dígitos)</label>
                            <span class="text-[11px] text-slate-500">Opcional: cambie su PIN 1234 de acceso rápido en terminal</span>
                        </div>
                        <input type="password"
                               id="first-login-pin-acceso"
                               name="pin_acceso"
                               inputmode="numeric"
                               minlength="4"
                               maxlength="4"
                               pattern="^[0-9]{4}$"
                               oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 4)"
                               placeholder="Ej: 2580"
                               class="w-full sm:w-32 px-3 py-2 rounded-lg border border-blue-300 bg-white font-mono-code font-bold text-center outline-none focus:border-[#1E40AF]">
                    </div>

                    <div class="flex items-center justify-between gap-3 pt-2 border-t border-slate-200">
                        <button type="button"
                                onclick="document.getElementById('form-first-login-logout').submit()"
                                class="px-3.5 py-2.5 rounded-lg border border-slate-300 hover:bg-slate-100 text-slate-600 font-semibold transition">
                            ↪ Cerrar Sesión
                        </button>
                        <button type="submit"
                                class="px-5 py-2.5 rounded-lg bg-[#1E40AF] hover:bg-blue-800 text-white font-bold shadow-md transition">
                            Guardar Contraseña y Continuar &rarr;
                        </button>
                    </div>
                </form>
                <form id="form-first-login-logout" action="{{ route('logout') }}" method="POST" class="hidden">
                    @csrf
                </form>
            </div>
        </div>
    @endif

    <script>
        function openQuickSwitchPinModal(user) {
            const modal = document.getElementById('modal-cambio-sesion-pin');
            const form = document.getElementById('form-cambio-sesion-pin');
            const pinInput = document.getElementById('input-switch-pin-acceso');
            if (!modal || !form) return;

            form.action = user.action_url;
            document.getElementById('switch-pin-nombre').textContent = user.nombre_completo || '';
            document.getElementById('switch-pin-rol').textContent = user.role_label || '';
            document.getElementById('switch-pin-rut').textContent = user.rut || '';
            document.getElementById('switch-pin-avatar').textContent = (user.nombre_completo || 'U').charAt(0).toUpperCase();

            if (pinInput) {
                pinInput.value = '';
            }
            modal.classList.remove('hidden');
            setTimeout(() => {
                if (pinInput) pinInput.focus();
            }, 60);
        }

        setInterval(() => {
            const el = document.getElementById('live-clock');
            if (el) {
                const now = new Date();
                el.textContent = now.toLocaleTimeString('es-CL');
            }
        }, 1000);

        // Protección Global de Inputs (Límites de Fechas, Números y Caracteres)
        document.addEventListener('click', function(e) {
            const topStockWrapper = document.getElementById('top-stock-alert-wrapper');
            const topStockDropdown = document.getElementById('top-stock-alert-dropdown');
            if (topStockWrapper && topStockDropdown && !topStockWrapper.contains(e.target)) {
                topStockDropdown.classList.add('hidden');
            }
        });

        document.addEventListener('DOMContentLoaded', function() {
            // 1. Regular todos los campos de fecha para evitar años de 5 dígitos o fuera de rango
            document.querySelectorAll('input[type="date"]').forEach(dateInput => {
                if (!dateInput.getAttribute('min')) {
                    dateInput.setAttribute('min', '2020-01-01');
                }
                if (!dateInput.getAttribute('max')) {
                    dateInput.setAttribute('max', '2036-12-31');
                }

                dateInput.addEventListener('change', function() {
                    const val = this.value;
                    if (!val) return;
                    const minVal = this.getAttribute('min') || '2020-01-01';
                    const maxVal = this.getAttribute('max') || '2036-12-31';

                    if (!/^\d{4}-\d{2}-\d{2}$/.test(val)) {
                        this.value = '';
                        return;
                    }
                    if (val < minVal) this.value = minVal;
                    if (val > maxVal) this.value = maxVal;
                });
            });

            // 2. Vincular pares de fechas (Inicio -> Fin / Desde -> Hasta) en el mismo formulario
            document.querySelectorAll('form').forEach(form => {
                const startInput = form.querySelector('input[name="fecha_inicio"], input[name="desde"], input[name="fecha_desde"]');
                const endInput = form.querySelector('input[name="fecha_fin"], input[name="hasta"], input[name="fecha_hasta"]');

                if (startInput && endInput) {
                    startInput.addEventListener('change', function() {
                        if (this.value) {
                            endInput.setAttribute('min', this.value);
                            if (endInput.value && endInput.value < this.value) {
                                endInput.value = this.value;
                            }
                        }
                    });
                    endInput.addEventListener('change', function() {
                        if (this.value && startInput.value && this.value < startInput.value) {
                            this.value = startInput.value;
                        }
                    });
                }
            });

            // 3. Regular campos numéricos para impedir desbordamientos (overflow) al escribir
            document.querySelectorAll('input[type="number"]').forEach(numInput => {
                numInput.addEventListener('input', function() {
                    const maxAttr = this.getAttribute('max');
                    const minAttr = this.getAttribute('min');
                    if (maxAttr !== null && this.value !== '' && Number(this.value) > Number(maxAttr)) {
                        this.value = maxAttr;
                    }
                    if (minAttr !== null && this.value !== '' && Number(this.value) < 0 && Number(minAttr) >= 0) {
                        this.value = minAttr;
                    }
                });
            });

            // =========================================================================
            // 4. FORMATEADOR EN VIVO DE RUT CHILENO (PUNTOS Y GUIÓN AUTOMÁTICOS)
            //    Y VALIDADOR PROFESIONAL DE FORMULARIOS / MODALES (MARCADO EN ROJO)
            // =========================================================================
            const DEMO_RUT_WHITELIST = [
                '112223334',
                '18455120K',
                '098765432',
                '98765432',
                '101112223',
                '154328765'
            ];

            function calculateRutDv(num) {
                let suma = 0;
                let multiplo = 2;
                let n = parseInt(num, 10);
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

            // Formatea en tiempo real agregando puntos y guion (ej: "123456785" -> "12.345.678-5")
            // y limita estrictamente la longitud a la de un RUT chileno real (máx. 8 dígitos + 1 DV = 12 caracteres)
            function formatRutLive(rawValue) {
                let raw = String(rawValue || '').toUpperCase().replace(/[^0-9K]/g, '');
                if (!raw) return '';

                // La letra K solo puede estar al final como dígito verificador, nunca en el cuerpo numérico
                const endsWithK = raw.endsWith('K') && raw.length >= 2;
                let digitsOnly = raw.replace(/K/g, '');

                if (endsWithK) {
                    digitsOnly = digitsOnly.slice(0, 8);
                    raw = digitsOnly + 'K';
                } else {
                    raw = digitsOnly.slice(0, 9);
                }

                if (raw.length <= 1) {
                    return raw;
                }

                const body = raw.slice(0, -1);
                const dv = raw.slice(-1);
                const formattedBody = body.replace(/\B(?=(\d{3})+(?!\d))/g, '.');

                return `${formattedBody}-${dv}`;
            }

            // Valida matemáticamente un RUT chileno (longitud real de 7 a 8 dígitos + DV y Módulo 11)
            function validateRutValue(value) {
                const clean = String(value || '').toUpperCase().replace(/[^0-9K]/g, '');
                if (!clean) {
                    return { valid: false, message: 'Ingrese el RUT (ej: 12.345.678-5).' };
                }
                if (clean.length < 8) {
                    return { valid: false, message: 'RUT incompleto: debe tener 7 u 8 dígitos más el verificador (ej: 12.345.678-5).' };
                }
                if (clean.length > 9) {
                    return { valid: false, message: 'El RUT excede la cantidad máxima de dígitos de un RUT real.' };
                }

                const body = clean.slice(0, -1);
                const dv = clean.slice(-1);

                if (!/^\d+$/.test(body)) {
                    return { valid: false, message: 'El cuerpo del RUT solo puede contener números.' };
                }

                const bodyInt = parseInt(body, 10);
                if (bodyInt < 1000000 || bodyInt > 99999999) {
                    return { valid: false, message: 'Ingrese un RUT chileno real (entre 1.000.000 y 99.999.999).' };
                }

                if (DEMO_RUT_WHITELIST.includes(clean)) {
                    return { valid: true, message: '' };
                }

                const expectedDv = calculateRutDv(bodyInt);
                if (expectedDv !== dv) {
                    return { valid: false, message: `RUT inválido: el dígito verificador no corresponde.` };
                }

                return { valid: true, message: '' };
            }

            function isRutField(input) {
                if (!input || input.tagName !== 'INPUT') return false;
                if (input.hasAttribute('data-rut-input')) return true;
                const name = (input.getAttribute('name') || '').toLowerCase();
                return name === 'rut'
                    || name === 'rut_paciente'
                    || name === 'rut_medico'
                    || name.endsWith('[rut]')
                    || name.endsWith('[rut_paciente]')
                    || name.endsWith('[rut_medico]');
            }

            function getErrorContainerTarget(input) {
                if (input.parentElement && input.parentElement.classList.contains('relative')) {
                    return input.parentElement;
                }
                return input;
            }

            function setFieldInvalid(input, message, animate = false) {
                if (!input) return;
                input.classList.remove('!border-emerald-500', '!bg-emerald-50/20', 'focus:!border-emerald-600');
                input.classList.add('!border-red-500', '!bg-red-50/50', '!text-red-900', 'focus:!border-red-600', 'focus:!ring-2', 'focus:!ring-red-500/20');
                input.setAttribute('aria-invalid', 'true');

                if (animate) {
                    input.classList.remove('animate-shake');
                    void input.offsetWidth;
                    input.classList.add('animate-shake');
                }

                const target = getErrorContainerTarget(input);
                let errEl = target.parentElement ? target.parentElement.querySelector(':scope > [data-field-error-for="' + (input.name || input.id) + '"]') : null;
                if (!errEl) {
                    errEl = document.createElement('p');
                    errEl.setAttribute('data-field-error', '1');
                    errEl.setAttribute('data-field-error-for', input.name || input.id || 'field');
                    errEl.className = 'mt-1 text-[11px] font-semibold text-red-600 leading-snug flex items-center gap-1';
                    target.insertAdjacentElement('afterend', errEl);
                }
                errEl.textContent = '✕ ' + message;
                errEl.classList.remove('hidden');
            }

            function setFieldValid(input, isRut = false) {
                if (!input) return;
                input.classList.remove('!border-red-500', '!bg-red-50/50', '!text-red-900', 'focus:!border-red-600', 'focus:!ring-2', 'focus:!ring-red-500/20', 'animate-shake');
                input.removeAttribute('aria-invalid');

                if (isRut && input.value.trim() !== '') {
                    input.classList.add('!border-emerald-500', '!bg-emerald-50/20', 'focus:!border-emerald-600');
                } else {
                    input.classList.remove('!border-emerald-500', '!bg-emerald-50/20', 'focus:!border-emerald-600');
                }

                const target = getErrorContainerTarget(input);
                const errEl = target.parentElement ? target.parentElement.querySelector(':scope > [data-field-error-for="' + (input.name || input.id) + '"]') : null;
                if (errEl) {
                    errEl.classList.add('hidden');
                    errEl.textContent = '';
                }

                const form = input.closest('form');
                if (form && !form.querySelector('[aria-invalid="true"]')) {
                    const banner = form.querySelector('[data-form-error-banner]');
                    if (banner) banner.classList.add('hidden');
                }
            }

            function validateSingleField(input, isSubmit = false) {
                if (!input || input.disabled || input.type === 'hidden' || input.type === 'submit' || input.type === 'button' || input.type === 'checkbox' || input.type === 'radio') {
                    return true;
                }
                // Ignorar campos dentro de contenedores ocultos o deshabilitados (ej. Factura cuando está en Boleta, o PIN Q.F. cuando el rol es otro)
                if (input.closest('[hidden], .hidden, fieldset:disabled')) {
                    setFieldValid(input, false);
                    return true;
                }

                const val = (input.value || '').trim();
                const name = (input.getAttribute('name') || '').toLowerCase();
                const isRequired = input.hasAttribute('required');

                // 1. Validación especializada para campos RUT / RUN
                if (isRutField(input)) {
                    if (!val) {
                        if (isRequired) {
                            setFieldInvalid(input, 'Este RUT es obligatorio (ej: 12.345.678-5).', isSubmit);
                            return false;
                        }
                        setFieldValid(input, false);
                        return true;
                    }
                    const rutCheck = validateRutValue(val);
                    if (!rutCheck.valid) {
                        setFieldInvalid(input, rutCheck.message, isSubmit);
                        return false;
                    }
                    setFieldValid(input, true);
                    return true;
                }

                // 2. Campos obligatorios vacíos
                if (isRequired && val === '') {
                    if (input.type === 'file') {
                        setFieldInvalid(input, 'Seleccione un archivo válido.', isSubmit);
                    } else {
                        setFieldInvalid(input, 'Complete este campo obligatorio.', isSubmit);
                    }
                    return false;
                }

                if (val === '') {
                    setFieldValid(input, false);
                    return true;
                }

                // 3. Nombre completo de funcionario (solo letras y espacios, mín. 3 caracteres)
                if (name === 'nombre_completo') {
                    if (val.length < 3) {
                        setFieldInvalid(input, 'El nombre debe tener al menos 3 caracteres.', isSubmit);
                        return false;
                    }
                    if (!/^[\p{L}\s.\-]+$/u.test(val)) {
                        setFieldInvalid(input, 'El nombre solo debe contener letras y espacios (sin números).', isSubmit);
                        return false;
                    }
                }

                // 4. Correo electrónico
                if (input.type === 'email' || name === 'email') {
                    if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(val)) {
                        setFieldInvalid(input, 'Ingrese un correo electrónico válido (ej: nombre@farmanet.cl).', isSubmit);
                        return false;
                    }
                }

                // 5. PIN de 4 dígitos (cambio rápido de sesión)
                if (name === 'pin_acceso' || name.startsWith('pins_acceso[')) {
                    if (!/^[0-9]{4}$/.test(val)) {
                        setFieldInvalid(input, 'El PIN debe tener exactamente 4 dígitos numéricos.', isSubmit);
                        return false;
                    }
                }

                // 6. PIN criptográfico Q.F. (4 a 6 dígitos)
                if (name === 'pin_qf' || name === 'autorizacion_isp[pin_qf]' || name === 'pin_qf_confirmation') {
                    if (!/^[0-9]{4,6}$/.test(val)) {
                        setFieldInvalid(input, 'El PIN del Químico Farmacéutico debe tener entre 4 y 6 dígitos.', isSubmit);
                        return false;
                    }
                    if (input.hasAttribute('data-not-default-pin') && val === '1234') {
                        setFieldInvalid(input, 'Por seguridad, su nuevo PIN Q.F. debe ser distinto del PIN temporal 1234.', isSubmit);
                        return false;
                    }
                }

                // 7. Folio de receta retenida ISP
                if (name === 'folio_receta' || name === 'autorizacion_isp[folio_receta]') {
                    if (val.length < 4 || !/^[A-Za-z0-9\-_]+$/.test(val)) {
                        setFieldInvalid(input, 'Ingrese un folio válido (mín. 4 caracteres, solo letras, números o guion).', isSubmit);
                        return false;
                    }
                }

                // 8. Política de contraseña segura (8 a 32 caracteres, obligatorio al menos 1 mayúscula y 1 número)
                if (input.hasAttribute('data-strong-password') || input.id === 'new_password') {
                    if (val.length < 8 || val.length > 32) {
                        setFieldInvalid(input, 'La contraseña debe tener entre 8 y 32 caracteres.', isSubmit);
                        return false;
                    }
                    if (!/[A-Z]/.test(val)) {
                        setFieldInvalid(input, 'La contraseña debe incluir obligatoriamente al menos una letra mayúscula (A-Z).', isSubmit);
                        return false;
                    }
                    if (!/[0-9]/.test(val)) {
                        setFieldInvalid(input, 'La contraseña debe incluir obligatoriamente al menos un número (0-9).', isSubmit);
                        return false;
                    }
                    if (val.toLowerCase() === 'farmacia123') {
                        setFieldInvalid(input, 'Elija una contraseña personal distinta de la clave temporal (farmacia123).', isSubmit);
                        return false;
                    }
                }

                // 9. Longitud mínima (minlength) en contraseñas y textos
                const minLen = parseInt(input.getAttribute('minlength') || '0', 10);
                if (minLen > 0 && val.length < minLen) {
                    if (input.type === 'password') {
                        setFieldInvalid(input, `La contraseña o PIN debe tener al menos ${minLen} caracteres.`, isSubmit);
                    } else {
                        setFieldInvalid(input, `Debe ingresar al menos ${minLen} caracteres.`, isSubmit);
                    }
                    return false;
                }

                // 9. Confirmación de contraseña o PIN
                if (name.endsWith('_confirmation')) {
                    const form = input.closest('form');
                    const baseName = name.replace('_confirmation', '');
                    const baseInput = form ? form.querySelector(`[name="${baseName}"]`) : null;
                    if (baseInput && baseInput.value !== input.value) {
                        setFieldInvalid(input, 'La confirmación no coincide.', isSubmit);
                        return false;
                    }
                }

                setFieldValid(input, false);
                return true;
            }

            // Inicializar todos los inputs de RUT en la página
            document.querySelectorAll('input').forEach(input => {
                if (!isRutField(input)) return;

                input.setAttribute('maxlength', '12');
                input.setAttribute('minlength', '11');
                input.setAttribute('autocomplete', 'off');
                if (!input.getAttribute('placeholder')) {
                    input.setAttribute('placeholder', 'Ej: 12.345.678-5');
                }

                // Formatear valor inicial si ya viene prellenado
                if (input.value && input.value.trim() !== '') {
                    input.value = formatRutLive(input.value);
                }

                // Permitir borrar fluidamente con Backspace cuando el cursor está justo después de un punto o guion
                input.addEventListener('keydown', function(e) {
                    if (e.key === 'Backspace' && this.selectionStart === this.selectionEnd && this.selectionStart > 0) {
                        const prevChar = this.value[this.selectionStart - 1];
                        if (prevChar === '.' || prevChar === '-') {
                            this.setSelectionRange(this.selectionStart - 1, this.selectionStart - 1);
                        }
                    }
                });

                // Formateo en vivo con puntos y guion a medida que escribe
                input.addEventListener('input', function() {
                    const cursorPos = this.selectionStart || 0;
                    const rawBeforeCursor = this.value.slice(0, cursorPos).replace(/[^0-9kK]/g, '').length;

                    const formatted = formatRutLive(this.value);
                    this.value = formatted;

                    if (document.activeElement === this) {
                        let newCursorPos = 0;
                        let seenRaw = 0;
                        while (newCursorPos < formatted.length && seenRaw < rawBeforeCursor) {
                            if (/[0-9K]/i.test(formatted[newCursorPos])) {
                                seenRaw++;
                            }
                            newCursorPos++;
                        }
                        this.setSelectionRange(newCursorPos, newCursorPos);
                    }

                    const cleanLen = formatted.replace(/[^0-9K]/g, '').length;
                    if (cleanLen >= 8) {
                        validateSingleField(this, false);
                    } else if (this.getAttribute('aria-invalid') === 'true') {
                        if (cleanLen === 0 && !this.hasAttribute('required')) {
                            setFieldValid(this, false);
                        } else {
                            setFieldInvalid(this, 'RUT incompleto: debe tener 7 u 8 dígitos más el verificador (ej: 12.345.678-5).', false);
                        }
                    } else {
                        this.classList.remove('!border-emerald-500', '!bg-emerald-50/20', 'focus:!border-emerald-600');
                    }
                });

                input.addEventListener('blur', function() {
                    if (this.value.trim() !== '' || this.getAttribute('aria-invalid') === 'true') {
                        validateSingleField(this, false);
                    }
                });
            });

            // Validación en vivo de los demás campos en formularios y modales
            document.querySelectorAll('form').forEach(form => {
                const method = (form.getAttribute('method') || 'GET').toUpperCase();
                if (method === 'GET') return;

                const visibleInputs = form.querySelectorAll('input:not([type="hidden"]):not([type="submit"]):not([type="button"]), select, textarea');
                if (visibleInputs.length === 0) return;

                // Desactivar globos nativos del navegador para usar nuestro marcado profesional en rojo
                form.setAttribute('novalidate', 'novalidate');

                visibleInputs.forEach(input => {
                    if (isRutField(input)) return;

                    input.addEventListener('blur', function() {
                        if (this.value.trim() !== '' || this.getAttribute('aria-invalid') === 'true') {
                            validateSingleField(this, false);
                        }
                    });

                    input.addEventListener('input', function() {
                        if (this.getAttribute('aria-invalid') === 'true') {
                            validateSingleField(this, false);
                        }
                    });
                });

                // Interceptar el envío: si algún dato es inválido, NO se envía y NO se cierra la ventana
                form.addEventListener('submit', function(e) {
                    let isFormValid = true;
                    let firstInvalidInput = null;

                    const fields = this.querySelectorAll('input:not([type="hidden"]):not([type="submit"]):not([type="button"]), select, textarea');
                    fields.forEach(field => {
                        const valid = validateSingleField(field, true);
                        if (!valid) {
                            isFormValid = false;
                            if (!firstInvalidInput) {
                                firstInvalidInput = field;
                            }
                        }
                    });

                    if (!isFormValid) {
                        e.preventDefault();
                        e.stopImmediatePropagation();

                        let banner = this.querySelector('[data-form-error-banner]');
                        if (!banner) {
                            banner = document.createElement('div');
                            banner.setAttribute('data-form-error-banner', '1');
                            banner.className = 'p-3 rounded-xl bg-red-50 border border-red-300 text-red-800 text-xs font-bold flex items-center gap-2 animate-shake';
                            this.prepend(banner);
                        }
                        banner.innerHTML = '<span>🚨</span><span>Corrija los campos marcados en rojo antes de continuar.</span>';
                        banner.classList.remove('hidden');

                        if (firstInvalidInput) {
                            firstInvalidInput.focus();
                        }
                        return false;
                    }
                });
            });

            // =========================================================================
            // 5. MOTOR GLOBAL DE PESTAÑAS DE PAGINACIÓN Y BOTÓN "VER MÁS" (+10 / TODOS)
            //    Se activa automáticamente en listados con data-paginate-size="10"
            //    cuando la cantidad de registros supera el límite por pantalla.
            // =========================================================================
            document.querySelectorAll('[data-paginate-size]').forEach((container, idx) => {
                const pageSize = parseInt(container.getAttribute('data-paginate-size') || '10', 10);
                const unitLabel = container.getAttribute('data-paginate-label') || 'registros';
                const allRows = Array.from(container.children).filter(row => {
                    if (row.tagName === 'TR' && row.querySelector('td[colspan]')) return false;
                    if (row.hasAttribute('data-empty-row')) return false;
                    return true;
                });

                if (allRows.length <= pageSize) {
                    return;
                }

                let mode = 'tabs'; // 'tabs' (pestañas 1, 2, 3...) o 'expand' (ver más acumulado)
                let currentPage = 1;
                let expandedLimit = pageSize;
                const totalItems = allRows.length;
                const totalPages = Math.ceil(totalItems / pageSize);

                // Crear barra inferior de pestañas y botón "Ver más"
                const footer = document.createElement('div');
                footer.className = 'px-5 py-3 bg-slate-50/90 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs';

                const tableOrWrap = container.closest('.overflow-x-auto') || container.closest('table') || container;
                tableOrWrap.insertAdjacentElement('afterend', footer);

                function renderPaginationState() {
                    let startIdx = 0;
                    let endIdx = pageSize;

                    if (mode === 'tabs') {
                        startIdx = (currentPage - 1) * pageSize;
                        endIdx = Math.min(totalItems, startIdx + pageSize);
                    } else {
                        startIdx = 0;
                        endIdx = Math.min(totalItems, expandedLimit);
                    }

                    allRows.forEach((row, i) => {
                        if (i >= startIdx && i < endIdx) {
                            row.classList.remove('hidden');
                        } else {
                            row.classList.add('hidden');
                        }
                    });

                    // Construir pestañas numeradas (1, 2, 3...) que crecen automáticamente según el total de registros
                    let tabsHtml = '';
                    if (totalPages > 1) {
                        const prevDisabled = (mode === 'tabs' && currentPage <= 1);
                        const nextDisabled = (mode === 'tabs' && currentPage >= totalPages);

                        tabsHtml += `<button type="button" data-pg-action="prev" ${prevDisabled ? 'disabled' : ''} class="px-2.5 py-1 rounded-lg border ${prevDisabled ? 'border-slate-200 text-slate-300 cursor-not-allowed bg-white' : 'border-slate-300 bg-white hover:bg-slate-100 text-slate-700 font-bold'} transition">&laquo;</button>`;

                        for (let p = 1; p <= totalPages; p++) {
                            if (totalPages > 8 && p > 2 && p < totalPages - 1 && Math.abs(p - currentPage) > 1) {
                                if (p === 3 || p === totalPages - 2) {
                                    tabsHtml += `<span class="px-1 text-slate-400">…</span>`;
                                }
                                continue;
                            }
                            const isActive = (mode === 'tabs' && p === currentPage);
                            tabsHtml += `<button type="button" data-pg-page="${p}" class="min-w-[30px] px-2.5 py-1 rounded-lg border font-mono-code text-[11px] font-bold transition ${isActive ? 'bg-[#1E40AF] text-white border-[#1E40AF] shadow-2xs' : 'bg-white hover:bg-blue-50 text-slate-700 border-slate-300'}">${p}</button>`;
                        }

                        tabsHtml += `<button type="button" data-pg-action="next" ${nextDisabled ? 'disabled' : ''} class="px-2.5 py-1 rounded-lg border ${nextDisabled ? 'border-slate-200 text-slate-300 cursor-not-allowed bg-white' : 'border-slate-300 bg-white hover:bg-slate-100 text-slate-700 font-bold'} transition">&raquo;</button>`;
                    }

                    const remaining = totalItems - endIdx;
                    const nextStep = Math.min(pageSize, remaining);

                    let actionsHtml = '';
                    if (endIdx < totalItems) {
                        actionsHtml += `<button type="button" data-pg-action="more" class="px-3 py-1.5 rounded-lg bg-blue-50 hover:bg-blue-100 text-[#1E40AF] border border-blue-200 font-bold text-[11px] transition">+ Ver ${nextStep} más</button>`;
                        actionsHtml += `<button type="button" data-pg-action="all" class="px-3 py-1.5 rounded-lg bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 font-semibold text-[11px] transition">Ver todos (${totalItems})</button>`;
                    } else if (totalItems > pageSize) {
                        actionsHtml += `<button type="button" data-pg-action="collapse" class="px-3 py-1.5 rounded-lg bg-slate-200/80 hover:bg-slate-300/80 text-slate-800 font-bold text-[11px] transition">&uarr; Mostrar primeros ${pageSize}</button>`;
                    }

                    footer.innerHTML = `
                        <div class="text-[11px] text-slate-500">
                            Mostrando <strong class="font-mono-code text-slate-800">${startIdx + 1}–${endIdx}</strong> de <strong class="font-mono-code text-slate-900">${totalItems}</strong> ${unitLabel}
                            <span class="ml-1.5 px-2 py-0.5 rounded bg-slate-200/70 text-slate-600 font-mono-code text-[10px]">${totalPages} pestaña(s) de ${pageSize}</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5">
                            ${tabsHtml}
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            ${actionsHtml}
                        </div>
                    `;

                    footer.querySelectorAll('[data-pg-page]').forEach(btn => {
                        btn.addEventListener('click', function() {
                            mode = 'tabs';
                            currentPage = parseInt(this.getAttribute('data-pg-page'), 10);
                            expandedLimit = currentPage * pageSize;
                            renderPaginationState();
                        });
                    });

                    const prevBtn = footer.querySelector('[data-pg-action="prev"]');
                    if (prevBtn) {
                        prevBtn.addEventListener('click', function() {
                            if (currentPage > 1) {
                                mode = 'tabs';
                                currentPage--;
                                renderPaginationState();
                            }
                        });
                    }

                    const nextBtn = footer.querySelector('[data-pg-action="next"]');
                    if (nextBtn) {
                        nextBtn.addEventListener('click', function() {
                            if (currentPage < totalPages) {
                                mode = 'tabs';
                                currentPage++;
                                renderPaginationState();
                            }
                        });
                    }

                    const moreBtn = footer.querySelector('[data-pg-action="more"]');
                    if (moreBtn) {
                        moreBtn.addEventListener('click', function() {
                            if (mode === 'tabs') {
                                expandedLimit = currentPage * pageSize + pageSize;
                            } else {
                                expandedLimit = Math.min(totalItems, expandedLimit + pageSize);
                            }
                            mode = 'expand';
                            renderPaginationState();
                        });
                    }

                    const allBtn = footer.querySelector('[data-pg-action="all"]');
                    if (allBtn) {
                        allBtn.addEventListener('click', function() {
                            mode = 'expand';
                            expandedLimit = totalItems;
                            renderPaginationState();
                        });
                    }

                    const collapseBtn = footer.querySelector('[data-pg-action="collapse"]');
                    if (collapseBtn) {
                        collapseBtn.addEventListener('click', function() {
                            mode = 'tabs';
                            currentPage = 1;
                            expandedLimit = pageSize;
                            renderPaginationState();
                        });
                    }
                }

                renderPaginationState();
            });
        });

        // Función auxiliar para limpiar errores en rojo al abrir o cerrar un modal
        window.resetModalValidationState = function(modalOrForm) {
            const container = typeof modalOrForm === 'string' ? document.getElementById(modalOrForm) : modalOrForm;
            if (!container) return;
            container.querySelectorAll('[aria-invalid="true"], input, select, textarea').forEach(el => {
                el.classList.remove('!border-red-500', '!bg-red-50/50', '!text-red-900', 'focus:!border-red-600', 'focus:!ring-2', 'focus:!ring-red-500/20', '!border-emerald-500', '!bg-emerald-50/20', 'focus:!border-emerald-600', 'animate-shake');
                el.removeAttribute('aria-invalid');
            });
            container.querySelectorAll('[data-field-error], [data-form-error-banner]').forEach(el => {
                el.classList.add('hidden');
            });
        };

        function toggleFirstLoginPassVisibility() {
            const p1 = document.getElementById('first-login-password');
            const p2 = document.getElementById('first-login-password-confirm');
            const btn = document.getElementById('btn-first-login-eye');
            if (!p1 || !p2) return;
            const show = p1.type === 'password';
            p1.type = show ? 'text' : 'password';
            p2.type = show ? 'text' : 'password';
            if (btn) btn.textContent = show ? 'Ocultar claves' : 'Mostrar claves';
        }

        function updateFirstLoginChecklist() {
            const pass = document.getElementById('first-login-password')?.value || '';
            const confirm = document.getElementById('first-login-password-confirm')?.value || '';

            const checks = [
                { id: 'fl-rule-len', ok: pass.length >= 8 && pass.length <= 32 },
                { id: 'fl-rule-upper', ok: /[A-Z]/.test(pass) },
                { id: 'fl-rule-num', ok: /[0-9]/.test(pass) },
                { id: 'fl-rule-match', ok: pass.length >= 8 && pass === confirm && pass.toLowerCase() !== 'farmacia123' },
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

        window.toggleDesktopSidebar = function() {
            const root = document.documentElement;
            const collapsed = root.classList.toggle('sidebar-is-collapsed');
            try {
                localStorage.setItem('farmanet:sidebar-collapsed', collapsed ? '1' : '0');
            } catch {}
        };

        document.addEventListener('keydown', function(e) {
            if (e.altKey && (e.key === 'b' || e.key === 'B')) {
                e.preventDefault();
                window.toggleDesktopSidebar();
            }
        });
    </script>
    <x-farmanet-feedback />
</body>
</html>
