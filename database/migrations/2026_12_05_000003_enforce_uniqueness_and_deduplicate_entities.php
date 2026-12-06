<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Deduplicar y blindar convenios_salud(nombre_convenio)
        if (Schema::hasTable('convenios_salud')) {
            $convenios = DB::table('convenios_salud')->orderBy('id_convenio')->get();
            $canonicosConv = [];

            foreach ($convenios as $conv) {
                $cleanName = (string) preg_replace('/\s+/u', ' ', trim((string) $conv->nombre_convenio));
                if ($cleanName !== $conv->nombre_convenio) {
                    DB::table('convenios_salud')
                        ->where('id_convenio', $conv->id_convenio)
                        ->update(['nombre_convenio' => $cleanName]);
                }

                $key = mb_strtolower($cleanName);
                if (! isset($canonicosConv[$key])) {
                    $canonicosConv[$key] = (int) $conv->id_convenio;

                    continue;
                }

                $canonicalId = $canonicosConv[$key];
                if (Schema::hasTable('ventas')) {
                    DB::table('ventas')
                        ->where('id_convenio', $conv->id_convenio)
                        ->update(['id_convenio' => $canonicalId]);
                }
                if (Schema::hasTable('clientes')) {
                    DB::table('clientes')
                        ->where('id_convenio', $conv->id_convenio)
                        ->update(['id_convenio' => $canonicalId]);
                }
                DB::table('convenios_salud')->where('id_convenio', $conv->id_convenio)->delete();
            }

            Schema::table('convenios_salud', function (Blueprint $table) {
                $table->unique('nombre_convenio', 'convenios_salud_nombre_unique');
            });
        }

        // 2. Deduplicar y blindar medicamentos(nombre_comercial)
        if (Schema::hasTable('medicamentos')) {
            $meds = DB::table('medicamentos')->orderBy('id_medicamento')->get();
            $vistosMeds = [];

            foreach ($meds as $med) {
                $cleanNombre = (string) preg_replace('/\s+/u', ' ', trim((string) $med->nombre_comercial));
                $key = mb_strtolower($cleanNombre);

                if (isset($vistosMeds[$key])) {
                    $cleanNombre = mb_substr($cleanNombre, 0, 130).' (#'.$med->id_medicamento.')';
                    $key = mb_strtolower($cleanNombre);
                }
                $vistosMeds[$key] = (int) $med->id_medicamento;

                if ($cleanNombre !== $med->nombre_comercial) {
                    DB::table('medicamentos')
                        ->where('id_medicamento', $med->id_medicamento)
                        ->update(['nombre_comercial' => $cleanNombre]);
                }
            }

            Schema::table('medicamentos', function (Blueprint $table) {
                $table->unique('nombre_comercial', 'medicamentos_nombre_comercial_unique');
            });
        }

        // 3. Deduplicar y blindar inventario_lotes(id_medicamento, lote_codigo, ubicacion)
        if (Schema::hasTable('inventario_lotes')) {
            $lotes = DB::table('inventario_lotes')->orderBy('id_lote')->get();
            $canonicosLotes = [];

            foreach ($lotes as $lote) {
                $cleanCodigo = strtoupper(trim((string) $lote->lote_codigo));
                if ($cleanCodigo !== $lote->lote_codigo) {
                    DB::table('inventario_lotes')
                        ->where('id_lote', $lote->id_lote)
                        ->update(['lote_codigo' => $cleanCodigo]);
                }

                $key = $lote->id_medicamento.'|'.$cleanCodigo.'|'.$lote->ubicacion;
                if (! isset($canonicosLotes[$key])) {
                    $canonicosLotes[$key] = (int) $lote->id_lote;

                    continue;
                }

                $canonicalLoteId = $canonicosLotes[$key];
                DB::table('inventario_lotes')
                    ->where('id_lote', $canonicalLoteId)
                    ->increment('cantidad', max(0, (int) $lote->cantidad));

                if (Schema::hasTable('detalle_venta')) {
                    DB::table('detalle_venta')
                        ->where('id_lote', $lote->id_lote)
                        ->update(['id_lote' => $canonicalLoteId]);
                }
                if (Schema::hasTable('libro_control_isp')) {
                    DB::table('libro_control_isp')
                        ->where('id_lote', $lote->id_lote)
                        ->update(['id_lote' => $canonicalLoteId]);
                }

                DB::table('inventario_lotes')->where('id_lote', $lote->id_lote)->delete();
            }

            Schema::table('inventario_lotes', function (Blueprint $table) {
                $table->unique(['id_medicamento', 'lote_codigo', 'ubicacion'], 'inventario_lotes_med_lote_ubicacion_unique');
            });
        }

        // 4. Normalizar y blindar clientes(email)
        if (Schema::hasTable('clientes')) {
            $clientes = DB::table('clientes')->orderBy('id_cliente')->get();
            $vistosEmails = [];

            foreach ($clientes as $cli) {
                $cleanEmail = $cli->email !== null && trim((string) $cli->email) !== ''
                    ? strtolower(trim((string) $cli->email))
                    : null;

                if ($cleanEmail !== null) {
                    if (isset($vistosEmails[$cleanEmail])) {
                        $cleanEmail = null;
                    } else {
                        $vistosEmails[$cleanEmail] = (int) $cli->id_cliente;
                    }
                }

                if ($cleanEmail !== $cli->email) {
                    DB::table('clientes')
                        ->where('id_cliente', $cli->id_cliente)
                        ->update(['email' => $cleanEmail]);
                }
            }

            Schema::table('clientes', function (Blueprint $table) {
                $table->unique('email', 'clientes_email_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('clientes')) {
            Schema::table('clientes', function (Blueprint $table) {
                $table->dropUnique('clientes_email_unique');
            });
        }

        if (Schema::hasTable('inventario_lotes')) {
            Schema::table('inventario_lotes', function (Blueprint $table) {
                $table->dropUnique('inventario_lotes_med_lote_ubicacion_unique');
            });
        }

        if (Schema::hasTable('medicamentos')) {
            Schema::table('medicamentos', function (Blueprint $table) {
                $table->dropUnique('medicamentos_nombre_comercial_unique');
            });
        }

        if (Schema::hasTable('convenios_salud')) {
            Schema::table('convenios_salud', function (Blueprint $table) {
                $table->dropUnique('convenios_salud_nombre_unique');
            });
        }
    }
};
