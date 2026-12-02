<?php

namespace App\Services;

use App\Models\AjusteProgramacion;
use App\Models\Arbitro;
use App\Models\Cancha;
use App\Models\CedulaArbitral;
use App\Models\Equipo;
use App\Models\Grupo;
use App\Models\Jornada;
use App\Models\Partido;
use App\Models\Temporada;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Programación de jornadas, alta manual de partidos y gestión de descansos (HU-027, RF-06.1; HU-028, RF-06.2; HU-034, RF-07.4)
class ProgramacionJornadaService
{
    public function __construct(
        private readonly AsignacionCanchaService $canchaService,
        private readonly ReprogramacionPartidoService $reprogramacionService,
        private readonly AsignacionArbitroService $arbitroService,
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * Crear una nueva jornada para el grupo especificado (HU-027, HU-028).
     *
     * @param  array{numero_jornada: int|string, fecha_inicio: string, fecha_fin: string, equipo_descanso_id?: int|string|null}  $datos
     *
     * @throws ValidationException
     */
    public function crearJornada(Grupo $grupo, array $datos): Jornada
    {
        $this->validarTemporadaGrupo($grupo);

        $inicio = Carbon::parse($datos['fecha_inicio']);
        $fin = Carbon::parse($datos['fecha_fin']);

        if ($fin->lessThan($inicio)) {
            throw ValidationException::withMessages([
                'fecha_fin' => 'La fecha de fin debe ser igual o posterior a la fecha de inicio.',
            ]);
        }

        $numero = (int) $datos['numero_jornada'];
        if ($numero <= 0) {
            throw ValidationException::withMessages([
                'numero_jornada' => 'El número de jornada debe ser un entero positivo.',
            ]);
        }

        $existeNumero = Jornada::query()
            ->where('grupo_id', $grupo->id)
            ->where('numero_jornada', $numero)
            ->exists();

        if ($existeNumero) {
            throw ValidationException::withMessages([
                'numero_jornada' => 'Ya existe una jornada con ese número en este grupo.',
            ]);
        }

        $equipoDescansoId = ! empty($datos['equipo_descanso_id']) ? (int) $datos['equipo_descanso_id'] : null;
        if ($equipoDescansoId !== null) {
            $this->validarEquipoDescanso($grupo, $equipoDescansoId);
        }

        return DB::transaction(function () use ($grupo, $numero, $inicio, $fin, $equipoDescansoId): Jornada {
            return Jornada::create([
                'grupo_id' => $grupo->id,
                'numero_jornada' => $numero,
                'fecha_inicio' => $inicio->toDateString(),
                'fecha_fin' => $fin->toDateString(),
                'equipo_descanso_id' => $equipoDescansoId,
            ]);
        });
    }

    /**
     * Actualizar una jornada existente (HU-027, HU-028).
     *
     * @param  array{numero_jornada?: int|string, fecha_inicio?: string, fecha_fin?: string, equipo_descanso_id?: int|string|null}  $datos
     *
     * @throws ValidationException
     */
    public function actualizarJornada(Jornada $jornada, array $datos): Jornada
    {
        $this->validarTemporadaGrupo($jornada->grupo);

        $inicio = isset($datos['fecha_inicio']) ? Carbon::parse($datos['fecha_inicio']) : Carbon::parse($jornada->fecha_inicio);
        $fin = isset($datos['fecha_fin']) ? Carbon::parse($datos['fecha_fin']) : Carbon::parse($jornada->fecha_fin);

        if ($fin->lessThan($inicio)) {
            throw ValidationException::withMessages([
                'fecha_fin' => 'La fecha de fin debe ser igual o posterior a la fecha de inicio.',
            ]);
        }

        $numero = null;
        if (isset($datos['numero_jornada'])) {
            $numero = (int) $datos['numero_jornada'];
            if ($numero <= 0) {
                throw ValidationException::withMessages([
                    'numero_jornada' => 'El número de jornada debe ser un entero positivo.',
                ]);
            }
        }

        return DB::transaction(function () use ($jornada, $datos, $inicio, $fin, $numero): Jornada {
            $jornadaBloqueada = Jornada::query()->whereKey($jornada->id)->lockForUpdate()->firstOrFail();

            $atributos = [
                'fecha_inicio' => $inicio->toDateString(),
                'fecha_fin' => $fin->toDateString(),
            ];

            if ($numero !== null) {
                $existeNumero = Jornada::query()
                    ->where('grupo_id', $jornadaBloqueada->grupo_id)
                    ->where('numero_jornada', $numero)
                    ->whereKeyNot($jornadaBloqueada->id)
                    ->exists();

                if ($existeNumero) {
                    throw ValidationException::withMessages([
                        'numero_jornada' => 'Ya existe otra jornada con ese número en este grupo.',
                    ]);
                }
                $atributos['numero_jornada'] = $numero;
            }

            if (array_key_exists('equipo_descanso_id', $datos)) {
                $equipoDescansoId = ! empty($datos['equipo_descanso_id']) ? (int) $datos['equipo_descanso_id'] : null;
                if ($equipoDescansoId !== null) {
                    $this->validarEquipoDescanso($jornadaBloqueada->grupo, $equipoDescansoId, $jornadaBloqueada);
                }
                $atributos['equipo_descanso_id'] = $equipoDescansoId;
            }

            if ($jornadaBloqueada->debeRevertirsePorCambio(true)) {
                $atributos += $jornadaBloqueada->datosReversionABorrador();
            }

            $jornadaBloqueada->update($atributos);

            return $jornadaBloqueada;
        }, 3);
    }

    /**
     * Asignar o remover el equipo en descanso de la jornada (HU-028, RF-06.2).
     *
     * @throws ValidationException
     */
    public function asignarDescanso(Jornada $jornada, ?int $equipoId): Jornada
    {
        $this->validarTemporadaGrupo($jornada->grupo);

        return DB::transaction(function () use ($jornada, $equipoId): Jornada {
            $jornadaBloqueada = Jornada::query()->whereKey($jornada->id)->lockForUpdate()->firstOrFail();

            if ($equipoId !== null) {
                $this->validarEquipoDescanso($jornadaBloqueada->grupo, $equipoId, $jornadaBloqueada);
            }

            $atributos = ['equipo_descanso_id' => $equipoId];

            if ($jornadaBloqueada->debeRevertirsePorCambio(true)) {
                $atributos += $jornadaBloqueada->datosReversionABorrador();
            }

            $jornadaBloqueada->update($atributos);

            return $jornadaBloqueada;
        }, 3);
    }

    /**
     * Programar un partido manualmente en la jornada indicada (HU-027, RF-06.1).
     *
     * @param  array{equipo_local_id: int|string, equipo_visitante_id: int|string, cancha_id?: int|string|null, arbitro_id?: int|string|null, fecha_partido?: string|null, hora_partido?: string|null, estado?: string}  $datos
     *
     * @throws ValidationException
     */
    public function programarPartido(Jornada $jornada, array $datos): Partido
    {
        $this->validarTemporadaGrupo($jornada->grupo);

        $localId = (int) $datos['equipo_local_id'];
        $visitanteId = (int) $datos['equipo_visitante_id'];

        if ($localId === $visitanteId) {
            throw ValidationException::withMessages([
                'equipo_visitante_id' => 'El equipo local y el equipo visitante deben ser distintos.',
            ]);
        }

        $local = Equipo::query()->findOrFail($localId);
        $visitante = Equipo::query()->findOrFail($visitanteId);

        if ($local->grupo_id !== $jornada->grupo_id || $visitante->grupo_id !== $jornada->grupo_id) {
            throw ValidationException::withMessages([
                'equipo_local_id' => 'Ambos equipos deben pertenecer al grupo de la jornada.',
            ]);
        }

        // HU-027 CA2: Bloqueo si el equipo tiene sanción vigente que le impide jugar
        if ($this->equipoTieneSancionVigente($local)) {
            throw ValidationException::withMessages([
                'equipo_local_id' => "El equipo {$local->nombre} cuenta con una sanción disciplinaria vigente que le impide ser programado.",
            ]);
        }

        if ($this->equipoTieneSancionVigente($visitante)) {
            throw ValidationException::withMessages([
                'equipo_visitante_id' => "El equipo {$visitante->nombre} cuenta con una sanción disciplinaria vigente que le impide ser programado.",
            ]);
        }

        $canchaId = ! empty($datos['cancha_id']) ? (int) $datos['cancha_id'] : null;
        $arbitroId = ! empty($datos['arbitro_id']) ? (int) $datos['arbitro_id'] : null;
        $fecha = ! empty($datos['fecha_partido']) ? Carbon::parse($datos['fecha_partido'])->toDateString() : null;
        $hora = ! empty($datos['hora_partido']) ? Carbon::parse($datos['hora_partido'])->format('H:i:s') : null;

        if ($canchaId !== null || $arbitroId !== null) {
            if ($fecha === null || $hora === null) {
                throw ValidationException::withMessages([
                    'fecha_partido' => 'Se requiere especificar fecha y hora del partido para asignar cancha o árbitro.',
                ]);
            }
        }

        // HU-027: Validar que la fecha del partido esté comprendida dentro del margen de la jornada
        if ($fecha !== null) {
            $inicioJornada = Carbon::parse($jornada->fecha_inicio)->toDateString();
            $finJornada = Carbon::parse($jornada->fecha_fin)->toDateString();
            if ($fecha < $inicioJornada || $fecha > $finJornada) {
                throw ValidationException::withMessages([
                    'fecha_partido' => "La fecha del partido debe estar comprendida dentro del período de la jornada ({$inicioJornada} a {$finJornada}).",
                ]);
            }
        }

        $cancha = $canchaId !== null ? Cancha::query()->findOrFail($canchaId) : null;
        $arbitro = $arbitroId !== null ? Arbitro::query()->findOrFail($arbitroId) : null;

        $temporada = $jornada->grupo->temporada;

        try {
            return DB::transaction(function () use ($jornada, $local, $visitante, $localId, $visitanteId, $cancha, $arbitro, $fecha, $hora, $temporada): Partido {
                // Bloquear la fila de la jornada con lockForUpdate() al inicio para serializar la programación concurrente (RNF-33)
                $jornadaBloqueada = Jornada::query()->whereKey($jornada->id)->lockForUpdate()->firstOrFail();

                // Si la jornada estaba en revisión, aprobada o publicada, regresa a borrador para requerir nueva revisión (HU-030)
                $jornadaBloqueada->revertirABorradorPorModificacion(true);

                // HU-028: un equipo que descansa en la jornada no puede ser programado a jugar
                if ($jornadaBloqueada->equipo_descanso_id !== null && in_array($jornadaBloqueada->equipo_descanso_id, [$localId, $visitanteId], true)) {
                    $descansando = ($localId === $jornadaBloqueada->equipo_descanso_id) ? $local->nombre : $visitante->nombre;
                    throw ValidationException::withMessages([
                        'equipo_local_id' => "El equipo {$descansando} está en descanso en esta jornada y no puede ser programado.",
                    ]);
                }

                // HU-027: un equipo no puede jugar dos veces en la misma jornada (evaluado atómicamente bajo el lock)
                $localOcupado = $jornadaBloqueada->partidos()
                    ->where(fn ($q) => $q->where('equipo_local_id', $localId)->orWhere('equipo_visitante_id', $localId))
                    ->exists();

                if ($localOcupado) {
                    throw ValidationException::withMessages([
                        'equipo_local_id' => "El equipo {$local->nombre} ya tiene un partido programado en esta jornada.",
                    ]);
                }

                $visitanteOcupado = $jornadaBloqueada->partidos()
                    ->where(fn ($q) => $q->where('equipo_local_id', $visitanteId)->orWhere('equipo_visitante_id', $visitanteId))
                    ->exists();

                if ($visitanteOcupado) {
                    throw ValidationException::withMessages([
                        'equipo_visitante_id' => "El equipo {$visitante->nombre} ya tiene un partido programado en esta jornada.",
                    ]);
                }

                if ($cancha !== null && $fecha !== null && $hora !== null) {
                    $inicio = Carbon::parse($fecha)->setTimeFromTimeString($hora);
                    $fin = $inicio->copy()->addMinutes($this->duracionPartidoMinutos());

                    // Bloquear fila de cancha para evitar colisión de horario concurrente (HU-025, RNF-33)
                    $canchaBloqueada = Cancha::query()->whereKey($cancha->id)->lockForUpdate()->firstOrFail();
                    $motivoCancha = $this->canchaService->motivoDeRechazo($canchaBloqueada, $inicio, $fin);
                    if ($motivoCancha !== null) {
                        throw ValidationException::withMessages(['cancha_id' => $motivoCancha]);
                    }
                }

                if ($arbitro !== null && $fecha !== null && $hora !== null) {
                    // Bloquear fila de árbitro para ordenar asignaciones concurrentes (HU-026, RNF-33)
                    $arbitroBloqueado = Arbitro::query()->whereKey($arbitro->id)->lockForUpdate()->firstOrFail();

                    if ($temporada !== null && ! $arbitroBloqueado->disponibleEn($temporada)) {
                        throw ValidationException::withMessages([
                            'arbitro_id' => 'El árbitro debe estar activo y tener rol de árbitro en la temporada del partido.',
                        ]);
                    }

                    $inicioArbitro = Carbon::parse($fecha)->setTimeFromTimeString($hora);
                    $motivoArbitro = $this->arbitroService->motivoDeRechazoHorario($arbitroBloqueado, $inicioArbitro);

                    if ($motivoArbitro !== null) {
                        throw ValidationException::withMessages([
                            'arbitro_id' => $motivoArbitro,
                        ]);
                    }
                }

                // Obligatorio 1: El estado no se recibe de la petición; se determina automáticamente
                $estado = ($cancha !== null && $fecha !== null && $hora !== null) ? Partido::ESTADO_PROGRAMADO : Partido::ESTADO_BORRADOR;

                return Partido::create([
                    'jornada_id' => $jornadaBloqueada->id,
                    'equipo_local_id' => $localId,
                    'equipo_visitante_id' => $visitanteId,
                    'cancha_id' => $cancha?->id,
                    'arbitro_id' => $arbitro?->id,
                    'fecha_partido' => $fecha,
                    'hora_partido' => $hora,
                    'estado' => $estado,
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'arbitro_id' => 'El árbitro ya tiene asignado otro partido a la misma fecha y hora.',
            ]);
        }
    }

    /**
     * Actualizar o reprogramar un partido existente (HU-027, RF-06.1).
     *
     * @param  array{equipo_local_id?: int|string, equipo_visitante_id?: int|string, cancha_id?: int|string|null, arbitro_id?: int|string|null, fecha_partido?: string|null, hora_partido?: string|null, estado?: string, motivo?: string|null}  $datos
     *
     * @throws ValidationException
     */
    public function actualizarPartido(Partido $partido, array $datos, ?User $usuario = null): Partido
    {
        $jornada = $partido->jornada;
        $this->validarTemporadaGrupo($jornada->grupo);

        if (in_array($partido->estado, [Partido::ESTADO_FINALIZADO, Partido::ESTADO_CANCELADO], true)) {
            throw ValidationException::withMessages([
                'estado' => 'No es posible modificar un partido que ya ha finalizado o ha sido cancelado.',
            ]);
        }

        $localId = isset($datos['equipo_local_id']) ? (int) $datos['equipo_local_id'] : $partido->equipo_local_id;
        $visitanteId = isset($datos['equipo_visitante_id']) ? (int) $datos['equipo_visitante_id'] : $partido->equipo_visitante_id;

        // HU-056: los equipos de un partido de liguilla los define su llave
        if (($localId !== $partido->equipo_local_id || $visitanteId !== $partido->equipo_visitante_id) && $partido->llaveLiguilla()->exists()) {
            throw ValidationException::withMessages([
                'equipo_local_id' => 'Es un partido de liguilla: sus equipos los define la llave y no se cambian.',
            ]);
        }

        if ($localId === $visitanteId) {
            throw ValidationException::withMessages([
                'equipo_visitante_id' => 'El equipo local y el equipo visitante deben ser distintos.',
            ]);
        }

        $local = Equipo::query()->findOrFail($localId);
        $visitante = Equipo::query()->findOrFail($visitanteId);

        if ($local->grupo_id !== $jornada->grupo_id || $visitante->grupo_id !== $jornada->grupo_id) {
            throw ValidationException::withMessages([
                'equipo_local_id' => 'Ambos equipos deben pertenecer al grupo de la jornada.',
            ]);
        }

        $canchaId = array_key_exists('cancha_id', $datos)
            ? (! empty($datos['cancha_id']) ? (int) $datos['cancha_id'] : null)
            : $partido->cancha_id;

        $arbitroId = array_key_exists('arbitro_id', $datos)
            ? (! empty($datos['arbitro_id']) ? (int) $datos['arbitro_id'] : null)
            : $partido->arbitro_id;

        $fecha = array_key_exists('fecha_partido', $datos)
            ? (! empty($datos['fecha_partido']) ? Carbon::parse($datos['fecha_partido'])->toDateString() : null)
            : ($partido->fecha_partido ? Carbon::parse($partido->fecha_partido)->toDateString() : null);

        $hora = array_key_exists('hora_partido', $datos)
            ? (! empty($datos['hora_partido']) ? Carbon::parse($datos['hora_partido'])->format('H:i:s') : null)
            : $partido->hora_partido;

        if ($canchaId !== null || $arbitroId !== null) {
            if ($fecha === null || $hora === null) {
                throw ValidationException::withMessages([
                    'fecha_partido' => 'Se requiere especificar fecha y hora del partido para asignar cancha o árbitro.',
                ]);
            }
        }

        // HU-027: Validar que la fecha del partido esté comprendida dentro del margen de la jornada
        // (si el partido ya no es borrador y conserva intacta su fecha reprogramada previa dentro de la temporada, se respeta)
        $fechaActualPartido = $partido->fecha_partido ? Carbon::parse($partido->fecha_partido)->toDateString() : null;
        if ($fecha !== null && ($partido->esBorrador() || $fecha !== $fechaActualPartido)) {
            $inicioJornada = Carbon::parse($jornada->fecha_inicio)->toDateString();
            $finJornada = Carbon::parse($jornada->fecha_fin)->toDateString();
            if ($fecha < $inicioJornada || $fecha > $finJornada) {
                throw ValidationException::withMessages([
                    'fecha_partido' => "La fecha del partido debe estar comprendida dentro del período de la jornada ({$inicioJornada} a {$finJornada}).",
                ]);
            }
        }

        $cancha = $canchaId !== null ? Cancha::query()->findOrFail($canchaId) : null;
        $arbitro = $arbitroId !== null ? Arbitro::query()->findOrFail($arbitroId) : null;
        $temporada = $jornada->grupo->temporada;

        try {
            return DB::transaction(function () use ($partido, $jornada, $local, $visitante, $localId, $visitanteId, $cancha, $arbitro, $fecha, $hora, $temporada, $datos, $usuario): Partido {
                // Concurrencia jerárquica estricta: Jornada -> Partido -> Cancha -> Equipos -> Arbitro (RNF-33)
                $jornadaBloqueada = Jornada::query()->whereKey($jornada->id)->lockForUpdate()->firstOrFail();
                $partidoBloqueado = Partido::query()->whereKey($partido->id)->lockForUpdate()->firstOrFail();

                $cambioProgramacion = ($fecha !== ($partidoBloqueado->fecha_partido ? Carbon::parse($partidoBloqueado->fecha_partido)->toDateString() : null))
                    || ($hora !== ($partidoBloqueado->hora_partido ? Carbon::parse($partidoBloqueado->hora_partido)->format('H:i:s') : null))
                    || (($cancha?->id) !== $partidoBloqueado->cancha_id);

                if (in_array($partidoBloqueado->estado, [Partido::ESTADO_FINALIZADO, Partido::ESTADO_CANCELADO], true)) {
                    throw ValidationException::withMessages([
                        'estado' => 'No es posible modificar un partido que ya ha finalizado o ha sido cancelado.',
                    ]);
                }

                if ($partidoBloqueado->estado === Partido::ESTADO_EN_JUEGO) {
                    throw ValidationException::withMessages([
                        'estado' => $cambioProgramacion
                            ? "Un partido en estado 'en juego' no puede ser reprogramado ni modificar su fecha, hora o cancha."
                            : "Un partido en estado 'en juego' no puede ser modificado. Debe suspenderse previamente.",
                    ]);
                }

                if ($partidoBloqueado->cedula()->where('estado', CedulaArbitral::CERRADA)->exists()) {
                    throw ValidationException::withMessages([
                        'estado' => 'No es posible modificar un partido cuya cédula arbitral ya fue cerrada.',
                    ]);
                }

                if (($localId !== $partidoBloqueado->equipo_local_id || $visitanteId !== $partidoBloqueado->equipo_visitante_id)
                    && Partido::query()->whereKey($partidoBloqueado->id)->conCedulaCapturada()->exists()) {
                    throw ValidationException::withMessages([
                        'equipo_local_id' => 'No es posible cambiar los equipos de un partido cuya cédula arbitral ya tiene datos capturados.',
                    ]);
                }

                if ($jornadaBloqueada->equipo_descanso_id !== null && in_array($jornadaBloqueada->equipo_descanso_id, [$localId, $visitanteId], true)) {
                    $descansando = ($localId === $jornadaBloqueada->equipo_descanso_id) ? $local->nombre : $visitante->nombre;
                    throw ValidationException::withMessages([
                        'equipo_local_id' => "El equipo {$descansando} está en descanso en esta jornada y no puede ser programado.",
                    ]);
                }

                $localOcupado = $jornadaBloqueada->partidos()
                    ->whereKeyNot($partido->id)
                    ->where(fn ($q) => $q->where('equipo_local_id', $localId)->orWhere('equipo_visitante_id', $localId))
                    ->exists();

                if ($localOcupado) {
                    throw ValidationException::withMessages([
                        'equipo_local_id' => "El equipo {$local->nombre} ya tiene un partido programado en esta jornada.",
                    ]);
                }

                $visitanteOcupado = $jornadaBloqueada->partidos()
                    ->whereKeyNot($partido->id)
                    ->where(fn ($q) => $q->where('equipo_local_id', $visitanteId)->orWhere('equipo_visitante_id', $visitanteId))
                    ->exists();

                if ($visitanteOcupado) {
                    throw ValidationException::withMessages([
                        'equipo_visitante_id' => "El equipo {$visitante->nombre} ya tiene un partido programado en esta jornada.",
                    ]);
                }

                // 3-5. Concurrencia determinista y validación de Cancha -> Equipos -> Arbitro
                $this->validarDisponibilidadEnTransaccion(
                    partido: $partido,
                    cancha: $cancha,
                    arbitro: $arbitro,
                    localId: $localId,
                    visitanteId: $visitanteId,
                    fecha: $fecha,
                    hora: $hora,
                    temporada: $temporada,
                    bloquearEntidades: true,
                );

                $localAnteriorId = (int) $partidoBloqueado->equipo_local_id;
                $visitanteAnteriorId = (int) $partidoBloqueado->equipo_visitante_id;
                $canchaAnteriorId = $partidoBloqueado->cancha_id !== null ? (int) $partidoBloqueado->cancha_id : null;
                $fechaAnterior = $partidoBloqueado->fecha_partido ? Carbon::parse($partidoBloqueado->fecha_partido)->toDateString() : null;
                $horaAnterior = $partidoBloqueado->hora_partido ? Carbon::parse($partidoBloqueado->hora_partido)->format('H:i:s') : null;
                $motivoTexto = trim((string) ($datos['motivo'] ?? ''));

                if (! $partidoBloqueado->esBorrador()) {
                    if ($cambioProgramacion) {
                        if ($cancha === null || $fecha === null || $hora === null) {
                            throw ValidationException::withMessages([
                                'cancha_id' => 'La asignación de cancha, fecha y hora es obligatoria para reprogramar un partido oficial.',
                            ]);
                        }

                        $datosReprogramacion = [
                            'cancha_id' => $cancha->id,
                            'fecha_partido' => $fecha,
                            'hora_partido' => $hora,
                            'arbitro_id' => $arbitro?->id,
                            'motivo' => (string) ($datos['motivo'] ?? ''),
                            'estado' => Partido::ESTADO_REPROGRAMADO,
                            'equipo_local_id' => $localId,
                            'equipo_visitante_id' => $visitanteId,
                        ];

                        return $this->reprogramacionService->reprogramar($partidoBloqueado, $datosReprogramacion, $usuario);
                    }

                    $nuevoEstado = $partidoBloqueado->estado;
                } else {
                    $cambioEquipos = ($localId !== $localAnteriorId) || ($visitanteId !== $visitanteAnteriorId);
                    $cambioCancha = ($cancha?->id) !== $canchaAnteriorId;
                    $cambioHorario = ($fecha !== $fechaAnterior) || ($hora !== $horaAnterior);

                    $exigeMotivoBorrador = $this->debeExigirMotivoEnBorrador(
                        partido: $partidoBloqueado,
                        jornada: $jornadaBloqueada,
                        cambioEquipos: $cambioEquipos,
                        cambioCancha: $cambioCancha,
                        cambioHorario: $cambioHorario,
                        canchaAnteriorId: $canchaAnteriorId,
                        horaAnterior: $horaAnterior,
                    );

                    if ($exigeMotivoBorrador) {
                        if ($usuario === null) {
                            throw ValidationException::withMessages([
                                'motivo' => 'Se requiere un usuario autenticado para registrar quién realiza el ajuste manual.',
                            ]);
                        }

                        if (mb_strlen($motivoTexto) < 10) {
                            throw ValidationException::withMessages([
                                'motivo' => 'Debe indicar el motivo del ajuste manual (mínimo 10 caracteres) al modificar un borrador generado automáticamente.',
                            ]);
                        }
                    }

                    $conservarBorradorAutoProgramado = $partidoBloqueado->esProgramadoAutomaticamente()
                        || ($partidoBloqueado->esGeneradoAutomaticamente() && ($cambioEquipos || $motivoTexto !== ''));

                    $nuevoEstado = (! $conservarBorradorAutoProgramado && $cancha !== null && $fecha !== null && $hora !== null)
                        ? Partido::ESTADO_PROGRAMADO
                        : Partido::ESTADO_BORRADOR;

                    $registrarAjuste = ($cambioEquipos || $cambioCancha || $cambioHorario)
                        && $usuario !== null
                        && ($exigeMotivoBorrador || ($motivoTexto !== '' && ($partidoBloqueado->esGeneradoAutomaticamente() || $jornadaBloqueada->esGeneradaAutomaticamente())));

                    if ($registrarAjuste) {
                        $tipoAjuste = $this->determinarTipoAjuste($cambioCancha, $cambioHorario, $cambioEquipos);
                        $anterior = [
                            'equipo_local_id' => $localAnteriorId,
                            'equipo_visitante_id' => $visitanteAnteriorId,
                            'cancha_id' => $canchaAnteriorId,
                            'fecha_partido' => $fechaAnterior,
                            'hora_partido' => $horaAnterior,
                        ];

                        return $this->auditService->conMotivo($motivoTexto, function () use ($jornadaBloqueada, $partidoBloqueado, $localId, $visitanteId, $cancha, $arbitro, $fecha, $hora, $nuevoEstado, $usuario, $anterior, $tipoAjuste, $motivoTexto): Partido {
                            $jornadaBloqueada->revertirABorradorPorModificacion(true);

                            $partidoBloqueado->update([
                                'equipo_local_id' => $localId,
                                'equipo_visitante_id' => $visitanteId,
                                'cancha_id' => $cancha?->id,
                                'arbitro_id' => $arbitro?->id,
                                'fecha_partido' => $fecha,
                                'hora_partido' => $hora,
                                'estado' => $nuevoEstado,
                            ]);

                            $this->registrarAjusteBorrador(
                                jornada: $jornadaBloqueada,
                                partido: $partidoBloqueado,
                                usuario: $usuario,
                                anterior: $anterior,
                                tipoAjuste: $tipoAjuste,
                                motivo: $motivoTexto,
                            );

                            return $partidoBloqueado;
                        });
                    }
                }

                // Si la jornada estaba en revisión, aprobada o publicada, regresa a borrador por cambio no reprogramado (HU-030)
                $jornadaBloqueada->revertirABorradorPorModificacion(true);

                $partidoBloqueado->update([
                    'equipo_local_id' => $localId,
                    'equipo_visitante_id' => $visitanteId,
                    'cancha_id' => $cancha?->id,
                    'arbitro_id' => $arbitro?->id,
                    'fecha_partido' => $fecha,
                    'hora_partido' => $hora,
                    'estado' => $nuevoEstado,
                ]);

                return $partidoBloqueado;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'arbitro_id' => 'El árbitro ya tiene asignado otro partido a la misma fecha y hora.',
            ]);
        }
    }

    /**
     * Ajusta manualmente un borrador de jornada intercambiando horarios/canchas entre dos partidos
     * o intercambiando enfrentamientos (entre dos partidos o con el equipo en descanso) (HU-034 / RF-07.4).
     *
     * @param  array{
     *     operacion: string,
     *     partido_origen_id: int|string,
     *     lado_origen?: string|null,
     *     tipo_destino?: string|null,
     *     partido_destino_id?: int|string|null,
     *     lado_destino?: string|null,
     *     motivo: string
     * }  $datos
     * @return array<int, AjusteProgramacion>
     *
     * @throws ValidationException
     */
    public function ajustarEnfrentamientoOIntercambioBorrador(Jornada $jornada, array $datos, User $usuario): array
    {
        $this->validarTemporadaGrupo($jornada->grupo);

        $motivoTexto = trim($datos['motivo']);
        if (mb_strlen($motivoTexto) < 10) {
            throw ValidationException::withMessages([
                'motivo' => 'Debe registrar el motivo del ajuste manual (mínimo 10 caracteres).',
            ]);
        }

        $operacion = $datos['operacion'];
        $origenId = (int) $datos['partido_origen_id'];
        $temporada = $jornada->grupo->temporada;

        try {
            return DB::transaction(function () use ($jornada, $datos, $usuario, $motivoTexto, $operacion, $origenId, $temporada): array {
                // Concurrencia jerárquica: Jornada -> Partidos (ordenados por ID) -> Canchas -> Equipos -> Arbitros
                $jornadaBloqueada = Jornada::query()->whereKey($jornada->id)->lockForUpdate()->firstOrFail();

                if (! $jornadaBloqueada->esBorrador()) {
                    throw ValidationException::withMessages([
                        'operacion' => "Solo las jornadas en estado borrador admiten ajustes manuales de programación (estado actual: {$jornadaBloqueada->estado}).",
                    ]);
                }

                if ($operacion === 'intercambiar_horarios') {
                    return $this->ejecutarIntercambioHorariosBorrador(
                        jornadaBloqueada: $jornadaBloqueada,
                        origenId: $origenId,
                        destinoId: (int) ($datos['partido_destino_id'] ?? 0),
                        motivoTexto: $motivoTexto,
                        usuario: $usuario,
                        temporada: $temporada,
                    );
                }

                if ($operacion === 'intercambiar_equipos') {
                    return $this->ejecutarIntercambioEquiposBorrador(
                        jornadaBloqueada: $jornadaBloqueada,
                        origenId: $origenId,
                        ladoOrigen: (string) ($datos['lado_origen'] ?? 'local'),
                        tipoDestino: (string) ($datos['tipo_destino'] ?? 'partido'),
                        destinoId: isset($datos['partido_destino_id']) ? (int) $datos['partido_destino_id'] : null,
                        ladoDestino: isset($datos['lado_destino']) ? (string) $datos['lado_destino'] : null,
                        motivoTexto: $motivoTexto,
                        usuario: $usuario,
                        temporada: $temporada,
                    );
                }

                throw ValidationException::withMessages([
                    'operacion' => 'La operación de ajuste manual solicitada no es válida.',
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'partido_destino_id' => 'El intercambio produce un conflicto único de horario con el árbitro asignado.',
            ]);
        }
    }

    /**
     * Eliminar un partido programado (HU-031 / RF-06.6 / SCRUM-203).
     * Regla estricta: solo se eliminan partidos en estado borrador sin historial ni cédula.
     *
     * @throws ValidationException
     */
    public function eliminarPartido(Partido $partido): void
    {
        $this->validarTemporadaGrupo($partido->jornada->grupo);

        DB::transaction(function () use ($partido): void {
            $jornadaBloqueada = Jornada::query()->whereKey($partido->jornada_id)->lockForUpdate()->firstOrFail();
            $partidoBloqueado = Partido::query()->whereKey($partido->id)->lockForUpdate()->firstOrFail();

            // HU-036: el borrado en cascada se llevaría la cédula capturada sin dejarla en la auditoría (RNF-30)
            if (Partido::query()->whereKey($partidoBloqueado->id)->conCedulaCapturada()->exists()) {
                throw ValidationException::withMessages([
                    'estado' => 'No se puede eliminar un partido cuya cédula arbitral ya tiene datos capturados.',
                ]);
            }

            if (! $partidoBloqueado->esEliminable()) {
                throw ValidationException::withMessages([
                    'estado' => 'Solo se permite eliminar partidos en estado borrador que no cuenten con cédula ni historial deportivo oficial.',
                ]);
            }

            // HU-056: sin su partido, la llave de liguilla no se podría resolver
            if ($partidoBloqueado->llaveLiguilla()->exists()) {
                throw ValidationException::withMessages([
                    'estado' => 'Es un partido de liguilla: no se elimina porque su llave quedaría sin resolverse.',
                ]);
            }

            $jornadaBloqueada->revertirABorradorPorModificacion(true);

            $partidoBloqueado->delete();
        }, 3);
    }

    /**
     * Eliminar una jornada completa.
     *
     * @throws ValidationException
     */
    public function eliminarJornada(Jornada $jornada): void
    {
        $this->validarTemporadaGrupo($jornada->grupo);

        DB::transaction(function () use ($jornada): void {
            $jornadaBloqueada = Jornada::query()->whereKey($jornada->id)->lockForUpdate()->firstOrFail();

            // HU-056: la jornada de una ronda de liguilla lleva los partidos de sus llaves
            if ($jornadaBloqueada->fase_id !== null) {
                throw ValidationException::withMessages([
                    'jornada_id' => 'Es una jornada de liguilla: no se elimina porque sus llaves quedarían sin resolverse.',
                ]);
            }

            // HU-036: igual que al eliminar un partido, una cédula con datos capturados no se borra en cascada
            if ($jornadaBloqueada->partidos()->conCedulaCapturada()->exists()) {
                throw ValidationException::withMessages([
                    'jornada_id' => 'No se puede eliminar una jornada con partidos cuya cédula arbitral ya tiene datos capturados.',
                ]);
            }

            // Obligatorio 2: Solo se pueden eliminar jornadas en estado borrador
            if (! $jornadaBloqueada->esBorrador()) {
                throw ValidationException::withMessages([
                    'jornada_id' => "No se puede eliminar una jornada en estado '{$jornadaBloqueada->estado}'. Solo jornadas en estado borrador pueden eliminarse.",
                ]);
            }

            // Obligatorio 2: Todos los partidos de la jornada deben ser eliminables físicamente (HU-031)
            $partidos = $jornadaBloqueada->partidos()->orderBy('id')->lockForUpdate()->get();
            $partidosNoEliminables = $partidos->reject(fn (Partido $p) => $p->esEliminable());
            if ($partidosNoEliminables->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'jornada_id' => 'No se puede eliminar la jornada porque contiene partidos protegidos (con cédula, bitácora de reprogramación o fuera de borrador).',
                ]);
            }

            // Eliminar individualmente para disparar eventos del modelo y auditoría Eloquent
            foreach ($partidos as $partido) {
                $partido->delete();
            }

            $jornadaBloqueada->delete();
        }, 3);
    }

    /**
     * Evalúa si un equipo cuenta con una sanción disciplinaria vigente que le impida jugar (HU-027 CA2 / HU-074 CA1 / PO):
     * 3 o más partidos perdidos por default acumulados.
     */
    public function equipoTieneSancionVigente(Equipo $equipo): bool
    {
        return $equipo->partidos_default_acumulados >= 3;
    }

    /**
     * Consulta en lote qué equipos tienen impedimento competitivo vigente según la regla única de HU-027 / HU-074 CA1 (sin N+1).
     *
     * @param  array<int, int>  $equipoIds
     * @return array<int, string> Mapa equipo_id => motivo legible de sanción vigente
     */
    public static function motivosSancionVigentePorEquipos(array $equipoIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $equipoIds)));
        if ($ids === []) {
            return [];
        }

        $motivos = [];

        $porDefault = Equipo::query()
            ->whereIn('id', $ids)
            ->where('partidos_default_acumulados', '>=', 3)
            ->get(['id', 'nombre', 'partidos_default_acumulados']);

        foreach ($porDefault as $equipo) {
            $motivos[$equipo->id] = "acumula {$equipo->partidos_default_acumulados} partidos perdidos por default (límite 3, HU-027)";
        }

        return $motivos;
    }

