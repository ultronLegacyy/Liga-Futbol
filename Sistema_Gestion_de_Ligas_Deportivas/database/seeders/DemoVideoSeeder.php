<?php

namespace Database\Seeders;

use App\Models\AcuerdoAsamblea;
use App\Models\AlineacionPartido;
use App\Models\Arbitro;
use App\Models\Asamblea;
use App\Models\AsistenciaAsamblea;
use App\Models\AudienciaDisciplinaria;
use App\Models\Cancha;
use App\Models\CargoFinanciero;
use App\Models\CatalogoArticulo;
use App\Models\Categoria;
use App\Models\CedulaArbitral;
use App\Models\Club;
use App\Models\ComunicadoAsamblea;
use App\Models\DirectivoClub;
use App\Models\DocumentoPersona;
use App\Models\Equipo;
use App\Models\EventoPartido;
use App\Models\ExpedienteArticulo;
use App\Models\ExpedienteDisciplinario;
use App\Models\ExpedienteEvidencia;
use App\Models\ExpedienteInvolucrado;
use App\Models\Grupo;
use App\Models\HistorialRecursoInconformidad;
use App\Models\Jornada;
use App\Models\Jugador;
use App\Models\LlaveLiguilla;
use App\Models\Pago;
use App\Models\Partido;
use App\Models\Persona;
use App\Models\RecursoInconformidad;
use App\Models\ReglaTemporada;
use App\Models\Sancion;
use App\Models\TablaPosicion;
use App\Models\Temporada;
use App\Models\User;
use App\Services\AvanceLiguillaService;
use App\Services\GestionJugadorService;
use App\Services\LiguillaService;
use App\Services\TablaPosicionesService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Liga grande para grabar el video del proyecto (sin historia; decisión de Daniel, 07/12): unos 130 equipos de 16
 * jugadores en 7 categorías de la temporada activa, más la temporada anterior cerrada con el mismo plantel.
 * - Primera Fuerza (2 grupos de 12) con la fase regular terminada: lista para generar en vivo la liguilla y la
 *   propuesta de ascenso y descenso.
 * - Las demás categorías a media temporada, con la jornada de esta semana publicada, árbitro y cancha asignados.
 * - Cédulas cerradas y validadas (goles y tarjetas), tablas, expedientes y sanciones publicadas, cargos y pagos de
 *   los clubes, asambleas con acuerdos y comunicados en el portal.
 * - Cada jugador con foto, CURP y comprobante (una misma imagen en blanco): sin ellos la regla de elegibilidad (HU-019)
 *   no deja que el árbitro lo alinee en la cédula.
 *
 * Uso en una base de demostración, después de DatabaseSeeder:
 *   php artisan migrate:fresh --seed && php artisan db:seed --class=DemoVideoSeeder
 * No se duplica: si ya existe la temporada anterior de la demostración, no hace nada.
 *
 * SOLO PARA BASES DE DEMOSTRACIÓN. Siembra sin eventos de modelo, así que estos registros no quedan en la auditoría,
 * y usa factories (fakerphp/faker, require-dev).
 */
class DemoVideoSeeder extends Seeder
{
    public const TEMPORADA_ANTERIOR = 'Temporada 2025-2026';

    private const NOMBRES = ['José', 'Luis', 'Juan', 'Miguel', 'Carlos', 'Jorge', 'Alejandro', 'Fernando', 'Ricardo', 'Eduardo', 'Daniel', 'Óscar', 'Raúl', 'Sergio', 'Héctor', 'Arturo', 'Rafael', 'Gael', 'Iván', 'Emiliano', 'Diego', 'Andrés', 'Roberto', 'Mauricio', 'Javier', 'Ángel', 'Martín', 'Pablo', 'Adrián', 'Omar', 'Hugo', 'Saúl', 'Rubén', 'Ernesto', 'Gustavo', 'Alonso', 'Santiago', 'Mateo', 'Leonardo', 'Uriel'];

    private const NOMBRES_FEMENIL = ['María', 'Guadalupe', 'Fernanda', 'Daniela', 'Andrea', 'Valeria', 'Ximena', 'Paola', 'Karla', 'Alejandra', 'Diana', 'Sofía', 'Mariana', 'Carolina', 'Jimena', 'Regina', 'Lucía', 'Itzel', 'Brenda', 'Montserrat', 'Natalia', 'Camila', 'Renata', 'Abigail', 'Elena', 'Fátima'];

    private const APELLIDOS = ['Ayala', 'Medina', 'Cázares', 'Ponce', 'Ruiz', 'Villa', 'Zavala', 'Guzmán', 'Pérez', 'Torres', 'Gaona', 'Calderón', 'Bautista', 'Sosa', 'Herrera', 'Rangel', 'Mora', 'Luna', 'García', 'Hernández', 'López', 'Martínez', 'González', 'Rodríguez', 'Sánchez', 'Ramírez', 'Cruz', 'Flores', 'Gómez', 'Morales', 'Vázquez', 'Reyes', 'Jiménez', 'Ortiz', 'Castillo', 'Chávez', 'Mendoza', 'Ríos', 'Pineda', 'Tapia', 'Esquivel', 'Durán', 'Aguilar', 'Silva', 'Navarro', 'Solís', 'Ochoa', 'Valdez'];

    private const PREFIJOS = ['Deportivo', 'Atlético', 'Real', 'Unión', 'Juventud', 'Sporting', 'Estrella', 'Racing', 'Inter', 'Leones'];

    private const LUGARES = ['Chapultepec', 'Félix Ireta', 'Vasco de Quiroga', 'Las Américas', 'Santa María', 'Tenencia Morelos', 'Prados Verdes', 'La Huerta', 'Ventura Puente', 'Infonavit', 'Santiaguito', 'Torreón Nuevo', 'Mil Cumbres', 'Villa Universidad', 'El Realito', 'Ciudad Jardín', 'Obrera', 'Industrial', 'Guadalupe', 'San Juanito', 'Tres Puentes', 'Eréndira', 'Jesús del Monte', 'Capula', 'Tarímbaro', 'Charo', 'Quiroga', 'Pátzcuaro', 'Cuitzeo', 'Indaparapeo'];

    private const COLORES = ['Rojo y Amarillo', 'Azul y Blanco', 'Verde y Negro', 'Naranja y Negro', 'Guinda y Oro', 'Blanco y Rojo', 'Azul Marino', 'Morado y Blanco', 'Negro y Dorado', 'Celeste y Blanco'];

    private const CANCHAS = ['Unidad Deportiva Morelos · Cancha 1', 'Unidad Deportiva Morelos · Cancha 2', 'Unidad Deportiva Morelos · Cancha 3', 'Campo Venustiano Carranza', 'Campo Tenencia Morelos', 'Deportiva Bicentenario · Cancha A', 'Deportiva Bicentenario · Cancha B', 'Campo Infonavit La Colina', 'Campo Santiaguito', 'Estadio Municipal Ocampo'];

    private const ARBITROS = [['Ramón', 'Esquivel Durán'], ['Gerardo', 'Tapia León'], ['Silvia', 'Contreras Ávila'], ['Arturo', 'Mendoza Ríos'], ['Julio César', 'Vega Ochoa'], ['Patricia', 'Solís Navarro'], ['Hugo', 'Pineda Rangel'], ['Marco Antonio', 'Reyes Luna'], ['Alfredo', 'Calderón Ruiz'], ['Verónica', 'Aguilar Mora'], ['Ignacio', 'Herrera Sosa'], ['Leticia', 'Ramírez Cruz'], ['Felipe', 'Gaona Villa'], ['Rodrigo', 'Zavala Ponce'], ['Benjamín', 'Medina Torres'], ['Claudia', 'Flores Bautista'], ['Esteban', 'Guzmán Ayala'], ['Noé', 'Ortiz Silva']];

