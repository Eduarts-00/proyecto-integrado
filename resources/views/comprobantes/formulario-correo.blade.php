<form method="post" action="{{ URL::signedRoute('comprobantes.email', ['venta' => $sale, 'papel' => $paper]) }}">
    @csrf
    <label for="receipt-email-address" class="block font-bold">Correo del cliente</label>
    <div class="receipt-email-controls mt-1 flex flex-wrap gap-2">
        <input id="receipt-email-address" name="email" type="email" value="{{ old('email', $sale->cliente?->email) }}" autocomplete="off" maxlength="254" required
               placeholder="cliente@gmail.com"
               class="min-w-0 flex-1 rounded-lg border border-slate-400 bg-white px-2.5 py-2 text-slate-900">
        <button type="submit" class="rounded-lg bg-blue-800 px-3 py-2 font-bold text-white hover:bg-blue-900">{{ $sale->tipo_documento === 'FACTURA' ? 'Enviar factura' : 'Enviar boleta' }}</button>
    </div>
    @error('email', 'receiptEmail')
        <p class="receipt-email-error text-red-700" role="alert">{{ $message }}</p>
    @enderror
    @if(!\App\Mail\ReceiptMail::deliveryEnabled())
        <p class="mt-1 text-slate-600">El envío por correo requiere configurar un remitente.</p>
    @endif
</form>
