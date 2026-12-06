<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Acta Oficial de Auditoría y Logs del Sistema — FarmaNet Pro</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        <script src="https://cdn.tailwindcss.com"></script>
    @endif
    <style>
        @media print {
            .no-print { display: none !important; }
            body { padding: 0 !important; }
        }
    </style>
</head>
<body class="bg-white text-slate-900 p-8 max-w-6xl mx-auto">

    @php
        $catFiltro = $filters['categoria'] ?? 'todos';
        $catTitulos = [
            'todos' => 'Bitácora Completa (Inicios de Sesión, Modificaciones y Seguridad)',
            'sesiones' => 'Solo Inicios de Sesión, Cambios de Turno por PIN y Cierres de Sesión',
            'modificaciones' => 'Solo Modificaciones del Sistema (Usuarios, Contraseñas, Inventario, Convenios e ISP)',
            'seguridad' => 'Solo Alertas de Seguridad e Intentos Fallidos',
        ];
    @endphp

    <!-- Barra de acciones (No se imprime) -->
    <div class="no-print mb-6 flex flex-wrap justify-between items-center gap-3 bg-slate-100 p-4 rounded-xl border border-slate-300">
        <div>
            <span class="text-xs font-bold text-slate-800 block">Acta Oficial de Auditoría Forense y Registro de Logs — FarmaNet Pro</span>
            <span class="text-[11px] text-slate-500">
                Filtro: <strong>{{ $catTitulos[$catFiltro] ?? 'Todos' }}</strong>
                @if(!empty($filters['usuario'])) • Funcionario: <strong>{{ $filters['usuario'] }}</strong> @endif
                @if(!empty($filters['fecha_desde']) || !empty($filters['fecha_hasta']))
                    • Rango: <strong>{{ $filters['fecha_desde'] ?: 'Inicio' }} al {{ $filters['fecha_hasta'] ?: 'Hoy' }}</strong>
                @endif
            </span>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('usuarios.logs.export.excel', request()->query()) }}"
               class="px-4 py-2 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold">
                Descargar Excel (.xlsx)
            </a>
            <button onclick="window.print()"
                    class="px-4 py-2 rounded-lg bg-[#1E40AF] hover:bg-blue-900 text-white text-xs font-bold">
                Imprimir / Guardar PDF
            </button>
            <a href="{{ route('usuarios.index', request()->query()) }}"
               class="px-4 py-2 rounded-lg bg-white border border-slate-300 text-xs font-semibold text-slate-700">
                Volver a Usuarios
            </a>
        </div>
    </div>

    <!-- Encabezado Institucional -->
    <div class="border-b-2 border-[#1E40AF] pb-4 mb-6 flex justify-between items-end">
        <div>
            <div class="text-[10px] font-bold uppercase tracking-widest text-[#1E40AF]">Establecimiento Farmacéutico Privado • Auditoría de Accesos y Modificaciones</div>
            <h1 class="text-2xl font-extrabold text-[#0F172A] mt-0.5">FarmaNet Pro — Reporte de Logs, Inicios de Sesión y Modificaciones</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Resolución Sanitaria ISP #4421 • Cadena Criptográfica SHA-256:
                <strong>{{ $chainIntegrity ? 'ÍNTEGRA Y VERIFICADA' : 'OBSERVADA' }}</strong>
                • Emitido: {{ now()->format('d/m/Y H:i:s') }}
            </p>
        </div>
        <div class="text-right text-xs text-slate-600 bg-slate-50 px-3.5 py-2 rounded-lg border border-slate-200">
            <div>Emitido por: <strong>{{ auth()->user()->nombre_completo }}</strong></div>
            <div>RUN: <span class="font-mono">{{ auth()->user()->rut }}</span></div>
            <div>Cargo: <span class="uppercase font-semibold text-[#1E40AF]">{{ auth()->user()->role_label }}</span></div>
        </div>
    </div>

    <!-- Resumen de Eventos Exportados -->
    <div class="grid grid-cols-4 gap-3 mb-6">
        <div class="p-3 rounded-lg border border-slate-200 bg-slate-50">
            <div class="text-[10px] font-bold uppercase text-slate-500">Total Eventos Exportados</div>
            <div class="text-lg font-extrabold text-slate-900 font-mono mt-0.5">{{ count($auditLogs) }}</div>
        </div>
        <div class="p-3 rounded-lg border border-emerald-200 bg-emerald-50/50">
            <div class="text-[10px] font-bold uppercase text-emerald-700">Inicios / Cambios de Sesión</div>
            <div class="text-lg font-extrabold text-emerald-800 font-mono mt-0.5">{{ $sesionesCount }}</div>
        </div>
        <div class="p-3 rounded-lg border border-blue-200 bg-blue-50/50">
            <div class="text-[10px] font-bold uppercase text-[#1E40AF]">Modificaciones del Sistema</div>
            <div class="text-lg font-extrabold text-[#1E40AF] font-mono mt-0.5">{{ $modificacionesCount }}</div>
        </div>
        <div class="p-3 rounded-lg border border-amber-200 bg-amber-50/50">
            <div class="text-[10px] font-bold uppercase text-amber-800">Alertas de Seguridad</div>
            <div class="text-lg font-extrabold text-amber-800 font-mono mt-0.5">{{ $seguridadCount }}</div>
        </div>
    </div>

    <!-- Tabla Completa de Logs -->
    <table class="w-full text-left border border-slate-300 text-[11px] mb-10">
        <thead class="bg-slate-100 text-slate-700">
            <tr>
                <th class="p-2 border">Fecha / Hora</th>
                <th class="p-2 border">Categoría</th>
                <th class="p-2 border">Evento</th>
                <th class="p-2 border">Funcionario (RUN)</th>
                <th class="p-2 border">Detalle de Inicio de Sesión o Modificación</th>
                <th class="p-2 border">Terminal / IP</th>
                <th class="p-2 border">Sello SHA-256</th>
            </tr>
        </thead>
        <tbody>
            @forelse($auditLogs as $doc)
                @php
                    $evCode = (string) ($doc['evento'] ?? 'EVENTO');
                @endphp
                <tr>
                    <td class="p-1.5 border font-mono whitespace-nowrap">
                        {{ isset($doc['marca_tiempo']) ? \Carbon\Carbon::parse($doc['marca_tiempo'])->timezone(config('app.timezone', 'America/Santiago'))->format('d-m-Y H:i:s') : '—' }}
                    </td>
                    <td class="p-1.5 border font-semibold whitespace-nowrap">
                        {{ $auditService->getCategoryLabel($evCode) }}
                    </td>
                    <td class="p-1.5 border font-semibold">
                        <div>{{ $auditService->getEventTitle($evCode) }}</div>
                        <div class="font-mono text-[10px] text-slate-400">{{ $evCode }}</div>
                    </td>
                    <td class="p-1.5 border">
                        <div class="font-semibold">{{ $doc['usuario_qf']['nombre'] ?? 'Sistema' }}</div>
                        <div class="font-mono text-[10px] text-slate-500">{{ $doc['usuario_qf']['rut'] ?? 'N/A' }}</div>
                    </td>
                    <td class="p-1.5 border text-[10px] text-slate-700">
                        {{ $auditService->formatEventDetails($doc) }}
                    </td>
                    <td class="p-1.5 border font-mono text-[10px] whitespace-nowrap">
                        {{ $doc['contexto_red']['terminal_id'] ?? 'POS-BOX-01' }} ({{ $doc['contexto_red']['ip_origen'] ?? '127.0.0.1' }})
                    </td>
                    <td class="p-1.5 border font-mono text-[10px] text-slate-500">
                        {{ isset($doc['hash_bloque']) ? substr($doc['hash_bloque'], 0, 18) . '...' : '—' }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="p-4 border text-center text-slate-400">
                        No se encontraron registros de actividad para los filtros seleccionados.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <!-- Pie de Firmas -->
    <div class="grid grid-cols-2 gap-12 pt-8 border-t border-slate-300 text-center text-xs text-slate-600">
        <div>
            <div class="border-b border-slate-400 w-64 mx-auto mb-2 h-10"></div>
            <div class="font-bold text-slate-900">Firma Administrador General / Auditoría TI</div>
            <div class="text-[11px] text-slate-500">Control de Accesos RBAC y Trazabilidad Forense</div>
        </div>
        <div>
            <div class="border-b border-slate-400 w-64 mx-auto mb-2 h-10"></div>
            <div class="font-bold text-slate-900">Firma Director Técnico (Q.F.)</div>
            <div class="text-[11px] text-slate-500">Fiscalización Sanitaria D.S. N° 466 / ISP de Chile</div>
        </div>
    </div>

</body>
</html>