    private const HORAS = ['08:00:00', '10:00:00', '12:00:00', '14:00:00', '16:00:00', '18:00:00'];

    /**
     * Categorías de la temporada activa: [nombre, rama, grupos, equipos por grupo, jornadas jugadas (null = todas),
     * día (6 sábado, 7 domingo), nacidos desde, nacidos hasta, edad mínima, años de nacimiento].
     */
    private const CATEGORIAS = [
        ['Primera Fuerza', 'Libre', 2, 12, null, 6, null, null, 18, [1990, 2006]],
        ['Segunda Fuerza', 'Libre', 2, 12, 7, 6, null, null, 18, [1992, 2007]],
        ['Tercera Fuerza', 'Libre', 2, 12, 7, 7, null, null, 18, [1994, 2007]],
        ['Femenil Libre', 'Femenil', 1, 12, 7, 6, null, null, 16, [1995, 2009]],
        ['Veteranos +35', 'Veteranos', 2, 10, 5, 7, null, null, 35, [1972, 1990]],
        ['Juvenil A', 'Libre', 1, 10, 5, 7, 2009, 2010, null, [2009, 2010]],
        ['Infantil Sub-13', 'Infantil', 1, 10, 5, 7, 2013, 2014, null, [2013, 2014]],
    ];

    private const JUGADORES_POR_EQUIPO = 16;

    private const DOCUMENTOS = ['Foto', 'CURP', 'Comprobante'];

    // Imagen en blanco de 1 px que comparten todos los documentos de la demostración
    private const RUTA_DOCUMENTO = 'demostracion/documento.png';

    private const PNG_DOCUMENTO = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8/5+hHgAHggJ/PchI7wAAAABJRU5ErkJggg==';

    private int $consecutivo = 0;

    /** @var array<string, int> partidos por fecha, para repartir canchas, horas y árbitros sin choques */
    private array $ocupados = [];

    /** @var list<Cancha> */
    private array $canchas = [];

    /** @var list<Arbitro> */
    private array $arbitros = [];

    /** @var list<array{jugador: Jugador, partido: Partido, cedula: CedulaArbitral}> */
    private array $rojas = [];

    /** @var list<string> nombres de los expulsados, para que el boletín no parezca castigar dos veces a la misma persona */
    private array $nombresExpulsados = [];

    private ?string $firmaPng = null;

    private ?User $admin = null;

    private ?User $arbitroUsuario = null;

    public function run(): void
    {
        if (Temporada::where('nombre', self::TEMPORADA_ANTERIOR)->exists()) {
            $this->command?->info('La demostración ya está cargada; no se hace nada.');

            return;
        }

        // Resultados siempre iguales para que las capturas del video coincidan
        mt_srand(2026);
        fake()->seed(2026);

        Model::unguarded(fn () => Model::withoutEvents(fn () => DB::transaction(fn () => $this->sembrar())));
    }

    private function sembrar(): void
    {
        $hoy = CarbonImmutable::parse(GestionJugadorService::hoy());
        $lunes = $hoy->startOfWeek(CarbonImmutable::MONDAY);
        $this->admin = $this->usuario('admin@ligafutbol.com') ?? User::query()->orderBy('id')->first();
        $this->arbitroUsuario = $this->usuario('arbitro@ligafutbol.com');
        Storage::disk('private')->put(self::RUTA_DOCUMENTO, (string) base64_decode(self::PNG_DOCUMENTO, true));

        $temporada = Temporada::query()->where('estado', 'activa')->orderBy('id')->first()
            ?? Temporada::factory()->activa()->create(['nombre' => 'Temporada 2026-2027', 'fecha_inicio' => '2026-10-12', 'fecha_fin' => '2027-06-30']);
        $this->reglas($temporada, 'Reglas de la temporada con ascenso y descenso para la demostración');

        $this->canchas = collect(self::CANCHAS)->map(fn (string $nombre): Cancha => Cancha::query()->firstOrCreate(
            ['nombre' => $nombre],
            ['direccion_ubicacion' => 'Morelia, Michoacán', 'capacidad_partidos_consecutivos' => 6, 'estado' => 'Disponible'],
        ))->all();
        $this->arbitros = $this->arbitros();
        $clubes = $this->clubes(72);

        // Cada club juega en una sola fuerza (Primera, Segunda o Tercera) y además en las ramas que le toquen
        $libres = ['Primera Fuerza' => array_slice($clubes, 0, 24), 'Segunda Fuerza' => array_slice($clubes, 24, 24), 'Tercera Fuerza' => array_slice($clubes, 48, 24)];
        $equiposActuales = [];
        $grupos = [];
        $liguillaEnCurso = null;
        $liguillaEnVivo = null;

        foreach (self::CATEGORIAS as $indice => [$nombre, $rama, $numGrupos, $porGrupo, $jugadas, $dia, $desde, $hasta, $edadMin, $anios]) {
            $categoria = Categoria::query()->firstOrCreate(
                ['temporada_id' => $temporada->id, 'nombre' => $nombre],
                ['rama' => $rama, 'anio_nacimiento_desde' => $desde, 'anio_nacimiento_hasta' => $hasta, 'edad_min' => $edadMin, 'edad_max' => null, 'jerarquia_salto' => $indice + 2],
            );
            // Fuera de las fuerzas, el Club Deportivo Morelia («Mi club») siempre tiene equipo
            $clubesCategoria = $libres[$nombre] ?? array_slice([$clubes[0], ...array_slice($clubes, 1 + ($indice * 7) % 40)], 0, $numGrupos * $porGrupo);
            $femenil = $rama === 'Femenil';

            for ($g = 0; $g < $numGrupos; $g++) {
                $grupo = Grupo::query()->firstOrCreate(
                    ['categoria_id' => $categoria->id, 'nombre' => 'Grupo '.chr(65 + $g)],
                    ['temporada_id' => $temporada->id],
                );
                $grupo->forceFill([
                    'formato_competencia' => 'todos_contra_todos',
                    'criterios_clasificacion' => ['clasifican_liguilla' => $porGrupo >= 12 ? 8 : 4, 'clasifican_consolacion' => 4],
                ])->save();
                $grupos[] = $grupo;

                $equipos = [];
                foreach (array_slice($clubesCategoria, $g * $porGrupo, $porGrupo) as $club) {
                    $equipo = $this->equipo($temporada, $grupo, $club, $this->nombreEquipo($club, $nombre), $femenil, $anios);
                    $equipos[] = $equipo;
                    $equiposActuales[$nombre][$club->id] = $equipo;
                }

                // El Grupo B de Primera Fuerza (la primera categoría) terminó dos semanas antes: su liguilla va en la final (abajo)
                $enCurso = $indice === 0 && $g === 1;
                $this->calendario($grupo, $equipos, $jugadas, $enCurso ? $lunes->subWeeks(2) : $lunes, $dia);
                if ($enCurso) {
                    $liguillaEnCurso = $grupo;
                } elseif ($indice === 0) {
                    $liguillaEnVivo = $grupo;
                }
            }
        }

        foreach ($grupos as $grupo) {
            app(TablaPosicionesService::class)->recalcular($grupo);
        }

        // Liguilla en curso: cuartos y semifinales jugados, la final confirmada para este sábado. El Grupo A queda sin
        // generar para hacerlo en vivo
        // El Grupo A se genera en vivo: sin empates que lo impidan
        if ($liguillaEnVivo !== null) {
            $this->desempatar($liguillaEnVivo);
        }
        if ($liguillaEnCurso !== null) {
            $this->liguilla($liguillaEnCurso, 2, $lunes->subDays(9));
        }

        $this->disciplina($lunes);
        $this->finanzas($temporada, $equiposActuales, $lunes);
        $this->asambleas($temporada, $clubes, $hoy);
        $this->temporadaAnterior($equiposActuales);
        $this->rolesPersona([$temporada->id, (int) Temporada::query()->where('nombre', self::TEMPORADA_ANTERIOR)->value('id')]);
    }

