<?php

use Database\Seeders\PersonalCareSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega la columna booleana `es_medicamento` para distinguir fármacos de productos de cuidado personal.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('medicamentos', 'es_medicamento')) {
            Schema::table('medicamentos', function (Blueprint $table) {
                $table->boolean('es_medicamento')->default(true);
            });
        }

        if (DB::table('medicamentos')->exists()) {
            app(PersonalCareSeeder::class)->run();
        }
    }

    public function down(): void
    {
        Schema::table('medicamentos', function (Blueprint $table) {
            $table->dropColumn('es_medicamento');
        });
    }
};
