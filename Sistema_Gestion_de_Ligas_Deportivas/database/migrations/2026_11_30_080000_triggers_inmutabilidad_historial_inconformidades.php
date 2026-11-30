<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    /**
     * Triggers de inmutabilidad en BD para el historial de inconformidades y recursos (HU-048 CA2 / HU-049 CA2).
     * Impide alteraciones o eliminaciones incluso mediante consultas SQL directas o delete en cascada.
     */
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER historial_inconformidades_impedir_update
            BEFORE UPDATE ON historial_recursos_inconformidad
            FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El historial de inconformidades y recursos es estrictamente inmutable.'
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER historial_inconformidades_impedir_delete
            BEFORE DELETE ON historial_recursos_inconformidad
            FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No se permite eliminar registros del historial de inconformidades y recursos.'
            SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS historial_inconformidades_impedir_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS historial_inconformidades_impedir_update');
    }
};
