<?php

namespace App\Services;

use App\Models\Club;
use App\Models\HistorialRecursoInconformidad;
use App\Models\Jugador;
use App\Models\Partido;
use App\Models\RecursoInconformidad;
use App\Models\Sancion;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Gestión transaccional de inconformidades en primera instancia (HU-048)
 * y recursos de segunda instancia (HU-049) con historial inmutable (RF-10.5).
 */
class RecursoInconformidadService
{
    public function __construct(
        private readonly AuditService $auditService,
        private readonly VigenciaSancionService $vigenciaService,
    ) {
    }

    /**
     * Registra una inconformidad en primera instancia ante la Comisión Disciplinaria (HU-048 CA1).
     *
     * @param  array{
     *     partido_id?: int|string|null,
     *     sancion_id?: int|string|null,
     *     club_apelante_id?: int|string|null,
     *     motivo_impugnacion: string,
     *     fundamentos: string,
     *     monto_fianza?: float|string|null,
     *     referencia_fianza?: string|null
     * }  $datos
     */
    public function registrarInconformidad(
        array $datos,
        ?UploadedFile $evidencia,
        ?UploadedFile $comprobanteFianza,
        User $usuario
    ): RecursoInconformidad {
        $clubApelanteId = $this->resolverClubApelanteId($datos, $usuario);
        $motivoImpugnacion = (string) $datos['motivo_impugnacion'];

        if (! array_key_exists($motivoImpugnacion, RecursoInconformidad::MOTIVOS_PRIMERA_INSTANCIA)) {
            throw ValidationException::withMessages([
                'motivo_impugnacion' => 'El motivo de impugnación seleccionado no es válido.',
            ]);
        }

        $partidoId = ! empty($datos['partido_id']) ? (int) $datos['partido_id'] : null;
        $sancionId = ! empty($datos['sancion_id']) ? (int) $datos['sancion_id'] : null;

        if ($partidoId === null && $sancionId === null) {
            throw ValidationException::withMessages([
                'partido_id' => 'Debe seleccionar un partido o una sanción disciplinaria para impugnar.',
            ]);
        }

        if (! $evidencia instanceof UploadedFile) {
            throw ValidationException::withMessages([
                'evidencia_pdf' => 'La evidencia documental de respaldo es obligatoria para presentar la inconformidad.',
            ]);
        }

        $requiereFianza = (bool) config('disciplina.requiere_comprobante_fianza', true);
        if ($requiereFianza && ! $comprobanteFianza instanceof UploadedFile) {
            throw ValidationException::withMessages([
                'comprobante_fianza' => 'El comprobante de fianza es obligatorio para registrar la inconformidad ante la Comisión Disciplinaria.',
            ]);
        }

        $rutaEvidencia = null;
        $rutaFianza = null;

        try {
            return $this->auditService->conMotivo(
                'Registro de inconformidad de primera instancia ante la Comisión Disciplinaria (HU-048 / RF-10.5).',
                function () use (
                    $datos,
                    $clubApelanteId,
                    $motivoImpugnacion,
                    $partidoId,
                    $sancionId,
                    $evidencia,
                    $comprobanteFianza,
                    $usuario,
                    &$rutaEvidencia,
                    &$rutaFianza
                ): RecursoInconformidad {
                    $partido = null;
                    $sancion = null;
                    $expedienteId = null;

                    $partidoSolicitadoExplicito = $partidoId !== null;

                    if ($sancionId !== null) {
                        $sancion = Sancion::query()
                            ->with([
                                'expediente.partido.local',
                                'expediente.partido.visitante',
                                'expediente.partido.jornada.grupo.temporada',
                                'expediente.partido.jornada.grupo.categoria.temporada',
                                'equipo',
                            ])
                            ->lockForUpdate()
                            ->findOrFail($sancionId);

                        if (! $this->sancionPerteneceAClub($sancion, $clubApelanteId)) {
                            throw ValidationException::withMessages([
                                'sancion_id' => 'Solo puede impugnar sanciones que involucren directamente a su club.',
                            ]);
                        }

                        $expedienteId = $sancion->expediente_id;
                        $partidoId ??= $sancion->expediente->partido_id;
                    }

                    if ($partidoId !== null) {
                        $partido = Partido::query()
                            ->with(['local', 'visitante', 'jornada.grupo.temporada', 'jornada.grupo.categoria.temporada'])
                            ->lockForUpdate()
                            ->findOrFail($partidoId);

                        $clubesPartido = array_filter([
                            $partido->local?->club_id !== null ? (int) $partido->local->club_id : null,
                            $partido->visitante?->club_id !== null ? (int) $partido->visitante->club_id : null,
                        ]);

                        if (! in_array($clubApelanteId, $clubesPartido, true)) {
                            throw ValidationException::withMessages([
                                'partido_id' => 'El partido seleccionado no involucra a ningún equipo de su club.',
                            ]);
                        }

                        if ($sancion !== null && $sancion->expediente->partido_id !== null && (int) $sancion->expediente->partido_id !== $partido->id) {
                            throw ValidationException::withMessages([
                                'sancion_id' => 'La sanción seleccionada no corresponde al partido impugnado.',
                            ]);
                        }

                        if ($sancion === null && ! in_array($partido->estado, [Partido::ESTADO_FINALIZADO, Partido::ESTADO_SUSPENDIDO], true)) {
                            throw ValidationException::withMessages([
                                'partido_id' => 'Solo se pueden impugnar partidos ya celebrados (finalizados o suspendidos).',
                            ]);
                        }

                        if ($sancion === null && $partido->fecha_partido !== null && $partido->fecha_partido->toDateString() > now(RecursoInconformidad::ZONA_HORARIA)->toDateString()) {
                            throw ValidationException::withMessages([
                                'partido_id' => 'No se pueden impugnar partidos programados a una fecha futura que aún no se disputan.',
                            ]);
                        }

                        $grupo = $partido->jornada->grupo;
                        $temporada = $grupo->temporada ?? $grupo->categoria?->temporada;
                        if ($temporada !== null && $temporada->estado === 'cerrada') {
                            throw ValidationException::withMessages([
                                'partido_id' => 'La temporada del partido está cerrada: no admite nuevas inconformidades.',
                            ]);
                        }
                    }

                    $this->validarPlazoPresentacion($partido, $sancion, $motivoImpugnacion, $partidoSolicitadoExplicito);

                    $duplicada = RecursoInconformidad::query()
                        ->where('club_apelante_id', $clubApelanteId)
                        ->where('instancia', RecursoInconformidad::INSTANCIA_PRIMERA)
                        ->where('estado', RecursoInconformidad::ESTADO_PENDIENTE)
                        ->when($sancionId !== null && $motivoImpugnacion === 'sancion', fn ($q) => $q->where('sancion_id', $sancionId))
                        ->when(
                            ! ($sancionId !== null && $motivoImpugnacion === 'sancion'),
                            fn ($q) => $partidoId !== null
                                ? $q->where('partido_id', $partidoId)->where('motivo_impugnacion', $motivoImpugnacion)
                                : $q->where('sancion_id', $sancionId)
                        )
                        ->exists();

                    if ($duplicada) {
                        throw ValidationException::withMessages([
                            'motivo_impugnacion' => 'Ya existe una inconformidad pendiente en primera instancia para este mismo hecho y motivo.',
                        ]);
                    }

                    $rutaEvidencia = $evidencia->store('inconformidades/evidencias', 'local');
                    if ($rutaEvidencia === false) {
                        throw new RuntimeException('No fue posible almacenar el archivo de evidencia.');
                    }

                    if ($comprobanteFianza instanceof UploadedFile) {
                        $rutaFianza = $comprobanteFianza->store('inconformidades/fianzas', 'local');
                        if ($rutaFianza === false) {
                            throw new RuntimeException('No fue posible almacenar el comprobante de fianza.');
                        }
                    }

                    $montoFianza = isset($datos['monto_fianza']) && $datos['monto_fianza'] !== ''
                        ? number_format((float) $datos['monto_fianza'], 2, '.', '')
                        : null;

                    $recurso = RecursoInconformidad::query()->create([
                        'folio' => null,
                        'sancion_id' => $sancionId,
                        'partido_id' => $partidoId,
                        'expediente_id' => $expedienteId,
                        'club_apelante_id' => $clubApelanteId,
                        'instancia' => RecursoInconformidad::INSTANCIA_PRIMERA,
                        'recurso_origen_id' => null,
                        'motivo_impugnacion' => $motivoImpugnacion,
                        'fundamentos' => trim((string) $datos['fundamentos']),
                        'evidencia_pdf' => $rutaEvidencia,
                        'comprobante_fianza' => $rutaFianza,
                        'monto_fianza' => $montoFianza,
                        'referencia_fianza' => isset($datos['referencia_fianza']) && trim((string) $datos['referencia_fianza']) !== ''
                            ? trim((string) $datos['referencia_fianza'])
                            : null,
                        'estado' => RecursoInconformidad::ESTADO_PENDIENTE,
                        'presentado_por_usuario_id' => $usuario->id,
                        'presentado_en' => now(),
                    ]);

                    $folio = sprintf('INC-%d-%04d', now(RecursoInconformidad::ZONA_HORARIA)->year, $recurso->id);
                    $recurso->update(['folio' => $folio]);

                    HistorialRecursoInconformidad::query()->create([
                        'recurso_id' => $recurso->id,
                        'recurso_original_id' => $recurso->id,
                        'instancia' => RecursoInconformidad::INSTANCIA_PRIMERA,
                        'tipo_evento' => 'presentacion_primera_instancia',
                        'estado_anterior' => null,
                        'estado_nuevo' => RecursoInconformidad::ESTADO_PENDIENTE,
                        'detalle' => 'Inconformidad registrada en primera instancia ('.RecursoInconformidad::ETIQUETAS_MOTIVO[$motivoImpugnacion].').',
                        'usuario_id' => $usuario->id,
                        'rol_usuario' => $usuario->hasRole('Delegado del Club') ? 'Delegado del Club' : ($usuario->getRoleNames()->first() ?? 'Delegado del Club'),
                    ]);

                    return $recurso->fresh([
                        'clubApelante',
                        'partido.local',
                        'partido.visitante',
                        'sancion',
                        'historialUnificado',
                    ]) ?? $recurso;
                }
            );
        } catch (Throwable $excepcion) {
            foreach ([$rutaEvidencia, $rutaFianza] as $ruta) {
                if (is_string($ruta)) {
                    Storage::disk('local')->delete($ruta);
                }
            }

            throw $excepcion;
        }
    }

