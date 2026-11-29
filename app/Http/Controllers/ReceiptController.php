<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Services\ExcelExportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReceiptController extends Controller
{
    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $sales = $this->sales($request, $filters)->paginate(25)->withQueryString();

        return view('comprobantes.index', compact('sales', 'filters'));
    }

    public function show(Request $request, int $venta)
    {
        $sale = $this->sales($request, [])->with('detalles.medicamento')->findOrFail($venta);

        return view('comprobantes.show', [
            'sale' => $sale,
            'paper' => $request->query('papel') === '58' ? 58 : 80,
        ]);
    }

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
