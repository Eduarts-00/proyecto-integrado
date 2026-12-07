<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;

/**
 * ============================================================================
 * MODELO ELOQUENT: User (Tabla 'usuarios')
 * ============================================================================
 * Representa a cada funcionario de la farmacia (Vendedor, Químico Farmacéutico,
 * Bodeguero o Administrador). Extiende Authenticatable para integrarse con el
 * sistema de sesiones de Laravel y centraliza la matriz de permisos RBAC.
 */
class User extends Authenticatable
{
    use HasFactory, Notifiable;

    /**
     * Credenciales temporales automáticas asignadas al crear un nuevo usuario.
     * Al iniciar sesión con estas claves iniciales, el sistema exige actualizarlas.
     */
    public const DEFAULT_TEMP_PASSWORD = 'farmacia123';

    public const DEFAULT_TEMP_PIN = '1234';

    private ?string $checkedTempPasswordHash = null;

    private bool $cachedRequiresPasswordChange = false;

    private ?string $checkedTempPinQfHash = null;

    private bool $cachedHasDefaultQfPin = false;

    /* ------------------------------------------------------------------------
     * BLOQUE 1: Configuración de Tabla, Clave Primaria y Atributos Asignables
     * ------------------------------------------------------------------------ */
    protected $table = 'usuarios';

    protected $primaryKey = 'id_usuario';

    protected $fillable = [
        'id_rol',
        'rut',
        'nombre_completo',
        'email',
        'password_hash',
        'pin_qf',
        'acceso_rapido',
        'pin_acceso',
        'activo',
        'solicitud_clave_at',
        'motivo_solicitud_clave',
    ];

    // Atributos sensibles ocultos automáticamente al serializar el modelo a JSON
    protected $hidden = [
        'password_hash',
        'pin_qf',
        'pin_acceso',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'acceso_rapido' => 'boolean',
            'solicitud_clave_at' => 'datetime',
        ];
    }

    /* ------------------------------------------------------------------------
     * BLOQUE 2: Adaptación de Autenticación Laravel
     * Indica a Laravel que la columna de contraseña se llama 'password_hash'.
     * ------------------------------------------------------------------------ */
    public function getAuthPassword(): string
    {
        return $this->password_hash;
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    /* ------------------------------------------------------------------------
     * BLOQUE 3: Relaciones Eloquent (1 Rol -> N Usuarios; 1 Usuario -> N Ventas)
     * ------------------------------------------------------------------------ */
    public function rol(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'id_rol', 'id_rol');
    }

    public function ventas(): HasMany
    {
        return $this->hasMany(Sale::class, 'id_usuario', 'id_usuario');
    }

    /* ------------------------------------------------------------------------
     * BLOQUE 4: Accesores Computados ($user->role, $user->role_label, $user->name)
     * ------------------------------------------------------------------------ */
    public function getRoleAttribute(): string
    {
        return $this->rol?->codigo_rol ?? 'vendedor';
    }

    public function getRoleLabelAttribute(): string
    {
        return match ($this->role) {
            'vendedor' => 'Vendedor',
            'quimico_farmaceutico' => 'Q. Farmacéutico',
            'bodeguero' => 'Bodeguero',
            'administrador' => 'Administrador',
            default => ucfirst($this->role),
        };
    }

    public function getNameAttribute(): string
    {
        return $this->nombre_completo;
    }

    /**
     * Determina si el funcionario aún mantiene la contraseña temporal automática ("farmacia123")
     * y por lo tanto debe actualizarla obligatoriamente en su primer ingreso.
     */
    public function getRequiereCambioClaveAttribute(): bool
    {
        if (empty($this->password_hash)) {
            return false;
        }

        if ($this->checkedTempPasswordHash === $this->password_hash) {
            return $this->cachedRequiresPasswordChange;
        }

        $this->checkedTempPasswordHash = $this->password_hash;

        return $this->cachedRequiresPasswordChange = Hash::check(self::DEFAULT_TEMP_PASSWORD, $this->password_hash);
    }

    /**
     * Determina si un Químico Farmacéutico aún mantiene el PIN sanitario inicial automático ("1234").
     */
    public function getTienePinQfTemporalAttribute(): bool
    {
        if ($this->role !== 'quimico_farmaceutico' || empty($this->pin_qf)) {
            return false;
        }

        if ($this->checkedTempPinQfHash === $this->pin_qf) {
            return $this->cachedHasDefaultQfPin;
        }

        $this->checkedTempPinQfHash = $this->pin_qf;

        return $this->cachedHasDefaultQfPin = Hash::check(self::DEFAULT_TEMP_PIN, $this->pin_qf);
    }

    /* ------------------------------------------------------------------------
     * BLOQUE 5: Matriz de Permisos RBAC (Principio de Mínimo Privilegio)
     * Permite consultar en controladores y vistas: $user->hasPermission('...')
     * ------------------------------------------------------------------------ */
    public function hasPermission(string $permission): bool
    {
        $role = $this->role;

        $matrix = [
            'vendedor' => [
                'Can_Sell_OTC',
                'pos.view',
                'pos.sell',
                'clientes.view',
                'clientes.create',
                'convenios.view',
                'inventario.view_vitrina',
            ],
            'quimico_farmaceutico' => [
                'Can_Sell_OTC',
                'Can_Authorize_Prescription',
                'Can_Manage_Medications',
                'Can_Deactivate_Medications',
                'pos.view',
                'pos.sell',
                'clientes.view',
                'clientes.create',
                'autorizaciones.view',
                'autorizaciones.manage',
                'libro_isp.view',
                'inventario.view',
                'convenios.view',
            ],
            'bodeguero' => [
                'Can_Manage_Stock',
                'inventario.view',
                'inventario.manage',
            ],
            'administrador' => [
                'Can_Audit_Logs',
                'Can_Manage_Users',
                'Can_Manage_Stock',
                'Can_Manage_Medications',
                'dashboard.view',
                'dashboard.export',
                'pos.view',
                'autorizaciones.view',
                'libro_isp.view',
                'inventario.view',
                'inventario.manage',
                'convenios.view',
                'convenios.manage',
                'clientes.view',
                'clientes.create',
                'clientes.manage',
                'clientes.offers',
                'usuarios.manage',
                'auditoria.view',
            ],
        ];

        return in_array($permission, $matrix[$role] ?? [], true);
    }
}