    private function validarTemporadaGrupo(Grupo $grupo): void
    {
        if ($grupo->temporada?->estado === 'cerrada') {
            throw ValidationException::withMessages([
                'grupo_id' => 'Una temporada cerrada no admite cambios en sus jornadas.',
            ]);
        }
    }

    private function validarEquipoDescanso(Grupo $grupo, int $equipoId, ?Jornada $jornada = null): void
    {
        $equipo = Equipo::query()->findOrFail($equipoId);

        if ($equipo->grupo_id !== $grupo->id) {
            throw ValidationException::withMessages([
                'equipo_descanso_id' => 'El equipo en descanso debe pertenecer al grupo de la jornada.',
            ]);
        }

        if ($jornada !== null) {
            $tienePartidos = $jornada->partidos()
                ->where(fn ($q) => $q->where('equipo_local_id', $equipoId)->orWhere('equipo_visitante_id', $equipoId))
                ->exists();

            if ($tienePartidos) {
                throw ValidationException::withMessages([
                    'equipo_descanso_id' => 'El equipo seleccionado ya tiene partidos programados en esta jornada y no puede descansar.',
                ]);
            }
        }
    }

    private function duracionPartidoMinutos(): int
    {
        $minutos = (int) config('programacion.duracion_partido_minutos', 120);

        return $minutos > 0 ? $minutos : 120;
    }

