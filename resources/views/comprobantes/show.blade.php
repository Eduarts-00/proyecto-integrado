<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $sale->nombre_documento }} {{ $sale->folio_documento }} — FarmaNet Pro</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef2f7; color: #101823; font: 14px/1.45 system-ui, sans-serif; }
        .actions { display: flex; flex-wrap: wrap; align-items: center; gap: .65rem; max-width: 42rem; padding: 1rem; margin: auto; }
        .actions a, .actions button { display: inline-block; border-radius: 6px; border: 1px solid #cbd5e1; padding: .45rem .7rem; color: #1e3a8a; background: white; font: inherit; font-weight: 650; text-decoration: none; }
        .actions [aria-current], .actions button { background: #1e40af; border-color: #1e40af; color: white; cursor: pointer; }
        .receipt { width: min(100% - 2rem, 39rem); margin: 0 auto 2rem; padding: 1.5rem; background: white; border-radius: 8px; }
        header, footer { text-align: center; }
        h1 { margin: .25rem 0; font-size: 1.3rem; }
        p { margin: .2rem 0; overflow-wrap: anywhere; }
        section { margin: .75rem 0; padding: .65rem 0; border-block: 1px dashed currentColor; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: .3em 0; vertical-align: top; }
        td:first-child { padding-right: .35em; overflow-wrap: anywhere; }
        th:last-child, td:last-child { text-align: right; white-space: nowrap; }
        thead, tfoot { border-block: 1px solid currentColor; }
        .product-code { display: block; font-size: .84em; }
        .barcode { width: min(100%, 65mm); margin: .7rem auto .25rem; }
        .barcode svg { display: block; width: 100%; height: auto; }
        @media print {
            @page { size: auto; margin: 2mm; }
            body { color: #000; background: white; font: {{ $paper === 58 ? '9.5' : '11' }}px/1.3 Arial, sans-serif; }
            .actions { display: none; }
            .receipt { width: {{ $paper === 58 ? '50' : '72' }}mm; max-width: 100%; margin: 0 auto; padding: 0; }
            h1 { font-size: 1.18em; }
            tr, section, footer { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <nav class="actions" aria-label="Opciones de impresión">
        <a href="{{ route('comprobantes.index') }}">Historial</a>
        <a href="{{ route('pos.index') }}">Punto de venta</a>
        @foreach([58, 80] as $width)
            <a href="{{ route('comprobantes.show', ['venta' => $sale, 'papel' => $width]) }}"
               @if($paper === $width) aria-current="page" @endif>{{ $width }} mm</a>
        @endforeach
        <button type="button" onclick="window.print()">Imprimir / Guardar PDF</button>
    </nav>

    <main class="receipt">
        <header>
            <strong>FarmaNet Pro</strong>
            <h1>{{ $sale->nombre_documento }} {{ $sale->folio_documento }}</h1>
            <p>{{ $sale->fecha_venta->format('d-m-Y H:i') }} · {{ $sale->estado }}</p>
            <p>Operador {{ $sale->usuario?->nombre_completo ?? '—' }}</p>
        </header>
        @if($recipient = $sale->receptor_documento)
            <section aria-label="Datos del receptor">
                <strong>{{ $recipient['razon_social'] }}</strong>
                <p>RUT {{ $recipient['rut'] }}</p>
                <p>{{ $recipient['giro'] }}</p>
                <p>{{ $recipient['direccion'] }} · {{ $recipient['comuna'] }}</p>
            </section>
        @endif

        <table aria-label="Detalle de la venta">
            <thead><tr><th scope="col">Producto</th><th scope="col">Cant.</th><th scope="col">Importe</th></tr></thead>
            <tbody>
                @forelse($sale->detalles as $line)
                    <tr>
                        <td>{{ $line->nombre_producto ?? $line->medicamento?->nombre_comercial ?? 'Producto ' . $line->id_medicamento }}
                            <small class="product-code">{{ $line->codigo_producto ?? $line->medicamento?->codigo_barras }}</small>
                        </td>
                        <td>{{ $line->cantidad }}</td>
                        <td>${{ number_format($line->subtotal_linea, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3">El registro histórico solo contiene los totales.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr><td colspan="2">Subtotal</td><td>${{ number_format($sale->subtotal, 0, ',', '.') }}</td></tr>
                <tr><td colspan="2">Descuento</td><td>−${{ number_format($sale->descuento_total, 0, ',', '.') }}</td></tr>
                <tr><td colspan="2">IVA incluido</td><td>${{ number_format($sale->iva, 0, ',', '.') }}</td></tr>
                <tr><th scope="row" colspan="2">Total</th><td><strong>${{ number_format($sale->total, 0, ',', '.') }}</strong></td></tr>
            </tfoot>
        </table>

        <footer>
            <div class="barcode"><x-receipt-barcode :folio="$sale->folio_documento" /></div>
            <p>{{ $sale->folio_documento }}</p>
            <p>Comprobante interno sin validez tributaria.</p>
        </footer>
    </main>
</body>
</html>
