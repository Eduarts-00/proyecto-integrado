<div class="space-y-2" data-checkout-document>
    <label class="block text-xs font-bold text-slate-700">
        Tipo de comprobante
        <select name="tipo_documento" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal">
            <option value="BOLETA" @selected(old('tipo_documento') !== 'FACTURA')>Boleta interna</option>
            <option value="FACTURA" @selected(old('tipo_documento') === 'FACTURA')>Factura interna</option>
        </select>
    </label>
    <fieldset data-invoice-fields @if(old('tipo_documento') !== 'FACTURA') hidden disabled @endif class="space-y-2 rounded-lg border border-slate-200 p-3">
        <legend class="px-1 text-xs font-bold text-slate-700">Datos del receptor</legend>
        @foreach(['rut' => ['RUT', 12], 'razon_social' => ['Razón social', 100], 'giro' => ['Giro', 100], 'direccion' => ['Dirección', 120], 'comuna' => ['Comuna', 60]] as $field => [$label, $length])
            <label class="block text-xs font-semibold text-slate-700">
                {{ $label }}
                <input name="receptor[{{ $field }}]" value="{{ old('receptor.' . $field) }}" maxlength="{{ $length }}" required
                       class="mt-1 w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 font-normal">
            </label>
        @endforeach
    </fieldset>
</div>
