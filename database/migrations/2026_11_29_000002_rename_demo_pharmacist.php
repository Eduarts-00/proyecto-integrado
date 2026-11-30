<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('usuarios')
            ->where('rut', '11.222.333-4')
            ->where('nombre_completo', 'Dr. Carlos Vega')
            ->whereIn('id_rol', DB::table('roles')->select('id_rol')->where('codigo_rol', 'quimico_farmaceutico'))
            ->update([
                'nombre_completo' => 'Químico Carlos Vega',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // El nombre del perfil se puede editar desde Usuarios.
    }
};
