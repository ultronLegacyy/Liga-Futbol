<?php

namespace Tests\Feature;

use App\Models\Equipo;
use App\Models\Grupo;
use App\Models\Sancion;
use App\Models\Temporada;
use App\Models\User;
use App\Services\FaseRegularService;
use App\Services\LiguillaService;
use Database\Seeders\DemoVideoSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// Liga grande para el video del proyecto (sin historia; decisión de Daniel, 07/12)
class DemoVideoSeederTest extends TestCase
{
    use DatabaseTransactions;

    public function test_deja_primera_fuerza_lista_para_la_liguilla_el_resto_a_media_temporada_y_no_se_duplica(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        // Usuarios de DatabaseSeeder que la demostración usa para validar, cobrar y publicar
        foreach (['admin', 'secretario', 'tribunal', 'tesoreria', 'arbitro'] as $usuario) {
            User::query()->firstOrCreate(
                ['email' => $usuario.'@ligafutbol.com'],
                ['name' => ucfirst($usuario), 'password' => Hash::make('secreto123'), 'estatus' => 'activo', 'rol' => 'Consultor'],
            );
        }

        $this->seed(DemoVideoSeeder::class);
        $equipos = Equipo::query()->count();
        $this->seed(DemoVideoSeeder::class);
        $this->assertSame($equipos, Equipo::query()->count());

        $this->assertSame('cerrada', Temporada::query()->where('nombre', DemoVideoSeeder::TEMPORADA_ANTERIOR)->sole()->estado);
        $actual = Temporada::query()->where('estado', 'activa')->orderBy('id')->firstOrFail();
        $this->assertGreaterThanOrEqual(124, Equipo::query()->where('temporada_id', $actual->id)->count());

        $grupo = fn (string $categoria): Grupo => Grupo::query()->where('temporada_id', $actual->id)->where('nombre', 'Grupo A')
            ->whereHas('categoria', fn ($q) => $q->where('nombre', $categoria))->sole();
        $this->assertSame([], app(FaseRegularService::class)->problemas($grupo('Primera Fuerza')));
        $this->assertNotSame([], app(FaseRegularService::class)->problemas($grupo('Segunda Fuerza')));
        $this->assertCount(4, app(LiguillaService::class)->generar($grupo('Primera Fuerza'), User::query()->where('email', 'admin@ligafutbol.com')->sole()));

        $this->assertTrue(Sancion::query()->where('publicada_en_boletin', true)->exists());
        $this->get(route('portal.resultados'))->assertOk()->assertSee('Primera Fuerza')->assertSee('Segunda Fuerza');
    }
}
