<?php

namespace App\Services;

use App\Models\BeautyPromotion;
use App\Models\HealthAgreement;
use App\Models\IspLog;
use App\Models\Medication;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * ============================================================================
 * SERVICIO TRANSACCIONAL DE VENTAS: SaleService (Motor POS, Copagos e ISP)
 * ============================================================================
 * Encapsula la lógica financiera y sanitaria del Punto de Venta:
 * - BLOQUE 1: Cálculo de copagos por convenio general y liquidación por Vademécum
 *   (desglosando monto neto afecto e IVA 19% según normativa SII).
 * - BLOQUE 2: Verificación de disponibilidad de stock en Vitrina.
 * - BLOQUE 3: Ejecución transaccional ACID de la venta (DB::transaction):
 *   valida autorización Q.F. para medicamentos controlados, crea la boleta,
 *   descuenta lotes por orden FEFO y sella el Libro Oficial ISP con SHA-256.
 */
class SaleService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly AuditLogService $auditLogService,
        private readonly InvoiceDelivery $administrativeDelivery,
    ) {}

    /**
     * Calcula subtotal, descuento por convenio, IVA (19% incluido) y copago final (CP-02).
     */
    public function calculateCopay(float $subtotal, ?HealthAgreement $convenio = null): array
    {
        $porcentaje = $convenio && $convenio->esta_vigente ? (float) $convenio->porcentaje_descuento : 0.0;
        $descuento = round($subtotal * ($porcentaje / 100), 0);
        $total = max(0.0, round($subtotal - $descuento, 0));
        $neto = round($total / 1.19, 0);
        $iva = round($total - $neto, 0);

        return [
            'subtotal' => round($subtotal, 0),
            'monto_afecto_convenio' => $porcentaje > 0 ? round($subtotal, 0) : 0.0,
            'monto_no_cubierto' => $porcentaje > 0 ? 0.0 : round($subtotal, 0),
            'items_cubiertos_count' => 0,
            'items_no_cubiertos_count' => 0,
            'porcentaje_descuento' => $porcentaje,
            'descuento_total' => $descuento,
            'neto' => $neto,
            'iva' => $iva,
            'total' => $total,
            'por_medicamento' => [],
        ];
    }

    /**
     * Liquidación real de Farmacia Privada por Vademécum:
     * Evalúa cada medicamento del carro contra el Vademécum del convenio seleccionado.
     * Solo los medicamentos adheridos al convenio reciben bonificación; el resto paga precio normal.
     *
     * @param  array<int, array{medicamento?: Medication, id_medicamento?: int, cantidad: int}>  $items
     */
    public function calculateCartCopay(array $items, ?HealthAgreement $convenio = null, bool $twoForOne = false): array
    {
        if ($convenio) {
            $convenio->loadMissing('medicamentos');
        }

        $subtotal = 0.0;
        $montoAfectoConvenio = 0.0;
        $montoNoCubierto = 0.0;
        $descuentoTotal = 0.0;
        $descuentoPromocion = 0.0;
        $itemsCubiertosCount = 0;
        $itemsNoCubiertosCount = 0;
        $porMedicamento = [];

        foreach ($items as $item) {
            $med = $item['medicamento'] ?? Medication::find((int) ($item['id_medicamento'] ?? 0));
            if (! $med) {
                continue;
            }

            $cantidad = max(1, (int) ($item['cantidad'] ?? 1));
            $brutoLinea = round($med->precio_unitario * $cantidad, 0);
            $pctMed = $convenio ? $convenio->obtenerPorcentajeParaMedicamento($med) : 0.0;
            $promocionLinea = $twoForOne && ! $med->es_medicamento
                ? round($med->precio_unitario * intdiv($cantidad, 2), 0)
                : 0.0;
            $descuentoLinea = round($brutoLinea * ($pctMed / 100), 0) + $promocionLinea;
            $copagoLinea = max(0.0, $brutoLinea - $descuentoLinea);
            $cubierto = $pctMed > 0;

            $subtotal += $brutoLinea;
            $descuentoTotal += $descuentoLinea;
            $descuentoPromocion += $promocionLinea;

            if ($cubierto) {
                $montoAfectoConvenio += $brutoLinea;
                $itemsCubiertosCount++;
            } else {
                $montoNoCubierto += $brutoLinea;
                $itemsNoCubiertosCount++;
            }

            $porMedicamento[$med->id_medicamento] = [
                'cubierto' => $cubierto,
                'porcentaje' => $pctMed,
                'subtotal_bruto' => $brutoLinea,
                'descuento' => $descuentoLinea,
                'descuento_promocion' => $promocionLinea,
                'total_copago' => $copagoLinea,
            ];
        }

        $total = max(0.0, round($subtotal - $descuentoTotal, 0));
        $neto = round($total / 1.19, 0);
        $iva = round($total - $neto, 0);
        $porcentajeConvenio = $convenio && $convenio->esta_vigente ? (float) $convenio->porcentaje_descuento : 0.0;

        return [
            'subtotal' => round($subtotal, 0),
            'monto_afecto_convenio' => round($montoAfectoConvenio, 0),
            'monto_no_cubierto' => round($montoNoCubierto, 0),
            'items_cubiertos_count' => $itemsCubiertosCount,
            'items_no_cubiertos_count' => $itemsNoCubiertosCount,
            'porcentaje_descuento' => $porcentajeConvenio,
            'descuento_total' => round($descuentoTotal, 0),
            'descuento_promocion' => round($descuentoPromocion, 0),
            'neto' => $neto,
            'iva' => $iva,
            'total' => $total,
            'por_medicamento' => $porMedicamento,
        ];
    }

    public function verifyStockAvailability(int $idMedicamento, int $cantidad): bool
    {
        $med = Medication::find($idMedicamento);
        if (! $med) {
            return false;
        }

        return $med->stock_vitrina >= $cantidad;
    }

    /**
     * Ejecuta la transacción completa de venta en mostrador (POS) bajo integridad ACID (CP-03, CP-04, CP-05).
     *
     * @param  array<int, array{id_medicamento: int, cantidad: int}>  $items
     * @param  array{id_registro?: int, qf_user_id?: int, pin_qf?: string, rut_paciente?: string, rut_medico?: string, folio_receta?: string}|null  $autorizacionIsp
     */
    public function executeTransaction(
        array $items,
        User $vendedor,
        ?int $idConvenio = null,
        ?array $autorizacionIsp = null,
        ?array $receptorFactura = null,
    ): Sale {
        if (empty($items)) {
            throw new RuntimeException('El carro de compras está vacío.', 422);
        }

        return DB::transaction(function () use ($items, $vendedor, $idConvenio, $autorizacionIsp, $receptorFactura) {
            $requiereControlIsp = false;
            $itemsConModelo = [];

            foreach ($items as $item) {
                $med = Medication::findOrFail((int) $item['id_medicamento']);
                $cantidad = (int) ($item['cantidad'] ?? 1);

                if ($cantidad <= 0) {
                    throw new RuntimeException('Cantidad inválida para ' . $med->nombre_comercial, 422);
                }

                if ($med->tipo_controlado || $med->requiere_receta) {
                    $requiereControlIsp = true;
                }

                $itemsConModelo[$med->id_medicamento] ??= ['medicamento' => $med, 'cantidad' => 0];
                $itemsConModelo[$med->id_medicamento]['cantidad'] += $cantidad;
            }

            $qfAutorizador = null;
            $registroIspExistente = null;

            if ($requiereControlIsp) {
                if (empty($autorizacionIsp)) {
                    throw new RuntimeException('Requiere Autorización Q.F.', 403);
                }

                if (! empty($autorizacionIsp['id_registro'])) {
                    $registroIspExistente = IspLog::where('id_registro', $autorizacionIsp['id_registro'])
                        ->where('estado', 'AUTORIZADO')
                        ->first();
                }

                if ($registroIspExistente) {
                    $qfAutorizador = $registroIspExistente->quimicoAutorizador;
                } else {
                    $qfUserId = $autorizacionIsp['qf_user_id'] ?? null;
                    $pinQf = $autorizacionIsp['pin_qf'] ?? '';
                    $rutPaciente = trim($autorizacionIsp['rut_paciente'] ?? '');
                    $rutMedico = trim($autorizacionIsp['rut_medico'] ?? '');
                    $folioReceta = trim($autorizacionIsp['folio_receta'] ?? '');

                    if (! $qfUserId || ! $pinQf || ! $rutPaciente || ! $rutMedico || ! $folioReceta) {
                        throw new RuntimeException('Requiere Autorización Q.F. con datos completos de receta retenida.', 403);
                    }

                    if (! RutValidator::validate($rutPaciente) || ! RutValidator::validate($rutMedico)) {
                        throw new RuntimeException('El RUN del paciente o del médico prescriptor no es válido (Módulo 11).', 422);
                    }

                    $qfAutorizador = User::with('rol')->find($qfUserId);
                    if (! $qfAutorizador || $qfAutorizador->role !== 'quimico_farmaceutico') {
                        throw new RuntimeException('El usuario autorizador no posee el rol de Químico Farmacéutico.', 403);
                    }

                    if (! $qfAutorizador->pin_qf || ! Hash::check($pinQf, $qfAutorizador->pin_qf)) {
                        throw new RuntimeException('PIN criptográfico del Químico Farmacéutico inválido.', 403);
                    }
                }
            }

            $convenio = $idConvenio ? HealthAgreement::with('medicamentos')->find($idConvenio) : null;
            $fecha = now();
            $twoForOne = BeautyPromotion::current()->activeOn($fecha);
            $liquidacion = $this->calculateCartCopay($itemsConModelo, $convenio, $twoForOne);

            $venta = Sale::create([
                'id_usuario' => $vendedor->id_usuario,
                'id_convenio' => $convenio?->id_convenio,
                'fecha_venta' => $fecha,
                'subtotal' => $liquidacion['subtotal'],
                'descuento_total' => $liquidacion['descuento_total'],
                'iva' => $liquidacion['iva'],
                'total' => $liquidacion['total'],
                'estado' => 'COMPLETADA',
                'tipo_documento' => $receptorFactura ? 'FACTURA' : 'BOLETA',
                'receptor_documento' => $receptorFactura,
                // La columna también registra el envío administrativo de boletas nuevas.
                'estado_envio_factura' => 'PENDIENTE',
            ]);

            foreach ($itemsConModelo as ['medicamento' => $med, 'cantidad' => $cantidad]) {
                $totalProducto = $liquidacion['por_medicamento'][$med->id_medicamento]['total_copago'];
                $unidadesProcesadas = 0;
                $copagoAnterior = 0.0;

                $descuentosLote = $this->inventoryService->deductByFefo($med->id_medicamento, $cantidad, 'VITRINA');

                foreach ($descuentosLote as $descuentoLote) {
                    /** @var \App\Models\Batch $batch */
                    $batch = $descuentoLote['batch'];
                    $cantLote = (int) $descuentoLote['cantidad'];

                    $unidadesProcesadas += $cantLote;
                    $copagoAcumulado = round($totalProducto * $unidadesProcesadas / $cantidad, 0);
                    $subtotalLineaCopago = $copagoAcumulado - $copagoAnterior;
                    $copagoAnterior = $copagoAcumulado;

                    $detalle = SaleDetail::create([
                        'id_venta' => $venta->id_venta,
                        'id_lote' => $batch->id_lote,
                        'id_medicamento' => $med->id_medicamento,
                        'nombre_producto' => $med->nombre_comercial,
                        'codigo_producto' => $med->codigo_barras,
                        'cantidad' => $cantLote,
                        'precio_unitario' => $med->precio_unitario,
                        'subtotal_linea' => $subtotalLineaCopago,
                    ]);

                    if (($med->tipo_controlado || $med->requiere_receta) && $qfAutorizador) {
                        $folio = $registroIspExistente?->folio_receta ?? ($autorizacionIsp['folio_receta'] ?? 'REC-' . now()->format('Y-His'));
                        $rutPac = $registroIspExistente?->rut_paciente ?? ($autorizacionIsp['rut_paciente'] ?? '');
                        $rutMed = $registroIspExistente?->rut_medico ?? ($autorizacionIsp['rut_medico'] ?? '');

                        $hashIntegridad = hash('sha256', implode('|', [
                            $folio,
                            $rutPac,
                            $rutMed,
                            $qfAutorizador->rut,
                            $med->nombre_comercial,
                            $batch->lote_codigo,
                            now()->toIso8601String(),
                        ]));

                        $qfSignature = 'SIG-QF-' . strtoupper(substr($hashIntegridad, 0, 16));

                        if ($registroIspExistente && ! $registroIspExistente->id_detalle) {
                            $registroIspExistente->update([
                                'id_detalle' => $detalle->id_detalle,
                                'id_venta' => $venta->id_venta,
                                'id_lote' => $batch->id_lote,
                                'qf_signature' => $qfSignature,
                                'hash_integridad' => $hashIntegridad,
                            ]);
                        } else {
                            IspLog::create([
                                'id_detalle' => $detalle->id_detalle,
                                'id_venta' => $venta->id_venta,
                                'id_medicamento' => $med->id_medicamento,
                                'id_lote' => $batch->id_lote,
                                'id_vendedor' => $vendedor->id_usuario,
                                'id_qf_autorizador' => $qfAutorizador->id_usuario,
                                'cantidad' => $cantLote,
                                'folio_receta' => $folio,
                                'rut_paciente' => $rutPac,
                                'rut_medico' => $rutMed,
                                'estado' => 'AUTORIZADO',
                                'fecha_autorizacion' => now(),
                                'qf_signature' => $qfSignature,
                                'hash_integridad' => $hashIntegridad,
                            ]);
                        }

                        $this->auditLogService->recordIspAuthorization($qfAutorizador, [
                            'folio_receta' => $folio,
                            'rut_paciente' => $rutPac,
                            'rut_medico' => $rutMed,
                            'medicamento' => $med->nombre_comercial,
                            'lote_codigo' => $batch->lote_codigo,
                        ]);
                    }
                }
            }

            $venta->load(['detalles.medicamento', 'detalles.lote', 'convenio', 'usuario']);
            DB::afterCommit(fn () => $this->administrativeDelivery->send($venta));

            return $venta;
        });
    }
}
