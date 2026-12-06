<?php

namespace Database\Seeders;

use App\Models\Cancha;
use App\Models\Categoria;
use App\Models\Club;
use App\Models\Equipo;
use App\Models\Grupo;
use App\Models\ReglaTemporada;
use App\Models\Temporada;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Datos de prueba para validar la usabilidad de la programación semanal (HU-035 / RNF-17):
 * prepara una temporada activa, 3 canchas disponibles y un grupo de exactamente 10 equipos
 * listo para que el Programador de Partidos genere, ajuste, envíe a revisión y publique la jornada.
 *
 * Es idempotente: si la temporada de usabilidad ya existe, no duplica registros.
 */
class PruebaUsabilidadProgramacionSeeder extends Seeder
{
    public const NOMBRE_TEMPORADA = 'Temporada Prueba Usabilidad Programación 2026';

    public const NOMBRE_CATEGORIA = 'Primera Fuerza Usabilidad';

    public const NOMBRE_GRUPO = 'Grupo Prueba 10 Equipos';

    public const CORREO_PROGRAMADOR = 'programador@ligafutbol.com';

    public const CORREO_ADMIN = 'admin@ligafutbol.com';

    public const EQUIPOS = 10;

    public const CANCHAS_DISPONIBLES = 3;

    /** @var list<string> */
    private const NOMBRES_CANCHAS = [
        'Campo Usabilidad Norte',
        'Campo Usabilidad Centro',
        'Campo Usabilidad Sur',
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('PruebaUsabilidadProgramacionSeeder no debe ejecutarse en producción.');
        }

        if (Temporada::query()->where('nombre', self::NOMBRE_TEMPORADA)->exists()) {
            return;
        }

        $programador = User::query()->where('email', self::CORREO_PROGRAMADOR)->first();
        $admin = User::query()->where('email', self::CORREO_ADMIN)->first();
        $ligaId = DB::table('ligas')->value('id');

        if ($programador === null || $admin === null || $ligaId === null) {
            throw new RuntimeException('Ejecuta primero DatabaseSeeder antes de PruebaUsabilidadProgramacionSeeder.');
        }

        DB::transaction(function () use ($admin, $ligaId): void {
            foreach (self::NOMBRES_CANCHAS as $indice => $nombreCancha) {
                $cancha = Cancha::query()->firstOrNew(['nombre' => $nombreCancha]);
                $cancha->direccion_ubicacion = 'Unidad Deportiva Usabilidad, Campo '.($indice + 1);
                $cancha->capacidad_partidos_consecutivos = 4;
                $cancha->estado = 'Disponible';
                $cancha->save();
            }

            $temporada = Temporada::query()->create([
                'liga_id' => (int) $ligaId,
                'nombre' => self::NOMBRE_TEMPORADA,
                'tipo' => Temporada::TIPO_LIGA,
                'tipo_detalle' => null,
                'fecha_inicio' => '2026-10-01',
                'fecha_fin' => '2027-06-30',
                'estado' => 'activa',
            ]);

            ReglaTemporada::query()->create([
                'temporada_id' => $temporada->id,
                'version' => 1,
                'reglas' => [
                    'clasificacion' => [
                        'puntos_victoria' => 3,
                        'puntos_empate' => 1,
                        'puntos_derrota' => 0,
                    ],
                    'desempates' => ['diferencia_goles', 'goles_favor'],
                ],
                'usuario_id' => $admin->id,
                'motivo' => 'Reglas base para la prueba de usabilidad de programación semanal (HU-035).',
            ]);

            $categoria = Categoria::query()->create([
                'temporada_id' => $temporada->id,
                'nombre' => self::NOMBRE_CATEGORIA,
                'rama' => 'Libre',
                'edad_min' => 18,
            ]);

            $grupo = Grupo::query()->create([
                'temporada_id' => $temporada->id,
                'categoria_id' => $categoria->id,
                'nombre' => self::NOMBRE_GRUPO,
                'formato_competencia' => 'todos_contra_todos',
                'criterios_clasificacion' => [
                    'clasifican_liguilla' => 4,
                    'clasifican_consolacion' => 0,
                ],
            ]);

            for ($numero = 1; $numero <= self::EQUIPOS; $numero++) {
                $folio = str_pad((string) $numero, 2, '0', STR_PAD_LEFT);
                $club = Club::query()->firstOrCreate(
                    ['nombre' => "Club Usabilidad {$folio}"],
                    [
                        'colores' => 'Verde y Blanco',
                        'fecha_afiliacion' => '2020-01-15',
                        'estado' => 'activo',
                    ]
                );

                Equipo::query()->create([
                    'club_id' => $club->id,
                    'temporada_id' => $temporada->id,
                    'grupo_id' => $grupo->id,
                    'nombre' => "Equipo Usabilidad {$folio}",
                    'partidos_default_acumulados' => 0,
                ]);
            }
        });
    }
}
