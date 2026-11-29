<?php

namespace App\Http\Controllers;

use App\Http\Requests\ResolverRecursoInconformidadRequest;
use App\Http\Requests\StoreApelacionSegundaInstanciaRequest;
use App\Http\Requests\StoreInconformidadRequest;
use App\Models\Club;
use App\Models\RecursoInconformidad;
use App\Models\User;
use App\Services\RecursoInconformidadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Controlador para inconformidades ante Comisión Disciplinaria (HU-048 / 1.ª instancia)
 * y recursos de segunda instancia (HU-049 / RF-10.5).
 */
class RecursoInconformidadController extends Controller
{
    /** @var array<string, string> */
    private const TIPOS_ARCHIVO = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
    ];

    public function __construct(
        private readonly RecursoInconformidadService $recursoService,
    ) {
    }

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', RecursoInconformidad::class);

        $validated = $request->validate([
            'instancia' => ['bail', 'nullable', 'string', 'in:primera,segunda'],
            'estado' => ['bail', 'nullable', 'string', 'in:Pendiente,Admitido,Rechazado'],
            'buscar' => ['bail', 'nullable', 'string', 'max:100'],
        ], [
            'instancia.string' => 'La instancia del filtro debe ser texto válido.',
            'instancia.in' => 'La instancia seleccionada no es válida.',
            'estado.string' => 'El estado del filtro debe ser texto válido.',
            'estado.in' => 'El estado seleccionado no es válido.',
            'buscar.string' => 'El texto de búsqueda no es válido.',
            'buscar.max' => 'La búsqueda no debe superar los 100 caracteres.',
        ]);

        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);

        $query = RecursoInconformidad::query()
            ->with([
                'clubApelante:id,nombre',
                'partido.local:id,nombre',
                'partido.visitante:id,nombre',
                'sancion.persona:id,nombre,apellidos',
                'recursoOrigen:id,folio',
                'recursoSegundaInstancia:id,folio,estado,recurso_origen_id',
            ]);

        if (
            ! $usuario->hasRole('Administrador General')
            && ! $usuario->can('disciplina.inconformidades.resolver')
            && ! $usuario->can('disciplina.recursos.resolver')
            && ! $usuario->can('disciplina.expedientes')
            && $usuario->hasAnyRole(['Delegado del Club', 'Presidente del Club'])
        ) {
            $query->where('club_apelante_id', (int) $usuario->club_id);
        }

        $instanciaFiltro = $validated['instancia'] ?? '';
        if ($instanciaFiltro !== '') {
            $query->where('instancia', $instanciaFiltro);
        }

        $estadoFiltro = $validated['estado'] ?? '';
        if ($estadoFiltro !== '') {
            $query->where('estado', $estadoFiltro);
        }

        $buscar = trim((string) ($validated['buscar'] ?? ''));
        if ($buscar !== '') {
            $like = '%'.$buscar.'%';
            $query->where(function ($sub) use ($like): void {
                $sub->where('folio', 'like', $like)
                    ->orWhere('fundamentos', 'like', $like)
                    ->orWhere('resolucion', 'like', $like)
                    ->orWhereHas('clubApelante', fn ($q) => $q->where('nombre', 'like', $like));
            });
        }

        $recursos = $query->orderByDesc('id')->paginate(15)->withQueryString();

        return view('disciplina.inconformidades.index', [
            'recursos' => $recursos,
            'instanciaFiltro' => $instanciaFiltro,
            'estadoFiltro' => $estadoFiltro,
            'buscar' => $buscar,
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', RecursoInconformidad::class);

        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);

        $partidos = $this->recursoService->partidosImpugnablesParaUsuario($usuario);
        $sanciones = $this->recursoService->sancionesImpugnablesParaUsuario($usuario);
        $clubes = $usuario->club_id === null
            ? Club::query()->orderBy('nombre')->get(['id', 'nombre'])
            : Club::query()->whereKey($usuario->club_id)->get(['id', 'nombre']);

        return view('disciplina.inconformidades.create', [
            'partidos' => $partidos,
            'sanciones' => $sanciones,
            'clubes' => $clubes,
            'motivos' => RecursoInconformidad::MOTIVOS_PRIMERA_INSTANCIA,
            'partidoPreseleccionado' => $request->integer('partido_id') ?: null,
            'sancionPreseleccionada' => $request->integer('sancion_id') ?: null,
            'plazoHoras' => (int) config('disciplina.plazo_presentacion_inconformidad_horas', 48),
            'montoFianzaSugerido' => (float) config('disciplina.monto_fianza_sugerido', 500.00),
            'requiereFianza' => (bool) config('disciplina.requiere_comprobante_fianza', true),
        ]);
    }

    public function store(StoreInconformidadRequest $request): RedirectResponse
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);

        $evidencia = $request->file('evidencia_pdf');
        $fianza = $request->file('comprobante_fianza');

        /** @var array{partido_id?: int|string|null, sancion_id?: int|string|null, club_apelante_id?: int|string|null, motivo_impugnacion: string, fundamentos: string, monto_fianza?: float|string|null, referencia_fianza?: string|null} $datos */
        $datos = $request->validated();

        $recurso = $this->recursoService->registrarInconformidad(
            $datos,
            $evidencia instanceof UploadedFile ? $evidencia : null,
            $fianza instanceof UploadedFile ? $fianza : null,
            $usuario
        );

        return redirect()
            ->route('disciplina.inconformidades.show', $recurso)
            ->with('success', "Inconformidad {$recurso->folio} registrada en primera instancia con evidencia y comprobante de fianza.");
    }

    public function show(RecursoInconformidad $recurso): View
    {
        Gate::authorize('view', $recurso);

        $expedienteImpugnacion = $this->recursoService->obtenerExpedienteImpugnacion($recurso);

        return view('disciplina.inconformidades.show', [
            'recursoActual' => $recurso,
            'inconformidadOriginal' => $expedienteImpugnacion['inconformidadOriginal'],
            'recursoSegundaInstancia' => $expedienteImpugnacion['recursoSegundaInstancia'],
            'historial' => $expedienteImpugnacion['historial'],
            'plazoApelacionHoras' => (int) config('disciplina.plazo_apelacion_segunda_instancia_horas', 72),
        ]);
    }

    public function resolverPrimera(ResolverRecursoInconformidadRequest $request, RecursoInconformidad $recurso): RedirectResponse
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);

        /** @var array{estado: string, resolucion: string, anular_sancion_vinculada?: bool|int|string|null} $datos */
        $datos = $request->validated();
        $resuelto = $this->recursoService->resolverPrimeraInstancia($recurso, $datos, $usuario);

        return redirect()
            ->route('disciplina.inconformidades.show', $resuelto)
            ->with('success', "Resolución de primera instancia ({$resuelto->estado}) registrada en el historial inmutable.");
    }

    public function apelar(StoreApelacionSegundaInstanciaRequest $request, RecursoInconformidad $recurso): RedirectResponse
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);

        $evidencia = $request->file('evidencia_pdf');

        /** @var array{fundamentos: string} $datos */
        $datos = $request->validated();
        $segunda = $this->recursoService->registrarRecursoSegundaInstancia(
            $recurso,
            $datos,
            $evidencia instanceof UploadedFile ? $evidencia : null,
            $usuario
        );

        return redirect()
            ->route('disciplina.inconformidades.show', $segunda)
            ->with('success', "Recurso de segunda instancia {$segunda->folio} presentado ante la instancia superior.");
    }

    public function resolverSegunda(ResolverRecursoInconformidadRequest $request, RecursoInconformidad $recurso): RedirectResponse
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);

        /** @var array{estado: string, resolucion: string, revocar_sancion_vinculada?: bool|int|string|null} $datos */
        $datos = $request->validated();
        $resuelto = $this->recursoService->resolverSegundaInstancia($recurso, $datos, $usuario);

        return redirect()
            ->route('disciplina.inconformidades.show', $resuelto)
            ->with('success', "Recurso de segunda instancia resuelto ({$resuelto->estado}) y asentado en el historial inmutable.");
    }

    public function evidencia(RecursoInconformidad $recurso): StreamedResponse
    {
        Gate::authorize('view', $recurso);

        return $this->descargarArchivoPrivado(
            (string) $recurso->evidencia_pdf,
            'inconformidades/evidencias/',
            "evidencia-{$recurso->folio}"
        );
    }

    public function fianza(RecursoInconformidad $recurso): StreamedResponse
    {
        Gate::authorize('view', $recurso);

        return $this->descargarArchivoPrivado(
            (string) $recurso->comprobante_fianza,
            'inconformidades/fianzas/',
            "fianza-{$recurso->folio}"
        );
    }

    private function descargarArchivoPrivado(string $ruta, string $prefijoPermitido, string $nombreBase): StreamedResponse
    {
        $disco = Storage::disk('local');
        $extension = Str::lower(pathinfo($ruta, PATHINFO_EXTENSION));

        if (! Str::startsWith($ruta, $prefijoPermitido) || ! isset(self::TIPOS_ARCHIVO[$extension]) || ! $disco->exists($ruta)) {
            abort(404, 'El documento solicitado no se encuentra disponible.');
        }

        return $disco->download(
            $ruta,
            "{$nombreBase}.{$extension}",
            [
                'Content-Type' => self::TIPOS_ARCHIVO[$extension],
                'X-Content-Type-Options' => 'nosniff',
                'X-Robots-Tag' => 'noindex, nofollow',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }
}