    /**
     * Resuelve en primera instancia una inconformidad (Tribunal de Penas) dejando constancia inmutable (HU-048 CA2).
     *
     * @param  array{estado: string, resolucion: string, anular_sancion_vinculada?: bool|int|string|null}  $datos
     */
    public function resolverPrimeraInstancia(
        RecursoInconformidad $recurso,
        array $datos,
        User $usuario
    ): RecursoInconformidad {
        return $this->resolverInstancia(
            recurso: $recurso,
            instanciaEsperada: RecursoInconformidad::INSTANCIA_PRIMERA,
            datos: $datos,
            claveRevocacionSancion: 'anular_sancion_vinculada',
            usuario: $usuario,
            cargoPorDefecto: 'Tribunal de Penas',
            tipoEventoHistorial: 'resolucion_primera_instancia',
            motivoAuditoria: "Resolución en primera instancia de la inconformidad {$recurso->folio} ({$datos['estado']}) (HU-048 CA2).",
            relacionesFrescas: ['historialUnificado', 'resueltoPor'],
        );
    }

    /**
     * Registra un recurso de segunda instancia cuando la Comisión Disciplinaria falló en contra del club (HU-049 CA1).
     *
     * @param  array{fundamentos: string}  $datos
     */
    public function registrarRecursoSegundaInstancia(
        RecursoInconformidad $inconformidadOriginal,
        array $datos,
        ?UploadedFile $evidenciaAdicional,
        User $usuario
    ): RecursoInconformidad {
        $rutaEvidencia = null;

        try {
            return $this->auditService->conMotivo(
                "Interposición de recurso de segunda instancia sobre {$inconformidadOriginal->folio} (HU-049 CA1).",
                function () use ($inconformidadOriginal, $datos, $evidenciaAdicional, $usuario, &$rutaEvidencia): RecursoInconformidad {
                    $origen = RecursoInconformidad::query()
                        ->with([
                            'partido.jornada.grupo.temporada',
                            'partido.jornada.grupo.categoria.temporada',
                            'sancion.expediente.partido.jornada.grupo.temporada',
                            'sancion.expediente.partido.jornada.grupo.categoria.temporada',
                        ])
                        ->lockForUpdate()
                        ->findOrFail($inconformidadOriginal->id);

                    if (! $origen->esPrimeraInstancia()) {
                        throw ValidationException::withMessages([
                            'recurso' => 'Solo una inconformidad resuelta en primera instancia puede apelarse en segunda instancia.',
                        ]);
                    }

                    if ($origen->estado !== RecursoInconformidad::ESTADO_RECHAZADO) {
                        throw ValidationException::withMessages([
                            'recurso' => 'Solo procede el recurso de segunda instancia cuando la Comisión Disciplinaria falló en contra del club (estado Rechazado).',
                        ]);
                    }

                    if ($origen->recursoSegundaInstancia()->exists()) {
                        throw ValidationException::withMessages([
                            'recurso' => 'Ya existe un recurso de segunda instancia registrado para esta inconformidad.',
                        ]);
                    }

                    if ($usuario->hasAnyRole(['Delegado del Club', 'Presidente del Club']) && (int) $usuario->club_id !== (int) $origen->club_apelante_id) {
                        throw ValidationException::withMessages([
                            'recurso' => 'Solo el club afectado puede presentar el recurso de segunda instancia.',
                        ]);
                    }

                    $temporada = $origen->temporadaRelacionada();
                    if ($temporada !== null && $temporada->estado === 'cerrada') {
                        throw ValidationException::withMessages([
                            'temporada' => 'No se pueden interponer recursos cuando la temporada ya se encuentra cerrada.',
                        ]);
                    }

                    $plazoApelacion = (int) config('disciplina.plazo_apelacion_segunda_instancia_horas', 0);
                    if ($origen->plazoApelacionVencido()) {
                        throw ValidationException::withMessages([
                            'fundamentos' => "El plazo reglamentario de {$plazoApelacion} horas para apelar en segunda instancia ya venció.",
                        ]);
                    }

                    if ($evidenciaAdicional instanceof UploadedFile) {
                        $rutaEvidencia = $evidenciaAdicional->store('inconformidades/evidencias', 'local');
                        if ($rutaEvidencia === false) {
                            throw new RuntimeException('No fue posible almacenar la evidencia adicional de apelación.');
                        }
                    }

                    $segunda = RecursoInconformidad::query()->create([
                        'folio' => null,
                        'sancion_id' => $origen->sancion_id,
                        'partido_id' => $origen->partido_id,
                        'expediente_id' => $origen->expediente_id,
                        'club_apelante_id' => $origen->club_apelante_id,
                        'instancia' => RecursoInconformidad::INSTANCIA_SEGUNDA,
                        'recurso_origen_id' => $origen->id,
                        'motivo_impugnacion' => RecursoInconformidad::MOTIVO_SEGUNDA_INSTANCIA,
                        'fundamentos' => trim((string) $datos['fundamentos']),
                        'evidencia_pdf' => $rutaEvidencia,
                        'comprobante_fianza' => $origen->comprobante_fianza,
                        'monto_fianza' => $origen->monto_fianza,
                        'referencia_fianza' => $origen->referencia_fianza,
                        'estado' => RecursoInconformidad::ESTADO_PENDIENTE,
                        'presentado_por_usuario_id' => $usuario->id,
                        'presentado_en' => now(),
                    ]);

                    $folio = sprintf('REC-%d-%04d', now(RecursoInconformidad::ZONA_HORARIA)->year, $segunda->id);
                    $segunda->update(['folio' => $folio]);

                    HistorialRecursoInconformidad::query()->create([
                        'recurso_id' => $segunda->id,
                        'recurso_original_id' => $origen->id,
                        'instancia' => RecursoInconformidad::INSTANCIA_SEGUNDA,
                        'tipo_evento' => 'presentacion_segunda_instancia',
                        'estado_anterior' => RecursoInconformidad::ESTADO_RECHAZADO,
                        'estado_nuevo' => RecursoInconformidad::ESTADO_PENDIENTE,
                        'detalle' => 'Recurso de apelación en segunda instancia presentado contra la resolución de '.$origen->folio.'.',
                        'usuario_id' => $usuario->id,
                        'rol_usuario' => $usuario->getRoleNames()->first() ?? 'Delegado del Club',
                    ]);

                    return $segunda->fresh(['recursoOrigen', 'clubApelante', 'historialUnificado']) ?? $segunda;
                }
            );
        } catch (Throwable $excepcion) {
            if (is_string($rutaEvidencia)) {
                Storage::disk('local')->delete($rutaEvidencia);
            }

            throw $excepcion;
        }
    }

