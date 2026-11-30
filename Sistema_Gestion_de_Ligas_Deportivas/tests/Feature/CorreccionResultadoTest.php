<?php

namespace Tests\Feature;

use App\Models\AuditoriaLog;
use App\Models\CedulaArbitral;
use App\Models\FaseTorneo;
use App\Models\LlaveLiguilla;
use App\Models\TablaPosicion;
use App\Models\TablaPosicionJornada;
use App\Models\User;
use App\Services\CorreccionResultadoService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreaGrupoConResultados;
use Tests\TestCase;

// HU-039 (SCRUM-51, RF-08.3, RNF-33): corregir un resultado ya validado con motivo, auditoría y recálculo
class CorreccionResultadoTest extends TestCase
{
    use CreaGrupoConResultados;
    use DatabaseTransactions;

    private User $administrador;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        $this->administrador = $this->usuario('Administrador General');
    }

    // CA1: el Administrador corrige con motivo y la bitácora guarda el marcador anterior, el nuevo y el motivo
    public function test_corregir_exige_motivo_y_queda_en_la_bitacora(): void
    {
        [$grupo, $e] = $this->grupoConEquipos(['A', 'B']);
        $cedula = $this->resultado($grupo, 1, $e['A'], 2, 1, $e['B']);
        $ultimo = (int) AuditoriaLog::query()->max('id');

        $this->actingAs($this->administrador)
            ->put(route('resultados.corregir.update', $cedula->id), $this->conVisto($cedula, ['goles_local' => 1, 'goles_visitante' => 1, 'motivo' => 'El árbitro anotó un gol que fue anulado']))
            ->assertRedirect(route('resultados.corregir.edit', $cedula->id))
            ->assertSessionHas('success');

        $cedula->refresh();
        $this->assertSame([1, 1], [$cedula->goles_local, $cedula->goles_visitante]);

        $log = AuditoriaLog::query()->where('id', '>', $ultimo)->where('tabla_afectada', 'cedulas_arbitrales')->sole();
        $this->assertSame('actualizar', $log->accion);
        $this->assertSame($this->administrador->id, $log->usuario_id);
        $this->assertSame('Corrección del resultado del partido '.$cedula->partido_id.': El árbitro anotó un gol que fue anulado', $log->motivo);
        $this->assertSame(2, $log->valores_anteriores['goles_local'] ?? null);
        $this->assertSame(1, $log->valores_nuevos['goles_local'] ?? null);
    }

    // CA1: sin motivo, o con datos inválidos, no se corrige y los mensajes salen en español
    public function test_sin_motivo_no_se_corrige(): void
    {
        [$grupo, $e] = $this->grupoConEquipos(['A', 'B']);
        $cedula = $this->resultado($grupo, 1, $e['A'], 2, 1, $e['B']);
        $ruta = route('resultados.corregir.update', $cedula->id);
        $this->actingAs($this->administrador);

        $this->putJson($ruta, ['goles_local' => 1, 'goles_visitante' => 1])
            ->assertUnprocessable()
            ->assertJsonPath('errors.motivo', ['Escribe el motivo de la corrección; quedará en la bitácora.']);
        $this->putJson($ruta, ['goles_local' => 'dos', 'goles_visitante' => -1, 'motivo' => ['x']])
            ->assertUnprocessable()
            ->assertJsonPath('errors.goles_local', ['Los goles deben ser un número entero.'])
            ->assertJsonPath('errors.goles_visitante', ['Los goles no pueden ser negativos.'])
            ->assertJsonPath('errors.motivo', ['El motivo de la corrección no es válido.']);
        $this->putJson($ruta, $this->conVisto($cedula, ['goles_local' => 2, 'goles_visitante' => 1, 'motivo' => 'Revisión sin cambios']))
            ->assertUnprocessable()
            ->assertJsonPath('errors.goles_local.0', 'El marcador es el mismo que el oficial: no hay nada que corregir.');

        $this->assertSame([2, 1], [$cedula->refresh()->goles_local, $cedula->goles_visitante]);
    }

    // CA2: la tabla del grupo y la copia de la jornada se recalculan con el marcador corregido
    public function test_la_tabla_y_la_copia_de_la_jornada_se_recalculan(): void
    {
        [$grupo, $e] = $this->grupoConEquipos(['A', 'B']);
        $cedula = $this->resultado($grupo, 1, $e['A'], 2, 1, $e['B']);
        $this->assertSame(3, TablaPosicion::query()->where('equipo_id', $e['A']->id)->value('puntos'));
        $this->assertSame(3, TablaPosicionJornada::query()->where('equipo_id', $e['A']->id)->value('puntos'));

        $this->actingAs($this->administrador)
            ->put(route('resultados.corregir.update', $cedula->id), $this->conVisto($cedula, ['goles_local' => 0, 'goles_visitante' => 1, 'motivo' => 'Se capturó al revés el marcador']));

        $this->assertSame(0, TablaPosicion::query()->where('equipo_id', $e['A']->id)->value('puntos'));
        $this->assertSame(3, TablaPosicion::query()->where('equipo_id', $e['B']->id)->value('puntos'));
        $this->assertSame(1, TablaPosicion::query()->where('equipo_id', $e['B']->id)->value('posicion'));
        $this->assertSame(3, TablaPosicionJornada::query()->where('equipo_id', $e['B']->id)->value('puntos'));
        $this->assertSame(1, TablaPosicionJornada::query()->where('equipo_id', $e['A']->id)->count());
    }

    // CA3: quien capturó o cerró la cédula no la corrige, aunque sea Administrador; otros roles tampoco
    public function test_quien_no_esta_autorizado_no_corrige(): void
    {
        [$grupo, $e] = $this->grupoConEquipos(['A', 'B']);
        $cedula = $this->resultado($grupo, 1, $e['A'], 2, 1, $e['B']);
        $datos = $this->conVisto($cedula, ['goles_local' => 0, 'goles_visitante' => 0, 'motivo' => 'Intento de corrección no permitido']);

        $cedula->forceFill(['capturada_por_id' => $this->administrador->id])->save();
        $this->actingAs($this->administrador)
            ->put(route('resultados.corregir.update', $cedula->id), $datos)
            ->assertForbidden()
            ->assertSee('Quien capturó o cerró la cédula no puede corregir su resultado');
        $this->actingAs($this->administrador)->get(route('resultados.corregir.edit', $cedula->id))->assertForbidden();

        $cedula->forceFill(['capturada_por_id' => null, 'cerrada_por_id' => $this->administrador->id])->save();
        $this->actingAs($this->administrador)
            ->put(route('resultados.corregir.update', $cedula->id), $datos)
            ->assertForbidden()
            ->assertSee('Quien capturó o cerró la cédula no puede corregir su resultado');

        foreach (['Capturista', 'Programador de Partidos', 'Secretario'] as $rol) {
            $this->actingAs($this->usuario($rol))->get(route('resultados.corregir.edit', $cedula->id))->assertForbidden();
            $this->actingAs($this->usuario($rol))
                ->put(route('resultados.corregir.update', $cedula->id), $datos)
                ->assertForbidden()
                ->assertSee('No tienes permiso para corregir resultados validados.');
        }

        $this->assertSame([2, 1], [$cedula->refresh()->goles_local, $cedula->goles_visitante]);
    }

    // Un resultado que todavía no es oficial no se corrige por esta vía
    public function test_un_resultado_sin_validar_no_se_corrige(): void
    {
        [$grupo, $e] = $this->grupoConEquipos(['A', 'B']);
        $cedula = $this->resultado($grupo, 1, $e['A'], 2, 1, $e['B'], validar: false);

        $this->actingAs($this->administrador)
            ->from(route('resultados.index'))
            ->put(route('resultados.corregir.update', $cedula->id), $this->conVisto($cedula, ['goles_local' => 0, 'goles_visitante' => 0, 'motivo' => 'Corrección antes de validar']))
            ->assertSessionHasErrors('goles_local');

        $this->assertSame([2, 1], [$cedula->refresh()->goles_local, $cedula->goles_visitante]);
    }

    // La pantalla de corrección muestra el resultado oficial y las correcciones anteriores; el listado enlaza a ella
    public function test_la_pantalla_muestra_las_correcciones_anteriores(): void
    {
        [$grupo, $e] = $this->grupoConEquipos(['Leones', 'Tigres']);
        $cedula = $this->resultado($grupo, 1, $e['Leones'], 2, 1, $e['Tigres']);
        $this->actingAs($this->administrador)
            ->put(route('resultados.corregir.update', $cedula->id), $this->conVisto($cedula, ['goles_local' => 3, 'goles_visitante' => 1, 'motivo' => 'Faltó anotar un gol del local']));

        $this->actingAs($this->administrador)
            ->get(route('resultados.corregir.edit', $cedula->id))
            ->assertOk()
            ->assertSee('Leones 3 - 1 Tigres')
            ->assertSeeInOrder(['Correcciones anteriores', '2 - 1', '3 - 1', 'Faltó anotar un gol del local']);

        $this->actingAs($this->administrador)
            ->get(route('resultados.index'))
            ->assertSee('href="'.route('resultados.corregir.edit', $cedula->id).'"', false);
    }

    // Revisión, obligatorio 1: las copias por jornada se rehacen con las reglas con que se hicieron, no con las vigentes
    public function test_las_copias_se_rehacen_con_las_reglas_de_su_momento(): void
    {
        [$grupo, $e] = $this->grupoConEquipos(['A', 'B']);
        $cedula = $this->resultado($grupo, 1, $e['A'], 3, 0, $e['B']);
        $this->resultado($grupo, 2, $e['A'], 1, 0, $e['B']);
        $this->reglas($grupo->temporada, [2, 1, 0], ['diferencia_goles'], version: 2);

        $this->actingAs($this->administrador)
            ->put(route('resultados.corregir.update', $cedula->id), $this->conVisto($cedula, ['goles_local' => 3, 'goles_visitante' => 1, 'motivo' => 'Faltó un gol del visitante']));

        $copias = TablaPosicionJornada::query()->where('equipo_id', $e['A']->id)->orderBy('pj')->get(['pj', 'puntos', 'regla_version', 'gc']);
        $this->assertSame([[1, 3, 1, 1], [2, 6, 1, 1]], $copias->map(fn ($c) => [$c->pj, $c->puntos, $c->regla_version, $c->gc])->all());
    }

    // Revisión, obligatorio 2: con las llaves de liguilla ya generadas, la corrección se bloquea con un mensaje claro
    public function test_con_la_liguilla_generada_no_se_corrige(): void
    {
        [$grupo, $e] = $this->grupoConEquipos(['A', 'B']);
        $cedula = $this->resultado($grupo, 1, $e['A'], 2, 1, $e['B']);
        $fase = FaseTorneo::create(['temporada_id' => $grupo->temporada_id, 'tipo' => FaseTorneo::LIGUILLA]);
        LlaveLiguilla::create(['fase_id' => $fase->id, 'grupo_id' => $grupo->id, 'orden' => 1, 'equipo_local_id' => $e['A']->id, 'lugar_local' => 1, 'equipo_visitante_id' => $e['B']->id, 'lugar_visitante' => 2]);

        $this->actingAs($this->administrador)
            ->from(route('resultados.corregir.edit', $cedula->id))
            ->put(route('resultados.corregir.update', $cedula->id), $this->conVisto($cedula, ['goles_local' => 0, 'goles_visitante' => 1, 'motivo' => 'Corrección después de la liguilla']))
            ->assertSessionHasErrors(['goles_local' => CorreccionResultadoService::MENSAJE_LIGUILLA]);

        // Segunda revisión, recomendado: la pantalla tampoco muestra el formulario
        $this->get(route('resultados.corregir.edit', $cedula->id))
            ->assertOk()
            ->assertSee('Ya se generaron las llaves de liguilla de este grupo')
            ->assertDontSee('Guardar corrección');

        $this->assertSame([2, 1], [$cedula->refresh()->goles_local, $cedula->goles_visitante]);
    }

    // Revisión, obligatorio 3: el historial muestra el marcador real de cada corrección aunque solo cambie un lado
    public function test_el_historial_muestra_el_marcador_real_de_cada_correccion(): void
    {
        [$grupo, $e] = $this->grupoConEquipos(['A', 'B']);
        $cedula = $this->resultado($grupo, 1, $e['A'], 3, 0, $e['B']);
        $this->actingAs($this->administrador);
        $this->put(route('resultados.corregir.update', $cedula->id), $this->conVisto($cedula, ['goles_local' => 3, 'goles_visitante' => 1, 'motivo' => 'Gol del visitante']));
        $this->put(route('resultados.corregir.update', $cedula->id), $this->conVisto($cedula, ['goles_local' => 4, 'goles_visitante' => 1, 'motivo' => 'Gol del local']));

        $this->get(route('resultados.corregir.edit', $cedula->id))
            ->assertOk()
            ->assertSeeInOrder(['3 - 1 → 4 - 1', 'Gol del local', '3 - 0 → 3 - 1', 'Gol del visitante'])
            ->assertDontSee('4 - 0 → 4 - 1');
    }

    // Recomendado: si otro usuario corrigió mientras tanto, no se pisa su corrección
    public function test_no_pisa_una_correccion_hecha_mientras_tanto(): void
    {
        [$grupo, $e] = $this->grupoConEquipos(['A', 'B']);
        $cedula = $this->resultado($grupo, 1, $e['A'], 2, 1, $e['B']);
        $cedula->forceFill(['goles_local' => 5])->save();

        $this->actingAs($this->administrador)
            ->from(route('resultados.corregir.edit', $cedula->id))
            ->put(route('resultados.corregir.update', $cedula->id), ['goles_local' => 0, 'goles_visitante' => 0, 'motivo' => 'Corrección sobre dato viejo', 'goles_local_visto' => 2, 'goles_visitante_visto' => 1])
            ->assertSessionHasErrors('goles_local');

        $this->assertSame([5, 1], [$cedula->refresh()->goles_local, $cedula->goles_visitante]);
    }

    // Recomendado: temporada cerrada (en el servicio y sin formulario en la pantalla) y resultado sin validar sin formulario
    public function test_temporada_cerrada_y_resultado_sin_validar_no_muestran_formulario(): void
    {
        [$grupo, $e] = $this->grupoConEquipos(['A', 'B']);
        $sinValidar = $this->resultado($grupo, 1, $e['A'], 1, 0, $e['B'], validar: false);
        $this->actingAs($this->administrador)
            ->get(route('resultados.corregir.edit', $sinValidar->id))
            ->assertOk()
            ->assertSee('Este resultado todavía no es oficial')
            ->assertDontSee('Guardar corrección');

        $oficial = $this->resultado($grupo, 2, $e['B'], 1, 0, $e['A']);
        $grupo->temporada->update(['estado' => 'cerrada']);
        $this->get(route('resultados.corregir.edit', $oficial->id))->assertSee('La temporada de este partido está cerrada')->assertDontSee('Guardar corrección');
        $this->from(route('resultados.corregir.edit', $oficial->id))
            ->put(route('resultados.corregir.update', $oficial->id), $this->conVisto($oficial, ['goles_local' => 0, 'goles_visitante' => 0, 'motivo' => 'Corrección en temporada cerrada']))
            ->assertSessionHasErrors(['goles_local' => 'La temporada de este partido está cerrada: sus resultados solo se consultan.']);
    }

    // Recomendado: la corrección bloquea la cédula antes de leerla
    public function test_la_correccion_bloquea_la_cedula(): void
    {
        [$grupo, $e] = $this->grupoConEquipos(['A', 'B']);
        $cedula = $this->resultado($grupo, 1, $e['A'], 2, 1, $e['B']);
        $consultas = [];
        DB::listen(function ($consulta) use (&$consultas): void {
            $consultas[] = strtolower($consulta->sql);
        });

        app(CorreccionResultadoService::class)->corregir($cedula, 1, 1, 'Prueba del bloqueo', [2, 1]);

        $this->assertNotEmpty(array_filter($consultas, fn (string $sql): bool => str_contains($sql, 'from `cedulas_arbitrales`') && str_contains($sql, 'for update')));
    }

    // Segunda revisión, obligatorio 1: el grupo se bloquea antes de revisar las llaves, para no cruzarse con su generación
    public function test_la_correccion_bloquea_el_grupo_antes_de_revisar_las_llaves(): void
    {
        [$grupo, $e] = $this->grupoConEquipos(['A', 'B']);
        $cedula = $this->resultado($grupo, 1, $e['A'], 2, 1, $e['B']);
        $consultas = [];
        DB::listen(function ($consulta) use (&$consultas): void {
            $consultas[] = strtolower($consulta->sql);
        });

        app(CorreccionResultadoService::class)->corregir($cedula, 1, 1, 'Prueba del bloqueo del grupo', [2, 1]);

        $bloqueoGrupo = array_key_first(array_filter($consultas, fn (string $sql): bool => str_contains($sql, 'from `grupos`') && str_contains($sql, 'for update')));
        $revisionLlaves = array_key_first(array_filter($consultas, fn (string $sql): bool => str_contains($sql, 'from `llaves_liguilla`')));
        $this->assertNotNull($bloqueoGrupo, 'La corrección no bloqueó el grupo.');
        $this->assertNotNull($revisionLlaves, 'La corrección no revisó las llaves de liguilla.');
        $this->assertLessThan($revisionLlaves, $bloqueoGrupo, 'El grupo se debe bloquear antes de revisar las llaves.');
    }

    // Segunda revisión, recomendado: sin el marcador visto no se corrige (no se puede saber si alguien corrigió antes)
    public function test_sin_el_marcador_visto_no_se_corrige(): void
    {
        [$grupo, $e] = $this->grupoConEquipos(['A', 'B']);
        $cedula = $this->resultado($grupo, 1, $e['A'], 2, 1, $e['B']);

        $this->actingAs($this->administrador)
            ->putJson(route('resultados.corregir.update', $cedula->id), ['goles_local' => 0, 'goles_visitante' => 0, 'motivo' => 'Sin marcador visto'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.goles_local_visto', ['Vuelve a abrir la corrección: falta el marcador que tenías a la vista.'])
            ->assertJsonPath('errors.goles_visitante_visto', ['Vuelve a abrir la corrección: falta el marcador que tenías a la vista.']);

        $this->assertSame([2, 1], [$cedula->refresh()->goles_local, $cedula->goles_visitante]);
    }

    /**
     * Datos del formulario con el marcador oficial que ve quien abre la corrección, como lo manda la pantalla.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function conVisto(CedulaArbitral $cedula, array $datos): array
    {
        $actual = $cedula->fresh();

        return $datos + ['goles_local_visto' => $actual?->goles_local, 'goles_visitante_visto' => $actual?->goles_visitante];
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
