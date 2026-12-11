<?php

namespace App\Services;

use App\Models\FaseTorneo;
use App\Models\Grupo;
use App\Models\InformeFinalTemporada;
use App\Models\Partido;
use App\Models\RecursoInconformidad;
use App\Models\PropuestaAscensoDescenso;
use App\Models\Temporada;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * HU-059 (RF-11.5): emitir el informe final y cerrar la temporada. Solo se cierra cuando terminaron todas las fases:
 * - ningún partido de la temporada pendiente de resultado oficial (los cancelados no cuentan), liguilla incluida;
 * - la fase regular de cada grupo completa (FaseRegularService, la misma regla de la liguilla y del ascenso);
 * - cada fase final que se haya iniciado en un grupo (liguilla, consolación y Campeón de Campeones, HU-056 y HU-060)
 *   ya tiene campeón;
 * - si las reglas piden ascensos o descensos, el grupo tiene propuesta guardada sin casos por validar (HU-057, HU-058).
 * Al emitirlo se guarda una copia fija del informe y la temporada pasa a «cerrada» (CA1, HU-005, RF-01.4).
 */
class CierreTemporadaService
{
    public function __construct(
        private readonly AuditService $auditoria,
        private readonly FaseRegularService $faseRegular,
        private readonly LiguillaService $liguilla,
        private readonly AvanceLiguillaService $avances,
        private readonly TablaPosicionesService $tablas,
    ) {
    }

    /**
     * Revisa si la temporada se puede cerrar y arma el informe sin guardarlo.
     *
     * @return array{problemas: list<string>, avisos: list<string>, informe: array<string, mixed>}
     */
    public function revisar(Temporada $temporada): array
    {
        $problemas = [];
        $avisos = [];

        if ($temporada->estado === 'cerrada') {
            $problemas[] = 'La temporada ya está cerrada: su informe final solo se consulta.';
        }

        $grupos = Grupo::query()
            ->where('temporada_id', $temporada->id)
            ->with('categoria:id,nombre')
            ->orderBy('categoria_id')
            ->orderBy('nombre')
            ->get();

        if ($grupos->isEmpty()) {
            $problemas[] = 'La temporada no tiene grupos: no hay resultados para el informe final.';
        }

        $pendientes = Partido::query()
            ->whereHas('jornada.grupo', fn ($grupo) => $grupo->where('temporada_id', $temporada->id))
            ->where('estado', '!=', Partido::ESTADO_CANCELADO)
            ->with('cedula:id,partido_id,estado,validada_en')
            ->get(['id', 'jornada_id', 'estado'])
            ->filter(fn (Partido $partido): bool => ! ($partido->cedula?->esOficial() ?? false))
            ->count();

        if ($pendientes > 0) {
            $problemas[] = "Faltan {$pendientes} partido(s) de la temporada con resultado oficial (fase regular y liguilla).";
        }

        // Con la temporada cerrada ya no se pueden resolver (RecursoInconformidadService): se resuelven antes del cierre
        $enTemporada = fn ($partido) => $partido->whereHas('jornada.grupo', fn ($grupo) => $grupo->where('temporada_id', $temporada->id));
        $recursos = RecursoInconformidad::query()
            ->where('estado', RecursoInconformidad::ESTADO_PENDIENTE)
            ->where(fn ($recurso) => $recurso->whereHas('partido', $enTemporada)
                ->orWhereHas('expediente.partido', $enTemporada)
                ->orWhereHas('sancion.expediente.partido', $enTemporada))
            ->count();

        if ($recursos > 0) {
            $problemas[] = "Hay {$recursos} recurso(s) de inconformidad pendientes de resolver en la temporada.";
        }

        $resumen = [];

        foreach ($grupos as $grupo) {
            $nombre = trim($grupo->categoria->nombre.' · '.$grupo->nombre);

            foreach ($this->faseRegular->problemas($grupo) as $problema) {
                $problemas[] = "{$nombre}: {$problema}";
            }

            // Revisión: las tres fases finales se revisan igual; si se iniciaron en el grupo, deben tener campeón
            $campeones = null;
            $otrasFases = [];

            foreach ([FaseTorneo::LIGUILLA, FaseTorneo::CONSOLACION, FaseTorneo::CAMPEON_DE_CAMPEONES] as $tipo) {
                $llaves = $this->liguilla->llaves($grupo, $tipo);

                if ($llaves->isEmpty()) {
                    continue;
                }

                $resultado = $this->avances->campeones($llaves);

                if ($resultado === null) {
                    $problemas[] = "{$nombre}: la fase «".FaseTorneo::NOMBRES[$tipo].'» no ha terminado (falta el resultado oficial de la final).';
                } elseif ($tipo === FaseTorneo::LIGUILLA) {
                    $campeones = $resultado;
                } else {
                    $otrasFases[] = ['tipo' => $tipo, 'nombre' => FaseTorneo::NOMBRES[$tipo], 'campeon' => (string) $resultado['campeon']->nombre, 'subcampeon' => (string) $resultado['subcampeon']->nombre];
                }
            }

            // Revisión, recomendado 1 (pregunta para la PO): liguilla configurada que nunca se generó; se avisa sin bloquear
            $criterios = $grupo->getAttribute('criterios_clasificacion');
            $clasifican = is_array($criterios) ? (int) ($criterios['clasifican_liguilla'] ?? 0) : 0;
            if ($clasifican >= 2 && $this->liguilla->llaves($grupo, FaseTorneo::LIGUILLA)->isEmpty()) {
                $avisos[] = "{$nombre}: tiene configurada una liguilla de {$clasifican} equipos que nunca se generó. Si se cierra así, el informe dirá «Sin liguilla».";
            }

            [$propuesta, $problemaPropuesta] = $this->propuestaFinal($grupo);

            if ($problemaPropuesta !== null) {
                $problemas[] = "{$nombre}: {$problemaPropuesta}";
            }

            $resumen[] = [
                'grupo_id' => $grupo->id,
                'nombre' => $nombre,
                'tabla' => $this->tablas->tabla($grupo)->map(fn ($fila): array => [
                    'posicion' => (int) $fila->posicion,
                    'equipo' => (string) $fila->equipo?->nombre,
                    'pj' => (int) $fila->pj,
                    'pg' => (int) $fila->pg,
                    'pe' => (int) $fila->pe,
                    'pp' => (int) $fila->pp,
                    'gf' => (int) $fila->gf,
                    'gc' => (int) $fila->gc,
                    'dg' => (int) $fila->dg,
                    'puntos' => (int) $fila->puntos,
                ])->values()->all(),
                'campeon' => $campeones === null ? null : (string) $campeones['campeon']->nombre,
                'subcampeon' => $campeones === null ? null : (string) $campeones['subcampeon']->nombre,
                'otras_fases' => $otrasFases,
                'propuesta' => $propuesta,
            ];
        }

        return [
            'problemas' => $problemas,
            'avisos' => $avisos,
            'informe' => [
                'temporada' => [
                    'id' => $temporada->id,
                    'nombre' => (string) $temporada->nombre,
                    'fecha_inicio' => $temporada->getAttribute('fecha_inicio') === null ? null : (string) $temporada->getAttribute('fecha_inicio'),
                    'fecha_fin' => $temporada->getAttribute('fecha_fin') === null ? null : (string) $temporada->getAttribute('fecha_fin'),
                ],
                'grupos' => $resumen,
            ],
        ];
    }

