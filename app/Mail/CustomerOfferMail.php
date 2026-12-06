<?php

namespace App\Mail;

use App\Models\Customer;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * ============================================================================
 * CORREO DE CAMPAÑA DE FIDELIZACIÓN: CustomerOfferMail
 * ============================================================================
 * Despacha beneficios y ofertas exclusivas únicamente a afiliados activos que
 * otorgaron su consentimiento expreso (Opt-in Ley N° 19.628 / Ley N° 21.719).
 */
class CustomerOfferMail extends Mailable
{
    public function __construct(
        public readonly Customer $customer,
        public readonly string $tituloOferta,
        public readonly string $detalleOferta,
        public readonly ?string $vigenciaTexto = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "{$this->tituloOferta} · Club FarmaNet Pro",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'clientes.correo-oferta',
            with: [
                'customer' => $this->customer,
                'tituloOferta' => $this->tituloOferta,
                'detalleOferta' => $this->detalleOferta,
                'vigenciaTexto' => $this->vigenciaTexto,
            ],
        );
    }
}
