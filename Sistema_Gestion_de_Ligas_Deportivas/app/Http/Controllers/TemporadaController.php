<?php

namespace App\Http\Controllers;

use App\Models\AuditoriaLog;
use App\Models\Convocatoria;
use App\Models\Temporada;
use App\Services\AuditService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class TemporadaController extends Controller
{
    /**
     * Listar temporadas en JSON o mediante la vista Blade, con filtro opcional por tipo de torneo (HU-061).
     */
    public function index(Request $request): View|JsonResponse
    {
        Gate::authorize('viewAny', Temporada::class);

        $tipoParam = $request->query('tipo');
        $tipoFiltro = is_string($tipoParam) ? trim($tipoParam) : '';
        if (! in_array($tipoFiltro, [...array_keys(Temporada::TIPOS), 'especiales'], true)) {
            $tipoFiltro = '';
        }

        $temporadas = Temporada::query()
            ->deTipo($tipoFiltro !== '' ? $tipoFiltro : null)
            ->orderByDesc('fecha_inicio')
            ->orderByDesc('id')
            ->get();

        if ($request->expectsJson()) {
            return response()->json([
                'modulo' => 'Temporadas',
                'filtro_tipo' => $tipoFiltro !== '' ? $tipoFiltro : null,
                'temporadas' => $temporadas->map(
                    fn (Temporada $temporada): array => [
                        'id' => $temporada->id,
                        'nombre' => $temporada->nombre,
                        'tipo' => $temporada->tipo ?? Temporada::TIPO_LIGA,
                        'tipo_detalle' => $temporada->tipo_detalle,
                        'etiqueta_tipo' => $temporada->etiquetaTipo(),
                        'fecha_inicio' => $temporada->fecha_inicio,
                        'fecha_fin' => $temporada->fecha_fin,
                        'estado' => $temporada->estado,
                    ]
                )->values(),
            ]);
        }

        return view('temporadas.index', compact('temporadas', 'tipoFiltro'));
    }

    /**
     * Mostrar el formulario de creación.
     */
    public function create(): View
    {
        Gate::authorize('create', Temporada::class);

        return view('temporadas.create');
    }

    /**
     * Crear una temporada o torneo especial (Liga, Copa o Especial) con su convocatoria inicial.
     */
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Temporada::class);

        $datos = $request->validate(
            $this->reglasTemporada() + [
                'convocatoria_pdf' => 'required|mimes:pdf|max:5120',
                'motivo' => 'required|string|max:1000',
            ],
            $this->mensajesTemporada()
        );

        $tipo = is_string($datos['tipo'] ?? null) ? $datos['tipo'] : Temporada::TIPO_LIGA;
        $tipoDetalle = $tipo === Temporada::TIPO_ESPECIAL && filled($datos['tipo_detalle'] ?? null)
            ? trim((string) $datos['tipo_detalle'])
            : null;

        $rutaPdf = null;

        try {
            app(AuditService::class)->conMotivo(
                $datos['motivo'],
                function () use ($request, $datos, $tipo, $tipoDetalle, &$rutaPdf): void {
                    $ligaId = (int) (DB::table('ligas')->value('id') ?? 1);

                    $temporada = Temporada::create([
                        'liga_id' => $ligaId,
                        'nombre' => $datos['nombre'],
                        'tipo' => $tipo,
                        'tipo_detalle' => $tipoDetalle,
                        'fecha_inicio' => $datos['fecha_inicio'],
                        'fecha_fin' => $datos['fecha_fin'],
                        'estado' => 'activa',
                    ]);

                    $rutaPdf = $request->file('convocatoria_pdf')
                        ->store('convocatorias', 'local');

                    if ($rutaPdf === false) {
                        throw new RuntimeException(
                            'No fue posible guardar el documento de la convocatoria.'
                        );
                    }

                    Convocatoria::create([
                        'temporada_id' => $temporada->id,
                        'version' => 1,
                        'archivo_pdf' => $rutaPdf,
                        'reglas_versionadas' => json_encode([]),
                    ]);
                }
            );
        } catch (Throwable $excepcion) {
            if (is_string($rutaPdf)) {
                Storage::disk('local')->delete($rutaPdf);
            }

            throw $excepcion;
        }

        return redirect()->back()
            ->with('success', 'Temporada creada correctamente.');
    }

    /**
     * Mostrar una temporada en HTML o devolver sus datos en JSON.
     */
    public function show(
        Request $request,
        Temporada $temporada
    ): View|JsonResponse {
        Gate::authorize('view', $temporada);

        $convocatorias = $temporada->convocatorias()
            ->orderBy('version')
            ->get();

        $altas = AuditoriaLog::query()
            ->with('usuario:id,name')
            ->where(
                'tabla_afectada',
                (new Convocatoria())->getTable()
            )
            ->where('accion', 'crear')
            ->whereIn('registro_id', $convocatorias->modelKeys())
            ->orderBy('id')
            ->get()
            ->keyBy('registro_id');

        $puedeVerProgramacionMasiva = $request->user()?->can('verResumenProgramacionMasiva', $temporada) ?? false;
        $resumenProgramacionMasiva = $puedeVerProgramacionMasiva
            ? Cache::get("programacion_masiva_temporada_{$temporada->id}")
            : null;

        if ($request->expectsJson()) {
            return response()->json([
                'modulo' => 'Temporada',
                'temporada_id' => $temporada->id,
                'nombre' => $temporada->nombre,
                'tipo' => $temporada->tipo ?? Temporada::TIPO_LIGA,
                'tipo_detalle' => $temporada->tipo_detalle,
                'etiqueta_tipo' => $temporada->etiquetaTipo(),
                'fecha_inicio' => $temporada->fecha_inicio,
                'fecha_fin' => $temporada->fecha_fin,
                'estado' => $temporada->estado,
                'convocatoria_url' => $convocatorias->isNotEmpty()
                    ? route('temporadas.convocatoria', $temporada)
                    : null,
                'convocatorias' => $convocatorias->map(
                    function (Convocatoria $convocatoria) use (
                        $altas,
                        $temporada
                    ): array {
                        $auditoria = $altas->get($convocatoria->id);

                        return [
                            'id' => $convocatoria->id,
                            'version' => $convocatoria->version,
                            'fecha' => $auditoria?->created_at?->toISOString(),
                            'url' => route('temporadas.convocatoria', [
                                'temporada' => $temporada,
                                'version' => $convocatoria->version,
                            ]),
                            'motivo' => $auditoria?->motivo,
                            'usuario' => $auditoria?->usuario?->name,
                        ];
                    }
                )->values(),
                'programacion_masiva' => is_array($resumenProgramacionMasiva) ? $resumenProgramacionMasiva : null,
                'acceso' => 'autorizado',
            ]);
        }

        return view(
            'temporadas.show',
            compact('temporada', 'convocatorias', 'altas', 'resumenProgramacionMasiva')
        );
    }

    /**
     * Mostrar el formulario de edición.
     */
    public function edit(Temporada $temporada): View
    {
        Gate::authorize('update', $temporada);

        return view('temporadas.edit', compact('temporada'));
    }

    /**
     * Actualizar una temporada o torneo especial.
     */
    public function update(
        Request $request,
        Temporada $temporada
    ): RedirectResponse {
        Gate::authorize('update', $temporada);

        $datos = $request->validate($this->reglasTemporada(), $this->mensajesTemporada());

        if (array_key_exists('tipo', $datos) && is_string($datos['tipo'])) {
            $datos['tipo_detalle'] = $datos['tipo'] === Temporada::TIPO_ESPECIAL && filled($datos['tipo_detalle'] ?? null)
                ? trim((string) $datos['tipo_detalle'])
                : null;
        } else {
            unset($datos['tipo'], $datos['tipo_detalle']);
        }

        $temporada->update($datos);

        return redirect()->back()
            ->with('success', 'Temporada actualizada correctamente.');
    }

    /**
     * Eliminar una temporada.
     */
    public function destroy(Temporada $temporada): RedirectResponse
    {
        Gate::authorize('delete', $temporada);

        $temporada->delete();

        return redirect()->back()
            ->with('success', 'Temporada eliminada.');
    }

    /**
     * Crear una nueva versión sin eliminar las anteriores.
     */
    public function versionarConvocatoria(
        Request $request,
        Temporada $temporada
    ): RedirectResponse {
        Gate::authorize('update', $temporada);

        $datos = $request->validate([
            'convocatoria_pdf' => 'required|mimes:pdf|max:5120',
            'motivo' => 'required|string|max:1000',
        ]);

        $rutaPdf = null;

        try {
            $convocatoria = app(AuditService::class)->conMotivo(
                $datos['motivo'],
                function () use (
                    $request,
                    $temporada,
                    &$rutaPdf
                ): Convocatoria {
                    $bloqueada = Temporada::query()
                        ->whereKey($temporada->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    Gate::authorize('update', $bloqueada);

                    $version = (int) $bloqueada->convocatorias()
                        ->lockForUpdate()
                        ->max('version') + 1;

                    $rutaPdf = $request->file('convocatoria_pdf')
                        ->store('convocatorias', 'local');

                    if ($rutaPdf === false) {
                        throw new RuntimeException(
                            'No fue posible guardar el documento de la convocatoria.'
                        );
                    }

                    return Convocatoria::create([
                        'temporada_id' => $bloqueada->id,
                        'version' => $version,
                        'archivo_pdf' => $rutaPdf,
                        'reglas_versionadas' => json_encode([]),
                    ]);
                }
            );
        } catch (Throwable $excepcion) {
            if (is_string($rutaPdf)) {
                Storage::disk('local')->delete($rutaPdf);
            }

            throw $excepcion;
        }

        return redirect()->back()->with(
            'success',
            'Se registró la versión '.$convocatoria->version.' de la convocatoria.'
        );
    }

    /**
     * Descargar una versión específica o la más reciente.
     */
    public function convocatoria(
        Request $request,
        Temporada $temporada
    ): StreamedResponse {
        Gate::authorize('view', $temporada);

        $version = null;

        if ($request->query->has('version')) {
            $version = filter_var(
                $request->query('version'),
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if ($version === false) {
                abort(
                    404,
                    'La version solicitada de la convocatoria no existe.'
                );
            }
        }

        $convocatoria = $temporada->convocatorias()
            ->when(
                $version !== null,
                fn ($consulta) => $consulta->where('version', $version)
            )
            ->orderByDesc('version')
            ->first();

        $disco = Storage::disk('local');

        if (
            $convocatoria === null
            || ! $convocatoria->archivo_pdf
            || ! $disco->exists($convocatoria->archivo_pdf)
        ) {
            abort(
                404,
                'La temporada no cuenta con un documento de convocatoria disponible.'
            );
        }

        return $disco->response(
            $convocatoria->archivo_pdf,
            'convocatoria-'.Str::slug($temporada->nombre)
                .'-v'.$convocatoria->version.'.pdf',
            [
                'Content-Type' => 'application/pdf',
                'X-Robots-Tag' => 'noindex, nofollow',
                'Cache-Control' => 'private, no-store',
            ],
            'inline'
        );
    }

    /**
     * Reglas de validación compartidas.
     *
     * @return array<string, mixed>
     */
    private function reglasTemporada(): array
    {
        return [
            'nombre' => ['bail', 'required', 'string', 'max:255'],
            'tipo' => ['bail', 'nullable', 'string', Rule::in(array_keys(Temporada::TIPOS))],
            'tipo_detalle' => ['bail', 'nullable', 'string', 'max:100'],
            'fecha_inicio' => ['bail', 'required', 'string', 'date'],
            'fecha_fin' => ['bail', 'required', 'string', 'date', 'after:fecha_inicio'],
        ];
    }

    /**
     * Mensajes de validación en español.
     *
     * @return array<string, string>
     */
    private function mensajesTemporada(): array
    {
        return [
            'nombre.required' => 'El nombre del torneo o temporada es obligatorio.',
            'nombre.string' => 'El nombre del torneo debe ser un texto válido.',
            'tipo.string' => 'El tipo de torneo debe ser un texto válido.',
            'tipo.in' => 'El tipo de torneo debe ser Liga, Copa o Especial.',
            'tipo_detalle.string' => 'La modalidad del torneo especial debe ser un texto válido.',
            'tipo_detalle.max' => 'La modalidad del torneo especial no debe exceder 100 caracteres.',
            'fecha_inicio.required' => 'La fecha de inicio es obligatoria.',
            'fecha_inicio.string' => 'La fecha de inicio debe ser un texto válido.',
            'fecha_inicio.date' => 'La fecha de inicio no es válida.',
            'fecha_fin.required' => 'La fecha de fin es obligatoria.',
            'fecha_fin.string' => 'La fecha de fin debe ser un texto válido.',
            'fecha_fin.date' => 'La fecha de fin no es válida.',
            'fecha_fin.after' => 'La fecha de fin debe ser posterior a la fecha de inicio.',
            'convocatoria_pdf.required' => 'La convocatoria oficial en PDF es obligatoria.',
            'convocatoria_pdf.mimes' => 'La convocatoria debe ser un archivo PDF.',
            'motivo.required' => 'El motivo del registro es obligatorio.',
            'motivo.string' => 'El motivo del registro debe ser un texto válido.',
        ];
    }
}
