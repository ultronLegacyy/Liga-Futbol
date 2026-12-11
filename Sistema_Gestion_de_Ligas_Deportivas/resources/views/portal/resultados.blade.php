@extends('layouts.portal')

@section('title', 'Resultados y tablas')

@section('descripcion', 'Resultados oficiales, tabla de posiciones, goleo y tarjetas de la Liga Municipal de Fútbol.')

@section('estilos')
    .periodo { margin: 0; font-size: 1.0625rem; font-weight: 600; color: var(--blanco) !important; }
    .grupos { margin-top: 1.25rem; }

    .seccion-titulo span { display: inline-block; padding-bottom: .375rem; border-bottom: 4px solid var(--acento); }


    /* Tabla en renglones separados, como tarjetas: más fácil de seguir en el celular */
    .tabla-envoltura { overflow-x: auto; padding: .375rem .625rem .625rem; }
    table.posiciones { width: 100%; border-collapse: separate; border-spacing: 0 .375rem; font-size: .9375rem; }
    .posiciones caption { padding: .625rem .5rem .25rem; text-align: left; color: var(--texto-secundario); font-size: .875rem; }
    .posiciones th, .posiciones td { padding: .625rem .5rem; text-align: right; white-space: nowrap; }
    .posiciones tbody td { background: #f6f8fe; }
    .posiciones tbody td:first-child { border-radius: 1rem 0 0 1rem; }
    .posiciones tbody td:last-child { border-radius: 0 1rem 1rem 0; }
    .posiciones .equipo-celda { display: inline-flex; align-items: center; gap: .625rem; }
    .posiciones .escudo-svg { flex: none; }
    .posiciones th { color: var(--texto-secundario); font-size: .75rem; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; }
    .posiciones th:nth-child(2), .posiciones td:nth-child(2) { text-align: left; white-space: normal; }
    .posiciones .pos { font-family: var(--display); font-weight: 800; font-size: 1.375rem; text-align: center; width: 2.75rem; }
    .posiciones .pts { font-family: var(--display); font-weight: 800; font-size: 1.625rem; color: var(--royal); }
    .posiciones tbody tr:first-child td { background: #eaf1ff; }
    .posiciones tbody tr:first-child .pos span { display: inline-grid; place-items: center; width: 2rem; height: 2rem; border-radius: .625rem; background: #ffb020; color: var(--tinta); }
    .posiciones .equipo { font-weight: 700; }
    .solo-ancho { display: none; }

    .resultados { display: grid; gap: .75rem; margin: 0; padding: 0; list-style: none; }

    .resultado {
        border: 0;
        border-radius: 1.5rem;
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
        align-items: center;
        gap: .75rem;
        padding: 1rem 1.125rem;
    }

    .resultado .equipo { font-weight: 700; line-height: 1.3; overflow-wrap: anywhere; }
    .resultado .visitante { text-align: right; }
    .resultado .marcador { padding: .25rem .875rem; border-radius: 1rem; background: var(--suave); font-family: var(--display); font-style: italic; font-weight: 800; font-size: 2rem; line-height: 1; white-space: nowrap; text-align: center; color: var(--navy); }
    .resultado .lado { display: inline-flex; align-items: center; gap: .5rem; }
    .resultado .visitante.lado { justify-content: flex-end; }
    .resultado .escudo-svg { flex: none; }
    /* En el celular el escudo va arriba del nombre, para que el nombre tenga todo el ancho de su columna */
    @media (max-width: 39.99rem) {
        .resultado .lado { flex-direction: column; align-items: flex-start; gap: .25rem; }
        .resultado .visitante.lado { flex-direction: column-reverse; align-items: flex-end; }
        /* Menos relleno y un marcador más chico dejan ancho a los nombres: ninguno se parte a media palabra */
        .resultado { padding: .875rem .75rem; gap: .5rem; }
        .resultado .marcador { font-size: 1.5rem; padding: .25rem .5rem; }
        .resultado .equipo { font-size: .9375rem; }
    }
    .resultado .gana { color: var(--marino); }
    .resultado .datos { grid-column: 1 / -1; margin: 0; color: var(--texto-secundario); font-size: .875rem; }

    .lideres { display: grid; gap: 1rem; }
    .lista { margin: 0; padding: 0; list-style: none; }
    .lista li { display: grid; grid-template-columns: 2rem minmax(0, 1fr) auto; align-items: center; gap: .75rem; padding: .75rem 1rem; border-top: 1px solid var(--borde); }
    .lista li:first-child { border-top: 0; }
    .lista .n { display: inline-grid; place-items: center; width: 2rem; height: 2rem; border-radius: .625rem; background: var(--suave); font-family: var(--display); font-weight: 800; font-size: 1.125rem; color: var(--texto-secundario); }
    .lista li:first-child .n { background: var(--royal); color: #fff; }
    .lideres .tarjeta { border: 0; border-radius: 1.5rem; }
    /* El líder de goleo destaca con el azul del portal */
    .lideres .goleo li:first-child { margin: .25rem .625rem .5rem; border-radius: 1.125rem; background: linear-gradient(140deg, var(--royal), var(--navy)); color: #fff; }
    .lideres .goleo li:first-child .quien span { color: #cfe0ff; }
    .lideres .goleo li:first-child .n { background: var(--lima); color: var(--navy); }
    .lista .quien b { display: block; }
    .lista .quien span { color: var(--texto-secundario); font-size: .875rem; }
    .lista .total { font-family: var(--display); font-weight: 800; font-size: 1.625rem; }
    .lista h3 { margin: 0; padding: 1rem 1rem .5rem; font-size: 1rem; }
    .tarjeta-amarilla, .tarjeta-roja { display: inline-block; min-width: 1.75rem; padding: .125rem .375rem; border-radius: .25rem; font-weight: 800; text-align: center; }
    .tarjeta-amarilla { background: #ffd43b; color: #3d2f00; }
    .tarjeta-roja { background: #c4121b; color: #fff; }
    .conteo-tarjetas { display: grid; gap: .25rem; font-size: .8125rem; font-weight: 700; color: var(--texto-secundario); text-align: right; }
    /* Igual que en el panel (HU-043, RF-09.4): el goleo y las tarjetas son datos calculados, no oficiales */
    .calculado { margin-left: .375rem; padding: .125rem .5rem; border-radius: 999px; background: #e8eefc; color: var(--navy); font-family: system-ui, sans-serif; font-size: .6875rem; font-style: normal; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; vertical-align: middle; }

    @media (min-width: 40rem) {
        .solo-ancho { display: table-cell; }
        .resultados { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .lideres { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
@endsection

@section('hero')
    <p class="etiqueta-hero"><span class="punto" aria-hidden="true"></span>Resultados oficiales</p>
    <h1 class="display">Resultados y tablas</h1>
    <span class="linea" aria-hidden="true"></span>
    @if ($grupo)
        <p class="periodo">{{ $grupo->categoria?->nombre }}{{ $grupo->categoria?->rama ? ' ('.$grupo->categoria->rama.')' : '' }} · {{ $grupo->nombre }}{{ $grupo->temporada ? ' · '.$grupo->temporada->nombre.($grupo->temporada->esEspecial() ? ' ('.$grupo->temporada->etiquetaTipo().')' : '') : '' }}</p>
    @else
        <p class="periodo">Aún no hay resultados oficiales publicados.</p>
    @endif

    @if ($grupos->count() > 1)
        <nav aria-label="Elegir categoría y grupo">
            <ul class="chips grupos">
                @foreach ($grupos as $opcion)
                    <li>
                        <a href="{{ route('portal.resultados', ['grupo' => $opcion->id]) }}" @if ($grupo && $opcion->id === $grupo->id) aria-current="page" @endif>
                            {{ $opcion->categoria?->nombre }} · {{ $opcion->nombre }}{{ $opcion->temporada?->esEspecial() ? ' · '.$opcion->temporada->etiquetaTipo() : '' }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>
    @endif
@endsection

@section('content')
    @if (! $grupo)
        <div class="vacio" role="status">
            <p>Todavía no hay resultados oficiales.</p>
            <p>Los resultados aparecen aquí cuando la liga valida la cédula de cada partido. Mientras tanto consulta la <a href="{{ route('portal.programacion') }}">programación</a>.</p>
        </div>
    @else
        <section aria-labelledby="tabla-titulo">
            <h2 class="display seccion-titulo" id="tabla-titulo"><span>Tabla de posiciones</span></h2>
            <div class="tarjeta tabla-envoltura">
                <table class="posiciones">
                    <caption>Calculada solo con resultados validados por la liga.</caption>
                    <thead>
                        <tr>
                            <th scope="col"><abbr title="Posición">Pos</abbr></th>
                            <th scope="col">Equipo</th>
                            <th scope="col"><abbr title="Partidos jugados">PJ</abbr></th>
                            <th scope="col" class="solo-ancho"><abbr title="Ganados">G</abbr></th>
                            <th scope="col" class="solo-ancho"><abbr title="Empatados">E</abbr></th>
                            <th scope="col" class="solo-ancho"><abbr title="Perdidos">P</abbr></th>
                            <th scope="col" class="solo-ancho"><abbr title="Goles a favor">GF</abbr></th>
                            <th scope="col" class="solo-ancho"><abbr title="Goles en contra">GC</abbr></th>
                            <th scope="col"><abbr title="Diferencia de goles">DG</abbr></th>
                            <th scope="col"><abbr title="Puntos">PTS</abbr></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tabla as $fila)
                            <tr>
                                <td class="pos"><span>{{ $fila->posicion }}</span></td>
                                <td class="equipo"><span class="equipo-celda"><x-portal.escudo :nombre="$fila->equipo?->nombre" :tamano="30" />{{ $fila->equipo?->nombre }}</span></td>
                                <td>{{ $fila->pj }}</td>
                                <td class="solo-ancho">{{ $fila->pg }}</td>
                                <td class="solo-ancho">{{ $fila->pe }}</td>
                                <td class="solo-ancho">{{ $fila->pp }}</td>
                                <td class="solo-ancho">{{ $fila->gf }}</td>
                                <td class="solo-ancho">{{ $fila->gc }}</td>
                                <td>{{ $fila->dg > 0 ? '+'.$fila->dg : $fila->dg }}</td>
                                <td class="pts">{{ $fila->puntos }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section aria-labelledby="resultados-titulo">
            <h2 class="display seccion-titulo" id="resultados-titulo"><span>Resultados</span></h2>
            @if ($partidos->isEmpty())
                <div class="vacio" role="status"><p>Sin resultados oficiales en este grupo.</p></div>
            @else
                <ul class="resultados">
                    @foreach ($partidos as $partido)
                        @php
                            $golesLocal = (int) $partido->cedula?->goles_local;
                            $golesVisitante = (int) $partido->cedula?->goles_visitante;
                        @endphp
                        <li class="resultado tarjeta">
                            <span class="equipo lado {{ $golesLocal > $golesVisitante ? 'gana' : '' }}"><x-portal.escudo :nombre="$partido->local?->nombre" :tamano="30" />{{ $partido->local?->nombre }}</span>
                            <span class="marcador"><span aria-hidden="true">{{ $golesLocal }} – {{ $golesVisitante }}</span><span class="saltar">{{ $golesLocal }} a {{ $golesVisitante }}</span></span>
                            <span class="equipo visitante lado {{ $golesVisitante > $golesLocal ? 'gana' : '' }}">{{ $partido->visitante?->nombre }}<x-portal.escudo :nombre="$partido->visitante?->nombre" :tamano="30" /></span>
                            <p class="datos">
                                Jornada {{ $partido->jornada?->numero_jornada }}@if ($partido->fecha_partido) · <time datetime="{{ $partido->fecha_partido->toDateString() }}">{{ $partido->fecha_partido->format('d/m/Y') }}</time>@endif
                                @if ($partido->cancha) · {{ $partido->cancha->nombre }}@endif
                            </p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section aria-labelledby="estadisticas-titulo">
            <h2 class="display seccion-titulo" id="estadisticas-titulo"><span>Estadísticas</span></h2>
            <div class="lideres">
                <div class="tarjeta">
                    <h3>Goleo <span class="calculado">Calculado</span></h3>
                    @if ($estadisticas['goleo']->isEmpty())
                        <p class="vacio" style="margin: 0 1rem 1rem;">Aún no hay goles registrados.</p>
                    @else
                        <ol class="lista goleo">
                            @foreach ($estadisticas['goleo'] as $fila)
                                <li>
                                    <span class="n">{{ $loop->iteration }}</span>
                                    <span class="quien"><b>{{ $fila['nombre'] }}</b><span>{{ $fila['equipo'] }}</span></span>
                                    <span class="total">{{ $fila['total'] }}</span>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>
                <div class="tarjeta">
                    <h3>Tarjetas <span class="calculado">Calculado</span></h3>
                    @if ($estadisticas['tarjetas']->isEmpty())
                        <p class="vacio" style="margin: 0 1rem 1rem;">Aún no hay tarjetas registradas.</p>
                    @else
                        <ol class="lista">
                            @foreach ($estadisticas['tarjetas'] as $fila)
                                <li>
                                    <span class="n">{{ $loop->iteration }}</span>
                                    <span class="quien"><b>{{ $fila['nombre'] }}</b><span>{{ $fila['equipo'] }}</span></span>
                                    {{-- El tipo va escrito, no solo en el color (WCAG 1.4.1) --}}
                                    <span class="conteo-tarjetas">
                                        <span><span class="tarjeta-amarilla">{{ $fila['amarillas'] }}</span> {{ $fila['amarillas'] === 1 ? 'amarilla' : 'amarillas' }}</span>
                                        <span><span class="tarjeta-roja">{{ $fila['rojas'] }}</span> {{ $fila['rojas'] === 1 ? 'roja' : 'rojas' }}</span>
                                    </span>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>
            </div>
        </section>
    @endif
@endsection
