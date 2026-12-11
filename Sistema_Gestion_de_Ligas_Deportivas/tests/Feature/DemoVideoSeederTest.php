<?php

namespace Tests\Feature;

use App\Models\CedulaArbitral;
use App\Models\Equipo;
use App\Models\EventoPartido;
use App\Models\ExpedienteDisciplinario;
use App\Models\Grupo;
use App\Models\Jugador;
use App\Models\Partido;
use App\Models\PersonaRol;
use App\Models\RecursoInconformidad;
use App\Models\ReglaTemporada;
use App\Models\Sancion;
use App\Models\Temporada;
use App\Models\User;
use App\Services\AvanceLiguillaService;
use App\Services\CierreCedulaService;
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
        Storage::fake('local');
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
            ->whereNotIn('persona_id', Sancion::query()->where('estado', Sancion::ESTADO_VIGENTE)->whereNotNull('persona_id')->select('persona_id'))->get();
        $this->assertGreaterThanOrEqual(22, $plantilla->count());
        foreach ($plantilla as $jugador) {
            $this->assertSame([], app(ElegibilidadJugadorService::class)->evaluar($jugador, $partido)['motivos']);
        }
        $documento = $plantilla->firstOrFail()->documentos()->firstOrFail();
        Storage::disk('private')->assertExists($documento->ruta_storage);

        // Tesorería y el padrón buscan a los jugadores por su rol en la temporada, como los deja el registro normal
        $jugadoresActuales = Jugador::query()->whereHas('equipo', fn ($q) => $q->where('temporada_id', $actual->id))->distinct()->count('persona_id');
        $this->assertSame($jugadoresActuales, PersonaRol::query()->where('rol', 'jugador')->where('temporada_id', $actual->id)->count());
        $this->assertTrue(PersonaRol::query()->where('rol', 'arbitro')->where('persona_id', $arbitro->persona_id)->where('temporada_id', $actual->id)->exists());

        $this->assertTrue(Sancion::query()->where('publicada_en_boletin', true)->exists());

        // Recorrido del Tribunal (10/12): el expediente abierto trae al expulsado para poder sancionarlo, y su tarjeta como evidencia
        $abierto = ExpedienteDisciplinario::query()->where('estado', ExpedienteDisciplinario::ESTADO_ABIERTO)->with(['involucrados', 'evidencias'])->firstOrFail();
        $this->assertTrue($abierto->involucrados->contains(fn ($involucrado) => $involucrado->tipo_involucrado === 'jugador_expulsado' && $involucrado->persona_id !== null));
        $this->assertCount(2, $abierto->involucrados->whereNotNull('equipo_id')->pluck('equipo_id')->unique());
        $this->assertNotEmpty($abierto->evidencias);
        $this->assertTrue(Sancion::query()->where('publicada_en_boletin', false)->whereNotNull('validado_por_usuario_id')->exists());
        $this->assertTrue(Sancion::query()->where('tipo_sancion', Sancion::TIPO_MULTA)->exists());

        // Cédula cerrada como en la cancha: alineación, capitanes que firmaron y nadie con dos amarillas sin expulsión
        $cedula = CedulaArbitral::query()->where('estado', CedulaArbitral::CERRADA)->orderBy('id')->firstOrFail();
        $this->assertGreaterThan(0, $cedula->alineaciones()->where('es_capitan', true)->count());
        $this->assertTrue(app(CierreCedulaService::class)->tieneFirma($cedula, 'local'));
        $this->assertFalse(EventoPartido::query()->where('tipo', 'Amarilla')->groupBy('cedula_id', 'jugador_id')->havingRaw('count(*) > 1')->exists());

        // Liguillas: las tres de la temporada pasada con campeón; la del Grupo B actual con la final confirmada sin jugar
        $anterior = Temporada::query()->where('nombre', DemoVideoSeeder::TEMPORADA_ANTERIOR)->sole();
        $gruposAnteriores = Grupo::query()->where('temporada_id', $anterior->id)->get();
        $this->assertCount(3, $gruposAnteriores);
        foreach ($gruposAnteriores as $grupoAnterior) {
            $this->assertNotNull(app(AvanceLiguillaService::class)->campeones(app(LiguillaService::class)->llaves($grupoAnterior)), $grupoAnterior->nombre);
        }
        $grupoB = Grupo::query()->where('temporada_id', $actual->id)->where('nombre', 'Grupo B')
            ->whereHas('categoria', fn ($q) => $q->where('nombre', 'Primera Fuerza'))->sole();
        $enCurso = app(LiguillaService::class)->llaves($grupoB);
        $final = $enCurso->where('ronda', $enCurso->max('ronda'));
        $this->assertCount(1, $final);
        $this->assertNull($final->first()->avanza_equipo_id);
        $this->assertSame(Partido::ESTADO_CONFIRMADO, $final->first()->partido->estado);

        // Las reglas sembradas traen las cinco categorías que exige el formulario: se pueden volver a guardar tal cual
        $reglas = ReglaTemporada::query()->where('temporada_id', $actual->id)->orderByDesc('version')->firstOrFail()->reglas;
        $this->assertEqualsCanonicalizing(['cuotas', 'fechas_limite', 'clasificacion', 'desempates', 'ascenso_descenso'], array_keys($reglas));

        // Inconformidades: pendiente, admitida que revoca y rechazada con apelación en segunda instancia
        $this->assertSame(1, RecursoInconformidad::query()->where('instancia', RecursoInconformidad::INSTANCIA_SEGUNDA)->count());
        $admitida = RecursoInconformidad::query()->where('estado', RecursoInconformidad::ESTADO_ADMITIDO)->with('sancion')->sole();
        $this->assertSame(Sancion::ESTADO_CANCELADA, $admitida->sancion->estado);
        $this->assertTrue(RecursoInconformidad::query()->where('estado', RecursoInconformidad::ESTADO_PENDIENTE)->where('instancia', RecursoInconformidad::INSTANCIA_PRIMERA)->exists());
        $this->get(route('portal.resultados'))->assertOk()->assertSee('Primera Fuerza')->assertSee('Segunda Fuerza');
    }
}
