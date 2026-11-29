<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        p { margin: .35rem 0; }
        section { margin: 1rem 0; }
        table { width: 100%; border-collapse: collapse; margin: 1rem 0; }
        th, td { padding: .45rem .35rem; border-bottom: 1px solid #dbe3ed; text-align: left; }
        th:last-child, td:last-child { text-align: right; }
        .product-code { display: block; font-size: .85em; }
    </style>
</head>
<body style="margin:0;padding:20px;color:#0f172a;background:#f4f6f9;font:15px/1.5 Arial,sans-serif">
    <div style="max-width:640px;margin:auto;padding:24px;background:#fff">
        @include('comprobantes.detalle')
        <p>Comprobante interno sin validez tributaria.</p>
    </div>
</body>
</html>