    /**
     * @return array<int, AjusteProgramacion>
     */
    private function ejecutarIntercambioHorariosBorrador(
        Jornada $jornadaBloqueada,
        int $origenId,
        int $destinoId,
        string $motivoTexto,
        User $usuario,
        ?Temporada $temporada,
    ): array {
        $ids = [$origenId, $destinoId];
        sort($ids);

        $partidos = $jornadaBloqueada->partidos()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $origen = $partidos->get($origenId);
        $destino = $partidos->get($destinoId);

        if (! $origen instanceof Partido || ! $destino instanceof Partido || $origen->id === $destino->id) {
            throw ValidationException::withMessages([
                'partido_destino_id' => 'Debe seleccionar dos partidos distintos pertenecientes a esta jornada.',
            ]);
        }

        $this->validarPartidoAjustableEnBorrador($origen, 'partido_origen_id');
        $this->validarPartidoAjustableEnBorrador($destino, 'partido_destino_id');

        $antOrigen = $this->capturarSnapshotPartido($origen);
        $antDestino = $this->capturarSnapshotPartido($destino);

        $cambioCancha = $antOrigen['cancha_id'] !== $antDestino['cancha_id'];
        $cambioHorario = $antOrigen['fecha_partido'] !== $antDestino['fecha_partido']
            || $antOrigen['hora_partido'] !== $antDestino['hora_partido'];

        if (! $cambioCancha && ! $cambioHorario) {
            throw ValidationException::withMessages([
                'partido_destino_id' => 'Los partidos seleccionados ya tienen asignada la misma cancha, fecha y hora.',
            ]);
        }

        $canchas = $this->bloquearCanchasPorIds([$antOrigen['cancha_id'], $antDestino['cancha_id']]);
        $this->bloquearEquiposPorIds([
            $origen->equipo_local_id,
            $origen->equipo_visitante_id,
            $destino->equipo_local_id,
            $destino->equipo_visitante_id,
        ]);
        $arbitros = $this->bloquearArbitrosPorIds([$origen->arbitro_id, $destino->arbitro_id]);

        $tipoAjuste = $this->determinarTipoAjuste($cambioCancha, $cambioHorario, false);

        return $this->auditService->conMotivo($motivoTexto, function () use (
            $jornadaBloqueada,
            $origen,
            $destino,
            $antOrigen,
            $antDestino,
            $canchas,
            $arbitros,
            $temporada,
            $tipoAjuste,
            $usuario,
            $motivoTexto,
        ): array {
            $origen->update([
                'cancha_id' => $antDestino['cancha_id'],
                'fecha_partido' => $antDestino['fecha_partido'],
                'hora_partido' => $antDestino['hora_partido'],
                'estado' => Partido::ESTADO_BORRADOR,
            ]);

            $destino->update([
                'cancha_id' => $antOrigen['cancha_id'],
                'fecha_partido' => $antOrigen['fecha_partido'],
                'hora_partido' => $antOrigen['hora_partido'],
                'estado' => Partido::ESTADO_BORRADOR,
            ]);

            $this->validarDisponibilidadEnTransaccion(
                partido: $origen,
                cancha: $antDestino['cancha_id'] !== null ? $canchas->get($antDestino['cancha_id']) : null,
                arbitro: $origen->arbitro_id !== null ? $arbitros->get((int) $origen->arbitro_id) : null,
                localId: (int) $origen->equipo_local_id,
                visitanteId: (int) $origen->equipo_visitante_id,
                fecha: $antDestino['fecha_partido'],
                hora: $antDestino['hora_partido'],
                temporada: $temporada,
                bloquearEntidades: false,
            );

            $this->validarDisponibilidadEnTransaccion(
                partido: $destino,
                cancha: $antOrigen['cancha_id'] !== null ? $canchas->get($antOrigen['cancha_id']) : null,
                arbitro: $destino->arbitro_id !== null ? $arbitros->get((int) $destino->arbitro_id) : null,
                localId: (int) $destino->equipo_local_id,
                visitanteId: (int) $destino->equipo_visitante_id,
                fecha: $antOrigen['fecha_partido'],
                hora: $antOrigen['hora_partido'],
                temporada: $temporada,
                bloquearEntidades: false,
            );

            return [
                $this->registrarAjusteBorrador($jornadaBloqueada, $origen, $usuario, $antOrigen, $tipoAjuste, $motivoTexto),
                $this->registrarAjusteBorrador($jornadaBloqueada, $destino, $usuario, $antDestino, $tipoAjuste, $motivoTexto),
            ];
        });
    }

