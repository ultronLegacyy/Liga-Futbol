<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * HU-048 / HU-049 (RF-10.5): Amplía `recursos_inconformidad` para soportar impugnaciones
     * de partidos o sanciones con evidencia y comprobante de fianza (1.ª instancia),
     * recursos de apelación ante segunda instancia e historial inmutable unificado.
     */
    public function up(): void
    {
        Schema::table('recursos_inconformidad', function (Blueprint $table) {
            $table->string('folio', 32)->nullable()->unique()->after('id');
            $table->foreignId('sancion_id')->nullable()->change();
            $table->foreignId('partido_id')->nullable()->after('sancion_id')->constrained('partidos')->nullOnDelete();
            $table->foreignId('expediente_id')->nullable()->after('partido_id')->constrained('expedientes_disciplinarios')->nullOnDelete();
            $table->string('instancia', 20)->default('primera')->after('club_apelante_id');
            $table->foreignId('recurso_origen_id')->nullable()->after('instancia')->constrained('recursos_inconformidad')->nullOnDelete();
            $table->string('motivo_impugnacion', 40)->default('sancion')->after('recurso_origen_id');
            $table->text('fundamentos')->nullable()->after('motivo_impugnacion');
            $table->string('comprobante_fianza', 255)->nullable()->after('evidencia_pdf');
            $table->decimal('monto_fianza', 10, 2)->nullable()->after('comprobante_fianza');
            $table->string('referencia_fianza', 100)->nullable()->after('monto_fianza');
            $table->foreignId('presentado_por_usuario_id')->nullable()->after('estado')->constrained('usuarios')->nullOnDelete();
            $table->timestamp('presentado_en')->nullable()->after('presentado_por_usuario_id');
            $table->foreignId('resuelto_por_usuario_id')->nullable()->after('presentado_en')->constrained('usuarios')->nullOnDelete();
            $table->string('resuelto_por_cargo', 100)->nullable()->after('resuelto_por_usuario_id');
            $table->timestamp('resuelto_en')->nullable()->after('resuelto_por_cargo');

            $table->index(['instancia', 'estado'], 'recursos_instancia_estado_idx');
            $table->index(['instancia', 'club_apelante_id'], 'recursos_instancia_club_idx');
        });

        Schema::create('historial_recursos_inconformidad', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recurso_id')->constrained('recursos_inconformidad')->cascadeOnDelete();
            $table->foreignId('recurso_original_id')->nullable()->constrained('recursos_inconformidad')->nullOnDelete();
            $table->string('instancia', 20);
            $table->string('tipo_evento', 50);
            $table->string('estado_anterior', 30)->nullable();
            $table->string('estado_nuevo', 30);
            $table->text('detalle');
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->string('rol_usuario', 100)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['recurso_original_id', 'id'], 'hist_rec_original_idx');
            $table->index(['recurso_id', 'id'], 'hist_rec_id_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('historial_recursos_inconformidad');

        // Retirar filas sin sancion_id antes de restaurar la restricción NOT NULL original
        DB::table('recursos_inconformidad')->whereNull('sancion_id')->delete();

        Schema::table('recursos_inconformidad', function (Blueprint $table) {
            if (Schema::hasIndex('recursos_inconformidad', 'recursos_instancia_estado_idx')) {
                $table->dropIndex('recursos_instancia_estado_idx');
            }
            if (Schema::hasIndex('recursos_inconformidad', 'recursos_instancia_club_idx')) {
                $table->dropIndex('recursos_instancia_club_idx');
            }
            if (Schema::hasIndex('recursos_inconformidad', 'recursos_club_instancia_idx')) {
                $table->dropIndex('recursos_club_instancia_idx');
            }

            $table->dropForeign(['resuelto_por_usuario_id']);
            $table->dropForeign(['presentado_por_usuario_id']);
            $table->dropForeign(['recurso_origen_id']);
            $table->dropForeign(['expediente_id']);
            $table->dropForeign(['partido_id']);
            $table->dropUnique(['folio']);

            $table->dropColumn([
                'folio',
                'partido_id',
                'expediente_id',
                'instancia',
                'recurso_origen_id',
                'motivo_impugnacion',
                'fundamentos',
                'comprobante_fianza',
                'monto_fianza',
                'referencia_fianza',
                'presentado_por_usuario_id',
                'presentado_en',
                'resuelto_por_usuario_id',
                'resuelto_por_cargo',
                'resuelto_en',
            ]);

            $table->foreignId('sancion_id')->nullable(false)->change();
        });
    }
};
