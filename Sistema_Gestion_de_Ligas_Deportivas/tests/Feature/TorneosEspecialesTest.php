<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\CedulaArbitral;
use App\Models\Club;
use App\Models\Equipo;
use App\Models\FaseTorneo;
use App\Models\Grupo;
use App\Models\Jornada;
use App\Models\Partido;
use App\Models\TablaPosicion;
use App\Models\Temporada;
use App\Models\User;
use App\Services\DifusionService;
use App\Services\GeneradorEnfrentamientosService;
use App\Services\TablaPosicionesService;
use App\Services\ValidacionResultadoService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreaGrupoConResultados;
use Tests\TestCase;

// HU-061 (SCRUM-91, RF-11.7): Torneo de Copa y torneos especiales con calendario, tabla y llaves independientes de la liga
class TorneosEspecialesTest extends TestCase
{
    use CreaGrupoConResultados;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        Storage::fake('local');
    }

    public function test_administrador_registra_torneo_de_copa_y_torneo_especial_con_tipo_valido(): void
    {
        $admin = $this->crearUsuarioConRol('Administrador General', 'admin.torneos@ligafutbol.com');

        $this->actingAs($admin)
            ->get(route('temporadas.create'))
            ->assertOk()
            ->assertSee('Torneo de Liga')
            ->assertSee('Torneo de Copa')
            ->assertSee('Torneo Especial');

        $this->actingAs($admin)
            ->post(route('temporadas.store'), [
                'nombre' => 'Torneo de Copa 2026',
                'tipo' => Temporada::TIPO_COPA,
                'tipo_detalle' => 'Subtítulo residual que no aplica a Copa',
                'fecha_inicio' => '2026-07-01',
                'fecha_fin' => '2026-09-30',
                'convocatoria_pdf' => UploadedFile::fake()->create('convocatoria-copa.pdf', 120, 'application/pdf'),
                'motivo' => 'Registro oficial del Torneo de Copa 2026 (RF-11.7).',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $copa = Temporada::query()->where('nombre', 'Torneo de Copa 2026')->sole();
        $this->assertSame(Temporada::TIPO_COPA, $copa->tipo);
        $this->assertNull($copa->tipo_detalle);
        $this->assertTrue($copa->esEspecial());
        $this->assertSame('Torneo de Copa', $copa->etiquetaTipo());

        $this->actingAs($admin)
            ->post(route('temporadas.store'), [
                'nombre' => 'Torneo Relámpago Verano 2026',
                'tipo' => Temporada::TIPO_ESPECIAL,
                'tipo_detalle' => '  Torneo de Verano  ',
                'fecha_inicio' => '2026-06-01',
                'fecha_fin' => '2026-08-15',
                'convocatoria_pdf' => UploadedFile::fake()->create('convocatoria-verano.pdf', 120, 'application/pdf'),
                'motivo' => 'Registro oficial del Torneo Especial de Verano 2026.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $verano = Temporada::query()->where('nombre', 'Torneo Relámpago Verano 2026')->sole();
        $this->assertSame(Temporada::TIPO_ESPECIAL, $verano->tipo);
        $this->assertSame('Torneo de Verano', $verano->tipo_detalle);
        $this->assertTrue($verano->esEspecial());
        $this->assertSame('Torneo Especial (Torneo de Verano)', $verano->etiquetaTipo());

        $this->actingAs($admin)
            ->get(route('temporadas.index', ['tipo' => Temporada::TIPO_COPA]))
            ->assertOk()
            ->assertSee('Torneo de Copa 2026')
            ->assertDontSee('Torneo Relámpago Verano 2026');

        $this->actingAs($admin)
            ->get(route('temporadas.index', ['tipo' => Temporada::TIPO_ESPECIAL]))
            ->assertOk()
            ->assertSee('Torneo Relámpago Verano 2026')
            ->assertDontSee('Torneo de Copa 2026');

        $ligaExtra = Temporada::factory()->activa()->create(['nombre' => 'Torneo Regular Filtro Test']);
        $respuestaEspecialesJson = $this->actingAs($admin)
            ->getJson(route('temporadas.index', ['tipo' => 'especiales']))
            ->assertOk();
        $nombresEspeciales = collect($respuestaEspecialesJson->json('temporadas'))->pluck('nombre')->all();
        $this->assertContains('Torneo de Copa 2026', $nombresEspeciales);
        $this->assertContains('Torneo Relámpago Verano 2026', $nombresEspeciales);
        $this->assertNotContains($ligaExtra->nombre, $nombresEspeciales);

        $this->actingAs($admin)
            ->getJson(route('temporadas.show', $verano))
            ->assertOk()
            ->assertJsonPath('tipo', Temporada::TIPO_ESPECIAL)
            ->assertJsonPath('tipo_detalle', 'Torneo de Verano')
            ->assertJsonPath('etiqueta_tipo', 'Torneo Especial (Torneo de Verano)');
    }

    public function test_validaciones_autorizacion_y_actualizacion_de_tipo_de_torneo(): void
    {
        $admin = $this->crearUsuarioConRol('Administrador General', 'admin.val.torneos@ligafutbol.com', 'Administrador General');
        $directivo = $this->crearUsuarioConRol('Delegado del Club', 'directivo.torneos@ligafutbol.com', 'Directivo Club');

        $this->actingAs($directivo)
            ->post(route('temporadas.store'), [
                'nombre' => 'Copa No Autorizada',
                'tipo' => Temporada::TIPO_COPA,
                'fecha_inicio' => '2026-07-01',
                'fecha_fin' => '2026-09-30',
                'convocatoria_pdf' => UploadedFile::fake()->create('conv.pdf', 80, 'application/pdf'),
                'motivo' => 'Intento sin permisos.',
            ])
            ->assertForbidden()
            ->assertSee('No cuenta con privilegios para registrar temporadas o torneos.');

        // Query ?tipo[]=x en create nunca produce 500
        $this->actingAs($admin)
            ->get(route('temporadas.create', ['tipo' => ['x']]))
            ->assertOk();

        // Formato de fecha distinto a AAAA-MM-DD (ej. 01/12/2027) devuelve validación en español, nunca 500
        $this->actingAs($admin)
            ->from(route('temporadas.create'))
            ->post(route('temporadas.store'), [
                'nombre' => 'Torneo Formato Fecha Inválido',
                'tipo' => Temporada::TIPO_COPA,
                'fecha_inicio' => '01/12/2027',
                'fecha_fin' => '01/20/2027',
                'convocatoria_pdf' => UploadedFile::fake()->create('conv.pdf', 80, 'application/pdf'),
                'motivo' => 'Prueba de formato de fecha.',
            ])
            ->assertRedirect(route('temporadas.create'))
            ->assertSessionHasErrors([
                'fecha_inicio' => 'La fecha de inicio debe tener el formato AAAA-MM-DD.',
                'fecha_fin' => 'La fecha de fin debe tener el formato AAAA-MM-DD.',
            ]);

        // Tipo inválido rechazado en español
        $this->actingAs($admin)
            ->post(route('temporadas.store'), [
                'nombre' => 'Torneo Inválido',
                'tipo' => 'intergalactico',
                'fecha_inicio' => '2026-07-01',
                'fecha_fin' => '2026-09-30',
                'convocatoria_pdf' => UploadedFile::fake()->create('conv.pdf', 80, 'application/pdf'),
                'motivo' => 'Prueba de validación.',
            ])
            ->assertSessionHasErrors('tipo');

        // Arreglos en campos de texto y fechas producen error de validación y al seguir la redirección a create nunca dan 500
        $this->actingAs($admin)
            ->from(route('temporadas.create'))
            ->followingRedirects()
            ->post(route('temporadas.store'), [
                'nombre' => ['Torneo Arreglo'],
                'tipo' => ['copa'],
                'tipo_detalle' => ['verano'],
                'fecha_inicio' => ['2026-07-01'],
                'fecha_fin' => ['2026-09-30'],
                'convocatoria_pdf' => UploadedFile::fake()->create('conv.pdf', 80, 'application/pdf'),
                'motivo' => ['Prueba contra arreglos'],
            ])
            ->assertOk()
            ->assertSee('No se pudo registrar la temporada.')
            ->assertSee('El nombre del torneo debe ser un texto válido.')
            ->assertSee('El tipo de torneo debe ser un texto válido.')
            ->assertSee('La modalidad del torneo especial debe ser un texto válido.');

        // Presidente también puede registrar Torneos Especiales (criterio HU-055 / HU-061)
        $presidente = $this->crearUsuarioConRol('Presidente', 'presidente.val.torneos@ligafutbol.com', 'Presidente');
        $this->actingAs($presidente)
            ->post(route('temporadas.store'), [
                'nombre' => 'Torneo Verano Presidente 2026',
                'tipo' => Temporada::TIPO_ESPECIAL,
                'tipo_detalle' => 'Verano',
                'fecha_inicio' => '2026-06-15',
                'fecha_fin' => '2026-08-30',
                'convocatoria_pdf' => UploadedFile::fake()->create('conv-pres.pdf', 80, 'application/pdf'),
                'motivo' => 'Registro de torneo especial por Presidencia.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertTrue(Temporada::query()->where('nombre', 'Torneo Verano Presidente 2026')->where('tipo', Temporada::TIPO_ESPECIAL)->exists());

        $especial = Temporada::factory()->activa()->especial('Edición Verano')->create(['nombre' => 'Especial Edit']);

        // Actualizar nombre y fechas sin enviar tipo mantiene su tipo especial original
        $this->actingAs($admin)
            ->put(route('temporadas.update', $especial), [
                'nombre' => 'Especial Edit Actualizado',
                'fecha_inicio' => '2026-07-01',
                'fecha_fin' => '2026-09-15',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $especial->refresh();
        $this->assertSame('Especial Edit Actualizado', $especial->nombre);
        $this->assertSame(Temporada::TIPO_ESPECIAL, $especial->tipo);
        $this->assertSame('Edición Verano', $especial->tipo_detalle);

        // Cambiar de Especial a Copa limpia tipo_detalle automáticamente
        $this->actingAs($admin)
            ->put(route('temporadas.update', $especial), [
                'nombre' => 'Ahora Torneo de Copa',
                'tipo' => Temporada::TIPO_COPA,
                'tipo_detalle' => 'Texto que debe limpiarse',
                'fecha_inicio' => '2026-07-01',
                'fecha_fin' => '2026-09-15',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $especial->refresh();
        $this->assertSame(Temporada::TIPO_COPA, $especial->tipo);
        $this->assertNull($especial->tipo_detalle);

        // Arreglos en edición y redirección a edit nunca provocan 500 en old()
        $this->actingAs($admin)
            ->from(route('temporadas.edit', $especial))
            ->followingRedirects()
            ->put(route('temporadas.update', $especial), [
                'nombre' => ['Nombre Arreglo'],
                'tipo' => ['copa'],
                'tipo_detalle' => ['detalle'],
                'fecha_inicio' => ['01/12/2027'],
                'fecha_fin' => ['01/20/2027'],
            ])
            ->assertOk()
            ->assertSee('No se pudieron guardar los cambios.')
            ->assertSee('El nombre del torneo debe ser un texto válido.');
    }

    public function test_torneo_de_copa_y_especial_tienen_calendario_tabla_y_liguilla_independientes_de_liga(): void
    {
        $admin = $this->crearUsuarioConRol('Administrador General', 'admin.independencia@ligafutbol.com');
        $presidente = $this->crearUsuarioConRol('Presidente', 'presidente.copa@ligafutbol.com');

        // 1. Liga y Copa activas en paralelo
        $liga = Temporada::factory()->activa()->create([
            'nombre' => 'Temporada Regular Liga 2026',
            'tipo' => Temporada::TIPO_LIGA,
            'fecha_inicio' => '2026-08-01',
            'fecha_fin' => '2026-12-20',
        ]);
        $copa = Temporada::factory()->activa()->copa()->create([
            'nombre' => 'Copa Morelia 2026',
            'fecha_inicio' => '2026-08-01',
            'fecha_fin' => '2026-12-20',
        ]);

        $this->reglas($liga, [3, 1, 0], ['diferencia_goles', 'goles_favor']);
        $this->reglas($copa, [3, 1, 0], ['diferencia_goles', 'goles_favor']);

        $catLiga = Categoria::factory()->create(['temporada_id' => $liga->id, 'nombre' => 'Primera Liga']);
        $catCopa = Categoria::factory()->create(['temporada_id' => $copa->id, 'nombre' => 'Primera Copa']);

        $grupoLiga = Grupo::factory()->create(['temporada_id' => $liga->id, 'categoria_id' => $catLiga->id, 'nombre' => 'Grupo A Liga']);
        $grupoCopa = Grupo::factory()->create([
            'temporada_id' => $copa->id,
            'categoria_id' => $catCopa->id,
            'nombre' => 'Grupo Único Copa',
            'criterios_clasificacion' => ['clasifican_liguilla' => 4, 'clasifican_consolacion' => 0],
        ]);

        // 2. Los mismos clubes compiten simultáneamente en Liga y en Copa
        $clubes = [];
        $equiposLiga = [];
        $equiposCopa = [];
        foreach (['clubA' => 'Águilas', 'clubB' => 'Bravos', 'clubC' => 'Cóndores', 'clubD' => 'Dragones'] as $clave => $nombreClub) {
            $club = Club::create(['nombre' => $nombreClub, 'estado' => 'activo']);
            $clubes[$clave] = $club;

            $equiposLiga[$clave] = Equipo::create([
                'club_id' => $club->id,
                'temporada_id' => $liga->id,
                'grupo_id' => $grupoLiga->id,
                'nombre' => $nombreClub,
            ]);
            $equiposCopa[$clave] = Equipo::create([
                'club_id' => $club->id,
                'temporada_id' => $copa->id,
                'grupo_id' => $grupoCopa->id,
                'nombre' => $nombreClub,
            ]);
        }

        // 3. Se genera calendario independiente en Liga y en Copa con el mismo motor Round-Robin
        $generador = app(GeneradorEnfrentamientosService::class);
        $propuestaLiga = $generador->generarPropuestaRol($grupoLiga, ['fecha_inicio' => '2026-09-05', 'intervalo_dias' => 7, 'dias_duracion' => 1, 'vueltas' => 1]);
        $generador->guardarRolGenerado($grupoLiga, $propuestaLiga);

        $propuestaCopa = $generador->generarPropuestaRol($grupoCopa, ['fecha_inicio' => '2026-09-09', 'intervalo_dias' => 7, 'dias_duracion' => 1, 'vueltas' => 1]);
        $generador->guardarRolGenerado($grupoCopa, $propuestaCopa);

        $this->assertSame(3, Jornada::query()->where('grupo_id', $grupoLiga->id)->count());
        $this->assertSame(3, Jornada::query()->where('grupo_id', $grupoCopa->id)->count());
        $this->assertSame(6, Partido::query()->whereHas('jornada', fn ($q) => $q->where('grupo_id', $grupoLiga->id))->count());
        $this->assertSame(6, Partido::query()->whereHas('jornada', fn ($q) => $q->where('grupo_id', $grupoCopa->id))->count());

        // 4. Resultados opuestos entre los mismos clubes en Liga vs Copa -> tablas 100% independientes
        // En Liga: Bravos vence 2-0 a Águilas; Cóndores empata 1-1 con Dragones
        $this->resultado($grupoLiga, 1, $equiposLiga['clubB'], 2, 0, $equiposLiga['clubA']);
        $this->resultado($grupoLiga, 1, $equiposLiga['clubC'], 1, 1, $equiposLiga['clubD']);

        // En Copa: se validan todos los partidos generados (Águilas gana sus 3 juegos, incl. 4-0 a Bravos)
        $validador = $admin;
        $partidosCopa = Partido::query()
            ->whereHas('jornada', fn ($q) => $q->where('grupo_id', $grupoCopa->id))
            ->orderBy('id')
            ->get();
        $prioridad = [
            $equiposCopa['clubA']->id => 4,
            $equiposCopa['clubD']->id => 3,
            $equiposCopa['clubC']->id => 2,
            $equiposCopa['clubB']->id => 1,
        ];
        foreach ($partidosCopa as $partidoCopa) {
            $localGana = $prioridad[$partidoCopa->equipo_local_id] > $prioridad[$partidoCopa->equipo_visitante_id];
            $esAguilasVsBravos = in_array($equiposCopa['clubA']->id, [$partidoCopa->equipo_local_id, $partidoCopa->equipo_visitante_id], true)
                && in_array($equiposCopa['clubB']->id, [$partidoCopa->equipo_local_id, $partidoCopa->equipo_visitante_id], true);

            $golesGanador = $esAguilasVsBravos ? 4 : 2;
            $golesLocal = $localGana ? $golesGanador : 0;
            $golesVisitante = $localGana ? 0 : $golesGanador;

            $cedula = CedulaArbitral::query()->create([
                'partido_id' => $partidoCopa->id,
                'estado' => CedulaArbitral::CERRADA,
                'goles_local' => $golesLocal,
                'goles_visitante' => $golesVisitante,
                'cerrada_en' => now(),
            ]);
            app(ValidacionResultadoService::class)->validar($cedula, $validador);
        }

        app(TablaPosicionesService::class)->recalcular($grupoLiga);
        app(TablaPosicionesService::class)->recalcular($grupoCopa);

        $liderLiga = TablaPosicion::query()->where('grupo_id', $grupoLiga->id)->where('posicion', 1)->firstOrFail();
        $liderCopa = TablaPosicion::query()->where('grupo_id', $grupoCopa->id)->where('posicion', 1)->firstOrFail();

        $this->assertSame($equiposLiga['clubB']->id, $liderLiga->equipo_id);
        $this->assertSame(3, $liderLiga->puntos);
        $this->assertSame(2, $liderLiga->gf);

        $this->assertSame($equiposCopa['clubA']->id, $liderCopa->equipo_id);
        $this->assertSame(9, $liderCopa->puntos);
        $this->assertSame(8, $liderCopa->gf);

        // 5. En el portal público y Difusión, Copa muestra su etiqueta propia y sus estadísticas no se mezclan con Liga
        $this->get(route('portal.resultados', ['grupo' => $grupoCopa->id]))
            ->assertOk()
            ->assertSee('Copa Morelia 2026')
            ->assertSee('Torneo de Copa')
            ->assertSee('Águilas');

        // Publicar Jornada 1 de Copa para comprobar diferenciación en /programacion, /buscar y portada (/)
        $jornadaCopa1 = Jornada::query()->where('grupo_id', $grupoCopa->id)->where('numero_jornada', 1)->firstOrFail();
        $jornadaCopa1->update(['estado' => Jornada::ESTADO_PUBLICADA]);
        Partido::query()->where('jornada_id', $jornadaCopa1->id)->update(['fecha_partido' => '2026-09-09', 'hora_partido' => '11:00:00', 'estado' => 'programado']);

        $this->get(route('portal.programacion', ['semana' => '2026-09-07']))
            ->assertOk()
            ->assertSee('Torneo de Copa')
            ->assertSee('Copa Morelia 2026');

        $this->get(route('portal.buscar', ['equipo' => 'Águilas']))
            ->assertOk()
            ->assertSee('Torneo de Copa');

        $documentoTablaCopa = app(DifusionService::class)->tabla($grupoCopa);
        $this->assertStringContainsString('Torneo de Copa', $documentoTablaCopa['subtitulo']);

        // 5b. Programador de Partidos puede acceder y generar rol en el grupo del Torneo de Copa igual que en Liga
        $programador = $this->crearUsuarioConRol('Programador de Partidos', 'programador.copa@ligafutbol.com', 'Consultor');
        $this->actingAs($programador)
            ->get(route('grupos.generar-rol', $grupoCopa))
            ->assertOk()
            ->assertSee('Grupo Único Copa');

        // 6. Copa puede generar su propia fase final / llaves de liguilla sin tocar la temporada de Liga
        $this->actingAs($presidente)
            ->post(route('grupos.liguilla.store', $grupoCopa))
            ->assertRedirect(route('grupos.liguilla', $grupoCopa))
            ->assertSessionHas('success');

        $this->assertSame(1, FaseTorneo::query()->where('temporada_id', $copa->id)->count());
        $this->assertSame(0, FaseTorneo::query()->where('temporada_id', $liga->id)->count());

        // El detalle administrativo del torneo muestra su tipo y opciones completas
        $this->actingAs($admin)
            ->get(route('temporadas.show', $copa))
            ->assertOk()
            ->assertSee('Copa Morelia 2026')
            ->assertSee('Torneo de Copa');

        // Recomendado: bloquear cambio de tipo cuando la temporada ya tiene jornadas registradas
        $this->actingAs($admin)
            ->put(route('temporadas.update', $copa), [
                'nombre' => 'Copa Morelia 2026',
                'tipo' => Temporada::TIPO_LIGA,
                'fecha_inicio' => '2026-08-01',
                'fecha_fin' => '2026-12-20',
            ])
            ->assertSessionHasErrors('tipo');
    }

    public function test_difusion_distingue_copa_de_liga_con_mismos_nombres_en_misma_semana(): void
    {
        $admin = $this->crearUsuarioConRol('Administrador General', 'admin.difusion.copa@ligafutbol.com');

        $liga = Temporada::factory()->activa()->create([
            'nombre' => 'Liga Revisión 2026',
            'tipo' => Temporada::TIPO_LIGA,
            'fecha_inicio' => '2026-10-01',
            'fecha_fin' => '2026-12-30',
        ]);
        $copa = Temporada::factory()->activa()->copa()->create([
            'nombre' => 'Copa Revisión 2026',
            'fecha_inicio' => '2026-10-01',
            'fecha_fin' => '2026-12-30',
        ]);

        $catLiga = Categoria::factory()->create(['temporada_id' => $liga->id, 'nombre' => 'Primera Fuerza Rev']);
        $catCopa = Categoria::factory()->create(['temporada_id' => $copa->id, 'nombre' => 'Primera Fuerza Rev']);

        $grupoLiga = Grupo::factory()->create(['temporada_id' => $liga->id, 'categoria_id' => $catLiga->id, 'nombre' => 'Grupo A']);
        $grupoCopa = Grupo::factory()->create(['temporada_id' => $copa->id, 'categoria_id' => $catCopa->id, 'nombre' => 'Grupo A']);

        $halconesLiga = Equipo::create(['club_id' => Club::create(['nombre' => 'Club Halcones L'])->id, 'temporada_id' => $liga->id, 'grupo_id' => $grupoLiga->id, 'nombre' => 'Halcones Liga']);
        $tigresLiga = Equipo::create(['club_id' => Club::create(['nombre' => 'Club Tigres L'])->id, 'temporada_id' => $liga->id, 'grupo_id' => $grupoLiga->id, 'nombre' => 'Tigres Liga']);

        $halconesCopa = Equipo::create(['club_id' => Club::create(['nombre' => 'Club Halcones C'])->id, 'temporada_id' => $copa->id, 'grupo_id' => $grupoCopa->id, 'nombre' => 'Halcones Copa']);
        $tigresCopa = Equipo::create(['club_id' => Club::create(['nombre' => 'Club Tigres C'])->id, 'temporada_id' => $copa->id, 'grupo_id' => $grupoCopa->id, 'nombre' => 'Tigres Copa']);

        TablaPosicion::create(['grupo_id' => $grupoLiga->id, 'equipo_id' => $halconesLiga->id, 'posicion' => 1, 'pj' => 1, 'pg' => 1, 'pe' => 0, 'pp' => 0, 'gf' => 2, 'gc' => 0, 'dg' => 2, 'puntos' => 3]);
        TablaPosicion::create(['grupo_id' => $grupoCopa->id, 'equipo_id' => $halconesCopa->id, 'posicion' => 1, 'pj' => 1, 'pg' => 1, 'pe' => 0, 'pp' => 0, 'gf' => 3, 'gc' => 0, 'dg' => 3, 'puntos' => 3]);

        // Misma semana (lunes 2026-10-12): Copa el miércoles 2026-10-14 y Liga el sábado 2026-10-17
        $jLiga = Jornada::create(['grupo_id' => $grupoLiga->id, 'numero_jornada' => 1, 'fecha_inicio' => '2026-10-17', 'fecha_fin' => '2026-10-18', 'estado' => Jornada::ESTADO_PUBLICADA]);
        $jCopa = Jornada::create(['grupo_id' => $grupoCopa->id, 'numero_jornada' => 1, 'fecha_inicio' => '2026-10-14', 'fecha_fin' => '2026-10-14', 'estado' => Jornada::ESTADO_PUBLICADA]);

        Partido::create(['jornada_id' => $jLiga->id, 'equipo_local_id' => $halconesLiga->id, 'equipo_visitante_id' => $tigresLiga->id, 'fecha_partido' => '2026-10-17', 'hora_partido' => '10:00:00', 'estado' => 'programado']);
        Partido::create(['jornada_id' => $jCopa->id, 'equipo_local_id' => $halconesCopa->id, 'equipo_visitante_id' => $tigresCopa->id, 'fecha_partido' => '2026-10-14', 'hora_partido' => '10:00:00', 'estado' => 'programado']);

        // 1. Selector en /difusion diferencia claramente la Copa de la Liga
        $this->actingAs($admin)
            ->get(route('difusion.index', ['semana' => '2026-10-12', 'grupo' => $grupoCopa->id]))
            ->assertOk()
            ->assertSee('Torneo de Copa · Primera Fuerza Rev · Grupo A')
            ->assertSee('Primera Fuerza Rev · Grupo A');

        // 2. Nombre del archivo descargado en PDF de tabla incluye "torneo-de-copa" para Copa
        $pdfCopa = $this->actingAs($admin)->get(route('difusion.exportar', ['tabla', 'pdf', 'grupo' => $grupoCopa->id]));
        $pdfCopa->assertOk();
        $this->assertStringContainsString('tabla-torneo-de-copa-primera-fuerza-rev-grupo-a.pdf', (string) $pdfCopa->headers->get('Content-Disposition'));

        $pdfLiga = $this->actingAs($admin)->get(route('difusion.exportar', ['tabla', 'pdf', 'grupo' => $grupoLiga->id]));
        $pdfLiga->assertOk();
        $this->assertStringContainsString('tabla-primera-fuerza-rev-grupo-a.pdf', (string) $pdfLiga->headers->get('Content-Disposition'));

        // 3. Programación de la semana para prensa e imagen 1080px distingue Copa y Liga
        $docProg = app(DifusionService::class)->programacion(\Carbon\CarbonImmutable::parse('2026-10-12'));
        $this->assertCount(2, $docProg['secciones']);
        // Sección 0 = miércoles 14 (Copa), Sección 1 = sábado 17 (Liga)
        $this->assertSame('Torneo de Copa · Primera Fuerza Rev', $docProg['secciones'][0]['filas'][0][3]);
        $this->assertStringContainsString('Torneo de Copa', $docProg['secciones'][0]['imagen']['filas'][0][1]);
        $this->assertSame('Primera Fuerza Rev', $docProg['secciones'][1]['filas'][0][3]);
        $this->assertStringNotContainsString('Torneo de Copa', $docProg['secciones'][1]['imagen']['filas'][0][1]);
    }

    private function crearUsuarioConRol(string $rolSpatie, string $correo, ?string $rolColumna = null): User
    {
        $usuario = User::query()->create([
            'name' => "Usuario {$rolSpatie}",
            'email' => $correo,
            'password' => Hash::make('password123'),
            'password_hash' => Hash::make('password123'),
            'rol' => $rolColumna ?? $rolSpatie,
        ]);

        $usuario->assignRole($rolSpatie);

        return $usuario;
    }
}
