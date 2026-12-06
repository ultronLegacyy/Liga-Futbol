<?php

namespace Tests\Feature;

use App\Models\AjusteProgramacion;
use App\Models\Cancha;
use App\Models\Grupo;
use App\Models\Jornada;
use App\Models\Partido;
use App\Models\Temporada;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PruebaUsabilidadProgramacionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

// HU-035 (SCRUM-66, RNF-17): validación de usabilidad y rapidez en la programación semanal de un grupo de 10 equipos
class ProgramacionUsabilidadTest extends TestCase
{
    use DatabaseTransactions;

    public function test_seeder_de_usabilidad_de_programacion_prepara_diez_equipos_y_es_idempotente(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(PruebaUsabilidadProgramacionSeeder::class);
        $this->seed(PruebaUsabilidadProgramacionSeeder::class);

        $temporadas = Temporada::query()
            ->where('nombre', PruebaUsabilidadProgramacionSeeder::NOMBRE_TEMPORADA)
            ->get();
        $this->assertCount(1, $temporadas);

        $temporada = $temporadas->first();
        $this->assertNotNull($temporada);
        $this->assertSame('activa', $temporada->estado);
        $this->assertSame(Temporada::TIPO_LIGA, $temporada->tipo);

        $grupo = Grupo::query()
            ->where('temporada_id', $temporada->id)
            ->where('nombre', PruebaUsabilidadProgramacionSeeder::NOMBRE_GRUPO)
            ->withCount(['equipos', 'jornadas'])
            ->sole();

        $this->assertSame(PruebaUsabilidadProgramacionSeeder::EQUIPOS, $grupo->equipos_count);
        $this->assertSame(0, $grupo->jornadas_count);

        $canchasDisponibles = Cancha::query()
            ->where('estado', 'Disponible')
            ->where('capacidad_partidos_consecutivos', '>=', 4)
            ->count();
        $this->assertGreaterThanOrEqual(PruebaUsabilidadProgramacionSeeder::CANCHAS_DISPONIBLES, $canchasDisponibles);

        $programador = User::query()
            ->where('email', PruebaUsabilidadProgramacionSeeder::CORREO_PROGRAMADOR)
            ->sole();

        $this->actingAs($programador)
            ->get(route('grupos.generar-rol', $grupo))
            ->assertOk()
            ->assertSee('Grupo Prueba 10 Equipos');
    }

