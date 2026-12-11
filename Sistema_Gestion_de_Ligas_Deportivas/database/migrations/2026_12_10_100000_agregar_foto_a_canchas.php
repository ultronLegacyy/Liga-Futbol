<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Rediseño del panel: foto real de la cancha para el catálogo (opcional; sin foto se muestra la ilustración)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('canchas', function (Blueprint $table) {
            $table->string('foto_ruta')->nullable()->after('capacidad_partidos_consecutivos');
        });
    }

    public function down(): void
    {
        Schema::table('canchas', function (Blueprint $table) {
            $table->dropColumn('foto_ruta');
        });
    }
};
