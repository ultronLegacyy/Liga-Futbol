<?php

namespace App\Services;

use App\Models\Grupo;
use App\Models\PropuestaAscensoDescenso;
use App\Models\ReglaTemporada;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * HU-057 (RF-11.3): propuestas de ascenso y descenso de un grupo al cierre de su temporada.
 * CA1: cuántos equipos suben y bajan sale de la sección ascenso_descenso de las reglas vigentes (HU-006), y el orden
 * de la tabla final calculada con esas mismas reglas (HU-041/HU-042).
 * CA2: cada propuesta es una versión nueva que guarda la versión de las reglas y una copia de su sección; un cambio
 * posterior de las reglas no la toca. Aplicar el cambio de categoría queda para HU-059.
 * HU-058 (RF-11.4): si un empate cae justo en el corte, la regla no decide sola quién sube o baja: esos equipos se
 * guardan «por validar» y una persona autorizada elige con motivo; su decisión es una versión nueva.
 */
class PropuestaAscensoDescensoService
{
    public function __construct(
        private readonly AuditService $auditoria,
        private readonly TablaPosicionesService $tablas,
        private readonly FaseRegularService $faseRegular,
    ) {
    }

    /**
     * Revisa si se puede proponer y arma la propuesta sin guardarla.
     *
     * @return array{asciende: list<array{equipo_id: int, nombre: string, posicion: int, puntos: int}>, desciende: list<array{equipo_id: int, nombre: string, posicion: int, puntos: int}>, por_validar: list<array{caso: string, cupos: int, equipos: list<array{equipo_id: int, nombre: string, posicion: int, puntos: int}>}>, problemas: list<string>, regla: ReglaTemporada|null}
     */
    public function revisar(Grupo $grupo): array
    {
        $problemas = [];
        $regla = $this->tablas->reglaVigenteOpcional($grupo);

        if ($regla === null) {
            return ['asciende' => [], 'desciende' => [], 'por_validar' => [], 'problemas' => ['La temporada no tiene reglas de puntos configuradas para calcular la tabla final.'], 'regla' => null];
        }

        $seccion = $this->seccion($regla);
        $ascienden = $seccion['equipos_ascienden'];
        $descienden = $seccion['equipos_descienden'];

        if ($ascienden === 0 && $descienden === 0) {
            $problemas[] = 'Las reglas de la temporada no tienen equipos que asciendan ni que desciendan.';
        }

        // Fin de la fase regular: la misma regla que usa la liguilla (FaseRegularService, decisión de Daniel del 23/11)
        array_push($problemas, ...$this->faseRegular->problemas($grupo));

        $tabla = $this->tablas->calcular($grupo, $regla);
        $total = count($tabla);

        $renglon = fn (array $fila): array => ['equipo_id' => $fila['equipo_id'], 'nombre' => $fila['nombre'], 'posicion' => $fila['posicion'], 'puntos' => $fila['puntos']];
        $asciende = [];
        $desciende = [];
        $porValidar = [];

        if ($ascienden + $descienden > $total) {
            $problemas[] = "Las reglas piden {$ascienden} ascenso(s) y {$descienden} descenso(s), pero el grupo tiene {$total} equipo(s).";
        } else {
            // HU-058: el bloque de empatados en cada corte queda por validar; arriba y abajo de él la regla sí decide
            $empateAscenso = $this->empatadosEnElCorte($tabla, $ascienden);
            $empateDescenso = $this->empatadosEnElCorte($tabla, $total - $descienden);
            $limiteAscenso = $empateAscenso === [] ? PHP_INT_MAX : $empateAscenso[0]['posicion'];
            $limiteDescenso = $empateDescenso === [] ? 0 : $empateDescenso[0]['posicion'];

            $asciende = array_values(array_filter(array_slice($tabla, 0, $ascienden), fn (array $fila): bool => $fila['posicion'] < $limiteAscenso));
            $desciende = array_values(array_filter(array_slice($tabla, $total - $descienden), fn (array $fila): bool => $fila['posicion'] > $limiteDescenso));

            if ($empateAscenso !== [] && $empateAscenso === $empateDescenso) {
                // Con tan pocos equipos el mismo empate decide a la vez quién sube y quién baja: no se propone
                $problemas[] = 'El mismo empate cae en el corte de ascenso y en el de descenso: '.implode(', ', array_column($empateAscenso, 'nombre'))
                    ." comparten el {$empateAscenso[0]['posicion']}.° lugar. Resuelvan el desempate antes de generar la propuesta.";
            } else {
                foreach (['ascenso' => [$empateAscenso, $ascienden - count($asciende)], 'descenso' => [$empateDescenso, $descienden - count($desciende)]] as $caso => [$empatados, $cupos]) {
                    if ($empatados !== []) {
                        $porValidar[] = ['caso' => $caso, 'cupos' => $cupos, 'equipos' => array_map($renglon, $empatados)];
                    }
                }
            }
        }

        $sinProblemas = $problemas === [];

        return [
            'asciende' => $sinProblemas ? array_map($renglon, $asciende) : [],
            'desciende' => $sinProblemas ? array_map($renglon, $desciende) : [],
            'por_validar' => $sinProblemas ? $porValidar : [],
            'problemas' => $problemas,
            'regla' => $regla,
        ];
    }

