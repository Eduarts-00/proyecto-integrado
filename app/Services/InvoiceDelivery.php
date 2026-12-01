<?php

namespace App\Services;

use App\Mail\ReceiptMail;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Envía la copia de administración de una boleta o factura interna. */
class InvoiceDelivery
{
    public function send(Sale $sale): bool
    {
        try {
            $sent = DB::transaction(function () use ($sale) {
                $receipt = Sale::query()->lockForUpdate()->findOrFail($sale->getKey());
                if ($receipt->estado_envio_factura === null || ! in_array($receipt->tipo_documento, ['BOLETA', 'FACTURA'], true)) {
                    return false;
                }
                if ($receipt->estado_envio_factura === 'ENVIADA') {
                    return true;
                }

                $recipient = config('mail.invoice_recipient');
                if (! is_string($recipient) || ! filter_var($recipient, FILTER_VALIDATE_EMAIL) || ! ReceiptMail::deliveryEnabled()) {
                    return false;
                }

                $receipt->load(['usuario', 'detalles.medicamento']);
                Mail::to($recipient)->send(new ReceiptMail($receipt, internalCopy: true));
                $receipt->update(['estado_envio_factura' => 'ENVIADA']);

                return true;
            });

            if ($sent) {
                $sale->estado_envio_factura = 'ENVIADA';
            }

            return $sent;
        } catch (Throwable $error) {
            Log::warning('Envío de comprobante a administración pendiente', [
                'id_venta' => $sale->getKey(),
                'error_type' => $error::class,
            ]);

            return false;
        }
    }
}
