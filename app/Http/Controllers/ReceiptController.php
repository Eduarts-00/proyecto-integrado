<?php

namespace App\Http\Controllers;

use App\Mail\ReceiptMail;
use App\Models\Sale;
use App\Services\AuditLogService;
use App\Services\ExcelExportService;
use App\Services\InvoiceDelivery;
use App\Services\ReceiptPdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * ============================================================================
 * CONTROLADOR DE COMPROBANTES DE VENTA: ReceiptController
 * ============================================================================
 * Gestiona la consulta, impresión térmica y exportación de boletas y facturas:
 * - BLOQUE 1 (index): Historial paginado de comprobantes con filtro por folio, tipo y fechas.
 * - BLOQUE 2 (show): Vista de comprobante individual adaptable a papel térmico de 58 mm u 80 mm.
 * - BLOQUE 3 (export): Exportación del historial filtrado a Microsoft Excel (.xlsx).
 * - BLOQUE 4 (filters, sales): Validación de filtros y aislamiento por operador (el Administrador
 *   visualiza todos los comprobantes; los demás roles solo consultan sus propias ventas).
 */
class ReceiptController extends Controller
{
    // BLOQUE 1: Listado paginado de boletas y facturas internas
    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $sales = $this->sales($request, $filters)->paginate(25)->withQueryString();