    /**
     * @return array<int, AjusteProgramacion>
     */
    private function ejecutarIntercambioEquiposBorrador(
        Jornada $jornadaBloqueada,
        int $origenId,
        string $ladoOrigen,
        string $tipoDestino,
        ?int $destinoId,
        ?string $ladoDestino,
        string $motivoTexto,
        User $usuario,
        ?Temporada $temporada,
    ): array {
        $colOrigen = $ladoOrigen === 'visitante' ? 'equipo_visitante_id' : 'equipo_local_id';
        $colOrigenOtro = $ladoOrigen === 'visitante' ? 'equipo_local_id' : 'equipo_visitante_id';

        if ($tipoDestino === 'descanso') {
            if ($jornadaBloqueada->equipo_descanso_id === null) {
                throw ValidationException::withMessages([
                    'tipo_destino' => 'La jornada no tiene un equipo en descanso disponible para intercambiar.',
                ]);
            }

            $origen = $jornadaBloqueada->partidos()->whereKey($origenId)->lockForUpdate()->first();
            if (! $origen instanceof Partido) {
                throw ValidationException::withMessages([
                    'partido_origen_id' => 'El partido de origen no pertenece a esta jornada.',
                ]);
            }
            $this->validarPartidoAjustableEnBorrador($origen, 'partido_origen_id');

            $equipoSalienteId = (int) $origen->{$colOrigen};
            $equipoDescansoId = (int) $jornadaBloqueada->equipo_descanso_id;

            if ($equipoSalienteId === $equipoDescansoId || (int) $origen->{$colOrigenOtro} === $equipoDescansoId) {
                throw ValidationException::withMessages([
                    'tipo_destino' => 'El equipo seleccionado no puede enfrentarse a sí mismo tras el intercambio con descanso.',
                ]);
            }

            $antOrigen = $this->capturarSnapshotPartido($origen);
            $canchas = $this->bloquearCanchasPorIds([$antOrigen['cancha_id']]);
            $this->bloquearEquiposPorIds([$origen->equipo_local_id, $origen->equipo_visitante_id, $equipoDescansoId]);
            $arbitros = $this->bloquearArbitrosPorIds([$origen->arbitro_id]);

            $motivosSancion = self::motivosSancionVigentePorEquipos([$equipoDescansoId]);
            if (isset($motivosSancion[$equipoDescansoId])) {
                $equipoDescanso = Equipo::query()->find($equipoDescansoId);
                $nombreEquipo = $equipoDescanso->nombre ?? "#{$equipoDescansoId}";

                throw ValidationException::withMessages([
                    'tipo_destino' => "El equipo {$nombreEquipo} no puede ser asignado al enfrentamiento porque {$motivosSancion[$equipoDescansoId]}.",
                ]);
            }

            return $this->auditService->conMotivo($motivoTexto, function () use (
                $jornadaBloqueada,
                $origen,
                $colOrigen,
                $equipoSalienteId,
                $equipoDescansoId,
                $antOrigen,
                $canchas,
                $arbitros,
                $temporada,
                $usuario,
                $motivoTexto,
            ): array {
                $jornadaBloqueada->update(['equipo_descanso_id' => $equipoSalienteId]);
                $origen->update([
                    $colOrigen => $equipoDescansoId,
                    'estado' => Partido::ESTADO_BORRADOR,
                ]);

                $this->validarDisponibilidadEnTransaccion(
                    partido: $origen,
                    cancha: $antOrigen['cancha_id'] !== null ? $canchas->get($antOrigen['cancha_id']) : null,
                    arbitro: $origen->arbitro_id !== null ? $arbitros->get((int) $origen->arbitro_id) : null,
                    localId: (int) $origen->equipo_local_id,
                    visitanteId: (int) $origen->equipo_visitante_id,
                    fecha: $antOrigen['fecha_partido'],
                    hora: $antOrigen['hora_partido'],
                    temporada: $temporada,
                    bloquearEntidades: false,
                );

                return [
                    $this->registrarAjusteBorrador(
                        $jornadaBloqueada,
                        $origen,
                        $usuario,
                        $antOrigen,
                        AjusteProgramacion::TIPO_ENFRENTAMIENTO,
                        $motivoTexto,
                    ),
                ];
            });
        }

        $destinoId = (int) $destinoId;
        $ids = [$origenId, $destinoId];
        sort($ids);

        $partidos = $jornadaBloqueada->partidos()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $origen = $partidos->get($origenId);
        $destino = $partidos->get($destinoId);

        if (! $origen instanceof Partido || ! $destino instanceof Partido || $origen->id === $destino->id) {
            throw ValidationException::withMessages([
                'partido_destino_id' => 'Debe seleccionar dos partidos distintos pertenecientes a esta jornada.',
            ]);
        }

        $this->validarPartidoAjustableEnBorrador($origen, 'partido_origen_id');
        $this->validarPartidoAjustableEnBorrador($destino, 'partido_destino_id');

        $colDestino = $ladoDestino === 'visitante' ? 'equipo_visitante_id' : 'equipo_local_id';
        $colDestinoOtro = $ladoDestino === 'visitante' ? 'equipo_local_id' : 'equipo_visitante_id';

        $equipoOrigenId = (int) $origen->{$colOrigen};
        $equipoDestinoId = (int) $destino->{$colDestino};

        if ($equipoOrigenId === $equipoDestinoId
            || (int) $origen->{$colOrigenOtro} === $equipoDestinoId
            || (int) $destino->{$colDestinoOtro} === $equipoOrigenId) {
            throw ValidationException::withMessages([
                'partido_destino_id' => 'El intercambio seleccionado provocaría un enfrentamiento inválido de un equipo contra sí mismo.',
            ]);
        }

        $antOrigen = $this->capturarSnapshotPartido($origen);
        $antDestino = $this->capturarSnapshotPartido($destino);

        $canchas = $this->bloquearCanchasPorIds([$antOrigen['cancha_id'], $antDestino['cancha_id']]);
        $this->bloquearEquiposPorIds([
            $origen->equipo_local_id,
            $origen->equipo_visitante_id,
            $destino->equipo_local_id,
            $destino->equipo_visitante_id,
        ]);
        $arbitros = $this->bloquearArbitrosPorIds([$origen->arbitro_id, $destino->arbitro_id]);

        return $this->auditService->conMotivo($motivoTexto, function () use (
            $jornadaBloqueada,
            $origen,
            $destino,
            $colOrigen,
            $colDestino,
            $equipoOrigenId,
            $equipoDestinoId,
            $antOrigen,
            $antDestino,
            $canchas,
            $arbitros,
            $temporada,
            $usuario,
            $motivoTexto,
        ): array {
            $origen->update([
                $colOrigen => $equipoDestinoId,
                'estado' => Partido::ESTADO_BORRADOR,
            ]);

            $destino->update([
                $colDestino => $equipoOrigenId,
                'estado' => Partido::ESTADO_BORRADOR,
            ]);

            $this->validarDisponibilidadEnTransaccion(
                partido: $origen,
                cancha: $antOrigen['cancha_id'] !== null ? $canchas->get($antOrigen['cancha_id']) : null,
                arbitro: $origen->arbitro_id !== null ? $arbitros->get((int) $origen->arbitro_id) : null,
                localId: (int) $origen->equipo_local_id,
                visitanteId: (int) $origen->equipo_visitante_id,
                fecha: $antOrigen['fecha_partido'],
                hora: $antOrigen['hora_partido'],
                temporada: $temporada,
                bloquearEntidades: false,
            );

            $this->validarDisponibilidadEnTransaccion(
                partido: $destino,
                cancha: $antDestino['cancha_id'] !== null ? $canchas->get($antDestino['cancha_id']) : null,
                arbitro: $destino->arbitro_id !== null ? $arbitros->get((int) $destino->arbitro_id) : null,
                localId: (int) $destino->equipo_local_id,
                visitanteId: (int) $destino->equipo_visitante_id,
                fecha: $antDestino['fecha_partido'],
                hora: $antDestino['hora_partido'],
                temporada: $temporada,
                bloquearEntidades: false,
            );

            return [
                $this->registrarAjusteBorrador($jornadaBloqueada, $origen, $usuario, $antOrigen, AjusteProgramacion::TIPO_ENFRENTAMIENTO, $motivoTexto),
                $this->registrarAjusteBorrador($jornadaBloqueada, $destino, $usuario, $antDestino, AjusteProgramacion::TIPO_ENFRENTAMIENTO, $motivoTexto),
            ];
        });
    }

