<?php

namespace Tests\Feature;

use App\Models\AuditoriaLog;
use App\Models\CedulaArbitral;
use App\Models\Equipo;
use App\Models\FaseTorneo;
use App\Models\Grupo;
use App\Models\InformeFinalTemporada;
use App\Models\Jornada;
use App\Models\LlaveLiguilla;
use App\Models\Partido;
use App\Models\PropuestaAscensoDescenso;
use App\Models\RecursoInconformidad;
use App\Models\Temporada;
use App\Models\User;
use App\Services\AvanceLiguillaService;
use App\Services\CorreccionResultadoService;
use App\Services\DocumentoOficialService;
use App\Services\LiguillaService;
use App\Services\PropuestaAscensoDescensoService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\CreaGrupoConResultados;
use Tests\TestCase;

// HU-059 (SCRUM-89, RF-11.5): informe final y cierre de la temporada cuando terminaron todas sus fases
class CierreTemporadaTest extends TestCase
{
    use CreaGrupoConResultados;
    use DatabaseTransactions;

    private Grupo $grupo;

    /** @var array<string, Equipo> */
    private array $equipos;

    private Temporada $temporada;

    private User $presidente;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        $this->presidente = $this->usuario('Presidente');

        // Rol completo validado: gana el que va antes, la tabla final queda A, B, C, D. Reglas: sube 1 y baja 1
        [$this->grupo, $this->equipos] = $this->grupoConEquipos(['A', 'B', 'C', 'D']);
        $this->jugarRolCompleto($this->grupo, array_values($this->equipos));
        $this->temporada = $this->grupo->temporada;

