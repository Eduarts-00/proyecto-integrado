@extends('layouts.app')

@section('title', 'Promoción 2x1 en belleza · FarmaNet Pro')

@section('content')
<div class="mx-auto max-w-xl rounded-xl border border-slate-200 bg-white p-5 sm:p-7">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold text-slate-900">Promoción 2x1 en belleza</h1>
        <a href="{{ route('pos.index', ['tipo' => 'cuidado']) }}" class="text-sm font-semibold text-blue-800 underline">Volver al punto de venta</a>
    </div>
    <p class="mt-2 text-sm text-slate-600">Por cada dos unidades del mismo producto de belleza, se cobra una. Los días se calculan según la hora de Chile.</p>

    <form method="post" action="{{ route('promociones.update') }}" class="mt-5 space-y-5">
        @csrf
        @method('PUT')
        <input type="hidden" name="activa" value="0">
        <label class="flex items-center gap-2 text-sm font-semibold">
            <input type="checkbox" name="activa" value="1" @checked(old('activa', $promotion->activa))>
            Activar promoción
        </label>

        <fieldset>
            <legend class="font-semibold">Días de la semana</legend>
            <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3">
                @foreach($days as $value => $day)
                    <label class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm">
                        <input type="checkbox" name="dias[]" value="{{ $value }}" @checked(in_array($value, (array) old('dias', $promotion->dias)))>
                        {{ $day }}
                    </label>
                @endforeach
            </div>
            @error('dias')
                <p class="mt-2 text-sm text-red-700" role="alert">{{ $message }}</p>
            @enderror
        </fieldset>

        <button type="submit" class="rounded-lg bg-blue-800 px-4 py-2 font-semibold text-white hover:bg-blue-900">Guardar promoción</button>
    </form>
</div>
@endsection
