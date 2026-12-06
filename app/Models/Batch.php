<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ============================================================================
 * MODELO ELOQUENT: Batch (Tabla 'inventario_lotes')
 * ============================================================================
 * Representa cada remesa o lote físico de un medicamento ubicado en 'BODEGA'
 * o 'VITRINA'. Implementa los cálculos de días restantes y el semáforo sanitario
 * bajo la metodología FEFO (Primero en Vencer, Primero en Salir).
 */
class Batch extends Model
{
    use HasFactory;

    // BLOQUE 1: Mapeo de tabla, clave primaria y atributos de lote/baja sanitaria
    protected $table = 'inventario_lotes';

    protected $primaryKey = 'id_lote';

    protected $fillable = [
        'id_medicamento',
        'lote_codigo',
        'ubicacion',
        'cantidad',
        'fecha_vencimiento',
        'fecha_ingreso',
        'activo',
        'motivo_baja',
        'fecha_baja',
    ];

    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
            'fecha_vencimiento' => 'date',
            'fecha_ingreso' => 'date',
            'activo' => 'boolean',
            'fecha_baja' => 'datetime',
        ];
    }

    // BLOQUE 2: Relación con el medicamento del catálogo al que pertenece el lote
    public function medicamento(): BelongsTo
    {
        return $this->belongsTo(Medication::class, 'id_medicamento', 'id_medicamento');
    }

    public function getExpiryDateAttribute(): ?Carbon
    {
        return $this->fecha_vencimiento;
    }

    public function getQuantityAttribute(): int
    {
        return (int) $this->cantidad;
    }

    public function getLocationAttribute(): string
    {
        return $this->ubicacion;
    }

    // BLOQUE 3: Cálculo de vigencia FEFO (días restantes hasta la fecha de vencimiento)
    public function getDiasRestantesAttribute(): int
    {
        if (! $this->fecha_vencimiento) {
            return 0;
        }

        return (int) Carbon::today()->diffInDays($this->fecha_vencimiento->copy()->startOfDay(), false);
    }

    // BLOQUE 4: Semáforo FEFO ('vencido' <= 0d, 'critico' < 20d, 'alerta' <= 30d, 'optimo' > 30d)
    public function getSemaforoFefoAttribute(): string
    {
        $dias = $this->dias_restantes;
        if ($dias <= 0) {
            return 'vencido';
        }
        if ($dias < 20) {
            return 'critico';
        }
        if ($dias <= 30) {
            return 'alerta';
        }

        return 'optimo';
    }
}