    /**
     * Resuelve en segunda instancia un recurso de apelación (Presidente / instancia superior) dejando historial inmutable (HU-049 CA2).
     *
     * @param  array{estado: string, resolucion: string, revocar_sancion_vinculada?: bool|int|string|null}  $datos
     */
    public function resolverSegundaInstancia(
        RecursoInconformidad $recurso,
        array $datos,
        User $usuario
    ): RecursoInconformidad {
        return $this->resolverInstancia(
            recurso: $recurso,
            instanciaEsperada: RecursoInconformidad::INSTANCIA_SEGUNDA,
            datos: $datos,
            claveRevocacionSancion: 'revocar_sancion_vinculada',
            usuario: $usuario,
            cargoPorDefecto: 'Presidente',
            tipoEventoHistorial: 'resolucion_segunda_instancia',
            motivoAuditoria: "Resolución definitiva en segunda instancia del recurso {$recurso->folio} ({$datos['estado']}) (HU-049 CA2).",
            relacionesFrescas: ['recursoOrigen', 'resueltoPor'],
        );
    }

    /**
     * Consulta unificada de primera instancia, segunda instancia e historial inmutable completo (HU-048 CA2 / HU-049 CA2).
     *
     * @return array{
     *     inconformidadOriginal: RecursoInconformidad,
     *     recursoSegundaInstancia: RecursoInconformidad|null,
     *     historial: Collection<int, HistorialRecursoInconformidad>
     * }
     */
    public function obtenerExpedienteImpugnacion(RecursoInconformidad $recurso): array
    {
        $recurso->loadMissing([
            'recursoOrigen',
            'recursoSegundaInstancia.presentadoPor',
            'recursoSegundaInstancia.resueltoPor',
        ]);

        $original = $recurso->recursoOrigen ?? $recurso;
        $original->loadMissing([
            'clubApelante',
            'partido.local',
            'partido.visitante',
            'partido.jornada.grupo.temporada',
            'partido.jornada.grupo.categoria.temporada',
            'expediente',
            'sancion.persona',
            'sancion.equipo',
            'sancion.expediente.partido.jornada.grupo.temporada',
            'sancion.expediente.partido.jornada.grupo.categoria.temporada',
            'presentadoPor',
            'resueltoPor',
            'recursoSegundaInstancia.presentadoPor',
            'recursoSegundaInstancia.resueltoPor',
        ]);
        $segunda = $original->recursoSegundaInstancia;

        $idsRelacionados = array_values(array_filter([$original->id, $segunda?->id]));

        $historial = HistorialRecursoInconformidad::query()
            ->with('usuario:id,name')
            ->where(function ($query) use ($original, $idsRelacionados): void {
                $query->where('recurso_original_id', $original->id)
                    ->orWhereIn('recurso_id', $idsRelacionados);
            })
            ->orderBy('id')
            ->get();

        return [
            'inconformidadOriginal' => $original,
            'recursoSegundaInstancia' => $segunda,
            'historial' => $historial,
        ];
    }