    /**
     * Los roles por temporada que guarda el registro normal (RegistroJugadorService): Tesorería busca ahí a quién cobrar.
     *
     * @param  list<int>  $temporadas
     */
    private function rolesPersona(array $temporadas): void
    {
        $ahora = now();
        $filas = DB::table('jugadores_equipos')->join('equipos', 'equipos.id', '=', 'jugadores_equipos.equipo_id')
            ->whereIn('equipos.temporada_id', $temporadas)->distinct()->get(['jugadores_equipos.persona_id', 'equipos.temporada_id'])
            ->map(fn (object $fila): array => ['persona_id' => $fila->persona_id, 'rol' => 'jugador', 'temporada_id' => $fila->temporada_id])
            ->all();
        foreach ($this->arbitros as $arbitro) {
            foreach ($temporadas as $temporadaId) {
                $filas[] = ['persona_id' => $arbitro->persona_id, 'rol' => 'arbitro', 'temporada_id' => $temporadaId];
            }
        }

        foreach (array_chunk($filas, 500) as $lote) {
            DB::table('persona_roles')->insertOrIgnore(array_map(fn (array $fila): array => $fila + ['created_at' => $ahora, 'updated_at' => $ahora], $lote));
        }
    }

    private function usuario(string $correo): ?User
    {
        return User::query()->where('email', $correo)->first();
    }

    private function reglas(Temporada $temporada, string $motivo): void
    {
        ReglaTemporada::create([
            'temporada_id' => $temporada->id,
            'version' => (int) ReglaTemporada::query()->where('temporada_id', $temporada->id)->max('version') + 1,
            // Las cinco categorías que exige el formulario de reglas; las cuotas son las que cobra finanzas()
            'reglas' => [
                'cuotas' => ['inscripcion' => 3500, 'arbitraje' => 450, 'credencial_por_jugador' => 60],
                'fechas_limite' => [
                    'inscripcion' => CarbonImmutable::parse($temporada->fecha_inicio)->addDays(14)->toDateString(),
                    'registro_de_jugadores' => CarbonImmutable::parse($temporada->fecha_inicio)->addDays(21)->toDateString(),
                ],
                'clasificacion' => ['puntos_victoria' => 3, 'puntos_empate' => 1, 'puntos_derrota' => 0],
                'desempates' => ['diferencia_goles', 'goles_favor'],
                'ascenso_descenso' => ['equipos_ascienden' => 2, 'equipos_descienden' => 2],
            ],
            'usuario_id' => $this->admin?->id,
            'motivo' => $motivo,
        ]);
    }

    /**
     * Árbitros del colegio; el primero es la persona del usuario árbitro de prueba, para que vea sus partidos.
     *
     * @return list<Arbitro>
     */
    private function arbitros(): array
    {
        $arbitros = [];
        foreach (self::ARBITROS as $indice => [$nombre, $apellidos]) {
            $personaId = $indice === 0 && $this->arbitroUsuario?->persona_id !== null
                ? $this->arbitroUsuario->persona_id
                : Persona::factory()->create(['nombre' => $nombre, 'apellidos' => $apellidos, 'fecha_nacimiento' => (1975 + $indice).'-03-15'])->id;

            $arbitros[] = Arbitro::query()->firstOrCreate(['persona_id' => $personaId], ['colegio_pertenencia' => 'Colegio de Árbitros de Morelia', 'tarifa_por_partido' => 450, 'estado' => 'Activo']);

            if ($indice === 0 && $this->arbitroUsuario !== null && $this->arbitroUsuario->persona_id === null) {
                $this->arbitroUsuario->forceFill(['persona_id' => $personaId])->save();
            }
        }

        return $arbitros;
    }

    /**
     * Los clubes que ya existen (Club Deportivo Morelia primero, por «Mi club») y nuevos hasta completar.
     *
     * @return list<Club>
     */
    private function clubes(int $total): array
    {
        $clubes = Club::query()->orderByRaw("nombre = 'Club Deportivo Morelia' desc")->orderBy('id')->get()->all();
        $usados = array_map(fn (Club $club): string => $club->nombre, $clubes);

        for ($i = 0; count($clubes) < $total; $i++) {
            // 11 y 30 son coprimos: salen 300 nombres distintos antes de repetir
            $nombre = self::PREFIJOS[$i % 10].' '.self::LUGARES[(11 * intdiv($i, 10) + 7 * ($i % 10)) % 30];
            if (in_array($nombre, $usados, true)) {
                continue;
            }
            $usados[] = $nombre;

            $club = Club::create([
                'nombre' => $nombre,
                'colores' => self::COLORES[$i % count(self::COLORES)],
                'fecha_afiliacion' => (1995 + $i % 30).'-0'.(1 + $i % 9).'-15',
                'estado' => 'activo',
            ]);
            DirectivoClub::create(['club_id' => $club->id, 'nombre' => $this->nombrePersona(false), 'cargo' => 'Presidente de Club']);
            DirectivoClub::create(['club_id' => $club->id, 'nombre' => $this->nombrePersona(false), 'cargo' => 'Delegado Deportivo']);
            $clubes[] = $club;
        }

        return $clubes;
    }

    private function nombreEquipo(Club $club, string $categoria): string
    {
        $sufijo = match ($categoria) {
            'Femenil Libre' => ' Femenil',
            'Veteranos +35' => ' Veteranos',
            'Juvenil A' => ' Juvenil',
            'Infantil Sub-13' => ' Sub-13',
            default => '',
        };

        return preg_replace('/^Club /', '', $club->nombre).$sufijo;
    }

    private function nombrePersona(bool $femenil): string
    {
        $this->consecutivo++;
        $nombres = $femenil ? self::NOMBRES_FEMENIL : self::NOMBRES;

        return $nombres[($this->consecutivo * 7) % count($nombres)].' '.$this->apellidos();
    }

    private function apellidos(): string
    {
        return self::APELLIDOS[($this->consecutivo * 5) % count(self::APELLIDOS)].' '.self::APELLIDOS[($this->consecutivo * 11 + 3) % count(self::APELLIDOS)];
    }

    /**
     * @param  array{0: int, 1: int}  $anios
     */
    private function equipo(Temporada $temporada, Grupo $grupo, Club $club, string $nombre, bool $femenil, array $anios): Equipo
    {
        $equipo = Equipo::create(['club_id' => $club->id, 'temporada_id' => $temporada->id, 'grupo_id' => $grupo->id, 'nombre' => $nombre]);
        $nombres = $femenil ? self::NOMBRES_FEMENIL : self::NOMBRES;
        $documentos = [];
        $ahora = now();

        for ($dorsal = 1; $dorsal <= self::JUGADORES_POR_EQUIPO; $dorsal++) {
            $this->consecutivo++;
            $persona = Persona::factory()->create([
                'nombre' => $nombres[($this->consecutivo * 7) % count($nombres)],
                'apellidos' => $this->apellidos(),
                'fecha_nacimiento' => sprintf('%d-%02d-%02d', mt_rand($anios[0], $anios[1]), mt_rand(1, 12), mt_rand(1, 28)),
            ]);
            Jugador::create(['persona_id' => $persona->id, 'equipo_id' => $equipo->id, 'dorsal' => $dorsal, 'estado_elegibilidad' => 'Activo']);
            foreach (self::DOCUMENTOS as $tipo) {
                $documentos[] = ['persona_id' => $persona->id, 'tipo' => $tipo, 'ruta_storage' => self::RUTA_DOCUMENTO, 'disco' => 'private', 'mime_type' => 'image/png', 'tamano_bytes' => strlen((string) base64_decode(self::PNG_DOCUMENTO, true)), 'created_at' => $ahora, 'updated_at' => $ahora];
            }
        }
        DocumentoPersona::insert($documentos);

        return $equipo;
    }

