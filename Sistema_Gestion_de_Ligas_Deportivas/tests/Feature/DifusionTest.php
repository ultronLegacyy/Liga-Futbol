<?php

namespace Tests\Feature;

use App\Models\CatalogoArticulo;
use App\Models\Categoria;
use App\Models\ExpedienteDisciplinario;
use App\Models\Grupo;
use App\Models\Jornada;
use App\Models\Jugador;
use App\Models\Partido;
use App\Models\Sancion;
use App\Models\TablaPosicion;
use App\Models\Temporada;
use App\Models\User;
use App\Services\DifusionService;
use App\Services\ImagenDifusionService;
use App\Support\MenuPanel;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreaPartidoConCedula;
use Tests\TestCase;

/**
 * HU-068 (SCRUM-78, RF-16.1, RNF-11): exportar programación, tabla de posiciones y boletín de castigados en PDF
 * carta y en imágenes de 1080 px, con los mismos datos del portal público.
 */
class DifusionTest extends TestCase
{
    use CreaPartidoConCedula;
    use DatabaseTransactions;

    private Partido $partido;

    private Grupo $grupo;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-12 09:00:00', 'America/Mexico_City'));
        $this->seed(RoleAndPermissionSeeder::class);
        $this->partido = $this->partidoConArbitro();
        Jornada::query()->whereKey($this->partido->jornada_id)->update(['estado' => Jornada::ESTADO_PUBLICADA]);
        $this->grupo = $this->partido->jornada->grupo;
        foreach ([$this->partido->local, $this->partido->visitante] as $posicion => $equipo) {
            TablaPosicion::create([
                'grupo_id' => $this->grupo->id, 'equipo_id' => $equipo->id, 'posicion' => $posicion + 1,
                'pj' => 3, 'pg' => 2 - $posicion, 'pe' => 1, 'pp' => $posicion, 'gf' => 7 - $posicion, 'gc' => 2 + $posicion,
                'dg' => 5 - 2 * $posicion, 'puntos' => 7 - 3 * $posicion,
            ]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // Permisos (decisión del PO, 01/12/2026): Secretario, Presidente, Programador de Partidos y Administrador General
    // exportan; el Tesorero no (su parte de RF-16 son los documentos oficiales de HU-069) ni los roles de club
    public function test_solo_secretario_presidente_programador_y_administrador_exportan(): void
    {
        foreach (['Secretario', 'Presidente', 'Programador de Partidos', 'Administrador General'] as $rol) {
            $usuario = $this->usuario($rol);
            $this->actingAs($usuario)->get(route('difusion.index'))
                ->assertOk()
                ->assertSee('Programación de la semana')
                ->assertSee('Tabla de posiciones')
                ->assertSee('Boletín de castigados');
            $this->assertContains('Exportar para difusión', $this->opcionesDelMenu($usuario));
        }

        foreach (['Tesorero', 'Capturista', 'Delegado del Club', 'Jugador'] as $rol) {
            $usuario = $this->usuario($rol);
            $this->actingAs($usuario)->get(route('difusion.index'))->assertForbidden();
            $this->actingAs($usuario)->get(route('difusion.exportar', ['boletin', 'pdf']))->assertForbidden();
            $this->assertNotContains('Exportar para difusión', $this->opcionesDelMenu($usuario));
        }

        auth()->logout();
        $this->get(route('difusion.index'))->assertRedirect(route('login'));
    }

    // CA1 y CA2 (RNF-11): cada exportación da un PDF tamaño carta (612 × 792 pt)
    public function test_los_tres_documentos_salen_en_pdf_carta(): void
    {
        $secretario = $this->usuario('Secretario');

        foreach ([['programacion', ['semana' => '2026-11-12']], ['tabla', ['grupo' => $this->grupo->id]], ['boletin', []]] as [$tipo, $parametros]) {
            $respuesta = $this->actingAs($secretario)->get(route('difusion.exportar', [$tipo, 'pdf', ...$parametros]));

            $respuesta->assertOk();
            $this->assertSame('application/pdf', $respuesta->headers->get('Content-Type'));
            $contenido = (string) $respuesta->getContent();
            $this->assertStringStartsWith('%PDF', $contenido);
            $this->assertMatchesRegularExpression('/MediaBox \[0(\.0+)? 0(\.0+)? 612(\.0+)? 792(\.0+)?\]/', $contenido);
        }

        $this->actingAs($secretario)->get(route('difusion.exportar', ['programacion', 'pdf', 'semana' => '2026-11-12']))
            ->assertDownload('programacion-2026-11-09.pdf');
    }

    // CA1 y CA3: cada exportación da una imagen PNG de 1080 px de ancho
    public function test_los_tres_documentos_salen_en_imagen_de_1080_px(): void
    {
        $this->requiereGd();
        $secretario = $this->usuario('Secretario');

        foreach ([['programacion', ['semana' => '2026-11-12']], ['tabla', ['grupo' => $this->grupo->id]], ['boletin', []]] as [$tipo, $parametros]) {
            $respuesta = $this->actingAs($secretario)->get(route('difusion.exportar', [$tipo, 'imagen', ...$parametros]));

            $respuesta->assertOk();
            $this->assertSame('image/png', $respuesta->headers->get('Content-Type'));
            $medidas = getimagesizefromstring((string) $respuesta->getContent());
            $this->assertNotFalse($medidas);
            $this->assertSame([ImagenDifusionService::ANCHO, ImagenDifusionService::ALTO], [$medidas[0], $medidas[1]]);
            $this->assertSame(1080, $medidas[0]);
        }
    }

    // Lo exportado es lo del portal: solo jornadas publicadas, la tabla oficial y solo sanciones publicadas (RNF-31)
    public function test_el_contenido_es_el_mismo_del_portal_publico(): void
    {
        $difusion = app(DifusionService::class);
        $lunes = Carbon::parse('2026-11-09')->toImmutable();

        $programacion = $difusion->programacion($lunes);
        $this->assertSame('Del 9 de noviembre al 15 de noviembre de 2026', $programacion['subtitulo']);
        $this->assertStringContainsString($this->partido->local->nombre.' vs. '.$this->partido->visitante->nombre, json_encode($programacion, JSON_UNESCAPED_UNICODE) ?: '');

        Jornada::query()->whereKey($this->partido->jornada_id)->update(['estado' => Jornada::ESTADO_BORRADOR]);
        $this->assertSame([], $difusion->programacion($lunes)['secciones']);
        $this->assertSame('No hay partidos publicados esta semana.', $difusion->programacion($lunes)['vacio']);

        $tabla = $difusion->tabla($this->grupo);
        $this->assertSame(['1', $this->partido->local->nombre, '3', '2', '1', '0', '7', '2', '+5', '7'], $tabla['secciones'][0]['filas'][0]);
        $this->assertSame(['2', $this->partido->visitante->nombre, '3', '+3', '4'], $tabla['secciones'][0]['imagen']['filas'][1]);

        $publicado = $this->jugador();
        $sinPublicar = Jugador::query()->where('equipo_id', $this->partido->equipo_visitante_id)->where('estado_elegibilidad', 'Activo')->with('persona')->orderBy('id')->firstOrFail();
        $this->sancion($publicado, publicada: true);
        $this->sancion($sinPublicar, publicada: false);

        $boletin = json_encode($difusion->boletin(), JSON_UNESCAPED_UNICODE) ?: '';
        $this->assertStringContainsString(trim($publicado->persona->nombre.' '.$publicado->persona->apellidos), $boletin);
        $this->assertStringContainsString('2 partidos pendientes', $boletin);
        $this->assertStringNotContainsString(trim($sinPublicar->persona->nombre.' '.$sinPublicar->persona->apellidos), $boletin);
        // RNF-31: sin CURP ni datos personales
        if (filled($publicado->persona->curp)) {
            $this->assertStringNotContainsString((string) $publicado->persona->curp, $boletin);
        }
        $this->assertStringContainsString('1 persona suspendida', $boletin);
    }

    // Lo que no cabe en una imagen se reparte en varias de 1080 × 1350 («1 de 3») y cada una se descarga aparte
    public function test_un_documento_largo_se_reparte_en_varias_imagenes(): void
    {
        $this->requiereGd();
        $filas = array_map(fn (int $i): array => ['Persona '.$i, '2 partidos pendientes'], range(1, 40));
        $documento = [
            'tipo' => 'boletin', 'titulo' => 'Boletín de castigados', 'subtitulo' => '40 personas suspendidas', 'vacio' => '',
            'secciones' => [['titulo' => 'Equipo largo', 'columnas' => [['titulo' => 'Sancionado', 'ancho' => 44, 'negrita' => true], ['titulo' => 'Castigo', 'ancho' => 56]], 'filas' => $filas]],
        ];
        $imagenes = app(ImagenDifusionService::class);

        $paginas = $imagenes->paginas($documento);

        $this->assertGreaterThanOrEqual(3, count($paginas));
        $this->assertSame(40, array_sum(array_map(fn (array $pagina): int => array_sum(array_map(fn (array $bloque): int => count($bloque['filas']), $pagina)), $paginas)));
        $this->assertFalse($paginas[0][0]['continua']);
        $this->assertTrue($paginas[1][0]['continua']);
        foreach (array_keys($paginas) as $indice) {
            $medidas = getimagesizefromstring($imagenes->png($documento, $indice + 1));
            $this->assertNotFalse($medidas);
            $this->assertSame([1080, 1350], [$medidas[0], $medidas[1]]);
        }
    }

    // Un grupo de una temporada cerrada no se exporta, y una imagen que no existe da 404
    public function test_grupo_de_temporada_cerrada_o_imagen_inexistente_dan_404(): void
    {
        $secretario = $this->usuario('Secretario');
        $vieja = Temporada::factory()->cerrada()->create();
        $grupoViejo = Grupo::factory()->create(['categoria_id' => Categoria::factory()->create(['temporada_id' => $vieja->id])->id]);
        TablaPosicion::create(['grupo_id' => $grupoViejo->id, 'equipo_id' => $this->equipo($grupoViejo)->id, 'posicion' => 1, 'pj' => 1, 'pg' => 1, 'pe' => 0, 'pp' => 0, 'gf' => 1, 'gc' => 0, 'dg' => 1, 'puntos' => 3]);

        $this->actingAs($secretario)->get(route('difusion.exportar', ['tabla', 'pdf', 'grupo' => $grupoViejo->id]))->assertNotFound();
        // El boletín vacío es una sola imagen: la 2 (total + 1) ya no existe
        $this->actingAs($secretario)->get(route('difusion.exportar', ['boletin', 'imagen', 'pagina' => 1]))->assertOk();
        $this->actingAs($secretario)->get(route('difusion.exportar', ['boletin', 'imagen', 'pagina' => 2]))->assertNotFound();
        $this->actingAs($secretario)->get(route('difusion.exportar', ['boletin', 'imagen', 'pagina' => 0]))->assertNotFound();
        // ?grupo[]=… no se convierte en el grupo 1
        $this->actingAs($secretario)->get(route('difusion.exportar', ['tabla', 'pdf']).'?grupo[]='.$this->grupo->id)->assertNotFound();
        $this->actingAs($secretario)->get('/difusion/otra/pdf')->assertNotFound();
    }

    // Revisión del #123: un partido cancelado o suspendido sale marcado, con las etiquetas del portal, en el PDF y en la imagen
    public function test_un_partido_cancelado_o_suspendido_sale_marcado(): void
    {
        Partido::query()->whereKey($this->partido->id)->update(['estado' => 'cancelado']);
        $lunes = Carbon::parse('2026-11-09')->toImmutable();

        $documento = app(DifusionService::class)->programacion($lunes);
        $fila = $documento['secciones'][0]['filas'][0];
        $this->assertSame('Cancelado', end($fila));
        $this->assertStringContainsString("\nCancelado", $documento['secciones'][0]['imagen']['filas'][0][0]);

        $this->requiereGd();
        $imagenes = app(ImagenDifusionService::class);
        $imagenes->png($documento, 1);
        $this->assertContains('Cancelado', $imagenes->textosDibujados());
    }

    // Revisión del #123: los nombres de los equipos nunca se recortan en la imagen (programación y tabla)
    public function test_los_nombres_de_equipo_no_se_recortan_en_la_imagen(): void
    {
        $this->requiereGd();
        $local = 'Deportivo Morelia Titular';
        $visitante = 'Atletico Valladolid Mayor';
        $largo = 'Club Atlético Ixtlán de los Hervores y Anexas';
        $this->partido->local->update(['nombre' => $local]);
        $this->partido->visitante->update(['nombre' => $visitante]);
        $imagenes = app(ImagenDifusionService::class);
        $difusion = app(DifusionService::class);

        $imagenes->png($difusion->programacion(Carbon::parse('2026-11-09')->toImmutable()), 1);
        $this->assertContains($local, $imagenes->textosDibujados());
        $this->assertContains('vs. '.$visitante, $imagenes->textosDibujados());

        $this->partido->local->update(['nombre' => $largo]);
        $imagenes->png($difusion->tabla($this->grupo->fresh()), 1);
        $this->assertContains($largo, $imagenes->textosDibujados());
        $this->assertEmpty(array_filter($imagenes->textosDibujados(), fn (string $texto): bool => str_contains($texto, '…')));
    }

    private function requiereGd(): void
    {
        if (! ImagenDifusionService::disponible()) {
            $this->markTestSkipped('La extensión GD con FreeType no está disponible.');
        }
    }

    /** @return list<string> */
    private function opcionesDelMenu(User $usuario): array
    {
        return collect(MenuPanel::para($usuario))->flatMap(fn (array $area) => collect($area['opciones'])->pluck('texto'))->values()->all();
    }

    private function jugador(): Jugador
    {
        return Jugador::query()->where('equipo_id', $this->partido->equipo_local_id)->where('estado_elegibilidad', 'Activo')->with('persona')->orderBy('id')->firstOrFail();
    }

    private function sancion(Jugador $jugador, bool $publicada): Sancion
    {
        $tribunal = $this->usuario('Tribunal de Penas');
        $articulo = CatalogoArticulo::query()->firstOrCreate(['codigo' => 'ART-DIFUSION'], ['descripcion' => 'Conducta antideportiva', 'castigo_base_partidos' => 2]);
        $expediente = ExpedienteDisciplinario::create([
            'folio' => 'EXP-DIF-'.$jugador->id, 'partido_id' => $this->partido->id, 'articulo_id' => $articulo->id,
            'titulo' => 'Expediente', 'descripcion_hechos' => 'Hechos', 'origen' => 'cedula_arbitral',
            'estado' => ExpedienteDisciplinario::ESTADO_ABIERTO, 'fecha_apertura' => now(), 'generado_automaticamente' => true,
        ]);

        return Sancion::create([
            'expediente_id' => $expediente->id, 'persona_id' => $jugador->persona_id, 'articulo_id' => $articulo->id,
            'tipo_sancion' => Sancion::TIPO_PARTIDOS, 'descripcion_sancion' => 'Suspensión', 'partidos_suspendidos' => 2,
            'partidos_cumplidos' => 0, 'fecha_inicio' => '2026-11-10', 'estado' => Sancion::ESTADO_VIGENTE,
            'publicada_en_boletin' => $publicada,
            'validado_por_usuario_id' => $publicada ? $tribunal->id : null, 'fecha_validacion' => $publicada ? now() : null,
            'autorizado_por_usuario_id' => $publicada ? $tribunal->id : null, 'autorizado_por_cargo' => $publicada ? 'Tribunal de Penas' : null,
            'fecha_publicacion' => $publicada ? now() : null,
        ]);
    }
}
