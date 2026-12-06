<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\URL;

/**
 * ============================================================================
 * MODELO ELOQUENT: Sale (Tabla 'ventas')
 * ============================================================================
 * Representa la cabecera de una Boleta Electrónica emitida en el POS, almacenando
 * el vendedor responsable, convenio aplicado, subtotal bruto, descuento, IVA (19%) y total.
 */
class Sale extends Model
{
    use HasFactory;

    // BLOQUE 1: Configuración de tabla y montos tributarios SII
    protected $table = 'ventas';

    protected $primaryKey = 'id_venta';

    protected $fillable = [
        'id_usuario',
        'id_convenio',
        'id_cliente',
        'fecha_venta',
        'subtotal',
        'descuento_total',
        'iva',
        'total',
        'estado',
        'tipo_documento',
        'receptor_documento',
        'estado_envio_factura',
        'activo',
    ];

    protected $hidden = ['receptor_documento'];

    protected function casts(): array
    {
        return [
            'fecha_venta' => 'datetime',
            'subtotal' => 'float',
            'descuento_total' => 'float',
            'iva' => 'float',
            'total' => 'float',
            'activo' => 'boolean',
            'receptor_documento' => 'encrypted:array',
        ];
    }

    // BLOQUE 2: Relaciones con el Vendedor, el Convenio de Salud y las Líneas de Detalle
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_usuario', 'id_usuario');
    }

    public function convenio(): BelongsTo
    {
        return $this->belongsTo(HealthAgreement::class, 'id_convenio', 'id_convenio');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'id_cliente', 'id_cliente');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(SaleDetail::class, 'id_venta', 'id_venta');
    }

    public function getFechaAttribute()
    {
        return $this->fecha_venta;
    }

    public function getFolioDocumentoAttribute(): string
    {
        return 'FNP-'.str_pad((string) $this->getKey(), 6, '0', STR_PAD_LEFT);
    }

    public function urlComprobante(?int $papel = null): string
    {
        $parameters = ['venta' => $this];

        if ($papel !== null) {
            $parameters['papel'] = $papel;
        }

        return URL::signedRoute('comprobantes.show', $parameters);
    }

    public function getNombreDocumentoAttribute(): string
    {
        return $this->tipo_documento === 'FACTURA' ? 'Factura interna' : 'Boleta interna';
    }
}
