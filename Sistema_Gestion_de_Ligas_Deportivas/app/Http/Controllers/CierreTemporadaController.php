<?php

namespace App\Http\Controllers;

use App\Models\Temporada;
use App\Models\User;
use App\Services\CierreTemporadaService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

// HU-059 (RF-11.5): revisar, emitir y descargar el informe final de la temporada
class CierreTemporadaController extends Controller
{
    public function __construct(private readonly CierreTemporadaService $cierre)
    {
    }

    public function show(Request $request, Temporada $temporada): View
    {
        Gate::authorize('view', $temporada);

        $informe = $this->cierre->informe($temporada);
        // La revisión y la vista previa son para quien cierra; los demás solo ven el informe ya emitido
        $puedeCerrar = $request->user()?->can('cerrar', $temporada) ?? false;

        return view('temporadas.cierre', [
            'temporada' => $temporada,
            'informe' => $informe,
            'revision' => $informe === null && $puedeCerrar ? $this->cierre->revisar($temporada) : null,
            'puedeCerrar' => $puedeCerrar,
        ]);
    }

    public function store(Request $request, Temporada $temporada): RedirectResponse
    {
        Gate::authorize('cerrar', $temporada);

        /** @var User $usuario */
        $usuario = $request->user();
        $this->cierre->emitir($temporada, $usuario);

        return redirect()
            ->route('temporadas.cierre', $temporada)
            ->with('success', 'Se emitió el informe final y la temporada quedó cerrada. Desde ahora solo se consulta.');
    }

    // El PDF sale de la copia guardada al emitir: siempre muestra lo mismo que se cerró
    public function pdf(Temporada $temporada): Response
    {
        Gate::authorize('view', $temporada);

        $informe = $this->cierre->informe($temporada);
        abort_if($informe === null, 404, 'Esta temporada todavía no tiene informe final.');

        return Pdf::loadView('documentos.informe-final', [
            'informe' => $informe,
            'contenido' => $informe->contenido,
            'titulo' => 'Informe final de la temporada',
            // Folio con la fecha de emisión: el mismo informe tiene siempre el mismo folio
            'folio' => 'INF-'.str_pad((string) $informe->getKey(), 5, '0', STR_PAD_LEFT).'-'.$informe->emitido_en->timezone('America/Mexico_City')->format('Ymd'),
            'generado' => now('America/Mexico_City')->format('d/m/Y H:i'),
        ])
            ->setPaper('letter', 'portrait')
            ->setOption('isFontSubsettingEnabled', true)
            ->download('informe-final-'.Str::slug((string) $temporada->nombre).'.pdf');
    }
}
