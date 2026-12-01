<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body style="padding:16px;color:#0f172a;font:15px/1.6 Arial,sans-serif">
    @if($internalCopy)
        <p>Estimada administración:</p>
        <p>Adjuntamos la {{ mb_strtolower($sale->nombre_documento) }} {{ $sale->folio_documento }}, emitida el {{ $sale->fecha_venta->format('d-m-Y') }}, para su registro.</p>
    @else
        <p>Estimado cliente:</p>
        <p>Adjuntamos el comprobante {{ $sale->folio_documento }}, correspondiente a su compra del {{ $sale->fecha_venta->format('d-m-Y') }}.</p>
        <p>Gracias por su preferencia.</p>
    @endif
    <p>Atentamente,<br><strong>FarmaNet Pro</strong></p>
</body>
</html>
