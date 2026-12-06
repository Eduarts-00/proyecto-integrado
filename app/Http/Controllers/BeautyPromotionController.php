<?php

namespace App\Http\Controllers;

use App\Models\BeautyPromotion;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ============================================================================
 * CONTROLADOR DE PROMOCIONES COMERCIALES: BeautyPromotionController
 * ============================================================================
 * Permite al Administrador General configurar los días de vigencia y el estado
 * de la promoción 2x1 para productos de cuidado personal y belleza.
 */
class BeautyPromotionController extends Controller
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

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

        $activa = $request->boolean('activa');
        $dias = array_values(array_map('intval', $data['dias']));

        BeautyPromotion::current()->update([
            'activa' => $activa,
            'dias' => $dias,
        ]);

        $this->auditLogService->recordSecurityEvent('ACTUALIZACION_PROMOCION_BELLEZA', [
            'activa' => $activa,
            'dias_iso' => $dias,
        ], $request->user());

        return redirect()->route('promociones.edit')->with('success', 'Promoción 2x1 actualizada.');
    }
}
