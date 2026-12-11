<?php

namespace Tests\Feature;

use App\Models\ExpedienteDisciplinario;
use App\Models\Sancion;
use App\Models\Temporada;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// Recorrido de la demo del 10/12: textos y botones que veía el Tribunal de Penas
class PantallasTribunalPenasTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_la_lista_de_temporadas_solo_ofrece_crear_y_editar_a_quien_puede(): void
    {
        Temporada::factory()->activa()->create(['nombre' => 'Temporada de prueba botones']);

        $this->actingAs($this->usuarioConRol('Capturista'))
            ->get(route('temporadas.index'))
            ->assertOk()
            ->assertSee('Temporada de prueba botones')
            ->assertDontSee('Nueva temporada')
            ->assertDontSee('Editar temporada Temporada de prueba botones');

        $this->actingAs($this->usuarioConRol('Presidente'))
            ->get(route('temporadas.index'))
            ->assertOk()
            ->assertSee('Nueva temporada')
            ->assertSee('Editar temporada Temporada de prueba botones');
    }

    public function test_origen_y_tipo_de_sancion_se_muestran_en_espanol(): void
    {
        $this->assertSame('Cédula arbitral', (new ExpedienteDisciplinario(['origen' => 'cedula_arbitral']))->origenMostrado());
        $this->assertSame('Suspensión por partidos', (new Sancion(['tipo_sancion' => Sancion::TIPO_PARTIDOS]))->tipoMostrado());
        $this->assertSame('Multa económica', (new Sancion(['tipo_sancion' => Sancion::TIPO_MULTA]))->tipoMostrado());
    }

    private function usuarioConRol(string $rol): User
    {
        $usuario = User::query()->create([
            'name' => "Usuario {$rol}",
            'email' => str($rol)->slug().'.pantallas@ligafutbol.com',
            'password' => Hash::make('password123'),
            'password_hash' => Hash::make('password123'),
            'rol' => $rol,
        ]);
        $usuario->assignRole($rol);

        return $usuario;
    }
}
