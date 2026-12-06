<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ============================================================================
 * MODELO ELOQUENT: IspLog (Tabla 'libro_control_isp')
 * ============================================================================
 * Representa cada asiento en el Libro Oficial de Control de Psicotrópicos y
 * Estupefacientes (D.S. N° 404/405 ISP), registrando el folio de la receta,
 * RUN del paciente, RUN del médico prescriptor, firma Q.F. y sello SHA-256.
 */
class IspLog extends Model
{
    use HasFactory;

    // BLOQUE 1: Configuración de tabla y atributos regulatorios ISP
    protected $table = 'libro_control_isp';

    protected $primaryKey = 'id_registro';

    protected $fillable = [
        'id_detalle',
        'id_venta',
        'id_medicamento',
        'id_lote',
        'id_vendedor',
        'id_qf_autorizador',
        'cantidad',
        'folio_receta',
        'rut_paciente',
        'rut_medico',
        'estado',
        'motivo_rechazo',
        'fecha_autorizacion',
        'qf_signature',
        'hash_integridad',
        'datos_carro_json',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
            'fecha_autorizacion' => 'datetime',
            'activo' => 'boolean',
        ];
    }

    // BLOQUE 2: Relaciones con la Venta, Medicamento, Lote, Vendedor solicitante y Q.F. autorizador
    public function detalle(): BelongsTo
    {
        return $this->belongsTo(SaleDetail::class, 'id_detalle', 'id_detalle');
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'id_venta', 'id_venta');
    }

    public function medicamento(): BelongsTo
    {
        return $this->belongsTo(Medication::class, 'id_medicamento', 'id_medicamento');
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'id_lote', 'id_lote');
    }

    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_vendedor', 'id_usuario');
    }

    public function quimicoAutorizador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_qf_autorizador', 'id_usuario');
    }
}