    private function validarDisponibilidadEnTransaccion(
        Partido $partido,
        ?Cancha $cancha,
        ?Arbitro $arbitro,
        int $localId,
        int $visitanteId,
        ?string $fecha,
        ?string $hora,
        ?Temporada $temporada,
        bool $bloquearEntidades = true,
    ): void {
        if ($cancha !== null && $fecha !== null && $hora !== null) {
            $inicio = Carbon::parse($fecha)->setTimeFromTimeString($hora);
            $fin = $inicio->copy()->addMinutes($this->duracionPartidoMinutos());

            $canchaActual = $bloquearEntidades
                ? Cancha::query()->whereKey($cancha->id)->lockForUpdate()->firstOrFail()
                : $cancha;
            $motivoCancha = $this->canchaService->motivoDeRechazo($canchaActual, $inicio, $fin, $partido);
            if ($motivoCancha !== null) {
                throw ValidationException::withMessages(['cancha_id' => $motivoCancha]);
            }
        }

        if ($fecha !== null && $hora !== null) {
            $duracionMinutos = $this->duracionPartidoMinutos();
            $inicio = Carbon::parse($fecha)->setTimeFromTimeString($hora);
            $fin = $inicio->copy()->addMinutes($duracionMinutos);
            $equiposIds = [$localId, $visitanteId];
            sort($equiposIds);

            if ($bloquearEntidades) {
                Equipo::query()->whereIn('id', $equiposIds)->orderBy('id')->lockForUpdate()->get();
            }

            $partidosEquipos = Partido::query()
                ->whereKeyNot($partido->id)
                ->whereNotIn('estado', [Partido::ESTADO_CANCELADO])
                ->where('fecha_partido', $fecha)
                ->where(function ($consulta) use ($equiposIds) {
                    $consulta->whereIn('equipo_local_id', $equiposIds)
                        ->orWhereIn('equipo_visitante_id', $equiposIds);
                })
                ->with(['local', 'visitante'])
                ->get();

            foreach ($partidosEquipos as $otroPartido) {
                if ($otroPartido->hora_partido === null) {
                    continue;
                }
                $otroInicio = Carbon::parse($otroPartido->fecha_partido)->setTimeFromTimeString((string) $otroPartido->hora_partido);
                $otroFin = $otroInicio->copy()->addMinutes($duracionMinutos);

                if ($inicio->lessThan($otroFin) && $fin->greaterThan($otroInicio)) {
                    $equipoColision = in_array($otroPartido->equipo_local_id, $equiposIds, true)
                        ? ($otroPartido->local->nombre ?? 'Equipo local')
                        : ($otroPartido->visitante->nombre ?? 'Equipo visitante');

                    throw ValidationException::withMessages([
                        'equipo_local_id' => "El equipo '{$equipoColision}' ya tiene asignado otro partido el {$inicio->format('d/m/Y')} de {$otroInicio->format('H:i')} a {$otroFin->format('H:i')}.",
                    ]);
                }
            }
        }

        if ($arbitro !== null && $fecha !== null && $hora !== null) {
            $arbitroActual = $bloquearEntidades
                ? Arbitro::query()->whereKey($arbitro->id)->lockForUpdate()->firstOrFail()
                : $arbitro;

            if ($temporada !== null && ! $arbitroActual->disponibleEn($temporada)) {
                throw ValidationException::withMessages([
                    'arbitro_id' => 'El árbitro debe estar activo y tener rol de árbitro en la temporada del partido.',
                ]);
            }

            $inicioArbitro = Carbon::parse($fecha)->setTimeFromTimeString($hora);
            $motivoArbitro = $this->arbitroService->motivoDeRechazoHorario($arbitroActual, $inicioArbitro, $partido);

            if ($motivoArbitro !== null) {
                throw ValidationException::withMessages([
                    'arbitro_id' => $motivoArbitro,
                ]);
            }
        }
    }

