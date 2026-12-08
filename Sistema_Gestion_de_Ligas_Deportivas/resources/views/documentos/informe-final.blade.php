@extends('documentos._base')

{{-- HU-059 (RF-11.5): informe final de la temporada, desde la copia guardada al cerrarla --}}
@section('documento')
    <h1>Informe final de la temporada</h1>
    <p class="sub">
        {{ $contenido['temporada']['nombre'] ?? '' }}
        @if (! empty($contenido['temporada']['fecha_inicio']))
            · del {{ \Illuminate\Support\Carbon::parse($contenido['temporada']['fecha_inicio'])->format('d/m/Y') }} al {{ \Illuminate\Support\Carbon::parse($contenido['temporada']['fecha_fin'])->format('d/m/Y') }}
        @endif
    </p>

    <table class="datos">
        <tr><td class="et">Emitido</td><td>{{ $informe->emitido_en->timezone('America/Mexico_City')->format('d/m/Y H:i') }} h por {{ $informe->emitidoPor?->name ?? 'Sin dato' }}</td></tr>
        <tr><td class="et">Estado</td><td>Temporada cerrada: sus resultados solo se consultan.</td></tr>
    </table>

    @foreach ($contenido['grupos'] ?? [] as $grupo)
        <h2>{{ $grupo['nombre'] }}</h2>

        <table class="datos">
            <tr><td class="et">Campeón</td><td>{{ $grupo['campeon'] ?? 'Sin liguilla' }}</td></tr>
            <tr><td class="et">Subcampeón</td><td>{{ $grupo['subcampeon'] ?? 'Sin liguilla' }}</td></tr>
            @foreach ($grupo['otras_fases'] ?? [] as $fase)
                <tr><td class="et">{{ $fase['nombre'] }}</td><td>Campeón {{ $fase['campeon'] }} · subcampeón {{ $fase['subcampeon'] }}</td></tr>
            @endforeach
            @if ($grupo['propuesta'] !== null)
                <tr><td class="et">Ascienden</td><td>{{ implode(', ', $grupo['propuesta']['asciende']) ?: 'Ninguno' }}</td></tr>
                <tr><td class="et">Descienden</td><td>{{ implode(', ', $grupo['propuesta']['desciende']) ?: 'Ninguno' }}</td></tr>
                <tr><td class="et">Propuesta</td><td>Versión {{ $grupo['propuesta']['version'] }}, reglas versión {{ $grupo['propuesta']['regla_version'] }}{{ $grupo['propuesta']['validada'] ? ', con casos validados a mano' : '' }}</td></tr>
            @else
                <tr><td class="et">Ascenso y descenso</td><td>Las reglas de la temporada no piden ascensos ni descensos.</td></tr>
            @endif
        </table>

        @if ($grupo['tabla'] === [])
            <p class="vacio">El grupo no tiene tabla de posiciones.</p>
        @else
            <table class="tabla">
                <thead>
                    <tr><th class="num">Pos.</th><th>Equipo</th><th class="num">PJ</th><th class="num">PG</th><th class="num">PE</th><th class="num">PP</th><th class="num">GF</th><th class="num">GC</th><th class="num">DG</th><th class="num">Pts</th></tr>
                </thead>
                <tbody>
                    @foreach ($grupo['tabla'] as $fila)
                        <tr>
                            <td class="num">{{ $fila['posicion'] }}</td>
                            <td>{{ $fila['equipo'] }}</td>
                            <td class="num">{{ $fila['pj'] }}</td>
                            <td class="num">{{ $fila['pg'] }}</td>
                            <td class="num">{{ $fila['pe'] }}</td>
                            <td class="num">{{ $fila['pp'] }}</td>
                            <td class="num">{{ $fila['gf'] }}</td>
                            <td class="num">{{ $fila['gc'] }}</td>
                            <td class="num">{{ $fila['dg'] }}</td>
                            <td class="num">{{ $fila['puntos'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endforeach
@endsection