    /**
     * Guarda una versión nueva de la propuesta, con su auditoría, en una sola transacción.
     */
    public function generar(Grupo $grupo, User $usuario): int
    {
        return $this->auditoria->conMotivo(
            'Propuesta de ascenso y descenso del grupo '.$grupo->id,
            function () use ($grupo, $usuario): int {
                $bloqueado = Grupo::query()->whereKey($grupo->getKey())->lockForUpdate()->firstOrFail();

                // HU-059: si la temporada se cerró mientras tanto, la propuesta ya no cambia
                if ($bloqueado->temporadaCerradaAhora()) {
                    throw ValidationException::withMessages(['propuesta' => 'La temporada de este grupo ya está cerrada: sus resultados solo se consultan.']);
                }
                $revision = $this->revisar($bloqueado);
                $regla = $revision['regla'];

                if ($revision['problemas'] !== [] || $regla === null) {
                    throw ValidationException::withMessages(['propuesta' => $revision['problemas']]);
                }

                $version = (int) PropuestaAscensoDescenso::query()->where('grupo_id', $bloqueado->id)->max('version') + 1;
                $seccion = $this->seccion($regla);

                $comun = [
                    'grupo_id' => $bloqueado->id,
                    'version' => $version,
                    'regla_temporada_id' => $regla->id,
                    'regla_version' => $regla->version,
                    'reglas_ascenso_descenso' => $seccion,
                    'generada_por_id' => $usuario->id,
                ];

                foreach ([PropuestaAscensoDescenso::ASCIENDE => $revision['asciende'], PropuestaAscensoDescenso::DESCIENDE => $revision['desciende']] as $movimiento => $equipos) {
                    foreach ($equipos as $equipo) {
                        PropuestaAscensoDescenso::create($comun + $this->datosDelEquipo($equipo) + ['movimiento' => $movimiento]);
                    }
                }

                // HU-058: los empatados en el corte se guardan por validar, sin decidir quién sube o baja
                foreach ($revision['por_validar'] as $caso) {
                    foreach ($caso['equipos'] as $equipo) {
                        PropuestaAscensoDescenso::create($comun + $this->datosDelEquipo($equipo) + ['movimiento' => PropuestaAscensoDescenso::POR_VALIDAR, 'caso' => $caso['caso']]);
                    }
                }

                return $version;
            }
        );
    }

