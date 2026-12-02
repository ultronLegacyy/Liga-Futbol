<?php

namespace App\Services;

use App\Models\Jugador;
use App\Models\Sancion;
use Illuminate\Database\Eloquent\Collection;

/**
 * Boletín público de castigados (HU-046, HU-078): las sanciones vigentes, validadas y publicadas, con el equipo de
 * cada sancionado. Lo usan el portal (/castigados y /buscar) y la exportación para difusión (HU-068), para que lo
 * que se manda a la prensa sea exactamente lo que se ve en la web.
 */
class BoletinPublicoService
{
    public function __construct(private readonly VigenciaSancionService $vigencia)
    {
    }

    /** @return Collection<int, Sancion> */
    public function vigente(): Collection
    {
        return $this->vigencia->obtenerBoletinCastigados();
    }

    /**
     * Equipo de cada sancionado, con su categoría: el de la sanción o, si no lo tiene, el de la inscripción vigente
     * de la persona. Se descartan las bajas, como en el boletín del Delegado (VigenciaSancionService), y se ordena
     * por id para quedarse con la inscripción más reciente sin depender del orden de la base. Una sola consulta.
     *
     * @param  Collection<int, Sancion>  $boletin
     * @return array<int, array{nombre: string, categoria_id: int|null}>
     */
    public function equipos(Collection $boletin): array
    {
        $boletin->loadMissing('equipo:id,nombre,grupo_id', 'equipo.grupo:id,categoria_id');

        $equiposPorPersona = Jugador::query()
            ->whereIn('persona_id', $boletin->pluck('persona_id')->filter()->unique())
            ->where('estado_elegibilidad', '!=', 'Baja')
            ->orderBy('id')
            ->with('equipo:id,nombre,grupo_id', 'equipo.grupo:id,categoria_id')
            ->get(['id', 'persona_id', 'equipo_id'])
            ->mapWithKeys(fn (Jugador $jugador): array => [$jugador->persona_id => $jugador->equipo]);

        $equipos = [];
        foreach ($boletin as $sancion) {
            $equipo = $sancion->equipo ?? ($sancion->persona_id !== null ? $equiposPorPersona->get($sancion->persona_id) : null);

            if ($equipo !== null) {
                $categoria = $equipo->grupo?->categoria_id;
                $equipos[$sancion->id] = ['nombre' => $equipo->nombre, 'categoria_id' => $categoria !== null ? (int) $categoria : null];
            }
        }

        return $equipos;
    }

    /**
     * Boletín agrupado por equipo, en orden alfabético.
     *
     * @param  Collection<int, Sancion>  $boletin
     * @return \Illuminate\Support\Collection<string, Collection<int, Sancion>>
     */
    public function porEquipo(Collection $boletin): \Illuminate\Support\Collection
    {
        $equipos = $this->equipos($boletin);

        return $boletin
            ->groupBy(fn (Sancion $sancion): string => $equipos[$sancion->id]['nombre'] ?? 'Sin equipo')
            ->sortKeys()
            ->toBase();
    }

    // Nombre público del sancionado (RNF-31: solo nombre; sin CURP ni datos personales)
    public function nombre(Sancion $sancion): string
    {
        return $sancion->persona !== null
            ? trim($sancion->persona->nombre.' '.$sancion->persona->apellidos)
            : ($sancion->equipo->nombre ?? 'Sancionado');
    }

    // «2 partidos pendientes» o «Suspendido hasta el 12/12/2026», como en /castigados
    public function detalle(Sancion $sancion): string
    {
        if ($sancion->tipo_sancion === Sancion::TIPO_PARTIDOS) {
            $restantes = $sancion->partidosRestantes();

            return $restantes === 1 ? '1 partido pendiente' : $restantes.' partidos pendientes';
        }

        return $sancion->fecha_fin !== null ? 'Suspendido hasta el '.$sancion->fecha_fin->format('d/m/Y') : 'Suspendido';
    }
}
