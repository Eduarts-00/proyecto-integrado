<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ============================================================================
 * MODELO ELOQUENT: Role (Tabla 'roles')
 * ============================================================================
 * Define los perfiles institucionales del sistema (vendedor, quimico_farmaceutico,
 * bodeguero, administrador) utilizados por el control de acceso RBAC.
 */
class Role extends Model
{
    use HasFactory;

    // BLOQUE 1: Mapeo de tabla y clave primaria
    protected $table = 'roles';

    protected $primaryKey = 'id_rol';

    protected $fillable = [
        'codigo_rol',
        'nombre_rol',
        'descripcion',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    // BLOQUE 2: Relación 1:N con los usuarios que poseen este cargo
    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class, 'id_rol', 'id_rol');
    }
}