    /**
     * Todos contra todos por el método del círculo (número par de equipos).
     *
     * @param  list<Equipo>  $equipos
     * @return list<list<array{0: Equipo, 1: Equipo}>>
     */
    private function rondas(array $equipos): array
    {
        $n = count($equipos);
        $fijo = array_shift($equipos);
        $rondas = [];

        for ($ronda = 0; $ronda < $n - 1; $ronda++) {
            $todos = [$fijo, ...array_slice($equipos, $ronda), ...array_slice($equipos, 0, $ronda)];
            $partidos = [];
            for ($i = 0; $i < $n / 2; $i++) {
                $par = [$todos[$i], $todos[$n - 1 - $i]];
                $partidos[] = ($ronda + $i) % 2 === 0 ? $par : [$par[1], $par[0]];
            }
            $rondas[] = $partidos;
        }

        return $rondas;
    }

    /**
     * Jornadas del grupo. Con $jugadas null el rol completo ya se jugó (cada 4 días hasta el fin de semana pasado);
     * si no, una jornada por semana hasta la de esta semana, que queda publicada y sin jugar.
     *
     * @param  list<Equipo>  $equipos
     */
    private function calendario(Grupo $grupo, array $equipos, ?int $jugadas, CarbonImmutable $lunes, int $dia): void
    {
        $rondas = $this->rondas($equipos);
        $total = $jugadas === null ? count($rondas) : $jugadas + 1;

        for ($numero = 1; $numero <= $total; $numero++) {
            $jugada = $jugadas === null || $numero <= $jugadas;
            $fecha = $jugadas === null
                ? $lunes->subDays(2 + 4 * (count($rondas) - $numero))
                : $lunes->addDays($dia - 1)->subWeeks($total - $numero);

            $jornada = Jornada::create([
                'grupo_id' => $grupo->id,
                'numero_jornada' => $numero,
                'fecha_inicio' => $fecha->toDateString(),
                'fecha_fin' => $fecha->toDateString(),
                'estado' => Jornada::ESTADO_PUBLICADA,
                'generada_automaticamente' => true,
                'aprobado_por_id' => $this->admin?->id,
                'fecha_aprobacion' => $fecha->subDays(5),
                'fecha_publicacion' => $fecha->subDays(4),
            ]);

            foreach ($rondas[$numero - 1] as [$local, $visitante]) {
                $espacio = $this->ocupados[$fecha->toDateString()] = ($this->ocupados[$fecha->toDateString()] ?? -1) + 1;
                $partido = Partido::create([
                    'jornada_id' => $jornada->id,
                    'equipo_local_id' => $local->id,
                    'equipo_visitante_id' => $visitante->id,
                    'cancha_id' => $this->canchas[$espacio % count($this->canchas)]->id,
                    'arbitro_id' => $this->arbitros[$espacio % count($this->arbitros)]->id,
                    'fecha_partido' => $fecha->toDateString(),
                    'hora_partido' => self::HORAS[intdiv($espacio, count($this->canchas)) % count(self::HORAS)],
                    'estado' => $jugada ? Partido::ESTADO_FINALIZADO : Partido::ESTADO_CONFIRMADO,
                    'generado_automaticamente' => true,
                    'programado_automaticamente' => true,
                ]);

                if ($jugada) {
                    $this->resultado($partido, $local, $visitante);
                }
            }
        }
    }

    // Cédula cerrada y validada con goles y tarjetas; las rojas se guardan para disciplina
    private function resultado(Partido $partido, Equipo $local, Equipo $visitante): void
    {
        $goles = [$this->goles(), $this->goles()];
        $dia = CarbonImmutable::parse($partido->fecha_partido);
        $cedula = CedulaArbitral::create([
            'partido_id' => $partido->id,
            'estado' => CedulaArbitral::CERRADA,
            'origen' => CedulaArbitral::ORIGEN_CAMPO,
            'goles_local' => $goles[0],
            'goles_visitante' => $goles[1],
            'informe_arbitral' => mt_rand(1, 6) === 1 ? 'Retraso de 15 minutos por llegada tardía del equipo visitante.' : 'Partido sin incidentes mayores.',
            'cerrada_en' => $dia->setTime(15, 0),
            'validada_por_id' => $this->admin?->id,
            'validada_en' => $dia->addDays(2)->setTime(10, 0),
        ]);

        $eventos = [];
        $alineaciones = [];
        $ahora = now();
        foreach ([[$local, $goles[0]], [$visitante, $goles[1]]] as [$equipo, $total]) {
            $dorsales = Jugador::query()->where('equipo_id', $equipo->id)->orderBy('dorsal')->pluck('dorsal', 'id')->all();
            $plantilla = array_keys($dorsales);
            $ultimo = count($plantilla) - 1;
            $amonestados = [];

            // Asiste toda la plantilla; el dorsal más bajo es el capitán que firma la cédula
            foreach ($plantilla as $orden => $jugadorId) {
                $alineaciones[] = [
                    'cedula_id' => $cedula->id, 'jugador_id' => $jugadorId, 'equipo_id' => $equipo->id, 'asistio' => true,
                    'numero_camiseta' => $dorsales[$jugadorId], 'es_capitan' => $orden === 0, 'created_at' => $ahora, 'updated_at' => $ahora,
                ];
            }

            for ($gol = 0; $gol < $total; $gol++) {
                // Los delanteros (dorsales 9 a 11) anotan más, para que el goleo tenga líderes
                $anotador = mt_rand(1, 10) <= 6 ? $plantilla[mt_rand(8, 10)] : $plantilla[mt_rand(1, $ultimo)];
                $eventos[] = ['jugador_id' => $anotador, 'tipo' => 'Gol', 'minuto' => mt_rand(3, 88)];
            }
            for ($tarjeta = 0, $amarillas = mt_rand(0, 3); $tarjeta < $amarillas; $tarjeta++) {
                $amonestado = $plantilla[mt_rand(1, $ultimo)];
                $minuto = mt_rand(10, 85);
                // Una segunda amarilla sería expulsión: al repetido no se le anota otra
                if (! in_array($amonestado, $amonestados, true)) {
                    $amonestados[] = $amonestado;
                    $eventos[] = ['jugador_id' => $amonestado, 'tipo' => 'Amarilla', 'minuto' => $minuto];
                }
            }
            if (mt_rand(1, 10) === 1) {
                $expulsado = Jugador::query()->with('persona:id,nombre,apellidos')->findOrFail($plantilla[mt_rand(1, 7)]);
                $minuto = mt_rand(30, 89);
                $nombre = $expulsado->persona->nombre.' '.$expulsado->persona->apellidos;
                if (! in_array($nombre, $this->nombresExpulsados, true)) {
                    $this->nombresExpulsados[] = $nombre;
                    $eventos[] = ['jugador_id' => $expulsado->id, 'tipo' => 'Roja', 'minuto' => $minuto];
                    $this->rojas[] = ['jugador' => $expulsado, 'partido' => $partido, 'cedula' => $cedula];
                }
            }
        }

        EventoPartido::insert(array_map(fn (array $evento): array => $evento + ['cedula_id' => $cedula->id, 'created_at' => $ahora, 'updated_at' => $ahora], $eventos));
        AlineacionPartido::insert($alineaciones);
        $this->firmar($cedula);
    }

