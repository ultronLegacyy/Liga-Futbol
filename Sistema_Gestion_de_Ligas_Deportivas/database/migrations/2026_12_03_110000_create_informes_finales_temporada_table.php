<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// HU-059 (RF-11.5): informe final de la temporada. Se emite una sola vez, al cerrarla, y guarda una copia fija de los
// resultados (tablas finales, campeones y ascensos y descensos) para que se consulte igual aunque algo cambie después
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('informes_finales_temporada', function (Blueprint $table) {
            $table->id();
            $table->foreignId('temporada_id')->unique()->constrained('temporadas')->restrictOnDelete();
            $table->json('contenido');
            $table->foreignId('emitido_por_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamp('emitido_en');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('informes_finales_temporada');
    }
};
