<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $tituloOferta }} · Club FarmaNet Pro</title>
</head>
<body style="margin:0;padding:24px;background-color:#f8fafc;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">
        <tr>
            <td style="background:#0f172a;color:#ffffff;padding:20px 24px;">
                <strong style="font-size:16px;color:#93c5fd;">Club FarmaNet Pro</strong>
                <h1 style="margin:6px 0 0;font-size:20px;">{{ $tituloOferta }}</h1>
            </td>
        </tr>
        <tr>
            <td style="padding:24px;font-size:14px;line-height:1.6;">
                <p style="margin-top:0;">Hola <strong>{{ $customer->nombre_completo }}</strong>,</p>
                <p>{{ $detalleOferta }}</p>

                @if($customer->convenio && $customer->convenio->porcentaje_descuento > 0)
                    <div style="margin:16px 0;padding:12px 16px;background:#eff6ff;border-left:4px solid #1e40af;border-radius:6px;">
                        <strong>Tu convenio activo:</strong> {{ $customer->convenio->nombre_convenio }}
                        ({{ number_format($customer->convenio->porcentaje_descuento, 0) }}% de bonificación en productos adheridos).
                    </div>
                @endif

                @if($vigenciaTexto)
                    <p style="color:#475569;font-size:13px;"><strong>Vigencia:</strong> {{ $vigenciaTexto }}</p>
                @endif

                <p style="margin-bottom:0;">Presenta tu RUT (<strong>{{ $customer->rut }}</strong>) en cualquier terminal de FarmaNet Pro para aplicar tus beneficios.</p>
            </td>
        </tr>
        <tr>
            <td style="background:#f1f5f9;padding:14px 24px;font-size:11px;color:#64748b;line-height:1.45;">
                Recibes esta comunicación porque otorgaste tu consentimiento expreso en Club FarmaNet Pro
                @if($customer->fecha_consentimiento)
                    el {{ $customer->fecha_consentimiento->format('d-m-Y') }}
                @endif
                conforme a la Ley N° 19.628 / Ley N° 21.719 sobre Protección de Datos Personales.
                Puedes solicitar la revocación de suscripción comercial en cualquier momento en mesón o administración.
            </td>
        </tr>
    </table>
</body>
</html>
