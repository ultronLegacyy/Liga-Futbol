@props(['equipo' => '', 'filas' => collect(), 'nombre' => null, 'color' => '#c81e3a'])
{{--
    Alineación de un equipo dibujada sobre una cancha (rediseño del panel). Recibe las filas de alineación de la cédula:
    quien asistió va en la cancha (el dorsal 1, o el último, de portero) y quien no, en la banca. Marca al capitán con
    «C». Cada jugador lleva data-jugador para que la captura lo actualice al marcar asistencia, número o capitán.
--}}
@php
    $nombreCorto = $nombre ?? fn ($jugador) => $jugador?->persona ? trim(mb_substr((string) $jugador->persona->nombre, 0, 1).'. '.strtok((string) $jugador->persona->apellidos, ' ')) : 'Jugador';
    $enCancha = $filas->filter(fn ($fila) => $fila->asistio)->values();
    $banca = $filas->reject(fn ($fila) => $fila->asistio)->values();
    $portero = $enCancha->firstWhere('numero_camiseta', 1) ?? $enCancha->last();
    $campo = $enCancha->reject(fn ($fila) => $portero && $fila->jugador_id === $portero->jugador_id)->values();
    // Filas de 3 o 4 desde la defensa hasta el ataque
    $porFila = $campo->count() > 9 ? 4 : 3;
    $lineas = $campo->chunk($porFila)->values();
    $posiciones = [];
    foreach ($lineas as $i => $linea) {
        $top = $lineas->count() === 1 ? 45 : 70 - ($i * (52 / max(1, $lineas->count() - 1)));
        foreach ($linea->values() as $j => $fila) {
            $posiciones[] = [$fila, round(100 * ($j + 1) / ($linea->count() + 1)), round($top)];
        }
    }
    if ($portero) {
        $posiciones[] = [$portero, 50, 88];
    }
@endphp
<figure {{ $attributes->merge(['class' => 'cancha-alineacion']) }} style="margin: 0">
    <div role="img" aria-label="Alineación de {{ $equipo }} sobre la cancha: {{ $enCancha->count() }} jugadores" style="position: relative; aspect-ratio: 3 / 4; max-height: 460px; border-radius: 20px; overflow: hidden; background: repeating-linear-gradient(180deg, #34a853 0 12.5%, #2e9a4b 12.5% 25%); box-shadow: 0 18px 36px -22px rgba(20, 80, 40, .7)">
        <span style="position: absolute; inset: 3%; border: 2px solid rgba(255, 255, 255, .75); border-radius: 6px"></span>
        <span style="position: absolute; left: 3%; right: 3%; top: 50%; border-top: 2px solid rgba(255, 255, 255, .75)"></span>
        <span style="position: absolute; left: 50%; top: 50%; width: 22%; aspect-ratio: 1; transform: translate(-50%, -50%); border: 2px solid rgba(255, 255, 255, .75); border-radius: 50%"></span>
        <span style="position: absolute; left: 28%; right: 28%; top: 3%; height: 11%; border: 2px solid rgba(255, 255, 255, .75); border-top: 0"></span>
        <span style="position: absolute; left: 28%; right: 28%; bottom: 3%; height: 11%; border: 2px solid rgba(255, 255, 255, .75); border-bottom: 0"></span>
        @foreach ($posiciones as [$fila, $x, $y])
            <span data-jugador="{{ $fila->jugador_id }}" style="position: absolute; left: {{ $x }}%; top: {{ $y }}%; transform: translate(-50%, -50%); display: flex; flex-direction: column; align-items: center; gap: 3px">
                <span style="position: relative; display: grid; place-items: center; width: 40px; height: 40px; border-radius: 13px; background: {{ $portero && $fila->jugador_id === $portero->jugador_id ? '#ffb020' : $color }}; color: #fff; font: 800 17px/1 'Barlow Condensed', 'Arial Narrow', sans-serif; box-shadow: 0 0 0 2px rgba(255, 255, 255, .9)">
                    <span data-dorsal>{{ $fila->numero_camiseta ?? '·' }}</span>
                    @if ($fila->es_capitan)
                        <span title="Capitán" style="position: absolute; top: -6px; right: -7px; display: grid; place-items: center; width: 18px; height: 18px; border-radius: 50%; background: #ffb020; color: #0d1220; font: 800 10px/1 system-ui, sans-serif">C<span class="sr-only"> capitán</span></span>
                    @endif
                </span>
                <span style="max-width: 88px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; padding: 2px 7px; border-radius: 999px; background: rgba(13, 18, 32, .78); color: #fff; font: 600 11px/1.3 system-ui, sans-serif">{{ $nombreCorto($fila->jugador) }}</span>
            </span>
        @endforeach
        @if ($enCancha->isEmpty())
            <span style="position: absolute; inset: 0; display: grid; place-items: center; padding: 1.5rem; text-align: center; color: #fff; font: 600 14px/1.4 system-ui, sans-serif">Marca quién asistió y aparecerá en la cancha.</span>
        @endif
    </div>
    @if ($banca->isNotEmpty())
        <figcaption style="margin-top: .5rem; font-size: .8125rem; color: #9fb0d0">Banca o sin marcar: {{ $banca->map(fn ($fila) => ($fila->numero_camiseta ? $fila->numero_camiseta.' ' : '').$nombreCorto($fila->jugador))->implode(' · ') }}</figcaption>
    @endif
</figure>
