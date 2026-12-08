<?php

namespace App\Services;

use App\Models\AuditoriaLog;
use App\Models\CedulaArbitral;
use App\Models\Grupo;
use App\Models\LlaveLiguilla;
use App\Models\TablaPosicionJornada;
use Illuminate\Validation\ValidationException;

/**
 * HU-039 (RF-08.3, RNF-33): corrige el marcador de un resultado ya validado. En una sola transacción:
 * guarda el marcador nuevo con su motivo en la bitácora inmutable (CA1), recalcula la tabla del grupo (CA2)
 * y rehace las copias por jornada desde la jornada corregida, porque dependían del marcador que cambió (HU-043).
 * Quién puede corregir lo decide CedulaArbitralPolicy::corregirResultado (CA3).
 */
class CorreccionResultadoService
{
    public const MENSAJE_LIGUILLA = 'Ya se generaron las llaves de liguilla de este grupo: corregir un resultado de la fase regular cambiaría la clasificación. Lo debe decidir la Liga antes de corregirlo.';

    public function __construct(
        private readonly AuditService $auditoria,
        private readonly TablaPosicionesService $tablas,
        private readonly EstadisticasGrupoService $estadisticas,
    ) {
    }

    public function tieneLlavesDeLiguilla(Grupo $grupo): bool
    {
        return LlaveLiguilla::query()->where('grupo_id', $grupo->id)->exists();
    }

    /**
     * @param  array{0: int, 1: int}  $marcadorVisto  marcador que vio quien corrige (obligatorio); si cambió mientras tanto, no se pisa
     */
    public function corregir(CedulaArbitral $cedula, int $golesLocal, int $golesVisitante, string $motivo, array $marcadorVisto): CedulaArbitral
    {
        $motivo = trim($motivo);

        return $this->auditoria->conMotivo(
            'Corrección del resultado del partido '.$cedula->partido_id.': '.$motivo,
            function () use ($cedula, $golesLocal, $golesVisitante, $marcadorVisto): CedulaArbitral {
                $bloqueada = CedulaArbitral::query()->whereKey($cedula->getKey())->lockForUpdate()->firstOrFail();

                if (! $bloqueada->esOficial()) {
                    throw ValidationException::withMessages([
                        'goles_local' => 'Solo se corrige un resultado ya validado. Si todavía no es oficial, se revisa antes de validarlo.',
                    ]);
                }

                $jornada = $bloqueada->partido?->jornada;
                $grupo = $jornada?->grupo;

                if ($grupo === null || $grupo->estaCerrado()) {
                    throw ValidationException::withMessages([
                        'goles_local' => 'La temporada de este partido está cerrada: sus resultados solo se consultan.',
                    ]);
                }

                // Segunda revisión, obligatorio 1: se bloquea el grupo antes de revisar las llaves. LiguillaService::generar
                // bloquea el mismo grupo, así que la corrección y la generación de llaves ya no pueden cruzarse
                $grupo = Grupo::query()->whereKey($grupo->getKey())->lockForUpdate()->firstOrFail();

                // HU-059: el cierre de la temporada pudo terminar entre la revisión de arriba y el bloqueo del grupo
                if ($grupo->temporadaCerradaAhora()) {
                    throw ValidationException::withMessages(['goles_local' => 'La temporada de este partido está cerrada: sus resultados solo se consultan.']);
                }

                // Revisión, obligatorio 2 (pregunta abierta para la PO): con las llaves de liguilla ya generadas, corregir la
                // fase regular cambiaría la clasificación sin tocar las llaves; se bloquea en lugar de dejarlas inconsistentes
                if ($this->tieneLlavesDeLiguilla($grupo)) {
                    throw ValidationException::withMessages(['goles_local' => self::MENSAJE_LIGUILLA]);
                }

                // Recomendado: si otro usuario corrigió mientras tanto, no se pisa su corrección (el marcador visto es obligatorio)
                if ([$bloqueada->goles_local, $bloqueada->goles_visitante] !== $marcadorVisto) {
                    throw ValidationException::withMessages([
                        'goles_local' => 'El resultado cambió mientras lo corregías (ahora es '.$bloqueada->goles_local.' - '.$bloqueada->goles_visitante.'). Revisa el marcador actual y vuelve a intentarlo.',
                    ]);
                }

                if ($bloqueada->goles_local === $golesLocal && $bloqueada->goles_visitante === $golesVisitante) {
                    throw ValidationException::withMessages([
                        'goles_local' => 'El marcador es el mismo que el oficial: no hay nada que corregir.',
                    ]);
                }

                // Auditable deja el marcador anterior y el nuevo con el motivo de conMotivo (CA1, RNF-33)
                $bloqueada->forceFill(['goles_local' => $golesLocal, 'goles_visitante' => $golesVisitante])->save();

                // CA2: la tabla del grupo se recalcula con el marcador corregido
                $this->tablas->recalcular($grupo);

                // Las copias por jornada desde la corregida usaban el marcador anterior: se rehacen, cada una con la versión
                // de las reglas con la que se hizo (revisión, obligatorio 1), para no reescribir el pasado con reglas nuevas
                $this->rehacerCopias($grupo, $jornada->numero_jornada);

                return $bloqueada;
            }
        );
    }

