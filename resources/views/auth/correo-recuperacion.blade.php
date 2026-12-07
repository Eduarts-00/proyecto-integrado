<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Código de Recuperación · FarmaNet Pro</title>
</head>
<body style="margin:0;padding:24px;background-color:#f8fafc;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:580px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;">
        <tr>
            <td style="background:#0f172a;color:#ffffff;padding:22px 26px;">
                <strong style="font-size:12px;color:#93c5fd;text-transform:uppercase;letter-spacing:0.8px;">Centro de Seguridad · FarmaNet Pro</strong>
                <h1 style="margin:6px 0 0;font-size:20px;">Código de Verificación de Identidad</h1>
            </td>
        </tr>
        <tr>
            <td style="padding:26px;font-size:14px;line-height:1.6;">
                <p style="margin-top:0;">Hola <strong>{{ $user->nombre_completo }}</strong> ({{ $user->rut }}),</p>
                <p>Ingresa el siguiente código de 6 dígitos en la pantalla de recuperación de <strong>FarmaNet Pro</strong> para crear tu nueva contraseña:</p>

                <div style="margin:22px 0;padding:18px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:12px;text-align:center;">
                    <div style="font-size:11px;font-weight:bold;text-transform:uppercase;color:#1e40af;letter-spacing:1px;margin-bottom:6px;">Código de un solo uso</div>
                    <div style="font-family:'Courier New',monospace;font-size:32px;font-weight:bold;letter-spacing:8px;color:#0f172a;">
                        {{ substr($otpCode, 0, 3) }} {{ substr($otpCode, 3, 3) }}
                    </div>
                </div>

                <p style="font-size:12.5px;color:#475569;">
                    Este código es válido por <strong>{{ $expireMinutes }} minutos</strong> (IP solicitante: {{ $ipSolicitante }}). También puedes continuar directamente desde este botón:
                </p>

                <div style="margin:18px 0;text-align:center;">
                    <a href="{{ $resetUrl }}"
                       style="display:inline-block;padding:11px 22px;background-color:#1e40af;color:#ffffff;font-weight:bold;font-size:13px;text-decoration:none;border-radius:8px;">
                        Continuar al Cambio de Contraseña
                    </a>
                </div>

                <p style="margin-bottom:0;font-size:12px;color:#64748b;">
                    Si no solicitaste este cambio, ignora este correo; tu cuenta permanece protegida.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
