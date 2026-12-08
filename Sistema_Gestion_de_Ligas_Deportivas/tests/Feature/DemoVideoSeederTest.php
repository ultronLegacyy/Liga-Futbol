<?php

namespace Tests\Feature;

use App\Models\Equipo;
use App\Models\Grupo;
use App\Models\Jugador;
use App\Models\Partido;
use App\Models\Sancion;
use App\Models\Temporada;
use App\Models\User;
use App\Services\ElegibilidadJugadorService;
use App\Services\FaseRegularService;
use App\Services\LiguillaService;
use Database\Seeders\DemoVideoSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Liga grande para el video del proyecto (sin historia; decisión de Daniel, 07/12)
class DemoVideoSeederTest extends TestCase
{
    use DatabaseTransactions;

    public function test_deja_primera_fuerza_lista_para_la_liguilla_el_resto_a_media_temporada_y_no_se_duplica(): void
    {
        Storage::fake('private');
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

        // El árbitro de prueba puede alinear en su partido de esta semana: solo se bloquea a quien tiene una sanción vigente
        $arbitro = User::query()->where('email', 'arbitro@ligafutbol.com')->sole();
        $partido = Partido::query()->where('estado', Partido::ESTADO_CONFIRMADO)
            ->whereHas('jornada.grupo', fn ($q) => $q->where('temporada_id', $actual->id))
            ->whereHas('arbitro', fn ($q) => $q->where('persona_id', $arbitro->persona_id))->orderBy('id')->firstOrFail();
        $plantilla = Jugador::query()->whereIn('equipo_id', [$partido->equipo_local_id, $partido->equipo_visitante_id])
            ->whereNotIn('persona_id', Sancion::query()->where('estado', Sancion::ESTADO_VIGENTE)->select('persona_id'))->get();
        $this->assertGreaterThanOrEqual(22, $plantilla->count());
        foreach ($plantilla as $jugador) {
            $this->assertSame([], app(ElegibilidadJugadorService::class)->evaluar($jugador, $partido)['motivos']);
        }
        $documento = $plantilla->firstOrFail()->documentos()->firstOrFail();
        Storage::disk('private')->assertExists($documento->ruta_storage);

        $this->assertTrue(Sancion::query()->where('publicada_en_boletin', true)->exists());
        $this->get(route('portal.resultados'))->assertOk()->assertSee('Primera Fuerza')->assertSee('Segunda Fuerza');
    }
}
