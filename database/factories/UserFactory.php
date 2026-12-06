<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\User;
use App\Services\RutValidator;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * ============================================================================
 * FÁBRICA DE DATOS DE PRUEBA: UserFactory (Tabla 'usuarios')
 * ============================================================================
 * Genera instancias válidas del modelo User alineadas con el esquema real de
 * FarmaNet Pro, incluyendo RUN chileno válido (Módulo 11) y rol RBAC asociado.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $passwordHash = null;

    protected static ?string $pinAccesoHash = null;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $body = fake()->unique()->numberBetween(10000000, 25999999);
        $dv = RutValidator::calculateDv($body);

        return [
            'id_rol' => fn () => $this->resolveRoleId('vendedor', 'Vendedor / Técnico Farmacéutico'),
            'rut' => RutValidator::format($body.$dv),
            'nombre_completo' => preg_replace('/[^A-Za-zÁÉÍÓÚáéíóúÑñ\s\.\-]/u', '', fake()->name()) ?: 'Funcionario Prueba',
            'email' => fake()->unique()->safeEmail(),
            'password_hash' => static::$passwordHash ??= Hash::make('Password123!'),
            'pin_qf' => null,
            'acceso_rapido' => false,
            'pin_acceso' => static::$pinAccesoHash ??= Hash::make('1234'),
            'activo' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function pharmacist(string $pinQf = '4421'): static
    {
        return $this->state(fn () => [
            'id_rol' => $this->resolveRoleId('quimico_farmaceutico', 'Químico Farmacéutico (Director Técnico)'),
            'pin_qf' => Hash::make($pinQf),
        ]);
    }

    public function warehouse(): static
    {
        return $this->state(fn () => [
            'id_rol' => $this->resolveRoleId('bodeguero', 'Bodeguero / Logística FEFO'),
        ]);
    }

    public function administrator(): static
    {
        return $this->state(fn () => [
            'id_rol' => $this->resolveRoleId('administrador', 'Administrador General'),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => [
            'activo' => false,
            'acceso_rapido' => false,
        ]);
    }

    private function resolveRoleId(string $codigoRol, string $nombreRol): int
    {
        $role = Role::firstOrCreate(
            ['codigo_rol' => $codigoRol],
            [
                'nombre_rol' => $nombreRol,
                'descripcion' => $nombreRol,
                'activo' => true,
            ]
        );

        return (int) $role->id_rol;
    }
}
