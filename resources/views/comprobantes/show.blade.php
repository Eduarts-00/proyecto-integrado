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
        .receipt-email { width: min(100% - 2rem, 39rem); margin: 0 auto 1rem; padding: .8rem 1rem; background: white; border: 1px solid #cbd5e1; border-radius: 8px; }
        .receipt-email h2 { margin: 0; color: #1e3a8a; font-size: 1rem; }
        .receipt-email form { margin-top: .7rem; }
        .receipt-email label { display: block; font-weight: 650; }
        .receipt-email-controls { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: .25rem; }
        .receipt-email input { flex: 1 1 13rem; min-width: 0; padding: .45rem .6rem; border: 1px solid #94a3b8; border-radius: 6px; font: inherit; }
        .receipt-email button { padding: .45rem .75rem; border: 1px solid #1e40af; border-radius: 6px; background: #1e40af; color: white; font: inherit; font-weight: 650; cursor: pointer; }
        .receipt-email-success { color: #166534; }
        .receipt-email-error { color: #991b1b; }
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
            .actions, .receipt-email { display: none; }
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
            <a href="{{ $sale->urlComprobante($width) }}"
               @if($paper === $width) aria-current="page" @endif>{{ $width }} mm</a>
        @endforeach
        <button type="button" onclick="window.print()">Imprimir</button>
        <a href="{{ URL::signedRoute('comprobantes.pdf', ['venta' => $sale]) }}">Descargar PDF</a>
    </nav>

    <section class="receipt-email" aria-labelledby="receipt-email-title">
        <h2 id="receipt-email-title">Enviar por correo</h2>
        @if(session('receipt_email_success'))
            <p class="receipt-email-success" role="status">{{ session('receipt_email_success') }}</p>
        @endif
        @if(session('receipt_email_error'))
            <p class="receipt-email-error" role="alert">{{ session('receipt_email_error') }}</p>
        @endif

        @include('comprobantes.formulario-correo')
    </section>

    @if($sale->estado_envio_factura !== null)
        <section class="receipt-email" aria-labelledby="invoice-delivery-title">
            <h2 id="invoice-delivery-title">Copia para administración</h2>
            @if($sale->estado_envio_factura === 'ENVIADA')
                <p class="receipt-email-success" role="status">{{ $sale->tipo_documento === 'FACTURA' ? 'Factura' : 'Boleta' }} enviada al correo del administrador.</p>
            @else
                <p class="receipt-email-error" role="status">{{ session('invoice_delivery_error', 'Envío al administrador pendiente.') }}</p>
                <form method="post" action="{{ URL::signedRoute('comprobantes.factura.email', ['venta' => $sale, 'papel' => $paper]) }}">
                    @csrf
                    <button type="submit">Reintentar envío al administrador</button>
                </form>
            @endif
        </section>
    @endif

    <main class="receipt">
        @include('comprobantes.detalle')

        <footer>
            <div class="barcode"><x-receipt-barcode :folio="$sale->folio_documento" /></div>
            <p>{{ $sale->folio_documento }}</p>
            <p>Comprobante interno sin validez tributaria.</p>
        </footer>
    </main>
</body>
</html>
