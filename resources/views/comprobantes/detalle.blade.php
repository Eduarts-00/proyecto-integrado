<header>
    <strong>FarmaNet Pro</strong>
    <h1>{{ $sale->nombre_documento }} {{ $sale->folio_documento }}</h1>
    <p>{{ $sale->fecha_venta->format('d-m-Y H:i') }} · {{ $sale->estado }}</p>
    <p>Operador {{ $sale->usuario?->nombre_completo ?? '—' }}</p>
    @if($sale->cliente)
        <p>Cliente {{ $sale->cliente->nombre_completo }} ({{ $sale->cliente->rut }})</p>
    @endif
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
