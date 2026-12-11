<?php

namespace Tests\Feature;

use App\Models\Cancha;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Rediseño del panel: foto real opcional de cada cancha en el catálogo
class CanchaFotoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleAndPermissionSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Administrador General');
    }

    public function test_al_editar_se_sube_la_foto_y_se_muestra_en_el_catalogo(): void
    {
        Storage::fake('public');
        $cancha = Cancha::create(['nombre' => 'Unidad Deportiva Morelos · Cancha 1', 'capacidad_partidos_consecutivos' => 4]);

        $this->actingAs($this->admin)->put(route('canchas.update', $cancha), [
            'nombre' => $cancha->nombre,
            'capacidad_partidos_consecutivos' => 4,
            'foto' => UploadedFile::fake()->image('cancha.jpg', 800, 450),
        ])->assertRedirect(route('canchas.show', $cancha));

        $cancha->refresh();
        $this->assertNotNull($cancha->foto_ruta);
        Storage::disk('public')->assertExists($cancha->foto_ruta);
        $this->actingAs($this->admin)->get(route('canchas.index'))->assertOk()->assertSee($cancha->fotoUrl(), false);
    }

    public function test_una_foto_nueva_reemplaza_a_la_anterior_y_un_archivo_que_no_es_imagen_se_rechaza(): void
    {
        Storage::fake('public');
        $cancha = Cancha::create(['nombre' => 'Campo Santiaguito', 'capacidad_partidos_consecutivos' => 6]);
        $datos = ['nombre' => 'Campo Santiaguito', 'capacidad_partidos_consecutivos' => 6];

        $this->actingAs($this->admin)->put(route('canchas.update', $cancha), $datos + ['foto' => UploadedFile::fake()->image('a.png')]);
        $anterior = $cancha->refresh()->foto_ruta;
        $this->actingAs($this->admin)->put(route('canchas.update', $cancha), $datos + ['foto' => UploadedFile::fake()->image('b.png')]);

        Storage::disk('public')->assertMissing((string) $anterior);
        Storage::disk('public')->assertExists((string) $cancha->refresh()->foto_ruta);

        $this->actingAs($this->admin)->put(route('canchas.update', $cancha), $datos + ['foto' => UploadedFile::fake()->create('virus.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('foto');
    }
}
