<?php

namespace Tests\Feature;

use App\Models\Arbitro;
use App\Models\BloqueoCancha;
use App\Models\Cancha;
use App\Models\Categoria;
use App\Models\Club;
use App\Models\Equipo;
use App\Models\Grupo;
use App\Models\Jornada;
use App\Models\Partido;
use App\Models\ReprogramacionPartido;
use App\Models\Temporada;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Pruebas completas para HU-029 (SCRUM-44):
 * Gestionar los estados y la reprogramación de partidos (SCRUM-195, SCRUM-196, SCRUM-197, SCRUM-198).
 */
class PartidoEstadosYReprogramacionTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private User $programador;

    private User $tesorero;

    private Temporada $temporada;

    private Grupo $grupo;

    private Jornada $jornada;

    private Cancha $cancha1;

    private Cancha $cancha2;

    private Arbitro $arbitro1;

    private Arbitro $arbitro2;

    private Equipo $local;

    private Equipo $visitante;

    private int $clubIndex = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);

        $this->admin = $this->crearUsuario('admin_estados@liga.com', 'Administrador General');
        $this->programador = $this->crearUsuario('programador_estados@liga.com', 'Programador de Partidos');
        $this->tesorero = $this->crearUsuario('tesorero_estados@liga.com', 'Tesorero');

        $this->temporada = Temporada::factory()->activa()->create([
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => '2026-12-31',
        ]);
        $categoria = Categoria::factory()->create(['temporada_id' => $this->temporada->id]);
        $this->grupo = Grupo::factory()->create(['categoria_id' => $categoria->id]);

        $this->jornada = Jornada::create([
            'grupo_id' => $this->grupo->id,
            'numero_jornada' => 1,
            'fecha_inicio' => '2026-11-20',
            'fecha_fin' => '2026-11-22',
            'estado' => Jornada::ESTADO_BORRADOR,
        ]);

        $this->cancha1 = Cancha::factory()->create([
            'nombre' => 'Cancha Principal',
            'estado' => 'Disponible',
            'capacidad_partidos_consecutivos' => 4,
        ]);

        $this->cancha2 = Cancha::factory()->create([
            'nombre' => 'Cancha Alterna',
            'estado' => 'Disponible',
            'capacidad_partidos_consecutivos' => 4,
        ]);

        $this->arbitro1 = $this->crearArbitro('ARBI900101HDFRRN01');
        $this->arbitro2 = $this->crearArbitro('ARBI900101HDFRRN02');

        $this->local = $this->crearEquipo('Tigres Dorados');
        $this->visitante = $this->crearEquipo('Leones Negros');
    }

    public function test_transicion_valida_de_estados_partido(): void
    {
        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'arbitro_id' => $this->arbitro1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_BORRADOR,
        ]);

        // borrador -> programado
        $this->actingAs($this->programador)
            ->patch(route('partidos.estado.update', $partido), [
                'estado' => Partido::ESTADO_PROGRAMADO,
                'motivo' => 'Programación confirmada para la jornada.',
            ])
            ->assertRedirect(route('jornadas.show', $this->jornada));

        $this->assertSame(Partido::ESTADO_PROGRAMADO, $partido->fresh()->estado);

        // programado -> confirmado
        $this->actingAs($this->programador)
            ->patch(route('partidos.estado.update', $partido), [
                'estado' => Partido::ESTADO_CONFIRMADO,
                'motivo' => 'Confirmación de asistencia de ambos planteles.',
            ])
            ->assertRedirect(route('jornadas.show', $this->jornada));

        $this->assertSame(Partido::ESTADO_CONFIRMADO, $partido->fresh()->estado);

        // confirmado -> en juego
        $this->actingAs($this->programador)
            ->patch(route('partidos.estado.update', $partido), [
                'estado' => Partido::ESTADO_EN_JUEGO,
                'motivo' => 'Inicio del encuentro con silbatazo inicial.',
            ])
            ->assertRedirect(route('jornadas.show', $this->jornada));

        $this->assertSame(Partido::ESTADO_EN_JUEGO, $partido->fresh()->estado);

        // en juego -> finalizado
        $this->actingAs($this->programador)
            ->patch(route('partidos.estado.update', $partido), [
                'estado' => Partido::ESTADO_FINALIZADO,
                'motivo' => 'Finalización formal tras 90 minutos reglamentarios.',
            ])
            ->assertRedirect(route('jornadas.show', $this->jornada));

        $this->assertSame(Partido::ESTADO_FINALIZADO, $partido->fresh()->estado);
    }

    // Auditoría 07/12 (M3): al cancelar, el árbitro queda libre para otro partido en ese mismo horario
    public function test_cancelar_libera_al_arbitro_para_otro_partido_en_el_mismo_horario(): void
    {
        $datos = ['jornada_id' => $this->jornada->id, 'equipo_local_id' => $this->local->id, 'equipo_visitante_id' => $this->visitante->id, 'fecha_partido' => '2026-11-20', 'hora_partido' => '10:00:00', 'estado' => Partido::ESTADO_PROGRAMADO];
        $cancelado = Partido::create($datos + ['cancha_id' => $this->cancha1->id, 'arbitro_id' => $this->arbitro1->id]);

        $this->actingAs($this->programador)
            ->patch(route('partidos.estado.update', $cancelado), ['estado' => Partido::ESTADO_CANCELADO, 'motivo' => 'Fuerza mayor por tormenta eléctrica en la zona.'])
            ->assertSessionHasNoErrors();

        $this->assertNull($cancelado->fresh()->arbitro_id);
        $this->assertDatabaseHas('auditoria_logs', ['tabla_afectada' => 'partidos', 'registro_id' => $cancelado->id, 'accion' => 'actualizar']);
        $inicio = \Illuminate\Support\Carbon::parse('2026-11-20 10:00:00');
        $this->assertNull(app(\App\Services\AsignacionArbitroService::class)->motivoDeRechazoHorario($this->arbitro1, $inicio));
        Partido::create($datos + ['cancha_id' => $this->cancha2->id, 'arbitro_id' => $this->arbitro1->id]);
        $this->assertSame(1, Partido::query()->where('arbitro_id', $this->arbitro1->id)->count());
    }

    public function test_transicion_a_cancelado_o_suspendido_requiere_motivo_obligatorio(): void
    {
        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'arbitro_id' => $this->arbitro1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        // Falla si no se envía motivo para cancelación
        $this->actingAs($this->programador)
            ->patch(route('partidos.estado.update', $partido), [
                'estado' => Partido::ESTADO_CANCELADO,
                'motivo' => '',
            ])
            ->assertSessionHasErrors(['motivo']);

        $this->assertSame(Partido::ESTADO_PROGRAMADO, $partido->fresh()->estado);

        // Pasa si se incluye motivo válido
        $this->actingAs($this->programador)
            ->patch(route('partidos.estado.update', $partido), [
                'estado' => Partido::ESTADO_CANCELADO,
                'motivo' => 'Fuerza mayor por tormenta eléctrica en la zona.',
            ])
            ->assertRedirect(route('jornadas.show', $this->jornada));

        $this->assertSame(Partido::ESTADO_CANCELADO, $partido->fresh()->estado);
    }

    public function test_partido_finalizado_es_terminal_y_rechaza_transiciones(): void
    {
        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'arbitro_id' => $this->arbitro1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_FINALIZADO,
        ]);

        $this->actingAs($this->programador)
            ->patch(route('partidos.estado.update', $partido), [
                'estado' => Partido::ESTADO_PROGRAMADO,
                'motivo' => 'Intento de transición sobre partido finalizado.',
            ])
            ->assertForbidden();

        $this->assertSame(Partido::ESTADO_FINALIZADO, $partido->fresh()->estado);
    }

    public function test_reprogramar_partido_con_motivo_y_disponibilidad(): void
    {
        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'arbitro_id' => $this->arbitro1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        $payload = [
            'fecha_partido' => '2026-11-21',
            'hora_partido' => '16:00',
            'cancha_id' => $this->cancha2->id,
            'arbitro_id' => $this->arbitro2->id,
            'estado' => Partido::ESTADO_REPROGRAMADO,
            'motivo' => 'Reprogramación solicitada por mutuo acuerdo entre capitanes debido a compromisos escolares.',
        ];

        $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partido), $payload)
            ->assertRedirect(route('jornadas.show', $this->jornada))
            ->assertSessionHas('success');

        $partido->refresh();
        $this->assertSame('2026-11-21', $partido->fecha_partido?->toDateString());
        $this->assertSame('16:00:00', $partido->hora_partido);
        $this->assertSame($this->cancha2->id, $partido->cancha_id);
        $this->assertSame($this->arbitro2->id, $partido->arbitro_id);
        $this->assertSame(Partido::ESTADO_REPROGRAMADO, $partido->estado);

        // Verificar auditoría en bitácora
        $this->assertDatabaseHas('reprogramaciones_partidos', [
            'partido_id' => $partido->id,
            'usuario_id' => $this->programador->id,
            'estado_anterior' => Partido::ESTADO_PROGRAMADO,
            'estado_nuevo' => Partido::ESTADO_REPROGRAMADO,
            'cancha_anterior_id' => $this->cancha1->id,
            'cancha_nueva_id' => $this->cancha2->id,
            'fecha_anterior' => '2026-11-20',
            'fecha_nueva' => '2026-11-21',
            'hora_anterior' => '10:00:00',
            'hora_nueva' => '16:00:00',
            'motivo' => $payload['motivo'],
        ]);
    }

    public function test_reprogramacion_falla_si_motivo_es_inferior_a_10_caracteres(): void
    {
        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'arbitro_id' => $this->arbitro1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        $payload = [
            'fecha_partido' => '2026-11-21',
            'hora_partido' => '16:00',
            'cancha_id' => $this->cancha2->id,
            'arbitro_id' => $this->arbitro2->id,
            'motivo' => 'Lluvia', // Demasiado corto (< 10 caracteres)
        ];

        $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partido), $payload)
            ->assertSessionHasErrors(['motivo']);

        $this->assertSame('2026-11-20', $partido->fresh()->fecha_partido?->toDateString());
    }

    public function test_reprogramacion_rechaza_cancha_bloqueada(): void
    {
        BloqueoCancha::create([
            'cancha_id' => $this->cancha2->id,
            'fecha_inicio' => '2026-11-21 00:00:00',
            'fecha_fin' => '2026-11-21 23:59:59',
            'motivo' => 'Mantenimiento mayor de pasto sintético',
        ]);

        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'arbitro_id' => $this->arbitro1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        $payload = [
            'fecha_partido' => '2026-11-21',
            'hora_partido' => '11:00',
            'cancha_id' => $this->cancha2->id,
            'motivo' => 'Reprogramación para horario matutino de fin de semana.',
        ];

        $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partido), $payload)
            ->assertSessionHasErrors(['cancha_id']);
    }

    public function test_formulario_de_reprogramacion_carga_correctamente(): void
    {
        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'arbitro_id' => $this->arbitro1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        $this->actingAs($this->programador)
            ->get(route('partidos.reprogramar', $partido))
            ->assertOk()
            ->assertSee('Reprogramar Partido')
            ->assertSee('Tigres Dorados')
            ->assertSee('Leones Negros');
    }

    public function test_vista_historial_muestra_bitacora_de_reprogramacion(): void
    {
        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'arbitro_id' => $this->arbitro1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        ReprogramacionPartido::create([
            'partido_id' => $partido->id,
            'usuario_id' => $this->programador->id,
            'estado_anterior' => Partido::ESTADO_PROGRAMADO,
            'estado_nuevo' => Partido::ESTADO_REPROGRAMADO,
            'cancha_anterior_id' => $this->cancha1->id,
            'cancha_nueva_id' => $this->cancha2->id,
            'fecha_anterior' => '2026-11-20',
            'fecha_nueva' => '2026-11-21',
            'hora_anterior' => '10:00:00',
            'hora_nueva' => '12:00:00',
            'motivo' => 'Ajuste de rol por contingencia de transporte',
        ]);

        $this->actingAs($this->programador)
            ->get(route('partidos.historial', $partido))
            ->assertOk()
            ->assertSee('Historial de Partido')
            ->assertSee('Ajuste de rol por contingencia de transporte')
            ->assertSee($this->programador->name);
    }

    public function test_usuario_sin_permiso_no_puede_cambiar_estado_ni_reprogramar(): void
    {
        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'arbitro_id' => $this->arbitro1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        $this->actingAs($this->tesorero)
            ->patch(route('partidos.estado.update', $partido), [
                'estado' => Partido::ESTADO_CONFIRMADO,
                'motivo' => 'Intento de cambio de estado sin permisos suficientes.',
            ])
            ->assertForbidden();

        $this->actingAs($this->tesorero)
            ->post(route('partidos.reprogramar.store', $partido), [
                'fecha_partido' => '2026-11-21',
                'hora_partido' => '12:00',
                'cancha_id' => $this->cancha1->id,
                'motivo' => 'Intento de reprogramación no autorizado.',
            ])
            ->assertForbidden();
    }

    public function test_partido_cancelado_es_terminal_y_rechaza_reprogramacion(): void
    {
        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'arbitro_id' => $this->arbitro1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_CANCELADO,
        ]);

        $payload = [
            'fecha_partido' => '2026-11-21',
            'hora_partido' => '16:00',
            'cancha_id' => $this->cancha1->id,
            'motivo' => 'Intento de revivir y reprogramar un partido cancelado.',
        ];

        // Programador de Partidos es bloqueado por política
        $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partido), $payload)
            ->assertForbidden();

        // Administrador General también es bloqueado por política
        $this->actingAs($this->admin)
            ->post(route('partidos.reprogramar.store', $partido), $payload)
            ->assertForbidden();

        $this->assertSame(Partido::ESTADO_CANCELADO, $partido->fresh()->estado);
    }

    public function test_partido_finalizado_rechaza_reprogramacion_incluso_por_administrador(): void
    {
        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'arbitro_id' => $this->arbitro1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_FINALIZADO,
        ]);

        $payload = [
            'fecha_partido' => '2026-11-21',
            'hora_partido' => '16:00',
            'cancha_id' => $this->cancha1->id,
            'motivo' => 'Intento de reprogramación sobre un partido ya finalizado.',
        ];

        $this->actingAs($this->admin)
            ->post(route('partidos.reprogramar.store', $partido), $payload)
            ->assertForbidden();

        $this->assertSame(Partido::ESTADO_FINALIZADO, $partido->fresh()->estado);
    }

    public function test_partidos_en_borrador_o_en_juego_rechazan_reprogramacion(): void
    {
        $partidoBorrador = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_BORRADOR,
        ]);

        $payload = [
            'fecha_partido' => '2026-11-21',
            'hora_partido' => '16:00',
            'cancha_id' => $this->cancha1->id,
            'motivo' => 'Intento de reprogramar un partido que aún está en borrador.',
        ];

        $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partidoBorrador), $payload)
            ->assertForbidden();

        $partidoEnJuego = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'arbitro_id' => $this->arbitro1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_EN_JUEGO,
        ]);

        $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partidoEnJuego), $payload)
            ->assertForbidden();
    }

    public function test_reprogramar_partido_ya_reprogramado_mantiene_o_transiciona_estado_valido(): void
    {
        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'arbitro_id' => $this->arbitro1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_REPROGRAMADO,
        ]);

        // 1. Reprogramar manteniendo el estado reprogramado con nueva fecha y hora
        $payloadMantener = [
            'fecha_partido' => '2026-11-21',
            'hora_partido' => '15:00',
            'cancha_id' => $this->cancha2->id,
            'estado' => Partido::ESTADO_REPROGRAMADO,
            'motivo' => 'Ajuste de fecha manteniendo el estado reprogramado pendiente de confirmación.',
        ];

        $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partido), $payloadMantener)
            ->assertRedirect(route('jornadas.show', $this->jornada));

        $partido->refresh();
        $this->assertSame(Partido::ESTADO_REPROGRAMADO, $partido->estado);
        $this->assertSame('2026-11-21', $partido->fecha_partido?->toDateString());
        $this->assertSame('15:00:00', $partido->hora_partido);

        // 2. Reprogramar y transicionar a confirmado
        $payloadConfirmar = [
            'fecha_partido' => '2026-11-22',
            'hora_partido' => '11:00',
            'cancha_id' => $this->cancha1->id,
            'estado' => Partido::ESTADO_CONFIRMADO,
            'motivo' => 'Confirmación definitiva de nueva fecha y horario consensuado.',
        ];

        $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partido), $payloadConfirmar)
            ->assertRedirect(route('jornadas.show', $this->jornada));

        $partido->refresh();
        $this->assertSame(Partido::ESTADO_CONFIRMADO, $partido->estado);
        $this->assertSame('2026-11-22', $partido->fecha_partido?->toDateString());
    }

    public function test_reprogramacion_rechaza_transicion_invalida_segun_maquina_de_estados(): void
    {
        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'arbitro_id' => $this->arbitro1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        // 'programado' no puede transicionar a 'programado' (debe pasar a reprogramado o confirmado)
        $payloadInvalido = [
            'fecha_partido' => '2026-11-21',
            'hora_partido' => '16:00',
            'cancha_id' => $this->cancha2->id,
            'estado' => Partido::ESTADO_PROGRAMADO,
            'motivo' => 'Intento de transición idéntica que no pasa por reprogramado.',
        ];

        $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partido), $payloadInvalido)
            ->assertSessionHasErrors(['estado']);

        $this->assertSame(Partido::ESTADO_PROGRAMADO, $partido->fresh()->estado);
    }

    public function test_cambio_de_estado_exige_motivo_minimo_10_caracteres(): void
    {
        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'arbitro_id' => $this->arbitro1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        // Sin motivo
        $this->actingAs($this->programador)
            ->patch(route('partidos.estado.update', $partido), [
                'estado' => Partido::ESTADO_CONFIRMADO,
            ])
            ->assertSessionHasErrors(['motivo']);

        // Con motivo menor a 10 caracteres
        $this->actingAs($this->programador)
            ->patch(route('partidos.estado.update', $partido), [
                'estado' => Partido::ESTADO_CONFIRMADO,
                'motivo' => 'Corto',
            ])
            ->assertSessionHasErrors(['motivo']);

        $this->assertSame(Partido::ESTADO_PROGRAMADO, $partido->fresh()->estado);
    }

    public function test_reprogramacion_requiere_cancha_obligatoria(): void
    {
        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'arbitro_id' => $this->arbitro1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partido), [
                'fecha_partido' => '2026-11-21',
                'hora_partido' => '10:00',
                'cancha_id' => '',
                'motivo' => 'Reprogramación sin especificar cancha oficial.',
            ])
            ->assertSessionHasErrors(['cancha_id']);
    }

    public function test_reprogramacion_rechaza_solapamiento_horario_de_equipo(): void
    {
        // Crear otro partido para el equipo local en otra cancha a las 10:00
        $otroRival = $this->crearEquipo('Rival Alterno');
        Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $otroRival->id,
            'cancha_id' => $this->cancha2->id,
            'fecha_partido' => '2026-11-21',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        // Intentar reprogramar a la misma fecha y hora del otro partido del equipo
        $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partido), [
                'fecha_partido' => '2026-11-21',
                'hora_partido' => '10:00',
                'cancha_id' => $this->cancha1->id,
                'motivo' => 'Intento de reprogramación con colisión de horario de equipo.',
            ])
            ->assertSessionHasErrors(['fecha_partido']);
    }

    public function test_reprogramacion_rechaza_fecha_fuera_de_la_temporada(): void
    {
        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partido), [
                'fecha_partido' => '2031-01-01',
                'hora_partido' => '10:00',
                'cancha_id' => $this->cancha1->id,
                'motivo' => 'Reprogramación enviada años después de que concluye la temporada.',
            ])
            ->assertSessionHasErrors(['fecha_partido']);
    }

    public function test_reprogramacion_previene_error_500_con_datos_tipo_array(): void
    {
        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        $response = $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partido), [
                'fecha_partido' => ['2026-11-21'],
                'hora_partido' => '10:00',
                'cancha_id' => $this->cancha1->id,
                'estado' => ['invalido'],
                'motivo' => 'Prueba de protección contra array to string conversion.',
            ]);

        $response->assertStatus(302);
        $response->assertSessionHasErrors(['fecha_partido', 'estado']);
    }

    /**
     * Blindaje contra bypass de máquina de estados: un partido cancelado es terminal y no puede ser reprogramado
     * (ni con estado explícito ni con estado omitido/default).
     */
    public function test_reprogramar_partido_cancelado_o_en_juego_es_rechazado_estrictamente(): void
    {
        $partidoCancelado = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_CANCELADO,
        ]);

        // Intento 1: Sin enviar estado en la petición (usa default reprogramado)
        $resp1 = $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partidoCancelado), [
                'fecha_partido' => '2026-11-21',
                'hora_partido' => '11:00',
                'cancha_id' => $this->cancha1->id,
                'motivo' => 'Intento de reactivación de partido cancelado.',
            ]);
        $resp1->assertStatus(403);
        $this->assertEquals(Partido::ESTADO_CANCELADO, $partidoCancelado->fresh()->estado);

        // Intento 2: Con estado programado explícito
        $resp2 = $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partidoCancelado), [
                'fecha_partido' => '2026-11-21',
                'hora_partido' => '11:00',
                'cancha_id' => $this->cancha1->id,
                'estado' => Partido::ESTADO_PROGRAMADO,
                'motivo' => 'Intento de reactivación de partido cancelado hacia programado.',
            ]);
        $resp2->assertStatus(403);
        $this->assertEquals(Partido::ESTADO_CANCELADO, $partidoCancelado->fresh()->estado);

        // Partido en juego: debe suspenderse primero antes de reprogramarse
        $partidoEnJuego = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_EN_JUEGO,
        ]);

        $resp3 = $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partidoEnJuego), [
                'fecha_partido' => '2026-11-21',
                'hora_partido' => '11:00',
                'cancha_id' => $this->cancha1->id,
                'motivo' => 'Intento de reprogramar partido directamente en juego.',
            ]);
        $resp3->assertStatus(403);
        $this->assertEquals(Partido::ESTADO_EN_JUEGO, $partidoEnJuego->fresh()->estado);
    }

    /**
     * Reprogramar un partido que ya está en estado reprogramado mantiene o renueva la reprogramación correctamente.
     */
    public function test_reprogramar_partido_ya_reprogramado_con_estado_default_es_permitido(): void
    {
        $partidoReprogramado = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_REPROGRAMADO,
        ]);

        $response = $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partidoReprogramado), [
                'fecha_partido' => '2026-11-22',
                'hora_partido' => '14:00',
                'cancha_id' => $this->cancha2->id,
                'motivo' => 'Segunda reprogramación por fuerza mayor climática.',
            ]);

        $response->assertRedirect(route('jornadas.show', $partidoReprogramado->jornada_id));
        $partidoReprogramado->refresh();
        $this->assertEquals('2026-11-22', $partidoReprogramado->fecha_partido?->toDateString());
        $this->assertEquals('14:00:00', $partidoReprogramado->hora_partido);
        $this->assertEquals($this->cancha2->id, $partidoReprogramado->cancha_id);
        $this->assertEquals(Partido::ESTADO_REPROGRAMADO, $partidoReprogramado->estado);
    }

    public function test_edicion_partido_en_juego_finalizado_o_cancelado_es_rechazada(): void
    {
        $partidoEnJuego = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_EN_JUEGO,
        ]);

        $this->actingAs($this->programador)
            ->put(route('partidos.update', $partidoEnJuego), [
                'equipo_local_id' => $this->local->id,
                'equipo_visitante_id' => $this->visitante->id,
                'cancha_id' => $this->cancha2->id,
                'fecha_partido' => '2026-11-21',
                'hora_partido' => '12:00',
                'motivo' => 'Intento de modificar horario en juego',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['estado']);
    }

    public function test_edicion_partido_confirmado_con_campo_vacio_falla_validacion(): void
    {
        $partidoConfirmado = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_CONFIRMADO,
        ]);

        // Intentar quitar la cancha dejándola en null
        $this->actingAs($this->programador)
            ->put(route('partidos.update', $partidoConfirmado), [
                'equipo_local_id' => $this->local->id,
                'equipo_visitante_id' => $this->visitante->id,
                'cancha_id' => null,
                'fecha_partido' => '2026-11-20',
                'hora_partido' => '10:00',
                'motivo' => 'Intento de remover cancha asignada',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['cancha_id']);
    }

    public function test_reprogramar_partido_en_jornada_aprobada_revierte_jornada_a_borrador(): void
    {
        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        $this->jornada->update([
            'estado' => Jornada::ESTADO_APROBADA,
            'aprobado_por_id' => $this->admin->id,
            'fecha_aprobacion' => now(),
        ]);

        $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partido), [
                'fecha_partido' => '2026-11-21',
                'hora_partido' => '14:00',
                'cancha_id' => $this->cancha2->id,
                'motivo' => 'Reprogramación por evento institucional en cancha 1.',
            ])
            ->assertRedirect();

        $this->jornada->refresh();
        $this->assertSame(Jornada::ESTADO_BORRADOR, $this->jornada->estado);
        $this->assertNull($this->jornada->aprobado_por_id);
        $this->assertNull($this->jornada->fecha_aprobacion);
    }

    public function test_servicio_gestion_estado_rechaza_transiciones_invalidas_segun_matriz(): void
    {
        $partidoBorrador = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_BORRADOR,
        ]);

        $servicio = app(\App\Services\GestionEstadoPartidoService::class);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $servicio->cambiarEstado($partidoBorrador, Partido::ESTADO_EN_JUEGO, 'Intento directo a en juego', $this->admin);
    }

    public function test_servicio_gestion_estado_impide_pasar_a_programado_sin_cancha_u_horario(): void
    {
        $partidoSinCancha = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => null,
            'fecha_partido' => null,
            'hora_partido' => null,
            'estado' => Partido::ESTADO_BORRADOR,
        ]);

        $servicio = app(\App\Services\GestionEstadoPartidoService::class);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $servicio->cambiarEstado($partidoSinCancha, Partido::ESTADO_PROGRAMADO, 'Paso a programado incompleto', $this->admin);
    }

    public function test_reprogramacion_valida_duracion_oficial_120_minutos_frente_a_90_minutos(): void
    {
        // Partido base a las 10:00 en Cancha 1 (ocupa de 10:00 a 12:00 por duración oficial de 120 min)
        Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'arbitro_id' => $this->arbitro1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        $equipo3 = $this->crearEquipo('Tigres Terceros');
        $equipo4 = $this->crearEquipo('Leones Cuartos');

        $partido2 = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $equipo3->id,
            'equipo_visitante_id' => $equipo4->id,
            'cancha_id' => $this->cancha2->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '16:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        // Si la duración fuera de 90 min (10:00 a 11:30), reprogramar a las 11:30 no colisionaría.
        // Con la duración oficial de 120 min (10:00 a 12:00), reprogramar a las 11:30 debe ser RECHAZADO.
        $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partido2), [
                'fecha_partido' => '2026-11-20',
                'hora_partido' => '11:30',
                'cancha_id' => $this->cancha1->id,
                'motivo' => 'Reprogramación en slot intermedio dentro de los 120 minutos oficiales.',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['cancha_id']);
    }

    public function test_servicio_actualizar_partido_exige_motivo_en_partidos_no_borrador(): void
    {
        $partidoProgramado = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        $servicio = app(\App\Services\ProgramacionJornadaService::class);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $servicio->actualizarPartido($partidoProgramado, [
            'fecha_partido' => '2026-11-21',
            'hora_partido' => '14:00:00',
            'cancha_id' => $this->cancha2->id,
        ], $this->programador);
    }

    public function test_servicio_eliminar_jornada_bloquea_directamente_si_contiene_partidos_protegidos(): void
    {
        Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        $servicio = app(\App\Services\ProgramacionJornadaService::class);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $servicio->eliminarJornada($this->jornada);
    }

    public function test_cambio_estado_partido_en_jornada_aprobada_revierte_jornada_a_borrador(): void
    {
        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        $this->jornada->update([
            'estado' => Jornada::ESTADO_APROBADA,
            'aprobado_por_id' => $this->admin->id,
            'fecha_aprobacion' => now(),
        ]);

        $this->actingAs($this->programador)
            ->patch(route('partidos.estado.update', $partido), [
                'nuevo_estado' => Partido::ESTADO_CANCELADO,
                'motivo' => 'Cancelación preventiva por fuerza mayor institucional.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->jornada->refresh();
        $this->assertSame(Jornada::ESTADO_BORRADOR, $this->jornada->estado);
        $this->assertNull($this->jornada->aprobado_por_id);
        $this->assertNull($this->jornada->fecha_aprobacion);
    }

    public function test_reprogramacion_valida_duracion_oficial_120_minutos_cuando_nuevo_partido_inicia_antes(): void
    {
        // Partido base a las 10:00 en Cancha 1 (ocupa de 10:00 a 12:00 por duración oficial de 120 min)
        Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'arbitro_id' => $this->arbitro1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        $equipo3 = $this->crearEquipo('Tigres Terceros');
        $equipo4 = $this->crearEquipo('Leones Cuartos');

        $partido2 = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $equipo3->id,
            'equipo_visitante_id' => $equipo4->id,
            'cancha_id' => $this->cancha2->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '16:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        // Si la duración fuera de 90 min (08:15 a 09:45), reprogramar a las 08:15 no colisionaría con las 10:00.
        // Con la duración oficial de 120 min (08:15 a 10:15), colisiona con el partido de las 10:00 y debe ser RECHAZADO.
        $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partido2), [
                'fecha_partido' => '2026-11-20',
                'hora_partido' => '08:15',
                'cancha_id' => $this->cancha1->id,
                'motivo' => 'Reprogramación iniciando antes con traslape por ventana oficial de 120 minutos.',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['cancha_id']);
    }

    public function test_form_requests_de_estado_y_reprogramacion_devuelven_403_en_espanol_con_mensaje_de_politica(): void
    {
        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        $responseEstado = $this->actingAs($this->tesorero)
            ->patch(route('partidos.estado.update', $partido), [
                'nuevo_estado' => Partido::ESTADO_CONFIRMADO,
                'motivo' => 'Intento no autorizado de actualización.',
            ]);

        $responseEstado->assertForbidden();
        $this->assertStringContainsString('No cuenta con privilegios para actualizar el estado del partido.', $responseEstado->getContent());

        $responseReprogramar = $this->actingAs($this->tesorero)
            ->post(route('partidos.reprogramar.store', $partido), [
                'fecha_partido' => '2026-11-21',
                'hora_partido' => '12:00:00',
                'cancha_id' => $this->cancha2->id,
                'motivo' => 'Intento no autorizado de reprogramación.',
            ]);

        $responseReprogramar->assertForbidden();
        $this->assertStringContainsString('No cuenta con privilegios para reprogramar partidos.', $responseReprogramar->getContent());
    }

    public function test_edicion_partido_con_cambio_de_equipo_y_horario_valida_traslape_del_nuevo_equipo(): void
    {
        // Tigres Dorados (local) juega el 2026-11-20 a las 10:00 en Jornada 1
        Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        $jornada2 = Jornada::create([
            'grupo_id' => $this->grupo->id,
            'numero_jornada' => 2,
            'fecha_inicio' => '2026-11-20',
            'fecha_fin' => '2026-11-22',
            'estado' => Jornada::ESTADO_BORRADOR,
        ]);

        $equipo3 = $this->crearEquipo('Osos');
        $equipo4 = $this->crearEquipo('Gatos');

        $partidoJornada2 = Partido::create([
            'jornada_id' => $jornada2->id,
            'equipo_local_id' => $equipo3->id,
            'equipo_visitante_id' => $equipo4->id,
            'cancha_id' => $this->cancha2->id,
            'fecha_partido' => '2026-11-21',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        // Se edita el partido de la Jornada 2: se cambia el local al equipo Tigres Dorados ($this->local)
        // y el horario a la misma fecha y hora (2026-11-20 10:00) en otra cancha.
        $this->actingAs($this->programador)
            ->put(route('partidos.update', $partidoJornada2), [
                'equipo_local_id' => $this->local->id,
                'equipo_visitante_id' => $equipo4->id,
                'cancha_id' => $this->cancha2->id,
                'fecha_partido' => '2026-11-20',
                'hora_partido' => '10:00:00',
                'motivo' => 'Cambio de equipo local y horario hacia fecha con traslape.',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['equipo_local_id']);

        // Se verifica que no se haya aplicado el cambio en la base de datos
        $partidoJornada2->refresh();
        $this->assertSame($equipo3->id, $partidoJornada2->equipo_local_id);
    }

    public function test_edicion_partido_en_juego_muestra_error_de_estado_en_vista_edit(): void
    {
        $partidoEnJuego = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_EN_JUEGO,
        ]);

        $response = $this->actingAs($this->programador)
            ->from(route('partidos.edit', $partidoEnJuego))
            ->followingRedirects()
            ->put(route('partidos.update', $partidoEnJuego), [
                'equipo_local_id' => $this->local->id,
                'equipo_visitante_id' => $this->visitante->id,
                'cancha_id' => $this->cancha2->id,
                'fecha_partido' => '2026-11-20',
                'hora_partido' => '14:00:00',
                'motivo' => 'Intento de modificar horario de un partido que ya arrancó.',
            ]);

        $response->assertOk();
        $response->assertSee("Un partido en estado 'en juego' no puede ser reprogramado ni modificar su fecha, hora o cancha.");
    }

    public function test_edicion_solo_equipo_en_partido_en_juego_es_rechazada(): void
    {
        $partidoEnJuego = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_EN_JUEGO,
        ]);

        $equipoAlterno = $this->crearEquipo('Panteras');

        $this->actingAs($this->programador)
            ->from(route('partidos.edit', $partidoEnJuego))
            ->put(route('partidos.update', $partidoEnJuego), [
                'equipo_local_id' => $equipoAlterno->id,
                'equipo_visitante_id' => $this->visitante->id,
                'cancha_id' => $this->cancha1->id,
                'fecha_partido' => '2026-11-20',
                'hora_partido' => '10:00:00',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['estado']);

        $this->assertSame($this->local->id, $partidoEnJuego->fresh()->equipo_local_id);
    }

    public function test_edicion_solo_equipo_sin_cambiar_horario_valida_traslape_en_otra_jornada(): void
    {
        Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        $jornada2 = Jornada::create([
            'grupo_id' => $this->grupo->id,
            'numero_jornada' => 2,
            'fecha_inicio' => '2026-11-20',
            'fecha_fin' => '2026-11-22',
            'estado' => Jornada::ESTADO_BORRADOR,
        ]);

        $equipo3 = $this->crearEquipo('Cuervos');
        $equipo4 = $this->crearEquipo('Halcones');

        $partidoJornada2 = Partido::create([
            'jornada_id' => $jornada2->id,
            'equipo_local_id' => $equipo3->id,
            'equipo_visitante_id' => $equipo4->id,
            'cancha_id' => $this->cancha2->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        // Solo cambia equipo_local_id a Tigres Dorados sin tocar fecha, hora ni cancha
        $this->actingAs($this->programador)
            ->put(route('partidos.update', $partidoJornada2), [
                'equipo_local_id' => $this->local->id,
                'equipo_visitante_id' => $equipo4->id,
                'cancha_id' => $this->cancha2->id,
                'fecha_partido' => '2026-11-20',
                'hora_partido' => '10:00:00',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['equipo_local_id']);

        $this->assertSame($equipo3->id, $partidoJornada2->fresh()->equipo_local_id);
    }

    public function test_reprogramacion_antes_de_partido_ocupado_detecta_empalme_de_120_minutos(): void
    {
        $equipo3 = $this->crearEquipo('Búhos');
        $equipo4 = $this->crearEquipo('Zorros');

        // Partido ya programado a las 10:00 en cancha1
        Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'cancha_id' => $this->cancha1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        $jornada2 = Jornada::create([
            'grupo_id' => $this->grupo->id,
            'numero_jornada' => 2,
            'fecha_inicio' => '2026-11-20',
            'fecha_fin' => '2026-11-22',
            'estado' => Jornada::ESTADO_BORRADOR,
        ]);

        $partidoReprogramar = Partido::create([
            'jornada_id' => $jornada2->id,
            'equipo_local_id' => $equipo3->id,
            'equipo_visitante_id' => $equipo4->id,
            'cancha_id' => $this->cancha2->id,
            'fecha_partido' => '2026-11-21',
            'hora_partido' => '14:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        // 08:15 + 120m = 10:15 -> empalma con 10:00 (con 90m acabaría 09:45 y no chocaría)
        $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partidoReprogramar), [
                'cancha_id' => $this->cancha1->id,
                'fecha_partido' => '2026-11-20',
                'hora_partido' => '08:15',
                'motivo' => 'Intento de reprogramación previa con empalme de 120 minutos.',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['cancha_id']);

        // Partido con mismo equipo en otra cancha a los 100 minutos (11:40 vs 10:00) también empalma por duración de 120 min
        $partidoMismoEquipo = Partido::create([
            'jornada_id' => $jornada2->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $equipo4->id,
            'cancha_id' => $this->cancha2->id,
            'fecha_partido' => '2026-11-22',
            'hora_partido' => '16:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        $this->actingAs($this->programador)
            ->post(route('partidos.reprogramar.store', $partidoMismoEquipo), [
                'cancha_id' => $this->cancha2->id,
                'fecha_partido' => '2026-11-20',
                'hora_partido' => '11:40',
                'motivo' => 'Intento con 100 minutos de diferencia para el mismo equipo.',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['fecha_partido']);
    }

    public function test_edicion_de_equipo_en_partido_con_cedula_capturada_es_rechazada(): void
    {
        $arbitro = $this->crearArbitro('ARBZ880312HDFRRL09');

        $partido = Partido::create([
            'jornada_id' => $this->jornada->id,
            'equipo_local_id' => $this->local->id,
            'equipo_visitante_id' => $this->visitante->id,
            'arbitro_id' => $arbitro->id,
            'cancha_id' => $this->cancha1->id,
            'fecha_partido' => '2026-11-20',
            'hora_partido' => '10:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        \App\Models\CedulaArbitral::create([
            'partido_id' => $partido->id,
            'estado' => \App\Models\CedulaArbitral::ABIERTA,
            'goles_local' => 1,
            'goles_visitante' => 0,
        ]);

        $equipoAlterno = $this->crearEquipo('Toros');

        $this->actingAs($this->programador)
            ->put(route('partidos.update', $partido), [
                'equipo_local_id' => $equipoAlterno->id,
                'equipo_visitante_id' => $this->visitante->id,
                'arbitro_id' => $arbitro->id,
                'cancha_id' => $this->cancha1->id,
                'fecha_partido' => '2026-11-20',
                'hora_partido' => '10:00:00',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['equipo_local_id']);

        $this->assertSame($this->local->id, $partido->fresh()->equipo_local_id);
    }

    private function crearEquipo(string $nombre, ?Grupo $grupo = null): Equipo
    {
        $this->clubIndex++;
        $club = Club::create(['nombre' => 'Club '.$this->clubIndex.' '.$nombre]);

        return Equipo::create([
            'club_id' => $club->id,
            'grupo_id' => $grupo ? $grupo->id : $this->grupo->id,
            'nombre' => $nombre,
        ]);
    }

    private function crearArbitro(string $curp, ?Temporada $temporada = null): Arbitro
    {
        $rol = app(\App\Services\IdentidadPersonaService::class)->asignarRol([
            'nombre' => 'Árbitro',
            'apellidos' => 'Prueba '.$curp,
            'fecha_nacimiento' => '1988-03-12',
            'curp' => $curp,
        ], 'arbitro', $temporada ?? $this->temporada);

        return Arbitro::create(['persona_id' => $rol->persona_id, 'estado' => 'Activo']);
    }

    private function crearUsuario(string $email, string $rol): User
    {
        $usuario = User::create([
            'name' => 'Usuario '.$rol,
            'email' => $email,
            'password' => Hash::make('secreto123'),
            'estatus' => 'activo',
            'requires_password_change' => false,
        ]);

        $usuario->assignRole($rol);

        return $usuario;
    }
}