        return view('comprobantes.index', compact('sales', 'filters'));
    }

    // BLOQUE 2: Visualización e impresión térmica (58 mm / 80 mm) de un comprobante con protección Anti-IDOR
    public function show(Request $request, int $venta, AuditLogService $auditLogService)
    {
        return view('comprobantes.show', [
            'sale' => $this->receipt($request, $venta, $auditLogService),
            'paper' => $request->query('papel') === '58' ? 58 : 80,
        ]);
    }

    public function downloadPdf(Request $request, int $venta, AuditLogService $auditLogService, ReceiptPdf $pdf): Response
    {
        $sale = $this->receipt($request, $venta, $auditLogService);

        return response($pdf->render($sale), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$sale->folio_documento.'.pdf"',
        ]);
    }

    public function sendEmail(Request $request, int $venta, AuditLogService $auditLogService): RedirectResponse
    {
        $sale = $this->receipt($request, $venta, $auditLogService);
        $paper = $request->query('papel') === '58' ? 58 : 80;
        $redirect = redirect()->to($sale->urlComprobante($paper));

        $validator = Validator::make($request->only('email'), [
            'email' => ['required', 'email:rfc', 'max:254'],
        ], [
            'email.required' => 'Indica el correo del destinatario.',
            'email.email' => 'Ingresa un correo electrónico válido.',
            'email.max' => 'El correo no puede superar los 254 caracteres.',
        ]);

        if ($validator->fails()) {
            return $redirect->withErrors($validator, 'receiptEmail');
        }

        if (! ReceiptMail::deliveryEnabled()) {
            return $redirect->with('receipt_email_error', 'El remitente de FarmaNet Pro aún no está configurado. Puedes descargar el comprobante en PDF.');
        }

        try {
            Mail::to($validator->validated()['email'])->send(new ReceiptMail($sale));
        } catch (TransportExceptionInterface) {
            return $redirect->with('receipt_email_error', 'No se pudo enviar el comprobante. Revisa la configuración del correo o inténtalo nuevamente.');
        }

        $auditLogService->recordSecurityEvent('COMPROBANTE_ENVIADO_CORREO', [
            'id_venta' => $sale->getKey(),
        ], $request->user());

        return $redirect->with('receipt_email_success', 'Comprobante enviado por correo.');
    }

    public function retryInvoiceEmail(
        Request $request,
        int $venta,
        AuditLogService $auditLogService,
        InvoiceDelivery $delivery,
    ): RedirectResponse {
        $sale = $this->receipt($request, $venta, $auditLogService);
        abort_unless($sale->tipo_documento === 'FACTURA' && $sale->estado_envio_factura !== null, 404);

        $paper = $request->query('papel') === '58' ? 58 : 80;
        $redirect = redirect()->to($sale->urlComprobante($paper));

        return $delivery->send($sale)
            ? $redirect
            : $redirect->with('invoice_delivery_error', 'El envío sigue pendiente. Revisa el correo de la farmacia e inténtalo nuevamente.');
    }

    private function receipt(Request $request, int $venta, AuditLogService $auditLogService): Sale
    {
        $sale = $this->sales($request, [])->with('detalles.medicamento')->find($venta);

        if (! $sale) {
            // Si la venta existe en la base de datos pero pertenece a otro operador, registrar intento IDOR
            if (Sale::whereKey($venta)->exists()) {
                $auditLogService->recordSecurityEvent('BLOQUEO_IDOR_COMPROBANTE_AJENO', [
                    'id_venta_intentada' => $venta,
                    'url_intentada' => $request->path(),
                    'detalle' => 'Intento bloqueado de consultar un comprobante de otro operador cambiando el ID en la URL',
                ], $request->user());
            }

            abort(404);
        }

        return $sale;
    }

    // BLOQUE 3: Exportación a Excel (.xlsx) del historial de comprobantes
    public function export(Request $request, ExcelExportService $excel): BinaryFileResponse
    {
        $rows = [];
        $totals = [0.0, 0.0, 0.0, 0.0];

        foreach ($this->sales($request, $this->filters($request))->lazy(500) as $sale) {
            $recipient = $sale->receptor_documento;
            $amounts = [$sale->subtotal, $sale->descuento_total, $sale->iva, $sale->total];
            $rows[] = [
                $sale->folio_documento,
                $sale->nombre_documento,
                $sale->fecha_venta->format('d-m-Y H:i'),
                $sale->usuario?->nombre_completo ?? '',
                $recipient['rut'] ?? '',
                $recipient['razon_social'] ?? '',
                $sale->estado,
                ...$amounts,
            ];
            foreach ($amounts as $index => $amount) {
                $totals[$index] += $amount;
            }
        }

        $file = $excel->generateXlsx([[
            'title' => 'Historial de comprobantes',
            'subtitle' => 'FarmaNet Pro · Comprobantes internos',
            'headers' => ['Folio', 'Documento', 'Fecha', 'Operador', 'RUT receptor', 'Razón social', 'Estado', 'Subtotal', 'Descuento', 'IVA', 'Total'],
            'widths' => [18, 20, 20, 26, 18, 30, 16, 15, 15, 15, 15],
            'rows' => $rows,
            'currency_cols' => [7, 8, 9, 10],
            'summary_rows' => [['TOTAL', '', '', '', '', '', '', ...$totals]],
        ]]);

        return response()->download($file, 'FarmaNet_Comprobantes_' . today()->format('Y-m-d') . '.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    // BLOQUE 4: Validación de parámetros de búsqueda y construcción de consulta SQL
    private function filters(Request $request): array
    {
        $rules = [
            'folio' => ['nullable', 'string', 'regex:/\A(?:FNP-)?[0-9]{1,10}\z/i'],
            'documento' => ['nullable', 'in:BOLETA,FACTURA'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ];
        if ($request->filled('desde')) {
            $rules['hasta'][] = 'after_or_equal:desde';
        }

        return $request->validate($rules);
    }

    private function sales(Request $request, array $filters): Builder
    {
        $query = Sale::query()->with(['usuario', 'convenio'])->latest('fecha_venta')->orderByDesc('id_venta');
        $user = $request->user();

        if ($user->role !== 'administrador') {
            $query->where('id_usuario', $user->id_usuario);
        }

        if ($folio = $filters['folio'] ?? null) {
            $query->whereKey((int) preg_replace('/\AFNP-/i', '', $folio));
        }
        if ($type = $filters['documento'] ?? null) {
            $query->where('tipo_documento', $type);
        }
        if ($from = $filters['desde'] ?? null) {
            $query->whereDate('fecha_venta', '>=', $from);
        }
        if ($to = $filters['hasta'] ?? null) {
            $query->whereDate('fecha_venta', '<=', $to);
        }

        return $query;
    }
}
