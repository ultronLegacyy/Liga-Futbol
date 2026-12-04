<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// HU-061 (RF-11.7): clasificar temporadas como Torneo de Liga, Torneo de Copa o Torneo Especial (de verano, etc.)
return new class () extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('temporadas')) {
            return;
        }

        Schema::table('temporadas', function (Blueprint $table): void {
            if (! Schema::hasColumn('temporadas', 'tipo')) {
                $table->string('tipo', 30)
                    ->default('liga')
                    ->after('nombre')
                    ->index();
            }

            if (! Schema::hasColumn('temporadas', 'tipo_detalle')) {
                $table->string('tipo_detalle', 100)
                    ->nullable()
                    ->after('tipo');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('temporadas')) {
            return;
        }

        Schema::table('temporadas', function (Blueprint $table): void {
            if (Schema::hasColumn('temporadas', 'tipo_detalle')) {
                $table->dropColumn('tipo_detalle');
            }

            if (Schema::hasColumn('temporadas', 'tipo')) {
                $table->dropIndex(['tipo']);
                $table->dropColumn('tipo');
            }
        });
    }
};
