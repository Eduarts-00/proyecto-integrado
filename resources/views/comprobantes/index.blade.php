@extends('layouts.app')

@section('title', 'Boletas y facturas — FarmaNet Pro')

@section('content')
<section class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-extrabold text-slate-900">Boletas y facturas</h1>
            <p class="mt-1 text-sm text-slate-500">Historial de comprobantes internos de venta.</p>
        </div>
        <a href="{{ route('comprobantes.export', $filters) }}"
           class="rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-800">Exportar Excel</a>
    </div>

    <form method="GET" action="{{ route('comprobantes.index') }}" class="grid items-end gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-5">
        <label class="block text-xs font-bold text-slate-700">
            Escanear o buscar folio
            <input type="search" name="folio" maxlength="14" inputmode="search" autocomplete="off" value="{{ $filters['folio'] ?? '' }}" placeholder="FNP-000001"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-mono-code font-normal">
        </label>
        <label class="block text-xs font-bold text-slate-700">
            Documento
            <select name="documento" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
                <option value="">Todos</option>
                <option value="BOLETA" @selected(($filters['documento'] ?? '') === 'BOLETA')>Boleta interna</option>
                <option value="FACTURA" @selected(($filters['documento'] ?? '') === 'FACTURA')>Factura interna</option>
            </select>
        </label>
        <label class="block text-xs font-bold text-slate-700">
            Desde
            <input type="date" name="desde" value="{{ $filters['desde'] ?? '' }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
        </label>
        <label class="block text-xs font-bold text-slate-700">
            Hasta
            <input type="date" name="hasta" value="{{ $filters['hasta'] ?? '' }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
        </label>
        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" class="rounded-lg bg-blue-800 px-3 py-2 text-xs font-bold text-white">Buscar</button>
            <a href="{{ route('comprobantes.index') }}" class="text-xs font-semibold text-slate-600 underline">Limpiar</a>
        </div>
    </form>

    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="w-full min-w-[620px] text-left text-xs">
            <thead class="border-b border-slate-200 bg-slate-50 text-slate-600">
                <tr>
                    @foreach(['Folio', 'Fecha', 'Documento', 'Operador', 'Total', 'Comprobante'] as $label)
                        <th scope="col" class="px-4 py-3">{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($sales as $sale)
                    <tr>
                        <td class="whitespace-nowrap px-4 py-3 font-mono-code font-bold">{{ $sale->folio_documento }}</td>
                        <td class="whitespace-nowrap px-4 py-3">{{ $sale->fecha_venta->format('d-m-Y H:i') }}</td>
                        <td class="px-4 py-3">{{ $sale->nombre_documento }}</td>
                        <td class="px-4 py-3">{{ $sale->usuario?->nombre_completo ?? '—' }}</td>
                        <td class="px-4 py-3 font-bold">${{ number_format($sale->total, 0, ',', '.') }}</td>
                        <td class="px-4 py-3"><a class="font-bold text-blue-800 underline" href="{{ route('comprobantes.show', $sale) }}">Ver e imprimir</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No hay comprobantes que coincidan con la búsqueda.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $sales->links() }}
</section>
@endsection
