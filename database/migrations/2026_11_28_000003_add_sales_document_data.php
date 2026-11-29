<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega soporte para tipo de documento (BOLETA / FACTURA), datos cifrados del receptor
     * y respaldo del nombre/código del producto en el detalle de venta.
     */
    public function up(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            $table->string('tipo_documento', 10)->default('BOLETA');
            $table->text('receptor_documento')->nullable();
        });

        Schema::table('detalle_venta', function (Blueprint $table) {
            $table->string('nombre_producto', 150)->nullable();
            $table->string('codigo_producto', 50)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('detalle_venta', function (Blueprint $table) {
            $table->dropColumn(['nombre_producto', 'codigo_producto']);
        });

        Schema::table('ventas', function (Blueprint $table) {
            $table->dropColumn(['tipo_documento', 'receptor_documento']);
        });
    }
};
