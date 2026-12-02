<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('jornadas', 'generada_automaticamente')) {
            Schema::table('jornadas', function (Blueprint $table) {
                $table->boolean('generada_automaticamente')->default(false)->after('estado');
            });
        }

        if (! Schema::hasColumn('partidos', 'generado_automaticamente')) {
            Schema::table('partidos', function (Blueprint $table) {
                $table->boolean('generado_automaticamente')->default(false)->after('estado');
                $table->boolean('programado_automaticamente')->default(false)->after('generado_automaticamente');
            });
        }

        if (! Schema::hasTable('ajustes_programacion')) {
            Schema::create('ajustes_programacion', function (Blueprint $table) {
                $table->id();
                $table->foreignId('grupo_id')->constrained('grupos')->restrictOnDelete();
                $table->foreignId('jornada_id')->nullable()->constrained('jornadas')->nullOnDelete();
                $table->foreignId('partido_id')->nullable()->constrained('partidos')->nullOnDelete();
                $table->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete();
                $table->string('tipo_ajuste', 30);

                $table->foreignId('equipo_local_anterior_id')->nullable()->constrained('equipos')->restrictOnDelete();
                $table->foreignId('equipo_visitante_anterior_id')->nullable()->constrained('equipos')->restrictOnDelete();
                $table->foreignId('equipo_local_nuevo_id')->nullable()->constrained('equipos')->restrictOnDelete();
                $table->foreignId('equipo_visitante_nuevo_id')->nullable()->constrained('equipos')->restrictOnDelete();

                $table->foreignId('cancha_anterior_id')->nullable()->constrained('canchas')->restrictOnDelete();
                $table->foreignId('cancha_nueva_id')->nullable()->constrained('canchas')->restrictOnDelete();
                $table->date('fecha_anterior')->nullable();
                $table->date('fecha_nueva')->nullable();
                $table->time('hora_anterior')->nullable();
                $table->time('hora_nueva')->nullable();

                $table->text('motivo');
                $table->timestamps();

                $table->index(['jornada_id', 'created_at']);
                $table->index(['partido_id', 'created_at']);
                $table->index(['grupo_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ajustes_programacion');

        if (Schema::hasColumn('partidos', 'generado_automaticamente')) {
            Schema::table('partidos', function (Blueprint $table) {
                $table->dropColumn(['generado_automaticamente', 'programado_automaticamente']);
            });
        }

        if (Schema::hasColumn('jornadas', 'generada_automaticamente')) {
            Schema::table('jornadas', function (Blueprint $table) {
                $table->dropColumn('generada_automaticamente');
            });
        }
    }
};
