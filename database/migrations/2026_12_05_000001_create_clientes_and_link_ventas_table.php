<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea la tabla 'clientes' para el programa de fidelización y vinculación de convenios,
     * e incorpora la referencia opcional 'id_cliente' en la tabla 'ventas'.
     */
    public function up(): void
    {
        Schema::create('clientes', function (Blueprint $table) {
            $table->increments('id_cliente');
            $table->string('rut', 12)->unique()->index();
            $table->string('nombre_completo', 120);
            $table->string('email', 254)->nullable()->index();
            $table->string('telefono', 30)->nullable();
            $table->unsignedInteger('id_convenio')->nullable();
            $table->string('alianza_asociacion', 80)->nullable();
            $table->unsignedInteger('puntos_fidelizacion')->default(0);
            $table->boolean('acepta_ofertas')->default(false);
            $table->timestamp('fecha_consentimiento')->nullable();
            $table->string('origen_registro', 30)->default('POS');
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->foreign('id_convenio')
                ->references('id_convenio')
                ->on('convenios_salud')
                ->nullOnDelete();
        });

        Schema::table('ventas', function (Blueprint $table) {
            $table->unsignedInteger('id_cliente')->nullable()->after('id_convenio');

            $table->foreign('id_cliente')
                ->references('id_cliente')
                ->on('clientes')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            $table->dropForeign(['id_cliente']);
            $table->dropColumn('id_cliente');
        });

        Schema::dropIfExists('clientes');
    }
};
