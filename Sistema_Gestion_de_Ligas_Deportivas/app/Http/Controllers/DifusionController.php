<?php

namespace App\Http\Controllers;

use App\Models\Grupo;
use App\Services\DifusionService;
use App\Services\ImagenDifusionService;
use App\Services\PortalResultadosService;
use App\Services\ProgramacionPublicaService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use RuntimeException;

/**
 * HU-068 (RF-16.1, RNF-11): exportar la programación, la tabla de posiciones y el boletín de castigados en PDF carta
 * y en imágenes de 1080 px para la prensa y los portales locales. La ruta exige el permiso difusion.exportar
 * (Secretario, Presidente, Programador de Partidos y Administrador General). Los datos son los mismos del portal
 * público.
 *
 * @phpstan-import-type Documento from DifusionService
 */
class DifusionController extends Controller
{
    public function __construct(
        private readonly DifusionService $difusion,
        private readonly ImagenDifusionService $imagenes,
        private readonly ProgramacionPublicaService $programacion,
        private readonly PortalResultadosService $resultados,
    ) {
    }

    public function index(Request $request): View
    {
        $lunes = $this->lunes($request);
        $grupos = $this->grupos();
        $grupo = $this->grupo($request, $grupos);

        $documentos = [
            'programacion' => $this->difusion->programacion($lunes),
            'tabla' => $grupo !== null ? $this->difusion->tabla($grupo) : null,
            'boletin' => $this->difusion->boletin(),
        ];

        return view('difusion.index', [
            'lunes' => $lunes,
            'grupos' => $grupos,
            'grupo' => $grupo,
            'documentos' => $documentos,
            // Cuántas imágenes de 1080 × 1350 salen de cada documento
            'imagenes' => array_map(fn (?array $documento): int => $documento === null ? 0 : count($this->imagenes->paginas($documento)), $documentos),
            'gdDisponible' => ImagenDifusionService::disponible(),
        ]);
    }

    public function descargar(Request $request, string $tipo, string $formato): Response|RedirectResponse
    {
        [$documento, $detalle] = match ($tipo) {
            'programacion' => [$this->difusion->programacion($lunes = $this->lunes($request)), $lunes->toDateString()],
            'tabla' => $this->tabla($request),
            'boletin' => [$this->difusion->boletin(), $this->difusion->hoy()->toDateString()],
            default => abort(404),
        };
        $archivo = $this->difusion->nombreArchivo($tipo, $detalle);

        if ($formato === 'pdf') {
            return Pdf::loadView('difusion.pdf', [
                'documento' => $documento,
                'titulo' => $documento['titulo'],
                'folio' => strtoupper(substr($tipo, 0, 4)).'-'.$this->difusion->hoy()->format('Ymd-Hi'),
                'generado' => $this->difusion->hoy()->format('d/m/Y H:i'),
            ])
                ->setPaper('letter', 'portrait')
                ->setOption('isFontSubsettingEnabled', true)
                ->download($archivo.'.pdf');
        }

        $total = count($this->imagenes->paginas($documento));
        $pagina = $request->integer('pagina', 1);
        abort_if($pagina < 1 || $pagina > $total, 404, 'Esa imagen no existe.');

        try {
            $png = $this->imagenes->png($documento, $pagina);
        } catch (RuntimeException $error) {
            return redirect()->route('difusion.index', $request->only('semana', 'grupo'))->withErrors(['imagen' => $error->getMessage()]);
        }

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'attachment; filename="'.$archivo.($total > 1 ? '-'.$pagina.'-de-'.$total : '').'.png"',
        ]);
    }

    // Lunes de la semana pedida (?semana=AAAA-MM-DD); una fecha no válida usa la semana actual, como el portal
    private function lunes(Request $request): CarbonImmutable
    {
        $semana = $request->query('semana');

        return $this->programacion->inicioDeSemana(is_string($semana) ? $semana : null);
    }

    /** @return Collection<int, Grupo> */
    private function grupos(): Collection
    {
        return $this->resultados->grupos(soloTemporadaEnCurso: true)->toBase();
    }

    /** @param  Collection<int, Grupo>  $grupos */
    private function grupo(Request $request, Collection $grupos): ?Grupo
    {
        return $grupos->firstWhere('id', $this->idGrupo($request)) ?? $grupos->first();
    }

    /** @return array{0: Documento, 1: string} */
    private function tabla(Request $request): array
    {
        // Solo grupos con tabla de la temporada en curso, igual que /resultados-y-tablas
        $grupo = $this->grupos()->firstWhere('id', $this->idGrupo($request));
        abort_if($grupo === null, 404, 'Ese grupo no tiene tabla de posiciones en la temporada en curso.');
        $grupo->loadMissing(['categoria:id,nombre', 'temporada:id,nombre,tipo,tipo_detalle']);
        $prefijo = $grupo->temporada?->esEspecial() ? $grupo->temporada->etiquetaTipo().' ' : '';

        return [$this->difusion->tabla($grupo), $prefijo.($grupo->categoria->nombre ?? '').' '.$grupo->nombre];
    }

    // ?grupo=3; un arreglo (?grupo[]=3) u otro valor no numérico no se convierte en «1», cuenta como ninguno
    private function idGrupo(Request $request): int
    {
        $grupo = $request->query('grupo');

        return is_string($grupo) && ctype_digit($grupo) ? (int) $grupo : 0;
    }
}
