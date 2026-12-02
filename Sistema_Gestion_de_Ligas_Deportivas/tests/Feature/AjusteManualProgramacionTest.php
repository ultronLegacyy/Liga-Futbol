<?php

namespace Tests\Feature;

use App\Models\AjusteProgramacion;
use App\Models\BloqueoCancha;
use App\Models\Cancha;
use App\Models\Categoria;
use App\Models\Club;
use App\Models\Equipo;
use App\Models\Grupo;
use App\Models\Jornada;
use App\Models\Partido;
use App\Models\Temporada;
use App\Models\User;
use App\Services\GeneradorEnfrentamientosService;
use App\Services\ProgramacionJornadaService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

/**
 * Pruebas de integración y seguridad para SCRUM-65 (HU-034 / RF-07.4):
 * Ajustar manualmente la programación generada automáticamente con registro obligatorio de quién y por qué.
 */
class AjusteManualProgramacionTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private User $programador;

    private Temporada $temporada;

    private Grupo $grupo;

    private GeneradorEnfrentamientosService $generadorService;

    private int $clubSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);

        $this->admin = $this->crearUsuario('admin.hu034@liga.com', 'Administrador General', 'Admin HU034');
        $this->programador = $this->crearUsuario('prog.hu034@liga.com', 'Programador de Partidos', 'Programador HU034');

        $this->temporada = Temporada::factory()->activa()->create([
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => '2027-12-31',
        ]);
        $categoria = Categoria::factory()->create(['temporada_id' => $this->temporada->id]);
        $this->grupo = Grupo::factory()->create([
            'categoria_id' => $categoria->id,
            'temporada_id' => $this->temporada->id,
        ]);

        $this->generadorService = app(GeneradorEnfrentamientosService::class);
    }

    public function test_borrador_generado_y_autoprogramado_marca_trazabilidad_automatica(): void
    {
        [$jornada, $partidos] = $this->generarBorradorAutoProgramado(4);

        $this->assertTrue($jornada->esGeneradaAutomaticamente());
        $this->assertSame(Jornada::ESTADO_BORRADOR, $jornada->estado);
        $this->assertCount(2, $partidos);

        foreach ($partidos as $partido) {
            $this->assertTrue($partido->esBorrador());
            $this->assertTrue($partido->esGeneradoAutomaticamente());
            $this->assertTrue($partido->esProgramadoAutomaticamente());
            $this->assertNotNull($partido->cancha_id);
            $this->assertNotNull($partido->hora_partido);
        }
    }

    public function test_ajuste_manual_de_cancha_en_borrador_automatico_exige_motivo_y_guarda_autor_y_por_que(): void
    {
        [$jornada, $partidos, $canchas] = $this->generarBorradorAutoProgramado(4);
        $partido = $partidos[0];
        $canchaAlterna = Cancha::factory()->create(['nombre' => 'Cancha Alterna HU034', 'estado' => 'Disponible']);

        // 1. Sin motivo -> rechazado
        $this->actingAs($this->programador)
            ->from(route('partidos.edit', $partido))
            ->put(route('partidos.update', $partido), [
                'equipo_local_id' => $partido->equipo_local_id,
                'equipo_visitante_id' => $partido->equipo_visitante_id,
                'cancha_id' => $canchaAlterna->id,
                'fecha_partido' => $partido->fecha_partido->toDateString(),
                'hora_partido' => substr((string) $partido->hora_partido, 0, 5),
            ])
            ->assertSessionHasErrors('motivo');

        $this->assertSame($partido->cancha_id, $partido->fresh()->cancha_id);
        $this->assertDatabaseCount('ajustes_programacion', 0);

        // 2. Motivo demasiado corto (< 10 caracteres) -> rechazado
        $this->actingAs($this->programador)
            ->put(route('partidos.update', $partido), [
                'equipo_local_id' => $partido->equipo_local_id,
                'equipo_visitante_id' => $partido->equipo_visitante_id,
                'cancha_id' => $canchaAlterna->id,
                'fecha_partido' => $partido->fecha_partido->toDateString(),
                'hora_partido' => substr((string) $partido->hora_partido, 0, 5),
                'motivo' => 'Corto',
            ])
            ->assertSessionHasErrors('motivo');

        // 3. Motivo tipo arreglo (payload malformado) -> 422 sin error 500
        $this->actingAs($this->programador)
            ->put(route('partidos.update', $partido), [
                'equipo_local_id' => $partido->equipo_local_id,
                'equipo_visitante_id' => $partido->equipo_visitante_id,
                'cancha_id' => $canchaAlterna->id,
                'fecha_partido' => $partido->fecha_partido->toDateString(),
                'hora_partido' => substr((string) $partido->hora_partido, 0, 5),
                'motivo' => ['invalido'],
            ])
            ->assertSessionHasErrors('motivo');

        // 4. Ajuste válido con motivo explicativo -> guarda quién, por qué y conserva estado borrador
        $canchaAnteriorId = $partido->cancha_id;
        $motivo = 'Cambio manual a cancha alterna por mantenimiento de luminarias en sede original.';

        $this->actingAs($this->programador)
            ->put(route('partidos.update', $partido), [
                'equipo_local_id' => $partido->equipo_local_id,
                'equipo_visitante_id' => $partido->equipo_visitante_id,
                'cancha_id' => $canchaAlterna->id,
                'fecha_partido' => $partido->fecha_partido->toDateString(),
                'hora_partido' => substr((string) $partido->hora_partido, 0, 5),
                'motivo' => $motivo,
            ])
            ->assertRedirect(route('jornadas.show', $jornada))
            ->assertSessionHas('success');

        $partidoActualizado = $partido->fresh();
        $this->assertSame($canchaAlterna->id, $partidoActualizado->cancha_id);
        $this->assertSame(Partido::ESTADO_BORRADOR, $partidoActualizado->estado);

        $ajuste = AjusteProgramacion::query()->where('partido_id', $partido->id)->first();
        $this->assertNotNull($ajuste);
        $this->assertSame(AjusteProgramacion::TIPO_CANCHA, $ajuste->tipo_ajuste);
        $this->assertSame($this->programador->id, $ajuste->usuario_id);
        $this->assertSame($canchaAnteriorId, $ajuste->cancha_anterior_id);
        $this->assertSame($canchaAlterna->id, $ajuste->cancha_nueva_id);
        $this->assertSame($motivo, $ajuste->motivo);

        $this->assertDatabaseHas('auditoria_logs', [
            'tabla_afectada' => 'partidos',
            'registro_id' => $partido->id,
            'usuario_id' => $this->programador->id,
            'motivo' => $motivo,
        ]);
    }

    public function test_ajuste_manual_de_horario_en_borrador_automatico_registra_motivo_y_autor(): void
    {
        [$jornada, $partidos] = $this->generarBorradorAutoProgramado(4);
        $partido = $partidos[0];
        $nuevaFecha = $jornada->fecha_fin->toDateString();
        $nuevaHora = '17:00';
        $motivo = 'Ajuste de horario solicitado por escuela anfitriona para evitar traslape escolar.';

        $this->actingAs($this->programador)
            ->put(route('partidos.update', $partido), [
                'equipo_local_id' => $partido->equipo_local_id,
                'equipo_visitante_id' => $partido->equipo_visitante_id,
                'cancha_id' => $partido->cancha_id,
                'fecha_partido' => $nuevaFecha,
                'hora_partido' => $nuevaHora,
                'motivo' => $motivo,
            ])
            ->assertRedirect(route('jornadas.show', $jornada));

        $partidoFresh = $partido->fresh();
        $this->assertSame(Partido::ESTADO_BORRADOR, $partidoFresh->estado);
        $this->assertSame($nuevaFecha, $partidoFresh->fecha_partido->toDateString());
        $this->assertSame('17:00:00', $partidoFresh->hora_partido);

        $this->assertDatabaseHas('ajustes_programacion', [
            'partido_id' => $partido->id,
            'usuario_id' => $this->programador->id,
            'tipo_ajuste' => AjusteProgramacion::TIPO_HORARIO,
            'fecha_nueva' => $nuevaFecha,
            'hora_nueva' => '17:00:00',
            'motivo' => $motivo,
        ]);
    }

    public function test_ajuste_manual_de_enfrentamiento_individual_y_entre_partidos_y_descanso(): void
    {
        // 1. Caso con 5 equipos (descanso rotativo) para probar intercambio partido <-> descanso y partido <-> partido
        [$jornada, $partidos] = $this->generarBorradorAutoProgramado(5);
        $this->assertNotNull($jornada->equipo_descanso_id);
        $partidoA = $partidos[0];
        $partidoB = $partidos[1];
        $descansoInicialId = $jornada->equipo_descanso_id;

        // 1a. Intercambiar visitante de partidoA con el equipo en descanso
        $visitanteOriginalA = $partidoA->equipo_visitante_id;
        $motivoDescanso = 'Ajuste de enfrentamiento con el equipo en descanso por torneo estatal.';

        $this->actingAs($this->programador)
            ->post(route('jornadas.ajustar-borrador', $jornada), [
                'operacion' => 'intercambiar_equipos',
                'partido_origen_id' => $partidoA->id,
                'lado_origen' => 'visitante',
                'tipo_destino' => 'descanso',
                'motivo' => $motivoDescanso,
            ])
            ->assertRedirect(route('jornadas.show', $jornada))
            ->assertSessionHas('success');

        $this->assertSame($descansoInicialId, $partidoA->fresh()->equipo_visitante_id);
        $this->assertSame($visitanteOriginalA, $jornada->fresh()->equipo_descanso_id);
        $this->assertDatabaseHas('ajustes_programacion', [
            'jornada_id' => $jornada->id,
            'partido_id' => $partidoA->id,
            'usuario_id' => $this->programador->id,
            'tipo_ajuste' => AjusteProgramacion::TIPO_ENFRENTAMIENTO,
            'equipo_visitante_anterior_id' => $visitanteOriginalA,
            'equipo_visitante_nuevo_id' => $descansoInicialId,
            'motivo' => $motivoDescanso,
        ]);

        // 1b. Intercambiar local de partidoA con visitante de partidoB
        $localA = $partidoA->fresh()->equipo_local_id;
        $visitanteB = $partidoB->fresh()->equipo_visitante_id;
        $motivoCruce = 'Reorganización de enfrentamientos entre partidos del mismo borrador semanal.';

        $this->actingAs($this->admin)
            ->post(route('jornadas.ajustar-borrador', $jornada), [
                'operacion' => 'intercambiar_equipos',
                'partido_origen_id' => $partidoA->id,
                'lado_origen' => 'local',
                'tipo_destino' => 'partido',
                'partido_destino_id' => $partidoB->id,
                'lado_destino' => 'visitante',
                'motivo' => $motivoCruce,
            ])
            ->assertRedirect(route('jornadas.show', $jornada))
            ->assertSessionHas('success');

        $this->assertSame($visitanteB, $partidoA->fresh()->equipo_local_id);
        $this->assertSame($localA, $partidoB->fresh()->equipo_visitante_id);
        $this->assertDatabaseHas('ajustes_programacion', [
            'partido_id' => $partidoA->id,
            'usuario_id' => $this->admin->id,
            'tipo_ajuste' => AjusteProgramacion::TIPO_ENFRENTAMIENTO,
            'motivo' => $motivoCruce,
        ]);
        $this->assertDatabaseHas('ajustes_programacion', [
            'partido_id' => $partidoB->id,
            'usuario_id' => $this->admin->id,
            'tipo_ajuste' => AjusteProgramacion::TIPO_ENFRENTAMIENTO,
            'motivo' => $motivoCruce,
        ]);

        // 1c. Edición individual de enfrentamiento en borrador generado automáticamente exige motivo
        $equipoLibre = $this->crearEquipo('Equipo Comodin HU034');
        $this->actingAs($this->programador)
            ->put(route('partidos.update', $partidoB), [
                'equipo_local_id' => $equipoLibre->id,
                'equipo_visitante_id' => $partidoB->fresh()->equipo_visitante_id,
                'cancha_id' => $partidoB->cancha_id,
                'fecha_partido' => $partidoB->fecha_partido->toDateString(),
                'hora_partido' => substr((string) $partidoB->hora_partido, 0, 5),
            ])
            ->assertSessionHasErrors('motivo');
    }

    public function test_intercambio_horarios_entre_partidos_y_validacion_de_bloqueo_cancha(): void
    {
        [$jornada, $partidos] = $this->generarBorradorAutoProgramado(4);
        $partidoA = $partidos[0];
        $partidoB = $partidos[1];

        $canchaA = $partidoA->cancha_id;
        $horaA = $partidoA->hora_partido;
        $fechaA = $partidoA->fecha_partido->toDateString();

        $canchaB = $partidoB->cancha_id;
        $horaB = $partidoB->hora_partido;
        $fechaB = $partidoB->fecha_partido->toDateString();

        // Forzar que realmente difieran en cancha u hora antes de intercambiar
        $this->assertTrue($canchaA !== $canchaB || $horaA !== $horaB || $fechaA !== $fechaB);

        $motivoSwap = 'Intercambio de sede y horario entre los dos partidos para equilibrar traslados.';
        $this->actingAs($this->programador)
            ->post(route('jornadas.ajustar-borrador', $jornada), [
                'operacion' => 'intercambiar_horarios',
                'partido_origen_id' => $partidoA->id,
                'partido_destino_id' => $partidoB->id,
                'motivo' => $motivoSwap,
            ])
            ->assertRedirect(route('jornadas.show', $jornada))
            ->assertSessionHas('success');

        $this->assertSame($canchaB, $partidoA->fresh()->cancha_id);
        $this->assertSame($horaB, $partidoA->fresh()->hora_partido);
        $this->assertSame($canchaA, $partidoB->fresh()->cancha_id);
        $this->assertSame($horaA, $partidoB->fresh()->hora_partido);

        // Si bloqueamos ahora la cancha destino en esa fecha y reintentamos otro cambio, debe revertir transacción
        $inicioBloqueo = $partidoB->fresh()->fecha_partido->copy()->setTimeFromTimeString((string) $partidoB->fresh()->hora_partido);
        BloqueoCancha::create([
            'cancha_id' => $canchaA,
            'fecha_inicio' => $inicioBloqueo->copy()->subMinutes(15),
            'fecha_fin' => $inicioBloqueo->copy()->addHours(2),
            'motivo' => 'Evento municipal',
        ]);

        $antesTotal = AjusteProgramacion::query()->count();
        $this->actingAs($this->programador)
            ->post(route('jornadas.ajustar-borrador', $jornada), [
                'operacion' => 'intercambiar_horarios',
                'partido_origen_id' => $partidoA->id,
                'partido_destino_id' => $partidoB->id,
                'motivo' => 'Intento de intercambio hacia cancha bloqueada que debe abortar.',
            ])
            ->assertSessionHasErrors('cancha_id');

        $this->assertSame($antesTotal, AjusteProgramacion::query()->count());
    }

    public function test_vistas_muestran_motivo_y_autor_en_jornada_edit_e_historial(): void
    {
        [$jornada, $partidos] = $this->generarBorradorAutoProgramado(4);
        $partido = $partidos[0];
        $canchaAlterna = Cancha::factory()->create(['nombre' => 'Cancha Vista HU034', 'estado' => 'Disponible']);
        $motivo = 'Motivo visible en vistas para verificar quién realizó el ajuste manual.';

        $this->actingAs($this->programador)
            ->get(route('partidos.edit', $partido))
            ->assertOk()
            ->assertSee('Borrador generado automáticamente (HU-034 / RF-07.4)')
            ->assertSee('Motivo del ajuste manual')
            ->assertSee('Sin árbitro asignado');

        $this->actingAs($this->programador)
            ->put(route('partidos.update', $partido), [
                'equipo_local_id' => $partido->equipo_local_id,
                'equipo_visitante_id' => $partido->equipo_visitante_id,
                'cancha_id' => $canchaAlterna->id,
                'fecha_partido' => $partido->fecha_partido->toDateString(),
                'hora_partido' => substr((string) $partido->hora_partido, 0, 5),
                'motivo' => $motivo,
            ])
            ->assertRedirect(route('jornadas.show', $jornada));

        $ajuste = AjusteProgramacion::query()->where('partido_id', $partido->id)->firstOrFail();
        $this->assertTrue($ajuste->cambioCancha());
        $this->assertFalse($ajuste->cambioHorario());
        $this->assertFalse($ajuste->cambioEnfrentamiento());

        $this->actingAs($this->programador)
            ->get(route('jornadas.show', $jornada))
            ->assertOk()
            ->assertSee('Generada automáticamente')
            ->assertSee('Ajuste manual del borrador entre partidos (HU-034 / RF-07.4)')
            ->assertSee('Historial de ajustes manuales del borrador (HU-034)')
            ->assertSee($this->programador->name)
            ->assertSee($motivo)
            ->assertDontSee('Horario:');

        $this->actingAs($this->programador)
            ->get(route('partidos.historial', $partido))
            ->assertOk()
            ->assertSee('Ajustes Manuales al Borrador (HU-034 / RF-07.4)')
            ->assertSee('Sin cambio de equipos')
            ->assertSee($canchaAlterna->nombre)
            ->assertSee($this->programador->name)
            ->assertSee($motivo);
    }

    public function test_publicacion_posterior_y_sobrescritura_borrador_conservan_integridad(): void
    {
        [$jornada, $partidos] = $this->generarBorradorAutoProgramado(4);
        $partido = $partidos[0];
        $canchaAlterna = Cancha::factory()->create(['nombre' => 'Cancha Publicar HU034', 'estado' => 'Disponible']);

        $this->actingAs($this->programador)
            ->put(route('partidos.update', $partido), [
                'equipo_local_id' => $partido->equipo_local_id,
                'equipo_visitante_id' => $partido->equipo_visitante_id,
                'cancha_id' => $canchaAlterna->id,
                'fecha_partido' => $partido->fecha_partido->toDateString(),
                'hora_partido' => substr((string) $partido->hora_partido, 0, 5),
                'motivo' => 'Ajuste previo a enviar la jornada a revisión y publicación.',
            ])
            ->assertRedirect(route('jornadas.show', $jornada));

        // Enviar a revisión -> Aprobar -> Publicar funciona normalmente
        $this->actingAs($this->programador)
            ->post(route('jornadas.enviar-revision', $jornada))
            ->assertRedirect(route('jornadas.show', $jornada));
        $this->actingAs($this->admin)
            ->post(route('jornadas.aprobar', $jornada))
            ->assertRedirect(route('jornadas.show', $jornada));
        $this->actingAs($this->programador)
            ->post(route('jornadas.publicar', $jornada))
            ->assertRedirect(route('jornadas.show', $jornada));

        $this->assertSame(Jornada::ESTADO_PUBLICADA, $jornada->fresh()->estado);
        $this->assertSame(Partido::ESTADO_PROGRAMADO, $partido->fresh()->estado);

        // Además: un nuevo borrador ajustado que sea sobrescrito al regenerar no falla por FKs
        $categoria2 = Categoria::factory()->create(['temporada_id' => $this->temporada->id]);
        $grupo2 = Grupo::factory()->create(['categoria_id' => $categoria2->id, 'temporada_id' => $this->temporada->id]);
        for ($i = 1; $i <= 4; $i++) {
            $club = Club::create(['nombre' => 'Club Sobrescribir '.$i]);
            Equipo::create(['club_id' => $club->id, 'grupo_id' => $grupo2->id, 'nombre' => 'Eq Sob '.$i]);
        }

        $this->actingAs($this->programador);

        $propuesta1 = $this->generadorService->generarPropuestaRol($grupo2, [
            'fecha_inicio' => '2026-06-06',
            'asignar_horarios' => true,
        ]);
        $this->generadorService->guardarRolGenerado($grupo2, $propuesta1, false, true);
        $partidoSob = $grupo2->jornadas()->first()->partidos()->first();

        $this->actingAs($this->programador)
            ->put(route('partidos.update', $partidoSob), [
                'equipo_local_id' => $partidoSob->equipo_local_id,
                'equipo_visitante_id' => $partidoSob->equipo_visitante_id,
                'cancha_id' => $canchaAlterna->id,
                'fecha_partido' => $partidoSob->fecha_partido->toDateString(),
                'hora_partido' => substr((string) $partidoSob->hora_partido, 0, 5),
                'motivo' => 'Ajuste que se conservará en historial aunque se regenere el rol.',
            ])
            ->assertRedirect();

        $this->actingAs($this->programador)
            ->post(route('grupos.previsualizar-rol', $grupo2), [
                'fecha_inicio' => '2026-06-13',
                'intervalo_dias' => 7,
                'dias_duracion' => 1,
                'vueltas' => 1,
                'sobrescribir' => 1,
            ])
            ->assertOk()
            ->assertSee('Atención: existen 1 ajuste(s) manual(es) en las jornadas actuales (HU-034)');

        $propuesta2 = $this->generadorService->generarPropuestaRol($grupo2, [
            'fecha_inicio' => '2026-06-13',
            'asignar_horarios' => false,
        ]);
        $resultadoSobrescritura = $this->generadorService->guardarRolGenerado($grupo2, $propuesta2, true, false);
        $this->assertSame(3, $resultadoSobrescritura['jornadas_creadas']);

        $ajusteHuerfano = AjusteProgramacion::query()->where('grupo_id', $grupo2->id)->first();
        $this->assertNotNull($ajusteHuerfano);
        $this->assertNull($ajusteHuerfano->partido_id);
        $this->assertNull($ajusteHuerfano->jornada_id);

        $this->actingAs($this->programador)
            ->get(route('grupos.jornadas.index', $grupo2))
            ->assertOk()
            ->assertSee('Historial de ajustes manuales del grupo (HU-034)')
            ->assertSee('Jornada previa (regenerada)')
            ->assertSee('Ajuste que se conservará en historial aunque se regenere el rol.');
    }

    public function test_rbac_inmutabilidad_modelo_y_bloqueos_de_temporada_y_estado(): void
    {
        [$jornada, $partidos] = $this->generarBorradorAutoProgramado(4);
        $partidoA = $partidos[0];
        $partidoB = $partidos[1];

        $rolesDenegados = ['Tesorero', 'Delegado del Club', 'Árbitro en Campo', 'Jugador', 'Capturista'];
        foreach ($rolesDenegados as $idx => $rol) {
            $u = $this->crearUsuario("sinperm{$idx}@liga.com", $rol);
            $this->actingAs($u)
                ->post(route('jornadas.ajustar-borrador', $jornada), [
                    'operacion' => 'intercambiar_horarios',
                    'partido_origen_id' => $partidoA->id,
                    'partido_destino_id' => $partidoB->id,
                    'motivo' => 'Intento sin autorización para ajustar programación.',
                ])
                ->assertForbidden();
        }

        // Inmutabilidad del modelo AjusteProgramacion
        $this->actingAs($this->programador)
            ->post(route('jornadas.ajustar-borrador', $jornada), [
                'operacion' => 'intercambiar_horarios',
                'partido_origen_id' => $partidoA->id,
                'partido_destino_id' => $partidoB->id,
                'motivo' => 'Ajuste válido para verificar inmutabilidad posterior.',
            ])
            ->assertRedirect();

        $ajuste = AjusteProgramacion::query()->firstOrFail();

        try {
            $ajuste->update(['motivo' => 'Intento de alteración fraudulenta']);
            $this->fail('Se esperaba LogicException al intentar modificar un AjusteProgramacion.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        try {
            $ajuste->delete();
            $this->fail('Se esperaba LogicException al intentar eliminar un AjusteProgramacion.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        // Jornada en revisión bloquea ajuste entre partidos (403)
        $jornada->update(['estado' => Jornada::ESTADO_EN_REVISION]);
        $this->actingAs($this->programador)
            ->post(route('jornadas.ajustar-borrador', $jornada), [
                'operacion' => 'intercambiar_horarios',
                'partido_origen_id' => $partidoA->id,
                'partido_destino_id' => $partidoB->id,
                'motivo' => 'Intento de ajuste sobre jornada que ya está en revisión.',
            ])
            ->assertForbidden();

        // Temporada cerrada bloquea incluso al Administrador General
        $jornada->update(['estado' => Jornada::ESTADO_BORRADOR]);
        $this->temporada->update(['estado' => 'cerrada']);
        $this->actingAs($this->admin)
            ->post(route('jornadas.ajustar-borrador', $jornada), [
                'operacion' => 'intercambiar_horarios',
                'partido_origen_id' => $partidoA->id,
                'partido_destino_id' => $partidoB->id,
                'motivo' => 'Intento de ajuste en temporada ya cerrada.',
            ])
            ->assertForbidden();
    }

    public function test_mensajes_validacion_en_espanol_en_ajustar_borrador_para_tipos_invalidos(): void
    {
        [$jornada] = $this->generarBorradorAutoProgramado(4);
        $motivoValido = 'Motivo válido para probar mensajes de validación en español.';

        $r1 = $this->actingAs($this->programador)
            ->post(route('jornadas.ajustar-borrador', $jornada), [
                'operacion' => ['intercambiar_horarios'],
                'partido_origen_id' => 'abc',
                'partido_destino_id' => 4.5,
                'motivo' => $motivoValido,
            ]);
        $r1->assertSessionHasErrors([
            'operacion' => 'La operación de ajuste debe ser una cadena de texto válida.',
            'partido_origen_id' => 'El partido de origen seleccionado no es válido.',
            'partido_destino_id' => 'El partido de destino seleccionado no es válido.',
        ]);

        $r2 = $this->actingAs($this->programador)
            ->post(route('jornadas.ajustar-borrador', $jornada), [
                'operacion' => 'intercambiar_equipos',
                'partido_origen_id' => [3],
                'lado_origen' => ['local'],
                'tipo_destino' => ['descanso'],
                'lado_destino' => ['visitante'],
                'motivo' => $motivoValido,
            ]);
        $r2->assertSessionHasErrors([
            'partido_origen_id' => 'El partido de origen seleccionado no es válido.',
            'lado_origen' => 'El rol del equipo de origen debe ser una cadena de texto válida.',
            'tipo_destino' => 'El destino del intercambio debe ser una cadena de texto válida.',
            'lado_destino' => 'El rol del equipo de destino debe ser una cadena de texto válida.',
        ]);
    }

    public function test_intercambio_con_equipo_descanso_sancionado_es_rechazado(): void
    {
        [$jornada, $partidos] = $this->generarBorradorAutoProgramado(5);
        $partidoA = $partidos[0];
        $equipoDescanso = Equipo::query()->findOrFail($jornada->equipo_descanso_id);
        $equipoDescanso->update(['partidos_default_acumulados' => 3]);

        $visitanteOriginalId = $partidoA->equipo_visitante_id;

        $this->actingAs($this->programador)
            ->post(route('jornadas.ajustar-borrador', $jornada), [
                'operacion' => 'intercambiar_equipos',
                'partido_origen_id' => $partidoA->id,
                'lado_origen' => 'visitante',
                'tipo_destino' => 'descanso',
                'motivo' => 'Intento de ingreso de equipo en descanso con sanción por defaults.',
            ])
            ->assertSessionHasErrors('tipo_destino');

        $this->assertSame($visitanteOriginalId, $partidoA->fresh()->equipo_visitante_id);
        $this->assertSame($equipoDescanso->id, $jornada->fresh()->equipo_descanso_id);
        $this->assertDatabaseCount('ajustes_programacion', 0);
    }

    public function test_servicio_rechaza_ajuste_si_jornada_no_es_borrador_y_protege_equipo_contra_si_mismo(): void
    {
        [$jornada, $partidos] = $this->generarBorradorAutoProgramado(4);
        $partidoA = $partidos[0];
        $partidoB = $partidos[1];
        $service = app(ProgramacionJornadaService::class);

        // 1. Guarda interna dentro del lockForUpdate cuando la jornada ya salió de borrador
        $jornada->update(['estado' => Jornada::ESTADO_EN_REVISION]);
        try {
            $service->ajustarEnfrentamientoOIntercambioBorrador($jornada, [
                'operacion' => 'intercambiar_horarios',
                'partido_origen_id' => $partidoA->id,
                'partido_destino_id' => $partidoB->id,
                'motivo' => 'Prueba directa del servicio sobre jornada en revisión.',
            ], $this->programador);
            $this->fail('Se esperaba ValidationException cuando la jornada ya no está en borrador.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('operacion', $e->errors());
        }

        // 2. Guarda defensiva contra enfrentamiento de un equipo consigo mismo
        $jornada->update(['estado' => Jornada::ESTADO_BORRADOR]);
        $partidoB->update(['equipo_local_id' => $partidoA->equipo_local_id]);

        try {
            $service->ajustarEnfrentamientoOIntercambioBorrador($jornada, [
                'operacion' => 'intercambiar_equipos',
                'partido_origen_id' => $partidoA->id,
                'lado_origen' => 'visitante',
                'tipo_destino' => 'partido',
                'partido_destino_id' => $partidoB->id,
                'lado_destino' => 'local',
                'motivo' => 'Prueba directa de guarda defensiva contra equipo duplicado.',
            ], $this->programador);
            $this->fail('Se esperaba ValidationException al provocar enfrentamiento de un equipo contra sí mismo.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('partido_destino_id', $e->errors());
        }
    }

    public function test_concurrencia_secuencial_y_auditoria_por_modelo_en_jornada_autoprogramada(): void
    {
        [$jornada, $partidos] = $this->generarBorradorAutoProgramado(4);
        $partidoA = $partidos[0];
        $partidoB = $partidos[1];

        $this->assertDatabaseHas('auditoria_logs', [
            'tabla_afectada' => 'jornadas',
            'registro_id' => $jornada->id,
        ]);

        $canchaOrigA = $partidoA->cancha_id;
        $horaOrigA = $partidoA->hora_partido;
        $canchaOrigB = $partidoB->cancha_id;
        $horaOrigB = $partidoB->hora_partido;

        $this->actingAs($this->programador)
            ->post(route('jornadas.ajustar-borrador', $jornada), [
                'operacion' => 'intercambiar_horarios',
                'partido_origen_id' => $partidoA->id,
                'partido_destino_id' => $partidoB->id,
                'motivo' => 'Primer intercambio consecutivo sobre el mismo par de partidos.',
            ])
            ->assertRedirect();

        $this->actingAs($this->programador)
            ->post(route('jornadas.ajustar-borrador', $jornada), [
                'operacion' => 'intercambiar_horarios',
                'partido_origen_id' => $partidoA->id,
                'partido_destino_id' => $partidoB->id,
                'motivo' => 'Segundo intercambio consecutivo restaurando horarios originales.',
            ])
            ->assertRedirect();

        $this->assertSame($canchaOrigA, $partidoA->fresh()->cancha_id);
        $this->assertSame($horaOrigA, $partidoA->fresh()->hora_partido);
        $this->assertSame($canchaOrigB, $partidoB->fresh()->cancha_id);
        $this->assertSame($horaOrigB, $partidoB->fresh()->hora_partido);
        $this->assertSame(4, AjusteProgramacion::query()->where('jornada_id', $jornada->id)->count());
    }

    /**
     * @return array{0: Jornada, 1: array<int, Partido>, 2: array<int, Cancha>}
     */
    private function generarBorradorAutoProgramado(int $cantidadEquipos): array
    {
        for ($i = 1; $i <= $cantidadEquipos; $i++) {
            $this->crearEquipo("Equipo Auto {$i}");
        }

        $canchas = [
            Cancha::factory()->create(['nombre' => 'Cancha Auto 1', 'estado' => 'Disponible']),
            Cancha::factory()->create(['nombre' => 'Cancha Auto 2', 'estado' => 'Disponible']),
        ];

        $propuesta = $this->generadorService->generarPropuestaRol($this->grupo, [
            'fecha_inicio' => '2026-05-02',
            'asignar_horarios' => true,
            'cancha_ids' => [$canchas[0]->id, $canchas[1]->id],
            'horarios' => ['09:00', '11:00', '13:00'],
        ]);

        $this->actingAs($this->programador);

        $this->generadorService->guardarRolGenerado(
            $this->grupo,
            $propuesta,
            false,
            true,
            ['cancha_ids' => [$canchas[0]->id, $canchas[1]->id], 'horarios' => ['09:00', '11:00', '13:00']]
        );

        $jornada = $this->grupo->jornadas()->orderBy('numero_jornada')->firstOrFail();
        $partidos = $jornada->partidos()->orderBy('id')->get()->all();

        return [$jornada, $partidos, $canchas];
    }

    private function crearEquipo(string $nombre): Equipo
    {
        $this->clubSeq++;
        $club = Club::create(['nombre' => "Club HU034 {$this->clubSeq} {$nombre}"]);

        return Equipo::create([
            'club_id' => $club->id,
            'grupo_id' => $this->grupo->id,
            'nombre' => $nombre,
        ]);
    }

    private function crearUsuario(string $email, string $rol, ?string $nombre = null): User
    {
        $usuario = User::create([
            'name' => $nombre ?? 'Usuario '.$rol,
            'email' => $email,
            'password' => Hash::make('secreto123'),
            'estatus' => 'activo',
            'requires_password_change' => false,
        ]);

        $usuario->assignRole($rol);

        return $usuario;
    }
}
