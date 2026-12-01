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
            <div>
                <label class="block text-xs font-semibold text-slate-700">
                    {{ $label }}
                    <input name="receptor[{{ $field }}]"
                           value="{{ old('receptor.' . $field) }}"
                           @if($field === 'rut') data-rut-input minlength="11" maxlength="12" placeholder="Ej: 12.345.678-5" @else minlength="2" maxlength="{{ $length }}" @endif
                           required
                           class="mt-1 w-full rounded-md border {{ $errors->has('receptor.' . $field) ? '!border-red-500 !bg-red-50/50 !text-red-900' : 'border-slate-300' }} bg-white px-2.5 py-1.5 font-normal {{ $field === 'rut' ? 'font-mono-code' : '' }}">
                </label>
                @if($errors->has('receptor.' . $field))
                    <p data-field-error="1" data-field-error-for="receptor[{{ $field }}]" class="mt-1 text-[11px] font-semibold text-red-600 leading-snug">
                        ✕ {{ $errors->first('receptor.' . $field) }}
                    </p>
                @endif
            </div>
        @endforeach
    </fieldset>
</div>
