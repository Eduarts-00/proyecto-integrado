<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * ============================================================================
 * MODELO ELOQUENT: SaleDetail (Tabla 'detalle_venta')
 * ============================================================================
 * Representa cada línea individual de una boleta, vinculando la venta con el
 * medicamento exacto y el lote físico FEFO del cual se descontó el stock.
 */
class SaleDetail extends Model
{
    use HasFactory;

    // BLOQUE 1: Configuración de tabla y atributos de línea de venta
    protected $table = 'detalle_venta';

    protected $primaryKey = 'id_detalle';

    protected $fillable = [
        'id_venta',
        'id_lote',
        'id_medicamento',
        'nombre_producto',
        'codigo_producto',
        'cantidad',
        'precio_unitario',
        'subtotal_linea',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
            'precio_unitario' => 'float',
            'subtotal_linea' => 'float',
            'activo' => 'boolean',
        ];
    }

    // BLOQUE 2: Relaciones de trazabilidad (Boleta -> Lote FEFO -> Medicamento -> Registro ISP)
    public function venta(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'id_venta', 'id_venta');
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'id_lote', 'id_lote');
    }

    public function medicamento(): BelongsTo
    {
        return $this->belongsTo(Medication::class, 'id_medicamento', 'id_medicamento');
    }

    public function registroIsp(): HasOne
    {
        return $this->hasOne(IspLog::class, 'id_detalle', 'id_detalle');
    }
}