    private function validarPartidoAjustableEnBorrador(Partido $partido, string $campoError): void
    {
        if (! $partido->esBorrador()) {
            throw ValidationException::withMessages([
                $campoError => "Solo los partidos en estado borrador pueden ajustarse desde esta herramienta (estado actual: {$partido->estado}).",
            ]);
        }

        if ($partido->cedula()->where('estado', CedulaArbitral::CERRADA)->exists()
            || Partido::query()->whereKey($partido->id)->conCedulaCapturada()->exists()) {
            throw ValidationException::withMessages([
                $campoError => 'No es posible ajustar un partido cuya cédula arbitral ya tiene datos capturados o está cerrada.',
            ]);
        }
    }

    private function debeExigirMotivoEnBorrador(
        Partido $partido,
        Jornada $jornada,
        bool $cambioEquipos,
        bool $cambioCancha,
        bool $cambioHorario,
        ?int $canchaAnteriorId,
        ?string $horaAnterior,
    ): bool {
        if (! ($partido->esGeneradoAutomaticamente() || $jornada->esGeneradaAutomaticamente())) {
            return false;
        }

        if ($cambioEquipos) {
            return true;
        }

        if (! $cambioCancha && ! $cambioHorario) {
            return false;
        }

        return $partido->esProgramadoAutomaticamente()
            || $canchaAnteriorId !== null
            || $horaAnterior !== null;
    }

