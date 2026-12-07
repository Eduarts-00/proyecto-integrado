<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            if (! Schema::hasColumn('usuarios', 'solicitud_clave_at')) {
                $table->timestamp('solicitud_clave_at')->nullable()->after('activo');
            }
            if (! Schema::hasColumn('usuarios', 'motivo_solicitud_clave')) {
                $table->string('motivo_solicitud_clave', 120)->nullable()->after('solicitud_clave_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $cols = array_filter(
                ['solicitud_clave_at', 'motivo_solicitud_clave'],
                fn (string $c) => Schema::hasColumn('usuarios', $c)
            );
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
