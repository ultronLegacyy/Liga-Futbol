<?php

namespace Tests\Feature;

use App\Models\CedulaArbitral;
use App\Models\Jugador;
use App\Models\Partido;
use App\Models\User;
use App\Services\CedulaService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Concerns\CreaPartidoConCedula;
use Tests\TestCase;

// Captura rápida del árbitro (rediseño de la interfaz de HU-036 y HU-075): los datos que la pantalla necesita salen
// completos y el reloj de demostración queda apagado por defecto
class CapturaRapidaCedulaTest extends TestCase
{
    use CreaPartidoConCedula;
    use DatabaseTransactions;

    private Partido $partido;

    private CedulaArbitral $cedula;

    private User $arbitro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        $this->partido = $this->partidoConArbitro();
        $this->cedula = app(CedulaService::class)->abrir($this->partido);
        $this->arbitro = $this->usuario('Árbitro en Campo', $this->partido->arbitro);
    }

    public function test_la_pantalla_trae_el_plantel_con_su_elegibilidad_y_los_eventos_registrados(): void
    {
        $jugador = Jugador::query()
            ->where('equipo_id', $this->partido->equipo_local_id)
            ->where('estado_elegibilidad', 'Activo')
            ->orderBy('id')
            ->firstOrFail();

        $this->actingAs($this->arbitro)
            ->postJson(route('cedulas.eventos', $this->partido), ['clave_envio' => (string) Str::uuid(), 'jugador_id' => $jugador->id, 'tipo' => 'Gol', 'minuto' => 12])
            ->assertOk();

        $evento = $this->cedula->eventos()->firstOrFail();
        $suspendido = Jugador::query()->where('equipo_id', $this->partido->equipo_local_id)->where('estado_elegibilidad', 'Suspendido')->firstOrFail();

        $respuesta = $this->actingAs($this->arbitro)->get(route('cedulas.show', $this->partido))->assertOk();

        // Cada jugador de la alineación, con su nombre corto y si puede jugar (el suspendido no)
        foreach ($this->cedula->alineaciones()->whereNotNull('jugador_id')->pluck('jugador_id') as $id) {
            $respuesta->assertSee('"id":'.$id.',"equipo":', false);
        }
        $respuesta->assertSee('"nombre":"J. Equipo"', false)
            ->assertSee('"habilitado":true', false)
            ->assertSee('"id":'.$suspendido->id.',"equipo":'.$suspendido->equipo_id, false)
            ->assertSee('"habilitado":false', false)
            // El gol ya guardado, con su id para poder anularlo desde la hoja del jugador
            ->assertSee('{"id":'.$evento->id.',"jugador":'.$jugador->id.',"tipo":"Gol","autogol":false,"minuto":12}', false);
    }

    public function test_el_reloj_de_demostracion_esta_apagado_por_defecto(): void
    {
        $this->actingAs($this->arbitro)
            ->get(route('cedulas.show', $this->partido))
            ->assertOk()
            ->assertSee('id="minuto-menos"', false)
            ->assertDontSee('id="reloj-iniciar"', false)
            ->assertDontSee('Modo demostración');
    }

    public function test_el_reloj_de_demostracion_solo_aparece_con_la_configuracion_encendida(): void
    {
        config(['captura.reloj_demostracion' => true]);

        $this->actingAs($this->arbitro)
            ->get(route('cedulas.show', $this->partido))
            ->assertOk()
            ->assertSee('id="reloj-iniciar"', false)
            ->assertSee('Modo demostración')
            ->assertDontSee('id="minuto-menos"', false);
    }
}
