<?php

namespace App\Services;

use App\Mail\ReceiptMail;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class InvoiceDelivery
{
    public function send(Sale $sale): bool
    {
        try {
            $sent = DB::transaction(function () use ($sale) {
                $invoice = Sale::query()->lockForUpdate()->findOrFail($sale->getKey());
                if ($invoice->tipo_documento !== 'FACTURA' || $invoice->estado_envio_factura === null) {
                    return false;
                }
                if ($invoice->estado_envio_factura === 'ENVIADA') {
                    return true;
                }

                $recipient = config('mail.invoice_recipient');
                if (! is_string($recipient) || ! filter_var($recipient, FILTER_VALIDATE_EMAIL) || ! ReceiptMail::deliveryEnabled()) {
                    return false;
                }

                $invoice->load(['usuario', 'detalles.medicamento']);
                Mail::to($recipient)->send(new ReceiptMail($invoice, internalCopy: true));
                $invoice->update(['estado_envio_factura' => 'ENVIADA']);

                return true;
            });

            if ($sent) {
                $sale->estado_envio_factura = 'ENVIADA';
            }

            return $sent;
        } catch (Throwable $error) {
            Log::warning('Envío de factura interna pendiente', [
                'id_venta' => $sale->getKey(),
                'error_type' => $error::class,
            ]);

            return false;
        }
    }
}