    // Firmas de los dos capitanes en el disco donde las guarda la cédula (HU-075); sin archivo, no cuentan
    private function firmar(CedulaArbitral $cedula): void
    {
        $this->firmaPng ??= $this->dibujarFirma();
        $rutas = [];
        foreach (['local', 'visitante'] as $lado) {
            $rutas['firma_capitan_'.$lado] = 'cedulas/'.$cedula->id.'/firma-'.$lado.'.png';
            Storage::disk('local')->put($rutas['firma_capitan_'.$lado], $this->firmaPng);
        }
        $cedula->forceFill($rutas)->save();
    }

    private function dibujarFirma(): string
    {
        $imagen = imagecreatetruecolor(320, 110);
        imagefill($imagen, 0, 0, (int) imagecolorallocate($imagen, 255, 255, 255));
        $tinta = (int) imagecolorallocate($imagen, 20, 40, 110);
        imagesetthickness($imagen, 3);
        $puntos = [[20, 70], [45, 30], [60, 80], [85, 35], [100, 75], [130, 40], [150, 70], [185, 45], [210, 72], [250, 50], [300, 60]];
        for ($i = 1; $i < count($puntos); $i++) {
            imageline($imagen, $puntos[$i - 1][0], $puntos[$i - 1][1], $puntos[$i][0], $puntos[$i][1], $tinta);
        }
        ob_start();
        imagepng($imagen);

        return (string) ob_get_clean();
    }

    /**
     * Liguilla con los servicios del sistema (HU-055, HU-056): genera las llaves y juega $jugadas rondas, una por sábado
     * desde $primera, con cédula cerrada y la llave resuelta. Si queda otra ronda, la deja confirmada para el sábado que sigue.
     */
    private function liguilla(Grupo $grupo, int $jugadas, CarbonImmutable $primera): void
    {
        if ($this->admin === null) {
            return;
        }

        $liguillas = app(LiguillaService::class);
        $avance = app(AvanceLiguillaService::class);
        $this->desempatar($grupo);
        $liguillas->generar($grupo, $this->admin);
        // «Generadas el …» muestra la semana del cierre de la fase regular, no el día que se siembra
        LlaveLiguilla::query()->where('grupo_id', $grupo->id)->update(['created_at' => $primera->subDays(3)->setTime(18, 0)]);

        for ($ronda = 0; $avance->proximaRonda($liguillas->llaves($grupo))['ronda'] !== null; $ronda++) {
            $fecha = $primera->addWeeks($ronda);
            $jugada = $ronda < $jugadas;
            $avance->crearRonda($grupo, $fecha->toDateString(), $fecha->toDateString(), $this->admin);
            Jornada::query()->where('grupo_id', $grupo->id)->whereNotNull('fase_id')->orderByDesc('numero_jornada')->firstOrFail()
                ->forceFill(['estado' => Jornada::ESTADO_PUBLICADA, 'aprobado_por_id' => $this->admin->id, 'fecha_aprobacion' => $fecha->subDays(3), 'fecha_publicacion' => $fecha->subDays(2)])->save();

            $partidos = Partido::query()->where('estado', Partido::ESTADO_BORRADOR)
                ->whereIn('id', LlaveLiguilla::query()->where('grupo_id', $grupo->id)->whereNotNull('partido_id')->select('partido_id'))
                ->with(['local', 'visitante'])->orderBy('id')->get();

            foreach ($partidos as $partido) {
                $espacio = $this->ocupados[$fecha->toDateString()] = ($this->ocupados[$fecha->toDateString()] ?? -1) + 1;
                $partido->forceFill([
                    'cancha_id' => $this->canchas[$espacio % count($this->canchas)]->id,
                    'arbitro_id' => $this->arbitros[$espacio % count($this->arbitros)]->id,
                    'fecha_partido' => $fecha->toDateString(),
                    'hora_partido' => self::HORAS[intdiv($espacio, count($this->canchas)) % count(self::HORAS)],
                    'estado' => $jugada ? Partido::ESTADO_FINALIZADO : Partido::ESTADO_CONFIRMADO,
                ])->save();

                if ($jugada) {
                    $this->resultado($partido, $partido->local, $partido->visitante);
                    $avance->resolverLlave($partido->cedula()->firstOrFail());
                }
            }

            if (! $jugada) {
                return;
            }
        }
    }

    /**
     * La liguilla no se genera con empates que los criterios no resuelven (#100). Con resultados al azar pasa, así que
     * al primer empatado se le suma un gol, con su evento, en un partido que ya había ganado: no cambian sus puntos.
     */
    private function desempatar(Grupo $grupo): void
    {
        for ($intento = 0; $intento < 30; $intento++) {
            app(TablaPosicionesService::class)->recalcular($grupo);
            if (app(LiguillaService::class)->revisar($grupo)['problemas'] === []) {
                return;
            }

            $filas = TablaPosicion::query()->where('grupo_id', $grupo->id)->orderBy('posicion')->orderBy('id')->get();
            $empatado = $filas->first(fn (TablaPosicion $fila): bool => $filas->where('posicion', $fila->posicion)->count() > 1);
            if ($empatado === null) {
                return;
            }

            $equipoId = (int) $empatado->equipo_id;
            $ganado = Partido::query()->whereHas('jornada', fn ($jornada) => $jornada->where('grupo_id', $grupo->id)->whereNull('fase_id'))
                ->where(fn ($partido) => $partido->where('equipo_local_id', $equipoId)->orWhere('equipo_visitante_id', $equipoId))
                ->with('cedula')->orderByDesc('id')->get()
                ->first(function (Partido $partido) use ($equipoId): bool {
                    $cedula = $partido->cedula;
                    $esLocal = $partido->equipo_local_id === $equipoId;

                    return $cedula !== null && ($esLocal ? $cedula->goles_local > $cedula->goles_visitante : $cedula->goles_visitante > $cedula->goles_local);
                });
            if ($ganado === null || $ganado->cedula === null) {
                return;
            }

            $lado = $ganado->equipo_local_id === $equipoId ? 'goles_local' : 'goles_visitante';
            $ganado->cedula->forceFill([$lado => $ganado->cedula->{$lado} + 1])->save();
            $anotador = Jugador::query()->where('equipo_id', $equipoId)->orderBy('dorsal')->skip(9)->value('id');
            EventoPartido::query()->create(['cedula_id' => $ganado->cedula->id, 'jugador_id' => $anotador, 'tipo' => 'Gol', 'minuto' => 90]);
        }
    }

    private function goles(): int
    {
        return [0, 0, 1, 1, 1, 2, 2, 2, 3, 3, 4][mt_rand(0, 10)];
    }

