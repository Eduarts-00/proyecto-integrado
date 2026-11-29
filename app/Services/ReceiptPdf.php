<?php

namespace App\Services;

use App\Models\Sale;
use Dompdf\Dompdf;
use Dompdf\Options;

class ReceiptPdf
{
    public function render(Sale $sale): string
    {
        $options = new Options();
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);

        $pdf = new Dompdf($options);
        $pdf->setPaper('A4');
        $pdf->loadHtml(view('comprobantes.pdf', compact('sale'))->render(), 'UTF-8');
        $pdf->render();

        return $pdf->output();
    }
}
