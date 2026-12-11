<?php

namespace Tests\Feature;

use App\Models\Persona;
use App\Models\ReglaTemporada;
use App\Models\Temporada;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// Recorrido de la demo del 10/12 con el Administrador General: reglas de la temporada y nombre del árbitro
class PantallasAdministradorTest extends TestCase
{
    use DatabaseTransactions;

    public function test_el_arbitro_se_muestra_con_su_nombre_completo(): void
    {
        $persona = new Persona(['nombre' => 'Hugo', 'apellidos' => 'Pineda Rangel']);

        $this->assertSame('Hugo Pineda Rangel', $persona->nombre_completo);
    }

    public function test_las_reglas_se_leen_sin_json_y_el_formulario_trae_las_cinco_categorias(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $usuario = User::query()->create([
            'name' => 'Presidente reglas',
            'email' => 'presidente.reglas@ligafutbol.com',
            'password' => Hash::make('password123'),
            'password_hash' => Hash::make('password123'),
            'rol' => 'Presidente',
        ]);
        $usuario->assignRole('Presidente');
        $temporada = Temporada::factory()->activa()->create();
        // Una versión con solo tres categorías, como las que sembraba la demo
        ReglaTemporada::create([
            'temporada_id' => $temporada->id,
            'version' => 1,
            'reglas' => [
                'clasificacion' => ['puntos_victoria' => 3, 'puntos_empate' => 1, 'puntos_derrota' => 0],
                'desempates' => ['diferencia_goles', 'goles_favor'],
                'ascenso_descenso' => ['equipos_ascienden' => 2, 'equipos_descienden' => 2],
            ],
            'usuario_id' => $usuario->id,
            'motivo' => 'Versión incompleta de prueba',
        ]);

        $respuesta = $this->actingAs($usuario)->get(route('temporadas.reglas.index', $temporada))->assertOk();

        $respuesta->assertSee('Victoria 3 · Empate 1 · Derrota 0')
            ->assertSee('Diferencia de goles → Goles a favor')
            ->assertSee('Ascienden 2 · Descienden 2');
        // El formulario ya no pide JSON: trae campos, y completa las cuotas y fechas límite que faltaban
        $respuesta->assertDontSee('id="reglas_json"', false)
            ->assertSee('name="reglas[clasificacion][puntos_victoria]"', false)
            ->assertSee('name="reglas[cuotas][0][nombre]" value="Inscripción"', false)
            ->assertSee('name="reglas[fechas_limite][0][nombre]"', false);

        // Lo que se manda con los campos se guarda con el mismo formato de siempre
        $this->post(route('temporadas.reglas.store', $temporada), [
            'motivo' => 'Cambio desde los campos del formulario',
            'reglas' => [
                'clasificacion' => ['puntos_victoria' => '3', 'puntos_empate' => '1', 'puntos_derrota' => '0'],
                'ascenso_descenso' => ['equipos_ascienden' => '2', 'equipos_descienden' => '1'],
                'desempates' => ['goles_favor', ''],
                'cuotas' => [['nombre' => 'Inscripción', 'valor' => '3500'], ['nombre' => '', 'valor' => '']],
                'fechas_limite' => [['nombre' => 'Registro de jugadores', 'valor' => '2026-11-02']],
            ],
        ])->assertSessionHasNoErrors();
        $this->assertSame([
            'cuotas' => ['inscripcion' => 3500],
            'fechas_limite' => ['registro_de_jugadores' => '2026-11-02'],
            'clasificacion' => ['puntos_victoria' => 3, 'puntos_empate' => 1, 'puntos_derrota' => 0],
            'desempates' => ['goles_favor'],
            'ascenso_descenso' => ['equipos_ascienden' => 2, 'equipos_descienden' => 1],
        ], ReglaTemporada::query()->where('temporada_id', $temporada->id)->where('version', 2)->sole()->reglas);

        // Sin ningún criterio de desempate se rechaza con el mensaje de siempre
        $this->post(route('temporadas.reglas.store', $temporada), [
            'motivo' => 'Sin desempates',
            'reglas' => [
                'clasificacion' => ['puntos_victoria' => '3', 'puntos_empate' => '1', 'puntos_derrota' => '0'],
                'ascenso_descenso' => ['equipos_ascienden' => '2', 'equipos_descienden' => '1'],
                'desempates' => ['', ''],
                'cuotas' => [['nombre' => 'Inscripción', 'valor' => '3500']],
                'fechas_limite' => [['nombre' => 'Inscripción', 'valor' => '2026-10-26']],
            ],
        ])->assertSessionHasErrors('reglas_json');
    }
}
