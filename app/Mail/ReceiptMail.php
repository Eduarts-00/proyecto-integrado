<?php

namespace App\Mail;

use App\Models\Sale;
use App\Services\ReceiptPdf;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ReceiptMail extends Mailable
{
    public function __construct(
        private readonly Sale $sale,
        private readonly bool $internalCopy = false,
    ) {}

    public function envelope(): Envelope
    {
        $document = $this->sale->nombre_documento;
        $prefix = $this->internalCopy ? 'Copia de '.mb_strtolower($document) : $document;

        return new Envelope(subject: "{$prefix} {$this->sale->folio_documento} · FarmaNet Pro");
    }

    public function content(): Content
    {
        return new Content(
            view: 'comprobantes.correo',
            with: ['sale' => $this->sale, 'internalCopy' => $this->internalCopy],
        );
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(
                fn () => app(ReceiptPdf::class)->render($this->sale),
                $this->sale->folio_documento.'.pdf',
            )->withMime('application/pdf'),
        ];
    }

    public static function deliveryEnabled(): bool
    {
        $mailer = config('mail.mailers.'.config('mail.default'), []);
        $transport = $mailer['transport'] ?? null;
        if ($transport === 'smtp' && ($mailer['host'] ?? '') === 'smtp.gmail.com') {
            return filled($mailer['password'] ?? null) || filled($mailer['url'] ?? null);
        }

        return in_array($transport, ['smtp', 'ses', 'postmark', 'sendmail'], true);
    }
}
