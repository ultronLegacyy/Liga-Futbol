<?php

namespace App\Services;

use App\Models\Grupo;
use App\Models\Partido;
use App\Models\Sancion;
use App\Models\TablaPosicion;
use Carbon\CarbonImmutable;

/**
 * HU-068 (RF-16.1, RNF-11): programación, tabla de posiciones y boletín de castigados listos para la prensa y los
 * portales locales. Arma un solo documento (título, subtítulo y secciones con columnas y filas) que después se pinta
 * como PDF carta (dompdf) o como imágenes de 1080 px (ImagenDifusionService), así los dos formatos dicen lo mismo.
 *
 * Los datos son los del portal público: solo jornadas publicadas, resultados oficiales y sanciones validadas y
 * publicadas; de las personas, solo nombre y equipo (RNF-31).
 *
 * @phpstan-type Columna array{titulo: string, ancho: int, numero?: bool, negrita?: bool}
 * @phpstan-type Seccion array{titulo: string, columnas: list<Columna>, filas: list<list<string>>, imagen?: array{titulo: string, columnas: list<Columna>, filas: list<list<string>>}}
 * @phpstan-type Documento array{tipo: string, titulo: string, subtitulo: string, secciones: list<Seccion>, vacio: string}
 */
class DifusionService
{
    // Las mismas del portal público (portal/programacion.blade.php)
    public const ETIQUETAS_ESTADO = [
        'en juego' => 'En juego',
        'finalizado' => 'Finalizado',
        'suspendido' => 'Suspendido',
        'cancelado' => 'Cancelado',
        'reprogramado' => 'Reprogramado',
    ];

    public function __construct(
        private readonly ProgramacionPublicaService $programacion,
        private readonly PortalResultadosService $resultados,
        private readonly BoletinPublicoService $boletin,
    ) {
    }