        // Cerrar es irreversible y pide confirmar la contraseña (password.confirm): aquí ya está confirmada
        $this->withSession(['auth.password_confirmed_at' => time()]);
    }

    // CA1: con todas las fases terminadas, se emite el informe y la temporada pasa a cerrada
    public function test_emite_el_informe_y_cierra_la_temporada(): void
    {
        $this->guardarPropuesta();

        $this->actingAs($this->presidente)
            ->get(route('temporadas.cierre', $this->temporada))
            ->assertOk()
            ->assertSee('Todas las fases terminaron')
            ->assertSee('Emitir informe final y cerrar la temporada');

        $this->actingAs($this->presidente)
            ->post(route('temporadas.cierre.store', $this->temporada))
            ->assertRedirect(route('temporadas.cierre', $this->temporada))
            ->assertSessionHas('success', 'Se emitió el informe final y la temporada quedó cerrada. Desde ahora solo se consulta.');

        $this->assertSame('cerrada', $this->temporada->refresh()->estado);
        $informe = InformeFinalTemporada::query()->where('temporada_id', $this->temporada->id)->firstOrFail();
        $grupo = $informe->contenido['grupos'][0];
        $this->assertSame(['A', 'B', 'C', 'D'], array_column($grupo['tabla'], 'equipo'));
        $this->assertSame([['A'], ['D']], [$grupo['propuesta']['asciende'], $grupo['propuesta']['desciende']]);
        $this->assertNull($grupo['campeon']);
        $this->assertSame($this->presidente->id, $informe->emitido_por_id);
        $this->assertTrue(AuditoriaLog::query()->where('motivo', 'Informe final y cierre de la temporada '.$this->temporada->id)->exists());

        $this->actingAs($this->presidente)
            ->get(route('temporadas.cierre', $this->temporada))
            ->assertSee('Informe final emitido')
            ->assertSee('Descargar informe final (PDF)')
            ->assertDontSee('Emitir informe final y cerrar la temporada');

        $pdf = $this->actingAs($this->presidente)->get(route('temporadas.informe-final', $this->temporada));
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));

        // Ya cerrada: no se vuelve a cerrar ni se modifica (HU-005)
        $this->actingAs($this->presidente)
            ->post(route('temporadas.cierre.store', $this->temporada))
            ->assertForbidden()
            ->assertSee('La temporada ya está cerrada: su informe final solo se consulta.');
        $this->assertSame(1, InformeFinalTemporada::query()->where('temporada_id', $this->temporada->id)->count());
    }

    // Sin la propuesta de ascenso y descenso, o con casos por validar, no se cierra
    public function test_sin_propuesta_final_no_se_cierra(): void
    {
        $this->assertNoCierra($this->grupo->nombre.': falta guardar la propuesta de ascenso y descenso.');

        // Empate en el corte de descenso: la propuesta queda por validar (HU-058)
        [$grupo, $e] = $this->grupoConEquipos(['E', 'F', 'G', 'H']);
        $this->resultado($grupo, 1, $e['E'], 1, 0, $e['F']);
        $this->resultado($grupo, 1, $e['G'], 0, 0, $e['H']);
        $this->resultado($grupo, 2, $e['E'], 1, 0, $e['G']);
        $this->resultado($grupo, 2, $e['F'], 0, 0, $e['H']);
        $this->resultado($grupo, 3, $e['E'], 1, 0, $e['H']);
        $this->resultado($grupo, 3, $e['F'], 0, 0, $e['G']);
        $this->actingAs($this->presidente)->post(route('grupos.ascenso-descenso.store', $grupo));

        $this->actingAs($this->presidente)
            ->get(route('temporadas.cierre', $grupo->temporada))
            ->assertSee('la propuesta de ascenso y descenso (versión 1) tiene casos por validar.')
            ->assertDontSee('Emitir informe final y cerrar la temporada');
        $this->actingAs($this->presidente)->post(route('temporadas.cierre.store', $grupo->temporada))->assertSessionHasErrors('cierre');
        $this->assertSame('activa', $grupo->temporada->refresh()->estado);
    }

    // Auditoría 07/12 (M4): un recurso pendiente impide el cierre, porque con la temporada cerrada ya no se puede resolver
    public function test_recurso_de_inconformidad_pendiente_no_se_cierra(): void
    {
        $this->guardarPropuesta();
        $partido = Partido::query()->whereHas('jornada', fn ($jornada) => $jornada->where('grupo_id', $this->grupo->id))->firstOrFail();
        RecursoInconformidad::query()->create([
            'folio' => 'INC-2026-9990',
            'partido_id' => $partido->id,
            'club_apelante_id' => $partido->equipoLocal->club_id,
            'instancia' => RecursoInconformidad::INSTANCIA_PRIMERA,
            'motivo_impugnacion' => 'resultado',
            'fundamentos' => 'El club impugna el resultado oficial capturado en la cédula del partido.',
            'estado' => RecursoInconformidad::ESTADO_PENDIENTE,
            'presentado_por_usuario_id' => $this->presidente->id,
            'presentado_en' => now(),
        ]);

        $this->assertNoCierra('Hay 1 recurso(s) de inconformidad pendientes de resolver en la temporada.');
    }

    // Un partido pendiente, la fase regular incompleta o una liguilla sin campeón impiden el cierre
    public function test_fases_sin_terminar_no_se_cierra(): void
    {
        $this->guardarPropuesta();

        $jornada = Jornada::query()->create(['grupo_id' => $this->grupo->id, 'numero_jornada' => 99, 'fecha_inicio' => '2026-11-28', 'fecha_fin' => '2026-11-29']);
        $pendiente = Partido::create(['jornada_id' => $jornada->id, 'equipo_local_id' => $this->equipos['A']->id, 'equipo_visitante_id' => $this->equipos['B']->id, 'estado' => 'programado']);
        $this->assertNoCierra('Faltan 1 partido(s) de la temporada con resultado oficial (fase regular y liguilla).');

        // Cancelado ya no cuenta como pendiente
        $pendiente->update(['estado' => Partido::ESTADO_CANCELADO]);

        $fase = FaseTorneo::create(['temporada_id' => $this->temporada->id, 'tipo' => FaseTorneo::LIGUILLA]);
        LlaveLiguilla::create(['fase_id' => $fase->id, 'grupo_id' => $this->grupo->id, 'orden' => 1, 'equipo_local_id' => $this->equipos['A']->id, 'lugar_local' => 1, 'equipo_visitante_id' => $this->equipos['B']->id, 'lugar_visitante' => 2]);
        $this->assertNoCierra('la fase «Liguilla» no ha terminado (falta el resultado oficial de la final).');

        [$incompleto, $e] = $this->grupoConEquipos(['E', 'F', 'G']);
        $this->resultado($incompleto, 1, $e['E'], 1, 0, $e['F']);
        $this->actingAs($this->presidente)
            ->get(route('temporadas.cierre', $incompleto->temporada))
            ->assertSee('El rol de «Todos contra todos» no está completo');
    }

    // Solo el Presidente y el Administrador General cierran; quien consulta ve la revisión sin el botón
    public function test_permisos_y_bloqueo(): void
    {
        $this->guardarPropuesta();
        $secretario = $this->usuario('Secretario');

        // Quien no cierra no ve la revisión ni la vista previa, solo que todavía no hay informe
        $this->actingAs($secretario)
            ->get(route('temporadas.cierre', $this->temporada))
            ->assertOk()
            ->assertSee('Esta temporada todavía no tiene informe final.')
            ->assertDontSee('Revisión antes de cerrar')
            ->assertDontSee('Emitir informe final y cerrar la temporada');
        $this->actingAs($secretario)
            ->post(route('temporadas.cierre.store', $this->temporada))
            ->assertForbidden()
            ->assertSee('No tienes permiso para emitir el informe final y cerrar la temporada.');
        $this->actingAs($secretario)->get(route('temporadas.informe-final', $this->temporada))->assertNotFound();
        $this->assertSame('activa', $this->temporada->refresh()->estado);

        $consultas = [];
        DB::listen(function ($consulta) use (&$consultas): void {
            $consultas[] = strtolower($consulta->sql);
        });
        $this->actingAs($this->usuario('Administrador General'))->post(route('temporadas.cierre.store', $this->temporada))->assertSessionHasNoErrors();

        // Revisión, obligatorio 3: primero los grupos y después la temporada, el mismo orden que liguilla y propuesta
        $grupos = array_key_first(array_filter($consultas, fn (string $sql): bool => str_contains($sql, 'from `grupos`') && str_contains($sql, 'for update')));
        $temporada = array_key_first(array_filter($consultas, fn (string $sql): bool => str_contains($sql, 'from `temporadas`') && str_contains($sql, 'for update')));
        $this->assertNotNull($grupos, 'El cierre no bloqueó los grupos.');
        $this->assertNotNull($temporada, 'El cierre no bloqueó la temporada.');
        $this->assertLessThan($temporada, $grupos);
        $this->assertSame('cerrada', $this->temporada->refresh()->estado);

        // Revisión, recomendado 5: el Administrador tampoco vuelve a cerrar una temporada cerrada (excepción de before())
        $this->actingAs($this->usuario('Administrador General'))
            ->post(route('temporadas.cierre.store', $this->temporada))
            ->assertForbidden()
            ->assertSee('La temporada ya está cerrada: su informe final solo se consulta.');
    }

    // Revisión, obligatorio 2: la consolación y el Campeón de Campeones también deben terminar, y su campeón va al informe
    public function test_consolacion_y_campeon_de_campeones(): void
    {
        $this->guardarPropuesta();
        $e = $this->equipos;

        foreach ([FaseTorneo::CONSOLACION => 'Liguilla de consolación', FaseTorneo::CAMPEON_DE_CAMPEONES => 'Campeón de Campeones'] as $tipo => $nombre) {
            $fase = FaseTorneo::create(['temporada_id' => $this->temporada->id, 'tipo' => $tipo]);
            $llave = LlaveLiguilla::create(['fase_id' => $fase->id, 'grupo_id' => $this->grupo->id, 'orden' => 1, 'ronda' => 1, 'equipo_local_id' => $e['C']->id, 'lugar_local' => 3, 'equipo_visitante_id' => $e['D']->id, 'lugar_visitante' => 4]);
            $this->assertNoCierra("la fase «{$nombre}» no ha terminado (falta el resultado oficial de la final).");

            $llave->update(['avanza_equipo_id' => $e['C']->id]);
        }

        $this->actingAs($this->presidente)->post(route('temporadas.cierre.store', $this->temporada))->assertSessionHasNoErrors();

        $grupo = InformeFinalTemporada::query()->where('temporada_id', $this->temporada->id)->firstOrFail()->contenido['grupos'][0];
        $this->assertSame(
            [['Liguilla de consolación', 'C', 'D'], ['Campeón de Campeones', 'C', 'D']],
            array_map(fn (array $fase): array => [$fase['nombre'], $fase['campeon'], $fase['subcampeon']], $grupo['otras_fases']),
        );
    }

    // Revisión, obligatorio 3: si el cierre termina mientras otra operación espera el grupo, esa operación ya no escribe
    public function test_operaciones_del_grupo_respetan_un_cierre_que_termino_antes(): void
    {
        $this->guardarPropuesta();
        $cedula = CedulaArbitral::query()->whereHas('partido.jornada', fn ($jornada) => $jornada->where('grupo_id', $this->grupo->id))->firstOrFail();
        $grupo = Grupo::query()->with('temporada')->findOrFail($this->grupo->id);

        // La política ya se revisó con la temporada abierta; el cierre termina antes de que la operación bloquee el grupo
        $this->temporada->update(['estado' => 'cerrada']);
        $mensaje = 'La temporada de este grupo ya está cerrada: sus resultados solo se consultan.';

        foreach ([
            'liguilla' => fn () => app(LiguillaService::class)->generar($grupo, $this->presidente),
            'propuesta' => fn () => app(PropuestaAscensoDescensoService::class)->generar($grupo, $this->presidente),
            'ronda' => fn () => app(AvanceLiguillaService::class)->crearRonda($grupo, '2026-12-20', '2026-12-21', $this->presidente),
        ] as $campo => $operacion) {
            try {
                $operacion();
                $this->fail("La operación «{$campo}» escribió sobre una temporada cerrada.");
            } catch (ValidationException $error) {
                $this->assertSame([$mensaje], $error->errors()[$campo]);
            }
        }

        // La corrección leyó el grupo antes del cierre (estaCerrado() en memoria) y aun así se detiene
        $cedulaCargada = CedulaArbitral::query()->with('partido.jornada.grupo.temporada')->findOrFail($cedula->id);
        $cedulaCargada->partido->jornada->grupo->temporada->estado = 'activa';
        try {
            app(CorreccionResultadoService::class)->corregir($cedulaCargada, 9, 9, 'Corrección durante el cierre', [$cedula->goles_local, $cedula->goles_visitante]);
            $this->fail('La corrección escribió sobre una temporada cerrada.');
        } catch (ValidationException $error) {
            $this->assertNotEmpty($error->errors()['goles_local']);
        }

        $this->assertSame(0, LlaveLiguilla::query()->where('grupo_id', $this->grupo->id)->count());
        $this->assertSame(1, PropuestaAscensoDescenso::query()->where('grupo_id', $this->grupo->id)->max('version'));
        $this->assertNotSame(9, $cedula->refresh()->goles_local);
    }

    // Segunda revisión, obligatorio 1: la temporada se bloquea en exclusiva y siempre después del grupo. Con un bloqueo
    // compartido, dos grupos de la misma temporada que generan sus llaves a la vez se interbloquean
    public function test_las_operaciones_bloquean_el_grupo_y_luego_la_temporada_en_exclusiva(): void
    {
        $configuracion = ['formato_competencia' => 'todos_contra_todos', 'criterios_clasificacion' => ['clasifican_liguilla' => 2, 'clasifican_consolacion' => 0]];
        $this->grupo->update($configuracion);

        $bloqueos = [];
        DB::listen(function ($consulta) use (&$bloqueos): void {
            if (preg_match('/from `(grupos|temporadas)`.*(for update|lock in share mode|for share)/i', $consulta->sql, $partes) === 1) {
                $bloqueos[] = $partes[1].' '.strtolower($partes[2]);
            }
        });

        app(PropuestaAscensoDescensoService::class)->generar($this->grupo, $this->presidente);
        $this->assertSame(['grupos for update', 'temporadas for update'], array_slice($bloqueos, 0, 2));
        $this->assertNotContains('temporadas lock in share mode', $bloqueos);

        $bloqueos = [];
        app(LiguillaService::class)->generar($this->grupo, $this->presidente);
        $this->assertSame(['grupos for update', 'temporadas for update'], array_slice($bloqueos, 0, 2));
        $this->assertNotContains('temporadas lock in share mode', $bloqueos);
        $this->assertSame(1, LlaveLiguilla::query()->where('grupo_id', $this->grupo->id)->count());

        // La configuración del grupo (HU-008) sigue el mismo orden, para no cruzarse con el cierre ni con las llaves
        $bloqueos = [];
        $this->actingAs($this->usuario('Administrador General'))->put(route('grupos.configuracion.update', $this->grupo), $configuracion);
        $this->assertSame('grupos for update', $bloqueos[0] ?? null);
        $this->assertStringStartsWith('temporadas', $bloqueos[1] ?? '');
    }

    // Segunda revisión, recomendado 1: el folio usa la fecha de emisión en hora de México, no la de la descarga
    public function test_el_folio_usa_la_fecha_de_emision(): void
    {
        $this->assertSame('INF-00007-20261206', DocumentoOficialService::folio('INF', 7, Carbon::parse('2026-12-07 03:00:00', 'UTC')));

        $this->travelTo(Carbon::parse('2026-12-20 18:00:00', 'UTC'));
        $this->assertSame('EC-00007-20261220', DocumentoOficialService::folio('EC', 7));
    }

    // Revisión, obligatorio 4: el cierre usa el permiso temporadas.cerrar, que se puede quitar desde HU-083
    public function test_sin_el_permiso_temporadas_cerrar_no_cierra(): void
    {
        $this->guardarPropuesta();
        Role::findByName('Presidente')->revokePermissionTo('temporadas.cerrar');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($this->presidente->fresh())
            ->post(route('temporadas.cierre.store', $this->temporada))
            ->assertForbidden()
            ->assertSee('No tienes permiso para emitir el informe final y cerrar la temporada.');
        $this->assertSame('activa', $this->temporada->refresh()->estado);
    }

    // Revisión, obligatorio 5 y recomendados: 403 en español sin temporadas.ver, partido cancelado y contraseña
    public function test_mensajes_cancelados_y_confirmacion_de_contrasena(): void
    {
        $tesorero = $this->usuario('Tesorero');
        foreach (['temporadas.cierre', 'temporadas.informe-final'] as $ruta) {
            $this->actingAs($tesorero)->get(route($ruta, $this->temporada))->assertForbidden()->assertSee('No cuenta con privilegios para consultar el detalle de la temporada.');
        }

        // Un partido cancelado no cuenta como pendiente
        $this->guardarPropuesta();
        $jornada = Jornada::query()->create(['grupo_id' => $this->grupo->id, 'numero_jornada' => 98, 'fecha_inicio' => '2026-11-28', 'fecha_fin' => '2026-11-29']);
        Partido::create(['jornada_id' => $jornada->id, 'equipo_local_id' => $this->equipos['C']->id, 'equipo_visitante_id' => $this->equipos['D']->id, 'estado' => Partido::ESTADO_CANCELADO]);
        $this->actingAs($this->presidente)->get(route('temporadas.cierre', $this->temporada))->assertSee('Todas las fases terminaron');

        // Sin confirmar la contraseña, el cierre manda a confirmarla y no cierra
        $this->flushSession();
        $this->actingAs($this->presidente)->post(route('temporadas.cierre.store', $this->temporada))->assertRedirect(route('password.confirm'));
        $this->assertSame('activa', $this->temporada->refresh()->estado);
    }

    private function guardarPropuesta(): void
    {
        $this->actingAs($this->presidente)->post(route('grupos.ascenso-descenso.store', $this->grupo))->assertSessionHasNoErrors();
    }

    private function assertNoCierra(string $problema): void
    {
        $this->actingAs($this->presidente)
            ->get(route('temporadas.cierre', $this->temporada))
            ->assertOk()
            ->assertSee($problema)
            ->assertDontSee('Emitir informe final y cerrar la temporada');

        $this->actingAs($this->presidente)->post(route('temporadas.cierre.store', $this->temporada))->assertSessionHasErrors('cierre');
        $this->assertSame('activa', $this->temporada->refresh()->estado);
        $this->assertSame(0, InformeFinalTemporada::query()->where('temporada_id', $this->temporada->id)->count());
    }

    private function usuario(string $rol): User
    {
        $usuario = User::create([
            'name' => 'Usuario '.$rol,
            'email' => str()->uuid().'@liga.test',
            'password' => Hash::make('secreto123'),
            'estatus' => 'activo',
            'rol' => 'Consultor',
        ]);
        $usuario->assignRole($rol);

        return $usuario;
    }
}