    /**
     * Rehace las copias por jornada desde $desdeJornada con la versión de reglas que cada una ya tenía.
     */
    private function rehacerCopias(Grupo $grupo, int $desdeJornada): void
    {
        $copias = TablaPosicionJornada::query()
            ->where('grupo_id', $grupo->id)
            ->whereHas('jornada', fn ($jornada) => $jornada->where('numero_jornada', '>=', $desdeJornada))
            ->with('jornada:id,numero_jornada')
            ->get()
            ->groupBy('jornada_id');

        foreach ($copias as $jornadaId => $renglones) {
            $primero = $renglones->first();
            $regla = $this->tablas->reglaDeLaTabla($grupo, $primero?->regla_version);
            $numero = $primero?->jornada?->numero_jornada;

            if ($regla === null || $numero === null) {
                continue;
            }

            TablaPosicionJornada::query()->where('jornada_id', $jornadaId)->delete();

            foreach ($this->tablas->calcular($grupo, $regla, $numero) as $renglon) {
                TablaPosicionJornada::create([
                    'grupo_id' => $grupo->id,
                    'jornada_id' => $jornadaId,
                    'equipo_id' => $renglon['equipo_id'],
                    'posicion' => $renglon['posicion'],
                    'pj' => $renglon['pj'],
                    'pg' => $renglon['pg'],
                    'pe' => $renglon['pe'],
                    'pp' => $renglon['pp'],
                    'gf' => $renglon['gf'],
                    'gc' => $renglon['gc'],
                    'dg' => $renglon['dg'],
                    'puntos' => $renglon['puntos'],
                    'regla_version' => $regla->version,
                ]);
            }
        }

        // Una jornada que todavía no tenía copia se guarda como siempre (HU-043)
        $this->estadisticas->conservarHistoricos($grupo);
    }

    /**
     * Correcciones anteriores de la cédula, de la más reciente a la más antigua, con el marcador completo de antes y de
     * después. La bitácora solo guarda el lado que cambió (Auditable usa getChanges()), así que el marcador de cada
     * corrección se reconstruye desde el actual hacia atrás (revisión, obligatorio 3).
     *
     * @return list<array{registro: AuditoriaLog, antes: array{0: int, 1: int}, despues: array{0: int, 1: int}}>
     */
    public function historial(CedulaArbitral $cedula): array
    {
        $registros = AuditoriaLog::query()
            ->where('tabla_afectada', 'cedulas_arbitrales')
            ->where('registro_id', $cedula->getKey())
            ->where('motivo', 'like', 'Corrección del resultado%')
            ->with('usuario:id,name')
            ->latest()
            ->latest('id')
            ->get();

        $marcador = [$cedula->goles_local, $cedula->goles_visitante];
        $historial = [];

        foreach ($registros as $registro) {
            $anteriores = $registro->getAttribute('valores_anteriores');
            $anteriores = is_array($anteriores) ? $anteriores : [];
            $antes = [
                isset($anteriores['goles_local']) ? (int) $anteriores['goles_local'] : $marcador[0],
                isset($anteriores['goles_visitante']) ? (int) $anteriores['goles_visitante'] : $marcador[1],
            ];

            $historial[] = ['registro' => $registro, 'antes' => $antes, 'despues' => $marcador];
            $marcador = $antes;
        }

        return $historial;
    }
}
