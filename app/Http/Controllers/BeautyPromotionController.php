<?php

namespace App\Http\Controllers;

use App\Models\BeautyPromotion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BeautyPromotionController extends Controller
{
    public function edit(): View
    {
        return view('promociones.belleza', [
            'promotion' => BeautyPromotion::current(),
            'days' => BeautyPromotion::DAYS,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'activa' => ['required', 'boolean'],
            'dias' => ['required', 'array', 'min:1', 'max:7'],
            'dias.*' => ['integer', 'distinct', 'between:1,7'],
        ], [
            'dias.required' => 'Selecciona al menos un día para la promoción.',
        ]);

        BeautyPromotion::current()->update([
            'activa' => $request->boolean('activa'),
            'dias' => array_map('intval', $data['dias']),
        ]);

        return redirect()->route('promociones.edit')->with('success', 'Promoción 2x1 actualizada.');
    }
}