    /**
     * Partidos jugables/impugnables del club para el formulario de creación (HU-048).
     *
     * @return Collection<int, Partido>
     */
    public function partidosImpugnablesParaUsuario(User $usuario): Collection
    {
        $hoy = now(RecursoInconformidad::ZONA_HORARIA)->toDateString();

        $query = Partido::query()
            ->with(['local:id,nombre,club_id', 'visitante:id,nombre,club_id', 'jornada:id,numero_jornada'])
            ->whereIn('estado', [Partido::ESTADO_FINALIZADO, Partido::ESTADO_SUSPENDIDO])
            ->whereDate('fecha_partido', '<=', $hoy)
            ->orderByDesc('fecha_partido')
            ->orderByDesc('id');

        if ($usuario->club_id !== null) {
            $clubId = (int) $usuario->club_id;
            $query->where(function ($sub) use ($clubId): void {
                $sub->whereHas('local', fn ($q) => $q->where('club_id', $clubId))
                    ->orWhereHas('visitante', fn ($q) => $q->where('club_id', $clubId));
            });
        }

        return $query->limit(60)->get();
    }

    /**
     * Sanciones vigentes o recientes relacionadas con el club del usuario para impugnar (HU-048 / RF-10.5).
     *
     * @return Collection<int, Sancion>
     */
    public function sancionesImpugnablesParaUsuario(User $usuario): Collection
    {
        $query = Sancion::query()
            ->with(['persona:id,nombre,apellidos', 'equipo:id,nombre,club_id', 'expediente.partido.local', 'expediente.partido.visitante'])
            ->orderByDesc('id');

        if ($usuario->club_id !== null) {
            $clubId = (int) $usuario->club_id;
            $query->where(function ($sub) use ($clubId): void {
                $sub->whereHas('equipo', fn ($q) => $q->where('club_id', $clubId))
                    ->orWhereHas('expediente.partido.local', fn ($q) => $q->where('club_id', $clubId))
                    ->orWhereHas('expediente.partido.visitante', fn ($q) => $q->where('club_id', $clubId))
                    ->orWhereHas('persona.inscripciones', fn ($iq) => $iq->where('estado_elegibilidad', '!=', 'Baja')->whereHas('equipo', fn ($q) => $q->where('club_id', $clubId)));
            });
        }

        return $query->limit(60)->get();
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function resolverClubApelanteId(array $datos, User $usuario): int
    {
        if ($usuario->club_id !== null) {
            return (int) $usuario->club_id;
        }

        $clubId = ! empty($datos['club_apelante_id']) ? (int) $datos['club_apelante_id'] : 0;
        if ($clubId <= 0 || ! Club::query()->whereKey($clubId)->exists()) {
            throw ValidationException::withMessages([
                'club_apelante_id' => 'Debe indicar el club apelante que presenta la inconformidad.',
            ]);
        }

        return $clubId;
    }

    private function sancionPerteneceAClub(Sancion $sancion, int $clubId): bool
    {
        if ($sancion->equipo?->club_id !== null && (int) $sancion->equipo->club_id === $clubId) {
            return true;
        }

        $partido = $sancion->expediente->partido;
        if ($partido !== null) {
            if (
                ($partido->local !== null && (int) $partido->local->club_id === $clubId)
                || ($partido->visitante !== null && (int) $partido->visitante->club_id === $clubId)
            ) {
                return true;
            }
        }

        if ($sancion->persona_id !== null) {
            return Jugador::query()
                ->where('persona_id', $sancion->persona_id)
                ->whereHas('equipo', fn ($q) => $q->where('club_id', $clubId))
                ->exists();
        }

        return false;
    }

    /**
     * Ejecuta transaccionalmente la resolución inmutable de 1.ª o 2.ª instancia y asienta historial/revocación.
     *
     * @param  array<string, mixed>  $datos
     * @param  list<string>  $relacionesFrescas
     */
    private function resolverInstancia(
        RecursoInconformidad $recurso,
        string $instanciaEsperada,
        array $datos,
        string $claveRevocacionSancion,
        User $usuario,
        string $cargoPorDefecto,
        string $tipoEventoHistorial,
        string $motivoAuditoria,
        array $relacionesFrescas
    ): RecursoInconformidad {
        $nuevoEstado = (string) ($datos['estado'] ?? '');
        if (! in_array($nuevoEstado, [RecursoInconformidad::ESTADO_ADMITIDO, RecursoInconformidad::ESTADO_RECHAZADO], true)) {
            throw ValidationException::withMessages([
                'estado' => 'La resolución debe indicar si el recurso fue Admitido o Rechazado.',
            ]);
        }

        $textoResolucion = trim((string) ($datos['resolucion'] ?? ''));

        return $this->auditService->conMotivo(
            $motivoAuditoria,
            function () use (
                $recurso,
                $instanciaEsperada,
                $nuevoEstado,
                $textoResolucion,
                $datos,
                $claveRevocacionSancion,
                $usuario,
                $cargoPorDefecto,
                $tipoEventoHistorial,
                $relacionesFrescas
            ): RecursoInconformidad {
                $bloqueado = RecursoInconformidad::query()
                    ->with([
                        'recursoOrigen',
                        'partido.jornada.grupo.temporada',
                        'partido.jornada.grupo.categoria.temporada',
                        'expediente.partido.jornada.grupo.temporada',
                        'expediente.partido.jornada.grupo.categoria.temporada',
                        'sancion.expediente.partido.jornada.grupo.temporada',
                        'sancion.expediente.partido.jornada.grupo.categoria.temporada',
                    ])
                    ->lockForUpdate()
                    ->findOrFail($recurso->id);

                if ($bloqueado->instancia !== $instanciaEsperada) {
                    throw ValidationException::withMessages([
                        'recurso' => 'Este registro no corresponde a la instancia indicada para resolución.',
                    ]);
                }

                if ($bloqueado->estaResuelto()) {
                    throw ValidationException::withMessages([
                        'estado' => 'Este registro ya fue resuelto y su dictamen es inmutable.',
                    ]);
                }

                if (
                    $instanciaEsperada === RecursoInconformidad::INSTANCIA_SEGUNDA
                    && $bloqueado->recursoOrigen !== null
                    && $bloqueado->recursoOrigen->resuelto_por_usuario_id !== null
                    && (int) $bloqueado->recursoOrigen->resuelto_por_usuario_id === (int) $usuario->id
                ) {
                    throw ValidationException::withMessages([
                        'recurso' => 'La misma persona que resolvió la primera instancia no puede resolver el recurso en segunda instancia.',
                    ]);
                }

                $temporada = $bloqueado->temporadaRelacionada();
                if ($temporada !== null && $temporada->estado === 'cerrada') {
                    throw ValidationException::withMessages([
                        'temporada' => 'No se pueden emitir resoluciones cuando la temporada ya se encuentra cerrada.',
                    ]);
                }

                $cargo = match ($instanciaEsperada) {
                    RecursoInconformidad::INSTANCIA_PRIMERA => $usuario->hasRole('Tribunal de Penas')
                        ? 'Tribunal de Penas'
                        : ($usuario->hasRole('Administrador General') ? 'Administrador General' : $cargoPorDefecto),
                    RecursoInconformidad::INSTANCIA_SEGUNDA => $usuario->hasRole('Presidente')
                        ? 'Presidente'
                        : ($usuario->hasRole('Administrador General') ? 'Administrador General' : $cargoPorDefecto),
                    default => $cargoPorDefecto,
                };

                $bloqueado->update([
                    'estado' => $nuevoEstado,
                    'resolucion' => $textoResolucion,
                    'resuelto_por_usuario_id' => $usuario->id,
                    'resuelto_por_cargo' => $cargo,
                    'resuelto_en' => now(),
                ]);

                $detalleHistorial = $textoResolucion;
                if (
                    $nuevoEstado === RecursoInconformidad::ESTADO_ADMITIDO
                    && ! empty($datos[$claveRevocacionSancion])
                    && $bloqueado->sancion !== null
                ) {
                    $cancelada = $this->vigenciaService->cancelarSancionPorRecurso(
                        $bloqueado->sancion,
                        "Cancelación de sanción #{$bloqueado->sancion->id} por resolución favorable de {$bloqueado->folio}."
                    );

                    if ($cancelada) {
                        $detalleHistorial .= "\n\n[Efecto disciplinario] Sanción #{$bloqueado->sancion->id} cancelada y retirada del boletín oficial.";
                    }
                }

                HistorialRecursoInconformidad::query()->create([
                    'recurso_id' => $bloqueado->id,
                    'recurso_original_id' => $bloqueado->recurso_origen_id ?? $bloqueado->id,
                    'instancia' => $instanciaEsperada,
                    'tipo_evento' => $tipoEventoHistorial,
                    'estado_anterior' => RecursoInconformidad::ESTADO_PENDIENTE,
                    'estado_nuevo' => $nuevoEstado,
                    'detalle' => $detalleHistorial,
                    'usuario_id' => $usuario->id,
                    'rol_usuario' => $cargo,
                ]);

                return $bloqueado->fresh($relacionesFrescas) ?? $bloqueado;
            }
        );
    }

    private function validarPlazoPresentacion(
        ?Partido $partido,
        ?Sancion $sancion,
        string $motivoImpugnacion,
        bool $partidoSolicitadoExplicito
    ): void {
        $plazoHoras = (int) config('disciplina.plazo_presentacion_inconformidad_horas', 0);
        if ($plazoHoras <= 0) {
            return;
        }

        // Cuando se impugna una sanción recién dictaminada/validada (aunque el partido ocurriera antes),
        // se toma la fecha de emisión/validación de la sanción si es posterior al encuentro.
        $fechaReferencia = null;

        if ($partido !== null && $partido->fecha_partido !== null) {
            $hora = is_string($partido->hora_partido) && trim($partido->hora_partido) !== ''
                ? substr(trim($partido->hora_partido), 0, 8)
                : '23:59:59';

            $fechaReferencia = Carbon::parse($partido->fecha_partido->toDateString().' '.$hora, RecursoInconformidad::ZONA_HORARIA);
        }

        if ($sancion !== null && ($motivoImpugnacion === 'sancion' || ! $partidoSolicitadoExplicito)) {
            $emisionSancion = ($sancion->fecha_validacion ?? $sancion->created_at)?->copy()->timezone(RecursoInconformidad::ZONA_HORARIA);
            if ($emisionSancion !== null && ($fechaReferencia === null || $emisionSancion->greaterThan($fechaReferencia))) {
                $fechaReferencia = $emisionSancion;
            }
        }

        if ($fechaReferencia === null) {
            return;
        }

        $limite = $fechaReferencia->copy()->addHours($plazoHoras);
        if (now(RecursoInconformidad::ZONA_HORARIA)->greaterThan($limite)) {
            $campoError = $partidoSolicitadoExplicito || $sancion === null ? 'partido_id' : 'sancion_id';
            $sujeto = $campoError === 'partido_id' ? 'al partido' : 'a la sanción';

            throw ValidationException::withMessages([
                $campoError => "El plazo reglamentario de {$plazoHoras} horas posteriores {$sujeto} para presentar la inconformidad ya venció.",
            ]);
        }
    }
}
