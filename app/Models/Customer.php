<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ============================================================================
 * MODELO ELOQUENT: Customer (Tabla 'clientes')
 * ============================================================================
 * Representa a cada paciente/cliente afiliado a Club FarmaNet o con convenio
 * de salud registrado, resguardando su consentimiento expreso (Opt-in) conforme
 * a la Ley N° 19.628 y Ley N° 21.719 de Protección de Datos Personales.
 */
class Customer extends Model
{
    use HasFactory;

    protected $table = 'clientes';

    protected $primaryKey = 'id_cliente';

    protected $fillable = [
        'rut',
        'nombre_completo',
        'email',
        'telefono',
        'id_convenio',
        'alianza_asociacion',
        'acepta_ofertas',
        'fecha_consentimiento',
        'origen_registro',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'acepta_ofertas' => 'boolean',
            'fecha_consentimiento' => 'datetime',
            'activo' => 'boolean',
        ];
    }

    public function convenio(): BelongsTo
    {
        return $this->belongsTo(HealthAgreement::class, 'id_convenio', 'id_convenio');
    }

    public function ventas(): HasMany
    {
        return $this->hasMany(Sale::class, 'id_cliente', 'id_cliente');
    }

    public function getPuedeRecibirOfertasAttribute(): bool
    {
        return $this->activo
            && $this->acepta_ofertas
            && is_string($this->email)
            && filter_var($this->email, FILTER_VALIDATE_EMAIL) !== false;
    }
}
