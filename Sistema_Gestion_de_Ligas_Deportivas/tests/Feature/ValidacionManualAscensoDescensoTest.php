<?php

namespace Tests\Feature;

use App\Models\AuditoriaLog;
use App\Models\Equipo;
use App\Models\Grupo;
use App\Models\PropuestaAscensoDescenso;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreaGrupoConResultados;
use Tests\TestCase;

// HU-058 (SCRUM-88, RF-11.4): los casos de ascenso y descenso que la regla no resuelve sola se validan a mano
class ValidacionManualAscensoDescensoTest extends TestCase
{
    use CreaGrupoConResultados;
    use DatabaseTransactions;

    private Grupo $grupo;

    /** @var array<string, Equipo> */
    private array $equipos;

    private User $presidente;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        $this->presidente = $this->usuario('Presidente');

        // A gana todo; B, C y D empatan entre sí: A sube y B, C, D comparten el 2.° lugar en el corte de descenso
        [$this->grupo, $this->equipos] = $this->grupoConEquipos(['A', 'B', 'C', 'D']);
        $e = $this->equipos;
        $this->resultado($this->grupo, 1, $e['A'], 1, 0, $e['B']);
        $this->resultado($this->grupo, 1, $e['C'], 0, 0, $e['D']);
        $this->resultado($this->grupo, 2, $e['A'], 1, 0, $e['C']);
        $this->resultado($this->grupo, 2, $e['B'], 0, 0, $e['D']);
        $this->resultado($this->grupo, 3, $e['A'], 1, 0, $e['D']);
        $this->resultado($this->grupo, 3, $e['B'], 0, 0, $e['C']);
    }

    // CA1: el empate en el corte se marca para validación humana en vez de decidirlo el sistema
    public function test_el_empate_queda_marcado_por_validar(): void
    {
        $this->actingAs($this->presidente)->post(route('grupos.ascenso-descenso.store', $this->grupo))->assertSessionHasNoErrors();

        $this->assertSame([['A', 'asciende', null], ['B', 'por_validar', 'descenso'], ['C', 'por_validar', 'descenso'], ['D', 'por_validar', 'descenso']], $this->version(1));
        $this->actingAs($this->presidente)
            ->get(route('grupos.ascenso-descenso', $this->grupo))
            ->assertSee('Con casos por validar')
            ->assertSee('Descenso: elige 1 equipo(s) que bajan')
            ->assertSee('Validar casos');
    }

    // CA1: la persona autorizada decide con motivo; queda como versión nueva y la versión validada no cambia
    public function test_validar_guarda_una_version_nueva_con_motivo(): void
    {
        $this->actingAs($this->presidente)->post(route('grupos.ascenso-descenso.store', $this->grupo));

        $this->actingAs($this->presidente)
            ->post(route('grupos.ascenso-descenso.validar', $this->grupo), ['version' => 1, 'descenso' => [$this->equipos['C']->id], 'motivo' => 'Sorteo ante la Asamblea'])
            ->assertRedirect(route('grupos.ascenso-descenso', $this->grupo))
            ->assertSessionHas('success', 'Casos validados: se guardó la versión 2 de la propuesta de ascenso y descenso.');

        $this->assertSame([['A', 'asciende', null], ['C', 'desciende', null]], $this->version(2));
        $this->assertSame([['A', 'asciende', null], ['B', 'por_validar', 'descenso'], ['C', 'por_validar', 'descenso'], ['D', 'por_validar', 'descenso']], $this->version(1));

        $validada = PropuestaAscensoDescenso::query()->where('grupo_id', $this->grupo->id)->where('version', 2)->firstOrFail();
        $this->assertSame([1, 'Sorteo ante la Asamblea', $this->presidente->id], [$validada->validada_desde_version, $validada->motivo_validacion, $validada->validada_por_id]);
        $this->assertTrue(AuditoriaLog::query()->where('motivo', 'Validación manual de ascenso y descenso del grupo '.$this->grupo->id.': Sorteo ante la Asamblea')->exists());

        $this->actingAs($this->presidente)
            ->get(route('grupos.ascenso-descenso', $this->grupo))
            ->assertSee('desde la versión 1. Motivo: Sorteo ante la Asamblea')
            ->assertDontSee('Validar casos');
    }

    // Elegir de más, de menos, un equipo fuera del empate o validar una versión vieja no guarda nada
    public function test_elecciones_invalidas_no_se_guardan(): void
    {
        $this->actingAs($this->presidente)->post(route('grupos.ascenso-descenso.store', $this->grupo));
        $ruta = route('grupos.ascenso-descenso.validar', $this->grupo);
        $e = $this->equipos;

        foreach ([[], [$e['B']->id, $e['C']->id], [$e['A']->id]] as $elegidos) {
            $this->actingAs($this->presidente)
                ->post($ruta, ['version' => 1, 'descenso' => $elegidos, 'motivo' => 'Elección inválida'])
                ->assertSessionHasErrors(['descenso' => 'Para el descenso elige exactamente 1 equipo(s) de los empatados: B, C, D.']);
        }

        $this->actingAs($this->presidente)->post($ruta, ['version' => 1, 'descenso' => [$e['D']->id]])->assertSessionHasErrors(['motivo' => 'Escribe el motivo de la validación; quedará en la bitácora.']);
        $this->assertSame(1, PropuestaAscensoDescenso::query()->where('grupo_id', $this->grupo->id)->max('version'));

        // Otra persona guarda una versión nueva mientras tanto: la vieja ya no se valida
        $this->actingAs($this->presidente)->post(route('grupos.ascenso-descenso.store', $this->grupo));
        $this->actingAs($this->presidente)
            ->post($ruta, ['version' => 1, 'descenso' => [$e['D']->id], 'motivo' => 'Sobre una versión vieja'])
            ->assertSessionHasErrors(['validacion' => 'Ya existe una versión más reciente de la propuesta (versión 2). Revisa esa versión antes de validar.']);

        // Una versión sin casos por validar no se valida
        $this->actingAs($this->presidente)->post($ruta, ['version' => 2, 'descenso' => [$e['D']->id], 'motivo' => 'Primera validación']);
        $this->actingAs($this->presidente)
            ->post($ruta, ['version' => 3, 'descenso' => [$e['D']->id], 'motivo' => 'Segunda validación'])
            ->assertSessionHasErrors(['validacion' => 'Esta versión no tiene casos por validar.']);
        $this->assertSame(3, PropuestaAscensoDescenso::query()->where('grupo_id', $this->grupo->id)->max('version'));
    }

    // Empate en el corte de ascenso: también se valida a mano
    public function test_empate_en_el_corte_de_ascenso(): void
    {
        [$grupo, $e] = $this->grupoConEquipos(['E', 'F', 'G', 'H']);
        $this->resultado($grupo, 1, $e['E'], 0, 0, $e['F']);
        $this->resultado($grupo, 1, $e['G'], 1, 0, $e['H']);
        $this->resultado($grupo, 2, $e['E'], 1, 0, $e['G']);
        $this->resultado($grupo, 2, $e['F'], 1, 0, $e['H']);
        $this->resultado($grupo, 3, $e['E'], 1, 0, $e['H']);
        $this->resultado($grupo, 3, $e['F'], 1, 0, $e['G']);

        $this->actingAs($this->presidente)->post(route('grupos.ascenso-descenso.store', $grupo))->assertSessionHasNoErrors();
        $this->actingAs($this->presidente)
            ->post(route('grupos.ascenso-descenso.validar', $grupo), ['version' => 1, 'ascenso' => [$e['F']->id], 'motivo' => 'Gana el desempate acordado'])
            ->assertSessionHasNoErrors();

        $this->assertSame(
            [['F', 'asciende'], ['H', 'desciende']],
            PropuestaAscensoDescenso::query()->where('grupo_id', $grupo->id)->where('version', 2)->with('equipo:id,nombre')->orderBy('posicion')->get()
                ->map(fn (PropuestaAscensoDescenso $fila) => [(string) $fila->equipo?->nombre, $fila->movimiento])->all(),
        );
    }

    // Solo quien genera propuestas valida; nunca en una temporada cerrada
    public function test_permisos_y_temporada_cerrada(): void
    {
        $this->actingAs($this->presidente)->post(route('grupos.ascenso-descenso.store', $this->grupo));
        $datos = ['version' => 1, 'descenso' => [$this->equipos['B']->id], 'motivo' => 'Intento sin permiso'];
        $ruta = route('grupos.ascenso-descenso.validar', $this->grupo);

        foreach (['Secretario', 'Delegado del Club', 'Jugador'] as $rol) {
            $this->actingAs($this->usuario($rol))->post($ruta, $datos)->assertForbidden();
        }

        $this->grupo->temporada->update(['estado' => 'cerrada']);
        $this->actingAs($this->presidente)
            ->post($ruta, $datos)
            ->assertForbidden()
            ->assertSee('La temporada de este grupo está cerrada: ya no se generan propuestas de ascenso y descenso.');

        $this->assertSame(1, PropuestaAscensoDescenso::query()->where('grupo_id', $this->grupo->id)->max('version'));
    }

    /**
     * @return list<array{0: string, 1: string, 2: string|null}>  equipo, movimiento y caso
     */
    private function version(int $version): array
    {
        return PropuestaAscensoDescenso::query()
            ->where('grupo_id', $this->grupo->id)
            ->where('version', $version)
            ->with('equipo:id,nombre')
            ->orderBy('equipo_id')
            ->get()
            ->map(fn (PropuestaAscensoDescenso $fila) => [(string) $fila->equipo?->nombre, $fila->movimiento, $fila->caso])
            ->all();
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
