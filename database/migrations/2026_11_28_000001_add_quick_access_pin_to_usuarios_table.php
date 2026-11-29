<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega las columnas `acceso_rapido` y `pin_acceso` a la tabla `usuarios` para el cambio de turno por PIN.
     */
    public function up(): void
    {
        if (! Schema::hasTable('usuarios')) {
            return;
        }

        $addedColumns = false;

        Schema::table('usuarios', function (Blueprint $table) use (&$addedColumns) {
            if (! Schema::hasColumn('usuarios', 'acceso_rapido')) {
                $table->boolean('acceso_rapido')->default(false)->after('pin_qf');
                $addedColumns = true;
            }
            if (! Schema::hasColumn('usuarios', 'pin_acceso')) {
                $table->string('pin_acceso', 255)->nullable()->after('acceso_rapido');
                $addedColumns = true;
            }
        });

        if ($addedColumns) {
            DB::table('usuarios')->whereNull('pin_acceso')->update([
                'acceso_rapido' => true,
                'pin_acceso' => Hash::make('1234'),
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('usuarios')) {
            return;
        }

        Schema::table('usuarios', function (Blueprint $table) {
            $cols = [];
            if (Schema::hasColumn('usuarios', 'pin_acceso')) {
                $cols[] = 'pin_acceso';
            }
            if (Schema::hasColumn('usuarios', 'acceso_rapido')) {
                $cols[] = 'acceso_rapido';
            }
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