    public function test_seeder_de_usabilidad_se_bloquea_en_produccion(): void
    {
        $entornoOriginal = app()->environment();
        app()['env'] = 'production';

        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('producción');

            app(PruebaUsabilidadProgramacionSeeder::class)->run();
        } finally {
            app()['env'] = $entornoOriginal;
        }
    }

    public function test_programador_arma_ajusta_y_publica_flujo_completo_de_10_equipos(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(PruebaUsabilidadProgramacionSeeder::class);

        $programador = User::query()->where('email', PruebaUsabilidadProgramacionSeeder::CORREO_PROGRAMADOR)->sole();
        $admin = User::query()->where('email', PruebaUsabilidadProgramacionSeeder::CORREO_ADMIN)->sole();

        $temporada = Temporada::query()
            ->where('nombre', PruebaUsabilidadProgramacionSeeder::NOMBRE_TEMPORADA)
            ->sole();
        $grupo = Grupo::query()
            ->where('temporada_id', $temporada->id)
            ->where('nombre', PruebaUsabilidadProgramacionSeeder::NOMBRE_GRUPO)
            ->sole();
        $canchasIds = Cancha::query()
            ->where('estado', 'Disponible')
            ->orderBy('id')
            ->pluck('id')
            ->take(3)
            ->all();

        $horarios = ['09:00', '11:00', '13:00', '15:00'];

        // 1. Acceso inicial a la vista de generación del rol
        $this->actingAs($programador)
            ->get(route('grupos.generar-rol', $grupo))
            ->assertOk();

        // 2. Previsualizar el rol completo de 10 equipos (9 jornadas, 5 partidos por jornada, 0 descansos)
        $respuestaPreview = $this->actingAs($programador)
            ->postJson(route('grupos.previsualizar-rol', $grupo), [
                'fecha_inicio' => '2026-10-10',
                'intervalo_dias' => 7,
                'dias_duracion' => 1,
                'vueltas' => 1,
                'asignar_horarios' => true,
                'cancha_ids' => $canchasIds,
                'horarios' => $horarios,
            ]);

        $respuestaPreview->assertOk();
        $propuesta = $respuestaPreview->json();
        $this->assertIsArray($propuesta);
        $this->assertCount(9, $propuesta['jornadas']);
        $this->assertCount(5, $propuesta['jornadas'][0]['partidos']);
        $this->assertNull($propuesta['jornadas'][0]['equipo_descanso_id']);

        // 3. Confirmar el rol y auto-asignar canchas y horarios sin conflictos
        $this->actingAs($programador)
            ->post(route('grupos.confirmar-rol', $grupo), [
                'fixture_payload' => json_encode($propuesta, JSON_THROW_ON_ERROR),
                'asignar_horarios' => true,
                'cancha_ids' => $canchasIds,
                'horarios' => $horarios,
            ])
            ->assertRedirect(route('grupos.jornadas.index', $grupo))
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('programacion_conflictos');

        $jornada1 = Jornada::query()
            ->where('grupo_id', $grupo->id)
            ->where('numero_jornada', 1)
            ->with(['partidos.local', 'partidos.visitante'])
            ->sole();

        $this->assertSame(Jornada::ESTADO_BORRADOR, $jornada1->estado);
        $this->assertCount(5, $jornada1->partidos);
        foreach ($jornada1->partidos as $partido) {
            $this->assertNotNull($partido->cancha_id);
            $this->assertNotNull($partido->fecha_partido);
            $this->assertNotNull($partido->hora_partido);
        }

        // 4. Ajuste manual rápido en borrador (intercambio de horarios entre 2 partidos con motivo auditable, HU-034)
        /** @var Partido $partidoA */
        $partidoA = $jornada1->partidos[0];
        /** @var Partido $partidoB */
        $partidoB = $jornada1->partidos[1];
        $horaOriginalA = $partidoA->hora_partido;
        $horaOriginalB = $partidoB->hora_partido;

        $this->actingAs($programador)
            ->post(route('jornadas.ajustar-borrador', $jornada1), [
                'operacion' => 'intercambiar_horarios',
                'partido_origen_id' => $partidoA->id,
                'partido_destino_id' => $partidoB->id,
                'motivo' => 'Cambio solicitado por logística regional del club.',
            ])
            ->assertRedirect(route('jornadas.show', $jornada1))
            ->assertSessionHasNoErrors();

        $this->assertSame($horaOriginalB, $partidoA->fresh()?->hora_partido);
        $this->assertSame($horaOriginalA, $partidoB->fresh()?->hora_partido);
        $this->assertGreaterThan(0, AjusteProgramacion::query()->where('jornada_id', $jornada1->id)->count());

        // 5. Envío a revisión, aprobación y publicación final (sin conflictos bloqueantes)
        $this->actingAs($programador)
            ->post(route('jornadas.enviar-revision', $jornada1))
            ->assertRedirect(route('jornadas.show', $jornada1))
            ->assertSessionHasNoErrors();
        $this->assertSame(Jornada::ESTADO_EN_REVISION, $jornada1->fresh()?->estado);

        $this->actingAs($admin)
            ->post(route('jornadas.aprobar', $jornada1))
            ->assertRedirect(route('jornadas.show', $jornada1))
            ->assertSessionHasNoErrors();
        $this->assertSame(Jornada::ESTADO_APROBADA, $jornada1->fresh()?->estado);

        $this->actingAs($programador)
            ->post(route('jornadas.publicar', $jornada1))
            ->assertRedirect(route('jornadas.show', $jornada1))
            ->assertSessionHasNoErrors();
        $this->assertSame(Jornada::ESTADO_PUBLICADA, $jornada1->fresh()?->estado);

        // 6. Verificación en el portal público (/programacion)
        $respuestaPortal = $this->get(route('portal.programacion', ['semana' => '2026-10-05']));
        $respuestaPortal->assertOk()
            ->assertSee($partidoA->local->nombre)
            ->assertSee($partidoA->visitante->nombre);
    }
}