    /**
     * HU-058 (CA1): una persona autorizada resuelve los casos por validar de la última versión. Elige, para cada caso,
     * tantos equipos como cupos queden; se guarda como versión nueva con su motivo, sin tocar la versión validada.
     *
     * @param  array<string, list<int>>  $elegidos  por caso («ascenso» o «descenso»), los equipos que suben o bajan
     */
    public function validar(Grupo $grupo, int $version, array $elegidos, string $motivo, User $usuario): int
    {
        $motivo = trim($motivo);

        return $this->auditoria->conMotivo(
            'Validación manual de ascenso y descenso del grupo '.$grupo->id.': '.$motivo,
            function () use ($grupo, $version, $elegidos, $motivo, $usuario): int {
                $bloqueado = Grupo::query()->whereKey($grupo->getKey())->lockForUpdate()->firstOrFail();

                // HU-059: si la temporada se cerró mientras tanto, la propuesta ya no cambia
                if ($bloqueado->temporadaCerradaAhora()) {
                    throw ValidationException::withMessages(['propuesta' => 'La temporada de este grupo ya está cerrada: sus resultados solo se consultan.']);
                }
                $ultima = (int) PropuestaAscensoDescenso::query()->where('grupo_id', $bloqueado->id)->max('version');

                if ($version !== $ultima) {
                    throw ValidationException::withMessages(['validacion' => "Ya existe una versión más reciente de la propuesta (versión {$ultima}). Revisa esa versión antes de validar."]);
                }

                $renglones = PropuestaAscensoDescenso::query()->where('grupo_id', $bloqueado->id)->where('version', $version)->with('equipo:id,nombre')->orderBy('posicion')->get();
                $pendientes = $renglones->where('movimiento', PropuestaAscensoDescenso::POR_VALIDAR)->groupBy('caso');

                if ($pendientes->isEmpty()) {
                    throw ValidationException::withMessages(['validacion' => 'Esta versión no tiene casos por validar.']);
                }

                // Revisión: elegir equipos para un caso que no está pendiente se rechaza en vez de ignorarlo
                foreach (['ascenso', 'descenso'] as $caso) {
                    if (($elegidos[$caso] ?? []) !== [] && ! $pendientes->has($caso)) {
                        throw ValidationException::withMessages([$caso => "Esta versión no tiene casos de {$caso} por validar: no elijas equipos para el {$caso}."]);
                    }
                }

                $seccion = $renglones->firstOrFail()->reglas_ascenso_descenso;
                $decididos = [];

                foreach ($pendientes as $caso => $empatados) {
                    $movimiento = $caso === 'ascenso' ? PropuestaAscensoDescenso::ASCIENDE : PropuestaAscensoDescenso::DESCIENDE;
                    $cupos = (int) ($seccion[$caso === 'ascenso' ? 'equipos_ascienden' : 'equipos_descienden'] ?? 0) - $renglones->where('movimiento', $movimiento)->count();
                    $ids = array_values(array_unique(array_map('intval', $elegidos[$caso] ?? [])));
                    $validos = $empatados->pluck('equipo_id')->all();

                    if (count($ids) !== $cupos || array_diff($ids, $validos) !== []) {
                        throw ValidationException::withMessages([$caso => "Para el {$caso} elige exactamente {$cupos} equipo(s) de los empatados: ".$empatados->map(fn (PropuestaAscensoDescenso $fila) => $fila->equipo?->nombre)->implode(', ').'.']);
                    }

                    foreach ($ids as $id) {
                        $decididos[$id] = $movimiento;
                    }
                }

                $nueva = $ultima + 1;

                foreach ($renglones as $renglon) {
                    $movimiento = $renglon->movimiento === PropuestaAscensoDescenso::POR_VALIDAR ? ($decididos[$renglon->equipo_id] ?? null) : $renglon->movimiento;

                    if ($movimiento === null) {
                        continue;
                    }

                    PropuestaAscensoDescenso::create([
                        'grupo_id' => $bloqueado->id,
                        'version' => $nueva,
                        'equipo_id' => $renglon->equipo_id,
                        'movimiento' => $movimiento,
                        'posicion' => $renglon->posicion,
                        'puntos' => $renglon->puntos,
                        'regla_temporada_id' => $renglon->regla_temporada_id,
                        'regla_version' => $renglon->regla_version,
                        'reglas_ascenso_descenso' => $renglon->reglas_ascenso_descenso,
                        'generada_por_id' => $usuario->id,
                        'motivo_validacion' => $motivo,
                        'validada_por_id' => $usuario->id,
                        'validada_desde_version' => $version,
                    ]);
                }

                return $nueva;
            }
        );
    }

    /**
     * Todas las versiones guardadas del grupo, la más reciente primero.
     *
     * @return \Illuminate\Support\Collection<int, Collection<int, PropuestaAscensoDescenso>>
     */
    public function versiones(Grupo $grupo): \Illuminate\Support\Collection
    {
        return PropuestaAscensoDescenso::query()
            ->where('grupo_id', $grupo->id)
            ->with(['equipo:id,nombre', 'generadaPor:id,name', 'validadaPor:id,name'])
            ->orderByDesc('version')
            ->orderBy('posicion')
            ->get()
            ->groupBy('version');
    }

    /**
     * @return array{equipos_ascienden: int, equipos_descienden: int}
     */
    private function seccion(ReglaTemporada $regla): array
    {
        $reglas = $regla->getAttribute('reglas');
        $seccion = is_array($reglas) && is_array($reglas['ascenso_descenso'] ?? null) ? $reglas['ascenso_descenso'] : [];

        return [
            'equipos_ascienden' => max(0, (int) ($seccion['equipos_ascienden'] ?? 0)),
            'equipos_descienden' => max(0, (int) ($seccion['equipos_descienden'] ?? 0)),
        ];
    }

    /**
     * Si dos o más equipos comparten posición justo en el corte, el nombre no decide quién sube o baja: devuelve ese
     * bloque de empatados (vacío si no hay empate en el corte).
     *
     * @param  list<array{equipo_id: int, nombre: string, posicion: int, puntos: int}>  $tabla
     * @return list<array{equipo_id: int, nombre: string, posicion: int, puntos: int}>
     */
    private function empatadosEnElCorte(array $tabla, int $corte): array
    {
        if ($corte <= 0 || $corte >= count($tabla) || $tabla[$corte - 1]['posicion'] !== $tabla[$corte]['posicion']) {
            return [];
        }

        $posicion = $tabla[$corte]['posicion'];

        return array_values(array_filter($tabla, fn (array $fila): bool => $fila['posicion'] === $posicion));
    }

    /**
     * @param  array{equipo_id: int, posicion: int, puntos: int}  $equipo
     * @return array{equipo_id: int, posicion: int, puntos: int}
     */
    private function datosDelEquipo(array $equipo): array
    {
        return ['equipo_id' => $equipo['equipo_id'], 'posicion' => $equipo['posicion'], 'puntos' => $equipo['puntos']];
    }
}