    /**
     * Programación publicada de la semana que empieza en $lunes, un bloque por día.
     *
     * @return Documento
     */
    public function programacion(CarbonImmutable $lunes): array
    {
        $hora = fn (Partido $partido): string => $partido->hora_partido !== null ? substr((string) $partido->hora_partido, 0, 5) : 'Por confirmar';
        $local = fn (Partido $partido): string => $partido->local->nombre ?? 'Por definir';
        $visitante = fn (Partido $partido): string => $partido->visitante->nombre ?? 'Por definir';
        $categoria = function (Partido $partido): string {
            $nombre = $partido->jornada->grupo->categoria->nombre ?? '';
            $temporada = $partido->jornada->grupo->temporada;

            return $temporada?->esEspecial()
                ? trim($temporada->etiquetaTipo().' · '.$nombre, ' ·')
                : $nombre;
        };
        $sede = fn (Partido $partido): string => trim(($partido->cancha->nombre ?? 'Cancha por confirmar').' · '.$categoria($partido), ' ·');

        $secciones = [];
        foreach ($this->programacion->semana($lunes) as $dia => $partidos) {
            $titulo = $this->fecha(CarbonImmutable::parse($dia), 'l j \d\e F');
            $secciones[] = [
                'titulo' => $titulo,
                'columnas' => [
                    ['titulo' => 'Hora', 'ancho' => 10],
                    ['titulo' => 'Partido', 'ancho' => 40, 'negrita' => true],
                    ['titulo' => 'Cancha', 'ancho' => 22],
                    ['titulo' => 'Categoría', 'ancho' => 14],
                    ['titulo' => 'Estado', 'ancho' => 14, 'negrita' => true],
                ],
                'filas' => $partidos->map(fn (Partido $partido): array => [
                    $hora($partido),
                    $local($partido).' vs. '.$visitante($partido),
                    $partido->cancha->nombre ?? 'Por confirmar',
                    $categoria($partido),
                    $this->estado($partido),
                ])->values()->all(),
                // En la imagen de 1080 px cada equipo va en su renglón (nunca se recorta) y la cancha y la categoría
                // abajo; el estado (Cancelado, Suspendido…) va bajo la hora
                'imagen' => [
                    'titulo' => $titulo,
                    'columnas' => [
                        ['titulo' => 'Hora', 'ancho' => 18],
                        ['titulo' => 'Partido', 'ancho' => 82, 'negrita' => true],
                    ],
                    'filas' => $partidos->map(fn (Partido $partido): array => [
                        trim($hora($partido)."\n".$this->estado($partido)),
                        $local($partido)."\nvs. ".$visitante($partido)."\n".$sede($partido),
                    ])->values()->all(),
                ],
            ];
        }

        // Respuesta 53 del PO: los partidos de esta semana que se reprogramaron a otra se avisan, como en el portal
        $movidos = $this->programacion->reprogramadosAOtraSemana($lunes);
        if ($movidos->isNotEmpty()) {
            $nueva = fn (Partido $partido): string => CarbonImmutable::parse($partido->fecha_partido)->format('d/m/Y').($partido->hora_partido !== null ? ', '.substr((string) $partido->hora_partido, 0, 5).' h' : '');
            $secciones[] = [
                'titulo' => 'Reprogramados a otra semana',
                'columnas' => [
                    ['titulo' => 'Partido', 'ancho' => 62, 'negrita' => true],
                    ['titulo' => 'Nueva fecha', 'ancho' => 38],
                ],
                'filas' => $movidos->map(fn (Partido $partido): array => [$local($partido).' vs. '.$visitante($partido), $nueva($partido)])->values()->all(),
                'imagen' => [
                    'titulo' => 'Reprogramados a otra semana',
                    'columnas' => [
                        ['titulo' => 'Partido', 'ancho' => 64, 'negrita' => true],
                        ['titulo' => 'Nueva fecha', 'ancho' => 36],
                    ],
                    'filas' => $movidos->map(fn (Partido $partido): array => [$local($partido)."\nvs. ".$visitante($partido)."\n", $nueva($partido)])->values()->all(),
                ],
            ];
        }

        return [
            'tipo' => 'programacion',
            'titulo' => 'Programación de la semana',
            'subtitulo' => 'Del '.$this->fecha($lunes, 'j \d\e F').' al '.$this->fecha($lunes->addDays(6), 'j \d\e F \d\e Y'),
            'secciones' => $secciones,
            'vacio' => 'No hay partidos publicados esta semana.',
        ];
    }

    // Mismas etiquetas del portal (portal/programacion): un partido que no se va a jugar no sale como programado
    public function estado(Partido $partido): string
    {
        return self::ETIQUETAS_ESTADO[$partido->estado] ?? '';
    }

