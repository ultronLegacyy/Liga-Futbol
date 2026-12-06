<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// HU-058 (RF-11.4): los casos que la regla no resuelve sola (empate en el corte) quedan «por validar»; la validación
// humana es una versión nueva de la propuesta con quién la validó, desde qué versión y el motivo
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('propuestas_ascenso_descenso', function (Blueprint $table) {
            $table->enum('movimiento', ['asciende', 'desciende', 'por_validar'])->change();
            $table->enum('caso', ['ascenso', 'descenso'])->nullable()->after('movimiento');
            $table->text('motivo_validacion')->nullable()->after('generada_por_id');
            $table->foreignId('validada_por_id')->nullable()->after('motivo_validacion')->constrained('usuarios')->nullOnDelete();
            $table->unsignedInteger('validada_desde_version')->nullable()->after('validada_por_id');
        });
    }

    public function down(): void
    {
        // Revisión: con renglones «por_validar» el enum anterior no los admite; se detiene antes de tocar la tabla
        // para que el rollback no quede a medias ni borre decisiones pendientes sin avisar
        $pendientes = DB::table('propuestas_ascenso_descenso')->where('movimiento', 'por_validar')->count();

        if ($pendientes > 0) {
            throw new RuntimeException("No se puede revertir: hay {$pendientes} renglón(es) de ascenso y descenso por validar. Valídalos o elimínalos antes del rollback.");
        }

        Schema::table('propuestas_ascenso_descenso', function (Blueprint $table) {
            $table->dropConstrainedForeignId('validada_por_id');
            $table->dropColumn(['caso', 'motivo_validacion', 'validada_desde_version']);
        });

        Schema::table('propuestas_ascenso_descenso', function (Blueprint $table) {
            $table->enum('movimiento', ['asciende', 'desciende'])->change();
        });
    }
};