    /**
     * Expulsiones como las deja la cédula al cerrarse (HU-044): expediente con el expulsado, los dos clubes y la tarjeta como evidencia.
     * Las de la última semana quedan abiertas y sin tipificar, para que el Tribunal impute el artículo y resuelva en vivo;
     * las de hace dos semanas, sancionadas y validadas pero pendientes de publicar; las anteriores, con audiencia y publicadas.
     */
    private function disciplina(CarbonImmutable $lunes): void
    {
        $tribunal = $this->usuario('tribunal@ligafutbol.com') ?? $this->admin;
        (new CatalogoSancionesArticulosSeeder())->run();
        $motivos = ['ART-12' => 'juego brusco grave', 'ART-15' => 'insultos al árbitro', 'ART-08' => 'conducta antideportiva'];
        $articulos = CatalogoArticulo::query()->whereIn('codigo', array_keys($motivos))->get()->keyBy('codigo');
        $resueltos = [];
        $pendientesDePublicar = 0;

        foreach ($this->rojas as $indice => ['jugador' => $jugador, 'partido' => $partido, 'cedula' => $cedula]) {
            $fecha = CarbonImmutable::parse($partido->fecha_partido);
            $codigo = array_keys($motivos)[$indice % count($motivos)];
            $articulo = $articulos[$codigo];
            $abierto = $fecha->greaterThanOrEqualTo($lunes->subDays(7));
            $evento = EventoPartido::query()->where('cedula_id', $cedula->id)->where('jugador_id', $jugador->id)->where('tipo', 'Roja')->firstOrFail();
            $nombre = $jugador->persona->nombre.' '.$jugador->persona->apellidos;
            $equipo = $jugador->equipo_id === $partido->equipo_local_id ? $partido->local : $partido->visitante;
            $hechos = "Tarjeta Roja directa al jugador {$nombre} ({$equipo?->nombre}) al minuto {$evento->minuto}";

            $expediente = ExpedienteDisciplinario::create([
                'folio' => 'EXP-'.$fecha->format('Y').'-'.str_pad((string) ($indice + 1), 4, '0', STR_PAD_LEFT),
                'partido_id' => $partido->id,
                'cedula_id' => $cedula->id,
                'articulo_id' => $abierto ? null : $articulo->id,
                'titulo' => 'Expulsión por '.$motivos[$codigo],
                'descripcion_hechos' => $hechos,
                'origen' => 'cedula_arbitral',
                'estado' => $abierto ? ExpedienteDisciplinario::ESTADO_ABIERTO : ExpedienteDisciplinario::ESTADO_RESUELTO,
                'fecha_apertura' => $cedula->cerrada_en,
                'generado_automaticamente' => true,
            ]);
            ExpedienteInvolucrado::create([
                'expediente_id' => $expediente->id, 'persona_id' => $jugador->persona_id, 'equipo_id' => $jugador->equipo_id,
                'tipo_involucrado' => 'jugador_expulsado', 'descripcion_participacion' => "Expulsión con tarjeta roja al minuto {$evento->minuto}",
            ]);
            $rival = $jugador->equipo_id === $partido->equipo_local_id
                ? [$partido->equipo_visitante_id, 'club_visitante', 'visitante'] : [$partido->equipo_local_id, 'club_local', 'local'];
            ExpedienteInvolucrado::create([
                'expediente_id' => $expediente->id, 'persona_id' => null, 'equipo_id' => $rival[0],
                'tipo_involucrado' => $rival[1], 'descripcion_participacion' => "Equipo participante en el encuentro como {$rival[2]}",
            ]);
            ExpedienteEvidencia::create([
                'expediente_id' => $expediente->id, 'tipo_evidencia' => ExpedienteEvidencia::TIPO_TARJETA,
                'descripcion' => $hechos, 'minuto' => $evento->minuto, 'evento_id' => $evento->id,
            ]);

            if ($abierto) {
                continue;
            }

            ExpedienteArticulo::create(['expediente_id' => $expediente->id, 'articulo_id' => $articulo->id, 'observaciones' => 'Imputado por el Tribunal de Penas al revisar la cédula arbitral']);
            AudienciaDisciplinaria::create([
                'expediente_id' => $expediente->id,
                'fecha_audiencia' => $fecha->addDays(2)->setTime(17, 0),
                'lugar_o_medio' => 'Sala de juntas de la Liga',
                'comparecientes' => "{$nombre} (jugador) y el delegado de {$equipo?->nombre}",
                'alegatos_defensa' => 'Reconoce la falta y pide que se tome en cuenta su conducta previa.',
                'resolucion' => 'Se confirma lo asentado en la cédula arbitral.',
                'registrado_por_usuario_id' => $tribunal?->id,
            ]);

            $suspendidos = (int) $articulo->castigo_base_partidos;
            $cumplidos = min($suspendidos, intdiv((int) $fecha->diffInDays($lunes), 7));
            // Dos vigentes de hace dos semanas quedan por publicar: suficientes para autorizar en vivo sin vaciar el boletín
            $porPublicar = $fecha->greaterThanOrEqualTo($lunes->subDays(14)) && $cumplidos < $suspendidos && $pendientesDePublicar < 2;
            $pendientesDePublicar += $porPublicar ? 1 : 0;
            $resuelto = $fecha->addDays(3)->setTime(0, 30);
            $sancion = Sancion::create([
                'expediente_id' => $expediente->id,
                'persona_id' => $jugador->persona_id,
                'equipo_id' => $jugador->equipo_id,
                'articulo_id' => $articulo->id,
                'tipo_sancion' => Sancion::TIPO_PARTIDOS,
                'descripcion_sancion' => 'Suspensión por expulsión',
                'motivo_resolucion' => 'Se confirma lo asentado en la cédula arbitral.',
                'partidos_suspendidos' => $suspendidos,
                'partidos_cumplidos' => $cumplidos,
                'fecha_inicio' => $fecha->addDays(2)->toDateString(),
                'estado' => $cumplidos >= $suspendidos ? Sancion::ESTADO_CUMPLIDA : Sancion::ESTADO_VIGENTE,
                'publicada_en_boletin' => ! $porPublicar,
                'validado_por_usuario_id' => $tribunal?->id,
                'fecha_validacion' => $resuelto,
                'autorizado_por_usuario_id' => $porPublicar ? null : $tribunal?->id,
                'autorizado_por_cargo' => $porPublicar ? null : 'Tribunal de Penas',
                'fecha_publicacion' => $porPublicar ? null : $resuelto,
            ]);

            if (! $porPublicar) {
                $resueltos[] = ['expediente' => $expediente, 'sancion' => $sancion, 'equipo' => $equipo, 'nombre' => $nombre, 'fecha' => $resuelto];
            }
        }

        $this->otrasSanciones($resueltos, $tribunal);
        $this->inconformidades($resueltos, $tribunal);
    }

    /**
     * Una multa al club con su cargo en Tesorería y una amonestación, para que no todo sea suspensión por partidos.
     *
     * @param  list<array{expediente: ExpedienteDisciplinario, sancion: Sancion, equipo: ?Equipo, nombre: string, fecha: CarbonImmutable}>  $resueltos
     */
    private function otrasSanciones(array $resueltos, ?User $tribunal): void
    {
        foreach (array_slice($resueltos, 0, 2) as $orden => ['expediente' => $expediente, 'equipo' => $equipo, 'fecha' => $fecha]) {
            $multa = $orden === 0;
            $sancion = Sancion::create([
                'expediente_id' => $expediente->id,
                'persona_id' => null,
                'equipo_id' => $equipo?->id,
                'articulo_id' => $expediente->articulo_id,
                'tipo_sancion' => $multa ? Sancion::TIPO_MULTA : Sancion::TIPO_AMONESTACION,
                'descripcion_sancion' => $multa ? 'Multa al club por la conducta de su jugador' : 'Amonestación escrita al club',
                'motivo_resolucion' => $multa ? 'El club responde por la conducta de sus jugadores en la cancha.' : 'Primera falta del club en la temporada.',
                'partidos_suspendidos' => 0,
                'partidos_cumplidos' => 0,
                'monto_multa' => $multa ? 500 : null,
                'fecha_inicio' => $fecha->toDateString(),
                'estado' => Sancion::ESTADO_VIGENTE,
                'publicada_en_boletin' => true,
                'validado_por_usuario_id' => $tribunal?->id,
                'fecha_validacion' => $fecha,
                'autorizado_por_usuario_id' => $tribunal?->id,
                'autorizado_por_cargo' => 'Tribunal de Penas',
                'fecha_publicacion' => $fecha,
            ]);

            if ($multa && $equipo !== null) {
                CargoFinanciero::create([
                    'club_id' => $equipo->club_id, 'equipo_id' => $equipo->id, 'persona_id' => null, 'sancion_id' => $sancion->id,
                    'temporada_id' => $equipo->temporada_id, 'concepto' => 'Multa', 'monto' => 500,
                    'vencimiento' => $fecha->addDays(15)->toDateString(), 'estado' => 'Pendiente', 'created_at' => $fecha,
                ]);
            }
        }
    }

