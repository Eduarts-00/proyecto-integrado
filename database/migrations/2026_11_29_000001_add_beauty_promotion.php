<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promocion_belleza', function (Blueprint $table) {
            $table->id();
            $table->boolean('activa');
            $table->json('dias');
        });

        DB::table('promocion_belleza')->insert([
            'id' => 1,
            'activa' => true,
            'dias' => json_encode([6, 7]),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('promocion_belleza');
    }
};
