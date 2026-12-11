<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Auditoría 07/12 (M2): la multa revocada por un recurso deja de cobrarse; el cargo sabe de qué sanción salió
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('cargos_financieros', function (Blueprint $table) {
            $table->foreignId('sancion_id')->nullable()->after('temporada_id')->index()
                ->constrained('sanciones')->nullOnDelete();

            $table->enum('estado', ['Pendiente', 'Pagado', 'Vencido', 'Cancelado'])->default('Pendiente')->change();
        });
    }

    public function down(): void
    {
        // Revertir el enum dejaría sin estado a los cargos cancelados: se detiene en vez de alterar datos
        if (DB::table('cargos_financieros')->where('estado', 'Cancelado')->exists()) {
            throw new RuntimeException('No se puede revertir: hay cargos financieros cancelados.');
        }

        Schema::table('cargos_financieros', function (Blueprint $table) {
            $table->dropForeign(['sancion_id']);
            $table->dropIndex(['sancion_id']);
            $table->dropColumn('sancion_id');

            $table->enum('estado', ['Pendiente', 'Pagado', 'Vencido'])->default('Pendiente')->change();
        });
    }
};
