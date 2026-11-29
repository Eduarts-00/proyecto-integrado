<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $sale->nombre_documento }} {{ $sale->folio_documento }}</title>
    <style>
        @page { margin: 16mm; }
        body { color: #0f172a; font: 10pt/1.45 "DejaVu Sans", sans-serif; }
        header { border-bottom: 1px solid #cbd5e1; padding-bottom: 10px; }
        header strong { color: #1e3a8a; font-size: 12pt; }
        h1 { margin: 5px 0 8px; font-size: 17pt; }
        p { margin: 3px 0; }
        section { margin-top: 14px; }
        table { width: 100%; border-collapse: collapse; margin: 16px 0; }
        thead { background-color: #eff4fb; }
        th, td { padding: 6px 8px; border-bottom: 1px solid #e2e8f0; text-align: left; vertical-align: top; }
        th:last-child, td:last-child { text-align: right; }
        tfoot th, tfoot td { border-bottom: 0; }
        tfoot tr:last-child { background-color: #eff4fb; }
        .product-code { display: block; color: #475569; }
        .notice { color: #475569; font-size: 9pt; }
    </style>
</head>
<body>
    @include('comprobantes.detalle')
    <p class="notice">Comprobante interno sin validez tributaria.</p>
</body>
</html>
