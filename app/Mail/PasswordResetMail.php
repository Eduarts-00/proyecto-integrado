<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * ============================================================================
 * CORREO DE SEGURIDAD INSTITUCIONAL: PasswordResetMail
 * ============================================================================
 * Envía el código OTP de 6 dígitos (y enlace alternativo de un solo uso) para
 * verificar la identidad del funcionario antes de restablecer su contraseña.
 */
class PasswordResetMail extends Mailable
{
    public function __construct(
        public readonly User $user,
        public readonly string $otpCode,
        public readonly string $resetUrl,
        public readonly int $expireMinutes = 15,
        public readonly string $ipSolicitante = '127.0.0.1',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Código de seguridad {$this->otpCode} · Recuperación FarmaNet Pro",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'auth.correo-recuperacion',
            with: [
                'user' => $this->user,
                'otpCode' => $this->otpCode,
                'resetUrl' => $this->resetUrl,
                'expireMinutes' => $this->expireMinutes,
                'ipSolicitante' => $this->ipSolicitante,
            ],
        );
    }
}
