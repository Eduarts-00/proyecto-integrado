<?php

namespace App\Mail;

use App\Models\Sale;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ReceiptMail extends Mailable
{
    public function __construct(private readonly Sale $sale) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->sale->nombre_documento} {$this->sale->folio_documento} · FarmaNet Pro");
    }

    public function content(): Content
    {
        return new Content(
            view: 'comprobantes.correo',
            with: ['sale' => $this->sale],
        );
    }
}