    /**
     * CA1: con todas las fases terminadas, guarda el informe final y la temporada pasa a «cerrada», todo junto.
     */
    public function emitir(Temporada $temporada, User $usuario): InformeFinalTemporada
    {
        return $this->auditoria->conMotivo(
            'Informe final y cierre de la temporada '.$temporada->id,
            function () use ($temporada, $usuario): InformeFinalTemporada {
                // Revisión: primero los grupos y luego la temporada, el mismo orden que la liguilla, la propuesta y la
                // corrección. Así el cierre no se cruza con ellas: esperan a que termine y, al seguir, ven la temporada
                // cerrada (Grupo::temporadaCerradaAhora). Dos clics a la vez tampoco emiten dos informes
                Grupo::query()->where('temporada_id', $temporada->getKey())->orderBy('id')->lockForUpdate()->get();
                $bloqueada = Temporada::query()->whereKey($temporada->getKey())->lockForUpdate()->firstOrFail();
                $revision = $this->revisar($bloqueada);

                if ($revision['problemas'] !== []) {
                    throw ValidationException::withMessages(['cierre' => $revision['problemas']]);
                }

                $informe = InformeFinalTemporada::create([
                    'temporada_id' => $bloqueada->id,
                    'contenido' => $revision['informe'],
                    'emitido_por_id' => $usuario->id,
                    'emitido_en' => now(),
                ]);

                $bloqueada->update(['estado' => 'cerrada']);

                return $informe;
            }
        );
    }

    public function informe(Temporada $temporada): ?InformeFinalTemporada
    {
        return InformeFinalTemporada::query()->where('temporada_id', $temporada->id)->with('emitidoPor:id,name')->first();
    }

    /**
     * Última versión de la propuesta de ascenso y descenso del grupo, y el problema si falta o tiene casos por validar.
     *
     * @return array{0: array{version: int, regla_version: int, asciende: list<string>, desciende: list<string>, validada: bool}|null, 1: string|null}
     */
    private function propuestaFinal(Grupo $grupo): array
    {
        $ultima = PropuestaAscensoDescenso::query()->where('grupo_id', $grupo->id)->max('version');
        $regla = $this->tablas->reglaVigenteOpcional($grupo);
        $seccion = $regla?->getAttribute('reglas')['ascenso_descenso'] ?? [];
        $pide = (int) ($seccion['equipos_ascienden'] ?? 0) + (int) ($seccion['equipos_descienden'] ?? 0) > 0;

        if ($ultima === null) {
            return [null, $pide ? 'falta guardar la propuesta de ascenso y descenso.' : null];
        }

        $renglones = PropuestaAscensoDescenso::query()
            ->where('grupo_id', $grupo->id)
            ->where('version', (int) $ultima)
            ->with('equipo:id,nombre')
            ->orderBy('posicion')
            ->get();

        $nombres = fn (string $movimiento): array => $renglones->where('movimiento', $movimiento)->map(fn (PropuestaAscensoDescenso $fila): string => (string) $fila->equipo?->nombre)->values()->all();
        $primero = $renglones->firstOrFail();

        return [
            [
                'version' => (int) $ultima,
                'regla_version' => $primero->regla_version,
                'asciende' => $nombres(PropuestaAscensoDescenso::ASCIENDE),
                'desciende' => $nombres(PropuestaAscensoDescenso::DESCIENDE),
                'validada' => $primero->validada_desde_version !== null,
            ],
            $renglones->contains('movimiento', PropuestaAscensoDescenso::POR_VALIDAR)
                ? "la propuesta de ascenso y descenso (versión {$ultima}) tiene casos por validar."
                : null,
        ];
    }
}
