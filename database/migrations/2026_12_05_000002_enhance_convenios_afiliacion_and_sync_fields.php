<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('convenios_salud')) {
            Schema::table('convenios_salud', function (Blueprint $table) {
                if (! Schema::hasColumn('convenios_salud', 'es_afiliacion_farmacia')) {
                    $table->boolean('es_afiliacion_farmacia')
                        ->default(false)
                        ->after('aplica_todo_catalogo');
                }
                if (! Schema::hasColumn('convenios_salud', 'fuente_datos')) {
                    $table->string('fuente_datos', 140)
                        ->nullable()
                        ->after('es_afiliacion_farmacia');
                }
                if (! Schema::hasColumn('convenios_salud', 'ultima_sincronizacion_at')) {
                    $table->timestamp('ultima_sincronizacion_at')
                        ->nullable()
                        ->after('fuente_datos');
                }
            });

            DB::table('convenios_salud')
                ->where('nombre_convenio', 'Club FarmaNet Preferente')
                ->update([
                    'es_afiliacion_farmacia' => true,
                    'aplica_todo_catalogo' => false,
                    'fuente_datos' => 'Programa Propio Farmacia',
                ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('convenios_salud')) {
            Schema::table('convenios_salud', function (Blueprint $table) {
                foreach (['ultima_sincronizacion_at', 'fuente_datos', 'es_afiliacion_farmacia'] as $col) {
                    if (Schema::hasColumn('convenios_salud', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
