<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte Oficial FarmaNet Pro</title>
    <style>
        @page {
            margin: 22px 26px;
        }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 9px;
            color: #0f172a;
            margin: 0;
            padding: 0;
            line-height: 1.35;
        }
        .header-box {
            width: 100%;
            border-bottom: 2px solid #1e40af;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }
        .header-box td {
            vertical-align: bottom;
        }
        .eyebrow {
            font-size: 7.5px;
            font-weight: bold;
            text-transform: uppercase;
            color: #1e40af;
            letter-spacing: 0.6px;
        }
        .main-title {
            font-size: 14px;
            font-weight: bold;
            color: #0f172a;
            margin: 2px 0;
        }
        .sub-meta {
            font-size: 8px;
            color: #475569;
        }
        .issuer-card {
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            padding: 6px 9px;
            text-align: right;
            font-size: 8px;
            color: #334155;
        }
        .kpi-grid {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 0 -6px 12px -6px;
        }
        .kpi-cell {
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
            width: 20%;
        }
        .kpi-cell-accent {
            background-color: #eff6ff;
            border: 1px solid #93c5fd;
            padding: 6px 8px;
            width: 20%;
        }
        .kpi-cell-green {
            background-color: #ecfdf5;
            border: 1px solid #a7f3d0;
            padding: 6px 8px;
            width: 20%;
        }
        .kpi-label {
            font-size: 7.5px;
            font-weight: bold;
            text-transform: uppercase;
            color: #64748b;
        }
        .kpi-val {
            font-size: 12px;
            font-weight: bold;
            color: #0f172a;
            margin-top: 2px;
        }
        .section-title {
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
            color: #1e40af;
            border-bottom: 1px solid #bfdbfe;
            padding-bottom: 3px;
            margin: 12px 0 6px 0;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        table.data-table th {
            background-color: #0f172a;
            color: #ffffff;
            font-size: 7.5px;
            font-weight: bold;
            text-transform: uppercase;
            padding: 5px 5px;
            border: 1px solid #334155;
            text-align: left;
        }
        table.data-table td {
            padding: 4px 5px;
            border: 1px solid #cbd5e1;
            font-size: 8px;
            vertical-align: top;
        }
        table.data-table tr:nth-child(even) td {
            background-color: #f8fafc;
        }
        table.data-table tfoot td {
            background-color: #eff6ff;
            font-weight: bold;
            border-top: 2px solid #1e40af;
            padding: 5px;
        }
        .text-right { text-align: right !important; }
        .text-center { text-align: center !important; }
        .font-bold { font-weight: bold; }
        .text-blue { color: #1e40af; }
        .text-green { color: #047857; }
        .text-amber { color: #b45309; }
        .text-red { color: #b91c1c; }
        .text-muted { color: #64748b; }
        .signatures {
            width: 100%;
            margin-top: 22px;
            border-top: 1px solid #cbd5e1;
            padding-top: 16px;
        }
        .signatures td {
            width: 50%;
            text-align: center;
            vertical-align: bottom;
            font-size: 8.5px;
            color: #334155;
        }
        .sig-line {
            width: 210px;
            border-bottom: 1px solid #64748b;
            height: 26px;
            margin: 0 auto 5px auto;
        }
    </style>
</head>
<body>
    @php
        $tipo = $tipoReporte ?? 'integral';
        $secciones = $seccionesActivas ?? ['ventas', 'inventario', 'isp', 'convenios', 'clientes', 'auditoria'];
        $titulosReporte = [
            'integral' => 'FarmaNet Pro — Reporte Integral de Gestión y Fiscalización',
            'ventas' => 'FarmaNet Pro — Libro de Ventas, Boletas y Arqueo Tributario SII (IVA 19%)',
            'inventario' => 'FarmaNet Pro — Valorización de Inventario, Catálogo y Control de Lotes FEFO',
            'isp' => 'FarmaNet Pro — Libro Oficial de Control ISP (Recetas Retenidas D.S. N° 404/405)',
            'convenios' => 'FarmaNet Pro — Liquidación de Convenios de Salud y Descuentos de Afiliación',
            'clientes' => 'FarmaNet Pro — Padrón de Clientes Afiliados y Ahorro Otorgado',
            'auditoria' => 'FarmaNet Pro — Bitácora de Auditoría: Inicios de Sesión y Modificaciones',
            'personalizado' => 'FarmaNet Pro — Reporte Modular Personalizado de Gestión Farmacéutica',
        ];
        $tituloPrincipal = $titulosReporte[$tipo] ?? $titulosReporte['integral'];
        $secNum = 1;
    @endphp

    <table class="header-box">
        <tr>
            <td style="width: 72%;">
                <div class="eyebrow">Establecimiento Farmacéutico Privado • Normativa MINSAL / ISP / SII</div>
                <div class="main-title">{{ $tituloPrincipal }}</div>
                <div class="sub-meta">
                    Resolución Sanitaria ISP #4421 • D.S. N° 466 / D.S. N° 404 • Período: <strong>{{ $periodoLabel ?? 'Consolidado General' }}</strong>{{ $filtrosExtraLabel ?? '' }} • Emitido: {{ now()->format('d/m/Y H:i:s') }}
                </div>
            </td>
            <td style="width: 28%;">
                <div class="issuer-card">
                    <div>Emitido por: <strong>{{ auth()->user()?->nombre_completo ?? 'Administrador' }}</strong></div>
                    <div>RUN: {{ auth()->user()?->rut ?? '-' }}</div>
                    <div>Rol: <strong class="text-blue">{{ strtoupper(str_replace('_', ' ', auth()->user()?->rol?->nombre_rol ?? 'ADMIN')) }}</strong></div>
                </div>
            </td>
        </tr>
    </table>

    @if(in_array('ventas', $secciones, true))
        <table class="kpi-grid">
            <tr>
                <td class="kpi-cell">
                    <div class="kpi-label">Boletas Emitidas</div>
                    <div class="kpi-val">{{ number_format($resumenFinanciero['boletas_count'], 0, ',', '.') }}</div>
                </td>
                <td class="kpi-cell">
                    <div class="kpi-label">Monto Neto Afecto</div>
                    <div class="kpi-val">${{ number_format($resumenFinanciero['subtotal_neto'], 0, ',', '.') }}</div>
                </td>
                <td class="kpi-cell">
                    <div class="kpi-label">IVA Débito (19% SII)</div>
                    <div class="kpi-val">${{ number_format($resumenFinanciero['iva_total'], 0, ',', '.') }}</div>
                </td>
                <td class="kpi-cell-green">
                    <div class="kpi-label text-green">Bonif. Convenios / Club</div>
                    <div class="kpi-val text-green">-${{ number_format($resumenFinanciero['descuentos_total'], 0, ',', '.') }}</div>
                </td>
                <td class="kpi-cell-accent">
                    <div class="kpi-label text-blue">Total Recaudado Caja</div>
                    <div class="kpi-val text-blue">${{ number_format($resumenFinanciero['recaudacion_total'], 0, ',', '.') }}</div>
                </td>
            </tr>
        </table>

        <div class="section-title">{{ $secNum++ }}. Libro de Ventas POS, Clientes, Lotes y Desglose IVA (19%)</div>
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 8%;">Folio</th>
                    <th style="width: 11%;">Fecha / Hora</th>
                    <th style="width: 14%;">Vendedor</th>
                    <th style="width: 14%;">Cliente</th>
                    <th style="width: 22%;">Productos y Lotes Dispensados</th>
                    <th style="width: 11%;">Convenio</th>
                    <th class="text-right" style="width: 6.5%;">Neto</th>
                    <th class="text-right" style="width: 6.5%;">IVA 19%</th>
                    <th class="text-right" style="width: 7%;">Dcto.</th>
                    <th class="text-right" style="width: 8%;">Total</th>
                </tr>
            </thead>
            <tbody>
                @forelse($ventas as $v)
                    @php
                        $detalleItems = $v->detalles->map(function($d) {
                            $med = $d->medicamento?->nombre_comercial ?? ($d->nombre_producto ?: 'Producto');
                            $lote = $d->lote?->lote_codigo ? " [{$d->lote->lote_codigo}]" : '';
                            return "{$d->cantidad}x {$med}{$lote}";
                        })->implode(', ');
                    @endphp
                    <tr>
                        <td class="font-bold">{{ $v->folio_documento ?? ('#'.$v->id_venta) }}</td>
                        <td>{{ $v->fecha_venta?->format('d-m-Y H:i') }}</td>
                        <td>{{ $v->usuario?->nombre_completo ?? 'Mesón POS' }}</td>
                        <td>{{ $v->cliente ? ($v->cliente->nombre_completo.' ('.$v->cliente->rut.')') : 'Particular' }}</td>
                        <td class="text-muted">{{ $detalleItems ?: 'Dispensación en mesón' }}</td>
                        <td>{{ $v->convenio?->nombre_convenio ?? 'Sin convenio' }}</td>
                        <td class="text-right">${{ number_format($v->subtotal, 0, ',', '.') }}</td>
                        <td class="text-right">${{ number_format($v->iva, 0, ',', '.') }}</td>
                        <td class="text-right text-green">-${{ number_format($v->descuento_total, 0, ',', '.') }}</td>
                        <td class="text-right font-bold">${{ number_format($v->total, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" class="text-center text-muted">No se registran ventas para los filtros seleccionados.</td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="6" class="text-right">TOTALES CONSOLIDADOS DE CAJA ({{ $resumenFinanciero['boletas_count'] }} documentos):</td>
                    <td class="text-right">${{ number_format($resumenFinanciero['subtotal_neto'], 0, ',', '.') }}</td>
                    <td class="text-right">${{ number_format($resumenFinanciero['iva_total'], 0, ',', '.') }}</td>
                    <td class="text-right text-green">-${{ number_format($resumenFinanciero['descuentos_total'], 0, ',', '.') }}</td>
                    <td class="text-right text-blue">${{ number_format($resumenFinanciero['recaudacion_total'], 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>
    @endif

    @if(in_array('convenios', $secciones, true))
        <div class="section-title">{{ $secNum++ }}. Liquidación de Convenios de Salud y Programa de Afiliación</div>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Convenio / Programa</th>
                    <th class="text-center">Tipo</th>
                    <th class="text-center">% Base</th>
                    <th class="text-center">Vigencia</th>
                    <th class="text-center">Estado</th>
                    <th class="text-center">Ventas</th>
                    <th class="text-right">Bonificaciones Otorgadas</th>
                    <th class="text-right">Total Recaudado</th>
                </tr>
            </thead>
            <tbody>
                @forelse($convenios as $c)
                    <tr>
                        <td class="font-bold">{{ $c->nombre_convenio }}</td>
                        <td class="text-center">{{ $c->es_afiliacion_farmacia ? 'Propio Farmacia' : 'Institucional' }}</td>
                        <td class="text-center font-bold">{{ number_format($c->porcentaje_descuento, 0) }}%</td>
                        <td class="text-center">
                            {{ $c->fecha_inicio ? $c->fecha_inicio->format('d-m-Y') : 'Permanente' }} — {{ $c->fecha_fin ? $c->fecha_fin->format('d-m-Y') : 'Indefinido' }}
                        </td>
                        <td class="text-center font-bold">{{ $c->estado_vigencia }}</td>
                        <td class="text-center">{{ (int) $c->ventas_count }}</td>
                        <td class="text-right text-green">-${{ number_format($c->total_descuentos ?? 0, 0, ',', '.') }}</td>
                        <td class="text-right font-bold">${{ number_format($c->total_recaudado ?? 0, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center text-muted">Sin convenios registrados.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @endif

    @if(in_array('clientes', $secciones, true) && isset($clientes))
        <div class="section-title">{{ $secNum++ }}. Padrón de Clientes Afiliados y Ahorro Acumulado</div>
        <table class="data-table">
            <thead>
                <tr>
                    <th>RUT</th>
                    <th>Nombre Completo</th>
                    <th>Correo Electrónico</th>
                    <th>Teléfono</th>
                    <th>Convenio Asociado</th>
                    <th class="text-center">Ofertas Opt-in</th>
                    <th class="text-center">Compras</th>
                    <th class="text-right">Ahorro Otorgado</th>
                    <th class="text-right">Total Comprado</th>
                </tr>
            </thead>
            <tbody>
                @forelse($clientes as $cli)
                    <tr>
                        <td class="font-bold">{{ $cli->rut }}</td>
                        <td>{{ $cli->nombre_completo }}</td>
                        <td>{{ $cli->email ?: 'Sin correo' }}</td>
                        <td>{{ $cli->telefono ?: '-' }}</td>
                        <td>{{ $cli->convenio?->nombre_convenio ?? 'Sin convenio' }}</td>
                        <td class="text-center">{{ $cli->puede_recibir_ofertas ? 'SÍ' : 'NO' }}</td>
                        <td class="text-center">{{ (int) $cli->ventas_count }}</td>
                        <td class="text-right text-green">-${{ number_format($cli->total_ahorrado ?? 0, 0, ',', '.') }}</td>
                        <td class="text-right font-bold">${{ number_format($cli->total_comprado ?? 0, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="text-center text-muted">No hay clientes afiliados registrados.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @endif

    @if(in_array('inventario', $secciones, true))
        <div class="section-title">{{ $secNum++ }}. Catálogo Farmacéutico, Lotes FEFO y Valorización de Stock</div>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Cód. Barras</th>
                    <th>Medicamento Comercial</th>
                    <th>Categoría</th>
                    <th>Condición ISP</th>
                    <th>Lote</th>
                    <th class="text-center">Ubicación</th>
                    <th class="text-right">Stock</th>
                    <th class="text-right">Valorización</th>
                    <th class="text-center">Vencimiento</th>
                    <th class="text-center">Estado FEFO</th>
                </tr>
            </thead>
            <tbody>
                @forelse($lotesInventario as $lote)
                    @php
                        $med = $lote->medicamento;
                        $valorLote = (int) round(($med?->precio_unitario ?? 0) * $lote->cantidad);
                        $dias = $lote->dias_restantes;
                    @endphp
                    <tr>
                        <td>{{ $med?->codigo_barras ?? '-' }}</td>
                        <td class="font-bold">{{ $med?->nombre_comercial ?? 'N/A' }}</td>
                        <td>{{ $med?->categoria ?? 'General' }}</td>
                        <td>{{ ($med?->requiere_receta || $med?->tipo_controlado) ? 'Receta Retenida ISP' : 'Venta Directa' }}</td>
                        <td class="font-bold">{{ $lote->lote_codigo }}</td>
                        <td class="text-center">{{ $lote->ubicacion }}</td>
                        <td class="text-right font-bold">{{ $lote->cantidad }} u.</td>
                        <td class="text-right">${{ number_format($valorLote, 0, ',', '.') }}</td>
                        <td class="text-center">{{ $lote->fecha_vencimiento?->format('d-m-Y') }}</td>
                        <td class="text-center font-bold {{ !$lote->activo || $dias <= 0 ? 'text-red' : ($dias <= 30 ? 'text-amber' : 'text-green') }}">
                            @if(!$lote->activo)
                                DADO DE BAJA
                            @elseif($dias <= 0)
                                VENCIDO ({{ $dias }}d)
                            @elseif($dias <= 30)
                                POR VENCER ({{ $dias }}d)
                            @else
                                VIGENTE ({{ $dias }}d)
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" class="text-center text-muted">Sin lotes registrados para el filtro seleccionado.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @endif

    @if(in_array('isp', $secciones, true))
        <div class="section-title">{{ $secNum++ }}. Libro Oficial de Control ISP — Psicotrópicos y Estupefacientes (D.S. N° 404/405)</div>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Folio Receta</th>
                    <th>Fecha / Hora</th>
                    <th>Medicamento Controlado</th>
                    <th>Lote</th>
                    <th class="text-center">Cant.</th>
                    <th>RUN Paciente</th>
                    <th>RUN Médico</th>
                    <th>Q.F. Autorizador</th>
                    <th class="text-center">Estado</th>
                    <th>Sello SHA-256 / Observación</th>
                </tr>
            </thead>
            <tbody>
                @forelse($registrosIsp as $r)
                    <tr>
                        <td class="font-bold">{{ $r->folio_receta }}</td>
                        <td>{{ ($r->fecha_autorizacion ?? $r->created_at)?->format('d-m-Y H:i') }}</td>
                        <td class="font-bold">{{ $r->medicamento?->nombre_comercial }}</td>
                        <td>{{ $r->lote?->lote_codigo ?? 'S/L' }}</td>
                        <td class="text-center font-bold">{{ $r->cantidad }}</td>
                        <td>{{ $r->rut_paciente }}</td>
                        <td>{{ $r->rut_medico }}</td>
                        <td>{{ $r->quimicoAutorizador?->nombre_completo ?? 'Sin firma Q.F.' }}</td>
                        <td class="text-center font-bold">{{ $r->estado }}</td>
                        <td class="text-muted">
                            @if($r->estado === 'RECHAZADO')
                                {{ $r->motivo_rechazo ?? 'Rechazo sanitario' }}
                            @else
                                {{ $r->hash_integridad ? substr($r->hash_integridad, 0, 22).'...' : 'Verificado' }}
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" class="text-center text-muted">Sin registros ISP en el período seleccionado.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @endif

    @if(in_array('auditoria', $secciones, true) && isset($auditLogs))
        <div class="section-title">{{ $secNum++ }}. Bitácora de Auditoría — Inicios de Sesión y Modificaciones del Sistema</div>
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 13%;">Fecha / Hora</th>
                    <th style="width: 13%;">Categoría</th>
                    <th style="width: 16%;">Evento</th>
                    <th style="width: 16%;">Funcionario</th>
                    <th style="width: 28%;">Detalle Operacional</th>
                    <th style="width: 14%;">Terminal / Sello</th>
                </tr>
            </thead>
            <tbody>
                @forelse(collect($auditLogs)->take(120) as $doc)
                    @php
                        $evCode = (string) ($doc['evento'] ?? 'EVENTO');
                    @endphp
                    <tr>
                        <td>{{ isset($doc['marca_tiempo']) ? \Carbon\Carbon::parse($doc['marca_tiempo'])->timezone(config('app.timezone', 'America/Santiago'))->format('d-m-Y H:i:s') : '—' }}</td>
                        <td class="font-bold">{{ isset($auditService) ? $auditService->getCategoryLabel($evCode) : 'Operación' }}</td>
                        <td>{{ str_replace('_', ' ', $evCode) }}</td>
                        <td>{{ $doc['usuario_qf']['nombre'] ?? 'Sistema' }} ({{ $doc['usuario_qf']['rut'] ?? 'N/A' }})</td>
                        <td class="text-muted">{{ isset($auditService) ? $auditService->formatEventDetails($doc) : '' }}</td>
                        <td>{{ $doc['contexto_red']['ip_origen'] ?? '127.0.0.1' }} • {{ isset($doc['hash_bloque']) ? substr($doc['hash_bloque'], 0, 10).'...' : '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center text-muted">Sin registros de auditoría en el período seleccionado.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @endif

    <table class="signatures">
        <tr>
            <td>
                <div class="sig-line"></div>
                <div class="font-bold">Firma y Timbre Director Técnico (Q.F.)</div>
                <div class="text-muted">Responsable Sanitario D.S. N° 466 / ISP de Chile</div>
            </td>
            <td>
                <div class="sig-line"></div>
                <div class="font-bold">Firma Administración y Control de Caja</div>
                <div class="text-muted">Respaldo Tributario SII y Liquidación de Convenios</div>
            </td>
        </tr>
    </table>
</body>
</html>