    /**
     * Tabla de posiciones de un grupo, calculada con resultados oficiales (HU-041).
     *
     * @return Documento
     */
    public function tabla(Grupo $grupo): array
    {
        $grupo->loadMissing(['categoria:id,nombre', 'temporada:id,nombre,tipo,tipo_detalle']);
        $prefijoTorneo = $grupo->temporada?->esEspecial() ? $grupo->temporada->etiquetaTipo().' · ' : '';
        $filas = $this->resultados->tabla($grupo)
            ->map(fn (TablaPosicion $fila): array => [
                (string) $fila->posicion,
                $fila->equipo->nombre ?? 'Equipo',
                (string) $fila->pj,
                (string) $fila->pg,
                (string) $fila->pe,
                (string) $fila->pp,
                (string) $fila->gf,
                (string) $fila->gc,
                ($fila->dg > 0 ? '+' : '').$fila->dg,
                (string) $fila->puntos,
            ])->values()->all();

        $numero = fn (string $titulo): array => ['titulo' => $titulo, 'ancho' => 7, 'numero' => true];

        return [
            'tipo' => 'tabla',
            'titulo' => 'Tabla de posiciones',
            'subtitulo' => $prefijoTorneo.trim(($grupo->categoria->nombre ?? '').' · '.$grupo->nombre, ' ·').' · al '.$this->fecha($this->hoy(), 'j \d\e F \d\e Y'),
            'secciones' => $filas === [] ? [] : [[
                'titulo' => $grupo->categoria->nombre ?? $grupo->nombre,
                'columnas' => [
                    ['titulo' => '#', 'ancho' => 6, 'numero' => true],
                    ['titulo' => 'Equipo', 'ancho' => 31, 'negrita' => true],
                    $numero('PJ'), $numero('PG'), $numero('PE'), $numero('PP'),
                    $numero('GF'), $numero('GC'), $numero('DG'),
                    ['titulo' => 'PTS', 'ancho' => 7, 'numero' => true],
                ],
                'filas' => $filas,
                // En la imagen, las columnas del banner del portal: posición, equipo, PJ, DG y puntos
                'imagen' => [
                    'titulo' => $grupo->categoria->nombre ?? $grupo->nombre,
                    'columnas' => [
                        ['titulo' => '#', 'ancho' => 8, 'numero' => true],
                        ['titulo' => 'Equipo', 'ancho' => 56, 'negrita' => true],
                        ['titulo' => 'PJ', 'ancho' => 12, 'numero' => true],
                        ['titulo' => 'DG', 'ancho' => 12, 'numero' => true],
                        ['titulo' => 'PTS', 'ancho' => 12, 'numero' => true],
                    ],
                    'filas' => array_map(fn (array $fila): array => [$fila[0], $fila[1], $fila[2], $fila[8], $fila[9]], $filas),
                ],
            ]],
            'vacio' => 'Este grupo todavía no tiene resultados oficiales.',
        ];
    }

    /**
     * Boletín de castigados vigente, agrupado por equipo (HU-046).
     *
     * @return Documento
     */
    public function boletin(): array
    {
        $vigente = $this->boletin->vigente();
        $secciones = [];
        foreach ($this->boletin->porEquipo($vigente) as $equipo => $sanciones) {
            $secciones[] = [
                'titulo' => (string) $equipo,
                'columnas' => [
                    ['titulo' => 'Sancionado', 'ancho' => 44, 'negrita' => true],
                    ['titulo' => 'Castigo', 'ancho' => 56],
                ],
                'filas' => $sanciones->map(fn (Sancion $sancion): array => [
                    $this->boletin->nombre($sancion),
                    $this->boletin->detalle($sancion),
                ])->values()->all(),
            ];
        }

        $personas = $vigente->pluck('persona_id')->filter()->unique()->count();
        // Igual que el resumen de /castigados: las sanciones de equipo se cuentan aparte
        $deEquipo = $vigente->whereNull('persona_id')->count();
        $resumen = ($personas === 1 ? '1 persona suspendida' : $personas.' personas suspendidas')
            .($deEquipo > 0 ? ' · '.($deEquipo === 1 ? '1 sanción de equipo' : $deEquipo.' sanciones de equipo') : '');

        return [
            'tipo' => 'boletin',
            'titulo' => 'Boletín de castigados',
            'subtitulo' => $resumen.' · vigente al '.$this->fecha($this->hoy(), 'j \d\e F \d\e Y'),
            'secciones' => $secciones,
            'vacio' => 'No hay castigados vigentes.',
        ];
    }

    // Nombre de archivo sin acentos ni espacios: programacion-2026-11-23, tabla-primera-fuerza-grupo-a, boletin-2026-11-30
    public function nombreArchivo(string $tipo, string $detalle): string
    {
        return \Illuminate\Support\Str::slug($tipo.' '.$detalle);
    }

    public function hoy(): CarbonImmutable
    {
        return CarbonImmutable::now(Sancion::ZONA_HORARIA);
    }

    private function fecha(CarbonImmutable $fecha, string $formato): string
    {
        return $fecha->locale('es')->translatedFormat($formato);
    }
}