    private function determinarTipoAjuste(bool $cambioCancha, bool $cambioHorario, bool $cambioEquipos): string
    {
        $tiposCambiados = ($cambioCancha ? 1 : 0) + ($cambioHorario ? 1 : 0) + ($cambioEquipos ? 1 : 0);

        if ($tiposCambiados > 1) {
            return AjusteProgramacion::TIPO_MULTIPLE;
        }

        if ($cambioEquipos) {
            return AjusteProgramacion::TIPO_ENFRENTAMIENTO;
        }

        if ($cambioCancha) {
            return AjusteProgramacion::TIPO_CANCHA;
        }

        return AjusteProgramacion::TIPO_HORARIO;
    }

    /**
     * @return array{equipo_local_id: int, equipo_visitante_id: int, cancha_id: int|null, fecha_partido: string|null, hora_partido: string|null}
     */
    private function capturarSnapshotPartido(Partido $partido): array
    {
        return [
            'equipo_local_id' => (int) $partido->equipo_local_id,
            'equipo_visitante_id' => (int) $partido->equipo_visitante_id,
            'cancha_id' => $partido->cancha_id !== null ? (int) $partido->cancha_id : null,
            'fecha_partido' => $partido->fecha_partido ? Carbon::parse($partido->fecha_partido)->toDateString() : null,
            'hora_partido' => $partido->hora_partido ? Carbon::parse($partido->hora_partido)->format('H:i:s') : null,
        ];
    }

