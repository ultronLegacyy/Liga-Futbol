<?php

namespace Tests\Feature;

use App\Models\AuditoriaLog;
use App\Models\Equipo;
use App\Models\FaseTorneo;
use App\Models\Grupo;
use App\Models\InformeFinalTemporada;
use App\Models\Jornada;
use App\Models\LlaveLiguilla;
use App\Models\Partido;
use App\Models\Temporada;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
        $this->assertNoCierra('la liguilla no ha terminado (falta el resultado oficial de la final).');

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

        $this->actingAs($secretario)->get(route('temporadas.cierre', $this->temporada))->assertOk()->assertDontSee('Emitir informe final y cerrar la temporada');
        $this->actingAs($secretario)
            ->post(route('temporadas.cierre.store', $this->temporada))
            ->assertForbidden()
            ->assertSee('Solo el Presidente o el Administrador General pueden emitir el informe final y cerrar la temporada.');
        $this->actingAs($secretario)->get(route('temporadas.informe-final', $this->temporada))->assertNotFound();
        $this->assertSame('activa', $this->temporada->refresh()->estado);

        $consultas = [];
        DB::listen(function ($consulta) use (&$consultas): void {
            $consultas[] = strtolower($consulta->sql);
        });
        $this->actingAs($this->usuario('Administrador General'))->post(route('temporadas.cierre.store', $this->temporada))->assertSessionHasNoErrors();

        $this->assertNotEmpty(array_filter($consultas, fn (string $sql): bool => str_contains($sql, 'from `temporadas`') && str_contains($sql, 'for update')));
        $this->assertSame('cerrada', $this->temporada->refresh()->estado);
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