    /**
     * Inconformidades de los clubes (HU-048, HU-049): una pendiente, una admitida que revoca la sanción y una rechazada
     * que el club apeló en segunda instancia. Con evidencia y comprobante de fianza, como las pide el formulario.
     *
     * @param  list<array{expediente: ExpedienteDisciplinario, sancion: Sancion, equipo: ?Equipo, nombre: string, fecha: CarbonImmutable}>  $resueltos
     */
    private function inconformidades(array $resueltos, ?User $tribunal): void
    {
        $delegado = $this->usuario('delegado.club@ligafutbol.com') ?? $this->admin;
        $casos = [
            [RecursoInconformidad::ESTADO_PENDIENTE, 'El jugador no insultó al árbitro: el video del partido muestra que la expresión iba dirigida a su compañero.', null],
            [RecursoInconformidad::ESTADO_ADMITIDO, 'Hubo confusión de dorsales: el expulsado no participó en la jugada, según el video y dos testigos.', 'Se acredita la confusión de dorsales con el video del club; se revoca la sanción.'],
            [RecursoInconformidad::ESTADO_RECHAZADO, 'La sanción es excesiva para una falta sin consecuencias para el rival.', 'La falta está asentada en la cédula y el castigo es el base del artículo; se confirma la sanción.'],
        ];
        Storage::disk('local')->put('inconformidades/evidencias/demostracion.pdf', "%PDF-1.4
% Evidencia de demostración
%%EOF
");
        Storage::disk('local')->put('inconformidades/fianzas/demostracion.png', (string) base64_decode(self::PNG_DOCUMENTO, true));

        foreach (array_slice(array_reverse($resueltos), 0, count($casos)) as $orden => ['expediente' => $expediente, 'sancion' => $sancion, 'equipo' => $equipo, 'fecha' => $fecha]) {
            [$estado, $fundamentos, $resolucion] = $casos[$orden];
            $presentado = $fecha->addDay();
            $resuelto = $presentado->addDays(2);
            $recurso = RecursoInconformidad::create([
                'folio' => sprintf('INC-%s-%04d', $presentado->format('Y'), $orden + 1),
                'sancion_id' => $sancion->id, 'partido_id' => $expediente->partido_id, 'expediente_id' => $expediente->id,
                'club_apelante_id' => $equipo?->club_id, 'instancia' => RecursoInconformidad::INSTANCIA_PRIMERA,
                'motivo_impugnacion' => 'sancion', 'fundamentos' => $fundamentos,
                'evidencia_pdf' => 'inconformidades/evidencias/demostracion.pdf', 'comprobante_fianza' => 'inconformidades/fianzas/demostracion.png',
                'monto_fianza' => 1500, 'referencia_fianza' => 'DEP-'.str_pad((string) ($orden + 1), 6, '0', STR_PAD_LEFT),
                'estado' => $estado, 'presentado_por_usuario_id' => $delegado?->id, 'presentado_en' => $presentado,
                'resolucion' => $resolucion, 'resuelto_por_usuario_id' => $resolucion ? $tribunal?->id : null,
                'resuelto_por_cargo' => $resolucion ? 'Tribunal de Penas' : null, 'resuelto_en' => $resolucion ? $resuelto : null,
            ]);
            $this->historial(
                $recurso,
                $recurso,
                'presentacion_primera_instancia',
                null,
                RecursoInconformidad::ESTADO_PENDIENTE,
                'Inconformidad registrada en primera instancia (Sanción disciplinaria dictaminada).',
                $delegado,
                'Delegado del Club',
                $presentado
            );

            if ($resolucion === null) {
                continue;
            }

            $detalle = $resolucion;
            if ($estado === RecursoInconformidad::ESTADO_ADMITIDO) {
                $sancion->forceFill(['estado' => Sancion::ESTADO_CANCELADA, 'publicada_en_boletin' => false])->save();
                $detalle .= "

[Efecto disciplinario] Sanción #{$sancion->id} cancelada y retirada del boletín oficial.";
            }
            $this->historial($recurso, $recurso, 'resolucion_primera_instancia', RecursoInconformidad::ESTADO_PENDIENTE, $estado, $detalle, $tribunal, 'Tribunal de Penas', $resuelto);

            if ($estado === RecursoInconformidad::ESTADO_RECHAZADO) {
                $apelada = $resuelto->addDay();
                $segunda = RecursoInconformidad::create([
                    'folio' => sprintf('INC-%s-%04d', $apelada->format('Y'), count($casos) + 1),
                    'sancion_id' => $sancion->id, 'partido_id' => $expediente->partido_id, 'expediente_id' => $expediente->id,
                    'club_apelante_id' => $equipo?->club_id, 'instancia' => RecursoInconformidad::INSTANCIA_SEGUNDA, 'recurso_origen_id' => $recurso->id,
                    'motivo_impugnacion' => RecursoInconformidad::MOTIVO_SEGUNDA_INSTANCIA,
                    'fundamentos' => 'El Tribunal no valoró el video que presentamos; pedimos que la instancia superior revise el fallo.',
                    'evidencia_pdf' => 'inconformidades/evidencias/demostracion.pdf',
                    'estado' => RecursoInconformidad::ESTADO_PENDIENTE, 'presentado_por_usuario_id' => $delegado?->id, 'presentado_en' => $apelada,
                ]);
                $this->historial(
                    $segunda,
                    $recurso,
                    'presentacion_segunda_instancia',
                    null,
                    RecursoInconformidad::ESTADO_PENDIENTE,
                    'Recurso de segunda instancia presentado ante la instancia superior.',
                    $delegado,
                    'Delegado del Club',
                    $apelada
                );
            }
        }
    }

    private function historial(RecursoInconformidad $recurso, RecursoInconformidad $original, string $evento, ?string $antes, string $despues, string $detalle, ?User $usuario, string $rol, CarbonImmutable $cuando): void
    {
        HistorialRecursoInconformidad::query()->create([
            'recurso_id' => $recurso->id, 'recurso_original_id' => $original->id, 'instancia' => $recurso->instancia,
            'tipo_evento' => $evento, 'estado_anterior' => $antes, 'estado_nuevo' => $despues, 'detalle' => $detalle,
            'usuario_id' => $usuario?->id, 'rol_usuario' => $rol, 'created_at' => $cuando,
        ]);
    }

    /**
     * Inscripción, credenciales y arbitraje de cada equipo; casi todo pagado, lo reciente pendiente y algo vencido.
     *
     * @param  array<string, array<int, Equipo>>  $equiposActuales
     */
    private function finanzas(Temporada $temporada, array $equiposActuales, CarbonImmutable $lunes): void
    {
        $tesorero = $this->usuario('tesorero@ligafutbol.com') ?? $this->admin;
        $inicio = CarbonImmutable::parse($temporada->fecha_inicio);
        $metodos = ['Transferencia', 'Efectivo', 'Depósito bancario'];

        foreach ($equiposActuales as $equipos) {
            foreach ($equipos as $equipo) {
                $cargos = [
                    ['Inscripcion', 3500, $inicio->addDays(14)],
                    ['Credenciales', 60 * self::JUGADORES_POR_EQUIPO, $inicio->addDays(21)],
                ];
                $partidos = Partido::query()->where('estado', Partido::ESTADO_FINALIZADO)
                    ->where(fn ($q) => $q->where('equipo_local_id', $equipo->id)->orWhere('equipo_visitante_id', $equipo->id))
                    ->pluck('fecha_partido');
                foreach ($partidos as $fecha) {
                    $cargos[] = ['Arbitraje', 450, CarbonImmutable::parse($fecha)->addDays(7)];
                }

                foreach ($cargos as [$concepto, $monto, $vencimiento]) {
                    $azar = mt_rand(1, 100);
                    $estado = match (true) {
                        $vencimiento->greaterThanOrEqualTo($lunes) => 'Pendiente',
                        $azar <= 88 => 'Pagado',
                        $azar <= 95 => 'Vencido',
                        default => 'Pendiente',
                    };
                    $cargo = CargoFinanciero::create([
                        'club_id' => $equipo->club_id,
                        'equipo_id' => $equipo->id,
                        'temporada_id' => $temporada->id,
                        'concepto' => $concepto,
                        'monto' => $monto,
                        'vencimiento' => $vencimiento->toDateString(),
                        'estado' => $estado,
                        // Se registra dos semanas antes de vencer, no el día que se siembra
                        'created_at' => $vencimiento->subDays(15),
                    ]);

                    if ($estado === 'Pagado') {
                        Pago::create([
                            'cargo_id' => $cargo->id,
                            'monto' => $monto,
                            'metodo_pago' => $metodos[$azar % count($metodos)],
                            'referencia' => 'REF-'.str_pad((string) $cargo->id, 6, '0', STR_PAD_LEFT),
                            'validado_por_tesorero_id' => $tesorero?->id,
                            // El comprobante es la misma imagen en blanco de los documentos de la demostración
                            'recibo_url' => self::RUTA_DOCUMENTO,
                            'created_at' => $vencimiento->subDays(mt_rand(1, 6)),
                        ]);
                    }
                }
            }
        }
    }

    /**
     * Dos asambleas celebradas con acuerdos y asistencia, una convocada para la próxima semana y comunicados en el portal.
     *
     * @param  list<Club>  $clubes
     */
    private function asambleas(Temporada $temporada, array $clubes, CarbonImmutable $hoy): void
    {
        $secretario = $this->usuario('secretario@ligafutbol.com') ?? $this->admin;
        if ($secretario === null) {
            return;
        }

        $celebradas = [
            [$hoy->subWeeks(7), 'Inicio de temporada, cuotas y reglamento de canchas', [
                'Se aprueba la cuota de inscripción de $3,500 por equipo y de $60 por credencial.',
                'Los equipos se presentan 30 minutos antes de su partido con credenciales vigentes.',
                'Ascienden y descienden dos equipos por categoría al final de la temporada.',
            ]],
            [$hoy->subDays(6), 'Calendario de liguilla y sanciones', [
                'Clasifican a la liguilla los ocho primeros de cada grupo de Primera Fuerza.',
                'Los lugares 9 a 12 disputan la liguilla de consolación.',
                'Las multas por inasistencia se pagan antes de la siguiente jornada.',
            ]],
        ];

        foreach ($celebradas as [$fecha, $orden, $acuerdos]) {
            $asamblea = Asamblea::create([
                'tipo' => 'Ordinaria',
                'fecha' => $fecha->toDateString(),
                'hora' => '19:00',
                'lugar' => 'Sala de juntas de la Liga',
                'orden_del_dia' => $orden,
                'estado' => Asamblea::ESTADO_CELEBRADA,
                'temporada_id' => $temporada->id,
                'convocada_por_usuario_id' => $secretario->id,
                'asistencia_registrada_en' => $fecha->setTime(21, 0),
            ]);

            foreach ($acuerdos as $numero => $descripcion) {
                AcuerdoAsamblea::create(['asamblea_id' => $asamblea->id, 'numero' => $numero + 1, 'descripcion' => $descripcion, 'temporada_id' => $temporada->id, 'registrado_por_usuario_id' => $secretario->id]);
            }

            foreach (array_slice($clubes, 0, 40) as $indice => $club) {
                AsistenciaAsamblea::create(['asamblea_id' => $asamblea->id, 'club_id' => $club->id, 'nombre_asistente' => $this->nombrePersona(false), 'asistio' => $indice % 9 !== 4, 'registrado_por_usuario_id' => $secretario->id]);
            }

            ComunicadoAsamblea::create([
                'asamblea_id' => $asamblea->id,
                'titulo' => 'Acuerdos de la asamblea del '.$fecha->format('d/m/Y'),
                'contenido' => implode("\n", $acuerdos),
                'registrado_por_usuario_id' => $secretario->id,
                'publicado_en_portal' => true,
                'publicado_por_usuario_id' => $secretario->id,
                'publicado_en' => $fecha->addDay(),
            ]);
        }

        Asamblea::create([
            'tipo' => 'Extraordinaria',
            'fecha' => $hoy->addWeek()->toDateString(),
            'hora' => '19:30',
            'lugar' => 'Auditorio de la Unidad Deportiva Morelos',
            'orden_del_dia' => 'Premiación de la temporada y propuesta de ascensos y descensos',
            'estado' => Asamblea::ESTADO_CONVOCADA,
            'temporada_id' => $temporada->id,
            'convocada_por_usuario_id' => $secretario->id,
        ]);
    }

    /**
     * Temporada anterior, ya cerrada: Primera Fuerza y Femenil con los mismos clubes y casi el mismo plantel, para que
     * el historial de equipos de cada jugador tenga dos temporadas.
     *
     * @param  array<string, array<int, Equipo>>  $equiposActuales
     */
    private function temporadaAnterior(array $equiposActuales): void
    {
        $temporada = Temporada::create([
            'liga_id' => Temporada::query()->value('liga_id'),
            'nombre' => self::TEMPORADA_ANTERIOR,
            'tipo' => Temporada::TIPO_LIGA,
            'fecha_inicio' => '2025-10-13',
            'fecha_fin' => '2026-06-30',
            'estado' => 'activa',
        ]);
        $this->reglas($temporada, 'Reglas de la temporada 2025-2026');
        // Sábado de la última jornada; el rol se juega cada 4 días hacia atrás
        $cierre = CarbonImmutable::parse('2026-05-30')->addDays(2);

        foreach (['Primera Fuerza' => 'Libre', 'Femenil Libre' => 'Femenil'] as $nombre => $rama) {
            $categoria = Categoria::create(['temporada_id' => $temporada->id, 'nombre' => $nombre, 'rama' => $rama, 'edad_min' => $rama === 'Femenil' ? 16 : 18]);
            $actuales = array_values($equiposActuales[$nombre]);

            foreach (array_chunk($actuales, 12) as $g => $equipos) {
                $grupo = Grupo::create(['categoria_id' => $categoria->id, 'temporada_id' => $temporada->id, 'nombre' => 'Grupo '.chr(65 + $g), 'formato_competencia' => 'todos_contra_todos', 'criterios_clasificacion' => ['clasifican_liguilla' => 8, 'clasifican_consolacion' => 4]]);

                $anteriores = [];
                foreach ($equipos as $actual) {
                    $anterior = Equipo::create(['club_id' => $actual->club_id, 'temporada_id' => $temporada->id, 'grupo_id' => $grupo->id, 'nombre' => $actual->nombre]);
                    // Los primeros 13 del plantel actual ya jugaban en ese equipo
                    foreach (Jugador::query()->where('equipo_id', $actual->id)->orderBy('dorsal')->limit(13)->get() as $jugador) {
                        Jugador::create(['persona_id' => $jugador->persona_id, 'equipo_id' => $anterior->id, 'dorsal' => $jugador->dorsal, 'estado_elegibilidad' => 'Activo']);
                    }
                    $anteriores[] = $anterior;
                }

                $this->calendario($grupo, $anteriores, null, $cierre, 6);
                app(TablaPosicionesService::class)->recalcular($grupo);
                // Liguillas de la temporada pasada ya jugadas: cada grupo tiene su campeón y subcampeón
                $this->liguilla($grupo, 3, $cierre->addDays(5));
            }
        }

        // Las rojas de la temporada pasada ya se resolvieron entonces; no se cargan al boletín actual
        $temporada->forceFill(['estado' => 'cerrada'])->save();
    }
}
