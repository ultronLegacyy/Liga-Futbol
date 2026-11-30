<?php

namespace App\Services;

use App\Models\Equipo;
use App\Models\Grupo;
use App\Models\Partido;

/**
 * Regla única de fin de la fase regular de un grupo. La usan la liguilla (HU-055) y las propuestas de ascenso y
 * descenso (HU-057), para que las dos decidan igual cuándo terminó la fase regular. Los partidos de la liguilla
 * (jornadas con fase_id, HU-056) no cuentan.
 */
class FaseRegularService
{
    /**
     * Fin de la fase regular (decisión de Daniel, 23/11): no queda ningún partido pendiente en el grupo y cada par de
     * equipos tiene al menos un partido con resultado oficial o cancelado. Sirve igual para una o dos vueltas del
     * formato «Todos contra todos», que hoy es el único (Grupo::FORMATOS).
     *
     * @return list<string>
     */
    public function problemas(Grupo $grupo): array
    {
        $partidos = Partido::query()
            ->whereHas('jornada', fn ($jornada) => $jornada->where('grupo_id', $grupo->id)->whereNull('fase_id'))
            ->with('cedula:id,partido_id,estado,validada_en')
            ->get(['id', 'jornada_id', 'equipo_local_id', 'equipo_visitante_id', 'estado']);

        if ($partidos->isEmpty()) {
            return ['El grupo no tiene partidos de la fase regular.'];
        }

        $problemas = [];
        $pendientes = $partidos->filter(fn (Partido $partido): bool => $partido->estado !== Partido::ESTADO_CANCELADO && ! ($partido->cedula?->esOficial() ?? false));
        if ($pendientes->isNotEmpty()) {
            $problemas[] = "La fase regular no ha terminado: faltan {$pendientes->count()} partido(s) con resultado oficial.";
        }

        $cubiertos = [];
        foreach ($partidos as $partido) {
            if ($partido->estado === Partido::ESTADO_CANCELADO || ($partido->cedula?->esOficial() ?? false)) {
                $par = [$partido->equipo_local_id, $partido->equipo_visitante_id];
                sort($par);
                $cubiertos[implode('-', $par)] = true;
            }
        }

        $equipos = Equipo::query()->where('grupo_id', $grupo->id)->orderBy('id')->pluck('id')->all();
        $faltan = 0;
        foreach ($equipos as $indice => $equipo) {
            foreach (array_slice($equipos, $indice + 1) as $rival) {
                $faltan += isset($cubiertos[$equipo.'-'.$rival]) ? 0 : 1;
            }
        }

        if ($faltan > 0) {
            $problemas[] = "El rol de «Todos contra todos» no está completo: faltan {$faltan} enfrentamiento(s) entre equipos del grupo.";
        }

        return $problemas;
    }
}