    /**
     * @param  array{equipo_local_id: int, equipo_visitante_id: int, cancha_id: int|null, fecha_partido: string|null, hora_partido: string|null}  $anterior
     */
    private function registrarAjusteBorrador(
        Jornada $jornada,
        Partido $partido,
        User $usuario,
        array $anterior,
        string $tipoAjuste,
        string $motivo,
    ): AjusteProgramacion {
        $fechaNueva = $partido->fecha_partido ? Carbon::parse($partido->fecha_partido)->toDateString() : null;
        $horaNueva = $partido->hora_partido ? Carbon::parse($partido->hora_partido)->format('H:i:s') : null;

        return AjusteProgramacion::create([
            'grupo_id' => (int) $jornada->grupo_id,
            'jornada_id' => (int) $jornada->id,
            'partido_id' => (int) $partido->id,
            'usuario_id' => (int) $usuario->id,
            'tipo_ajuste' => $tipoAjuste,
            'equipo_local_anterior_id' => $anterior['equipo_local_id'],
            'equipo_visitante_anterior_id' => $anterior['equipo_visitante_id'],
            'equipo_local_nuevo_id' => (int) $partido->equipo_local_id,
            'equipo_visitante_nuevo_id' => (int) $partido->equipo_visitante_id,
            'cancha_anterior_id' => $anterior['cancha_id'],
            'cancha_nueva_id' => $partido->cancha_id !== null ? (int) $partido->cancha_id : null,
            'fecha_anterior' => $anterior['fecha_partido'],
            'fecha_nueva' => $fechaNueva,
            'hora_anterior' => $anterior['hora_partido'],
            'hora_nueva' => $horaNueva,
            'motivo' => $motivo,
        ]);
    }

    /**
     * @param  array<int, int|null>  $canchaIds
     * @return \Illuminate\Support\Collection<int, Cancha>
     */
    private function bloquearCanchasPorIds(array $canchaIds)
    {
        $ids = array_values(array_unique(array_filter($canchaIds, fn ($id) => $id !== null)));
        if ($ids === []) {
            return collect();
        }
        sort($ids);

        return Cancha::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /**
     * @param  array<int, int|null>  $equipoIds
     */
    private function bloquearEquiposPorIds(array $equipoIds): void
    {
        $ids = array_values(array_unique(array_filter($equipoIds, fn ($id) => $id !== null)));
        if ($ids === []) {
            return;
        }
        sort($ids);

        Equipo::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * @param  array<int, int|null>  $arbitroIds
     * @return \Illuminate\Support\Collection<int, Arbitro>
     */
    private function bloquearArbitrosPorIds(array $arbitroIds)
    {
        $ids = array_values(array_unique(array_filter($arbitroIds, fn ($id) => $id !== null)));
        if ($ids === []) {
            return collect();
        }
        sort($ids);

        return Arbitro::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }
}
