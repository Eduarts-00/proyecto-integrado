<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('clientes') && Schema::hasColumn('clientes', 'puntos_fidelizacion')) {
            Schema::table('clientes', function (Blueprint $table) {
                $table->dropColumn('puntos_fidelizacion');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('clientes') && ! Schema::hasColumn('clientes', 'puntos_fidelizacion')) {
            Schema::table('clientes', function (Blueprint $table) {
                $table->unsignedInteger('puntos_fidelizacion')->default(0)->after('alianza_asociacion');
            });
        }
    }
};
